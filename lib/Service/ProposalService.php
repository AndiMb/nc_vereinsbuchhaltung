<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\BankTransaction;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenterMapper;
use OCA\Vereinsbuchhaltung\Db\JournalMapper;
use OCA\Vereinsbuchhaltung\Db\Proposal;
use OCA\Vereinsbuchhaltung\Db\ProposalMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Exception\ConflictException;
use OCA\Vereinsbuchhaltung\Exception\ProposalLimitException;
use OCA\Vereinsbuchhaltung\Exception\ProposalValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;

/**
 * Buchungsvorschläge anderer Apps (#321): Prüfung, Anlegen/Ersetzen,
 * Auflisten, Zurückziehen, Verwerfen, als gebucht markieren und wieder öffnen.
 *
 * Ein Vorschlag ist nur ein Merkzettel an der Zuordnungsliste. Dieser Dienst
 * schreibt weder Buchungen noch Bankumsätze; {@see markBooked()} und
 * {@see reopenForJournal()} ruft die Buchungslogik selbst auf, in derselben
 * Transaktion wie die Buchung.
 */
class ProposalService {

	public const MAX_OPEN = 500;
	public const MAX_LIST = 500;
	public const MAX_AMOUNT_CENTS = 100_000_000_000;

	public function __construct(
		private ProposalMapper $proposals,
		private AccountMapper $accounts,
		private BookingCostCenterMapper $costCenters,
		private CostCenterSettings $costCenterSettings,
		private PeriodService $periods,
		private TransactionRunner $transaction,
		private AuditService $audit,
		private IL10N $l10n,
		private JournalMapper $journals,
	) {
	}

	/**
	 * Legt einen Vorschlag an oder ersetzt den offenen mit derselben Referenz.
	 * Gebuchte und verworfene bleiben unverändert (auch in festgeschriebenen
	 * Jahren): die erneute Lieferung ist dann nur eine Bestätigung. Geprüft
	 * wird in diesem Fall nur die Referenz – die übrigen Felder könnten heute
	 * ungültig sein (etwa ein inzwischen deaktiviertes Konto), und die
	 * Bestätigung soll trotzdem 200 bleiben. Eine unveränderte Lieferung eines
	 * offenen Vorschlags schreibt und protokolliert nichts; sein Stand
	 * (`updatedAt`) bleibt, ein offener Buchungsdialog damit gültig.
	 *
	 * @param array<string,mixed> $input Felder wie in der API
	 * @return array{proposal: Proposal, created: bool, changed: bool}
	 * @throws ProposalValidationException
	 * @throws ProposalLimitException
	 * @throws ConflictException wenn der Vorschlag beim Ersetzen verschwunden ist
	 * @throws \OCA\Vereinsbuchhaltung\Exception\PeriodClosedException
	 */
	public function upsert(string $userId, array $input, string $actor): array {
		// Wiederholung bei Unique-Verletzung: zwei gleichzeitige Lieferungen
		// derselben neuen Referenz – die zweite findet beim Wiederholen die Zeile.
		return $this->transaction->runWithRetry(function () use ($userId, $input, $actor): array {
			$ref = $this->validateRef($input['externalRef'] ?? null);

			$existing = $this->proposals->findByRef($userId, $ref);
			if ($existing !== null && $existing->getStatus() !== Proposal::STATUS_OPEN) {
				return ['proposal' => $existing, 'created' => false, 'changed' => false];
			}

			$fields = $this->validate($userId, $input, $ref);
			$this->periods->assertOpen($userId, $fields['date']);
			if ($existing !== null && $this->sameContent($existing, $fields)) {
				return ['proposal' => $existing, 'created' => false, 'changed' => false];
			}
			$now = new \DateTime(); // UTC (#263)

			if ($existing === null) {
				if ($this->proposals->countOpen($userId) >= self::MAX_OPEN) {
					throw new ProposalLimitException($this->l10n->t('Es sind bereits %d offene Vorschläge vorhanden.', [self::MAX_OPEN]));
				}
				$proposal = new Proposal();
				$proposal->setUserId($userId);
				$proposal->setExternalRef($fields['externalRef']);
				$proposal->setStatus(Proposal::STATUS_OPEN);
				$proposal->setCreatedBy($actor);
				$proposal->setCreatedAt($now);
				$this->fill($proposal, $fields, $now);
				$proposal = $this->proposals->insert($proposal);
				$this->log('Vorschlag angelegt', $proposal, $actor);
				return ['proposal' => $proposal, 'created' => true, 'changed' => true];
			}

			// Der Stand (updatedAt, Sekundengenauigkeit) muss sich sichtbar
			// ändern, auch beim Ersetzen in derselben Sekunde wie der vorige
			// Schreibvorgang – sonst hielte markBooked() den alten Stand für aktuell.
			$previous = $existing->getUpdatedAt();
			if ($previous instanceof \DateTime) {
				$minimum = (clone $previous)->modify('+1 second');
				if ($minimum > $now) {
					$now = $minimum;
				}
			}
			$this->fill($existing, $fields, $now);
			if ($this->proposals->updateIfOpen($existing) === 0) {
				// Inzwischen gebucht oder verworfen (z. B. in einer gleichzeitigen
				// Buchung): der aktuelle Stand bleibt unverändert.
				$current = $this->proposals->findByRef($userId, $fields['externalRef']);
				if ($current === null) {
					throw new ConflictException($this->l10n->t('Der Vorschlag wurde inzwischen geändert.'));
				}
				return ['proposal' => $current, 'created' => false, 'changed' => false];
			}
			$this->log('Vorschlag ersetzt', $existing, $actor);
			return ['proposal' => $existing, 'created' => false, 'changed' => true];
		});
	}

	/**
	 * @return list<Proposal>
	 * @throws ProposalValidationException
	 */
	public function list(string $userId, ?string $externalRef, ?string $status): array {
		if ($status !== null && !in_array($status, Proposal::STATUSES, true)) {
			throw new ProposalValidationException('status', $this->l10n->t('Erlaubt sind open, booked und dismissed.'));
		}
		return $this->proposals->findFiltered($userId, $externalRef, $status, self::MAX_LIST);
	}

	/** @return list<Proposal> */
	public function listOpen(string $userId): array {
		return $this->proposals->findFiltered($userId, null, Proposal::STATUS_OPEN, self::MAX_LIST);
	}

	/**
	 * @throws DoesNotExistException
	 * @throws ConflictException
	 */
	public function withdraw(string $userId, string $externalRef): void {
		$this->transaction->run(function () use ($userId, $externalRef): void {
			$proposal = $this->proposals->findByRef($userId, $externalRef);
			if ($proposal === null) {
				throw new DoesNotExistException('Vorschlag nicht gefunden');
			}
			if ($proposal->getStatus() !== Proposal::STATUS_OPEN) {
				throw new ConflictException($this->l10n->t('Nur offene Vorschläge können zurückgezogen werden.'));
			}
			if ($this->proposals->deleteIfOpen($proposal) === 0) {
				$this->failStale($this->proposals->findByRef($userId, $externalRef));
			}
			$this->log('Vorschlag zurückgezogen', $proposal);
		});
	}

	/**
	 * @throws DoesNotExistException
	 * @throws ConflictException
	 */
	public function dismiss(string $userId, int $id): Proposal {
		return $this->transaction->run(function () use ($userId, $id): Proposal {
			$proposal = $this->proposals->find($id, $userId);
			if ($proposal->getStatus() !== Proposal::STATUS_OPEN) {
				throw new ConflictException($this->l10n->t('Nur offene Vorschläge können verworfen werden.'));
			}
			$proposal->setStatus(Proposal::STATUS_DISMISSED);
			$proposal->setUpdatedAt(new \DateTime());
			if ($this->proposals->updateIfOpen($proposal) === 0) {
				// find() wirft DoesNotExistException, wenn die Zeile verschwunden ist.
				$this->failStale($this->proposals->find($id, $userId));
			}
			$this->log('Vorschlag verworfen', $proposal);
			return $proposal;
		});
	}

	/**
	 * Markiert Vorschläge als durch diese Buchung erfüllt.
	 *
	 * Öffnet keine eigene Transaktion: aufgerufen wird aus der Buchungslogik
	 * ({@see BookingService::assignParts()}, {@see JournalService::createBookingLines()})
	 * innerhalb ihrer Transaktion. Jede Ausnahme hier rollt deshalb die ganze
	 * Buchung zurück – gebucht wird nur, wenn alle Vorschläge mitgehen.
	 *
	 * @param list<int> $proposalIds
	 * @param BankTransaction|null $tx die zugeordnete Bankzeile; sie muss auf
	 *                                 diese Buchung zeigen und ihr Betrag der Summe der Vorschläge entsprechen
	 * @param array<mixed>|null $versions Stand je Vorschlag, den der Buchhalter vor
	 *                                    sich hatte (`updatedAt` der internen Liste, {@see Proposal::version()}),
	 *                                    genau ein Eintrag je Kennung. null = ohne Prüfung des Stands (andere
	 *                                    Aufrufer, „Rückgängig“).
	 * @throws \InvalidArgumentException bei ungültigen Kennungen oder Ständen, fremder
	 *                                   oder unbekannter Buchung oder abweichender Summe
	 * @throws ConflictException wenn ein Vorschlag fehlt, nicht mehr offen ist
	 *                           oder inzwischen ersetzt wurde
	 */
	public function markBooked(string $userId, array $proposalIds, int $journalId, ?BankTransaction $tx = null, ?array $versions = null): void {
		if ($proposalIds === []) {
			throw new \InvalidArgumentException($this->l10n->t('Es wurde kein Vorschlag angegeben.'));
		}
		foreach ($proposalIds as $id) {
			if (!is_int($id) || $id < 1) {
				throw new \InvalidArgumentException($this->l10n->t('Ungültige Vorschlagskennung.'));
			}
		}
		if (count(array_unique($proposalIds)) !== count($proposalIds)) {
			throw new \InvalidArgumentException($this->l10n->t('Ein Vorschlag wurde mehrfach angegeben.'));
		}
		if ($versions !== null) {
			$this->assertVersions($proposalIds, $versions);
		}
		if ($tx !== null && $tx->getJournalId() !== $journalId) {
			throw new \InvalidArgumentException($this->l10n->t('Die Bankzeile gehört nicht zu dieser Buchung.'));
		}
		try {
			$this->journals->find($journalId, $userId);
		} catch (DoesNotExistException) {
			throw new \InvalidArgumentException($this->l10n->t('Buchung nicht gefunden'));
		}

		$stale = new ConflictException($this->l10n->t('Ein Vorschlag wurde inzwischen geändert, gebucht oder zurückgezogen. Bitte neu laden.'));
		$byId = [];
		foreach ($this->proposals->findByIds($userId, $proposalIds) as $proposal) {
			$byId[(int)$proposal->getId()] = $proposal;
		}
		$sum = 0;
		foreach ($proposalIds as $id) {
			$proposal = $byId[$id] ?? null;
			if ($proposal === null || $proposal->getStatus() !== Proposal::STATUS_OPEN) {
				throw $stale;
			}
			// Über die Schnittstelle ersetzt, während der Dialog offen war: der
			// Buchhalter hätte einen anderen Inhalt gebucht als den, der jetzt gilt.
			if ($versions !== null && $proposal->version() !== $versions[$id]) {
				throw $stale;
			}
			$sum += $proposal->getAmountCents();
		}
		if ($tx !== null && $sum !== $tx->getAmountCents()) {
			throw new \InvalidArgumentException($this->l10n->t('Die Summe der Vorschläge entspricht nicht dem Betrag der Bankzeile.'));
		}

		$now = new \DateTime(); // UTC (#263)
		$marked = [];
		foreach ($proposalIds as $id) {
			$proposal = $byId[$id];
			// Der gelesene (und oben verglichene) Stand, bevor er überschrieben wird.
			$expected = $versions !== null ? clone $proposal->getUpdatedAt() : null;
			$proposal->setStatus(Proposal::STATUS_BOOKED);
			$proposal->setJournalId($journalId);
			$proposal->setUpdatedAt($now);
			// Bedingt schreiben: ein gleichzeitiges Verwerfen, Zurückziehen oder
			// Buchen seit dem Lesen lässt die ganze Buchung scheitern, statt den
			// Vorschlag zu überschreiben oder ein zweites Mal zu markieren. Mit
			// Stand ebenso ein Ersetzen über die Schnittstelle seit dem Lesen –
			// der Vergleich oben fängt nur, was vor dem Lesen geschah.
			if ($this->proposals->updateIfOpen($proposal, $expected) === 0) {
				throw $stale;
			}
			$marked[] = $proposal;
		}
		foreach ($marked as $proposal) {
			$this->log('Vorschlag gebucht', $proposal, null, ['journalId' => $journalId]);
		}
	}

	/**
	 * Genau ein Stand je Kennung, jeder im Format von {@see Proposal::version()}.
	 *
	 * @param list<int> $proposalIds
	 * @param array<mixed> $versions
	 * @throws \InvalidArgumentException
	 */
	private function assertVersions(array $proposalIds, array $versions): void {
		$invalid = new \InvalidArgumentException($this->l10n->t('Ungültiger Stand eines Vorschlags.'));
		if (count($versions) !== count($proposalIds)) {
			throw $invalid;
		}
		foreach ($proposalIds as $id) {
			$version = $versions[$id] ?? null;
			if (!is_string($version) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00\z/D', $version) !== 1) {
				throw $invalid;
			}
		}
	}

	/**
	 * Öffnet die Vorschläge wieder, die diese Buchung erfüllt hat – aufgerufen,
	 * wo der Buchungssatz verschwindet (Löschen, Aufheben oder Neu-Zuordnung
	 * der Bankzeile). Keine eigene Transaktion, siehe {@see markBooked()}.
	 *
	 * @return list<int> Kennungen der wieder geöffneten Vorschläge
	 */
	public function reopenForJournal(string $userId, int $journalId): array {
		$now = new \DateTime(); // UTC (#263)
		$reopened = [];
		foreach ($this->proposals->findByJournal($userId, $journalId) as $proposal) {
			if ($proposal->getStatus() !== Proposal::STATUS_BOOKED) {
				continue;
			}
			$proposal->setStatus(Proposal::STATUS_OPEN);
			$proposal->setJournalId(null);
			$proposal->setUpdatedAt($now);
			$this->proposals->update($proposal);
			$this->log('Vorschlag wieder offen', $proposal, null, ['journalId' => $journalId]);
			$reopened[] = (int)$proposal->getId();
		}
		return $reopened;
	}

	/**
	 * Die bedingte Änderung hat keine Zeile getroffen: der Vorschlag ist nicht
	 * mehr offen oder gelöscht.
	 *
	 * @throws DoesNotExistException
	 * @throws ConflictException
	 */
	private function failStale(?Proposal $current): never {
		if ($current === null) {
			throw new DoesNotExistException('Vorschlag nicht gefunden');
		}
		throw new ConflictException($this->l10n->t('Der Vorschlag wurde inzwischen geändert.'));
	}

	/** @return list<array{id:int, number:string, name:string, type:string}> */
	public function accounts(string $userId): array {
		$rows = [];
		foreach ($this->accounts->findAll($userId) as $account) {
			if ($account->getActive() && $account->canCarryCostCenter()) {
				$rows[] = [
					'id' => (int)$account->getId(),
					'number' => (string)$account->getNumber(),
					'name' => (string)$account->getName(),
					'type' => (string)$account->getType(),
				];
			}
		}
		usort($rows, static fn (array $a, array $b): int => strnatcmp($a['number'], $b['number']));
		return $rows;
	}

	/** @return list<array{id:int, code:string, name:string}> */
	public function costCenters(string $userId): array {
		if (!$this->costCenterSettings->isEnabled()) {
			return [];
		}
		$rows = [];
		foreach ($this->costCenters->findAll($userId) as $costCenter) {
			if ($costCenter->getActive()) {
				$rows[] = [
					'id' => (int)$costCenter->getId(),
					'code' => (string)$costCenter->getCode(),
					'name' => (string)$costCenter->getName(),
				];
			}
		}
		return $rows;
	}

	/**
	 * Trägt der offene Vorschlag schon genau diese Daten?
	 *
	 * @param array{externalRef:string, date:string, amountCents:int, description:string, accountId:?int, costCenterId:?int, group:?string, source:?string, fileId:?int} $fields
	 */
	private function sameContent(Proposal $proposal, array $fields): bool {
		return $proposal->getProposalDate() === $fields['date']
			&& $proposal->getAmountCents() === $fields['amountCents']
			&& $proposal->getDescription() === $fields['description']
			&& $proposal->getAccountId() === $fields['accountId']
			&& $proposal->getCostCenterId() === $fields['costCenterId']
			&& $proposal->getGroupKey() === $fields['group']
			&& $proposal->getSource() === $fields['source']
			&& $proposal->getFileId() === $fields['fileId'];
	}

	/**
	 * @param array<string,mixed> $fields
	 */
	private function fill(Proposal $proposal, array $fields, \DateTime $now): void {
		$proposal->setProposalDate($fields['date']);
		$proposal->setAmountCents($fields['amountCents']);
		$proposal->setDescription($fields['description']);
		$proposal->setAccountId($fields['accountId']);
		$proposal->setCostCenterId($fields['costCenterId']);
		$proposal->setGroupKey($fields['group']);
		$proposal->setSource($fields['source']);
		$proposal->setFileId($fields['fileId']);
		$proposal->setUpdatedAt($now);
	}

	/**
	 * Protokolleintrag mit Text, Referenz, Betrag und – wenn gesetzt – Quelle;
	 * den Text unter `description` wie bei Buchungen, damit das Protokoll ihn zeigt.
	 *
	 * @param array<string,mixed> $extra
	 */
	private function log(string $action, Proposal $proposal, ?string $actor = null, array $extra = []): void {
		$this->audit->log($action, 'proposal', $proposal->getId(), [
			'description' => $proposal->getDescription(),
			'externalRef' => $proposal->getExternalRef(),
			'amount' => $proposal->getAmountCents() / 100,
			...($proposal->getSource() !== null ? ['source' => $proposal->getSource()] : []),
		] + $extra, $actor);
	}

	/**
	 * Die Referenz: 1 bis 190 Zeichen UTF-8, ohne Leerraum am Anfang oder Ende.
	 * Datenbanken vergleichen "a" und "a " nicht einheitlich (je nach System
	 * und Sortierfolge zählen Leerzeichen am Ende mit oder nicht) – eine solche
	 * Referenz fände ihren Vorschlag je nach Datenbank wieder oder nicht.
	 *
	 * @throws ProposalValidationException
	 */
	private function validateRef(mixed $ref): string {
		if (!is_string($ref) || !mb_check_encoding($ref, 'UTF-8') || trim($ref) === '' || trim($ref) !== $ref || mb_strlen($ref) > 190) {
			throw $this->invalid('externalRef', $this->l10n->t('Pflichtfeld, 1 bis 190 Zeichen, ohne Leerzeichen am Anfang oder Ende.'));
		}
		return $ref;
	}

	/**
	 * @param array<string,mixed> $in
	 * @param string $ref bereits geprüft ({@see validateRef()})
	 * @return array{externalRef:string, date:string, amountCents:int, description:string, accountId:?int, costCenterId:?int, group:?string, source:?string, fileId:?int}
	 * @throws ProposalValidationException
	 */
	private function validate(string $userId, array $in, string $ref): array {
		// Jahre 2000 bis 2100: ein Tippfehler im Jahr (0202 statt 2025) fällt so
		// gleich bei der Lieferung auf und nicht erst beim Buchen.
		$date = $in['date'] ?? null;
		if (!is_string($date) || preg_match('/^(\d{4})-(\d{2})-(\d{2})\z/D', $date, $m) !== 1
			|| !checkdate((int)$m[2], (int)$m[3], (int)$m[1]) || (int)$m[1] < 2000 || (int)$m[1] > 2100) {
			throw $this->invalid('date', $this->l10n->t('Erwartet wird ein gültiges Datum im Format JJJJ-MM-TT, Jahr 2000 bis 2100.'));
		}

		$amount = self::wholeNumber($in['amountCents'] ?? null);
		if ($amount === null || $amount === 0 || abs($amount) > self::MAX_AMOUNT_CENTS) {
			throw $this->invalid('amountCents', $this->l10n->t('Erwartet wird eine ganze Zahl ungleich 0 (Cent), höchstens 100000000000.'));
		}

		$description = $in['description'] ?? null;
		if (!is_string($description) || !mb_check_encoding($description, 'UTF-8') || trim($description) === '' || mb_strlen(trim($description)) > 255) {
			throw $this->invalid('description', $this->l10n->t('Pflichtfeld, 1 bis 255 Zeichen.'));
		}

		$accountId = null;
		$account = null;
		if (($in['accountId'] ?? null) !== null) {
			$accountId = self::wholeNumber($in['accountId']);
			$account = null;
			if ($accountId !== null) {
				try {
					$account = $this->accounts->find($accountId, $userId);
				} catch (DoesNotExistException) {
					$account = null;
				}
			}
			if (!$account instanceof Account || !$account->getActive() || !$account->canCarryCostCenter()) {
				throw $this->invalid('accountId', $this->l10n->t('Erwartet wird ein aktives Ertrags- oder Aufwandskonto dieses Buchs.'));
			}
		}

		$costCenterId = null;
		if (($in['costCenterId'] ?? null) !== null) {
			$costCenterId = self::wholeNumber($in['costCenterId']);
			$valid = $costCenterId !== null && $account instanceof Account
				&& $this->costCenterSettings->isEnabled() && $account->canCarryCostCenter();
			if ($valid) {
				try {
					$valid = $this->costCenters->find($costCenterId, $userId)->getActive();
				} catch (DoesNotExistException) {
					$valid = false;
				}
			}
			if (!$valid) {
				throw $this->invalid('costCenterId', $this->l10n->t('Erwartet wird ein aktiver Kostenstellenwert; nur mit eingeschalteten Kostenstellen und zusammen mit einem Ertrags- oder Aufwandskonto.'));
			}
		}

		$group = $this->optionalText($in['group'] ?? null, 'group', 190);
		$source = $this->optionalText($in['source'] ?? null, 'source', 64);

		$fileId = null;
		if (($in['fileId'] ?? null) !== null) {
			$fileId = self::wholeNumber($in['fileId']);
			if ($fileId === null || $fileId < 1) {
				throw $this->invalid('fileId', $this->l10n->t('Erwartet wird eine positive ganze Zahl.'));
			}
		}

		return [
			'externalRef' => $ref,
			'date' => $date,
			'amountCents' => $amount,
			'description' => trim($description),
			'accountId' => $accountId,
			'costCenterId' => $costCenterId,
			'group' => $group,
			'source' => $source,
			'fileId' => $fileId,
		];
	}

	private function optionalText(mixed $value, string $field, int $max): ?string {
		if ($value === null) {
			return null;
		}
		if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen(trim($value)) > $max) {
			throw $this->invalid($field, $this->l10n->t('Höchstens %d Zeichen.', [$max]));
		}
		$value = trim($value);
		return $value === '' ? null : $value;
	}

	/** Ganzzahl oder Ziffern-Zeichenkette (Formular-POST); alles andere, auch Fließkomma und bool, ist null. */
	private static function wholeNumber(mixed $value): ?int {
		if (is_int($value)) {
			return $value;
		}
		if (is_string($value) && preg_match('/^-?\d{1,12}\z/D', $value) === 1) {
			return (int)$value;
		}
		return null;
	}

	private function invalid(string $field, string $message): ProposalValidationException {
		return new ProposalValidationException($field, $message);
	}
}
