<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\Export;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\BudgetMapper;
use OCA\Vereinsbuchhaltung\Db\JournalLineMapper;
use OCA\Vereinsbuchhaltung\Service\BrandingService;
use OCA\Vereinsbuchhaltung\Service\ClubClock;
use OCA\Vereinsbuchhaltung\Service\ClubCurrency;
use OCA\Vereinsbuchhaltung\Service\LedgerAggregator;
use OCA\Vereinsbuchhaltung\Service\PeriodService;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IURLGenerator;

/**
 * Der Kurzbericht für die Vorstandssitzung.
 *
 * Anders als der Kassenbericht ist er nicht jahres-, sondern stichtagsbezogen:
 * „was ist seit der letzten Sitzung passiert". Deshalb Kontostände statt
 * Vermögensübersicht, Bewegungen statt Jahresrechnung, und vom Finanzplan nur
 * die Summenzeile – mit der vollen Tabelle wäre es kein Kurzbericht mehr.
 *
 * Optional im Corporate Design des Vereins (Logo und Akzentfarbe, siehe
 * {@see BrandingService}); der Kassenbericht bleibt bewusst schlicht.
 */
class KurzberichtRenderer {

	public function __construct(
		private AccountMapper $accountMapper,
		private JournalLineMapper $lineMapper,
		private BudgetMapper $budgetMapper,
		private PeriodService $periods,
		private BrandingService $branding,
		private IAppConfig $config,
		private IURLGenerator $urlGenerator,
		private IL10N $l10n,
		private ClubClock $clock,
		private ClubCurrency $currency,
	) {
	}

	/**
	 * Stichtag prüfen: unbrauchbare oder in der Zukunft liegende Angaben fallen
	 * auf $fallback zurück (den Beginn des laufenden Geschäftsjahres), damit der
	 * Bericht immer einen sinnvollen Zeitraum zeigt statt einer leeren Tabelle.
	 *
	 * Den Rückfallwert reicht der Aufrufer herein, damit diese Prüfung eine
	 * reine Datumsrechnung bleibt und nicht selbst Zeiträume nachschlagen muss.
	 */
	public function normalizeSince(?string $since, string $today, string $fallback): string {
		if ($since === null || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $since) || $since >= $today) {
			return $fallback;
		}
		return $since;
	}

	public function render(string $userId, ?string $since = null): string {
		$today = $this->clock->today();
		$period = $this->periods->current($userId);
		$since = $this->normalizeSince($since, $today, $period->getStartDate());
		$beforeSince = (new \DateTimeImmutable($since))->modify('-1 day')->format('Y-m-d');

		$accounts = $this->accountMapper->findAll($userId);
		// Ergebnis ohne Eröffnungsbuchungen, Bestände (darunter) mit ihnen (#393).
		$moveSums = $this->lineMapper->sumResultByAccount($userId, $since, $today);
		$cumStart = $this->lineMapper->sumByAccount($userId, null, $beforeSince);
		$cumEnd = $this->lineMapper->sumByAccount($userId, null, $today);

		$vermoegen = LedgerAggregator::wealthRows($accounts, $cumStart, $cumEnd);
		$erfolg = LedgerAggregator::incomeExpense($accounts, $moveSums);

		// Der Finanzplan gehört zum laufenden Geschäftsjahr, nicht zum frei
		// gewählten Stichtag: verglichen wird der Plan mit dem Ist seit
		// Zeitraumbeginn, sonst stünde neben dem Jahresplan ein Teil-Ist.
		$plan = $this->budgetMapper->findByPeriod($userId, (int)$period->getId());
		$soll = null;
		if ($plan !== []) {
			$periodMoveSums = $this->lineMapper->sumResultByAccount($userId, $period->getStartDate(), $today);
			$soll = LedgerAggregator::planActual($accounts, $periodMoveSums, $plan);
		}

		$clubName = $this->config->getValueString(Application::APP_ID, 'club_name', '');
		$accent = PrintableReportPage::accentColor($this->config->getValueString(Application::APP_ID, 'brand_color', ''));
		$logoUrl = $this->branding->hasLogo()
			? $this->urlGenerator->linkToRoute('vereinsbuchhaltung.branding.view')
			: null;
		$title = ($clubName !== '' ? $clubName . ' – ' : '') . $this->l10n->t('Kurzbericht zur Vorstandssitzung');

		$h = PrintableReportPage::printHint($this->l10n->t('Zum Drucken oder Als-PDF-Speichern: <strong>Strg+P</strong> (Mac: ⌘P) im Browser.'));
		$h .= PrintableReportPage::header(
			$logoUrl,
			$clubName,
			$this->l10n->t('Kurzbericht zur Vorstandssitzung'),
			$this->l10n->t('Zeitraum seit %s · Erstellt am %s', [ReportFormat::date($since), ReportFormat::date($today)]),
		);
		$h .= $this->balanceSection($vermoegen, $beforeSince);
		$h .= $this->movementSection($erfolg, $since);
		if ($soll !== null) {
			$h .= $this->planSummarySection($soll, $period->getLabel());
		}

		return PrintableReportPage::document($title, $h, $accent);
	}

	/** @param array{rows: list<array{account:mixed, start:int, end:int}>, startCents:int, endCents:int} $vermoegen */
	private function balanceSection(array $vermoegen, string $beforeSince): string {
		$h = '<section><h2>' . $this->l10n->t('Kontostände (Geldkonten)') . '</h2><table>';
		$h .= '<tr><th>' . $this->l10n->t('Konto') . '</th><th class="num">' . $this->l10n->t('Bestand %s', [ReportFormat::date($beforeSince)])
			. '</th><th class="num">' . $this->l10n->t('Bestand heute') . '</th><th class="num">' . $this->l10n->t('Veränderung') . '</th></tr>';
		foreach ($vermoegen['rows'] as $row) {
			$label = trim($row['account']->getNumber() . ' ' . $row['account']->getName());
			$h .= '<tr><td>' . PrintableReportPage::escape($label) . '</td>'
				. '<td class="num">' . ReportFormat::cents($row['start'], $this->currency->symbol()) . '</td>'
				. '<td class="num">' . ReportFormat::cents($row['end'], $this->currency->symbol()) . '</td>'
				. '<td class="num">' . ReportFormat::cents($row['end'] - $row['start'], $this->currency->symbol()) . '</td></tr>';
		}
		$h .= '<tr class="sum"><td>' . $this->l10n->t('Gesamt') . '</td>'
			. '<td class="num">' . ReportFormat::cents($vermoegen['startCents'], $this->currency->symbol()) . '</td>'
			. '<td class="num">' . ReportFormat::cents($vermoegen['endCents'], $this->currency->symbol()) . '</td>'
			. '<td class="num">' . ReportFormat::cents($vermoegen['endCents'] - $vermoegen['startCents'], $this->currency->symbol()) . '</td></tr>';
		return $h . '</table></section>';
	}

	/** @param array<string, mixed> $erfolg aus LedgerAggregator::incomeExpense() */
	private function movementSection(array $erfolg, string $since): string {
		$h = '<section><h2>' . $this->l10n->t('Bewegungen seit %s', [ReportFormat::date($since)]) . '</h2><table>';
		$h .= '<tr><th colspan="2">' . $this->l10n->t('Einnahmen') . '</th><th class="num">' . $this->l10n->t('Betrag') . '</th></tr>';
		$h .= KassenberichtRenderer::accountRows($erfolg['income'], $this->currency->symbol());
		$h .= '<tr class="sum"><td colspan="2">' . $this->l10n->t('Summe Einnahmen') . '</td><td class="num">' . ReportFormat::cents($erfolg['incomeCents'], $this->currency->symbol()) . '</td></tr>';
		$h .= '<tr><th colspan="2">' . $this->l10n->t('Ausgaben') . '</th><th class="num">' . $this->l10n->t('Betrag') . '</th></tr>';
		$h .= KassenberichtRenderer::accountRows($erfolg['expense'], $this->currency->symbol());
		$h .= '<tr class="sum"><td colspan="2">' . $this->l10n->t('Summe Ausgaben') . '</td><td class="num">' . ReportFormat::cents($erfolg['expenseCents'], $this->currency->symbol()) . '</td></tr>';
		$h .= '<tr class="result"><td colspan="2">' . $this->l10n->t('Ergebnis seit Stichtag') . '</td><td class="num">' . ReportFormat::cents($erfolg['resultCents'], $this->currency->symbol()) . '</td></tr>';
		return $h . '</table></section>';
	}

	/** @param array<string, mixed> $soll aus LedgerAggregator::planActual() */
	private function planSummarySection(array $soll, string $periodLabel): string {
		$h = '<section><h2>' . PrintableReportPage::escape($this->l10n->t('Finanzplan %s (Kurzfassung)', [$periodLabel])) . '</h2><table>';
		$h .= '<tr><th></th><th class="num">' . $this->l10n->t('Plan') . '</th><th class="num">' . $this->l10n->t('Ist (bisher)') . '</th></tr>';
		$h .= '<tr><td>' . $this->l10n->t('Einnahmen') . '</td><td class="num">' . ReportFormat::cents($soll['planIncomeCents'], $this->currency->symbol())
			. '</td><td class="num">' . ReportFormat::cents($soll['actualIncomeCents'], $this->currency->symbol()) . '</td></tr>';
		$h .= '<tr><td>' . $this->l10n->t('Ausgaben') . '</td><td class="num">' . ReportFormat::cents($soll['planExpenseCents'], $this->currency->symbol())
			. '</td><td class="num">' . ReportFormat::cents($soll['actualExpenseCents'], $this->currency->symbol()) . '</td></tr>';
		$h .= '<tr class="result"><td>' . $this->l10n->t('Ergebnis') . '</td>'
			. '<td class="num">' . ReportFormat::cents($soll['planIncomeCents'] - $soll['planExpenseCents'], $this->currency->symbol()) . '</td>'
			. '<td class="num">' . ReportFormat::cents($soll['actualIncomeCents'] - $soll['actualExpenseCents'], $this->currency->symbol()) . '</td></tr>';
		return $h . '</table></section>';
	}
}
