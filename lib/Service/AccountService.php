<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\AccountRequiredDimensionMapper;
use OCA\Vereinsbuchhaltung\Db\BudgetMapper;
use OCA\Vereinsbuchhaltung\Db\ContributionGroupMapper;
use OCA\Vereinsbuchhaltung\Db\JournalLineMapper;
use OCA\Vereinsbuchhaltung\Db\RuleMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Exception\UserFacingException;
use OCA\Vereinsbuchhaltung\Service\CostCenter\DimensionService;
use OCA\Vereinsbuchhaltung\Service\Sepa\SepaImportSettingsService;
use OCA\Vereinsbuchhaltung\Service\Statement\BankAccountMatcher;
use OCA\Vereinsbuchhaltung\Service\Statement\PayPalAddresses;
use OCA\Vereinsbuchhaltung\Service\Statement\RowNormalizer;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\Exception as DbException;
use OCP\IL10N;

class AccountService {

	/**
	 * Konto-Felder, die in die Zahlen einer Auswertung eingehen – und damit den
	 * Bericht eines abgeschlossenen Geschäftsjahres nachträglich verändern
	 * würden. Siehe {@see AccountEvaluationLock}.
	 *
	 *  - type    steuert über Account::isCreditNature() das Vorzeichen und über
	 *            isResultRelevant() die Aufnahme ins Jahresergebnis
	 *  - isBank  verschiebt das Konto über Account::isStockAccount() zwischen
	 *            Vermögensübersicht und Einnahmen-/Ausgaben-Rechnung
	 *  - sphere / reserveKind / costCenterId  bestimmen, in welcher Zeile der
	 *            Sphären-, Rücklagen- bzw. Kostenstellenübersicht das Konto steht
	 *  - costCode  die zweite Zahlengruppe der Kontonummer: im Modus 'group'
	 *            die Kostenstelle des Kontos (ReportService::costCode(), #299)
	 *
	 * Name, Kategorie, Aktiv-Schalter und Überkonto sind bewusst nicht dabei: sie
	 * ändern nur Beschriftung und Sortierung, keine Beträge. Die Nummer selbst
	 * auch nicht – nur ihre Kostenstellen-Gruppe.
	 */
	private const EVALUATION_FIELDS = ['type', 'isBank', 'sphere', 'reserveKind', 'costCenterId', 'costCode'];

	public function __construct(
		private AccountMapper $mapper,
		private JournalLineMapper $lineMapper,
		private RuleMapper $ruleMapper,
		private BudgetMapper $budgetMapper,
		private TransactionRunner $transaction,
		private RowNormalizer $normalizer,
		private CostCenterService $costCenters,
		private AccountEvaluationLock $evaluationLock,
		private AuditService $audit,
		private IbanValidator $ibanValidator,
		private SepaDebtorAccountService $sepaDebtorAccount,
		private SepaImportSettingsService $sepaImportSettings,
		private IL10N $l10n,
		// Pflicht je Dimension (#354); ohne beide gilt nur das Kennzeichen am Konto.
		private ?AccountRequiredDimensionMapper $requiredDimensions = null,
		private ?DimensionService $dimensions = null,
		// Erlöskonto der Spendengruppen (#406).
		private ?ContributionGroupMapper $contributionGroups = null,
	) {
	}

	/**
	 * @return Account[]
	 */
	public function findAll(string $userId): array {
		$accounts = $this->mapper->findAll($userId);
		if ($this->requiredDimensions !== null) {
			$sets = $this->requiredDimensions->findByAccounts($userId);
			foreach ($accounts as $account) {
				$account->setRequiredDimensionIds($sets[$account->getId()] ?? []);
			}
		}
		return $accounts;
	}

	public function find(int $id, string $userId): Account {
		return $this->withRequiredDimensions($this->mapper->find($id, $userId), $userId);
	}

	/** Hängt die Pflicht-Dimensionen an das Konto (nur für die Ausgabe, nicht gespeichert). */
	private function withRequiredDimensions(Account $account, string $userId): Account {
		if ($this->requiredDimensions !== null) {
			$account->setRequiredDimensionIds($this->requiredDimensions->findByAccounts($userId, [$account->getId()])[$account->getId()] ?? []);
		}
		return $account;
	}

	/**
	 * Prüft eine gewünschte Pflichtmenge gegen die Dimensionen des Bestands.
	 *
	 * @param array<mixed> $ids
	 * @return list<int>
	 * @throws \InvalidArgumentException bei einer unbekannten Dimension
	 */
	private function validateDimensionIds(string $userId, array $ids): array {
		$known = [];
		foreach ($this->dimensions?->all($userId) ?? [] as $dimension) {
			$known[$dimension->getId()] = true;
		}
		$out = [];
		foreach ($ids as $id) {
			$id = (int)$id;
			if (!isset($known[$id])) {
				throw new \InvalidArgumentException($this->l10n->t('Dimension nicht gefunden'));
			}
			$out[$id] = $id;
		}
		return Account::normalizeDimensionIds($out);
	}

	private function defaultDimensionId(string $userId): int {
		return $this->dimensions?->ensureDefault($userId)->getId() ?? 0;
	}

	/**
	 * @param bool $audit Einzeleintrag im Änderungsprotokoll (beim Anlegen des
	 *                    Standard-Kontenrahmens abschalten – der protokolliert sich als
	 *                    Ganzes, sonst stünden dort 14 einzelne „Konto angelegt")
	 */
	public function create(string $userId, string $number, string $name, string $type, ?string $category, bool $isBank, ?int $parentId = null, ?string $sphere = null, ?string $reserveKind = null, ?string $iban = null, ?int $costCenterId = null, bool $countInTotal = true, bool $audit = true, ?string $shortName = null, ?string $description = null, bool $costCenterRequired = false, ?string $paypalEmail = null, ?array $requiredDimensionIds = null): Account {
		$account = new Account();
		$account->setUserId($userId);
		$account->setNumber(trim($number));
		$this->assertNumberFree($userId, $account->getNumber(), null);
		$account->setName(trim($name));
		$account->setShortName($this->normalizeShortName($shortName));
		$account->setDescription($this->normalizeDescription($description));
		$account->setType($this->validateType($type));
		$account->setCategory($this->normalizeCategory($category));
		$account->setIsBank($isBank);
		// Ein neues Geldkonto zählt in den Geldbestand der Kopfzeile, solange
		// niemand es abwählt – die Kopfzeile soll von sich aus vollständig
		// sein. An einem Konto ohne Geldkonto-Kennzeichen ist das Kennzeichen
		// wirkungslos (Account::countsInCashTotal()), aber ein false dort wäre
		// ein irreführender Rest, wenn das Konto später Geldkonto wird.
		$account->setCountInTotal($countInTotal);
		$account->setCostCenterRequired($costCenterRequired && $account->canCarryCostCenter());
		$requiredSet = null;
		if ($this->requiredDimensions !== null) {
			$defaultId = $this->defaultDimensionId($userId);
			// Die Liste gewinnt gegen das alte Kennzeichen; ein Konto, das keine
			// Kostenstelle tragen darf, hat nie eine Pflicht.
			if (!$account->canCarryCostCenter()) {
				$requiredSet = [];
			} elseif ($requiredDimensionIds !== null) {
				$requiredSet = $this->validateDimensionIds($userId, $requiredDimensionIds);
			} else {
				$requiredSet = $costCenterRequired ? [$defaultId] : [];
			}
			$account->setCostCenterRequired(in_array($defaultId, $requiredSet, true));
		}
		$account->setActive(true);
		$account->setSphere($this->validateSphere($sphere));
		$account->setReserveKind($this->validateReserveKind($reserveKind));
		// Eine IBAN ergibt nur an einem Geldkonto Sinn – nur dort werden
		// Bankumsätze zugeordnet.
		$account->setIban($isBank ? $this->ibanValidator->validate($iban) : null);
		$account->setPaypalEmail($isBank ? PayPalAddresses::normalize($paypalEmail, $this->l10n) : null);
		$account->setCostCenterId($this->costCenters->resolveId($userId, $costCenterId));
		if ($parentId !== null && $parentId > 0) {
			// Überkonto muss existieren und demselben Bestand gehören.
			$this->mapper->find($parentId, $userId);
			$account->setParentId($parentId);
		}
		// Konto und Pflichtmenge zusammen: ein Fehler bei der Menge lässt kein
		// Konto ohne die gewünschte Pflicht zurück.
		$account = $this->transaction->run(function () use ($account, $userId, $requiredSet): Account {
			$stored = $this->storeUnique($account, fn (Account $a): Account => $this->mapper->insert($a));
			if ($requiredSet !== null) {
				if ($requiredSet !== []) {
					$this->requiredDimensions?->replace($userId, $stored->getId(), $requiredSet);
				}
				$stored->setRequiredDimensionIds($requiredSet);
			}
			return $stored;
		});
		if ($audit) {
			$this->audit->log('Konto angelegt', 'account', $account->getId(), [
				'konto' => $account->getNumber() . ' ' . $account->getName(),
				'typ' => $account->getType(),
			]);
		}
		return $account;
	}

	public function update(int $id, string $userId, array $data): Account {
		$account = $this->withRequiredDimensions($this->mapper->find($id, $userId), $userId);
		$currentSet = $account->getRequiredDimensionIds();
		$before = self::evaluationSnapshot($account);
		// Vollständiger Stand für die Protokollentscheidung: das Konto-Formular
		// schickt immer alle Felder, auch wenn niemand etwas geändert hat. Ohne
		// diesen Vergleich stünde nach jedem Öffnen-und-Speichern ein
		// "Konto geändert" im Protokoll – für die Kassenprüfung nur Rauschen.
		$stateBefore = $account->jsonSerialize();
		$labelBefore = $account->getNumber() . ' ' . $account->getName();
		if (isset($data['number'])) {
			$account->setNumber(trim((string)$data['number']));
			$this->assertNumberFree($userId, $account->getNumber(), $id);
		}
		if (isset($data['name'])) {
			$account->setName(trim((string)$data['name']));
		}
		if (array_key_exists('shortName', $data)) {
			$account->setShortName($this->normalizeShortName($data['shortName'] !== null ? (string)$data['shortName'] : null));
		}
		if (array_key_exists('description', $data)) {
			$account->setDescription($this->normalizeDescription($data['description'] !== null ? (string)$data['description'] : null));
		}
		if (isset($data['type'])) {
			$account->setType($this->validateType((string)$data['type']));
		}
		if (array_key_exists('category', $data)) {
			$account->setCategory($this->normalizeCategory($data['category'] !== null ? (string)$data['category'] : null));
		}
		if (isset($data['isBank'])) {
			$account->setIsBank((bool)$data['isBank']);
		}
		if (isset($data['countInTotal'])) {
			$account->setCountInTotal((bool)$data['countInTotal']);
		}
		if (isset($data['active'])) {
			$account->setActive((bool)$data['active']);
		}
		if (isset($data['costCenterRequired'])) {
			$account->setCostCenterRequired((bool)$data['costCenterRequired']);
		}
		if (array_key_exists('sphere', $data)) {
			$account->setSphere($this->validateSphere((string)$data['sphere']));
		}
		if (array_key_exists('reserveKind', $data)) {
			$account->setReserveKind($this->validateReserveKind((string)$data['reserveKind']));
		}
		if (array_key_exists('iban', $data)) {
			$account->setIban($this->ibanValidator->validate($data['iban'] !== null ? (string)$data['iban'] : null));
		}
		// Nur an einem Geldkonto (isBank steht oben schon fest): sonst wird der
		// Wert unten ohnehin verworfen und ein Tippfehler im versteckten Feld
		// dürfte keinen Fehler auslösen.
		if (array_key_exists('paypalEmail', $data) && $account->getIsBank()) {
			$account->setPaypalEmail(PayPalAddresses::normalize($data['paypalEmail'] !== null ? (string)$data['paypalEmail'] : null, $this->l10n));
		}
		// Wird das Geldkonto-Kennzeichen entfernt, muss die IBAN mitgehen: an
		// einem Aufwandskonto würde sie nie wieder ausgewertet und bliebe als
		// stiller, irreführender Rest stehen. Steht hinter der isBank-Auswertung,
		// damit der eben gesetzte Wert gilt und nicht der alte.
		if (!$account->getIsBank()) {
			$account->setIban(null);
			$account->setPaypalEmail(null);
			// Dasselbe Argument für das Kopfzeilen-Kennzeichen: an einem
			// Konto ohne Bestand gibt es nichts zu summieren. Zurück auf die
			// Vorgabe (an), damit ein später wieder gesetztes Geldkonto-
			// Kennzeichen nicht stillschweigend aus der Kopfzeile fällt.
			$account->setCountInTotal(true);
		}
		// „Kostenstelle verpflichtend“ (Issue #334) ergibt nur an einem Konto
		// Sinn, das eine Kostenstelle tragen darf – nach einem Typwechsel bliebe
		// es sonst als stiller Rest stehen. Hinter der Typ-Auswertung, damit der
		// eben gesetzte Typ gilt.
		if (!$account->canCarryCostCenter()) {
			$account->setCostCenterRequired(false);
		}
		// Pflicht je Dimension (#354): die Liste ersetzt die Menge, das alte
		// Kennzeichen setzt oder entfernt nur die Standarddimension; keines von
		// beiden lässt sie unverändert. Das Kennzeichen am Konto spiegelt die
		// Standarddimension.
		$newSet = $currentSet;
		if ($currentSet !== null) {
			$defaultId = $this->defaultDimensionId($userId);
			$requested = false;
			if (array_key_exists('requiredDimensionIds', $data)) {
				$requested = true;
				$newSet = $this->validateDimensionIds($userId, (array)$data['requiredDimensionIds']);
			} elseif (array_key_exists('costCenterRequired', $data)) {
				$requested = true;
				$newSet = array_values(array_diff($currentSet, [$defaultId]));
				if ($data['costCenterRequired']) {
					$newSet[] = $defaultId;
				}
				$newSet = Account::normalizeDimensionIds($newSet);
			}
			if (!$account->canCarryCostCenter()) {
				$newSet = [];
			}
			if ($requested || $newSet !== $currentSet) {
				$account->setCostCenterRequired(in_array($defaultId, $newSet, true));
			}
			$account->setRequiredDimensionIds($newSet);
		}
		if (array_key_exists('costCenterId', $data)) {
			// 0/null = keine Kostenstelle; das Konto-Formular sendet das Feld
			// immer mit, damit sich eine Zuordnung auch wieder lösen lässt.
			$account->setCostCenterId($this->costCenters->resolveId($userId, $data['costCenterId'] !== null ? (int)$data['costCenterId'] : null));
		}
		if (array_key_exists('parentId', $data)) {
			$account->setParentId($this->resolveParent($id, $userId, (int)$data['parentId']));
		}

		// Erst prüfen, dann speichern: die Änderungen stehen bis hierher nur am
		// Objekt, ein Abbruch lässt also nichts Halbes zurück.
		$changed = self::changedEvaluationFields($before, self::evaluationSnapshot($account));
		if (!$this->evaluationLock->costCodeIsEvaluated()) {
			// Außerhalb des Modus 'group' ist die Nummer nur Beschriftung.
			$changed = array_values(array_diff($changed, ['costCode']));
		}
		if ($changed !== []) {
			$this->evaluationLock->assertOpen($userId, $account->getId(), $labelBefore, $changed);
		}

		$saved = $this->transaction->run(function () use ($account, $userId, $newSet, $currentSet): Account {
			$stored = $this->storeUnique($account, fn (Account $a): Account => $this->mapper->update($a));
			if ($newSet !== null && $newSet !== $currentSet) {
				$this->requiredDimensions?->replace($userId, $stored->getId(), $newSet);
			}
			return $stored;
		});
		$saved->setRequiredDimensionIds($newSet);
		if ($saved->jsonSerialize() !== $stateBefore) {
			$label = $saved->getNumber() . ' ' . $saved->getName();
			$this->audit->log('Konto geändert', 'account', $saved->getId(), [
				'konto' => $label,
				...($labelBefore !== $label ? ['vorher' => $labelBefore] : []),
				...($changed !== [] ? ['auswertungsrelevant' => implode(', ', array_map($this->evaluationLock->fieldLabel(...), $changed))] : []),
			]);
		}
		return $saved;
	}

	/**
	 * Eine Kontonummer gibt es je Bestand nur einmal (Issue #327).
	 *
	 * @param int|null $ownId das Konto, das gerade bearbeitet wird – seine eigene Nummer ist kein Konflikt
	 * @throws \InvalidArgumentException wenn ein anderes Konto die Nummer trägt
	 */
	private function assertNumberFree(string $userId, string $number, ?int $ownId): void {
		$other = $this->mapper->findByNumber($userId, $number);
		if ($other !== null && $other->getId() !== $ownId) {
			throw $this->numberTaken($number);
		}
	}

	/**
	 * Speichert das Konto und übersetzt den Verstoß gegen den eindeutigen Index
	 * (Bestand, Nummer) in dieselbe Meldung wie {@see assertNumberFree()}: zwei
	 * gleichzeitige Anfragen bestehen beide die Prüfung, die Datenbank lehnt
	 * die zweite ab.
	 *
	 * @param \Closure(Account): Account $store
	 */
	private function storeUnique(Account $account, \Closure $store): Account {
		try {
			return $store($account);
		} catch (DbException $e) {
			if ($e->getReason() !== DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw $e;
			}
			throw $this->numberTaken($account->getNumber());
		}
	}

	private function numberTaken(string $number): \InvalidArgumentException {
		return new \InvalidArgumentException($this->l10n->t('Die Kontonummer %s ist bereits vergeben.', [$number]));
	}

	/**
	 * Der Stand der auswertungsrelevanten Felder eines Kontos.
	 *
	 * @return array<string, mixed> Feldname => Wert, Schlüssel wie EVALUATION_FIELDS
	 */
	private static function evaluationSnapshot(Account $account): array {
		return [
			'type' => $account->getType(),
			'isBank' => $account->getIsBank(),
			'sphere' => $account->getSphere(),
			'reserveKind' => $account->getReserveKind(),
			'costCenterId' => $account->getCostCenterId(),
			'costCode' => ReportService::costCode((string)$account->getNumber()),
		];
	}

	/**
	 * Welche auswertungsrelevanten Felder haben sich geändert? Reine
	 * Rechenvorschrift ohne Datenbank, damit sich die Auswahl prüfen lässt.
	 *
	 * @param array<string, mixed> $before
	 * @param array<string, mixed> $after
	 * @return string[] Feldnamen aus EVALUATION_FIELDS
	 */
	public static function changedEvaluationFields(array $before, array $after): array {
		$changed = [];
		foreach (self::EVALUATION_FIELDS as $field) {
			if (($before[$field] ?? null) !== ($after[$field] ?? null)) {
				$changed[] = $field;
			}
		}
		return $changed;
	}

	/**
	 * Prüft ein gewünschtes Überkonto und liefert die zu setzende parent_id
	 * (oder null für Wurzel). Verhindert Selbst- und Zyklus-Zuordnungen.
	 */
	private function resolveParent(int $id, string $userId, int $parentId): ?int {
		if ($parentId <= 0) {
			return null;
		}
		if ($parentId === $id) {
			throw new \InvalidArgumentException($this->l10n->t('Ein Konto kann nicht sein eigenes Überkonto sein.'));
		}
		$byId = [];
		foreach ($this->mapper->findAll($userId) as $acc) {
			$byId[$acc->getId()] = $acc;
		}
		if (!isset($byId[$parentId])) {
			throw new \InvalidArgumentException($this->l10n->t('Überkonto nicht gefunden.'));
		}
		// Würde das gewählte Überkonto unter diesem Konto hängen? → Zyklus.
		$cursor = $byId[$parentId];
		$guard = 0;
		while ($cursor !== null && $guard++ < 1000) {
			if ($cursor->getId() === $id) {
				throw new \InvalidArgumentException($this->l10n->t('Ungültige Zuordnung: Das gewählte Überkonto ist ein Unterkonto dieses Kontos.'));
			}
			$pid = $cursor->getParentId();
			$cursor = $pid && isset($byId[$pid]) ? $byId[$pid] : null;
		}
		return $parentId;
	}

	/**
	 * Löscht ein Konto – aber nur, wenn dadurch nichts kaputtgeht.
	 *
	 * Es gibt keine Fremdschlüssel im Schema, ein gelöschtes Konto würde also
	 * Buchungszeilen mit toter account_id zurücklassen. Deren Beträge
	 * verschwänden aus Saldenliste und Kassenbericht (die iterieren über die
	 * vorhandenen Konten), blieben in der Datenbank aber stehen – Soll und
	 * Haben stimmten in der Auswertung nicht mehr überein, ohne dass es
	 * jemandem auffällt. Ebenso hingen Unterkonten anschließend an einer
	 * nicht mehr existierenden parent_id.
	 *
	 * Deshalb: bebuchte Konten und Konten mit Unterkonten werden nicht
	 * gelöscht. Wer sie loswerden will, setzt sie inaktiv (active = false) –
	 * dann verschwinden sie aus den Auswahllisten, die Historie bleibt aber
	 * vollständig. Reine Verweise ohne Buchungswert (Regeln, Planwerte, das
	 * einziehende Konto in den SEPA-Einstellungen) werden mitgelöscht.
	 *
	 * @throws \InvalidArgumentException wenn das Konto noch in Verwendung ist
	 */
	public function delete(int $id, string $userId): void {
		$this->transaction->run(function () use ($id, $userId): void {
			$account = $this->mapper->find($id, $userId);

			$bookings = $this->lineMapper->countByAccount($userId, $id);
			if ($bookings > 0) {
				throw new \InvalidArgumentException($this->l10n->t(
					'Das Konto "%s %s" ist in %d Buchungszeile%s verwendet und kann nicht gelöscht werden. '
					. 'Setzen Sie es stattdessen auf „inaktiv" – dann taucht es nicht mehr in den Auswahllisten auf, '
					. 'die bisherigen Buchungen bleiben aber erhalten.',
					[
						$account->getNumber(),
						$account->getName(),
						$bookings,
						$bookings === 1 ? '' : 'n',
					],
				));
			}

			$children = $this->mapper->countChildren($userId, $id);
			if ($children > 0) {
				throw new \InvalidArgumentException($this->l10n->t(
					'Das Konto "%s %s" hat %d Unterkonto%s. Bitte diese zuerst löschen oder umhängen.',
					[
						$account->getNumber(),
						$account->getName(),
						$children,
						$children === 1 ? '' : 'en',
					],
				));
			}

			// Verweise ohne eigenen Buchungswert räumen wir mit ab.
			$this->ruleMapper->deleteByAccount($userId, $id);
			$this->budgetMapper->deleteByAccount($userId, $id);
			$this->requiredDimensions?->deleteByAccount($userId, $id);
			$this->contributionGroups?->clearAccount($id);
			$this->mapper->delete($account);

			// Die App-Config läuft über einen eigenen Cache an der Transaktion
			// vorbei – ein Rollback nähme die Änderung nicht zurück, das Konto
			// wäre wieder da und die Einstellung trotzdem weg.
			$this->transaction->afterCommit(function () use ($id): void {
				$this->sepaDebtorAccount->forgetIfSetTo($id);
				$this->sepaImportSettings->forgetIfSetTo($id);
			});

			$this->audit->log('Konto gelöscht', 'account', $id, [
				'konto' => $account->getNumber() . ' ' . $account->getName(),
				'typ' => $account->getType(),
			]);
		});
	}

	/**
	 * Legt den Kontenrahmen aus einer Vorlage an (nur wenn noch keine Konten
	 * existieren) – ohne Angabe den schlanken Standardrahmen. Siehe
	 * {@see ChartTemplates}.
	 *
	 * @return Account[] alle Konten nach dem Seeding
	 * @throws \InvalidArgumentException bei einer unbekannten Vorlage (dann wird nichts angelegt)
	 */
	public function seedDefaults(string $userId, string $template = ChartTemplates::STANDARD): array {
		if (!ChartTemplates::exists($template)) {
			throw new \InvalidArgumentException($this->l10n->t('Unbekannte Kontenrahmen-Vorlage: %s', [$template]));
		}
		if ($this->mapper->countForUser($userId) > 0) {
			return $this->mapper->findAll($userId);
		}
		$accounts = ChartTemplates::accounts($template);
		// Alles oder nichts: ein halber Kontenrahmen ließe sich nicht mehr aus
		// einer Vorlage anlegen (es gibt ja schon Konten). create() läuft im
		// selben TransactionRunner verschachtelt mit, ohne eigene Transaktion.
		$this->transaction->run(function () use ($userId, $template, $accounts): void {
			foreach ($accounts as $def) {
				$this->create(
					$userId,
					$def['number'],
					$def['name'],
					$def['type'],
					$def['category'],
					$def['isBank'] ?? false,
					null,
					$def['sphere'] ?? null,
					audit: false,
				);
			}
			if ($template === ChartTemplates::STANDARD) {
				$this->audit->log('Standard-Kontenrahmen angelegt', 'account', null, [
					'konten' => count($accounts),
				]);
			} else {
				$this->audit->log('Kontenrahmen aus Vorlage angelegt', 'account', null, [
					'konten' => count($accounts),
					'vorlage' => $template,
				]);
			}
		});
		return $this->mapper->findAll($userId);
	}

	/**
	 * Die Kontenrahmen-Vorlagen für die Auswahl im Start-Assistenten.
	 *
	 * @return list<array{key:string, label:string, description:string, accounts:list<array{number:string, name:string, type:string, sphere:string}>}>
	 */
	public function chartTemplates(): array {
		return ChartTemplates::describe($this->l10n);
	}

	/**
	 * Ordnet mehrere Konten auf einmal einer Sphäre zu (Bulk-Zuordnung für
	 * Bestandsvereine mit vielen Konten).
	 *
	 * @param int[] $accountIds
	 * @return int Anzahl tatsächlich geänderter Konten (fremde/unbekannte IDs werden übersprungen)
	 */
	public function bulkSetSphere(string $userId, array $accountIds, string $sphere): int {
		$validated = $this->validateSphere($sphere);
		return $this->transaction->run(function () use ($userId, $accountIds, $validated): int {
			$count = 0;
			foreach ($accountIds as $id) {
				try {
					$account = $this->mapper->find((int)$id, $userId);
				} catch (DoesNotExistException) {
					continue;
				}
				if ($account->getSphere() === $validated) {
					continue; // nichts zu tun – und nichts zu sperren
				}
				// Dieselbe Festschreibungsprüfung wie beim einzelnen Konto: die
				// Sphärenübersicht eines abgeschlossenen Jahres darf sich nicht
				// nachträglich verschieben. Die Transaktion sorgt dafür, dass ein
				// gesperrtes Konto nicht die halbe Zuordnung stehen lässt.
				$this->evaluationLock->assertOpen($userId, $account->getId(), $account->getNumber() . ' ' . $account->getName(), ['sphere']);
				$account->setSphere($validated);
				$this->mapper->update($account);
				$count++;
			}
			return $count;
		});
	}

	/**
	 * Liefert das erste als Bankkonto markierte Konto.
	 */
	public function getDefaultBankAccount(string $userId): Account {
		$banks = array_values(array_filter($this->mapper->findAll($userId), static fn (Account $a): bool => (bool)$a->getIsBank()));
		if ($banks === []) {
			throw new DoesNotExistException($this->l10n->t('Kein Bankkonto im Kontenrahmen definiert.'));
		}
		return (new BankAccountMatcher($this->normalizer))->fallback($banks);
	}

	/**
	 * Ermittelt das Geldkonto, auf das ein importierter Umsatz gehört.
	 *
	 * Führt der Verein mehrere Bankkonten, entscheidet die IBAN am Geldkonto:
	 * der Umsatz bringt aus dem Auszug das Konto mit, auf dem er gebucht wurde,
	 * als IBAN, als Kontonummer oder als BLZ – siehe {@see BankAccountMatcher}.
	 *
	 * Beide Seiten werden vor dem Vergleich normalisiert. Neu importierte
	 * Umsätze und neu gespeicherte IBANs liegen zwar bereits in Normalform vor,
	 * Umsätze aus der Zeit davor aber nicht – die trügen die Schreibweise der
	 * Bank ("DE12 3456 …") und würden sonst nie treffen.
	 *
	 * Ohne eindeutigen Treffer nimmt die App das erste Bankkonto, das keine Kasse
	 * ist ({@see BankAccountMatcher::fallback()}), solange es
	 * nichts zu vergleichen gibt: nur ein Bankkonto, kein Konto im Umsatz, oder
	 * an keinem Geldkonto eine IBAN – so wie der Standard-Kontenrahmen mit
	 * Bankkonto und Kasse startet. Steht dagegen eine IBAN da und der Umsatz
	 * nennt ein Konto, das zu keinem oder zu mehreren Geldkonten passt,
	 * scheitert die Zuordnung mit einer Erklärung, statt still auf ein
	 * womöglich falsches Konto zu buchen (Issue #154).
	 *
	 * @throws DoesNotExistException ohne Bankkonto im Kontenrahmen
	 * @throws \InvalidArgumentException wenn das genannte Konto keinem Geldkonto eindeutig entspricht
	 */
	public function resolveBankAccount(string $userId, ?string $ownAccount): Account {
		$banks = array_values(array_filter($this->mapper->findAll($userId), static fn (Account $a): bool => (bool)$a->getIsBank()));
		if ($banks === []) {
			throw new DoesNotExistException($this->l10n->t('Kein Bankkonto im Kontenrahmen definiert.'));
		}

		$matcher = new BankAccountMatcher($this->normalizer);
		if ($matcher->isPayPalKey($ownAccount)) {
			// Nur die PayPal-Adressen der Geldkonten zählen – kein Rückfall aufs erste Geldkonto.
			$hits = $matcher->payPalCandidates((string)$ownAccount, $banks);
			if (count($hits) === 1) {
				return $hits[0];
			}
			if ($hits === []) {
				throw new \InvalidArgumentException($this->l10n->t('Der Umsatz gehört zum PayPal-Konto %s. Tragen Sie diese Adresse als PayPal-Adresse am richtigen Geldkonto ein (Tab Konten).', [(string)$ownAccount]));
			}
			throw new \InvalidArgumentException($this->l10n->t('Der Umsatz gehört zum PayPal-Konto %s, das zu mehreren Geldkonten passt (%s). Prüfen Sie die PayPal-Adressen der Geldkonten (Tab Konten).', [
				(string)$ownAccount,
				implode(', ', array_map(static fn (Account $a): string => $a->getNumber() . ' ' . $a->getName(), $hits)),
			]));
		}
		$hits = $matcher->candidates($ownAccount, $banks);
		if (count($hits) === 1) {
			return $hits[0];
		}
		$anyIban = array_filter($banks, fn (Account $a): bool => $this->normalizer->normalizeOwnAccount($a->getIban()) !== null) !== [];
		if (count($banks) === 1 || !$anyIban || !$matcher->identifiesAccount($ownAccount)) {
			return $matcher->fallback($banks);
		}
		if ($hits === []) {
			throw new \InvalidArgumentException($this->l10n->t('Der Umsatz gehört zum Konto %s, das zu keinem Geldkonto passt. Tragen Sie dessen IBAN am richtigen Geldkonto ein (Tab Konten).', [(string)$ownAccount]));
		}
		throw new \InvalidArgumentException($this->l10n->t('Der Umsatz gehört zum Konto %s, das zu mehreren Geldkonten passt (%s). Prüfen Sie die IBANs der Geldkonten (Tab Konten).', [
			(string)$ownAccount,
			implode(', ', array_map(static fn (Account $a): string => $a->getNumber() . ' ' . $a->getName(), $hits)),
		]));
	}

	/**
	 * IBANs eines Auszugs, zu denen der Mensch das Geldkonto nennen soll: es gibt
	 * mehrere Geldkonten, aber noch an keinem eine IBAN. Bisher landeten solche
	 * Umsätze ohne Rückfrage auf dem ersten Geldkonto.
	 *
	 * @param list<?string> $ownAccounts eigene Konten der Umsätze
	 * @return array{ibans: list<string>, accounts: list<array{id:int, number:string, name:string}>, suggestedId: int}|null null, wenn nichts zu fragen ist
	 */
	public function moneyAccountQuestion(string $userId, array $ownAccounts): ?array {
		$banks = array_values(array_filter($this->mapper->findAll($userId), static fn (Account $a): bool => $a->getIsBank() && $a->getActive()));
		foreach ($banks as $bank) {
			if ($this->normalizer->normalizeOwnAccount($bank->getIban()) !== null) {
				return null;
			}
		}
		$ibans = [];
		foreach ($ownAccounts as $ownAccount) {
			$iban = $this->normalizer->normalizeOwnAccount($ownAccount);
			if ($iban !== null && IbanValidator::looksLikeIban($iban)) {
				$ibans[$iban] = true;
			}
		}
		if (count($banks) < 2 || $ibans === []) {
			return null;
		}
		return [
			'ibans' => array_map('strval', array_keys($ibans)),
			'accounts' => array_map(static fn (Account $a): array => ['id' => $a->getId(), 'number' => $a->getNumber(), 'name' => $a->getName()], $banks),
			'suggestedId' => (new BankAccountMatcher($this->normalizer))->fallback($banks)->getId(),
		];
	}

	/**
	 * Trägt die Antworten auf {@see moneyAccountQuestion()} an den Geldkonten ein.
	 *
	 * @param array<string, int> $choices IBAN => Geldkonto
	 * @throws DoesNotExistException wenn ein Konto fehlt
	 * @throws \InvalidArgumentException wenn eine Antwort nicht (mehr) passt
	 */
	public function saveMoneyAccountChoices(string $userId, array $choices): void {
		if (count(array_unique($choices)) !== count($choices)) {
			throw new \InvalidArgumentException($this->l10n->t('Jede IBAN braucht ein eigenes Geldkonto.'));
		}
		foreach ($choices as $iban => $accountId) {
			$account = $this->mapper->find($accountId, $userId);
			$current = $this->normalizer->normalizeOwnAccount($account->getIban());
			if (!$account->getIsBank() || ($current !== null && $current !== $iban)) {
				throw new \InvalidArgumentException($this->l10n->t('Am Konto %s lässt sich diese IBAN nicht eintragen. Bitte die Datei erneut wählen.', [$account->getNumber() . ' ' . $account->getName()]));
			}
			$this->update($accountId, $userId, ['iban' => $iban]);
		}
	}

	/**
	 * Liefert das Eigenkapitalkonto für Eröffnungsbuchungen – legt es bei
	 * Bedarf an.
	 */
	public function getOpeningEquityAccount(string $userId): Account {
		foreach ($this->mapper->findAll($userId) as $account) {
			if ($account->getType() === 'equity') {
				return $account;
			}
		}
		foreach (['0800', '9000', '9001'] as $number) {
			try {
				// Ohne eigenen Protokolleintrag: das Konto entsteht als Nebenwirkung
				// der Eröffnungsbuchung, die sich selbst protokolliert.
				return $this->create($userId, $number, 'Vereinsvermögen (Eröffnung)', 'equity', 'Eigenkapital', false, audit: false);
			} catch (\Throwable) {
				continue;
			}
		}
		throw new UserFacingException($this->l10n->t('Eigenkapitalkonto für Eröffnung konnte nicht angelegt werden.'));
	}

	/**
	 * Setzt Eröffnungssaldo und -datum eines Kontos (Cent).
	 */
	public function setOpeningFields(int $id, string $userId, int $amountCents, ?string $date): Account {
		$account = $this->mapper->find($id, $userId);
		$account->setOpeningBalanceCents($amountCents);
		$account->setOpeningDate($date !== null && $date !== '' ? $date : null);
		return $this->mapper->update($account);
	}

	/** Kurzname (#201): leer = keiner, höchstens 64 Zeichen. */
	private function normalizeShortName(?string $shortName): ?string {
		$shortName = trim((string)$shortName);
		if (mb_strlen($shortName) > 64) {
			throw new \InvalidArgumentException($this->l10n->t('Der Kurzname darf höchstens 64 Zeichen lang sein.'));
		}
		return $shortName !== '' ? $shortName : null;
	}

	/** Beschreibung (#201): leer = keine, höchstens 10 000 Zeichen. */
	private function normalizeDescription(?string $description): ?string {
		$description = trim(str_replace(["\r\n", "\r"], "\n", (string)$description));
		if (mb_strlen($description) > 10000) {
			throw new \InvalidArgumentException($this->l10n->t('Die Beschreibung darf höchstens 10.000 Zeichen lang sein.'));
		}
		return $description !== '' ? $description : null;
	}

	private function validateType(string $type): string {
		$allowed = ['asset', 'liability', 'equity', 'income', 'expense'];
		if (!in_array($type, $allowed, true)) {
			throw new \InvalidArgumentException($this->l10n->t('Ungültiger Kontotyp: %s', [$type]));
		}
		return $type;
	}

	/** '' und null bedeuten beide „nicht zugeordnet" (gespeichert als NULL). */
	/**
	 * '' und null bedeuten beide „keine Kategorie" (gespeichert als NULL) – sonst
	 * hätte ein neu angelegtes Konto ohne Kategorie '' und ein nachträglich
	 * geleertes null, obwohl beides dasselbe meint.
	 */
	private function normalizeCategory(?string $category): ?string {
		if ($category === null) {
			return null;
		}
		$category = trim($category);
		return $category !== '' ? $category : null;
	}

	private function validateSphere(?string $sphere): ?string {
		if ($sphere === null || $sphere === '') {
			return null;
		}
		if (!in_array($sphere, Account::SPHERES, true)) {
			throw new \InvalidArgumentException($this->l10n->t('Ungültige Sphäre: %s', [$sphere]));
		}
		return $sphere;
	}

	/** '' und null bedeuten beide „keine Rücklage" (gespeichert als NULL). */
	private function validateReserveKind(?string $reserveKind): ?string {
		if ($reserveKind === null || $reserveKind === '') {
			return null;
		}
		if (!in_array($reserveKind, Account::RESERVE_KINDS, true)) {
			throw new \InvalidArgumentException($this->l10n->t('Ungültige Rücklagen-Art: %s', [$reserveKind]));
		}
		return $reserveKind;
	}

}
