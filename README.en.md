# Vereinsbuchhaltung – Nextcloud App

[Deutsch](README.md) · **English**

A lightweight accounting app for nonprofit clubs, integrated directly into Nextcloud. Chart of accounts and postings can be imported from a **"zero Buchhaltung" `.xbuc` file**, bank transactions arrive as **CSV-CAMT, CAMT.053 or MT940** from your bank – either uploaded manually or fully automatically from a watched Nextcloud folder. The app follows the rules of **double-entry bookkeeping** (debit/credit) with a freely definable chart of accounts. Optionally it can collect membership fees via **SEPA direct debit** – from a CSV bulk import for 80–100 members to a ready-made pain.008 XML file for the bank.

## 🎬 The app in two minutes

[![Club Accounting App for Nextcloud – watch video](https://img.youtube.com/vi/QxIaGEKdo5s/maxresdefault.jpg)](https://youtu.be/QxIaGEKdo5s)

**[Club Accounting App for Nextcloud](https://youtu.be/QxIaGEKdo5s)** – keep the books, collect membership fees, write invoices, plan and prepare the audit. · [Deutsche Fassung](https://youtu.be/pxH3CKygV9c)

> 📖 **Beginner's guide:** The included **[HANDBUCH.md](HANDBUCH.md)** ([English: HANDBUCH.en.md](HANDBUCH.en.md)) walks treasurers step by step through the app – from initial setup through day-to-day bookkeeping to the year-end closing and the annual audit.

## Feature overview

### Getting started & help
- **Setup wizard** on first start (no accounts yet): three options to choose from – take over an xbuc file, create the standard chart of accounts, or try it out with sample data first
- **Chart of accounts templates per kind of club**: when starting fresh, the setup wizard offers the lean standard chart or templates for choirs, orchestras / music societies and sports clubs – the standard chart plus fitting accounts with a suggested sphere, previewed before they are created
- **Sample club** (administrator): a complete dataset to try everything out risk-free, with a banner and a reset button; "delete all data" turns it back into an empty set of books
- **Setup checklist** on the dashboard: open steps (name the club, chart of accounts, opening balance, permissions, first posting, spheres) with direct links, can be hidden
- **In-app help**: the help button in the header opens the matching chapter for the active tab; from there a link leads to the included manual, which the app itself serves as a readable page (`/api/help/handbuch`) – in German when the user's Nextcloud language is German, otherwise in English
- **User interface languages**: German (formal and informal), English and Dutch
- **First-posting tour**: a one-time three-step highlight of the fields in the posting dialog (desktop, simple mode)
- **Welcome notice for auditors** on first login with that role, including a printable audit guide

### Import
- **Backup and migration**: the entire data set including members, mandates, settings and – optionally – receipts in one password-encrypted file; can be restored into an empty Vereinsbuchhaltung of the same version, also on a different Nextcloud
- **xbuc import** (zero Buchhaltung): takes over the account tree and all postings from a `.xbuc` file
  - **Merge mode** (default): only missing accounts are created, postings already present are skipped via fingerprint – several yearly files can be imported one after another
  - **Fiscal year check**: year taken from the file or chosen manually; postings outside the fiscal year are reported and can be dated automatically to 01/01 or 12/31
  - **Opening balances**: recognized and skipped during a multi-year import when they are already covered by prior-year postings (with a deviation warning)
  - Postings without a counter-account end up as open bank transactions in the "to assign" tab
  - Reset mode (administrators only): deletes all data beforehand
- **Bank statements** in five formats, single or bundled as a **ZIP archive** – the format is detected from the **content**, the file extension doesn't matter:
  - **CSV-CAMT** (Sparkasse, Volksbank/VR-NetWorld, …): automatic detection of delimiter and character set, German number and date format
  - **CAMT.053 (XML)**: the ISO 20022 standard format – sign, date and payment parties are explicitly tagged instead of guessed; pending transactions (`PDNG`) are skipped, batch postings stay a single line with an item-count note
  - **CAMT.052 (XML)**: account and daily reports, which some banks offer instead of CAMT.053 – same structure, same handling
  - **MT940** (SWIFT, often as `.sta`): multi-part purpose lines and names are assembled, reversals (`RC`/`RD`) flip the direction
  - **PayPal** (activity download as CSV): assigned to the PayPal cash account via its PayPal address, fees as separate bank transactions, duplicates detected by transaction code
  - **Duplicate detection** via SHA-256 hash, additionally against postings already imported via xbuc and – across formats – against existing bank transactions by date/amount/text (even with a differing value date). The same statement can therefore be safely re-imported in a different format
  - Zero-amount postings (e.g. ABSCHLUSS) are skipped; bank-internal postings without a payment party (ENTGELTABSCHLUSS …) remain bookable
  - Import directly in the "Bookings" tab with drag & drop, preview and a success summary
- **Watch folder** (Settings → Vereinsbuchhaltung → *Automatically import bank statements*): just drop the downloaded statement into a Nextcloud folder – an hourly background job reads it, moves it to `verarbeitet/`, and moves faulty files together with a reason to `fehler/`. Nothing is deleted. Requires system cron

### Bookkeeping
- **Double-entry bookkeeping**: postings with debit/credit accounts and a continuous posting number (restarting at 1 each fiscal year)
- **Chart of accounts** freely maintainable with hierarchy (parent/sub-accounts), account types, bank-account flag and opening balance
- **Posting dialog with simple mode** (income/expense + category + cash account) and expert mode (debit/credit directly)
- **Split postings**: one amount across several counter-accounts – in the posting dialog via *Split amount*, and when assigning a bank transaction via *Split…*. The cash account stays a single line for the full amount; the other side is split, a remainder display shows what's still missing, and saving is only possible once the split adds up. All reports calculate line by line and show the split amounts separately
- **Deactivate accounts**: accounts with postings can't be deleted, but can be deactivated – they disappear from selection lists while amounts and history remain; they stay visibly marked in the account tree
- **Multiple bank accounts**: an IBAN can be stored on a cash account; when assigning, the app then picks the cash account the transaction was actually posted on (without an IBAN match, the first bank account, as before)
- **Assign bank transactions**: every imported bank transaction gets assigned a counter-account, which automatically creates a posting
- **Booking proposals from other apps**: other Nextcloud apps (such as a club management app) deliver proposals through a versioned OCS interface; they appear under "To assign" – to be created as an entry of their own, discarded or, if a group unambiguously matches a bank transaction, taken over as its split; nothing is ever booked automatically (description for developers: `docs/api/proposals.md`)
  - **Assignment suggestions** from rules and past assignment history, applicable with one click
  - **AI suggestions** (experimental, off by default) for transactions without a rule or history, through Nextcloud's own AI provider (TaskProcessing); only at the press of a button, without IBANs, posted only after confirmation
  - **Auto-assignment rules** (payment partner / purpose text / IBAN contains search text → counter-account): manageable in the "Rules" sub-tab (Bookings tab), or via a lightning-bolt button directly from a posted bank transaction; with **fixed shares** a rule splits a transaction across several accounts (e.g. €10 to the youth department, the rest to the main club)
- **Attachments** (PDF/images, max. 20 MB) on postings – stored internally (AppData), in a Nextcloud folder managed by the app or in a **watch folder**; while creating the posting or afterwards, on mobile photographed straight from the camera
  - **Watch folder**: a folder in the Files app whose files, including subfolders, can be picked when posting (search, preview, multi-select) – as a folder tree with counts of open and assigned receipts or as a plain list, each file with its status and entry number; under "to assign" receipts can be queued via the paperclip before assigning; the files stay put, renaming and reorganising inside the folder do not break the link (Nextcloud file id); uploads from the app land under `<folder>/<year>/`; the app never deletes anything there, "Delete receipt" only removes the link; open receipts can be selected in the inbox and moved into a subfolder (e.g. `_Clarify`), and the "Duplicates" view finds files with identical content; on the desktop the **receipt preview** shows a clicked file right next to the list (in the posting dialog next to the form and the list, ↑/↓ to browse); **receipt suggestions**: the app reads the file name, PDF text and ZUGFeRD/XRechnung data of the files and suggests matching receipts ("certain" = invoice number and amount, unambiguous; "possible" = number alone, or amount and date) – at the top of the "Pick from folder" side panel and as an icon in the posting list; "Assign n receipts" links all certain ones after confirmation, and nothing is ever linked without confirmation; the folder is chosen from a folder tree in the settings
  - **Invoice inbox by email**: fetches PDFs and images from an IMAP mailbox into the watch folder every 15 minutes and notifies bookkeepers and administrators by push or email; a person always does the posting
- **Open items** (Bookings tab → Open items): a lean ad-hoc list of unpaid receivables (e.g. membership fees, invoices) with debtor, amount, due date and optional account; status open/paid/cancelled, dashboard notice for overdue items – deliberately not a full member-management system
- **Reserves** (§ 62 AO: free / earmarked / replacement reserve): equity accounts can be flagged accordingly, own report with balance by type; allocations are normal postings (expert mode)
- **Comments on postings**: a free note on the posting (e.g. for the audit), shown in the lists as an icon with tooltip; not part of the posting itself and therefore still editable in a closed fiscal year, every change is logged
- **Deviating fiscal year** (Settings → Vereinsbuchhaltung → *Fiscal year*): the fiscal year does not have to match the calendar year. Presets for calendar year (default), October–September, school year August–July and half-year periods (semesters), plus a custom rule with any start day and a period length of 1 to 12 months (divisors of 12). Every period carries a freely editable label ("2026", "2025/26", "2025/26-1"); switching shows in advance how many postings will change period (issue #8)
- **Period filter**: all reports relate to the fiscal year chosen in the header; balance-sheet accounts cumulative, income/expense accounts period-specific
- **Finalization (year-end closing)**: administrators close a fiscal year – postings, receipts and assignments of that period are immutable afterwards (write attempts return HTTP 423); reopening only by administrators, both are logged. While a period is finalized, the fiscal-year rule cannot be changed
- **Year-end closing (finalization)**: administrators close a fiscal year – postings, attachments and assignments for that year become immutable afterwards (write attempts return HTTP 423); reopening only by administrators, both actions are logged

### Reports & export
- **Overview (dashboard)**: KPI tiles with year-over-year comparison, notices about unassigned postings, overdue open items, documents in the watch folder without a posting (with inbox and "Create posting") and receipts whose file is missing, monthly income/expense chart
- **Trial balance**: all accounts with debit/credit/balance, hierarchical display, optionally including sub-accounts
- **Account statement**: posting history per account including running balance and carried-forward balance; wrongly assigned postings can be **rebooked** to a different account right there (either side of the posting, only the account assignment changes, logged, locked in closed years); columns sortable by click, **account sheet** as CSV or print-ready page
- **Reporting groups**: income/expenses/result per reporting group with posting drill-down; three modes (2nd digit group of the account number, per account, or **freely defined reporting groups** with explicit account assignment individually or via multi-select), names editable in the UI
- **Tax spheres** (ideational sphere, asset management, purpose-related business, commercial business): assignable per account (individually or via multi-select in the "Spheres" report), own report with income/expenses/result per sphere; dashboard warning banner when approaching the exemption threshold for commercial business (§ 64 (3) AO, German tax code) – does not replace tax advice
- **Financial plan**: planned amounts per account and year, plan/actual comparison with color-coded deviation – as a tree summed over the account hierarchy (one budget level per branch, "only items needing attention" filter), also as a print-ready page for the board; comparison with another period (default: previous year's actual) including the change in euros and percent
  - **Notes per plan figure** (e.g. rationale "40 members × €25")
  - **Plan snapshots**: freeze the entire plan as a named, dated snapshot (e.g. "resolved at the general assembly") and compare it later against the current plan
- **Structured report by template**: budget and postings structured by a template – two standard templates (budget by title groups for funding bodies, result by area and project) that can be edited, deleted and restored like any template; new templates from scratch or as a copy, with freely chosen sections, columns (budget/actual, also earlier periods) and groups; print-ready, as a PDF file (page numbers, repeated table header, landscape for many columns) and as CSV. Plus a **visual view** of the same template: key figures, traffic lights, trend and bars with a selectable snapshot, print-ready and as a PDF file, with a jump from every account to the matching postings
- **Treasurer's report (print-ready)**: a standalone print page for the general assembly – club name, cash-account overview (balance on 01/01 and 12/31), income/expense statement, plan/actual comparison, tax-sphere overview with an exemption-threshold notice, completeness note, closing note and signature lines; print via the browser or download a finished **PDF file** (PDF/A, "Page x of y", signature fields stay with the completeness note); optionally the app files the PDF in the report folder when a fiscal year is closed
- **Short report for board meetings (print-ready)**: a compact print page with a selectable reference date – account balances since then, movements, short financial-plan summary; optionally in your corporate design (club logo + accent color, configurable under Settings → Vereinsbuchhaltung → Club)
- **CSV exports** (for the audit / Excel): journal, trial balance, income/expense overview, plan/actual comparison (including notes)
- **Cost centres** (optional, off by default): an amount on an income/expense account can be allocated to one or more cost centres (€1,000 equipment, of which €600 seniors and €400 under-19s – one entry, one account); separate report per cost centre with reconciliation against the account balances, print page and CSV. Besides cost centres you can create further **dimensions** (e.g. cost units for a summer fair), which are assigned independently per entry line and evaluated separately; rules, invoice items, contribution groups and the bulk import give one default value per dimension, and "required" applies per dimension on the account. The budget and the structured report can take their actual from one dimension value across all posting periods (e.g. "Budget year 2028"), with a list of the unallocated entries
- **Multi-year overview** (CSV matrix, columns = years): income statement by account (income/expenses/result) + assets at year-end, plus result per reporting group/project and by tax sphere across all years; also as a line chart (Reports → Evaluation) for meeting presentations
- **Cash-account reconciliation**: account balance (journal) vs. open (unassigned) bank transactions, with a total across all cash accounts
- **Funds in the header**: the balances of all cash accounts as a single figure; individual accounts (a fixed-term deposit, say) can be left out of it without disappearing from the cash report, the assets overview or the trial balance

### Audit support
- **Change log** (Reports → Log, for everyone with read access): who created/changed/deleted, assigned, imported postings, changed attachments or permissions, or closed years, and when; deliberately survives even "delete all data" and restoring a backup; it can only be cleared together with the entire data set, and an entry about this remains
- **Receipt ZIP**: all receipts for a year as a ZIP download, one folder per posting (`NNNN_date_description/`); missing files are listed instead of aborting the export
- **"Only without receipt" filter** in the journal: shows postings without an attached receipt
- **Journal filters by date and account**: booking date "From" / "To" and an account, optionally including all its sub-accounts; both are part of the page's link
- **Search by text or amount** in the journal and under "to assign": `12,50` or `1.250` also finds postings of exactly that amount, for split postings also single parts; smooth even with several hundred postings
- **Account reconciliation** on a cash account: upload a bank statement and compare it line by line with the account – what is extra (e.g. booked twice), what is missing, what was booked at a different date, plus an explanation of the balance difference; it only compares, nothing is imported
- **Gap check**: warning above the journal for missing or duplicate posting numbers in the selected year (also as a completeness line in the treasurer's report). Within an open fiscal year the app keeps the numbering itself gap-free – deleting a posting shifts the following numbers down; the year-end closing then locks them in
- **Audit guide** (Reports → Evaluation): a print-ready one-page quick guide for auditors – role, audit steps, where to find what; with the club name in the header

### Membership fees & SEPA direct debit
An optional add-on module (the "Members" and "Contributions" tabs, which appear automatically once a member exists, or can be switched on under Nextcloud settings → Vereinsbuchhaltung → Fees & SEPA), available to administrators **and bookkeepers** (the collection tab read-only for auditors as well) – only the basic settings (creditor ID, collecting account) remain reserved for administrators.
- **Members** (person or organization, also without a Nextcloud account; an account link only arises after confirmation, except for an account you just created) with a three-step intake wizard: master data → SEPA mandate → contribution
- **Custom fields for members**: your own fields such as status, role, group or licence (text, number, date, yes/no, selection), as a column and filter in the member list and in the CSV import, optionally required and with statistics (also as CSV)
- **Documents per member**: membership application, licence and other files (PDF or image) right in the record
- **Contribution pauses**: a member does not pay from a given month, with an open or fixed end, with emails at start and end
- **Reduced contributions with proof** (optional): members upload their proof, the club confirms it until a date; without a new proof the regular contribution then applies automatically; members can request a reduction themselves
- **Birthdays and anniversaries** of the members as a list for the coming months or a whole year
- **Mandates with a lifecycle**: draft, active, suspended, ended – on paper or electronically via a one-time link, bank-detail changes as an amendment, proof upload, 36-month expiry with advance warning; **revoked instead of deleted**, so generated collections stay traceable; after a new version of the mandate text, everyone (or individual members) can **confirm again** via an email link, without a new mandate and without retyping, in the self-service also directly in the session
- **Contribution groups and assignments**: a monthly or **annual fee** (a partial year either pro rata or in full) with a lower limit, interval and payment method (direct debit or bank transfer) per member; claims arise automatically from the schedule, manual one-off claims are possible. A group's default fee and default interval pre-fill "add member" and are also used in the CSV import when a row has a start date but no amount of its own – with 80–100 members on the same rate, otherwise the same value would need to be entered by hand 80–100 times
- **Recurring donations**: fixed amount and interval, collected with the same mandate and in the same pre-notification as the contribution, also from **external donors** without membership; own revenue account, donor already assigned for the donation receipt
- **CSV bulk import**: creates members together with their mandate and assignment; a dry run shows, row by row, what would be created before anything is actually created; column names in German/English, any order, unknown columns are ignored; email validation accepts umlauts in the local part (e.g. `m.müller@gmx.de`)
- **Collection cycle**: a timeline of collection dates, pre-notification by email (default 14 days ahead, own text per club or contribution group, one email per family if you wish), **release** (amounts and bank details are frozen, the **pain.008** file is generated) and submission as two separate steps; a run can be discarded or postponed as long as nothing has been submitted
- **Accounts outside the EEA** (such as Switzerland or the United Kingdom): the mandate requires the BIC, the collection file carries the payer’s address frozen at release, and missing details are reported by the collection as an exception
- **Bank reconciliation**: batch credits, returned debits (with the reason in plain language) and incoming payments from the bank-statement import appear as suggestions with a justification and are only posted after your decision
- **Donation receipts** (optional, for tax-privileged clubs): official German receipts following the BMF template for membership fees and monetary donations – single or as an annual collective receipt, for members and external donors, with sequential number, stored duplicate and cancellation with reason; members download their receipts under *My contribution*
- **Dunning and tasks**: payment request, payment reminder and dunning letter by interval; deferral, waiver and cancellation; a task list for exceptions instead of silent failures
- **My area** with "Contribution" (self-service for linked accounts) and **Expenses** (members submit receipts or claim **travel expenses**, claims can be saved as drafts, at least N administrators approve and can correct the amount with a reason, then an open item for the transfer, history with a hash chain) and **Invoices** (selected Nextcloud users, such as project leads, submit invoices for the association to pay), an informal **contribution confirmation** (print page or PDF), a **data overview** under Art. 15 GDPR and anonymization after the retention period

### Invoices
- **Invoices in the name of the association** (optional *Invoices* tab, turned on in the settings): recipients from master data or members, several line items with quantity, unit, price, discount and revenue account, service date or period, notice under section 19 UStG (small business) or tax exemption – with all mandatory details under section 14 (4) UStG
- **Finalizing**: consecutive, unique number (`RE-2026-0042`, pattern configurable), immutable afterwards; PDF/A-3b with GiroCode, stored as a file with a checksum; corrections only through a **credit note**
- **Open item and payment matching**: every invoice is an open item with a reference; the bank statement import books payments with a matching invoice number and the exact amount on its own, otherwise *Entries → To assign* suggests the invoice (number, amount and name, amount). Partial payments are spread to the cent over the revenue accounts, cash payments can be booked directly; the invoice PDF is attached to the payment booking as its receipt automatically (linked, not copied)
- **Sending by email** with the PDF attached and an adjustable template; the emails carry the club's name, logo and footer, replies go to the club's email
- **Standard taxation**: tax rate per line item (19 %, 7 %, 0 %, exempt), totals per rate, payments to the cent over revenue and VAT accounts
- **E-invoice**: ZUGFeRD (EN 16931, hybrid PDF) and XRechnung (CII and UBL), format suggested by recipient, schema check before storing, sample invoices checked in CI with the KoSIT validator
- **Swiss QR-bill**: clubs in Switzerland and Liechtenstein get the payment part with receipt and Swiss QR Code on invoices and dunning letters (CHF or EUR, QR reference or creditor reference); payment matching recognises both references
- **Line item templates**, **recurring invoices** (plans with interval, draft or automatic finalizing and sending) and **dunning** (reminder, 1st and 2nd dunning letter as a PDF with GiroCode, manual or by background job)
- **RF reference (ISO 11649)** on the invoice and in the GiroCode, matching in the bank reconciliation; invoices with overview and checksums in the audit ZIP

### Organization & security
- **Permission roles**: administrator – bookkeeper – auditor (read-only); Nextcloud admins are always administrators; roles for users and groups
- **Shared dataset** (`user_id = '__verein__'`): all authorized users work on the same data
- **Collaboration**: changes made by other people are detected via polling (every 20 s and on window focus) and the view refreshes automatically; **optimistic locking** when editing postings prevents silent overwrites (conflict message instead of data loss)
- Destructive actions (delete everything, xbuc reset) are administrator-only, each with a confirmation dialog

### Mobile use
- **Bottom navigation with a "+" button** (new posting) on mobile devices (≤ 640 px); the desktop view stays unchanged
- **Cards instead of tables**: journal (grouped by month), bank transactions, trial balance, reporting groups, account statement as well as the member list and SEPA batches as cards with drill-down and back bars
- **Selection sheet** for accounts/categories: searchable, with an assignment suggestion, a "recently used" group (device-local), and swipe-down to close
- **Quick entry**: a large amount field, native date picker, photograph a receipt with the camera right when creating a posting

## Architecture

```
vereinsbuchhaltung/
├── appinfo/           info.xml, routes.php
├── lib/
│   ├── AppInfo/       Application.php (DI, middleware registration)
│   ├── Controller/    Page, Account, Transaction, Import, Journal, Report,
│   │                  Budget, Permission, Rule, Export, Settings, Attachment,
│   │                  OpenItem, Branding (logo/color), Help (manual,
│   │                  audit guide), Demo (sample club),
│   │                  Sync (collaboration), Year (year-end closing), Audit,
│   │                  CostCenter, Member, MemberImport, Mandate, MandateConsent,
│   │                  MandateLegalText, ContributionGroup, Assignment, Claim,
│   │                  DueDateSchedule, DebitBatch, SepaImport,
│   │                  BankReconciliation, Self, Task (fees & SEPA, roles see
│   │                  manual 14.1)
│   ├── Db/            Entities + QBMapper (accounts, bank_tx, journal, journal_line,
│   │                  costcenters, budgets, budget_snapshots, open_items,
│   │                  permissions, rules, attachments, year_close, audit_log,
│   │                  members, mandates, contribution_groups, assignments,
│   │                  debit_batches, debit_items, returned_debits,
│   │                  dunning_notices, bank_tx_sepa_details, tasks)
│   │                  + TransactionRunner (DB transaction wrapper)
│   ├── Middleware/    PermissionMiddleware (permission checks, 403/423),
│   │                  RevisionMiddleware (change state for polling),
│   │                  RequiresRole (attribute for per-method permission checks)
│   ├── Migration/     schema migrations (vbh_* tables)
│   ├── BackgroundJob/ ImportWatchFolderJob (hourly check of the watch folder),
│   │                  ReceiptIndexJob (receipt index for suggestions, every 10 min),
│   │                  MailInboxJob (invoice inbox by email, every 15 min),
│   │                  ContributionDueCycleJob (daily collection cycle: claims,
│   │                  pre-notification), DunningLadderJob (dunning stages),
│   │                  MandateExpiryJob, MandateDepartureJob, MemberDepartureJob
│   ├── Service/       CamtCsvParser, ImportService, WatchFolderService,
│   │                  XbucParser, XbucImportService, AccountService,
│   │                  BookingService, JournalService, EntryNumberService,
│   │                  OpeningBalanceService, ReportService, ResetService,
│   │                  PermissionService, AttachmentStorageService,
│   │                  BudgetSnapshotService, OpenItemService, RevisionService,
│   │                  YearCloseService, AuditService, BrandingService,
│   │                  CostCenterService, CsvFormatter, DemoDataService,
│   │                  EmailValidator, IbanValidator, BillingPeriod
│   │                  (frequency keys), MemberService, MemberImportService,
│   │                  MandateService (lifecycle), ContributionGroupService,
│   │                  AssignmentService, ClaimService, ClaimGenerationService
│   │                  (claims from the schedule),
│   │                  ContributionPreNotificationService (pre-notification by
│   │                  email), DebitBatchService (release & submission),
│   │                  DunningLadderService (dunning)
│   ├── Service/Sepa/  MemberCsvParser, PainXmlBuilder (pain.008 XML),
│   │                  SepaCreditor, SepaReference (references), SepaText,
│   │                  SepaMatchingService/SepaImportConfirmationService
│   │                  (bank reconciliation)
│   └── Service/Statement/
│                      transaction sources: StatementParser (interface),
│                      Camt053Parser, Mt940Parser, StatementParserRegistry
│                      (content-based format detection), RowNormalizer
│                      (canonical row shape + dedup hash for all sources)
├── src/               Vue 3 frontend (Composition API via setup(), reactive() as
│   │                  composable singletons instead of Vuex/Pinia)
│   ├── App.vue        shell: header/navigation/year picker, tab router,
│   │                  top-level modals, composable bootstrap in mounted()
│   ├── composables/   shared state as reactive() singletons per domain
│   │                  (useAuth, useYears, useAccounts, useBalances, useJournal,
│   │                  useOpenItems, usePermissions, useSync, useCostCenters,
│   │                  useRules, useSort, useConfirm, useMembers, useMandates,
│   │                  useAssignments, useContributionGroups, useClaims,
│   │                  useDebitRuns)
│   ├── components/    tabs (DashboardTab/BookingsTab/AccountsTab/ReportsTab/
│   │                  ContributionsTab), dialogs (BookingDialog/
│   │                  SplitAssignDialog/AccountDialog/ImportDialog/
│   │                  BudgetSnapshotModal/HelpModal/SetupWizard),
│   │                  fees & SEPA (MembersList/MemberPage/
│   │                  MemberImportDialog/MemberCard/MandatePanel/
│   │                  ContributionGroupsPanel/EinzugPanel), report maintenance
│   │                  (RulesPanel/CostCenterPanel/SphereAssignPanel),
│   │                  Settings-* (Club/Attachments/StatementWatch/
│   │                  SepaBasics/Permissions/XbucImport/YearClose),
│   │                  mobile (MobileNav/BookingCard/AccountPickerSheet),
│   │                  SetupChecklist
│   ├── lib/           stateless helpers (format.js, split.js – the rules for
│   │                  split postings, frequency.js – fee frequencies,
│   │                  shared by App.vue and the dialogs)
│   ├── styles.css     global .vbh-* utility styles
│   ├── api.js         API client (axios + @nextcloud/router)
│   └── main.js        entry point
├── templates/         main.php
├── tests/             unit tests + sample files
├── deploy/            vbh-deploy.sh (server update from the GitHub release)
├── img/               app.svg + screenshots for the App Store
└── .github/workflows/ ci.yml (lint, build, PHPUnit, schema check on every push),
                       release.yml (tag v* → signed package, GitHub release,
                       App Store submission)
```

### Data model

| Table | Purpose |
|---|---|
| `vbh_accounts` | chart of accounts (number, name, type, hierarchy, opening balance, IBAN for cash accounts, reporting group, funds flag) |
| `vbh_bank_tx` | imported bank transactions incl. dedup hash and assignment status |
| `vbh_journal` | postings (date, description, receipt no., posting no.) |
| `vbh_journal_line` | debit/credit lines per posting (amount in cents) |
| `vbh_dimensions` | dimensions of the allocation on the entry line (cost centres, cost units …; name in plural and singular, active, order) |
| `vbh_booking_cc` | entries of the dimensions ("cost centres") on the entry line (code, name, active) – not to be confused with `vbh_costcenters` |
| `vbh_line_alloc` | allocation of an entry line to cost centres (line, cost centre, amount); without rows the app behaves as it does without the feature |
| `vbh_dim_defaults` | default values per dimension (owner type: rule, rule part, invoice item, contribution group; owner, value) – at most one value per dimension |
| `vbh_acc_req_dims` | dimensions in which an account requires an allocation ("… required") |
| `vbh_cc_budgets` | budget per cost centre and financial year (planned income, planned expenses) – independent of the financial plan per account in `vbh_budgets` |
| `vbh_costcenters` | reporting groups (code, name); accounts reference them via `vbh_accounts.cost_center_id`. Table and column names date from when a reporting group was called a "cost center" – they stay so existing installations keep working without a migration |
| `vbh_budgets` | financial plan (account × year × amount in cents + note) |
| `vbh_budget_snapshots` | frozen plan snapshots (year, label, timestamp) |
| `vbh_budget_snap_items` | line items of a plan snapshot (incl. frozen account master data) |
| `vbh_report_templates` | own templates of the structured report (name, definition as JSON) |
| `vbh_open_items` | open items (debtor, amount, due date, status, optional account/posting); also the claims of the fees module (member, type, assignment, period, deferral, settlement note) |
| `vbh_rules` | auto-assignment rules (field, search text, counter-account, priority) |
| `vbh_attachments` | receipts per posting (file name, MIME type, size; with a watch folder also the Nextcloud file id and owner) |
| `vbh_receipt_index` | cache of the features read from receipt files for the receipt suggestions (file id, size, mtime, source, status, reference cores, amounts, dates, e-invoice data) |
| `vbh_permissions` | permissions (principal_type, principal_id, role) |
| `vbh_periods` | fiscal years (label, from/to) including finalization (when, by whom) |
| `vbh_audit_log` | change log (timestamp, user, action, object, details) |
| `vbh_members` | members (person or organization, contact details, member number, join/leave dates, optional link to a Nextcloud account) |
| `vbh_member_fields` | custom member fields (name, type, section, options, required, statistics); the values are stored with the member |
| `vbh_member_documents` | members' documents (title, file name, time); the files are in the app data area |
| `vbh_mandates` (+ `vbh_mandate_amendments`, `_events`, `_legal_text_versions`, `_activation_tokens`) | SEPA direct debit mandates with a lifecycle (draft, active, suspended, ended), bank-detail amendments, event history, legal-text versions and one-time links |
| `vbh_contribution_groups`, `vbh_assignments` (+ `vbh_assignment_events`) | contribution groups and the members' assignments (monthly fee, interval, payment method, validity) |
| `vbh_debit_batches`, `vbh_debit_items` | direct debit runs (released, submitted, discarded) and their items, frozen at release – kept as history even after a run is discarded |
| `vbh_returned_debits`, `vbh_dunning_notices` | returned direct debits and dunning notices sent |
| `vbh_bank_tx_sepa_details`, `vbh_incoming_pay_rejects` | SEPA detail rows of imported bank transactions (bank reconciliation) and rejected incoming-payment suggestions |
| `vbh_tasks` | tasks and notices that arise from events |

Amounts are stored consistently as **integers in cents** (no float rounding errors).

## Installation

The app is published in the **Nextcloud App Store** (signed): in Nextcloud, go to *Apps → Your apps / Office* and search for "Vereinsbuchhaltung". This is the recommended way – updates then arrive via the usual App Store mechanism.

Alternatively, unpack the tarball from a [GitHub release](https://github.com/AndiMb/nc_vereinsbuchhaltung/releases) into `<nextcloud>/apps/` (see also [`deploy/README.md`](deploy/README.md) for server automation).

**Supported:** Nextcloud 33–35, PHP 8.2–8.5, SQLite/MySQL/PostgreSQL.

## Development

**Requirements:** PHP ≥ 8.2, Node ≥ 22 / npm ≥ 10, a Nextcloud instance (≥ 33).

```bash
# 1. Build the frontend
npm install
npm run build           # produces js/vereinsbuchhaltung-main.js

# 2. Bring the app into Nextcloud
#    Copy or symlink the "vereinsbuchhaltung" folder into <nextcloud>/apps/,
#    then enable it under Nextcloud "Apps".

# 3. Run the database migration (after updates)
php occ upgrade         # or: php occ migrations:migrate vereinsbuchhaltung
```

> **No local Nextcloud?** The fastest way to try it out:
> ```bash
> docker run -d -p 8080:80 \
>   -v "$PWD":/var/www/html/custom_apps/vereinsbuchhaltung \
>   nextcloud
> ```
> Then open `http://localhost:8080`, set up Nextcloud and enable the app.

### CI

`.github/workflows/ci.yml` runs on every push and pull request: ESLint, production build, PHP syntax check on 8.1 and 8.4, `composer validate`, PHPUnit, and validation of `info.xml` against the App Store schema.

### Release & deployment

A Git tag `v<version>` (must match `<version>` in `appinfo/info.xml` and have a matching `## [x.y.z]` section in [CHANGELOG.md](CHANGELOG.md)) triggers `release.yml`. The workflow builds the frontend, signs the app with the certificate issued by Nextcloud (`appinfo/signature.json`), publishes `vereinsbuchhaltung-<version>.tar.gz` (+ SHA-256) as a GitHub release, and submits it to the Nextcloud App Store.

The screenshots shown in the App Store are loaded by URL from `img/screenshots/` on `main` – new images therefore need to be pushed **before** the release.

On your own servers, `deploy/vbh-deploy.sh` fetches the latest release, verifies the checksum, and runs `occ upgrade`. **Before releases with a database migration: take a database backup** – the script's rollback only restores the app folder, not the schema.

## Getting started

On the very first start, a **setup wizard** greets you with three options (take over xbuc / start fresh / sample data). Anyone who skips it works through the following steps – the **setup checklist** on the dashboard keeps showing what's still open.

1. **Permissions** (Nextcloud settings → Vereinsbuchhaltung → Permissions; administrators without Nextcloud admin rights find the page under *Personal*, Nextcloud admins under *Administration*) → assign users or groups the bookkeeper or administrator role.
2. **Settings → Vereinsbuchhaltung → Data import → Import from "zero Buchhaltung"** → choose the `.xbuc` file → check the preview → import.
   - Import several yearly files one after another: merge mode (default) only takes over missing accounts and new postings.
   - Alternatively: tab **Accounts** → *Create standard chart of accounts* and create accounts manually.
3. Tab **Bookings** → *Import bank transactions* → upload your bank statement (CSV-CAMT, CAMT.053 or MT940). Doing this regularly: Settings → Vereinsbuchhaltung → *Automatically import bank statements* saves you the manual upload.
4. Tab **Bookings → To assign** → assign each bank transaction a counter-account (apply suggestions with one click; rules automate recurring postings).
5. Tab **Overview** → dashboard with KPI tiles and monthly chart.
6. Tab **Reports** → evaluation (incl. treasurer's report, short report, receipt ZIP and audit guide), reporting groups, financial plan (incl. plan notes, plan snapshots and CSV export), structured report, spheres, reserves, log.
7. If membership fees are collected via SEPA direct debit: the **"Members"** and **"Contributions"** tabs (appear after Settings → Vereinsbuchhaltung → Fees & SEPA → toggle in the *Contributions module* card, or automatically on the first mandate).
8. After the audit and formal discharge: **Settings → Vereinsbuchhaltung → Fiscal year → Periods** → close (finalize) the period.

## Roadmap

- **Fetch transactions directly from the bank (FinTS/HBCI)** instead of downloading them. The MT940 parser needed for this already exists, since that's the format FinTS returns. What remains open are mainly the non-technical questions: product registration with the German banking industry (Deutsche Kreditwirtschaft), storage of bank access credentials, and the TAN dialog. Going through an aggregator remains explicitly out of scope – that would route account data through a third party's cloud
- Budget traffic light ("How are we doing against the plan?") on the dashboard
- Automatic payment matching for open items (suggestions via payment-partner matching, similar to the auto-assignment rules)

## License

AGPL-3.0-or-later
