<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\ReceiptIndex;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\AttachmentMapper;
use OCA\Vereinsbuchhaltung\Db\BankTransactionMapper;
use OCA\Vereinsbuchhaltung\Db\JournalLineMapper;
use OCA\Vereinsbuchhaltung\Db\JournalMapper;
use OCA\Vereinsbuchhaltung\Db\ReceiptIndexMapper;
use OCA\Vereinsbuchhaltung\Db\RuleMapper;
use OCA\Vereinsbuchhaltung\Service\ClubClock;
use OCP\IAppConfig;

/**
 * Kontovorschlag und Firmensuche für die Belegvorbelegung (Spec §5.2, §5.3).
 *
 * Vorgeschlagen werden nur aktive Aufwandskonten; liefert eine Quelle ein
 * anderes Konto, gilt sie als ohne Treffer. Reihenfolge: frühere Buchung mit
 * Beleg derselben Firma, Bankhistorie, Bankregel auf den Empfänger.
 */
class ReceiptAccountSuggester {
	/** Buchungen älter als so viele Monate zählen für die Beleghistorie nicht mehr. */
	private const HISTORY_MONTHS = 24;
	/** So viele Zeichen braucht ein bekannter Name nach der Normalisierung mindestens. */
	private const MIN_VENDOR_KEY_LENGTH = 4;

	public function __construct(
		private ReceiptIndexMapper $index,
		private BankTransactionMapper $bank,
		private AttachmentMapper $attachments,
		private JournalMapper $journals,
		private JournalLineMapper $lines,
		private AccountMapper $accounts,
		private RuleMapper $rules,
		private IAppConfig $config,
		private ClubClock $clock,
	) {
	}

	/**
	 * Bekannte Firmen: aus E-Rechnungen im Index und Zahlungspartner, an die der
	 * Verein gezahlt hat. Ohne Dubletten (nach Normalisierung), ohne Vereinsnamen,
	 * ohne Namen ohne Buchstaben oder unter 4 Zeichen (normalisiert) und ohne
	 * Zahlungspartner, von denen auch Geld eingegangen ist (Mitglieder, eigene
	 * Konten des Vereins).
	 *
	 * @return list<string>
	 */
	public function knownVendors(string $userId): array {
		$club = ReceiptTextFields::normalizeVendor(trim($this->config->getValueString(Application::APP_ID, 'club_name', '')));
		$payers = [];
		foreach ($this->bank->incomingCounterpartyNames($userId) as $payer) {
			$payers[ReceiptTextFields::normalizeVendor($payer)] = true;
		}
		$names = [];
		foreach ($this->index->findAll() as $row) {
			$names[] = (string)$row['facts']->vendor;
		}
		foreach ($this->bank->outgoingCounterpartyHistory($userId) as $row) {
			$names[] = $row['counterparty'];
		}

		$out = [];
		foreach ($names as $name) {
			$name = trim($name);
			$key = ReceiptTextFields::normalizeVendor($name);
			if ($key === $club
				|| mb_strlen($key) < self::MIN_VENDOR_KEY_LENGTH
				|| preg_match('/\p{L}/u', $key) !== 1
				|| isset($payers[$key])) {
				continue;
			}
			$out[$key] ??= $name;
		}
		return array_values($out);
	}

	/**
	 * Der bekannte Name, der im Text vorkommt. Treffen mehrere, gilt der längste
	 * nur, wenn alle anderen in ihm enthalten sind („Muster“ in „Muster Sport
	 * GmbH“); zwei verschiedene Namen (etwa Händler und Hausbank im Fuß) sind
	 * mehrdeutig, dann null.
	 */
	public function findVendor(string $userId, string $text): ?string {
		$hits = array_values(array_filter(
			$this->knownVendors($userId),
			static fn (string $name): bool => ReceiptTextFields::containsName($text, $name),
		));
		if ($hits === []) {
			return null;
		}
		usort($hits, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
		$longest = $hits[0];
		foreach (array_slice($hits, 1) as $other) {
			if (!ReceiptTextFields::containsName($longest, $other)) {
				return null;
			}
		}
		return $longest;
	}

	/**
	 * @return array{id:int, source:'history'|'bank'|'rule'}|null
	 */
	public function suggest(string $userId, ?string $vendor, string $text): ?array {
		$expense = $this->expenseAccountIds($userId);
		if ($expense === []) {
			return null;
		}
		$key = $vendor === null ? '' : ReceiptTextFields::normalizeVendor($vendor);
		if ($key !== '') {
			$id = $this->fromHistory($userId, $key, $expense);
			if ($id !== null) {
				return ['id' => $id, 'source' => 'history'];
			}
			$id = $this->fromBank($userId, $key, $expense);
			if ($id !== null) {
				return ['id' => $id, 'source' => 'bank'];
			}
		}
		$id = $this->fromRules($userId, $vendor, $text, $expense);
		return $id === null ? null : ['id' => $id, 'source' => 'rule'];
	}

	/** @return array<int, true> */
	private function expenseAccountIds(string $userId): array {
		$ids = [];
		foreach ($this->accounts->findAll($userId) as $account) {
			if ($account->getActive() && $account->getType() === 'expense') {
				$ids[(int)$account->getId()] = true;
			}
		}
		return $ids;
	}

	/** @param array<int, true> $expense */
	private function fromHistory(string $userId, string $vendorKey, array $expense): ?int {
		$fileIds = [];
		foreach ($this->index->findAll() as $fileId => $row) {
			$vendor = $row['facts']->vendor;
			if ($vendor !== null && ReceiptTextFields::normalizeVendor($vendor) === $vendorKey) {
				$fileIds[$fileId] = true;
			}
		}
		if ($fileIds === []) {
			return null;
		}

		$journalIds = [];
		foreach ($this->attachments->findLinked($userId) as $attachment) {
			$fileId = $attachment->getFileId();
			if ($fileId !== null && isset($fileIds[$fileId])) {
				$journalIds[$attachment->getJournalId()] = true;
			}
		}
		if ($journalIds === []) {
			return null;
		}

		$since = $this->clock->now()->modify('-' . self::HISTORY_MONTHS . ' months')->format('Y-m-d');
		$recent = [];
		foreach ($this->journals->findByIds($userId, array_keys($journalIds)) as $journalId => $journal) {
			if ($journal->getDate() >= $since) {
				$recent[] = (int)$journalId;
			}
		}
		if ($recent === []) {
			return null;
		}

		// Je Buchung zählt jedes aktive Aufwandskonto einmal, auch wenn sie es auf
		// mehrere Zeilen aufteilt: gezählt werden Buchungen, nicht Zeilen.
		$counts = [];
		foreach ($this->lines->findByJournals($recent) as $lines) {
			$accountIds = [];
			foreach ($lines as $line) {
				if (isset($expense[$line->getAccountId()])) {
					$accountIds[$line->getAccountId()] = true;
				}
			}
			foreach (array_keys($accountIds) as $accountId) {
				$counts[$accountId] = ($counts[$accountId] ?? 0) + 1;
			}
		}
		return self::mostFrequent($counts);
	}

	/** @param array<int, true> $expense */
	private function fromBank(string $userId, string $vendorKey, array $expense): ?int {
		$counts = [];
		foreach ($this->bank->outgoingCounterpartyHistory($userId) as $row) {
			if (isset($expense[$row['contraAccountId']]) && ReceiptTextFields::normalizeVendor($row['counterparty']) === $vendorKey) {
				$counts[$row['contraAccountId']] = ($counts[$row['contraAccountId']] ?? 0) + $row['count'];
			}
		}
		return self::mostFrequent($counts);
	}

	/**
	 * Die erste Empfängerregel (Reihenfolge nach Priorität), deren Wert in Firma
	 * oder Text steht. Verwendungszweck-, IBAN- und Aufteilungsregeln zählen nicht.
	 *
	 * @param array<int, true> $expense
	 */
	private function fromRules(string $userId, ?string $vendor, string $text, array $expense): ?int {
		foreach ($this->rules->findAll($userId) as $rule) {
			if ($rule->getMatchField() !== 'counterparty' || $rule->getPartsList() !== []) {
				continue;
			}
			$value = $rule->getMatchValue();
			if (($vendor !== null && ReceiptTextFields::containsName($vendor, $value)) || ReceiptTextFields::containsName($text, $value)) {
				return isset($expense[$rule->getContraAccountId()]) ? $rule->getContraAccountId() : null;
			}
		}
		return null;
	}

	/**
	 * Das häufigste Konto; bei Gleichstand auf dem ersten Platz null, damit die
	 * nächste Quelle entscheidet, statt nach Kontonummer zu raten.
	 *
	 * @param array<int, int> $counts Konto => Anzahl
	 */
	private static function mostFrequent(array $counts): ?int {
		if ($counts === []) {
			return null;
		}
		$top = max($counts);
		$best = array_keys($counts, $top, true);
		return count($best) === 1 ? (int)$best[0] : null;
	}
}
