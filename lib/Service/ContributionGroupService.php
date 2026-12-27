<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\AssignmentMapper;
use OCA\Vereinsbuchhaltung\Db\ContributionGroup;
use OCA\Vereinsbuchhaltung\Db\ContributionGroupMapper;
use OCA\Vereinsbuchhaltung\Db\DimensionDefaultMapper;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Service\CostCenter\DimensionDefaults;
use OCA\Vereinsbuchhaltung\Service\Sepa\SepaSettingsAccountValidator;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;

/**
 * Pflege der Beitragsgruppen (Spec §2.2/§3.3 „Beitragsgruppe (Contribution
 * Group)"). Keine Historisierung an der Gruppe selbst – nur die
 * Untergrenzen-**Erhöhung** hat einen eigenen, geschützten Weg mit Vorschau
 * (Spec: „Auto-Anhebung mit Vorschau – betroffene Zuweisungen namentlich
 * alt→neu, individuelle Untergrenzen separat ausgewiesen"), weil sie
 * bestehende Zuweisungen zwingt, mitzuziehen. Eine Absenkung der Untergrenze
 * gefährdet niemanden und läuft über das normale {@see update()}.
 */
class ContributionGroupService {

	private ClubClock $clock;

	public function __construct(
		private ContributionGroupMapper $mapper,
		private AssignmentMapper $assignmentMapper,
		private MemberMapper $memberMapper,
		private AssignmentService $assignmentService,
		private ITimeFactory $time,
		private IL10N $l10n,
		// Die Untergrenzen-Erhöhung schreibt Gruppe und viele Zuweisungen; das
		// gelingt ganz oder gar nicht (Review 2026-11-18).
		private TransactionRunner $transaction,
		?ClubClock $clock = null,
		// Vorgaben je Dimension der Gruppe (Issue #333, #354).
		private ?DimensionDefaults $dimensionDefaults = null,
		private ?DimensionDefaultMapper $links = null,
		// Abweichende Vorabinfo (#405) und Erlöskonto von Spendengruppen (#406).
		private ?PreNotificationTemplate $preNotification = null,
		private ?SepaSettingsAccountValidator $accountValidator = null,
	) {
		$this->clock = $clock ?? new ClubClock($this->time);
	}

	/** @return ContributionGroup[] */
	public function findAll(): array {
		return $this->mapper->findAll();
	}

	public function find(int $id): ContributionGroup {
		return $this->mapper->find($id);
	}

	/**
	 * Untergrenze und Standardbeitrag stehen in der Betragsangabe der Gruppe
	 * (Issue #270): Monatsbeträge bei `month`, Jahresbeträge bei `year`.
	 *
	 * @param int[] $allowedIntervals
	 * @param array<string, mixed> $extras siehe {@see applyExtras()}
	 * @throws \InvalidArgumentException bei ungültigen Werten
	 */
	public function create(string $name, int $minAmountCents, int $defaultAmountCents, array $allowedIntervals, int $defaultInterval, bool $isActive, int|false|null $bookingCostCenterId = false, string $amountBasis = ContributionGroup::BASIS_MONTH, bool $prorate = true, ?array $defaults = null, array $extras = []): ContributionGroup {
		$group = new ContributionGroup();
		$this->applyExtras($group, $extras);
		$this->applyFields($group, $name, $minAmountCents, $defaultAmountCents, $allowedIntervals, $defaultInterval, $isActive, $amountBasis, $prorate);
		$this->assertReductionFits($group);
		$this->applyCostCenter($group, $bookingCostCenterId, $defaults);
		$group->setCreatedAt($this->now());
		return $this->transaction->run(function () use ($group): ContributionGroup {
			$saved = $this->mapper->insert($group);
			$this->links?->replace(Application::BOOK, DimensionDefaultMapper::CONTRIBUTION_GROUP, (int)$saved->getId(), $group->getDefaultsList());
			return $saved;
		});
	}

	/**
	 * Ändert alle Felder außer der Untergrenze in Erhöhungsrichtung – dafür
	 * siehe {@see previewMinAmountIncrease()}/{@see applyMinAmountIncrease()}.
	 * Eine Absenkung ist hier weiterhin erlaubt.
	 *
	 * @param int[] $allowedIntervals
	 * @param array<string, mixed> $extras siehe {@see applyExtras()}
	 * @throws \InvalidArgumentException bei ungültigen Werten oder einer
	 *                                   versuchten Erhöhung der Untergrenze
	 * @throws DoesNotExistException wenn es die Gruppe nicht gibt
	 */
	public function update(int $id, string $name, int $minAmountCents, int $defaultAmountCents, array $allowedIntervals, int $defaultInterval, bool $isActive, int|false|null $bookingCostCenterId = false, string $amountBasis = ContributionGroup::BASIS_MONTH, bool $prorate = true, ?array $defaults = null, array $extras = []): ContributionGroup {
		$group = $this->mapper->find($id);
		$basisBefore = $group->basis();
		$this->applyExtras($group, $extras);
		$basisChanges = ($group->isDonation() ? ContributionGroup::BASIS_INTERVAL : $amountBasis) !== $basisBefore;
		if ($basisChanges) {
			// Bestehende Beträge müssten umgerechnet werden – das brächte genau die Rundungsfehler zurück,
			// die der Jahresbetrag vermeidet (Issue #270). Ohne Zuweisungen gibt es nichts umzurechnen.
			if ($this->assignmentMapper->findByGroup($id) !== []) {
				throw new \InvalidArgumentException($this->l10n->t('Art und Betragsangabe (pro Monat oder pro Jahr) lassen sich nicht mehr ändern, sobald die Beitragsgruppe Zuweisungen hat.'));
			}
		} elseif (!$group->isDonation() && $minAmountCents > $group->minAmountCents()) {
			throw new \InvalidArgumentException($this->l10n->t('Eine Erhöhung der Untergrenze läuft über die eigene Vorschau-Funktion, nicht über das normale Speichern.'));
		}
		$this->applyFields($group, $name, $minAmountCents, $defaultAmountCents, $allowedIntervals, $defaultInterval, $isActive, $amountBasis, $prorate);
		$this->assertReductionFits($group);
		$stored = $group->getDefaultsList();
		$this->applyCostCenter($group, $bookingCostCenterId, $defaults);
		return $this->transaction->run(function () use ($group, $id, $stored): ContributionGroup {
			$saved = $this->mapper->update($group);
			if ($group->getDefaultsList() !== $stored) {
				$this->links?->replace(Application::BOOK, DimensionDefaultMapper::CONTRIBUTION_GROUP, $id, $group->getDefaultsList());
			}
			return $saved;
		});
	}

	/** Legt eine Spendengruppe mit allen Turnussen an, für die erste regelmäßige Spende (#406). */
	public function createDonationGroup(string $name): ContributionGroup {
		return $this->create($name, 0, 0, ContributionGroup::VALID_INTERVALS, 12, true, extras: ['claimType' => OpenItem::TYPE_DONATION]);
	}

	/**
	 * Angaben, die nicht jede Gruppe braucht. Ein fehlender Schlüssel lässt den
	 * gespeicherten Wert stehen.
	 *
	 * - `claimType`: `beitrag` oder `spende` (#406)
	 * - `accountId`: Erlöskonto einer Spendengruppe, null/0 = Standardkonto für Spenden
	 * - `prenotification`: `{address, subject, body}`, abweichende Vorabinfo (#405)
	 * - `fallbackGroupId`: ermäßigter Beitrag – die normale Gruppe, die ohne Nachweis gilt; null/0 = nicht ermäßigt
	 * - `proofHint`: was als Nachweis gilt, in den Worten des Vereins
	 * - `selfApply`: dürfen Mitglieder die Ermäßigung selbst beantragen?
	 *
	 * @param array<string, mixed> $extras
	 * @throws \InvalidArgumentException
	 */
	private function applyExtras(ContributionGroup $group, array $extras): void {
		if (array_key_exists('claimType', $extras)) {
			if (!in_array($extras['claimType'], [OpenItem::TYPE_CONTRIBUTION, OpenItem::TYPE_DONATION], true)) {
				throw new \InvalidArgumentException($this->l10n->t('Unbekannter Forderungstyp.'));
			}
			$group->setClaimType($extras['claimType']);
		}
		if (array_key_exists('accountId', $extras)) {
			$accountId = $group->isDonation() ? ((int)$extras['accountId'] ?: null) : null;
			if ($accountId !== null && $accountId !== $group->getAccountId()) {
				$error = $this->accountValidator?->donationRevenueAccountError($accountId);
				if ($error !== null) {
					throw new \InvalidArgumentException($error);
				}
			}
			$group->setAccountId($accountId);
		}
		if (array_key_exists('fallbackGroupId', $extras)) {
			$group->setFallbackGroupId((int)$extras['fallbackGroupId'] ?: null);
		}
		if (array_key_exists('proofHint', $extras)) {
			$hint = trim((string)$extras['proofHint']);
			if (mb_strlen($hint) > 128) {
				throw new \InvalidArgumentException($this->l10n->t('Der Hinweis zum Nachweis ist zu lang (höchstens 128 Zeichen).'));
			}
			$group->setProofHint($hint !== '' ? $hint : null);
		}
		if (array_key_exists('selfApply', $extras)) {
			$group->setSelfApply((bool)$extras['selfApply']);
		}
		if (is_array($extras['prenotification'] ?? null) && $this->preNotification !== null) {
			$template = $extras['prenotification'];
			[$address, $subject, $body] = $this->preNotification->validated((string)($template['address'] ?? ''), (string)($template['subject'] ?? ''), (string)($template['body'] ?? ''));
			$group->setPrenotifyAddress($address !== '' ? $address : null);
			$group->setPrenotifySubject($subject !== '' ? $subject : null);
			$group->setPrenotifyBody($body !== '' ? $body : null);
		}
	}

	/**
	 * Eine ermäßigte Gruppe und ihre normale Gruppe müssen zusammenpassen, sonst
	 * scheiterte die Umstellung erst, wenn eine Ermäßigung abläuft. Geprüft
	 * wird beim Speichern jeder der beiden.
	 *
	 * @throws \InvalidArgumentException
	 */
	private function assertReductionFits(ContributionGroup $group): void {
		if ($group->isDonation()) {
			$group->setFallbackGroupId(null);
		}
		if ($group->isReduced()) {
			if ($group->getFallbackGroupId() === $group->getId()) {
				throw new \InvalidArgumentException($this->l10n->t('Eine ermäßigte Gruppe braucht eine andere Gruppe als normalen Beitrag.'));
			}
			try {
				$normal = $this->mapper->find((int)$group->getFallbackGroupId());
			} catch (DoesNotExistException) {
				throw new \InvalidArgumentException($this->l10n->t('Die Gruppe für den normalen Beitrag gibt es nicht mehr.'));
			}
			$this->assertPairFits($group, $normal);
		}
		if ($group->getId() !== null) {
			foreach ($this->reducedGroupsOf((int)$group->getId()) as $reduced) {
				$this->assertPairFits($reduced, $group);
			}
		}
	}

	private function assertPairFits(ContributionGroup $reduced, ContributionGroup $normal): void {
		$names = [$reduced->getName(), $normal->getName()];
		if ($normal->isDonation() || $normal->isReduced()) {
			throw new \InvalidArgumentException($this->l10n->t('„%2$s“ kann nicht der normale Beitrag zu „%1$s“ sein: Es muss eine Beitragsgruppe ohne Ermäßigung sein.', $names));
		}
		if ($normal->basis() !== $reduced->basis()) {
			throw new \InvalidArgumentException($this->l10n->t('„%1$s“ und „%2$s“ müssen ihre Beträge beide pro Monat oder beide pro Jahr angeben.', $names));
		}
		if (array_diff($reduced->getAllowedIntervalsArray(), $normal->getAllowedIntervalsArray()) !== []) {
			throw new \InvalidArgumentException($this->l10n->t('„%2$s“ muss alle Turnusse erlauben, die „%1$s“ erlaubt. Sonst ließe sich der Beitrag nach Ablauf der Ermäßigung nicht umstellen.', $names));
		}
	}

	/** @return list<ContributionGroup> die ermäßigten Gruppen, deren normaler Beitrag diese Gruppe ist */
	private function reducedGroupsOf(int $normalId): array {
		return array_values(array_filter(
			$this->mapper->findAll(),
			static fn (ContributionGroup $g): bool => $g->isReduced() && $g->getFallbackGroupId() === $normalId,
		));
	}

	/** @throws \InvalidArgumentException wenn noch Zuweisungen oder ermäßigte Gruppen an dieser Gruppe hängen */
	public function delete(int $id): void {
		$group = $this->mapper->find($id);
		$reduced = $this->reducedGroupsOf($id);
		if ($reduced !== []) {
			throw new \InvalidArgumentException($this->l10n->t('Diese Gruppe ist der normale Beitrag zur ermäßigten Gruppe „%s“ und kann deshalb nicht gelöscht werden.', [$reduced[0]->getName()]));
		}
		if ($this->assignmentMapper->findByGroup($id) !== []) {
			throw new \InvalidArgumentException($this->l10n->t('Diese Beitragsgruppe hat noch Zuweisungen und kann nicht gelöscht werden. Stattdessen deaktivieren.'));
		}
		$this->transaction->run(function () use ($group, $id): void {
			$this->links?->deleteByOwners(DimensionDefaultMapper::CONTRIBUTION_GROUP, [$id]);
			$this->mapper->delete($group);
		});
	}

	/**
	 * Vorschau einer Untergrenzen-Erhöhung: welche laufenden oder künftigen Zuweisungen ohne
	 * individuelle Untergrenze müssten mit angehoben werden, welche
	 * Zuweisungen mit individueller Untergrenze bleiben unberührt.
	 *
	 * @return array{
	 *   groupId: int, oldMinAmountCents: int, newMinAmountCents: int,
	 *   affected: list<array{assignmentId:int, memberId:int, memberDisplayName:string, oldAmountCents:int, newAmountCents:int}>,
	 *   individualOverridesUnaffected: list<array{assignmentId:int, memberId:int, memberDisplayName:string, minAmountOverrideCents:int}>,
	 * }
	 * Alle Beträge stehen in der Betragsangabe der Gruppe (Issue #270);
	 * `$annual` sagt, in welcher der Aufrufer `$newMinAmountCents` meint.
	 *
	 * @throws \InvalidArgumentException wenn $newMinAmountCents keine Erhöhung ist
	 *                                   oder die Betragsangabe nicht zur Gruppe passt
	 * @throws DoesNotExistException wenn es die Gruppe nicht gibt
	 */
	public function previewMinAmountIncrease(int $id, int $newMinAmountCents, bool $annual = false): array {
		$group = $this->mapper->find($id);
		if ($group->isDonation()) {
			throw new \InvalidArgumentException($this->l10n->t('Spenden haben keine Untergrenze.'));
		}
		if ($annual !== $group->isAnnual()) {
			// Ein Monatswert, als Jahreswert gelesen (oder umgekehrt), läge um den Faktor 12 daneben.
			throw new \InvalidArgumentException($this->l10n->t('Die Betragsangabe passt nicht zur Beitragsgruppe. Bitte die Seite neu laden.'));
		}
		if ($newMinAmountCents <= $group->minAmountCents()) {
			throw new \InvalidArgumentException($this->l10n->t('Das ist keine Erhöhung der bisherigen Untergrenze.'));
		}
		// Die neue Untergrenze wird zum Beitrag aller Zuweisungen darunter.
		MonthlyAmount::assertValid($newMinAmountCents, $this->l10n, $annual);

		$affected = [];
		$unaffected = [];
		$today = $this->clock->today();
		foreach ($this->assignmentMapper->findByGroup($id) as $assignment) {
			// Auch eine erst künftig beginnende Zuweisung zählt: sie würde sonst unter der neuen Untergrenze starten.
			if ($assignment->getValidTo() !== null && $assignment->getValidTo() < $today) {
				continue;
			}
			$displayName = $this->memberDisplayName($assignment->getMemberId());
			$override = $annual ? $assignment->getMinAnnualOverrideCents() : $assignment->getMinMonthlyAmountOverrideCents();
			if ($override !== null) {
				$unaffected[] = [
					'assignmentId' => $assignment->getId(),
					'memberId' => $assignment->getMemberId(),
					'memberDisplayName' => $displayName,
					'minAmountOverrideCents' => $override,
				];
				continue;
			}
			if ($assignment->amountCents() < $newMinAmountCents) {
				$affected[] = [
					'assignmentId' => $assignment->getId(),
					'memberId' => $assignment->getMemberId(),
					'memberDisplayName' => $displayName,
					'oldAmountCents' => $assignment->amountCents(),
					'newAmountCents' => $newMinAmountCents,
				];
			}
		}

		return [
			'groupId' => $id,
			'oldMinAmountCents' => $group->minAmountCents(),
			'newMinAmountCents' => $newMinAmountCents,
			'affected' => $affected,
			'individualOverridesUnaffected' => $unaffected,
		];
	}

	/**
	 * Wendet die Untergrenzen-Erhöhung an: setzt die neue Untergrenze an der
	 * Gruppe und hebt jede betroffene Zuweisung exakt auf den neuen Wert an
	 * (nie darüber hinaus). Zuweisungen mit individueller Untergrenze bleiben
	 * unangetastet.
	 *
	 * @return array{groupId:int, oldMinAmountCents:int, newMinAmountCents:int, raisedCount:int}
	 * @throws \InvalidArgumentException wenn $newMinAmountCents keine Erhöhung ist
	 * @throws DoesNotExistException wenn es die Gruppe nicht gibt
	 */
	public function applyMinAmountIncrease(int $id, int $newMinAmountCents, string $actorUid, bool $annual = false): array {
		// Vorschau und Anwendung in einer Transaktion: scheitert eine Zuweisung
		// mittendrin, bliebe sonst die Untergrenze schon erhöht und ein Teil der
		// Zuweisungen angehoben. Ein zweiter Versuch fände dann keine Erhöhung
		// mehr vor, die übrigen Zuweisungen lägen dauerhaft darunter.
		return $this->transaction->run(function () use ($id, $newMinAmountCents, $actorUid, $annual): array {
			$preview = $this->previewMinAmountIncrease($id, $newMinAmountCents, $annual);

			$group = $this->mapper->find($id);
			// Der Standardbeitrag der Gruppe darf nie unter ihrer Untergrenze liegen (applyFields() lehnt das ab): hebt die
			// Erhöhung die Untergrenze darüber, zieht er mit – sonst ließe sich die Gruppe danach nicht mehr ändern.
			$this->setAmounts($group, $annual, $newMinAmountCents, max($group->defaultAmountCents(), $newMinAmountCents));
			$this->mapper->update($group);

			foreach ($preview['affected'] as $entry) {
				$assignment = $this->assignmentMapper->find($entry['assignmentId']);
				$this->assignmentService->raiseToMinimum($assignment, $newMinAmountCents, $actorUid);
			}

			return [
				'groupId' => $id,
				'oldMinAmountCents' => $preview['oldMinAmountCents'],
				'newMinAmountCents' => $newMinAmountCents,
				'raisedCount' => count($preview['affected']),
			];
		});
	}

	private function memberDisplayName(int $memberId): string {
		return $this->memberMapper->displayNameOr($memberId, $this->l10n->t('(unbekanntes Mitglied #%s)', [(string)$memberId]));
	}

	/** @param int[] $allowedIntervals */
	private function applyFields(ContributionGroup $group, string $name, int $minAmountCents, int $defaultAmountCents, array $allowedIntervals, int $defaultInterval, bool $isActive, string $amountBasis, bool $prorate): void {
		$name = trim($name);
		if ($name === '') {
			throw new \InvalidArgumentException($this->l10n->t('Name ist Pflicht.'));
		}
		if ($group->isDonation()) {
			// Eine Spende hat ihren Betrag an der Zuweisung; Untergrenze, Standardbeitrag und Anteilsrechnung gibt es nicht.
			[$amountBasis, $prorate, $minAmountCents, $defaultAmountCents] = [ContributionGroup::BASIS_INTERVAL, false, 0, 0];
		} elseif (!in_array($amountBasis, ContributionGroup::AMOUNT_BASES, true)) {
			throw new \InvalidArgumentException($this->l10n->t('Unbekannte Betragsangabe.'));
		}
		$annual = $amountBasis === ContributionGroup::BASIS_YEAR;
		MonthlyAmount::assertValid($minAmountCents, $this->l10n, $annual);
		MonthlyAmount::assertValid($defaultAmountCents, $this->l10n, $annual);
		if ($defaultAmountCents < $minAmountCents) {
			throw new \InvalidArgumentException($annual
				? $this->l10n->t('Der Standard-Jahresbeitrag darf die Untergrenze nicht unterschreiten.')
				: $this->l10n->t('Der Standard-Monatsbeitrag darf die Untergrenze nicht unterschreiten.'));
		}
		$intervals = array_values(array_unique(array_map('intval', $allowedIntervals)));
		if ($intervals === [] || array_diff($intervals, ContributionGroup::VALID_INTERVALS) !== []) {
			throw new \InvalidArgumentException($this->l10n->t('Erlaubte Turnusse müssen aus 1, 2, 3, 4, 6 oder 12 Monaten gewählt werden.'));
		}
		if (!in_array($defaultInterval, $intervals, true)) {
			throw new \InvalidArgumentException($this->l10n->t('Der Standard-Turnus muss einer der erlaubten Turnusse sein.'));
		}
		if ($annual && $intervals !== [12]) {
			// Ein Jahresbetrag lässt sich nicht ohne Rest auf kürzere Turnusse verteilen (Issue #270).
			throw new \InvalidArgumentException($this->l10n->t('Bei Beträgen pro Jahr ist nur der jährliche Turnus möglich.'));
		}

		$group->setName($name);
		$group->setAmountBasis($amountBasis);
		$group->setProrate($prorate);
		$this->setAmounts($group, $annual, $minAmountCents, $defaultAmountCents);
		$group->setAllowedIntervalsArray($intervals);
		$group->setDefaultInterval($defaultInterval);
		$group->setIsActive($isActive);
	}

	/**
	 * Untergrenze und Standardbeitrag in der Betragsangabe der Gruppe setzen.
	 * Bei Jahresgruppen tragen die Monatsspalten den gerundeten Zwölftel-Wert
	 * als Hilfswert, bei Monatsgruppen bleiben die Jahresspalten leer.
	 */
	private function setAmounts(ContributionGroup $group, bool $annual, int $minAmountCents, int $defaultAmountCents): void {
		$group->setMinAnnualAmountCents($annual ? $minAmountCents : null);
		$group->setDefaultAnnualAmountCents($annual ? $defaultAmountCents : null);
		$group->setMinMonthlyAmountCents($annual ? ContributionAmount::monthlyFromAnnual($minAmountCents) : $minAmountCents);
		$group->setDefaultMonthlyAmountCents($annual ? ContributionAmount::monthlyFromAnnual($defaultAmountCents) : $defaultAmountCents);
	}

	/**
	 * Vorgaben je Dimension setzen (Issue #333, #354). `defaults` (Liste von
	 * Wert-IDs) ersetzt alles; ohne sie ersetzt `$costCenterId` nur den Wert der
	 * Standarddimension: `false` heißt „nichts gesagt“ (alter Client, Formular
	 * bei ausgeschaltetem Modul), `null` oder 0 entfernt ihn. Neue Werte müssen
	 * zuweisbar sein; bereits gespeicherte bleiben auch bei ausgeschaltetem
	 * Modul stehen. Die alte Spalte spiegelt den Wert der Standarddimension.
	 *
	 * @param list<int>|null $defaults null = in der Anfrage nicht enthalten
	 * @throws \InvalidArgumentException
	 */
	private function applyCostCenter(ContributionGroup $group, int|false|null $costCenterId, ?array $defaults = null): void {
		if ($this->dimensionDefaults === null) {
			return;
		}
		$payload = [];
		if ($costCenterId !== false) {
			$payload['bookingCostCenterId'] = $costCenterId;
		}
		if ($defaults !== null) {
			$payload['defaults'] = $defaults;
		}
		$list = $this->dimensionDefaults->fromRequest(Application::BOOK, $payload, 'bookingCostCenterId', $group->getDefaultsList());
		$group->setDefaultsList($list);
		$group->setBookingCcId($this->dimensionDefaults->mirror(Application::BOOK, $list));
	}

	private function now(): string {
		return $this->time->getDateTime()->format(\DateTime::ATOM);
	}
}
