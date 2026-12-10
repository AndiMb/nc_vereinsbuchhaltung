<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\CostCenter;

use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\AccountRequiredDimensionMapper;
use OCA\Vereinsbuchhaltung\Service\ClubCurrency;
use OCA\Vereinsbuchhaltung\Service\CostCenterSettings;
use OCP\IL10N;

/**
 * Sperre für fehlende Pflichtangaben bei Handeingabe (Issue #429).
 *
 * Nur die Controller der Handeingabe rufen sie auf: Buchungsdialog, Zuordnen
 * und Aufteilen eines Bankumsatzes, Zuordnung einer Auslage. Automatische
 * Wege (Import-Regeln, Einzüge, Rechnungszahlungen, Importe) gehen bewusst
 * daran vorbei – an einer Vorgabe soll kein Import und kein Einzug scheitern
 * ({@see CostCenterDefaults}); was dort offen bleibt, zeigt der Bericht
 * „Pflichtkonten mit offenem Betrag“.
 *
 * Ohne die Einstellung {@see CostCenterSettings::SETTING_ENFORCE_REQUIRED}
 * bleibt die Pflicht eine Erinnerung, und hier geschieht nichts.
 */
class RequiredDimensionGuard {

	public function __construct(
		private CostCenterSettings $settings,
		private AccountRequiredDimensionMapper $required,
		private AccountMapper $accounts,
		private DimensionService $dimensions,
		private IL10N $l10n,
		private ClubCurrency $currency,
	) {
	}

	/**
	 * Zeilen eines Buchungssatzes (Soll/Haben in Cent) in der Form, die
	 * {@see assert()} prüft.
	 *
	 * @param list<array<string, mixed>> $lines je Zeile `accountId`, `debitCents`,
	 *                                          `creditCents`, optional `allocations`
	 * @param bool $statedOnly nur Zeilen, die `allocations` mitbringen. Beim Ändern
	 *                         heißt ein fehlender Schlüssel „nichts gesagt“: die
	 *                         gespeicherte Verteilung bleibt
	 *                         ({@see AllocationRules::carryOver()}), also gibt es
	 *                         nichts zu beanstanden. Beim Anlegen zählt die Zeile
	 *                         dagegen als nicht zugeordnet.
	 * @return list<array<string, mixed>>
	 */
	public static function journalLines(array $lines, bool $statedOnly): array {
		$out = [];
		foreach ($lines as $line) {
			if ($statedOnly && !array_key_exists('allocations', $line)) {
				continue;
			}
			$out[] = [
				'accountId' => (int)($line['accountId'] ?? 0),
				'amountCents' => max((int)($line['debitCents'] ?? 0), (int)($line['creditCents'] ?? 0)),
				'allocations' => $line['allocations'] ?? [],
			];
		}
		return $out;
	}

	/**
	 * @param list<array<string, mixed>> $lines siehe {@see RequiredAllocationRules::firstGap()}
	 * @throws \InvalidArgumentException wenn einer Zeile eine Pflichtangabe fehlt
	 */
	public function assert(string $userId, array $lines): void {
		if (!$this->settings->enforcesRequired() || $lines === []) {
			return;
		}
		$accountIds = array_values(array_unique(array_map(static fn (array $line): int => (int)($line['accountId'] ?? 0), $lines)));
		$sets = $this->required->findByAccounts($userId, $accountIds);
		if ($sets === []) {
			return;
		}
		// Eine deaktivierte Dimension lässt sich nicht neu zuordnen, kann also
		// auch nicht verlangt werden; ein Bestandskonto trägt keine Verteilung.
		$inactive = $this->dimensions->inactiveIds($userId);
		$labels = [];
		$requiredByAccount = [];
		foreach ($this->accounts->findAll($userId) as $account) {
			$id = (int)$account->getId();
			if (!isset($sets[$id]) || !$account->canCarryCostCenter()) {
				continue;
			}
			$requiredByAccount[$id] = array_values(array_diff($sets[$id], $inactive));
			$labels[$id] = trim($account->getNumber() . ' ' . $account->getName());
		}
		$gap = RequiredAllocationRules::firstGap($lines, $requiredByAccount, $this->dimensions->valueDimensions($userId));
		if ($gap === null) {
			return;
		}
		throw new \InvalidArgumentException($this->l10n->t(
			'Für das Konto „%1$s“ ist die Angabe „%2$s“ verpflichtend; %3$s sind noch nicht zugeordnet.',
			[
				$labels[$gap['accountId']] ?? '',
				$this->dimensions->label($this->dimensions->resolve($userId, $gap['dimensionId']), false),
				$this->currency->format($gap['missingCents']),
			],
		));
	}
}
