<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenterMapper;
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
 * Auflisten, Zurückziehen und Verwerfen.
 *
 * Ein Vorschlag ist nur ein Merkzettel an der Zuordnungsliste. Dieser Dienst
 * schreibt weder Buchungen noch Bankumsätze; „gebucht“ markiert später die
 * Buchungslogik selbst, in derselben Transaktion wie die Buchung.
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
	) {
	}

	/**
	 * Legt einen Vorschlag an oder ersetzt den offenen mit derselben Referenz.
	 * Gebuchte und verworfene bleiben unverändert (auch in festgeschriebenen
	 * Jahren): die erneute Lieferung ist dann nur eine Bestätigung.
	 *
	 * @param array<string,mixed> $input Felder wie in der API
	 * @return array{proposal: Proposal, created: bool}
	 * @throws ProposalValidationException
	 * @throws ProposalLimitException
	 * @throws \OCA\Vereinsbuchhaltung\Exception\PeriodClosedException
	 */
	public function upsert(string $userId, array $input, string $actor): array {
		// Wiederholung bei Unique-Verletzung: zwei gleichzeitige Lieferungen
		// derselben neuen Referenz – die zweite findet beim Wiederholen die Zeile.
		return $this->transaction->runWithRetry(function () use ($userId, $input, $actor): array {
			$fields = $this->validate($userId, $input);

			$existing = $this->proposals->findByRef($userId, $fields['externalRef']);
			if ($existing !== null && $existing->getStatus() !== Proposal::STATUS_OPEN) {
				return ['proposal' => $existing, 'created' => false];
			}

			$this->periods->assertOpen($userId, $fields['date']);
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
				return ['proposal' => $proposal, 'created' => true];
			}

			$this->fill($existing, $fields, $now);
			if ($this->proposals->updateIfOpen($existing) === 0) {
				// Inzwischen gebucht oder verworfen (z. B. in einer gleichzeitigen
				// Buchung): der aktuelle Stand bleibt unverändert.
				$current = $this->proposals->findByRef($userId, $fields['externalRef']);
				if ($current === null) {
					throw new ConflictException($this->l10n->t('Der Vorschlag wurde inzwischen geändert.'));
				}
				return ['proposal' => $current, 'created' => false];
			}
			$this->log('Vorschlag ersetzt', $existing, $actor);
			return ['proposal' => $existing, 'created' => false];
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

	private function log(string $action, Proposal $proposal, ?string $actor = null): void {
		$this->audit->log($action, 'proposal', $proposal->getId(), [
			'externalRef' => $proposal->getExternalRef(),
			'amount' => $proposal->getAmountCents() / 100,
			'source' => $proposal->getSource(),
		], $actor);
	}

	/**
	 * @param array<string,mixed> $in
	 * @return array{externalRef:string, date:string, amountCents:int, description:string, accountId:?int, costCenterId:?int, group:?string, source:?string, fileId:?int}
	 * @throws ProposalValidationException
	 */
	private function validate(string $userId, array $in): array {
		$ref = $in['externalRef'] ?? null;
		if (!is_string($ref) || !mb_check_encoding($ref, 'UTF-8') || trim($ref) === '' || mb_strlen($ref) > 190) {
			throw $this->invalid('externalRef', $this->l10n->t('Pflichtfeld, 1 bis 190 Zeichen.'));
		}

		$date = $in['date'] ?? null;
		if (!is_string($date) || preg_match('/^(\d{4})-(\d{2})-(\d{2})\z/D', $date, $m) !== 1
			|| !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
			throw $this->invalid('date', $this->l10n->t('Erwartet wird ein gültiges Datum im Format JJJJ-MM-TT.'));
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
