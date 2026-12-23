<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\AccountRequiredDimensionMapper;
use OCA\Vereinsbuchhaltung\Db\AttachmentMapper;
use OCA\Vereinsbuchhaltung\Db\BankTransactionMapper;
use OCA\Vereinsbuchhaltung\Db\BankTxSepaDetailMapper;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenterMapper;
use OCA\Vereinsbuchhaltung\Db\BudgetMapper;
use OCA\Vereinsbuchhaltung\Db\ContributionGroupMapper;
use OCA\Vereinsbuchhaltung\Db\CostCenterBudgetMapper;
use OCA\Vereinsbuchhaltung\Db\CostCenterMapper;
use OCA\Vereinsbuchhaltung\Db\Dimension;
use OCA\Vereinsbuchhaltung\Db\DimensionDefaultMapper;
use OCA\Vereinsbuchhaltung\Db\DimensionMapper;
use OCA\Vereinsbuchhaltung\Db\DonationMapper;
use OCA\Vereinsbuchhaltung\Db\IncomingPaymentRejectionMapper;
use OCA\Vereinsbuchhaltung\Db\InvoiceBatchMapper;
use OCA\Vereinsbuchhaltung\Db\InvoiceDocumentMapper;
use OCA\Vereinsbuchhaltung\Db\InvoiceDunningMapper;
use OCA\Vereinsbuchhaltung\Db\InvoiceItemTemplateMapper;
use OCA\Vereinsbuchhaltung\Db\InvoiceLineMapper;
use OCA\Vereinsbuchhaltung\Db\InvoiceMapper;
use OCA\Vereinsbuchhaltung\Db\InvoicePaymentMapper;
use OCA\Vereinsbuchhaltung\Db\InvoicePlanMapper;
use OCA\Vereinsbuchhaltung\Db\JournalLineMapper;
use OCA\Vereinsbuchhaltung\Db\JournalMapper;
use OCA\Vereinsbuchhaltung\Db\LineAllocationMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;
use OCA\Vereinsbuchhaltung\Db\ProposalMapper;
use OCA\Vereinsbuchhaltung\Db\ReimbursementEventMapper;
use OCA\Vereinsbuchhaltung\Db\ReimbursementFileMapper;
use OCA\Vereinsbuchhaltung\Db\ReimbursementMapper;
use OCA\Vereinsbuchhaltung\Db\RuleMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Service\Invoice\InvoiceDocumentStorage;
use OCA\Vereinsbuchhaltung\Service\Report\ReportTemplateService;
use OCA\Vereinsbuchhaltung\Service\Sepa\SepaImportSettingsService;

class ResetService {

	public function __construct(
		private TransactionRunner $transaction,
		private JournalLineMapper $lineMapper,
		private JournalMapper $journalMapper,
		private BankTransactionMapper $txMapper,
		private RuleMapper $ruleMapper,
		private AccountMapper $accountMapper,
		private CostCenterMapper $costCenterMapper,
		private BudgetMapper $budgetMapper,
		private BudgetSnapshotService $snapshotService,
		private AttachmentMapper $attachmentMapper,
		private AttachmentStorageService $storageService,
		private PeriodService $periods,
		private OpenItemMapper $openItemMapper,
		private SepaDebtorAccountService $sepaDebtorAccount,
		private SepaImportSettingsService $sepaImportSettings,
		private BankTxSepaDetailMapper $sepaDetails,
		private IncomingPaymentRejectionMapper $incomingRejections,
		private ContributionResetService $contribution,
		private ReportTemplateService $reportTemplates,
		private InvoiceMapper $invoiceMapper,
		private InvoiceLineMapper $invoiceLineMapper,
		private InvoiceDocumentMapper $invoiceDocumentMapper,
		private InvoiceSettings $invoiceSettings,
		private InvoicePaymentMapper $invoicePaymentMapper,
		private InvoiceDocumentStorage $invoiceStorage,
		private InvoiceDunningMapper $invoiceDunningMapper,
		private InvoiceItemTemplateMapper $invoiceTemplateMapper,
		private InvoicePlanMapper $invoicePlanMapper,
		private ReimbursementMapper $reimbursementMapper,
		private ReimbursementEventMapper $reimbursementEventMapper,
		private ReimbursementFileMapper $reimbursementFileMapper,
		private InvoiceBatchMapper $invoiceBatchMapper,
		private LineAllocationMapper $lineAllocations,
		private BookingCostCenterMapper $bookingCostCenters,
		private ContributionGroupMapper $contributionGroups,
		private CostCenterBudgetMapper $costCenterBudgets,
		private ?DonationMapper $donations = null,
		private ?DimensionMapper $dimensions = null,
		private ?DimensionDefaultMapper $dimensionDefaults = null,
		private ?AccountRequiredDimensionMapper $accountRequiredDimensions = null,
		private ?ProposalMapper $proposals = null,
		private ?LegacyContributionTables $legacyTables = null,
	) {
	}

	/**
	 * Löscht den gesamten Buchungsbestand.
	 *
	 * Die Datenbank-Anteile laufen in einer Transaktion – ein Abbruch mittendrin
	 * hinterließe sonst einen halb gelöschten Bestand (z.B. Journalzeilen ohne
	 * Konten), aus dem heraus sich weder sinnvoll weiterarbeiten noch sauber
	 * neu importieren lässt.
	 *
	 * Die Dateien der Belegablage liegen außerhalb der Datenbank und werden
	 * daher erst nach dem erfolgreichen Commit entfernt: bricht die
	 * Datenbank-Seite ab, sind die Dateien noch da und passen weiter zu den
	 * erhaltenen Datensätzen. Für das einziehende Konto in den Einstellungen
	 * gilt dasselbe – ebenso für das Rücklastschriftgebühren-Konto und das
	 * Standard-Erlöskonto (Issue #101).
	 *
	 * Zum Buchungsbestand gehört auch alles, was an den Forderungen hängt:
	 * Lastschrift-Läufe samt Posten, Rücklastschriften und Mahnstufen (Issue
	 * #123, siehe {@see ContributionResetService}). Mitglieder, Mandate,
	 * Beitragsgruppen, Zuweisungen und die Einstellungen bleiben.
	 */
	public function resetAll(string $userId): void {
		// Vor dem Löschen der Datensätze merken, welche Dateien dazugehören –
		// danach ist die Zuordnung weg.
		$attachments = $this->attachmentMapper->findAllForUser($userId);
		$invoiceDocuments = $this->invoiceStorage->all();
		$reimbursementFiles = $this->reimbursementFileMapper->findAll();

		$this->transaction->run(function () use ($userId): void {
			$this->attachmentMapper->deleteAllForUser($userId);

			// Kostenstellen an der Buchungszeile (Issue #7): die Verteilung hängt an
			// den Zeilen und geht mit ihnen, die Stammdaten gehen wie die
			// Auswertungsgruppen mit dem Kontenplan.
			$this->lineAllocations->deleteAll();
			// Budget je Kostenstelle (Issue #335): Kostenstellen und Geschäftsjahre gehen beide.
			$this->costCenterBudgets->deleteAll();
			$this->bookingCostCenters->deleteAllForUser($userId);
			// Dimensionen (#354): die Werte gehen eben, und im selben Zug steht
			// wieder genau die unbenannte Standarddimension da wie in einem
			// frischen Verein. Legte sie erst der nächste Abruf an, könnten zwei
			// gleichzeitige Abrufe zwei anlegen.
			$this->dimensions?->deleteAllForUser($userId);
			// Vorgaben und Pflicht je Dimension (#354) zeigen auf Werte, Dimensionen, Regeln,
			// Positionen, Gruppen und Konten, die hier verschwinden oder – bei den
			// Beitragsgruppen – ihre Vorgabe verlieren.
			$this->dimensionDefaults?->deleteAllForUser($userId);
			$this->accountRequiredDimensions?->deleteAllForUser($userId);
			$this->dimensions?->insert(Dimension::unnamedDefault($userId));
			// Beitragsgruppen bleiben stehen; ihre Vorgabe-Kostenstelle (Issue #333)
			// zeigte sonst auf eine gelöschte – oder später auf eine fremde, neue.
			$this->contributionGroups->clearBookingCostCenters();
			$this->contributionGroups->clearAccount();
			// Spender je Spendenbuchung (#10): Blieben sie liegen, zeigten sie auf
			// neue Buchungen mit wiederverwendeter ID. Die Zuwendungsbestätigungen
			// selbst bleiben als Doppel stehen.
			$this->donations?->deleteAll();
			// Vorschläge anderer Apps (#321) zeigen auf Buchungssätze und Belege, die hier verschwinden.
			$this->proposals?->deleteAllForUser($userId);
			$this->lineMapper->deleteAllForUser($userId);
			$this->journalMapper->deleteAllForUser($userId);
			$this->txMapper->deleteAllForUser($userId);
			// Die SEPA-Detail-Zeilen und abgelehnten Zahlungseingangs-Vorschläge hängen an den
			// Bankumsätzen (Bankabgleich, Issue #105). Blieben sie liegen, zeigten sie nach
			// einem Neustart des Datenbankservers – der Zähler der Umsatz-IDs beginnt je nach
			// System wieder von vorn – auf fremde, neu importierte Umsätze.
			$this->sepaDetails->deleteAll();
			$this->incomingRejections->deleteAll();
			$this->ruleMapper->deleteAllForUser($userId);
			$this->accountMapper->deleteAllForUser($userId);
			$this->costCenterMapper->deleteAllForUser($userId);
			$this->budgetMapper->deleteAllForUser($userId);
			$this->snapshotService->deleteAllForUser($userId);
			// Vorlagen des Gliederungsberichts verweisen auf Konten und
			// Kostenstellen; ohne sie hätten sie keinen Bezug mehr.
			$this->reportTemplates->deleteAllForUser($userId);
			// Läufe, Posten, Rücklastschriften und Mahnstufen verweisen auf die
			// Forderungen darunter (Issue #123) – sie gehen vor ihnen, und die
			// Zeiger der Mandate auf sie werden im selben Zug gelöst.
			$this->contribution->deleteClaimDependents();
			// Die Sammeleinzüge des früheren Beitragsmoduls gehören ebenso zum Buchungsbestand (#450).
			$this->legacyTables?->deleteBatches();
			// Rechnungen verweisen auf Konten, Kostenstellen und offene Posten,
			// die hier verschwinden. Empfänger und Nummernkreise bleiben wie die
			// Mitglieder stehen: Adressen sind Stammdaten, und der Zähler läuft
			// weiter, damit eine bereits verschickte Nummer nicht noch einmal
			// vergeben wird.
			// Vorlagen und Pläne tragen Erlöskonten, die hier verschwinden; ihre Empfänger bleiben.
			$this->invoicePlanMapper->deleteAll();
			$this->invoiceTemplateMapper->deleteAll();
			$this->invoiceDunningMapper->deleteAll();
			$this->invoiceBatchMapper->deleteAll();
			$this->invoicePaymentMapper->deleteAll();
			$this->invoiceDocumentMapper->deleteAll();
			$this->invoiceLineMapper->deleteAll();
			$this->invoiceMapper->deleteAll();
			// Auslagenanträge verweisen auf Buchungen und offene Posten, die hier verschwinden, und
			// tragen IBANs: sie gehen samt Historie und Belegen mit. Mitglieder bleiben.
			$this->reimbursementEventMapper->deleteAll();
			$this->reimbursementFileMapper->deleteAll();
			$this->reimbursementMapper->deleteAll();
			// Offene Posten enthalten Namen von Mitgliedern und Forderungsbeträge –
			// sie müssen beim Zurücksetzen mit verschwinden, sonst bleiben
			// personenbezogene Daten mit Verweisen auf gelöschte Konten zurück.
			// Die Forderungen des Beitragsmoduls sind Zeilen derselben Tabelle.
			$this->openItemMapper->deleteAll();
			// Die Geschäftsjahre gehören zum Datenbestand und gehen mit; das
			// Änderungsprotokoll bleibt bewusst erhalten (der Reset selbst wird
			// protokolliert). Bewusst als Letztes: bricht der Vorgang vorher ab,
			// zeigt keine Buchung und kein Planwert auf einen Zeitraum, den es
			// nicht mehr gibt.
			$this->periods->deleteAll($userId);

			$this->transaction->afterCommit(function (): void {
				$this->sepaDebtorAccount->setAccountId(null);
				$this->invoiceSettings->setAccountId(null);
				$this->sepaImportSettings->forgetAccounts();
				// Wie in einem frischen Verein: der nächste Abruf legt die
				// Standardvorlagen des Gliederungsberichts wieder an.
				$this->reportTemplates->forgetSeeded();
			});
		});

		$this->storageService->deleteAllFiles($attachments);
		$this->storageService->deleteAllReimbursementFiles($reimbursementFiles);
		$this->invoiceStorage->deleteFiles($invoiceDocuments);
	}
}
