# Vereinsbuchhaltung Manual

[Deutsch](HANDBUCH.md) · **English**

A practical manual for treasurers – from initial setup to the year-end
closing. It describes app version **0.35.0** and follows the actual annual
cycle rather than the menu structure: what do I need to do, and when, and
what should I watch out for?

---

## Table of contents

1. [What this is about – and a little bookkeeping](#1-what-this-is-about--and-a-little-bookkeeping)
2. [Initial setup (one-time)](#2-initial-setup-one-time)
3. [Getting data into the system](#3-getting-data-into-the-system)
4. [Day-to-day work: posting and assigning](#4-day-to-day-work-posting-and-assigning)
5. [Understanding the reports](#5-understanding-the-reports)
6. [Financial plan (budget)](#6-financial-plan-budget)
7. [Reports, exports and the treasurer's report](#7-reports-exports-and-the-treasurers-report)
8. [Fiscal year and finalization](#8-fiscal-year-and-finalization)
9. [Preparing for and accompanying the annual audit](#9-preparing-for-and-accompanying-the-annual-audit)
10. [Several people working on the books (collaboration)](#10-several-people-working-on-the-books-collaboration)
11. [On the go: the app on your smartphone](#11-on-the-go-the-app-on-your-smartphone)
12. [When something goes wrong – help and safety](#12-when-something-goes-wrong--help-and-safety)
13. [Membership fees and SEPA direct debit](#13-membership-fees-and-sepa-direct-debit)
14. [Appendix: roles, account types, keyboard shortcuts, glossary](#14-appendix-roles-account-types-keyboard-shortcuts-glossary)
15. [Writing invoices (optional)](#15-writing-invoices-optional)

---

## 1. What this is about – and a little bookkeeping

Vereinsbuchhaltung is an app **inside Nextcloud**. It replaces the
spreadsheet for your club's finances and keeps the books according to the
rules of **double-entry bookkeeping** – clean, traceable and audit-ready.

**Why double-entry bookkeeping?** Every posting is recorded on two accounts,
once on the *debit* side (left, "where does the money go?") and once on the
*credit* side (right, "where does it come from?"). Example: *membership fee
of €25 into the checking account*:

| Debit (expense/asset) | Credit (income/liability) | Amount |
|---|---|---|
| 1200 Bank | 4000 Membership fees | €25 |

This keeps the books internally consistent at all times: the sum of all
debit postings equals the sum of all credit postings, and the cash-account
balance ends up matching the bank statement. If you've never consciously
applied this principle before, don't worry: **the app's simple mode takes
the debit/credit thinking off your hands** – you simply say "income,
membership fee, into the checking account," and the app builds the correct
posting.

**What the app is not:** not payroll or fixed-asset accounting, not member
management, not tax software. It is the core of your club's finances –
accounts, postings, receipts, reports – documented in an audit-ready way.

---

## 2. Initial setup (one-time)

The initial setup is done once by an **administrator**. Without that role,
only reading or posting is possible (see appendix 14.1).

**Where the settings are.** The app's settings are not inside the app itself
but in the Nextcloud settings – and only administrators can reach them:

- **Administrators without Nextcloud admin rights:** click your own avatar at
  the top right → *Personal settings* → on the left under *Personal* the entry
  **Vereinsbuchhaltung**.
- **Nextcloud administrators:** avatar → *Administration settings* → on the
  left under *Administration* the entry **Vereinsbuchhaltung**.

The setup checklist (2.0) and the notes on the dashboard are quicker: they jump
straight to the right place. This handbook writes the path in short as
*Nextcloud settings → Vereinsbuchhaltung → section*.

At the very top of the page there is a table of contents (**"On this page"**)
with jump links to all sections; the question mark next to a section heading
opens the matching chapter of this handbook. The sections come in this order:

| Group | Sections (chapter) |
|---|---|
| Basics | Club with club name, club currency, corporate design and club details (2.5, 2.6) · Permissions (2.1) · Receipts (2.4) · Automatically import bank statements (3.3) · Fiscal year (8.1) |
| Lists and reports | Display – amounts in the posting lists neutral or with sign and color, the same for all users; notices about new versions (12.0) · Status in the structured report (7.5) |
| Modules | Fees & SEPA (13.1) · Custom fields for members (13.2) · Mandate legal text (13.2) · Welcome email (13.2) · Collection pre-notification (13.5) · Donation receipts (13.12) · Invoices (15.1) · Expense reimbursement (4.6) · Submitting invoices (4.7) · Cost centres (5.8) |
| Data and backup | Data import from "zero Buchhaltung" (3.1) · Backup and migration (12.3) · Reset with *Delete all data* (12.1) |

**Modules that are switched off** only show their switch and a note; their
other cards appear once the module is on (the table of contents then no longer
says "off"). This applies to Fees & SEPA (including the mandate legal text and
the welcome email), donation receipts, invoices and the expense numbers. Saved
details are kept when you switch a module off. The **club details** (address,
tax number, register, board), on the other hand, always stay under *Club*:
invoices and donation receipts both need them.

**Saving.** **Module switches take effect immediately** – no need to save, a
message at the top right confirms it; if it fails, the switch flips back and
the reason is shown in the card. **Everything else is saved with the "Save"
button of its card**, and only the fields of that card: if you change
something in two cards, save each of them.

### 2.0 The setup wizard and the checklist

On the very first open – as long as not a single account exists yet – a
small **wizard** greets you with three options:

- **"I have data from 'zero Buchhaltung'"** → opens the xbuc import
  directly (chapter 3.1).
- **"I'm starting fresh"** → asks for the kind of club (general, choir,
  orchestra / band, sports club) and creates the matching chart of accounts
  (chapter 2.2, path B).
- **"Try it out with sample data first"** → creates a complete **sample
  club**: accounts, postings, receipts, plan figures. Everything can be
  clicked through risk-free. As long as the sample data is active, a banner
  *"sample data active"* is shown at the top with a button **"Reset & start
  with real data"** – which clears everything again (chapter 12.1).

The wizard only appears once per device; "Skip" is always possible.
Afterwards, the **setup checklist** on the dashboard takes over: it lists
the steps still open (name the club, chart of accounts, opening balance,
permissions, first posting, assign spheres), checks off what's already done
automatically, and jumps to the right place with a click. Anyone who doesn't
need it can hide it.

> **Tip:** The sample data is the fastest way to get to know the app –
> especially before handing over to a successor in the treasurer role.

### 2.1 Assigning permissions

*Nextcloud settings → Vereinsbuchhaltung* (see above) → **Permissions** section. There you assign a role to
Nextcloud users or groups:

- **Administrator** – can do everything, including permissions, the fiscal
  year, delete-all-data and the settings of the fees module (chapter 13.1).
- **Bookkeeper** – reads and writes postings, receipts, assignments, as
  well as members, SEPA mandates and fee collection (chapters 13.2–13.10).
- **Auditor** – read-only (for the annual audit); in the fees module, the
  collection with the IBAN masked.

Members who are meant to maintain their own details under "My contribution"
(chapter 13.11) need **no** role – what counts for them is the link between
their Nextcloud account and the member record.

> **Note:** Nextcloud administrators are *always* administrators of this
> app, regardless of this list. Usually two administrators and any number of
> bookkeepers are enough; auditors get the "Auditor" role.

### 2.2 Creating the chart of accounts

There are two paths:

**Path A – import from "zero Buchhaltung" (recommended, if available):**
*Nextcloud settings → Vereinsbuchhaltung → Data import* → *From "zero Buchhaltung" (.xbuc)*. This takes over the
complete account tree including hierarchy and existing postings. See
chapter 3.1 for details.

**Path B – standard chart of accounts or manual:**
**Accounts** tab → *Create standard chart of accounts* button creates a
proven chart (bank, cash, membership fees, donations, insurance …).
Individual accounts can then be created, renamed or moved (parent/child
accounts via the "Parent" field).

**Template per kind of club:** Anyone who picks "I'm starting fresh" in the
setup wizard (chapter 2.0) first chooses a template: **General (lean)** –
the standard chart of accounts, preselected –, **Choir**, **Orchestra /
band** or **Sports club**. Every template contains the complete standard
chart of accounts with the same numbers and names and only adds accounts;
the wizard shows which ones as you select a template. The added accounts sit
in the category "Einnahmen" (income) or "Ausgaben" (expenses) and come with
a sphere (I = ideational sphere, Z = purpose-related business, W =
commercial business, chapter 5.6). The account names are German,
as in the club's book:

| No. | Choir | Orchestra / band | Sports club |
|---|---|---|---|
| 4010 | | | Aufnahmegebühren – admission fees (I) |
| 4020 | | | Abteilungsbeiträge – division fees (I) |
| 4310 | Konzerteinnahmen / Eintrittsgelder – concert income / tickets (Z) | Konzerteinnahmen / Eintrittsgelder – concert income / tickets (Z) | Eintrittsgelder Sportveranstaltungen – tickets for sports events (Z) |
| 4320 | Auftrittshonorare – performance fees (Z) | Auftrittshonorare – performance fees (Z) | |
| 4330 | | | Start- / Meldegelder (Einnahmen) – entry fees received (Z) |
| 4400 | Bewirtungserlöse – catering income (W) | Bewirtungserlöse – catering income (W) | Bewirtungserlöse – catering income (W) |
| 4410 | | | Werbung / Sponsoring – advertising / sponsoring (W) |
| 4500 | | Ausbildungsbeiträge / Unterricht – tuition fees (Z) | |
| 5020 | | | Platz- / Hallenkosten – pitch / hall costs (I) |
| 5030 | | | Pflege der Sportanlage – facility upkeep (I) |
| 5110 | Verbandsbeiträge – association fees (I) | Verbandsbeiträge – association fees (I) | Verbandsabgaben – association levies (I) |
| 5210 | Chorfahrten / Reisekosten – choir trips / travel (I) | Konzertreisen / Fahrtkosten – concert tours / travel (I) | Fahrtkosten Wettkämpfe – travel to competitions (Z) |
| 5220 | | | Start- / Meldegelder (Ausgaben) – entry fees paid (Z) |
| 5500 | Chorleitung / Honorare – choir director / fees (I) | Dirigent / Honorare – conductor / fees (I) | Übungsleiter / Trainer – coaches (I) |
| 5510 | Stimmbildung / Fortbildung – voice training / further training (I) | Ausbilder / Jugendausbildung – instructors / youth training (Z) | Aus- und Fortbildung / Lizenzen – training / licences (I) |
| 5520 | | | Schiedsrichter – referees (Z) |
| 5600 | Noten / Notenmaterial – sheet music (I) | Noten / Notenmaterial – sheet music (I) | Sportgeräte / Material – sports equipment (I) |
| 5610 | GEMA / Lizenzen – music licensing (Z) | GEMA / Lizenzen – music licensing (Z) | Sportkleidung / Trikots – sportswear / jerseys (I) |
| 5620 | | Instrumente: Anschaffung – instrument purchases (I) | |
| 5630 | | Instrumente: Reparatur und Pflege – instrument repair and care (I) | |
| 5700 | Chorkleidung – choir outfits (I) | Uniformen / Trachten – uniforms / costumes (I) | |
| 5800 | Wareneinkauf Bewirtung – catering supplies (W) | Wareneinkauf Bewirtung – catering supplies (W) | Wareneinkauf Bewirtung – catering supplies (W) |

The template is **only available at the very first setup**, as long as no
account exists yet; an existing chart of accounts stays untouched.
Afterwards all accounts are ordinary accounts: rename, add, deactivate
(switch "Account active") or – as long as nothing is posted to them –
delete. Like all account names, the names are stored as created and are not
translated.

> **Spheres are suggestions, not tax advice:** The preset spheres make sense
> for most clubs of this kind, but are not right for every club – whether
> concert income, for example, belongs to the purpose-related business or to
> the commercial business depends on the statutes and the
> circumstances. In the sports club template, the accounts of the members'
> ordinary training (facilities, coaches, equipment, sportswear) sit in the
> ideational sphere like the membership fees that pay for it, the
> competition accounts (travel, entry fees, referees) in the purpose-related
> business. Check the assignment with your tax adviser and change it in
> the account dialog if needed (chapter 5.6).

Every account has:
- a **number** (free-form, e.g. 1200),
- a **name**,
- optionally a **short name**: it appears in selection lists and the journal
  instead of the name – handy for long names; search still finds both. The
  account header and the reports show the full name; in the account tree it
  appears on hover,
- optionally a **description** (Markdown: **bold**, *italic*, lists, links):
  it appears in the account above the bookings and explains, for example to
  a new treasurer, what the account is for,
- a **type** (income, expenses, fixed/current asset, liability, equity),
- optionally the **bank account** flag (for cash accounts – only these
  accumulate across the fiscal-year boundary),
- for cash accounts, optionally the **IBAN**. Invoices show it as the bank
  details (15.1). For importing bank statements it is only needed with
  several accounts: then it decides which cash
  account an imported transaction is posted on. This also works with
  statements that name only the account number or "bank code/account number"
  instead of the IBAN (MT940, some CSV files) – both are part of the IBAN.
  Once a cash account has an IBAN, a transaction that matches no cash account
  or several is refused with an explanation instead of a guess; the import
  preview points this out beforehand. While no cash account has an IBAN yet,
  the import asks for the account and enters the IBAN itself (chapter 3.2).
  Without any IBAN, everything ends up on the first cash account that is not a
  cash box. Spaces don't matter, the app stores it
  consistently. Removing the bank-account flag again also removes the IBAN,
- for cash accounts, the **"Counts towards the funds shown in the header"**
  flag (default: on). It only governs the single figure above the interface –
  the cash report, the assets overview and the trial balance keep counting
  every cash account. Turning it off makes sense for a fixed-term deposit
  account, say, that is not part of day-to-day business,
- an **opening balance** (starting balance, e.g. the account balance as of
  01/01).

> **Deleting accounts:** Only possible as long as **nothing** has been
> posted on them and they have no sub-accounts. Otherwise the app declines
> the deletion with an explanation – otherwise the posted amounts would
> disappear from the trial balance and the treasurer's report without anyone
> noticing.
>
> **Deactivate accounts instead of deleting:** For exactly this case, the
> account dialog has the **"Account active"** toggle. An account you switch
> off disappears from all selection lists (posting, assigning, rebooking) –
> the posted amounts, all reports and the history stay unchanged. It still
> shows in the account tree, in italics with an *inactive* note, and can be
> switched back on at any time. This way you can get accounts you no longer
> need out of the way, without being allowed to delete them.

### 2.3 Entering opening balances

Anyone not starting fresh at €0 enters the starting balances of the cash
accounts (checking, savings, cash box) as an opening balance – **Accounts**
tab → click an account → *Opening balance*. The app automatically creates
the opening posting against the equity account. This way the balance is
correct from day one.

> **Caution:** The opening balance affects the balance. Anyone later
> importing from an actual accounting file (xbuc) should *not* enter the
> balances a second time – the import brings them along.

### 2.4 Setting up receipt storage (administrator)

*Nextcloud settings → Vereinsbuchhaltung → Receipts* → *Storage type*. Three options:

- **internal (AppData):** visible only through the app.
- **Nextcloud folder managed by the app:** the app creates one subfolder
  per posting below the chosen path (e.g.
  "Vereinsbuchhaltung/Belege/<posting id>/"). The receipts are then also
  searchable in Nextcloud.
- **Watch folder (archive in the Files app):** a folder you create and
  maintain yourselves in the Files app – with any subfolders, per year or
  supplier, say. Every receipt file in it (PDF, JPG, PNG, GIF, WebP) can be
  picked when posting, and the overview reports which ones are not yet
  assigned to a posting. The app remembers the Nextcloud file id: renaming
  and moving within the folder do no harm. Receipts you upload or
  photograph in the app are stored under `<folder>/<year>/`. Nothing is
  ever deleted there – "Delete receipt" only removes the link.

**One folder is enough:** A single parent folder is all you need as the
watch folder. Its subfolders are scanned as well, nested too – for example
`Belege/Kreditoren`, `Belege/Debitoren`, `Belege/Spenden` or
`Belege/Rechnung_Gagen`, or one folder per year and month below it.
Folders and files whose name starts with a dot are skipped. The limit of
5000 files applies to the whole tree, not per folder. Files may be moved and
renamed freely within the watch folder; receipts moved out of the watch
folder count as missing.

Only Nextcloud administrators may choose or change a folder in another
user's home; this also applies to the watched folder from chapter 3.3 and to
the folders for mandate documents, invoices and SEPA XML files, which live in
the home of the receipt-storage user.
Administrators of the app without those rights choose their own home, and a
foreign folder that is already set up stays valid.

The watch folder has to exist beforehand and must not overlap with the
watched folder for bank statements (chapter 3.3). As soon as a user is
chosen, "Choose folder…" opens the folder tree of their home; click the
folder and "Apply" – in watch mode the path cannot be typed by hand. When
switching over, the app
fills in the file id for receipts it stored in the user folder itself so
far – the existing receipt folder can thus become the watch folder
directly. If you choose a different folder, the old receipts count as
missing until you move them there. Receipts in the internal storage stay
where they are and remain readable.

**Invoice inbox by email:** with a watch folder set up, the app can also fetch
invoices from a mailbox by itself. Set it up under *Nextcloud settings →
Vereinsbuchhaltung → Receipts* → card *Invoice inbox by email*: switch it on,
enter IMAP server, user name and password, then "Check connection and save".
It is only saved if the login succeeds.

- **A separate mailbox** just for invoices works best, such as
  `invoices@club.org`. Only what arrives after switching it on is fetched;
  older messages stay where they are. If you switch fetching off and later on
  again with the same login, it catches up on what it missed. With a
  different server, user name or folder it starts afresh: please look through
  what arrived in between yourself. If the provider renumbers the mailbox, for
  example after a move, you get a message about it.
- **What happens:** every 15 minutes the app puts attached PDFs and images of
  up to 20 MB into the watch folder, subfolder `E-Mail-Eingang/<year>/`. From
  the inbox you create a posting or assign the receipt to an existing one, as
  with any other file (section 4.3). "Fetch now" does not wait for the next
  run. The app only reads the mailbox: messages stay there, also as unread.
- **Daily limit:** the app fetches at most about 200 receipts or 500 MB per
  day. The rest stays in the mailbox and follows from the next day; you get a
  message about it. This way nobody can fill your storage and the inbox with
  masses of emails. Delete what you do not want in the mailbox, and the app
  will no longer fetch it.
- **Notification:** bookkeepers and administrators get a message with file
  names and sender, without the attachment. Each person chooses push
  notification or email: *Personal settings → Notifications →
  Vereinsbuchhaltung*. This requires the Nextcloud app "Activity" to be
  enabled. Nextcloud administrators without a role in the app are only
  notified if there is nobody else. If fetching fails for more than six
  hours, the administrators are told.
- **What is not imported:** other file types, such as ZIP, Word or an
  XRechnung as a plain XML file. The notification names such attachments so
  you can look at them in the mailbox. Invoices that are only text or a link
  in the email, and images in the signature, are ignored without a message.
- **Only certain senders:** if you wish, only listed addresses or domains
  count. This keeps advertising out but does not protect against fraud:
  sender details can be forged. For every invoice, check that the service was
  provided and that the IBAN is right.
- **Malware:** the app decides by content, not by name, what a file is; this
  keeps programs out of the folder. A PDF can still be harmful, though. If a
  virus scanner is set up in Nextcloud (app "Antivirus for files"), it checks
  every attachment on saving, and rejected files are reported. Without a
  virus scanner, take the same care as in your email program.
- **Providers:** the connection is always encrypted. Google and some others
  require an app password. Microsoft 365 no longer allows password logins for
  IMAP and therefore does not work; forwarding to another mailbox helps
  there. A mail server in the internal network must be permitted by the
  Nextcloud administration (`allow_local_remote_servers`).
- **Login data:** the password is stored encrypted in the database, is never
  shown again and is not part of the backup (chapter 12). Whoever changes the
  server or user name enters it again.

### 2.5 Naming the club (administrator)

*Nextcloud settings → Vereinsbuchhaltung → Club* → *Club name* card: enter the name and save. It appears in the header of the
treasurer's report (chapter 7). A small thing with a big effect at the
general assembly.

The app's emails (invoices, dunning letters, pre-notifications, welcome
emails, mandate confirmations) then also show the club name as the sender
and in the footer instead of the Nextcloud's name. The sender address stays
the one from the Nextcloud mail settings. If a club email is set in the
*Club details* card, replies go to that address.

**Club details.** Also under *Club* is the *Club details* card: address, tax
number or VAT ID, register of associations, board, phone, email and an
optional note on non-profit status. Invoices (chapter 15.1) and donation
receipts (13.12) take the name, address and tax number from here; that is why
the card is always visible, even when the invoice module is off.

**Club currency.** The same page has a *Club currency* card. Out of the box
the app works in euros. You can also choose Swiss franc (CHF), British pound
(GBP), Danish, Swedish and Norwegian krone (DKK, SEK, NOK), złoty (PLN) and
Czech koruna (CZK). The currency sets the sign after every amount – in the
interface, reports, exports, invoices and emails. The number format stays
German (`1.234,50 CHF`). Nothing is converted: all of a club's amounts are in
one currency. Statutory limits such as the €45,000 threshold or the
small-business limits under § 19 UStG remain in euros.

SEPA direct debit and GiroCode exist only in euros. In any other currency the
app hides mandates, the direct debit run and the SEPA settings; invoices,
payment requests and expense transfers come without a GiroCode. Associations in Switzerland and Liechtenstein get the payment part of the QR-bill on invoices instead (section 15.14). Switching
away from the euro is only possible when no mandate is in force any more (all
ended), no released collection is waiting to be submitted and no contribution
assignment is still paid by direct debit – switch those to bank transfer first. The page
reloads after saving.

### 2.6 Corporate design (optional)

*Nextcloud settings → Vereinsbuchhaltung → Club* → *Corporate design* card: upload a **club logo**
(PNG, JPG or WebP) and choose an **accent color**. Both appear automatically
in the **short report for board meetings** (chapter 7.3) – the treasurer's
report itself deliberately stays plain and neutral. The logo also appears
on invoices and at the top of the app's emails, replacing the Nextcloud
logo there. Entirely optional: the short report works just as well without
a logo, just without brand recognition.

### 2.7 Defining the fiscal year (only if it isn't the calendar year)

Out of the box the app works in the **calendar year** (1 January to
31 December). Anyone keeping it that way can skip this step – there is
nothing to configure.

If your fiscal year runs differently – October to September, the school
year from August to July, or by semester – set that up **once at the
start**: *Nextcloud settings → Vereinsbuchhaltung → Fiscal year* (administrators only). How it works and
what happens to existing postings is described in **chapter 8.1**.

> **Best done first:** Switching the rule reassigns every existing posting
> to its new period and renumbers the postings. That is intended and
> harmless – but the less has been posted, the less there is to check. As
> soon as one period is finalized, switching is no longer possible at all
> (chapter 8.1).

---

## 3. Getting data into the system

### 3.1 xbuc import from "zero Buchhaltung"

Anyone who has worked with *zero Buchhaltung* so far can take over accounts
and postings completely: *Nextcloud settings → Vereinsbuchhaltung → Data import* → *From "zero Buchhaltung"
(.xbuc)* → choose file.

- **Merge mode (default):** Only missing accounts are created, postings
  already present are recognized via a fingerprint and skipped. This lets
  you import several yearly files **one after another** without creating
  duplicates.
- **Fiscal year:** The app reads the file's date range and looks for the
  period it falls into (chapter 8.1). If none fits, or it should be a
  different one, pick it from the list of your periods. Postings outside
  that period are reported and can be dated to its first or last day – with
  a fiscal year running October to September that means 01/10 or 30/09, not
  01/01 or 31/12.
- **Opening balances** on a multi-year import: recognized and skipped when
  they're already covered by prior-year postings – the app warns on
  deviations.
- **Reset mode** ("delete all data first," administrators only): replaces
  all data completely. **Caution:** irreversible (see 12.1).

> **Important:** The merge import is blocked if an affected period is
> already **closed** (chapter 8). A closed period is finalized and can no
> longer be changed – not even by an import.

**Umlauts and special characters:** zero Buchhaltung sometimes writes them as
codes (`M&#252;ller`, `M#252;ller`, also multiply encoded). The import turns
every one of these forms back into the character. Texts that older versions
of the app stored with such codes were repaired once by the update to 0.41.2;
the changes are listed under *Reports* → *Log* as "Special characters
repaired", with the old and new text. This also applies to closed periods –
only the spelling was changed.

### 3.2 Importing bank statements (transactions)

For ongoing transactions: **Bookings** tab → *Import transactions* → drag
the bank's file here or choose it.

**Which format?** The app recognizes four and determines the format from
the content – it doesn't care about the file extension:

| Format | Usually named like this in online banking | Recommendation |
|---|---|---|
| **CSV-CAMT** | "CSV-CAMT format", "transactions as CSV" | works, but every bank builds the columns differently |
| **CAMT.053** (XML) | "CAMT", "ISO 20022", "XML" | **best choice**, if offered |
| **CAMT.052** (XML) | "CAMT.052", "account report", "daily report" | good if there is no CAMT.053 |
| **MT940** | "MT940", "SWIFT", file often ends in `.sta` | also good |

**ZIP archives:** If your bank delivers its statements bundled as a ZIP, for
example one CAMT file per day, simply use the ZIP: the app reads every file
in it. All files in the archive must have the same format; days without
transactions and macOS extras (`__MACOSX`, `.DS_Store`) don't matter.
Limits: at most 400 files and at most 20 MB unpacked. This also applies to
the watch folder (section 3.3).

CAMT.052 entries are structured exactly like CAMT.053. Intraday reports
often still contain pending transactions; as with CAMT.053, the app only
takes them over once a later report shows them as booked. Entries reported
twice are caught by the duplicate check.

Why CAMT.053 is the best choice: sign, date and payment parties are
explicitly tagged there. With CSV, the app has to guess the columns from
their headers – that works with the common banks, but not with certainty.

> **Several bank accounts?** Then it also matters that the statement names
> its own account and that every cash account has its **IBAN** – that's how
> the app tells which cash account to post on (chapter 2.2). CAMT.053 always
> carries the IBAN, MT940 often only "bank code/account number", and CSV
> depending on the bank; the app matches account number and bank code
> against the IBAN on the cash account. A statement without any account
> details ends up on the first cash account that is not a cash box – when in
> doubt, use CAMT.053.
>
> **At the first import the app asks:** if there are several cash accounts but
> no IBAN yet, the preview shows *"Which cash account does the statement belong
> to?"*. The app enters the IBAN from the file on the chosen account and does
> not ask again.

- **Duplicate check:** postings already imported are automatically
  recognized – also against those previously imported via xbuc, and **also
  across format boundaries**. So you can safely reload the same file, and
  likewise the same statement once as CSV and once as CAMT.
- **Pending transactions** (shown as "PDNG" in CAMT, recognizable by
  "transaction pending" in the *Info* column in CSV) are skipped. They often
  still change before being posted for good – taking them over now would
  mean getting them a second time later.
- **Zero-amount postings** (e.g. ABSCHLUSS) and bank-internal postings are
  handled sensibly (skipped, or left bookable, as appropriate).
- **Batch postings** (a single direct-debit submission with many individual
  items) remain *one* posting – the same way the bank posted it. The
  purpose text carries a note about the number of items.
- **SEPA references (fees module):** if you use the fees module, you get an
  additional evaluation. The app reads end-to-end ID, mandate reference and
  return reason from the statement (most precisely with CAMT.053) and files
  suggestions for collection credits, returned debits and matching incoming
  payments in the *Bank reconciliation* segment (chapter 13.10). The
  transactions themselves stay under *To assign*; nothing is posted before you
  have judged it.
- After the import, a preview shows *new* / *duplicates* / *total*.

#### Importing PayPal transactions

The PayPal activity download can also be loaded in the normal import
(*Import transactions*); the app recognizes it from its content, and so
does the watch folder (section 3.3). This brings the PayPal account into
the books as a cash account of its own.

1. **Export at PayPal:** *Activity* → *Reports* → *Activity download*. For
   private accounts it also works via *Statements* → *Download activity*.
   Choose the **CSV** format with "All transactions" and the period you
   want. The German-language activity download is the one that is
   recognized.
2. **Create a cash account:** in the **Accounts** tab, create a cash
   account for PayPal and enter the PayPal account's email address in the
   field **PayPal address (optional)**, for example `kasse@example.org`.
   The field only appears on bank accounts; separate several addresses with
   commas. The import assigns the rows by this address. If no address
   matches, the preview names the address from the file and asks you to
   enter it. PayPal transactions never end up on the current account.
3. **Load the file** like any bank statement and check the preview.

**Which rows are taken over:**

- Every row whose balance impact ("Auswirkung auf Guthaben" column) is
  **Soll** (debit) or **Haben** (credit) in the club currency. This includes rows that are still
  *pending*, so the PayPal balance in the app matches the balance at
  PayPal.
- Note rows ("Memo") and foreign-currency rows are skipped; the preview
  shows how many ("{n} skipped"). With a currency conversion, the row in
  the club currency carries the amount.

**Fees:** a fee becomes a bank transaction of its own with the
counterparty "PayPal" and the purpose "PayPal fee for <transaction code>".
The main transaction carries the gross amount.

All fees can be posted with *one* auto-assignment rule (chapter 4.1): it
matches the purpose "PayPal fee" and points to a bank-fees account, for
example "Nebenkosten des Geldverkehrs" (bank charges).

The fee text follows the language at the time of import; the watch folder
uses the instance's default language. With mixed languages, create the rule
once per language, or use the payee instead of the purpose: rule
field *Payee*, value "PayPal". That rule works regardless of the
language, but it also matches any other transaction whose payee
contains "PayPal", which is rare. The purpose rule remains the recommended
default.

**Purpose of the main transaction:** subject, note and item name (all
non-empty ones, joined with " / "), followed
by "· PayPal <transaction code>". If the name is empty (for example for
"Bankgutschrift auf PayPal-Konto"), the name of the related transaction is
used instead.

**Duplicates:** the app recognizes transactions by the PayPal transaction
code. Overlapping or repeated exports and a row changing from *pending* to
*completed* create no duplicates.

**Rejected debits:** PayPal lists a rejected debit and its reversal under the
same transaction code. The app imports both; they cancel each other out.
Assign both to the same account.

**Top-up from the bank account:** the "Bankgutschrift auf PayPal-Konto"
also appears on the current account's statement. It is a transfer between
two of your own cash accounts and is handled like any other transfer (rule
or manual assignment, chapter 4.1).

**Switching from your own conversion script:** data imported earlier by a
script is not recognized as a duplicate. Export the first PayPal file
starting the day after the last script import. If the own-account column of
a bank CSV carries a label starting with "PayPal" (for example an account
nickname), the app treats it as a PayPal account. Rename the nickname or
include the IBAN column in the export.

**Pending payments that fail later:** if PayPal adds no counter-row for
them, the transaction stays in the app. The account reconciliation (section
5.9) shows the difference.

### 3.3 Reading in bank statements automatically (watch folder)

Anyone doing the same thing every month can skip the upload:
*Nextcloud settings → Vereinsbuchhaltung → Automatically import bank statements*
(administrators only). After switching it on you enter a Nextcloud user and a
folder in their files, for example `Vereinsbuchhaltung/Kontoauszüge`.
"Choose folder…" next to the path field opens the folder tree of the
user's home; click the folder and "Apply". Only Nextcloud administrators may
choose another user's home.

From then on, it's enough to drop the statement downloaded from online
banking into this folder – also from a phone or directly from the Nextcloud
app. The app checks hourly and reads in new files. Afterwards the file moves
to `verarbeitet/`; if it couldn't be read, to `fehler/`, with a text file
next to it naming the reason. **Nothing is deleted.** PDFs and images are
left untouched: they are receipts, not statements. For the same reason the
watch folder must not overlap the receipt watch folder – the settings reject
that, even when the same folder is entered for two users via a share.

> **What this is not:** a fetch from the bank. Downloading the statement
> still has to be done by a human – the app does not fetch it itself.

> **Requirement:** The Nextcloud instance must run background jobs via
> **system cron** (Administration → Basic settings). If it says "AJAX"
> there, they only run as long as someone has Nextcloud open – the watch
> folder then behaves unreliably. When in doubt, ask your administrator.

The process is then recorded in the change log (chapter 9.2), recognizable
by the actor "automatic (watch folder)".

The imported transactions land in the **Bookings → To assign** tab and wait
there for their assignment (chapter 4.1).

> **Note:** Importing a bank statement does *not yet* create postings, only
> the raw bank transactions – regardless of which format, and whether by
> hand or via the watch folder. Only the **assignment** to a counter-account
> turns it into a posting. This is intentional: it keeps you in control of
> what's actually posted.

---

## 4. Day-to-day work: posting and assigning

You'll spend most of your time on two activities: **assigning bank
transactions** and recording **manual postings** (cash expenses, transfers
without a CSV, internal rebookings).

### 4.1 Assigning bank transactions

**Bookings → To assign** tab. Every open bank transaction gets assigned a
**counter-account** – via dropdown or (on mobile) a selection sheet. The
posting is created automatically from the assignment:

- *Incoming payment* (membership fee in): debit Bank / credit Membership
  fees.
- *Outgoing payment* (insurance out): debit Insurance / credit Bank.

**Conveniences:**

- **Assignment suggestions:** The app suggests a counter-account as soon as
  there's a matching rule or a previous assignment for this payment
  partner. One click on "✓ apply suggestion" is enough.
- **AI suggestions (optional, experimental):** For transactions that match neither a rule
  nor an earlier assignment, the **"Get AI suggestions"** button asks your
  Nextcloud's AI. The answers appear after a short while as "✓ AI
  suggestion"; nothing is posted until you accept one. Check each of them: an
  AI can be wrong even about transactions that sound clear. Afterwards the app
  offers to create a rule for the payment partner. A rule posts without asking
  at the next import, so it is only created when you click.
  - *Switching it on (administrator):* *Nextcloud settings →
    Vereinsbuchhaltung → AI suggestions*. This requires an AI provider for
    text, set up by a Nextcloud administrator. The feature is off by default.
  - *Data protection:* the provider receives payment partner, purpose, amount
    and the list of accounts – these often contain names of members. The app
    removes IBANs beforehand. If the provider does not run on your own
    systems, the club needs a legal basis and a data processing agreement
    (Art. 28 GDPR). The app deletes its requests from Nextcloud as soon as all
    transactions in them are assigned, after about two weeks at the latest,
    and immediately when you switch the feature off. It has no influence on
    what the provider itself stores.
- **Auto-assignment rules:** Recurring postings (e.g. "rent, landlord
  Müller → 5100 Rent") can be automated. A rule can be created directly
  from an already-posted transaction via the **lightning-bolt button**, or
  maintained in the *Rules* sub-tab (Bookings tab, administrators/
  bookkeepers only). During import, rules can be applied automatically
  (checkbox "apply auto-assignment rules"); via the watch folder
  (chapter 3.3) this always happens.
- **Splitting a transaction by rule:** Below the rule form you can add
  **fixed shares** – each with an account, an amount and, if cost centres
  are switched on, optionally a cost centre. When the rule applies, these
  amounts go to their accounts and whatever is left goes to the
  **remainder account** (the "contra account" field is then labelled that
  way). Example: of a membership fee, €10 go to the youth department and
  €5 to the tennis department, the rest stays with the main club. Shares
  apply to incoming and outgoing payments alike. If a transaction is
  **smaller** than the shares combined (a reduced fee, say), the rule does
  not apply: the transaction stays under *To assign*, and the watch folder
  reports it as unassigned – so a wrong amount is never posted silently. In
  the assignment list, "✓ apply suggestion" for such a rule opens the
  *Split transaction* dialog with the parts already calculated; nothing is
  posted until you confirm there. Deleting an account that is used in a
  share removes the whole rule. Each account may appear only once in a rule –
  not even as a share and as the remainder account at the same time.
- **Search by text or amount:** The search field above the list finds
  payment partner and purpose – and with a number such as `12,50`, `1.250`
  or `18,75 €` also transactions of exactly that amount. A dot separates
  thousands, the comma the cents (German notation). The same search applies
  under *All entries*; there an amount also finds a single part of a split
  posting, and text or entry number match as before.
- **Hand over receipts right away:** With a watch folder set up (chapter
  2.4) every row has a **paperclip**. Through it you queue one or more
  receipts from the folder; they appear as small chips below the
  transaction, an × takes one out again. As soon as you assign the
  transaction – via the dropdown, a suggestion or "Split…" – the queued
  receipts are attached to the new posting. A queued receipt is no longer
  offered for the other transactions.

Anyone who assigned something by mistake can remove it again at any time
("– not assigned –") – as long as the period is still open.

**Cost centre right when assigning:** if the chosen account requires a cost
centre or another entry (the "… required" switch on the account, chapter 5.8),
nothing is posted straight away. The **Assign transaction** window opens
with the transaction, the account and the fields for the entries – also
proportionally via "Distribute across several…". **Assign** posts,
**Cancel** leaves the transaction unassigned, and "Split…" switches to
splitting across several accounts. If a suggestion from a rule already
brings the entry for the whole amount, it is posted directly as usual.
Accounts without a required entry are still assigned with one click; to
add a cost centre there, open the entry afterwards or use "Split…" with at
least two rows – also on the same account, for instance one cost centre per
partial amount (see below). The split does not accept a single row.

**A transaction that contains more than one thing at once: "Split…"**

Sometimes a single transfer contains more than one thing – someone pays
their annual fee and adds a donation on top, or an invoice belongs half to
two projects. Such a transaction doesn't belong on *one* counter-account.

Click **"Split…"** in the row. A window opens with the transaction at the
top and a list below: one account and one partial amount per row, "+ add
row" for more. Top right always shows how much is still open ("remaining:
€70.00") or "✓ balanced". **Assigning** only works once the split adds up –
this way no amount can get lost. "Apply remainder" writes the open amount
into the last row.

Example: an incoming payment of €250.00 from Ms. Meier → €180.00 to
*Membership fees*, €70.00 to *Donations*. This creates **one** posting with
three lines; in the treasurer's report and the reporting-group report, both
amounts appear separately.

The same account may also appear in several rows – for instance to give each
partial amount its own cost centre. Example: a €100.00 supermarket purchase →
€50.00 to *Event costs* with the cost centre *Youth*, €50.00 to *Event costs*
with *Seniors*. When saving, the app combines such rows into **one** posting
line, here €100.00 on *Event costs*; the cost-centre shares (€50.00 Youth,
€50.00 Seniors) sit side by side on it, just as with "Split across several…"
(chapter 5.8). The window points this out as soon as an account is chosen
twice. If only one account is left after combining, as here, the transaction
is assigned to that account in the ordinary way, not as a split. The split in
the entry dialog (*Split amount*) and split rules still take each account
only once.

A partial amount may also be **negative** – for instance a deposit refund or a
credit that the transaction already nets off. Example: a €100.00 payment to the
drinks supplier → €120.00 to *Event costs* and −€20.00 to *Deposits*. The app
books the negative row on the opposite side, here €20.00 on the credit side of
*Deposits*; together, with their signs, the partial amounts make up the
transaction. Cost centres of a negative row get negative amounts as well (in
the example −€20.00 *Youth*) and reduce that cost centre in the report. Only 0
is not allowed as a partial amount. If an account appears in the split with
both a positive and a negative amount, please net them yourself in one row.
The split in the entry dialog still takes positive amounts only.

> A split transaction shows "Split across several accounts" in the list
> instead of an account name – there is no longer a single account to show
> there. For suggestions, the app deliberately does **not** remember such an
> assignment: a suggestion "account X" would be wrong for a split
> transaction. Removing and re-assigning works as usual.

**Proposals from other apps**

Other Nextcloud apps can send you booking proposals – for example a
membership app that reports a fee collection or a returned debit. A proposal
is only a note: it changes neither the cash balance nor the "open" totals,
does not count as a bank transaction and is never posted by itself. It is
posted only when you do it. How other apps deliver proposals is described in
`docs/api/proposals.md`.

When there are open proposals, the section **"Proposals from other apps"**
appears above the list under *To assign* – for bookkeepers (and
administrators) only, never for auditors. Each row shows date, text, amount,
the proposed account ("no account proposed" if the app named none) and the
delivering app ("Other app" if it did not name itself). If the app named a
file in Nextcloud, "Open file" leads there; it is not attached to the
posting.

- **Create entry** opens the booking dialog, prefilled with date, text,
  amount and account; the cash account selected is the first cash account
  of the chart of accounts (in the standard chart the cash box). The kind
  follows the sign: a positive amount is income, a negative one an expense.
  Nothing is posted until you confirm the dialog; then the proposal counts
  as booked and disappears from the section. If the date lies in a closed
  financial year, the button is disabled. If the proposed account does not
  fit the kind – for example a returned debit (negative amount) on an
  income account –, the category stays empty in simple mode and a hint
  asks you to choose a category or to book in expert mode, where debit and
  credit are already prefilled.
  **"Create entry" is for money that never shows up as a bank
  transaction** (cash, for example). If the money comes in through the bank
  statement, wait for the bank transaction and use the chip there (below).
  Otherwise the income is in the journal twice: once from the proposal and
  once more when the transaction from the bank statement is assigned.
- **Discard** asks for confirmation and then takes the proposal out of the
  section without posting. The delivering app sees it as dismissed from then
  on; it does not come back, even if that app delivers it again.
- **Chip "Split as proposed by …":** if a proposal fits an open bank
  transaction, the row offers the chip "Split as proposed by *app*", like
  "✓ Use suggestion" otherwise. It only appears when the match is
  unambiguous: exactly one proposal – or a whole group that the app reported
  together, such as the fees of one collection – adds up to the amount of
  the transaction, all proposals of it have an account, their date is at
  most 7 days from the booking date, and the same proposal fits no other
  open transaction. Mixed signs within a group (fees and one charge in one
  amount) give no chip; the proposals stay in the section. Two proposals of
  a group on the same account are merged into one part, their cost centres
  into shares of it. Point at the chip with the mouse and it lists the text
  and amount of every proposal it stands for.
  What a click does depends on the accounts: if all proposals are on
  **one** account, the click assigns the transaction at once, like
  "✓ Use suggestion", including the shares per cost centre. Only if the
  account requires a detail that the proposals do not bring does *Assign
  transaction* open first. If the proposals are spread over **several**
  accounts, the chip opens *Split transaction*: you can still change
  accounts and amounts there before you confirm; the proposals then count
  as booked with what you actually booked.
  If the delivering app changed a proposal while you had it in front of you
  (dialog open, or the chip still showing the old state), nothing is
  posted: you see a message, the dialog closes, and proposals and chips are
  reloaded. The exception is "Undo" right after removing an assignment: it
  restores the previous assignment with the same proposals, even if the app
  has just changed one of them.
- **Transaction already assigned:** if the bank transaction was already
  assigned without the chip – by a rule during import, by hand, or because
  no chip was possible –, the proposals stay open. To connect them with
  that transaction, delete its booking under *All entries* (receipts
  attached to it go with it): the transaction is back under *To assign*,
  and if the proposals fit, the chip appears. If no chip is possible (mixed
  signs, more than 7 days apart, an ambiguous amount) and the money is
  already booked another way, **discard** the proposals – "Create entry"
  would book it a second time.
- **Open again:** if you delete the booking or remove the assignment of the
  transaction, the proposals are open again and show up in the section.
  "Undo" after removing restores the assignment together with its
  proposals; it is offered only for a transaction with one contra account,
  not for a split one. If you merely assign the transaction anew (for
  example to another account), the proposals stay booked; only if you
  confirm a chip with other proposals do those take their place.

### 4.2 Creating manual postings

**"+ New"** button (top right, or on mobile the large "+" button), then **Entry**. Depending on role and on whether the invoice module is on, the menu also offers **Member** (contributions on) and **Invoice**. Recurring invoices are created in the invoice list under "Recurring" or in the invoice editor.

**Simple mode** (default): you only choose *income* or *expense*, a
**category** (what for? e.g. "Insurance") and a **cash account** (bank or
cash box), plus date, amount and description. The app assembles the correct
debit/credit posting.

**Expert mode** ("Expert mode" toggle): for choosing debit and credit
directly – needed for postings that aren't clearly income or expense (e.g.
internal rebookings from checking to savings, provisions).

Every posting can be assigned a **receipt number** (e.g. the invoice
number) – optional, but helpful for the audit.

**Splitting an amount (split posting):** the *Split amount* toggle turns
the single category into a list – the same as when assigning
(chapter 4.1), just for a posting you record yourself. The **total amount**
is shown at the top, the split below with a running remainder display; the
cash account stays a single line for the full amount. In expert mode you
can additionally choose **which side** is split (debit or credit).

> On the very first opening of the posting dialog on desktop, a brief
> **three-step tour** walks through the most important fields (income/
> expense, category, cash account). It only appears once and can be
> skipped.

### 4.3 Attaching receipts

**Receipts** can be attached to every posting (PDF, JPG, PNG, GIF, WebP;
max. 20 MB per file). Five ways:

- **When creating:** in the *New posting* dialog under *Receipts* via
  "attach" – on mobile also via "photograph" straight from the camera. The
  files are uploaded as soon as the posting is saved.
- **Afterwards:** open the posting (pencil icon) → *Receipts* section →
  "attach".
- **From the watch folder** (if set up, chapter 2.4): "Pick from folder"
  lists the files of the folder with a search across file name, subfolder
  and entry number and a preview before assigning. By default only the ones
  not yet assigned ("open only"); the same file may, however, be attached
  to several postings (e.g. a split invoice).
- **While assigning** a bank transaction, via the paperclip in its row
  (chapter 4.1) – no detour through *All entries*.
- **To several postings at once** (with the watch folder, on desktop): in
  *All entries*, select the postings with the boxes at the front – shift-click
  for a whole range, the box in the header for all shown –, then "Assign
  receipt…" in the bar below the list. The chosen file is then attached to
  every selected posting; where it was already attached, it stays a single
  link. Handy together with "no receipt only" and the search, e.g. for
  all debits of an annual contract.
- **Several files** at once are possible.

**Suggestions:** With a watch folder set up (chapter 2.4), the app suggests
matching receipts for a posting. To do so it reads the files of the folder:
always the file name, the content only for PDFs with a text layer and for
e-invoices (ZUGFeRD/XRechnung). Photos and scanned images are considered by
their name only; there is no text recognition (OCR). Reading is done by a
background job that runs every 10 minutes (the Nextcloud system cron is
recommended), and additionally on demand when a dialog is opened.

- **certain:** The posting's invoice number appears in the file and the
  amount is the same – and the pair is unambiguous in both directions (the
  file matches no other posting, the posting no other file).
- **possible:** the invoice number alone, or amount and date together (the
  date in the file lies between 90 days before and 10 days after the posting
  date).
- In the posting dialog, the "Pick from folder" side panel shows a
  **Suggestions** section at the top with "certain" or "possible" and the
  reason per file, such as "Invoice no. … in the file name" or "Amount … in
  the receipt". One click takes the file over into the waiting list, just
  like picking it from the list; as usual it is only attached on "Save".
  While files are still being read, it says "n receipts are still being
  read".
- In the posting list and under **Recent entries** on the overview, an icon on
  every posting without a receipt shows that a suggestion exists: paperclip with a check mark for "certain", question
  mark in a circle for "possible". A click opens the posting with the side
  panel – on a smartphone too.
- The button **"Assign n receipts"** above the list opens a dialog with all
  certain pairs. Only the ticked ones are assigned; the tick can be removed
  per pair. Pairs that can no longer be assigned (file meanwhile taken
  elsewhere, no longer in the folder, or fiscal year closed) are reported
  with the reason. Postings in closed fiscal years get no suggestion at all.
- **Nothing is ever linked without confirmation.** Suggestions and dialog
  exist only for users with write permission and only with a watch folder
  set up.

**Folder tree or list:** The files of the watch folder appear as a **folder
tree**. Each folder shows how many receipts in it are still open and how
many are already assigned (subfolders included); on opening, only folders
with open receipts are expanded. Each file shows its status – *open*, or
*assigned* with the entry number; clicking the number opens the posting.
If you prefer the plain list of all files, untick **"Show folders"**; the
folder then appears in small print below the file name. The browser
remembers the choice.

**Receipt preview** (desktop): Clicking a file name shows the file right
next to the list – PDFs in the browser's viewer (with zoom and paging),
images as images. In the posting dialog the form stays alongside, so date,
amount and issuer can be compared with the posting. When choosing a receipt
for a bank transaction or for several postings, a strip above the list
shows what the receipt is for. The file currently shown is highlighted in
the list; the arrow keys ↑/↓ move to the next or previous one. If the
browser window is narrower than about 1500 pixels, the preview takes the
place of the list, and "List" goes back. If the preview stays empty – for
example because a hosting provider blocks embedding files – the arrow icon
at the top right opens the file in a new tab. On a smartphone the file
opens in a new tab as before.

**Sorting open receipts away** (bookkeepers and administrators): In the
inbox every open file has a checkbox, as does every folder with open
receipts. "select all open files" takes all files matching the search –
including those in collapsed folders –, Shift-click selects a range.
"Move to…" puts the selection into a subfolder of the watch folder, e.g.
`_Clarify` for everything to be discussed with the club office; a new
subfolder can be created on the spot. The files stay in the watch folder
and can still be assigned. Files with the same name in the target are not
overwritten but numbered ("Invoice (2).pdf"). Assigned files cannot be
moved, and moving out of the watch folder is only possible in the Files
app.

**Finding duplicates:** The **"Duplicates"** view at the top of the inbox
shows files with exactly the same content – the same invoice filed twice,
under another name or in another folder. Each copy is marked *assigned*
(attached to a posting), *keep* (no copy is assigned, the oldest stays) or
*can go*. If two copies are attached to different postings, the group warns
"possibly booked twice". "Select all "can go"" followed by "Move to…"
`_Duplicates` collects the surplus copies in one folder, which you then
delete in the Files app – the app itself deletes nothing. Only the exact
content is compared: a second scan of the same invoice is a different file
to the app. The first search reads all files of equal size once and may
take a moment for large folders; after that it is faster.

With a watch folder the **overview** also shows "x documents not yet
assigned to a posting": everything that lies in the folder but is not
attached to any posting yet – an invoice still to be paid, for instance.
"View" opens the inbox, "Create posting" takes the file straight into a new
posting. A second tile warns when the file of a receipt was deleted in the
Files app or moved out of the watch folder; back in the folder or restored
from the trash, it is back.

**Pre-filling a posting from the receipt:** "Create entry" in the inbox reads
the file first and pre-fills the new posting with whatever can be read
reliably – without any AI. The button briefly shows a spinner; the dialog
opens as an **expense** with the file in the waiting list.

- **What is pre-filled:** amount, receipt date, entry description
  ("Company – invoice number", or just the one that is present), receipt no.
  (the invoice number) and the category (in expert mode the expense account
  on the debit side). The cash account stays the default cash account. If
  the receipt date is missing, today's date stays as usual.
- **"recognized" mark:** every pre-filled field carries it until you change
  that field. Below the form an info line states what was read ("Recognized
  from e-invoice" or "Recognized from the PDF text"), plus the VAT per rate
  and the IBAN of the invoicing party where available. The line is for
  information only: the gross amount is posted, the app does not post VAT.
  If a receipt is in a currency other than the association's, the amount
  stays empty and the info line states amount and currency for converting.
  For e-invoices the currency is part of the invoice; for PDFs with a text
  layer a currency sign or code next to the total counts (such as "$",
  "USD" or "CHF"); without one, the association's currency applies. Next to
  the total means directly before or after it, also in brackets, or between
  the keyword and the amount ("Total (EUR): 119.00"). If the currency there
  is one the app does not know, if two different currencies appear, or if a
  currency appears only further along the line, the amount stays empty.
- **E-invoices** (ZUGFeRD/Factur-X, i.e. a PDF with an embedded invoice) are
  read completely and exactly. Credit notes and the association's own
  outgoing invoices lying in the folder produce no pre-filling.
- **PDFs with a text layer:** the amount only if exactly one amount
  follows a word such as "Gesamtbetrag", "Rechnungsbetrag", "Total",
  "Amount due" or "Grand total", with only words such as "gross" or "incl.
  VAT" in between; subtotals and net, tax or discount lines do not count,
  nor do lines such as "Total paid" or "Total weight 2.50 kg"; a percentage
  in front does no harm. If several such lines state different amounts (for
  example the total and the amount payable after a cash discount or a
  deposit), the amount stays empty. The date after "Rechnungsdatum",
  "Belegdatum" or "Invoice date" – if one of these is in the text, only it
  counts –, otherwise after a "Datum" or "Date" standing on its own (not a
  delivery, order or due date, not "Date of order"); if the text contains
  no such word at all, a date counts only if it is the only one in the
  text. The invoice number after "Rechnungsnummer", "Invoice no." or
  "Invoice number", provided it contains a digit, is not a date and is not
  another number such as "Customer no. 12345". German
  and English keywords are both recognised, whatever the language setting.
  The app does not read a company name freely from the text but searches it
  for companies it already knows: from earlier e-invoices and from bank
  transactions in which the association paid. The association's own name
  does not count, nor do payees from whom money has also come in (such as
  members); if two different known companies occur in the text, the
  company stays empty. If the receipt mentions just one known company that
  is not the one invoicing (such as the association's bank or a payment
  service), the app may take it for the invoicing party – its name then
  appears in the entry description, where you see it. **If anything is
  ambiguous, the field stays empty** – better empty than wrong.
- **Where the category comes from:** the field states its origin. First an
  **earlier posting** of the last 24 months with an e-invoice from the same
  company attached ("from an earlier booking"), then **bank transactions**
  in which the association paid that company ("from bank transactions"),
  finally an **auto-assignment rule** on the payee whose search text occurs
  in the company or the receipt ("from a bank rule"; rules on the payment
  reference and split rules do not count). Only active expense accounts are
  suggested; with several hits, the most frequent account. If two accounts
  are equally frequent, the next source decides.
- **Photos and scans stay empty:** the app does not read images or PDFs
  without a text layer (there is no text recognition); the dialog then opens
  empty as before with the file in the waiting list – without an error
  message. The same applies if a file cannot be read.
- **Nothing is ever posted automatically.** The pre-filling is a
  suggestion: check it, change it if needed, then "Book". Closing the
  dialog without any input of your own does not ask about discarding
  changes. If the receipt date lies in a locked period, the usual check
  applies on saving.

Pre-filling is only available via "Create entry" in the inbox, i.e. with a
watch folder set up; receipts uploaded in the posting dialog are not read.

The **paperclip indicator** in the posting list immediately shows whether,
and how many, receipts are present – missing receipts are thus visible at a
glance (important for chapter 9).

> **Tip:** Get into the habit of attaching receipts *immediately* when
> posting. Gathering them afterwards is the most common time sink before
> the annual audit.

### 4.4 Correcting and deleting postings

As long as the period is **open**, postings can be changed at any time
(pencil icon) or deleted (trash icon). While editing, the app always shows
the current state – if someone else has changed the same posting in the
meantime, a conflict message appears instead of a silent overwrite
(chapter 10).

**Split postings** can also be edited: the dialog opens with the existing
split, amounts can be moved and rows removed or added. Here too, saving
only works once the split adds up. Only postings that have several accounts
on **both** sides are excluded – the app doesn't create those itself, they
could at most come from external data; the app shows them and warns when
editing.

**Comment on a posting.** Below the accounts, the entry dialog has a
**Comment** field – for notes that belong to the posting but not into its
description: "receipt handed in later", "agreed with the board", a question
from the audit. A posting with a comment carries a speech-bubble icon in the
lists (**Entries** tab and account statement); hovering shows the text, on
mobile it is shown right on the card. The comment is **not part of the
posting itself**: it can still be added or changed in a **closed** fiscal
year (the dialog then only offers *Save comment*). Accountants and
administrators may change it, auditors can read it. Every change is recorded
in the **change log** with the old and new text. Comments do not appear in
the exports.

### 4.5 Open items (unpaid receivables)

**Bookings → Open items** tab. A lean list for receivables that haven't
been paid yet – e.g. an outstanding membership fee or an invoice sent.
The debtor (name of the person or entity owing payment) is entered here as
free text; there is no member master data behind it. The claims against
**members** (fees and charges from the contributions module, chapter 13)
appear in this list as well, with the member's name as the debtor; they are
created and managed in the *Contributions* tab (chapters 13.4 and 13.8).
Likewise, the open items of **issued invoices** are shown here for reference
only: payment and cancellation happen in the *Invoices* tab, and **Go to
invoice** takes you straight there.

A new item needs: **debtor**, **amount**, optionally a **due date** and an
**account** (for the later posting). If the due date has passed, the app
marks the item as "overdue" – the dashboard then also shows an "overdue
open items" tile with a direct link to the list. The **Open items** tab also
carries a red **badge** with the number of overdue items; hovering over it
spells it out ("3 overdue open items").

**Filter chips with counts** above the list narrow the view: *Open*, *Overdue*
(appears only while there are overdue items; they are a subset of *Open* and
exactly the number on the badge), *Paid*, *Waived* (only when something has been
waived), *Cancelled* and *All*. When the last overdue item is paid, the chip
disappears and the list falls back to *Open* instead of an empty view.

Once the money has arrived, the item is manually **marked as paid**
("Paid" button). The actual incoming payment is imported and assigned as a
bank transaction as usual (chapter 4.1) or posted manually (chapter 4.2) –
the app currently does **not automatically** reconcile open items against
bank transactions. An item can also be **cancelled** (resolved another way,
e.g. a fee waiver) or, if needed, **reopened**.

**You only see claims against members here.** Contribution and fee claims
(chapter 13.8) appear in the same list, carry the tag *Contribution* or *Fee*
and cannot be changed at this spot: instead of *Paid*, *Cancel* and *Reopen*
there is the button **"Edit in Collection"** (for auditors "View in
Collection"). It jumps to *Contributions → Collection → Claims*, narrowed to the
member. Only there do the rules of claims apply: the "paid" mark records your
name and a note, a cancellation needs a reason and works only before
submission, giving up a claim is recorded as a waiver – and a claim is never deleted. The
free items without a member (invoices and the like) you keep editing here, as
described above.

---

### 4.6 Expense reimbursement

When a member has paid something for the club out of their own pocket (postage,
supplies, travel), they submit the receipt in the app. At least **N different
administrators** approve the expense claim; **only then** an open item for the
transfer is created. Every step is recorded unalterably in the request's
history.

**Switching it on (administrator).** *Nextcloud settings → Vereinsbuchhaltung →
Expense reimbursement*: the switch **"Enable expense reimbursement"** and the
number of **required approvals** (2 by default). Nobody can approve their own
request, so at least **N + 1 administrators** are needed, otherwise the switch
flips back and the card names the reason. The switch takes effect immediately
(with the number entered); a number changed later is applied with "Save". Administrators are everybody with the administrator role (as a
person or through a group) plus the Nextcloud administrators. The feature does
not depend on the "Contribution" self-service: a member only needs the linked
Nextcloud account (13.2).

**Submitting (member).** Under *My area → Expenses* the member chooses **Submit
expense claim**. The dialog follows the former paper form:

- **Invoice:** amount, invoice date (not in the future), purpose / relation to
  the club and optionally the invoice number and supplier / shop.
- at least one **receipt** (PDF or photo, up to 20 MB).
- **Bank details:** **account holder** (prefilled with the account holder of the
  SEPA mandate or the member's name; someone claiming for a child or partner
  enters the actual holder here) and **IBAN**. Both are prefilled from the SEPA
  mandate if there is one.
- **Declaration:** the member ticks a box to confirm that the expenses were
  incurred on behalf of the club, were paid by them and have not been reimbursed
  elsewhere. Without the tick the request cannot be submitted; the confirmed
  wording is stored in the request's history.

**Travel expenses (member).** For a trip on behalf of the club – to a
tournament, a training course, an association meeting – the member chooses
**Claim travel expenses**. The invoice is replaced by the **trip details**:

- **Destination**, **Start** and **End** (date with time; the trip must not
  start in the future).
- the **items**, at most 20: **Travel costs** with the means of transport (own
  car, public transport, bicycle, other), route, optional distance in
  kilometres and amount, and **Parking fees** with an amount and an optional
  note. **+ Travel costs** and **+ Parking fees** add further items.

The **actual costs** the member enters per item are reimbursed – the ticket
price, the fuel costs, the parking fee. The app calculates the total from the
items; the request is dated on the day the trip started. **Receipts are
optional**: the member uploads tickets or parking receipts where available; for
a trip in their own car the details are enough. Purpose, bank details and
declaration are the same as for an expense claim. Daily allowances, mileage
rates and overnight stays cannot be claimed in this stage yet.

From then on the travel expense claim is an ordinary request: it gets an
expense number, goes through the same approvals and can be saved as a draft,
withdrawn and paid out. In the lists it carries the label **Travel expenses**;
the detail view shows the trip details with all items. If an administrator
corrects the amount, the items stay as the member submitted them. If the
member is anonymised, the app deletes the routes and notes of the items, as
they may contain the home address; destination, times, means of transport and
amounts remain as records.

**Several invoices** are submitted as **separate requests**. With **Submit and
add another** the bank details and the declaration stay filled in, only the
invoice is empty again. Each request is approved or rejected and paid out on its
own.

**Drafts.** If something is still missing – the invoice is on its way, the
IBAN is at home –, **Save as draft** keeps what has been entered, even without
an amount, receipt or declaration. Drafts are listed under *My area → Expenses*
above the list of requests; a click opens the draft again in the same dialog.
There it can be completed, saved again, deleted (click twice) or submitted.
The declaration is confirmed only when submitting; it is never stored with the
draft. Only the member can see a draft: administrators find it neither under
*Bookings → Expenses* nor in any count, it has no expense number, and its
receipts are kept in the app storage, not in the watch folder. Only
**Submit** turns it into an ordinary request with a number, the declaration
and a notification to the administrators. Drafts are not part of the club's
records: they are not included in backups and disappear when the member is
deleted or anonymised.

The receipts go to the receipt storage: into `<folder>/<expense year>/` of the watch
folder, otherwise into the app storage. The member never sees the watch folder.
As long as no approval exists, they can add receipts, remove them (one stays) or
**withdraw** the request.

**Approving (administrator).** *Bookings → Expenses* lists all requests; the
**To review** filter comes first, with the requests that still need your approval,
followed by **To transfer** with the approved ones and their total.
Each request has a detail view with the invoice details, bank details, receipts, the
history and these buttons (the approvals replace the "factually correct" and
"arithmetically correct" marks of the paper form: who approved when is in the history):

- **Approve:** counts your vote (each person at most once). With the last
  required approval the request becomes *Approved*, the open item is created and
  the member receives an email.
- **Reject:** with a mandatory reason. A rejection takes effect **immediately and
  is final** and needs no second vote; the member receives the reason by email and
  can submit a new request.
- **Correct amount:** with a mandatory reason, as long as the request is not
  fully approved – for instance when the receipt shows less than claimed or an
  item is not reimbursable. The original and the new amount are recorded in the
  history together with the reason, the detail view shows "claimed: …,
  corrected", and the member receives an email. **Approvals already given
  lapse**, because they applied to the old amount: the request is back to
  *Submitted* and needs all approvals again – including yours, as the
  correction itself is not an approval. If the member disagrees, they can
  withdraw the request.
- **Your own request** (when you submit expense claims as an administrator) you
  can neither approve nor reject.

The request records the number of required approvals **at submission**. If you
change the setting later, running requests keep the old value. If the app finds the
same receipt in another request, the request shows a **duplicate hint**; nothing is
blocked.

**Claim number.** Every request gets a consecutive number when submitted, such as
*AUSL-2026-0012* (restarting at 1 each year; existing requests received theirs
retroactively). It appears in the request, in the list, in the payment reference
of the transfer and for members under *My area → Expenses*; the search under
*Bookings → Expenses* finds it. Change the pattern under *Settings → Expense
reimbursement → Claim numbers* (placeholders as for invoice numbers); numbers
already issued stay.

**Paying out (bookkeeper and administrator).** The approved request also appears
under *Bookings → Open items*, marked as "Expense – to be paid". Choose
**Prepare transfer** in the request: a window shows the **Girocode** (scan it with
your banking app) and, next to it, recipient, IBAN, amount and payment reference
to copy. The reference reads *AUSL-2026-0012 - <purpose>* and is shortened to 140
characters if necessary. Once you have triggered the transfer, choose **Transfer
completed**: the request notes this ("Transfer instructed") but stays approved.
Booking happens when the bank transaction arrives. Clicked by mistake? **Revert
note** undoes it.

**Assigning the bank transaction.** After the import the transaction appears under
*Bookings → To assign*. If the claim number is in the payment reference (or IBAN and
amount match), the row shows the chip **"✓ Expense claim AUSL-…"**. For any other
transfer, for example without the number in the text, choose **Assign to expense
claim…** and pick the claim yourself; the amount must match. In both cases you
choose the **expense account**. **Assign and book** books the transaction, the
request becomes *Paid out*, the open item is settled, the receipts are attached to
the posting and the member receives an email. This way the same payment never
appears twice in the books. The item does not count as a receivable (no "overdue"
items, no dunning); an expense claim can only be settled through the request, not
through *Paid* or *Cancel* in the list.

**Revert payout.** A paid-out request has a **Revert payout** button: the booking is
deleted, an assigned bank transaction shows up again under *To assign*, the request
is approved again, the item open, and the receipts are back with the request. The
same happens if someone deletes the payout booking or unassigns the transaction. The
history records it.

**Without a bank transaction (cash).** If there is no bank transaction, choose
**Book without bank transaction** in the request: the normal posting dialog opens,
prefilled with amount, text and the claim number as reference. You pick the expense
account, the money account and possibly a cost center; the usual rules of the fiscal
year apply. On saving, the request becomes *Paid out*. Do not use this path for a
transfer that will later show up on the bank statement, or you create a double
booking.

**Tile on the overview.** As long as requests are neither paid out nor rejected
or withdrawn, the overview shows an **Open expense claims** tile with count, total
and the split into "awaiting approval", "to be transferred" and "awaiting the bank transaction". *Ansehen* (View)
leads to *Bookings → Expense claims*.

**History.** Every request keeps a history that can only be appended to:
submission, every approval (with "1 of 2"), rejection, withdrawal, receipts and
the payout, each with person and time. The entries are chained; whoever altered an
entry afterwards would break the chain. The member sees status, times and reason,
but **not** which administrators approved. Administrators, bookkeepers and auditors
see the names.

**Emails.** A new request is emailed to all administrators (except the submitter).
The member receives an email at final approval, at a rejection and at the payout;
partial approvals send no email.

**Switching off and data protection.** When off, the app accepts no new requests;
existing ones stay visible and can still be processed. A member with unfinished
requests cannot be anonymized (13.13); after anonymization the reimbursement IBAN
is deleted, the receipt stays.

### 4.7 Submitting invoices for payment

Project leads receive invoices that the association should pay, for example for
renting a venue. Instead of emailing them, they submit the invoice, contract and
other documents in the app. The association checks them and transfers the money
**directly to the supplier**. Anything a person has already paid themselves belongs
under expense claims (4.6).

**Switching on (administrator).** *Nextcloud settings → Vereinsbuchhaltung →
Expense reimbursement*, card **Submit invoices**: the switch, the **groups and
users** allowed to submit, and the number of required approvals (1 by default).
Nextcloud asks for your password when you save. The feature is independent of
expense reimbursement and off by default.

- The selected people need **no role and no member record**. They see only the
  form and their own submissions, nothing from the accounts.
- Administrators and bookkeepers can also submit only if they are selected.
- Nobody approves their own invoice. One approval therefore requires at least two
  administrators.

**Submitting.** Under *My area → Invoices*, a **document and the project** are
enough. Cost centre, comment, amount, due date, supplier, invoice date and IBAN are
optional. The list shows where each invoice stands: *awaiting approval*, *to be
transferred*, *transfer is on its way* or *Paid* with the date. Until the first
approval, documents can be added and the invoice can be withdrawn.

**Adding details (bookkeeper, administrator).** The invoice appears under
*Bookings → Expenses*, marked *Invoice*. **Edit details** shows the
document right next to the fields, so you can copy the details across. If there are
several documents, the buttons with the file names switch between them; on a
smartphone, links open the documents in a new tab. Required are:

- before approval: amount, supplier and invoice date,
- before the transfer: the IBAN.

The history records every change with the old and new value and the person's name.
If the amount, supplier or invoice date changes after approval, the **approvals
lapse**. A new IBAN leaves them in place; the transfer dialog then says who entered
it and when. After the transfer, the details are locked.

**Approving (administrator).** As with expense claims. The person who added the
details may also approve. If the invoice has changed since you opened it, the app
refuses the approval and shows the current state.

**Transferring.** The **To transfer** filter is the work list: all approved invoices
and expense claims, earliest due date first, with the total and overdue ones in red.
**Transfer** opens the GiroCode and the documents. Compare the recipient and IBAN
with the document. The payment reference contains the supplier's invoice number and
our number, not the project. The invoice then sits under **Awaiting bank
transaction** until you assign the transaction as described in 4.6; the requested
cost centre is already filled in. All documents are then attached to the entry.

**Emails.** A new invoice is emailed to administrators and bookkeepers (except the
submitter). The submitter receives an email on approval, rejection and payment, if
their Nextcloud account has an address.

**Switching off, accounts and moving.** When the feature is off or a person is no
longer selected, nothing new comes in; their own submissions stay readable. When a
Nextcloud account is deleted, its permission lapses and its invoices no longer belong
to any account. The list of selected people is not part of the backup: select them
again after moving to another instance.

---

## 5. Understanding the reports

All reports relate to the **period chosen in the header** – that is your
fiscal year, so "2026" with a calendar year, or "2025/26" with a
non-calendar fiscal year (chapter 8.1). "All periods" is possible too.
Balance-sheet accounts (bank, cash) show the cumulative account balance,
income/expense accounts only the movement of the selected period.

### 5.1 Overview (dashboard)

KPI tiles: **income**, **expenses**, **result** for the period – each
compared with the **previous period** (with semesters, that is the semester
before, not "year minus one"). Plus a notice about *unassigned* bank
transactions ("assign now" jumps directly there) and a monthly income/
expense chart. It runs across the selected period: with a fiscal year from
October to September it starts in October, with a semester it shows six
bars. The dashboard is the first thing you see after logging in: does
everything look roughly right?

### 5.2 Trial balance

**Reports → Evaluation** tab. Lists all accounts with debit, credit and
balance – hierarchical, optionally including sub-accounts. Here you see at
a glance what happened on each account during the selected period. Also
exportable as CSV.

### 5.3 Account statement

Clicking an account (in the trial balance or the Accounts tab) shows the
**account statement**: every posting with a running balance and the balance
carried forward from the first day of the selected period. Ideal for
reconciling a single bank or cash balance against the bank statement.

**Sorting.** Clicking a column header (No., date, description, contra account,
debit, credit, balance) sorts the table by it; a second click reverses the
order. Each row keeps its running balance from the chronological order, and
the balance carried forward stays on top. Switching to another account
returns to chronological order.

**Exporting the account sheet.** Next to the totals are **CSV** and
**Print**: they produce the account sheet for the selected period – with the
balance carried forward, running balance and a totals row, and with "incl.
sub-accounts" also the postings of the sub-accounts. *Print* opens a
print-ready page in a new tab (print or save as PDF there), e.g. to file for
the audit. Exports are always in chronological order.

The account list on the left shortens long account names; hovering shows the
full name.

**Editing a posting.** If you notice a mistake while reviewing, correct it
right there – without switching to the journal and without noting down the
entry number. The ✎ pencil at the end of the row opens the same entry dialog
as the **Entries** tab: description, date, amount, both accounts, and turning
the entry into a split entry. After saving, the statement and its running
balance refresh immediately.

If a **receipt** is attached to the posting, the 📎 paperclip sits next to it –
a click shows it. That includes the auditor role, which cannot change anything
otherwise.

**Rebooking a wrongly assigned posting.** If only the account assignment needs
to change, this is quicker than the entry dialog: the three-dot menu ⋮ at the
end of the row holds *Rebook* (mobile: *"Wrongly assigned? Rebook to a
different account…"*), which opens the account selection. If several sides are
involved, first choose which one should be rebooked – the account currently
open is preselected, the counter-account is also available to choose. The same
menu holds *Delete*.

This only changes **the account assignment of this one side**: amount,
date, description, receipts and the other side remain unchanged, so debit
and credit can never drift apart. Postings from a closed fiscal year cannot
be rebooked, and every rebooking is recorded in the **change log** with the
source and target account.

### 5.4 Reporting groups

**Reports → Reporting groups** tab. Income, expenses and the result per
**reporting group** (e.g. departments, projects, events) with drill-down down
to individual postings. Names can be adjusted directly here.

> **A reporting group bundles accounts – it is not a second dimension on the
> posting.** Every account belongs to at most one group, so a single amount
> cannot be distributed across several groups. To split €1,000 for jerseys
> between two teams, create two accounts for it (ideally as sub-accounts of a
> shared "Equipment" account), assign each to its group, and split the posting
> across them with **"Split…"** or *Split amount* – see chapter 4.1. In the
> trial balance, *including sub-accounts* rolls the children back up into one
> total. Up to version 0.28.0 a reporting group was called a "cost center";
> that term was dropped deliberately, because in cost accounting a cost center
> is precisely the per-line second dimension. That second dimension now exists
> as a separate feature you can switch on: with **cost centres** (chapter 5.8)
> you split an amount on the same account across several teams without
> creating sub-accounts.

How the app groups accounts into reporting groups is decided by the
**reporting-group mode** (the "grouping" selector in the report header,
administrators only; described further below in this chapter):

| Mode | Reporting group is … | Fits when … |
|---|---|---|
| 2nd digit group of the account number | the second digit group, e.g. `111 51 2021` → `51` | the chart of accounts carries the reporting group in the number |
| Each account its own | the account itself | every income/expense account should be evaluated on its own |
| **Freely defined reporting groups** | the reporting group stored on the account | the reporting group doesn't follow from the account number |

The third mode makes no assumption about the chart of accounts: cost
centers are created via the **"Manage reporting groups"** button top right in
the **Reports → Reporting groups** report (code + name) and accounts are
explicitly assigned to them (administrators/bookkeepers only, changing the
mode itself administrators only) – this way even accounts with completely
different numbers can be bundled into one project. Assignment works two
ways:

- individually in the **account dialog** (Accounts tab → edit account →
  *Reporting group*); a new sub-account takes over the reporting group of its
  parent account,
- for many accounts at once in the **"Manage reporting groups"** dialog (check
  boxes, choose the reporting group, *Assign*). At the "– unassigned" tree row,
  the *Assign accounts* button opens the same dialog directly.

Reporting groups that have been created appear in the report even before any
account is assigned to them – so a forgotten assignment stands out. If a
reporting group is deleted, its accounts only lose the assignment; **postings
remain unchanged**, a reporting group itself doesn't carry any amounts.

### 5.5 Cash-account reconciliation

On the dashboard and in the evaluation: **account balance** (from the
journal) vs. **open** (not yet assigned) bank transactions. This lets you
immediately see: "My bank balance is correct, but there are still €X of
unassigned transactions I still need to work through."

If the club runs more than one cash account, the **total** across all of
them stands below the table. If at least one of them is excluded from the
funds figure (see chapter 2.2), an additional *of which funds (header)* row
appears – so you can see how the figure at the top of the page comes about
and which money is not part of it.

**Funds in the header:** At the top right the app shows the combined balance
of **all** cash accounts, not just one. If the club runs exactly one cash
account, its name still appears there. Hovering over the figure shows the
breakdown by account as a tooltip; screen readers read it out directly.

Whether a cash account matches the bank statement is checked by **account
reconciliation** (chapter 5.9).

### 5.6 Tax spheres

Nonprofit clubs must separate their income and expenses into up to four tax
spheres. This determines whether taxes are due and whether the club's
nonprofit status itself is at risk. The app helps make this separation
visible – **it does not replace tax advice.**

| Sphere | Examples | Tax treatment |
|---|---|---|
| **Ideational sphere** | membership fees, genuine donations, grants without consideration | not taxable |
| **Asset management** | interest, rental income from club premises, income from investments | generally not taxable |
| **Purpose-related business** | admission to concerts/sports events, course fees | tax-privileged despite being "commercial" |
| **Commercial business** | club restaurant, advertising with consideration, sale of goods | generally taxable above the exemption threshold |

**Assigning:** In the account dialog (Accounts tab) there's the "Tax
sphere" field – for all income/expense accounts (cash accounts and equity
are excluded). For many accounts at once: the **"Assign spheres"** button
top right in the **Reports → "Spheres"** report opens a dialog with
multi-select and name suggestions (administrators/bookkeepers only).

**Evaluating:** Reports tab → "Spheres" shows income/expenses/result per
sphere, including an "unassigned" bucket (there, the *Assign accounts*
button opens the assignment dialog directly). The treasurer's report
contains the same section, the multi-year overview an additional matrix.

> **Commercial-business exemption threshold:** currently €45,000 gross
> income per year (§ 64 (3) AO, German tax code, as of 2020) – as a sum
> across all commercial activities combined. If it's exceeded, the
> **entire** commercial business becomes taxable, not just the amount above
> the threshold. The dashboard shows a traffic light (green/yellow/red) as
> soon as there is income in the commercial business.

### 5.7 Reserves

Nonprofit clubs are allowed (and encouraged) to set aside part of their
funds as a **reserve** instead of spending everything in the same year
(§ 62 AO, German tax code). The app distinguishes three types:

| Reserve type | Purpose |
|---|---|
| **Free reserve** | general reserve, permitted up to a statutory limit |
| **Earmarked reserve** | for a specific, not-yet-implemented project (e.g. "clubhouse renovation reserve") |
| **Replacement reserve** | for the foreseeable replacement of fixed assets (e.g. club minibus) |

**Setting up:** A dedicated **equity account** is created for the reserve
(Accounts tab → type "Equity") and the desired **reserve type** is chosen
in the account dialog.

**Allocating:** There's no dedicated button for this – a reserve allocation
is a perfectly normal posting in **expert mode** (chapter 4.2): debit the
reserve account, credit the account the funds come from (usually the
general equity account).

**Evaluating:** Reports tab → "Reserves" shows the current balance per type
as well as the accounts involved – so it's visible at a glance how much has
already been set aside.

### 5.8 Cost centres (optional)

With **cost centres** you allocate a single amount to a department, a team or
a project – also in parts. The classic example: €1,000 for jerseys on the
"Equipment" account, of which €600 is for the seniors and €400 for the
under-19s. It remains **one** entry on **one** account; you do not need a
separate account per team.

The feature is **switched off by default**. If you do not need it, you see
nothing of it.

**Three terms, three questions:**

| Term | Answers | Belongs to |
|---|---|---|
| **Sphere** (chapter 5.6) | How is the amount classified for tax purposes? | the account |
| **Reporting group** (chapter 5.4) | Which accounts belong together in the report? | the account |
| **Cost centre** | Which department, team or project was the money for? | the individual amount of an entry |

Cost centres have no tax meaning and do not replace the spheres.

**Switching on:** *Settings → Vereinsbuchhaltung → Cost centres → Enable cost
centres* (administrators only). The switch takes effect immediately.

**Creating:** **Reports → Cost centres → Manage cost centres** tab. Each cost
centre has a code (at most eight characters, e.g. `SEN`) and a name. A cost
centre that already has amounts allocated cannot be deleted, but it can be
**deactivated**: it is then no longer offered when posting, and its previous
amounts remain in the report.

**Allocating when posting:** in the entry dialog the **Cost centre** field
appears below the entry text as soon as an income or expense account is
selected. Entering one is always optional.

- Select one cost centre – the whole amount of the line is allocated.
- **Split across several…** – one amount per cost centre. Whatever you do not
  allocate stays "without cost centre"; that is allowed. You cannot allocate
  more than the amount of the line.
- When an amount is split across several contra accounts (*Split amount*),
  every line has its own field. The same applies to **"Split…"** when
  assigning a bank transaction (chapter 4.1). There a second way to "Split
  across several…" is possible: the same account in several rows, one cost
  centre per partial amount – stored as one posting line with the shares side
  by side.

Money, balance-sheet and transit accounts carry no cost centre. Entries with
a cost centre show a small label with the code in the entry list (with
several, e.g. "SEN +1"). If you later change the amount of a line, a single
cost centre follows it; a split across several stays as it is and may need
adjusting.

**Default on an import rule:** a rule (Entries → Rules tab) can set a cost
centre in addition to the contra account. When the rule applies during
import, the whole amount is allocated to that cost centre; the same happens
when you accept a rule's suggestion in the assignment list. If the cost
centre has become inactive, or the contra account carries no cost centre,
the transaction is still assigned, just without a cost centre. A cost
centre that a rule still points to cannot be deleted.

**Invoices:** in the invoice editor (chapter 15) every item has a **Cost
centre** field next to the revenue account. When the invoice is paid – by
bank transaction or in cash – the app distributes the revenue per revenue
account proportionally across the cost centres of the items; items without
a cost centre stay "without", and VAT carries none. With partial payments
each payment is distributed on its own; across several partial payments the
total per cost centre can therefore differ from the item amount by one cent
per payment. Copies, cancellations and recurring invoices take the cost
centres over. In the batch import the *Kostenstelle* column means this cost
centre (code or name) when the feature is switched on; a sheet that still
names evaluation groups there then reports the row as an error. A discount
item reduces the share of its cost centre.

**Expense claims:** the dialog "Umsatz einer Auslage zuordnen" has a **Cost
centre** field below the expense account; the payout entry carries it.

**Contributions and SEPA collection:** every contribution group (chapter 13)
can carry a default cost centre. When a bulk credit is booked in the bank
reconciliation, the app assigns each member's contribution to the cost
centre of their group – in one entry, summed per revenue account;
contributions from groups without a default stay without. The same applies
to a single incoming payment assigned to a claim. A returned debit takes
the revenue out of the cost centre again, provided the collection had
assigned it there; the bank fee belongs to none. The
default applies to claims the collection cycle creates from an assignment –
claims created by hand have no group and stay without. If the cost centre
is inactive, the entry is booked without it; booking never fails because
of it.

**Cost centre required:** if every amount on an account should ideally get a
cost centre, switch on **Cost centre required** in the account dialog
(Accounts tab → edit account). It is offered for income and expense
accounts only. At first the flag is a reminder, not a lock: the entry
dialog, the assign dialog and the split dialog show the amount not yet
allocated on the line, and you can still save. At the top, the report lists **Mandatory accounts with an open
amount** – this also includes amounts from automatically created entries,
where nobody was reminded in a dialog. A click on the account leads to its
entries. If such an account later becomes a balance-sheet or money account,
the flag is dropped.

**Enforce mandatory entries:** to turn the reminder into a lock, switch on
**Enforce mandatory entries** in the admin settings under cost centres. A
manual booking – in the entry dialog, when assigning or splitting a bank
transaction and when assigning an expense claim – can then only be saved if
every required entry covers the whole amount of the line; the message names
the account, the entry and the amount still open. This also applies when
you change an older booking that lacks the entry in the entry dialog – even
if you only adjust the text there; attaching receipts and commenting from
the list stay possible without the entry. **Automatic bookings stay
exempt:** import rules, direct debits, invoice payments and imports keep
posting, so that no bank statement and no collection gets stuck on a
missing entry – whatever remains open appears, as before, under *Mandatory
accounts with an open amount*. A deactivated dimension is not required.

**Evaluating:** the **Reports → Cost centres** tab shows, per cost centre,
income and expenses by account and the result, followed by the **Without cost
centre** block with everything that is not allocated. The grand total at the
end is the same as in the other reports; the report states this explicitly
("matches the result according to the account balances"). A click on an
account leads to its entries. **Print** and **CSV** provide the report ready
to print or as a table.

**Budget per cost centre:** when a financial year is selected in the
header, the report offers the **Budget planen** button (from the
bookkeeper role). The dialog takes one planned value for income and one
for expenses per cost centre; values are saved when you leave the field,
and an empty field means "no plan". The report then shows **Plan**,
**Ist** (actual) and **Abweichung** (variance, actual minus plan) for
income, expenses and result per cost centre – also for cost centres with
no entries yet – and likewise on the print page and in the CSV file. With
"All periods" there is no plan. A plan is not an entry: it can be changed
for a closed financial year too and changes no total. The budget per cost
centre is independent of the financial plan per account (chapter 6). A
financial year that carries such planned values cannot be removed. If the
financial years are restructured later, these planned values do not move
along and have to be entered again.

With the feature switched on, the journal export (CSV) gets an additional
last column **Kostenstellen**, e.g. `SEN 600,00 | AJU 400,00`. The existing
columns keep their position. If there are further dimensions, each gets a
column of its own (see below).

**Further dimensions:** A cost centre answers *who*: which department or team
spent or received the money? Sometimes you need a second, independent
question: *what for*? For that you create a further **dimension** – for
example **cost units** ("Kostenträger"). A dimension is an additional
assignment for every amount, with its own entries and independent of the cost
centres. "Dimension" is only the generic word you meet when you create or
rename one. Everywhere else the app shows the name your club gave it – "cost
centre", "cost unit".

**Example summer fair:** you want to evaluate the summer fair 2026 across all
departments. You create the dimension "Kostenträger" and in it the entry
"Sommerfest 2026". Then you book:

| Entry | Cost centre (who) | Cost unit (what for) |
|---|---|---|
| Vehicle rental | Allgemein | Sommerfest 2026 |
| Tombola prizes | Jugend | Sommerfest 2026 |

The evaluation by cost unit shows what the fair cost in total. The evaluation
by cost centre shows what the youth department spent across all projects.
Both assignments apply to the same amount, so the totals of all dimensions
may exceed the amount – 100 € can belong entirely to the youth department and
entirely to the summer fair at the same time. The limit applies to each
dimension on its own: within one entry line, the amounts of one dimension may
add up to at most the amount of the line.

**Creating, renaming, deactivating, deleting:** tab **Reports → Cost centres
→ Manage cost centres**. There **Create another dimension** adds a new one:
you enter the name in the plural and in the singular (at most 64 characters
each), e.g. "Kostenträger" and "Kostenträger", or "Budgetjahre" and
"Budgetjahr". Each dimension has a block of its own with its entries, which
you create and maintain like cost centres. A dimension can be **renamed**,
moved in the order with **Up** and **Down** and **deactivated**. It can be
**deleted** only as long as it has no entry; otherwise deactivate it. The
dimension "Kostenstellen" can also be renamed and deactivated, but not
deleted. Deactivating the first dimension ("Kostenstellen") also switches off
all defaults – from import rules, invoice items, contribution groups and the
bulk import. One dimension always stays active: the last active one can be
neither deactivated nor deleted.

**Assigning when booking:** the entry dialog shows one field per active
dimension, labelled with the name of the dimension. It behaves like the cost
centre field: choosing one assigns the whole amount of the line,
**Split across several…** splits it. Each dimension has its own
remainder "without …". The same applies to **Split…** on a bank transaction
and to the expense claim dialog. In the entry list the line carries one label
per dimension.

**Evaluating:** if there is more than one dimension, the report shows the
field **Report by** above the figures. It also lists deactivated dimensions,
because their existing assignments remain available for evaluation. You
choose the dimension; headings, budget, print page and CSV follow the choice. In the Reports tab the entry is
then called **Cost centres and dimensions**. The journal export (CSV) gets
one last column per dimension, named after the dimension.

**Defaults and required per dimension:** import rules (and their parts),
invoice items and contribution groups give one value per active dimension.
The form has a selection field for each dimension, labelled with the name of
the dimension. On bank import a matching rule books the whole amount on each
usable value; the payment of an invoice is distributed per dimension over the
items, and the collection uses the defaults of the contribution group. The
lists show the codes separated by " · "; with several dimensions the column
is called **Defaults**. If a dimension or value has been deactivated in the
meantime, the form shows the default as "Kostenträger: SOFE (deactivated)"
with **Remove**; automatic paths silently skip it, the default itself stays
stored.

In the **bulk import** of invoices each further dimension has a column of its
own, recognised by the name in singular or plural (e.g. *Kostenträger*). The
column *Kostenstelle* always refers to the first dimension, also after it has
been renamed; in addition the import recognises the first dimension by its
new name. A dimension named like a fixed column or its alias gets no
column; if two dimensions have the same header, the first one wins.

In the **account dialog** there is a switch **{dimension} required** for each
active dimension. The entry dialog shows the hint in the respective
dimension, and the report of a dimension lists under *Mandatory accounts with
an open amount* the accounts that require this dimension. "… required" is a
reminder, not a lock: saving stays possible without a value – unless the
setting **Enforce mandatory entries** is switched on (see above); it
applies to every dimension an account requires.

**Further rules:** in this stage the dimensions are deliberately kept simple.

- **Entries cannot be moved to another dimension.** Create them in the right
  dimension.
- **Codes are unique across all dimensions.** The same code cannot occur in
  two dimensions.
- There are **at most 6 dimensions**.
- A dimension that already has entries **cannot be deleted**, only
  deactivated. A **deactivated** dimension no longer shows a field when
  booking; what is already assigned to it stays and remains in the report.
  Those assignments can be **removed** in the entry dialog, but not added
  again.

**Switching off again:** field, label, report and export column disappear.
The saved allocations are kept – even if you edit entries in the meantime –
and reappear as soon as you switch the feature on again. Only if you change
the account or the amount of a line while the feature is off does that line
lose its allocation.

**Delete all data** (chapter 12.1) also removes the cost centres, the
further dimensions, their allocations, and the defaults and required dimensions.

### 5.9 Account reconciliation: checking a cash account against the bank statement

Does the cash account in the app match what the bank reports? **Account
reconciliation** compares a bank statement row by row with the movements of
a cash account and shows what does not fit – an entry recorded twice, for
instance, or a transaction that never reached the app. It is the check
auditors ask for at year end, and everyone from the auditor role upwards
may use it.

**It only compares.** The statement is neither imported nor stored; entries
and bank transactions stay as they are. To read in transactions, keep using
the import (chapter 3.2). A PayPal file can be compared too: the balances come
from the "Guthaben" column, and only cash accounts with a matching PayPal
address accept the file (chapter 3.2).

**How it works:**

1. **Accounts** tab → click the cash account → **Account reconciliation**.
2. **Choose file**: the statement from your online banking, in the same
   formats as the import (CSV-CAMT, CAMT.053, MT940, PayPal CSV). The comparison starts
   immediately.
3. Optionally narrow the period with **From** and **To** and **Compare**
   again. Without dates, the period of the statement applies; the
   comparison never reaches beyond it – a wider period is limited to the
   first and last booking day of the statement.

If the statement covers several accounts, only the rows of the chosen cash
account count; its IBAN decides (chapter 2.2). If the statement belongs to
a different account, the message names the IBAN found in the file. If the
statement names no account, or the cash account has no IBAN, it is taken
to be for the chosen account.

**What the result shows:**

| List | Meaning | Typical cause |
|---|---|---|
| **Surplus in the app** | movements on the account that the statement does not contain | recorded twice, wrong cash account, wrong amount or day |
| **Missing in the app** | statement rows with neither an entry nor a bank transaction | statement not imported, transaction discarded, cash movement forgotten |
| **Shifted in time** | rows with a counterpart that is dated outside the period | entry across the turn of a month or year |

The app's movements are the entries on the cash account **and** the bank
transactions of this account that are not yet assigned – an imported but
unassigned transaction therefore does not count as missing. The opening
balance (chapter 2.3) is not a movement but the starting stock. From "Surplus
in the app", **To the entry** opens the entry list for that day and **To
the transaction** the bank transactions still to be assigned.

**Date tolerance:** the bank and the entry do not always carry the same day
(booking date, value date, receipt date). The tolerance – 3 days by default,
10 at most – allows that distance. The same amount on the same day always
takes precedence.

**Balance check:** if the statement carries balances (MT940, CAMT.053, CSV
with a balance column), the app sets the bank's opening and closing balance
against its own. "App" is the account balance according to the entries plus
the bank transactions not yet assigned; the difference is app − bank. Below
it you see how the difference at the end is made up: difference at the
start, surplus, missing, shifted. If an **unexplained remainder** is left,
the rows and the balances of the statement do not agree – the app then
names the places where the statement's balances do not add up without gaps
(usually rows are missing). A difference already at the start points to a
wrong opening balance (chapter 2.3) or an error before the period.
Statements without balances are compared row by row only.

**Download as CSV** keeps the result, for example for the audit.

> **Do not confuse:** *cash-account reconciliation* (chapter 5.5) only shows
> how much in bank transactions is still unassigned. The *bank
> reconciliation* of the direct debit run (chapter 13.10) posts debits and
> returned debits. Account reconciliation, by contrast, checks whether the
> account and the bank statement agree – and changes nothing.

---

## 6. Financial plan (budget)

**Reports → Financial plan** tab. A **planned amount** per period can be
entered for every income and expense account – with a semester rule, that
means per semester. The app shows the **actual value** next to it and the
color-coded **deviation** – so you can see early whether, for example,
insurance is over budget.

**Budgeting on parent and sub-accounts.** The financial plan follows the
account hierarchy (parent account in the chart of accounts). Often the
budget sits on a summary account ("544 01 Membership fees", €50,000)
while entries are posted to its sub-accounts ("544 01 02 Umbrella association"). That is
why:

- **Actual and difference include all sub-accounts.** The summary account
  shows the total of its sub-accounts and compares it with its budget. If
  entries were also posted directly to the summary account, "of which
  directly …" appears below.
- **Each branch is budgeted on exactly one level.** Once an account has a
  budget figure, the budget fields of its parent and sub-accounts are
  locked; they show which account carries the budget instead. A parent
  account without a budget of its own shows the total of the budgets
  below it. A budget figure of 0 does not count as a budget.
- **Expanding:** on opening, every branch is expanded down to the account
  that carries the budget. Use the arrow in front of the account name,
  "Expand all" and "Collapse all" to see more or less detail.
- **Items needing attention:** "over budget" marks expenses above the
  budget, "unbudgeted" marks entries on accounts with no budget on the
  account itself or any parent. A collapsed account with such entries
  below it shows "unbudgeted below". The **Only items needing attention**
  switch hides everything else. Income below budget deliberately does not
  count – during the year it is the normal case; the colour of the
  difference still shows it.
- **Budget conflict:** if budget figures from before this rule sit on
  several levels of one branch, a notice points this out and the totals
  count both. Set one of the figures to 0.
- **Print / PDF:** the budget vs. actual comparison opens as a
  print-ready page for the board – down to the budget level, down to a
  fixed level, or with all sub-accounts.
- **Comparison with the previous year:** above the table, choose another
  period under **Compare with** – the period before is preselected – and
  whether to compare with its **actual** or its **plan**. Three columns
  then show the comparison value, the change Δ (plan minus comparison
  value, so an increase is positive) and Δ in percent; the total tiles
  mention the comparison too. Green means more income or less expense.
  Below a budget item only the comparison value is shown; the comparison
  happens on the budget item. The print view and the CSV export use the
  selected comparison (printed in landscape; in the CSV the three columns
  come last). Inactive accounts stay visible with their comparison value,
  are marked "inactive" and no longer get a budget field.

- **Note per plan figure:** record the rationale, e.g. "40 members ×
  €25". Makes the plan traceable and defensible at the general assembly.
- **Plan snapshots:** freeze the entire plan as a named, dated snapshot –
  typically "resolved at the general assembly." The frozen snapshot can
  later be compared against the current plan, for example if the plan was
  adjusted during the year.

**Actuals from a dimension value ("Actuals from").** Some plans follow a
project or budget year rather than the booking date. Example: a grant of
€96,000 is paid on 01.07.2027 and covers July 2027 to June 2028; you assign
€48,000 each to the values "2027" and "2028" of the dimension "Budget year"
(chapter 5.8). The final settlement for 2028, paid only in March 2029, still
belongs to "2028". To make the financial plan show "Budget year 2028" this
way, use the **Actuals from** field next to **Compare with**:

- **Selection:** the default is "Postings of the period". All values of all
  dimensions are offered, labelled "Dimension: Code Name (all posting
  periods)"; inactive values carry "(inactive)". The field only appears if
  cost centres or dimensions are switched on and values exist. Changing the
  period resets the selection to "Postings of the period".
- **What "actual" then means:** all amounts assigned to the chosen value
  count, **regardless of the booking date** - only on income and expense
  accounts, without opening entries. The **plan** stays the plan of the
  selected period. These are assigned amounts, not cash flows of the period:
  a payment of 01.07.2027 can be split half-and-half between "2027" and
  "2028".
- **No comparison:** in this mode **Compare with** is switched off. The
  heading names the source ("Actuals from Budget year: 2028, all posting
  periods"); the CSV export and the print view name it as well.
- **Unallocated:** below the table the "Unallocated (posted in the
  period)" block lists the entry lines on income and expense accounts booked
  in the selected period whose amount is not assigned (or only partly) to
  any value of **this dimension**. They are therefore missing from the
  actual above. An assignment to **another** value of the same dimension
  counts as done - those lines do not appear here. The block shows totals
  for income and expenses, can be expanded per account down to the entry
  lines and offers the lines as a CSV download. If everything is assigned, it
  says "All bookings of the period have an assignment in "Dimension"."

---

## 7. Reports, exports and the treasurer's report

### 7.1 CSV exports

The **Bookings** and **Reports** tabs each have download buttons
(down-arrow icon):

- **Journal** (all postings of the selected period)
- **Trial balance**
- **Income/expense overview**
- **Plan/actual comparison** (financial plan, including notes; with a
  "Level" column for outlining in Excel, budget/actual per account and
  summed over the sub-accounts, and the items needing attention as text)
- **Multi-year overview** (matrix: income statement + assets + cost
  centers + tax spheres across all periods)

The CSV files are suitable for handing over to your tax advisor or the
audit, or for your own analysis in Excel. Format: semicolon-separated,
UTF-8 with BOM (Excel-compatible), German number format.

> **The file names carry the period's label**, no longer a year number:
> `journal_2025-26.csv` instead of `journal_2025.csv` (the slash in
> "2025/26" becomes a hyphen, because it has no place in a file name). The
> same goes for the receipt ZIP (chapter 9.2).

> **Split postings in the journal export:** A posting whose amount is
> spread across several counter-accounts occupies several rows there – each
> with the same posting number and its partial amount. This is the usual
> way a journal shows split postings; the sum of the rows equals the
> posting amount.

> **Multi-year trend as a chart:** In Reports → Evaluation, a line chart
> shows income, expenses and result across all periods – at a glance
> instead of as a table. Handy for presenting to the board or the general
> assembly.

### 7.2 Treasurer's report (print-ready)

**Reports → Evaluation** tab → **"Treasurer's report"** button (only with a
period selected). Opens a dedicated, print-optimized page with:

- club name, the fiscal year's label (e.g. "2025/26") and creation date
- **asset overview** of the cash accounts (balance on the first and the
  last day of the fiscal year, and the change). The columns name the actual
  reference dates: with a fiscal year from October to September that is
  *balance 01/10/2025* and *balance 30/09/2026*, not 01/01 and 31/12.
- **income/expense statement** by account with totals and the result
- **plan/actual comparison**, if plan figures exist – down to the budget
  level: an account with a budget shows plan and actual including all its
  sub-accounts; items needing attention are marked as in the financial-plan
  print
- **completeness notice** (posting count, number range, gap/duplicate
  check)
- **closing note** ("closed on … by …" or "not yet closed")
- signature lines for the treasurer and the auditor

Print or "save as PDF" via the browser (**Ctrl+P** or **⌘+P** on Mac). This
report is the document for the general assembly.

Next to it, **"PDF"** downloads the same report as a finished PDF file (on a
phone in the *More exports* menu as **"Treasurer's report (PDF)"**): with
header and footer, "Page x of y", table headers repeated on every new page and
signature fields ("Place, date") for the treasurer and the auditors that are
never separated from the completeness note. The file is PDF/A and suitable for
archiving. When a fiscal year is closed, the app can file it by itself
(chapter 8.2).

### 7.3 Short report for board meetings (print-ready)

**Reports → Evaluation** tab → **"Short report"** button. Unlike the
treasurer's report (chapter 7.2, always a whole fiscal year), the short
report relates to a freely selectable period **"since …"** – typically
since the last board meeting. The app remembers the last chosen date
device-locally as a suggestion for next time.

Content: cash-account balances as of the reference date and today,
movements since the reference date (income/expenses/result), as well as a
short financial-plan summary for the current period (plan vs. actual so
far).
If a logo and an accent color are set under *Nextcloud settings → Vereinsbuchhaltung → Club*
(chapter 2.6), both appear automatically in the header of the report. As
with the treasurer's report: print or "save as PDF" via the browser.

### 7.4 Structured report by template (print-ready)

Tab **Reports → Structured report**. The same budget and postings as in the
financial plan, but structured by a **template** – for instance the way a
funding body wants to see the budget or the proof of use, or the way the
board wants to see what the projects cost the club.

The app creates **two standard templates** the first time the tab is opened:

- **Budget by title groups (funding body):** income first, then expenses;
  within each, the non-profit area following the account hierarchy and then
  the projects per analysis group with "Total of the title group". At the
  end a summary by main groups (top account level). Columns: previous year's
  budget and the budget of the selected period; budget notes appear as an
  explanation below the account.
- **Result by area and project:** the non-profit area with income, expenses
  and result, then income, expenses and difference per project and finally
  the balance – so you can see at a glance how much the club contributes to
  its projects from its own funds. Columns: budget and actual of the previous
  year and of the selected period.

Both separate the non-profit area from the projects by the **sphere** of the
accounts (chapter 5.6); projects are the analysis groups of the accounts with
the sphere purpose-related operations (chapter 5.4). Without spheres,
everything appears under "No sphere" – the report points this out.

**Adapting templates.** The standard templates are ordinary templates: they
can be **edited**, **copied** and **deleted** (role bookkeeper or
administrator). Deleted templates do not come back by themselves; **More
actions → Add standard templates** creates both again in their current
version – existing templates stay untouched. **New template** starts from
scratch: the skeleton shows all accounts with budget, actual and balance and
only needs a name. If there is no template, the tab offers both ways directly.

The dialog for creating and editing has four areas:

- **General:** name, budget notes as explanation, grand total at the end.
- **Structure:** sections narrow the accounts down by account type, sphere
  or group and can contain further sections. Grouping levels split the
  accounts of a section further – by account type, sphere, group or
  individually by account (as a tree, down to the planning level, to a fixed
  level or completely). ↑/↓ move sections and levels; a preview on the right
  shows the skeleton of the report.
- **Columns:** up to eight columns of budget, actual or "actual − budget",
  each for the selected period or up to three periods earlier.
- **Groups:** rename analysis groups, merge several into one group or assign
  individual accounts including their sub-accounts to another group –
  without changing the accounts or analysis groups themselves.

Whether a total line shows a **total** or a **result** (income − expenses)
follows automatically: if only income or only expenses are allowed at its
position, it is a total, otherwise a result.

**Nothing gets lost:** if no section covers an account with amounts, it
appears at the end under "Accounts not covered" and a notice names it. An
account counted in several sections is marked. The grand total always
covers all income and expenses and matches the financial plan.

**PDF** downloads the report as a finished PDF file – with page numbers, a
table header repeated on every page and automatically in landscape format from
five value columns on. The file is named
*Gliederungsbericht-<template>-<period>.pdf* (umlauts are transliterated). For
the PDF file of the visual view see chapter 7.5.

**Print / PDF** opens the report as a print-ready page (landscape from five
columns on), **CSV** delivers the same lines with a "level" column for
outlining in a spreadsheet.

**Actuals from a dimension value:** as in the financial plan, the **Table**
view can take the actual from one value of a dimension (e.g. "Budget year
2028") - across all posting periods and regardless of the booking date. A
budget year thus stays together across period boundaries. The **Actuals
from** field sits next to the template picker and only appears if cost
centres or dimensions are switched on and values exist. Only the columns of
the selected period remain (e.g. budget, actual, "Actual − budget"); actual
and difference come from the value; **columns of
earlier periods are dropped**, and a notice says how many are hidden. The
plan stays that of the selected period. Heading, print view, PDF and CSV
name the source, and the **Unallocated** block appears as in the financial
plan (chapter 6). The **visual view** stays with the posted actual, as do
its print view and PDF. Changing the period resets the selection to
"Postings of the period".

### 7.5 Structured report, visual view: budget vs. actual

Tab **Reports → Structured report**, switch **Table | Visual** next to the
template picker. The visual view shows the same template as key figures,
traffic lights and bars – meant for the question "are we on plan?", for
instance before a board meeting. The table, its print and its CSV stay
unchanged. The browser remembers the choice and it is part of the link
(`view=visual`); anyone opening a shared link sees the same view.

The view speaks of **plan** and **actual**.

**As of and comparison.** Two selection fields control all figures:

- **As of:** a month of the period (by default the last completed one) or
  "Current (all entries)". With a month, only entries up to the end of that
  month count.
- **Compare against:** "Full plan" or "Time-proportional". Time-proportional
  is the plan times elapsed months divided by the months of the period;
  this also works for short and non-calendar fiscal years. It assumes that
  the plan is spread evenly over the months.

**Layout from top to bottom:**

- **Key figures** for income, expenses and result: actual, plan,
  utilisation (for the result, the difference), traffic light,
  time-proportional plan and a **forecast** to the end of the period. The
  forecast is linear; seasonal items such as annual membership fees distort
  it.
- **Status of expense accounts** and **Status of income accounts:** how many
  accounts are in which status. A click on a level filters the breakdown
  below. The numbers refer to the accounts at the planning level, regardless
  of the template, and can therefore differ from the rows of a template.
- **Largest overruns** (expenses) and **largest shortfalls** (income): up to
  seven accounts per list. A click on an entry opens the account's entries,
  as in the breakdown.
- **Trend:** chart with the cumulative actual per month for income and
  expenses, the plan line and the dashed forecast.
- **Breakdown by template:** every row of the template with traffic light
  and bar; account branches can be collapsed and expanded. A click on an
  account opens the bookings list of the period filtered to that account.
  For an account with sub-accounts – in the deviation lists as well –
  "incl. sub-accounts" is switched on there, because its figure includes the
  sub-accounts. If a row does not count the sub-accounts (they sit in
  another section of the template), the jump filters the account alone; if
  it counts only some of them, the name is not a link.
  With a month as the snapshot the list ends on the last day of that month
  (field "To" of the bookings list) and so adds up to the figure that was
  clicked; with "Current" it stays without a date filter.

If the sub-accounts of a parent account carry their own plan values, the
status counts and deviation lists count the sub-accounts; entries posted
directly on the parent then only appear in the key figures and the
breakdown. If the plan is entered on the parent or nowhere, the parent
together with its sub-accounts counts as one item.

**The traffic light.** Every status appears with a symbol and text, never by
colour alone. With the default thresholds, relative to the reference value
(plan):

| Type | Green | Orange | Red |
|---|---|---|---|
| Expenses | below 80 % – "within budget" | 80–120 % – "watch" | above 120 % – "exceeded" |
| Income | from 100 % – "on plan" | 80–100 % – "watch" | below 80 % – "below plan" |
| Result | at least the plan – "on plan" | up to 20 % below – "slightly below plan" | more – "well below plan" |

"Unplanned" means actual without a plan; the row is hatched or dashed, and
for income it counts as good. A sub-account whose plan is entered on its
parent account is marked "planned on parent account" instead.

**No plan.** If no plan is entered for the period, a notice points to the
budget, where the plan values are entered.

**Adjusting the thresholds.** *Nextcloud settings → Vereinsbuchhaltung*, section **Status in the
structured report** (administrator role only): five thresholds, the same for
everyone in the club. Whole numbers from 0 to 999 are allowed. For expenses
"orange from" must be below "red above", for income "red below" must be
below "green from". **Default values** restores the defaults.

**Print / PDF** opens a print-ready page of the visual view for the chosen
snapshot and comparison: key figures, status counts, deviations, trend and
breakdown with bars. It is readable in black and white. **PDF** downloads the
same content as a finished PDF file, likewise for the chosen snapshot and
comparison, with page numbers and the breakdown header repeated on every page
(file name *Gliederungsbericht-visuell-<template>-<period>.pdf*). There is no
CSV of the visual view; the table's CSV remains.

On phones the tiles stack and the rows of the breakdown wrap onto two lines.

---

## 8. Fiscal year and finalization

A core piece of clean club accounting: a **closed** fiscal year is
**finalized** – its postings, receipts and assignments can no longer be
changed or deleted afterwards. This keeps what the general assembly has
discharged immutable.

But first it has to be clear *what* the fiscal year even is. The app no
longer necessarily works in the calendar year: a fiscal year is a named
**period** with a from and a to date. It may deviate from the calendar year
and be shorter than twelve months.

### 8.1 Defining the fiscal year

*Nextcloud settings → Vereinsbuchhaltung → Fiscal year* (administrators only). At the top is the
**rule** by which periods come about, below it the **periods** themselves (the
third card, *File the treasurer's report*, is described in chapter 8.2).

**Card 1: the rule.** There are four templates plus one of your own:

| Template | Period | typical for |
|---|---|---|
| **Calendar year** (default) | 1 January – 31 December | most clubs |
| **October – September** | 1 October – 30 September | sports clubs whose season starts in autumn |
| **August – July (school year)** | 1 August – 31 July | kindergartens, school support associations |
| **Semester** | 1 October and 1 April, six months each | student clubs, university groups |
| **Custom rule** | start day, start month and length, freely | everything else |

For a custom rule you give the **start day** (1–31), the **start month**
and the **length**. Only lengths that divide 12 can be chosen: 1, 2, 3, 4,
6 or 12 months. The reason is simple: with any other length – five months,
say – the fiscal year would drift against the calendar year after year and
after a few periods would start in a completely different month than at the
beginning.

A start day that doesn't exist in the target month is clamped to the last
day of that month: start day 31 yields 28 or 29 February. The app still
computes with the original start day, though – March starts on the 31st
again, not on the 28th.

**See beforehand what will happen.** The **"Preview"** button shows, before
anything is saved:

- the future periods with label, from and to,
- how many postings will change period,
- how many **plan figures will be lost**. That happens when two existing
  periods merge into one new one: an account can only hold one planned
  amount there, the other is discarded and cannot be restored.

Only in this dialog is there an **"Apply"** button. Switching then assigns
every posting to its new period and renumbers the postings per period (by
date, gap-free from 1). The action is recorded in the change log.

> **Locked as soon as anything is finalized:** If even a single period is
> closed, the app refuses to switch and names the periods concerned. They
> would have to be reopened first (chapter 8.4). This is deliberate: a
> finalized fiscal year should not get different boundaries after the fact.

**Card 2: the periods.** A list with **label**, **from–to**, **status** and
the actions.

- The app proposes the **label** – "2026" for a calendar year, "2025/26"
  for a non-calendar fiscal year, "2025/26-1" and "2025/26-2" for
  semesters. Click it to edit; "Season 25/26" or "Winter semester 2025/26"
  works just as well. It only has to stay unique, because it shows up all
  over the app and in the file names.
- The **boundary between two open periods** can be moved via the date field
  on the to date; the following period then starts the next day. This is
  the way to a **short fiscal year** when switching over: if you move to an
  October–September fiscal year as of 1 October 2026, you let the year 2026
  end on 30 September – what remains is a nine-month stub that is accounted
  for as its own, short fiscal year.
- **"Create next period"** (button above the list) appends one more period
  at the end according to the current rule. This is rarely needed – the app
  creates a period by itself as soon as a posting falls into it.
- **"Create previous period"** (next to it) prepends a period at the
  front. The list starts with the fiscal year in which the app was first
  opened; if you want to post or plan for an earlier year, create it here.
  This also happens by itself as soon as a posting with an earlier date is
  entered – the button merely makes the period selectable beforehand.
- **"Remove"** is offered only for an empty period at the beginning or the
  end of the chain (no postings and no plan figures). In the middle it
  would leave a hole that no posting could belong to.
- **"Close"** and **"Reopen"** as before – see the following sections.

> **Existing books don't change with the update.** For every calendar year
> so far, a period 01/01–31/12 is created with the year number as its
> label. Posting numbers and years already closed stay untouched. Anyone
> working in the calendar year notices nothing of the rebuild except the
> new word "period" in the header.

**What follows the period** – and what doesn't. Following the selected
period are: the selector in the header, the posting numbers, all reports
and CSV exports including their file names, the financial plan and the plan
snapshots, the receipt ZIP, finalization, the balance carried forward in
the account statement, the monthly chart on the overview and the comparison
of the key figures with the previous period.

Three things are deliberately *not* switched over:

- **Membership fees and SEPA** (chapter 13) follow their own
  **contribution year** (Nextcloud settings → Vereinsbuchhaltung →
  Fees & SEPA) and the schedule, not the start of the fiscal year:
  when a period falls due depends on the collection day of the interval and
  on the start of the assignment.
- The **monthly grouping in the posting journal** stays calendar-based: the
  group "October 2025" is called October 2025, wherever in the fiscal year
  it happens to sit.
- The **reserves report** (chapter 5.7) is still cumulative and has no
  period filter – a reserve is a stock, not an annual result.

### 8.2 Closing a period

*Nextcloud settings → Vereinsbuchhaltung → Fiscal year* → *Periods* card (administrators only). Confirm
"Close" as needed; the dialog names the label and the from–to dates so the
wrong period doesn't get caught. The period is then marked with a 🔒 in the
selector in the header.

**Beforehand the app checks what is still open** and lists it in the dialog:

- **Bank transactions without an assignment.** They are missing from the
  treasurer's report and can no longer be assigned after closing. A link leads
  to *To assign*.
- **The period is still running.** Postings up to its last day would no longer
  be possible.
- **Postings without a receipt** – only a note, since not every posting needs
  one. Opening balances don't count.

The notes don't block anything. If you have good reasons, choose "Close
anyway".

**Filing the treasurer's report.** In the same settings, card *File the
treasurer's report*, the switch **"Save the treasurer's report as a PDF when
closing"** files the treasurer's report (chapter 7.2) as a PDF on closing – in
the home of the receipt storage user under the **storage folder for reports**
(default `Vereinsbuchhaltung/Berichte`; a missing folder is created). This
records the state of the closed year as a file; the change log notes the file
and its checksum. After closing, a message names the path. If a year is
reopened and closed again, another file is added ("… (2).pdf"); the earlier
one is kept. Without receipt storage set up, no file is created. If filing
fails, the period is closed anyway and the message names the reason. Only
Nextcloud administrators may change the folder in another user's home (as with
the invoice folder).

### 8.3 What's locked – and what isn't

After closing, the following are **no longer possible** for the period in
question: creating/changing/deleting postings, assigning bank transactions
or removing assignments, attaching or deleting receipts, changing opening
balances, the xbuc import (merge). The app shows closed postings read-only;
write attempts are rejected with a clear message.

**Still possible:** all reading, all reports, exports and the treasurer's
report. Importing *raw* bank transactions also still works – only the
assignment would be blocked.

Also locked are the **account properties that feed into the figures**:
account type, bank-account flag, sphere, reserve type and reporting group. This
only affects accounts that actually have postings in the closed year. The
reason: turning an income account into an expense account flips the sign in
every report – the treasurer's report of the closed year would look
different afterwards, without anyone having touched a posting. This also
applies to **assigning and removing accounts in the reporting groups
overview** and to **deleting a group** that such an account belongs to.
**Freely changeable remain** the number, name, category, parent account and
the active toggle; they only change the label and sorting. One exception for
the number: if the reporting groups are derived from the account number
(second group of digits), that group of digits can no longer be changed –
otherwise the account would move to another group. Anyone who still needs to
change a locked property reopens the year (chapter 8.4) and closes it again
afterwards.

> **For the watch folder, this means:** if someone drops a statement that
> falls into a closed year, the transactions are read in but stay
> unassigned – even where a rule would apply. The statement still ends up
> in `verarbeitet/`; the number of unassigned transactions is noted in the
> change log (chapter 9.2) at the "watch-folder import" entry.

### 8.4 Reopening a year (exceptional case)

Administrators only, only in exceptional cases (e.g. a correction before
the audit). The action is recorded in the **change log**. Normally, a year
is closed for good.

### 8.5 When to close?

Typical order:

1. All bank transactions for the year imported and assigned.
2. Receipts complete (check chapter 9.1).
3. Audit carried out.
4. **Only then** close the year – usually shortly after the general
   assembly at which discharge was granted.

> **Recommendation:** Close the *second-to-last* year as soon as the audit
> is done, and leave the current year and the one right before it open
> until the general assembly has granted discharge.

---

## 9. Preparing for and accompanying the annual audit

The app supports the annual audit specifically. Auditors get the
**Auditor** role (read-only) and can view everything without accidentally
changing anything. On first login with this role, a short welcome notice
appears naming the three most important places to look.

### 9.0 The audit guide to hand out

Reports → Evaluation → **"Audit guide"** button. This is a print-ready
**one-page quick guide for auditors** – with the club name in the header,
an explanation of the auditor role, the recommended audit steps and where
to find what. Printing it or handing it over as a PDF (Ctrl+P or ⌘P) saves
the auditor from having to read through this entire manual.

### 9.1 Before the audit: establishing completeness

- **"Only without receipt" filter** in the Bookings tab (journal): shows
  all postings without an attached receipt. Clearing these beforehand saves
  follow-up questions during the audit. The **CSV** button then
  exports exactly the postings shown – this holds for every filter of the
  list, including the search; without a filter you get the whole journal of
  the financial year.
- **Date filter "From" / "To"** in the journal: narrows the list to a range
  of booking dates, both days included – a quarter, say, or a single day.
  Each field works on its own; the cross next to them clears the filter. The
  range is part of the page's link, like the account filter.
- **Balance of the filtered bookings:** as soon as the search or a filter is
  active, the filter row shows the **balance** of all matches on the right
  (on a phone above the cards) – including those that only appear after
  "Show more entries". Without an account filter this is income minus
  expenses, i.e. what the matches move on bank and cash; transfers between
  money accounts, bookings without a money account (a receivable, say) and
  the opening booking do not count. Filtered to an account, the figure is
  labelled **Debit − credit** and means the movement on that account – with
  "incl. sub-accounts" including its sub-accounts – so for a split booking
  only its part on the account. For an income account it is therefore
  negative.
- **Account filter "incl. sub-accounts"** in the journal: when the list is
  filtered to an account that has sub-accounts, this checkbox appears next
  to it. Switched on, the list shows the bookings of the account and of all
  its sub-accounts at any depth – the way reports calculate the row of a
  parent account. Without it the filter stays on exactly that one account.
- **Gap check:** a warning automatically appears above the journal if
  posting numbers are missing or duplicated. The treasurer's report shows
  the same as a completeness line. In an open fiscal year, the app itself
  keeps the numbering gap-free (deleting a posting shifts the following
  numbers down); a notice here therefore means something was changed
  outside the normal data flow.
- **Open bank transactions:** dashboard → "unassigned" – should be at 0
  before the audit.

### 9.2 During the audit: everything at hand

- Print the **treasurer's report** (chapter 7.2) – the basis of the audit.
- **Receipt ZIP** ("Receipt ZIP" button in Reports → Evaluation):
  downloads all receipts for the year as a ZIP, one folder per posting
  (`NNNN_date_description/`). This lets receipts be browsed in order
  without the app. Missing files are noted in a `fehlende_dateien.txt`
  instead of aborting the export.
- **Account statements** for the cash accounts, to reconcile against the
  bank statements.
- **Change log** (Reports tab → **Log**): who changed what, and when –
  postings, assignments, receipts, permissions, year-end closings. Visible
  to everyone with read access. The log deliberately survives even "delete
  all data". It can only be cleared together with the entire data set (chapter
  12.3), and even then an entry about this remains.

### 9.3 After the audit

Go through the log together with the auditors if needed. If there are
objections: leave the year open, correct it, then close it (chapter 8). On
discharge: close the year.

---

## 10. Several people working on the books (collaboration)

Several people can work on the same books **at the same time** – all
authorized users see the same dataset. Typical scenario: the treasurer
posts while a deputy assigns transactions in parallel.

**How the synchronization works:**

- The app checks every 20 seconds (and whenever the browser window becomes
  active) whether anything has changed. If so, your own view is updated
  automatically – with a notice if a *different* person made the change.
- Your own changes update the view silently, without a notice.
- **Optimistic locking:** if two people edit the *same* posting at the same
  time, the first save wins. The second gets a conflict message ("changed
  by someone else in the meantime") and can reopen the posting – **no**
  change is ever lost, nothing is silently overwritten.

> **Practical tip:** For big actions (a full yearly import, delete-all-data)
> it's better to coordinate briefly with the others – the app does
> synchronize, but intermediate states can be confusing.

---

## 11. On the go: the app on your smartphone

On mobile devices (up to 640 px wide) the app automatically switches to a
**touch-optimized view**:

- **Bottom navigation bar** with the main tabs and a central **"+"
  button** for new postings.
- **Cards instead of tables:** the journal (grouped by month), bank
  transactions, trial balance, reporting groups, account statement, as well as
  – where used – the member list ("Members" tab) and fee collection (the
  "Contributions" tab, chapter 13), appear as cards instead of a wide table. Handy for a
  quick check during choir practice or a board meeting whether a fee was
  collected. Accounts and reporting groups have a list/detail view with a
  "‹ Back" bar.
- **Selection sheet for accounts/categories:** instead of a dropdown, a
  searchable sheet opens from the bottom. It remembers the **"recently
  used"** accounts (max. 5, device-local) and suggests assignments. Swiping
  down closes it.
- **Quick entry:** a large amount field, native date picker, and receipts
  photographed directly with the **camera** – ideal for a receipt at the
  gas station or the supermarket.

The desktop view is unaffected by this; the data is the same either way.
Anything not primarily needed on mobile (maintaining the chart of accounts,
financial plan, permissions, import) is deliberately only reachable on
desktop – that's where it belongs.

---

## 12. When something goes wrong – help and safety

### 12.0 Help right inside the app

There's a **help button (?)** at the top of the header. It opens a small
help window with a quick summary of the currently open tab (initial setup,
posting & assigning, accounts, reports, contributions & SEPA, spheres); help
icons in the individual views also lead there directly. From every chapter,
a link leads **directly into this manual** – the app itself serves it as a
readable page, so nothing needs to be looked up on GitHub.

**What's new?** After an update, the window **"What's new?"** opens once (only
for administrators, bookkeepers and auditors); in the help window, the link
**"What's new in version …?"** brings it back at any time. In addition,
**Nextcloud itself** tells everyone who uses the app – members without a role
included – in the bell: "Vereinsbuchhaltung updated to version …".

An administrator switches both off for everyone under *Nextcloud settings →
Vereinsbuchhaltung → Display → Notices about new versions* (switch **Point out
what's new after an update**, on by default). The Nextcloud notice then also
disappears from push and the notification email; the link in the help window
stays.

> **For Nextcloud administrators:** the switch only affects the notice about
> this app. For **all apps** of the instance, only
> `occ config:app:set updatenotification app_updated.enabled --value=false --type=boolean`
> switches them off.

### 12.1 "Delete all data" / reset

*Nextcloud settings → Vereinsbuchhaltung → Reset* → *Delete all data* (administrators only, with a
confirmation dialog) removes accounts, postings, imports, receipts, open items
(including the claims against members), **all expense requests with history and receipts** (chapter 4.6), **all invoices including their PDF and e-invoice** (invoices must be kept for eight years: back them up first with the receipts ZIP under Reports → Evaluation), the templates of the
structured report (afterwards the two standard templates are available
again) and the year-end closing markers.
**The change log is kept.** Members, mandates, contribution groups and
assignments (chapter 13) are not part of the posting records and stay untouched
(the collection is cleared with it, see below). Likewise, the **expense claim
drafts** that members have not submitted yet (4.6) stay – they belong to the
members, not to the bookkeeping. Issued **donation receipts** (13.12) stay as
well, including their PDF: the duplicate must be kept for ten years and contains
the confirmed payments itself. The **donor assignments** of the bookings, however,
are deleted along with the bookings. So are the **defaults per dimension** (on rules,
invoice lines and contribution groups) and the **required dimensions** of accounts.
**Proposals from other apps** (4.1) are deleted as well.
The same applies to
reset mode during the xbuc import. Both are irreversible – so only after
checking with others, and never by accident. If you really want to remove
everything, including members, mandates and settings – for instance to restore
a backup –, use *Clear data set completely* (12.3).

**Fees and SEPA (chapter 13):** The reset takes the collection with it – the
**direct-debit runs** with their items (including the IBANs in plain text and,
for accounts outside the EEA, the payer's address), the
**returned direct debits** and the **dunning status** of the claims. They hang
on the claims that disappear with the open items and would otherwise be left
without a reference; everything is deleted together or not at all. **Members,
mandates with their history, contribution groups, assignments, the legal text
and the settings stay.** On the mandates only references to deleted data go:
a **suspension after a returned direct debit stays** (as always, you lift it by
hand, 13.7) but loses its reference to the deleted return, and an **account
change** that a collection had already reported counts as still to be reported
again and goes along with the next collection once more. The date of the **last
presentation** stays, so the 36-month period keeps running from the last
collection that actually took place.

Two consequences to keep in mind: the **assignments keep running**, so the daily
run (13.4) creates their claims again – from the period in which the respective
assignment starts, including periods that had already been billed. If you don't
want that, end the assignments at least a day before the reset (an assignment
ended today still counts as running until the evening) and recreate them
afterwards with today's start date. The **XML copies** of the runs in the
storage folder (13.5) stay in the Nextcloud folder: the app doesn't know which
files belong to them and deletes nothing there – you can remove them by hand.

The same button is the harmless way out of the **sample data**
(chapter 2.0): as long as the "sample data active" banner is showing,
there's nothing to lose.

### 12.2 Wrong posting – what to do?

As long as the year is open: open the posting (pencil) and correct it, or
delete it and create a new one. On conflicts with another person: reopen
and save again. A closed year can only be corrected after reopening
(administrators, chapter 8.4).

### 12.3 Backup and migration

*Nextcloud settings → Vereinsbuchhaltung → Backup and migration* (administrators only) saves the **entire
data set** into a single encrypted file (`.vbhbackup`) and restores such a
file – on the same Nextcloud or on a different one. This is the way to move to
a new server, and a backup that works without access to the database and
`config.php`.

**What the backup contains:** accounts, postings, fiscal years including
their locking, bank transactions and rules, open items, invoices, expense
claims, cost centres and further dimensions (including defaults and required dimensions), financial plan and report templates, members, mandates
with their history, contribution groups, assignments, direct debit runs, the
roles, the change log and the club settings including the logo. With the
switch *Include receipts and documents* (default: on) the files are added:
posting receipts, invoice PDFs and e-invoices, receipts of expense claims,
mandate proofs and members' documents. Without the switch the file is small, but the target then
lacks all files.

**What is not included:** everything tied to the respective Nextcloud – the
receipt storage and the watch folder (chapter 5), the folders for mandate
proofs, invoices and SEPA files, the login of the invoice mailbox, and open
activation links for mandates. You
configure these settings again in the target. The restored files are kept in
the app-internal storage there at first and can be opened and downloaded as
usual.

**Creating a backup:** set a password (at least ten characters, entered
twice), *Create backup* – the download starts automatically. The file is
encrypted with this password (AES-256). **The password is not stored
anywhere: without it the backup can no longer be opened**, not even by the
developer of the app. Keep it separate from the file. If a file is missing
from the storage during the backup (deleted or moved in the Files app), the
backup does not abort but lists the missing files of each kind by name. While
a backup is being created or restored, nobody should be working in the
bookkeeping – otherwise the backup may capture an intermediate state.

**Restoring a backup:** only works in an **empty data set** and only with the
**same version** of the app the backup was created with – when in doubt,
bring both sides to the same version first and then create the backup again.
Upload the file or, for large backups, put it into your own Nextcloud files
and pick it via *Choose from Nextcloud files* (this avoids the server's upload
limit). After *Check backup* the app shows which club, snapshot and version the
file comes from and what it contains; only *Restore now* writes. If the app
reports an error, the data set is still empty and unchanged. If, however, only
the connection is lost (for instance because a reverse proxy gives up on a
very large backup), the server may keep working: reload the page after a few
minutes and check the data set before trying again. If a record cannot be
stored in the target's database, the message names the table and the record. At the end there is a
report: how many records and files were imported, which files are missing and
which users or groups from the roles do not exist on this Nextcloud. Roles
come from the backup; **whoever restores remains administrator
in any case**. The target's change log stays: the entries from the backup are
added with the note "taken over from a backup", and the restore itself is
recorded as an entry of its own above them. Assign roles for accounts that do not exist in the target again
under *Permissions*, or create the accounts with the same name. Members' IBANs
are re-encrypted in the target with its own key – the old Nextcloud's
`config.php` is not needed for that.

**Backup from another Nextcloud:** roles and member links are tied to user
and group names, and on another Nextcloud the same name may belong to a
different person. The app therefore records which Nextcloud a backup was made
on (recognised by the ID of the Nextcloud installation). A restore
distinguishes three cases:

- **The same Nextcloud** (for example after *Clear data set completely*):
  everything is restored as backed up, including the links.
- **A different Nextcloud:** *Check backup* says so. Confirmed links between
  members and accounts are reset – every member confirms the link again
  (13.2). This also applies if you **reinstalled** your Nextcloud after a
  failure: a new installation has a new ID and counts as a different
  Nextcloud. If you restore the whole Nextcloud including its `config.php`
  instead, it stays the same one.
- **Unknown origin** (the file carries no such information, for example
  because the source had no ID): links are restored as backed up, but
  *Check backup* and the report show a clear warning. Check under *Members*
  that every linked account belongs to the right person.

If the backup does not provably come from this Nextcloud, the report also
lists **every existing account and group that received a role**. Check this
list under *Permissions* before anyone continues working. Backups from a
different app version cannot be restored anyway (see above).

**Clear data set completely:** prepares a restore and goes further than
*Delete all data* (12.1): it also removes members, mandates, contribution
groups and the club settings, together with the receipts and documents stored
by the app. To confirm, the club name has to be typed in. Roles, the change
log, the storage settings and everything in your own Nextcloud folders (watch
folder, mandate proofs, SEPA files) are kept. Irrevocable – create a backup
and check it first.

**Fresh start after a trial phase:** in the same dialog, tick *Clear the change
log as well*. The log entries are then deleted too. One entry remains, stating
who deleted how many entries from which period and when; it cannot be removed.
This also works later, when the data set is already empty. If you restore a
backup afterwards, its log entries are added again – including those from the
trial phase if the backup contains them. There is no need to remove and
reinstall the app.

**Migration in short:** bring the old and the new Nextcloud to the same app
version → *Create backup* (with receipts) in the old one → install the app in
the new one, restore the file → configure storage and folders again, check the
roles → spot-check balances, one receipt and one mandate.

**Database backup before updates:** the app's backup does not replace the
server backup. Before every update that includes a database migration, a
database backup (mysqldump) should be made – the app deployment only restores
the program code, not the database schema. When in doubt, ask your
administrator.

A complete database backup includes Nextcloud's `config.php` as well as the database.
Members' IBANs are stored encrypted in the database, and the key depends on the
`secret` in `config.php` (13.13). A database restored without the matching
`config.php` loads fine, but the bank details can no longer be read. So back
up `config.php`, but keep it **separate** from the database dump: if both are
stored together, the encryption offers no protection when the backup goes
missing.

---

## 13. Membership fees and SEPA direct debit

An **optional add-on module**. Anyone who receives fees by bank transfer or
doesn't collect any at all can skip this chapter – without a member set up,
the app behaves exactly as before.

Members, mandates, fees and collection (13.2–13.10) may be maintained by
**administrators and bookkeepers** – a mandate does link a person to their
bank details, but that's no bigger a responsibility than any other posting.
**Auditors** see the collection (runs, claims, bank reconciliation) read-only,
with the IBAN masked. All **settings** of the module (13.1: creditor ID,
collecting account, lead times, accounts and intervals, mandate text, the
toggles for the tab and for "My contribution") remain reserved for
administrators – those are one-time decisions for the whole club, not ongoing
work. The **members themselves** need no role: their "My contribution" area is
described in 13.11, the contribution confirmation in 13.12, the data-protection
tools in 13.13.

### 13.0 The process at a glance

Anyone introducing the module goes through these steps in order; each points to
the section that describes it in detail.

| Step | What happens | Where | Section |
|---|---|---|---|
| **1. Set up** | creditor ID, collecting account, lead times before collection, legal text of the mandate | *Nextcloud settings → Vereinsbuchhaltung → Contributions & SEPA* | 13.1 |
| **2. Create contribution groups** | the rules per kind of member: lower limit, default fee, allowed intervals | *Contributions → Contribution groups* tab | 13.4 |
| **3. Add members** | one by one with the intake wizard (master data → mandate → contribution) or as a list via CSV | *Members* tab | 13.2, 13.3 |
| **4. Obtain mandates** | signature on paper or via one-time link; only an **active** mandate can be collected | menu ⋯ → *Manage mandate* | 13.2 |
| **5. Assign and maintain fees** | assignment to a contribution group; later change the fee, switch the group, pause or end it | menu ⋯ on the member row, *Contribution groups* | 13.4 |
| **6. Collect** | date, pre-notification to members, release, submission of the SEPA file to the bank | *Contributions → Collection* | 13.5 |
| **7. Reconcile the money** | assign incoming payments to the runs, handle returned debits | *Collection*, bank reconciliation | 13.6, 13.7, 13.10 |
| **8. Follow up** | open claims, dunning status, exceptions, tasks | *Collection → Claims*, tasks in the header | 13.8, 13.9 |
| **9. As needed** | contribution confirmation, data overview, anonymization | the member's record or *My contribution* | 13.12, 13.13 |

If members are to maintain their own details, also switch on "My contribution"
(13.11). The rest of the chapter is meant for looking things up: you don't have
to read it in order.

### 13.1 What you need beforehand

1. A **creditor identification number**. Issued free of charge by the
   Deutsche Bundesbank on request; it looks like `DE98ZZZ09999999999` and
   identifies your club as the payee on every collection.
2. A **written mandate per member**. The app manages the details, but does
   not replace the signed direct-debit authorization – that belongs in your
   own records.
3. A **cash account with an IBAN on file** in the account list. This is the
   account collections are made into.

Enter the creditor ID and the collecting account under *Nextcloud settings →
Vereinsbuchhaltung → Fees & SEPA* in the *Direct debit: creditor ID and account*
card. Above it, in the *Contributions module* card, is the toggle that shows
the **"Members"** and **"Contributions"** tabs in the main
navigation (see 13.2) – if a member has already been created, they appear
automatically, even without the toggle.

> **Do almost all members pay the same fee** (e.g. €8 monthly, the normal
> case for a choir or sports club)? Then create a **contribution group** for
> it (13.4): its "default fee" and "default interval" are what "Add a member"
> (13.2) will suggest from then on, instead of you typing them in again for
> every single member. The group's default fee also applies during the
> CSV import (13.3) when a row has a start date but no amount of its own –
> deviating individual cases (reduced fee, honorary member) simply get
> their own amount entered.

**All settings at a glance.** What the module makes configurable is found under
*Nextcloud settings → Vereinsbuchhaltung* – and is accessible to administrators
only:

| Card / section | What you set there |
|---|---|
| *Fees & SEPA → Contributions module* (*Beitragsmodul*) | the toggle for the "Members" and "Contributions" tabs, the toggle for the "My contribution" self-service and the additional toggle that lets members **switch their payment method to bank transfer** themselves there (13.11) |
| *… → Direct debit: creditor ID and account* (*Lastschrift: Gläubiger-ID und Konto*) | **SEPA creditor ID** and **Collecting account** |
| *… → Contribution year and collection cycle* (*Beitragsjahr und Einzugszyklus*) | **Contribution year begins in** (month, default January – independent of the fiscal year; determines the contribution periods and the contribution confirmation, 13.12) and the three **deadlines before the collection** – **warning window** (default 21 days), **pre-notification lead time** (default 14) and **release lead time** (default 5; all 13.5). An example line converts them to a collection date, and a note appears for an unusual order |
| *… → Storage of the collection file (XML)* (*Ablage der Einzugsdatei*) | an additional copy of the pain.008 file in a Nextcloud folder (13.5), off by default |
| *… → Mandates* (*Mandate*) | **Mandate reference prefix**, **Expiry warning** (days before expiry, default 180), **Proof folder** and **Point out mandates without proof** (13.2, 13.9) |
| *… → Returned debits and dunning* (*Rücklastschriften und Mahnwesen*) | **Account for return fees (expense)**, **Default revenue account for contribution claims (income)**, **Default revenue account for donations (income)**, **Pass return fees on to the member** (off by default) and **Dunning interval (days)** (13.7, 13.8, 13.10) |
| *Mandate legal text* (*Mandats-Rechtstext*, a section of its own directly below) | the text on the mandate form and the consent page (13.2) |
| *Welcome email* (*Willkommens-Mail*, a section of its own directly below) | subject and text of the email to newly admitted members (13.2) |
| *Collection pre-notification* (*Vorabinfo zum Einzug*, a section of its own directly below) | form of address, subject and text of the collection notice, change deadline, one email for several members with the same account (13.5) |

If the "Members" and "Contributions" tabs are switched off, the section only shows the
*Contributions module* card; *Direct debit: creditor ID and account*, all
other cards and the three sections below appear as soon as they are on. The
switches of the *Contributions module* card take effect immediately and save
only themselves; creditor ID and account are saved by the button of their card.

The proof folder and the XML storage live in the home of the user you chose
under *Receipts* for storage in the Nextcloud file tree (2.4); without one,
no proofs can be uploaded and the XML storage can't be switched on.

The **schedule** (collection day per interval, individual periods with a
custom date) can also be adjusted by bookkeepers – that is the rescheduling.
You find it in the "Contributions" → Collection tab at the timeline (13.5).
The **deadlines before the collection**, on the other hand, can only be
changed by administrators, here in the Nextcloud settings: *Claims are
created* (early-warning window), *Pre-notification to members*
(pre-notification lead) and *Release the run by* (release lead time), each in
days before the collection. They determine when tasks and pre-notification
emails are triggered and from when a period is locked against changes. A small
deadline strip turns the values into an example date; the schedule shows the
same strip for information only.

### 13.2 Members, mandates and contributions

In the **"Members" tab** (main navigation, not the Nextcloud
settings – that's ongoing work, not a setting) you keep the members, as far
as the app needs them for the money: name (person or organization), contact
details, member number, and join and leave dates. For the address you choose the **country** from the
list of all countries; it is preset to the country of the person currently using
the app (from their Nextcloud language, otherwise the browser, otherwise
Germany), and an existing member keeps the stored value. This is not full member
management, and a member doesn't need a Nextcloud account; an existing one
can be linked in the member's record ("Nextcloud account" (*Nextcloud-Konto*)
→ "Find suggestions" (*Vorschläge suchen*), only after your confirmation –
the email address merely supplies the suggestion).

**The member confirms the link.** Every user enters the email address in
their Nextcloud profile themselves, unchecked. A suggestion therefore does not
prove that the account belongs to the member. That is why a link only takes
effect once the member confirms it: linking sends a one-time link to the
**email address in the record** (without one, you cannot link). The member
logs in with the linked account and confirms; it does not work with any other
account. Until then the link shows **"Confirmation pending"** (*Bestätigung
ausstehend*): the account sees no self-service, and notifications are not sent
to its address. The link is valid for 7 days; in the record, *Resend
confirmation link* (*Bestätigungslink erneut senden*) sends a new one.
Suggestion and confirmation dialog show the account's **user ID** – any
account can choose its display name and email address freely, but not its ID.
Links that existed before this rule count as confirmed.

**Exception: an account you have just created yourself.** If an account has
never signed in and you may manage it in Nextcloud (administration, delegated
administration, group administration for its groups), the link takes effect
immediately – without a confirmation link. An unrelated account posing as a
member had to sign in to set its profile email and therefore does not fall
under the exception.

The member list shows in the **"Nextcloud account?"** column (*Nextcloud-Konto?*)
whether an account is linked: "Yes", "Confirmation pending", a link **"Link
suggestion …"** with the user ID (exactly one account carries the member's
email address; it is linked after a confirmation), a button into the record
when there are several matches, otherwise "No".

When **admitting** a member you can **create a Nextcloud account** right away
(*Create a Nextcloud account for this member*): account name (suggested from
the name), display name, email, password, groups, storage and language, the
same details as in the user management. If the password stays empty and a
welcome email goes out, the link to set the password is in the welcome email
and Nextcloud sends no invitation of its own – the member gets one email
instead of two. Without a welcome email, Nextcloud sends its invitation as
usual. Only Nextcloud administrators,
delegated administrators and group administrators (for their groups) see the
section; the rights and password rules are Nextcloud's. The new account is
linked to the record and takes effect immediately (see above). If creating it fails, the member is admitted anyway – it
can be done later in the record under *Nextcloud account* → *Create a new
Nextcloud account …*.

The **welcome email** goes to the email address of the record, regardless of
whether the member has an account. The template (subject and text with
placeholders such as `{name}`, `{vorname}`, `{verein}`, `{mitgliedsnummer}`,
`{beitritt}`, `{cloud}` and `{naechste_schritte}`) is maintained by administrators in the Nextcloud
settings under *Welcome email* (*Willkommens-Mail*). When admitting, it is
collapsed and can be adapted for the individual member; from the record,
*Send welcome email …* sends it later. It also carries the member's **next
steps**: the password for a newly created account and, if the member pays by
direct debit and has no mandate yet, the request to enter the IBAN and grant
the mandate under "My area" (*Mein Bereich*; that is also where they choose
the interval if the group allows several). They appear where the text says
`{naechste_schritte}`; without the placeholder they come at the end, and if
there are no steps, it disappears. The app provides their wording, in the
member's language and form of address. The password link is only included if the
link to the account is in effect and the email address of the record is also the
one in the Nextcloud account; if it is missing for that reason, the app tells
you after sending. Because the email can carry a
password link, Nextcloud asks for your password before sending, as in the user
management, unless you have just confirmed it.

**Request a mandate by email.** If a member has a linked Nextcloud account but
no mandate yet, *Request by email* (*Per Mail anfragen*) in the record's
*Mandate* section asks them to enter the IBAN and grant the mandate themselves
in "My area" – you do not need to enter an IBAN. If the link is not confirmed
yet, the same email contains the confirmation step (an older confirmation link
expires). This requires "My area" to be switched on in the settings.

Two more pieces of information attach to the member, both optional and
possible to add at any time:

| Field | What goes there |
|---|---|
| **Mandate** | IBAN, BIC (required only for accounts outside the EEA, 13.5), account holder, signature type (paper or electronic) and the date the mandate was signed |
| **Contribution** | the assignment to a contribution group: monthly fee, interval, payment method and start (see 13.4) |

**The IBAN lives on the mandate, not on the member** – a member without a
mandate simply has no bank details in the app. The **"+ Member"**
(*＋ Mitglied*) button ("Members" tab) opens the page
**"Add member"** (the **intake wizard**): master data → mandate → contribution. Mandate and contribution can
be skipped and added later – the mandate in the member's record (menu ⋯ →
**"Manage mandate"** (*Mandat verwalten*)), the contribution in the *Contribution
groups* tab (13.4):

- **member only** – without bank details and without a contribution.
- **contribution without mandate** – for members paying by transfer or cash
  (payment method *Bank transfer*). The app still creates a claim when it's
  due, then simply as a reminder.
- **mandate without contribution** – if you only collect something
  occasionally (via a single claim, see 13.4).

> **Enter the email address.** Without it, the app cannot send the legally
> required pre-notification, and you'll have to notify every member
> yourself. The list flags every row without an address; via *problems only*
> you see them all at once. A direct debit cannot be set up without an
> address: the wizard then sets the payment method to *Bank transfer*.

**The page of a member (record).** Click the name to open it in place of the list. On
the left – at the top on narrow screens – you jump to the sections. When you change
the master data, a bar with **"Save"** and **"Discard"** appears at the bottom;
everything else (mandate, Nextcloud account, leaving …) takes effect immediately and
needs no saving. **"To the member list"** (*Zur Mitgliederliste*) takes you back, with
search and filters still in place. If there are unsaved entries, the app asks first.
Every page has its own address: you can bookmark it, and the browser's back button
works.

**Bulk email to the members.** The **"Copy email addresses"** button above the
list puts the addresses of the members currently shown on the clipboard,
separated by semicolons – paste them into your email program, best into the
"Bcc" field so the recipients don't see each other. Members who have left are
left out, each address appears only once (families often share one), and the
message says how many members are missing for lack of an address. Use the
search or *problems only* beforehand to narrow down the recipients.

The **mandate reference** is assigned by the app itself: prefix and running
number (e.g. `M-17`; the prefix is set in the administration settings under
"Mandates" (*Mandate*), and in the wizard and in the mandate the reference
can also be specified by hand). It appears on the payer's bank statement –
share it with them together with the mandate form.

> A mandate is **revoked, not deleted**. Collections already generated refer
> to it, and that proof has to be preserved. A mandate that was never
> effective can be discarded as a draft (see below); that too remains
> traceable under "Former mandates" (*Frühere Mandate*).

**Managing the mandate in the member's record.** Via the row's menu (⋯) →
**"Manage mandate"** the record opens at the *SEPA mandate* section. It shows
the state in plain words, reference, account holder, IBAN/BIC, signature type
and date, the expiry date under the 36-month rule and whether proof is on
file – plus notices saying what needs doing right now ("Signature missing"
(*Unterschrift fehlt*), "Clarification pending" (*Klärung offen*), "Obtain a
new mandate" (*neues Mandat einholen*), "Mandate without proof" (*Mandat ohne
Nachweis*), "Mandate expires in … days" (*Mandat läuft in … Tagen ab*)).
The "History" (*Verlauf*) names, for every change, who made it and when;
under *Former mandates* are the ended ones.

| State | Meaning | What you can do |
|---|---|---|
| **Draft** | Details are on file, the signature is missing | Paper: enter the signature date and **Activate** (*Aktivieren*) – the date is mandatory and is the gate. Electronic: **Send one-time link** (*Einmal-Link senden*) or send it again; the record shows when and to whom it went and whether it has expired. For typos or if the mandate doesn't come about: **Correct draft** (*Entwurf korrigieren*) or **Discard draft** (*Entwurf verwerfen*) |
| **Active** (*Aktiv*) | eligible for collection | **Change bank details** (*Bankverbindung ändern*), **Block** (*Sperren*), **Revoke mandate** |
| **Suspended** (*Ausgesetzt*) | temporarily not eligible for collection | **Unblock** (*Entsperren*), **Revoke mandate** |
| **Lapsed** (*Erloschen*) | revoked, replaced, expired, ended or discarded as a draft | **Create mandate** (*Mandat anlegen*) for a new one |

**Blocking and unblocking** each require a note; it appears in the history.
A block ends nothing, open claims stay open. A block after a returned direct
debit is set by the app itself and marked as such – you have to unblock by
hand once the case is resolved. If a blocked mandate ends (for example through
revocation), the member cannot grant a new mandate themselves under *My
contribution*; you create the new one.

**Change bank details** covers three cases: only the **IBAN** has changed
(the same mandate stays, a new signature isn't needed; the app reports the
change to the bank with the next collection, until then it is listed as
"open" under "Changes of bank details" (*Änderungen der Bankverbindung*)),
only the **name** was misspelled (silent correction), or the **account holder
changes** (a new mandate comes into being, the old one is "replaced"; with a
signature date it is active immediately, without one it stays a draft).

**Correcting or discarding a draft.** As long as a mandate is a draft,
nothing has ever been collected through it – so you need neither a
revocation nor an amendment. **Correct draft** changes IBAN, BIC and account
holder directly (the dialog is pre-filled with the existing values, every
correction is in the history, the IBAN there only masked). For an
**electronic** draft, the correction invalidates the one-time link already
sent – send a new one afterwards; for a **paper** draft, the details must
match the signed form. **Discard draft** ends the draft permanently; the
reason is mandatory and appears in the history. The mandate then appears
under *Former mandates* as "Draft discarded" (*Entwurf verworfen*) (not a
revocation – it was never effective, so no payment request goes out either),
and a new mandate can be created for the member. The member can also discard
their own draft under "My contribution", but not correct it – afterwards
they grant the mandate again with the right details.

**Revocation is final** – a revoked mandate cannot be reactivated. The
dialog shows the sum still open and offers as the first choice what is
usually meant: "I only have a new account → change IBAN" (*Ich habe nur ein
neues Konto → IBAN ändern*). For open claims the member receives a payment
request.

**Proof and form:** You upload the signed mandate as a file (it lands in the
proof folder in Nextcloud) and can download it again; **Open mandate form**
(*Mandatsformular öffnen*) shows the print-ready form (Ctrl+P or ⌘P).

**The electronic mandate – what the member sees.** **Send one-time link**
sends the member an email at their address on file (without an address it
can't be sent); if the email doesn't arrive, the record shows the link right
after sending so you can pass it on directly. The link is valid for 14 days and
can be used once; it opens, without signing in, a page with the
mandate text, the account details and the button **"Ich stimme zu und erteile
das Mandat"** ("I agree and grant the mandate"). With the consent the mandate
is active at once – no paper form is needed. As proof, the mandate records when
consent was given, from which IP address and with which browser, and under which
version of the mandate text. If the link has expired or got lost, send a new
one; the old one becomes invalid.

**The mandate text.** The text on every mandate form and on the consent page
consists of a **mandatory block**, which the direct-debit scheme prescribes and
which can't be changed, and a **framing text** you can add to – for example
notes on fee collection or on data protection. Administrators maintain it under
*Nextcloud settings → Vereinsbuchhaltung → Mandate legal text* (*Mandats-
Rechtstext*): the preview shows the text with your club's name, **"Save new
version"** (*Neue Version speichern*) creates a new version. Earlier versions
stay in the version history; existing mandates keep the version that was shown
to them when they were granted. If an app update changes the mandatory block,
the app creates a new version itself and carries over your framing text. The
mandate text is available in German only.

**Having the new version confirmed.** A new version doesn't change existing
mandates – whoever already has a mandate keeps the version they consented to. If
you want everyone to confirm the new one, the section *Have members confirm the
new version* (below the framing text; *Mitglieder die neue Fassung bestätigen
lassen*) shows how many mandates in effect already carry the current version, how
many don't yet, and whom you can't reach by email (on paper only: print the
mandate form in the record). **"Send for reconfirmation…"** (*Zur erneuten
Bestätigung anschreiben …*) sends each of the others an email with a link. The
link opens, without signing in, the current mandate text with the existing
details (reference, account holder, IBAN); one click confirms. **No new mandate**
is created: reference, bank details and status stay, and the mandate keeps being
collected unchanged in the meantime – also for members who don't respond. As
proof, the confirmation replaces the mandate's time, IP address, browser and
version; the history notes that and when consent was given before. Sending is a
button press by you, nothing runs on its own. Anyone who already has a valid link
is skipped unless you tick the box to remind them (the earlier link then becomes
invalid). Paper mandates can be confirmed electronically this way too; the
confirmation counts as proof there as well.

**Singly from the record, and in the self-service.** If a mandate has not yet
confirmed the current version, the record (*Manage mandate*) shows the row
*Mandate text* with the state of the link and the button **"Write to them to
confirm the mandate text"** (afterwards **"Write again …"**); it sends the link to
this member only and shows it so you can pass it on if the email doesn't arrive.
Without an email address the button stays off. Members with an account see the
notice **"Mandate text updated"** under *My contribution*: **"Read and confirm the
new text"** shows the text and confirms in the signed-in session – no email detour;
as with every change a receipt email follows, and the history names the account
instead of an email address.

**Leaving and deleting.** In the record, the *leaving date* is in the *Membership*
section next to the joining date. **"Declare leaving"** (*Austritt
erklären*) sets the member's leaving as of a date (also in the future); it
can be withdrawn as long as it doesn't have to take effect yet. A member can
only be **deleted** as long as nothing is attached to them: no mandate (not
even a draft or an ended one – they are kept as proof), no assignment and no
claim. Otherwise the record names the reason instead of the button. For
data-protection cases there is anonymization instead of deletion (13.13).
When a member leaves, all their assignments end, including their recurring
donations (13.4). If they want to go on donating, create a new donation
afterwards.

**The fee on the member's page.** The *Contribution* section shows the contribution
group, amount, interval and payment method, with the open claims below. **"Change
fee"**, **"Change contribution group"** and **"Assign fee"** work as in the contribution
groups (13.4). The arrows at the top right take you to the previous and next member, in
the order and with the filter of the list you came from.

**Columns of the list.** Use **"Columns"** in the member list to hide what you don't
need; the browser remembers your choice.

**Birthdays and anniversaries** (*Geburtstage und Jubiläen*). The sub-tab of *Members* shows who has
a birthday in the next three months, this year or next year (enter the *date of birth*
in the master data) or celebrates a membership anniversary: after 10, 20, 25, 30, 40
years and so on from joining. Milestone birthdays (18, then every ten years, from 70
every five) are in bold. Former members, external donors and anonymized members are left out.

**Custom fields** (*Zusatzfelder*). Whatever else the club wants to record about
its members – status active/passive, role, group, licence, exam date – you create
as a field yourself: *Nextcloud settings → Vereinsbuchhaltung* → **"Custom fields for
members"** (administrators only; the link *Manage custom fields* on a member's page
takes you there). Every field has a name and a type:

| Type | Example |
|---|---|
| Text, single line (up to 500 characters) | Licence number |
| Text, multiple lines (up to 5000 characters) | Background |
| Number | Handicap |
| Date | Exam on |
| Yes/No | Photo consent – "not specified" stays distinct |
| Selection (one) | Status: active, passive |
| Selection (several) | Role: board, youth, coach |

Bookkeepers and administrators fill in the fields when adding a member and in the
record, in the *More details* section. The **Section** setting (*Bereich*) creates sections of
your own: fields with the same section, for example "Grades", appear there together under
that heading, and in the data overview too. **"Show in the
member list"** turns a field into a column of the list; yes/no and selection fields
also get a filter above it (including "not specified"). The search covers the
contents of all custom fields. The arrows change the order.

**Required field** (*Pflichtfeld*). With **"Required field"** a member can't be added
without this entry, and *Save* in the record stays off until it is filled in; the bar at
the bottom names what is missing. This applies to all members, including former ones, but
not to external donors. Fee, mandate, leaving and documents work without the entry, and so
do changes made by the member. When you switch it on, you see how many members lack the
entry. In the member list they carry the badge **"Information missing"** (*Angabe fehlt*);
*problems only* shows them all at once. For yes/no fields, "No" is an entry too.

**Statistics** (*Statistik*). Yes/no and selection fields can be counted with **"Evaluate
in the statistics"** (*In der Statistik auswerten*). The sub-tab *Members →
Statistics* then shows for each field how many members have which entry, for example
active and passive, with the share and "not specified". Clicking a value opens the member
list with exactly these members. It counts today's state without former members, external
donors and anonymized members; the app doesn't store earlier states. For "Selection
(several)" a member counts for each of their entries, so the sum can exceed 100 %.
**"CSV"** downloads all figures, without names.

- **Renaming** is possible at any time, also for an option: the new label applies
  to all members at once.
- An option still selected for a member cannot be removed. The **type** can only
  be changed as long as the field is filled in for nobody.
- **Deleting** removes the field together with the entries of all members; the
  confirmation states how many there are.
- Names of built-in fields and import columns (email, street, IBAN …) are taken.

The fields don't appear under *My contribution*, but they do in the data overview
(13.13), which the member can open too. So only record what the club really needs,
and no remarks the member shouldn't read.

**Documents** (*Dokumente*). In the *Documents* section of the record you store files for a
member, such as the membership application or a coaching licence: PDF or image up to
20 MB, with a title of your own if you like. This takes effect at once, without *Save*; for
a new member the section appears after adding them. Only bookkeepers and administrators can
view and delete the files. The data overview (13.13) lists which documents exist. They are
removed when the member is deleted or anonymized.

> **Criminal record certificates don't belong here.** In German child and youth welfare,
> § 72a (5) SGB VIII only allows organizations to record that a certificate was inspected,
> its date and whether there is a relevant conviction, not to store a copy. A custom field
> of type date is suitable for this.

### 13.3 Adding many members at once

For a choir with 200 voices, the form is the wrong way. In the
"Members" tab, use the **"Import list"** button: a **CSV
file**, one row per member.

The following columns are expected – **order and spelling don't matter**,
and unknown columns are simply ignored:

| Column | Example | Required? |
|---|---|---|
| Name *or* account *or* first name + last name *or* organization | `Katrin Brunner`, `k.brunner`, `Katrin` + `Brunner`, `Musikhaus Beispiel GmbH` | yes – one of them; with first/last name, the last name is required |
| Date of birth | `24.08.1987` | no; persons only |
| Member number | `0815` | no, but a hard duplicate key (see below) |
| Joined | `01.03.2019` | no – may lie in the past, the import day applies if empty |
| Street, ZIP, City, Phone | `Musterweg 12`, `12345`, `Musterstadt`, `0123 456789` | no |
| Email | `k.brunner@example.org` | no, but strongly recommended |
| IBAN | `DE02 1203 0000 0000 2020 51` | only if collections are made |
| BIC | usually empty | no – required for accounts outside the EEA (13.5) |
| Account holder | `Peter Brunner` | no, otherwise the member's display name |
| Mandate on | `15.01.2026` | yes, as soon as there's an IBAN |
| Mandate reference | `ALT-0001` | no, otherwise the app assigns one |
| Contribution group | `Choir members` | yes, as soon as a fee should be created – if there is only one group, the column may be missing |
| Amount | `8.00` | only if a fee should be created – the **monthly amount**, regardless of the interval (for a contribution group with amounts *per year* the **annual amount**, see 13.4). **`0`** means fee-free (passive, honorary, supporting members, pauses). Empty but with a start: the default fee of the contribution group |
| Frequency | `monthly` | no – **yearly** applies if not specified, or the default interval of the contribution group when the amount is empty; only sets the interval, not the amount |
| Start | `01.02.2026` | yes, as soon as there's an amount above 0 – must not lie in the past. For **0 €** it may be missing: the assignment then applies from the import day |

A row without an IBAN and without an amount is valid – only the member is
created then, a mandate and a fee can be added any time later through the
member's record. A **fee-free** row (amount `0`) needs only the contribution
group – e.g. "Honorary members" with a 0 € lower limit (13.4): no IBAN or
mandate, start date or frequency is needed, and nothing is ever collected. The
preview checks beforehand whether the amount fits the lower limit and the
interval fits the group.

**Custom fields (13.2)** are imported as well if the column has the same name as the
field (upper and lower case don't matter). So create the fields before the import.
Selection values must match an existing option, several are separated by a comma or
`|`; yes/no fields understand `ja`/`yes` and `nein`/`no`. If a value doesn't fit,
the check reports the row as faulty. If a **required field** is missing, however, the row
is imported: the check points it out, and the member carries the badge "Information missing" in
the list until you add the entry. This also brings along the user-defined
fields of another club program.

The name is read like this: if **Organization** is filled, an organization is
created; otherwise a person with exactly the **First name**/**Last name** fields.
If only **Name** is there, it is split at the first space – a name without a
space or with a legal form (GmbH, e. V., eG, Stiftung …) counts as an
organization. The preview marks organizations; "Last name" alone without a
"First name" column acts like "Name".

Dates may be given as `15.01.2026` or `2026-01-15`, amounts as `42,50` or
`42.50`. A **template** to fill in can be downloaded directly.

German column headings are understood just as well (`Name`, `E-Mail`, `IBAN`,
`BIC`, `Mandat`, `Betrag`, `Frequenz`, `Start`, `Vorname`, `Nachname`,
`Organisation`, `Straße`, `PLZ`, `Ort`, `Telefon`,
`Geburtsdatum`, `Eintritt`) – useful when the list comes
out of a German program. The same goes for the frequency: `monatlich`,
`vierteljährlich`, `halbjährlich` and `jährlich` work alongside the English
words.

> **Contribution group with a default fee (13.4)?** Then the amount column
> may stay empty for rows on the same rate – as long as a start date is
> present, the app automatically takes over the default fee and default
> interval of the row's contribution group. Only special cases then need
> their own amount. If no group can be determined (several groups, but no
> "Contribution group" column), no fee is created; the preview names the
> reason.

The process is two-stage: **"Check"** changes nothing and shows you, for
every row, what would be created and what's wrong. Only afterwards do you
apply it. Faulty rows are skipped and listed individually – a typo in row
143 doesn't invalidate the 142 rows before it.
The check also reports an invalid IBAN format, a fee start in the past and a
member number that already appears further up in the file.

**The import only creates, it never reconciles:** a row whose member number
or Nextcloud account already exists is skipped entirely (no duplicate
member, no second mandate). A row with the same name as an existing member
only gets a warning – names are too often ambiguous in clubs to serve as a
duplicate key. A row without an email address automatically lands on the
"bank transfer" payment method rather than direct debit (the preview warns
about this for rows with an IBAN).

**Every mandate created by the import activates immediately.** As soon as
at least one row would create a mandate, the app requires confirming "the
signed mandates are on file" before you can apply the import – this replaces
the usual per-mandate approval and assumes you actually hold the paper
mandates.

### 13.4 Contribution groups, assignments and due dates

What a member pays is stored in an **assignment** to a **contribution
group** (**"Contributions" tab → Contribution groups**):

- The **contribution group** carries the rules: *name*, "lower limit"
  (*Untergrenze*) and "default fee" (*Standardbeitrag*) (each per month),
  the "allowed intervals" (*erlaubte Turnusse*) in months together with the
  "default interval" (*Standard-Turnus*), and whether the group is *active*.
  An inactive group is no longer assigned to anyone new and cannot be requested;
  whoever is already in it keeps paying as usual. Only the list import (13.3) can
  still assign it.
  A higher lower limit is set via **"Raise lower limit"** (*Untergrenze
  anheben*): the preview names the assignments affected beforehand, and
  periods already collected are never recalculated.
- **Amounts per year:** if your statutes define the fee as an annual amount
  (say €50 a year), set **"Amounts apply" (*Beträge gelten*) → *per year***
  on the group. The lower limit, the default fee and the fee of every
  assignment are then annual amounts, and a full contribution year costs
  exactly that amount – €50 cannot be split into twelve equal months
  (12 × €4.17 would be €50.04). These groups are collected once a year only.
  The switch **"Prorate a partial contribution year"** (*Angebrochenes
  Beitragsjahr anteilig berechnen*) decides what applies when someone joins
  or leaves during the year: switched on, annual fee × months ÷ 12, rounded
  to the cent (€50 from June is €29.17); switched off, the full annual fee.
  You can change the switch at any time; it affects claims created from then
  on. The choice between *per month* and *per year* itself is fixed once the
  group has assignments, and an assignment does not move between groups with
  different settings – end it and create a new one.
- The **assignment** connects a member with a group: "monthly fee"
  (*Monatsbeitrag*), "interval" (*Turnus*), "payment method"
  (*Zahlungsart*) – "direct debit" (*Lastschrift*) or *Bank transfer* – as
  well as "valid from" (*Gültig ab*) and optionally "valid until" (*Gültig
  bis*). The **monthly fee is the base value**: the amount per period
  results from monthly fee × interval (€10 a month with an interval of 3
  months means €30 per quarter). **"Preview"** names the first period, the
  collection amount and the expected collection date before you create it.
  **"Change fee"** (*Beitrag ändern*; the ⋯ menu of the assignment or the member's ⋯
  menu → *Manage fee*) sets the monthly fee, interval and payment method anew: any
  amount above the lower limit, for example when a member wants to give more this
  once. The preview appears by itself and says from when the change applies –
  after an already announced collection only from then on; saving is possible
  only once it matches the fields. A claim the daily run has already created
  but not yet announced (no pre-notification, no payment request) is
  recalculated: amount and description follow the change, period and
  collection date stay. **The payment method takes effect at once**
  and has no lock window: switch to *Bank transfer* and nothing is collected
  from now on, not even a collection already announced – the member transfers
  open and future claims themselves; the payment request with GiroCode goes out
  with the next daily run (13.8). Only a run that is already released still goes
  ahead. An existing **mandate stays valid** and is
  simply no longer used; you can switch back to *Direct debit* at any time
  (without a collectible mandate a task then appears, 13.9). This is how you
  switch individual people without ending and re-creating the assignment. **The
  member gets the change confirmed by email** (amount, interval, contribution
  group or payment method, from when it applies, first affected collection), in
  the language of their account; the message after saving says
  whether the email went out – a member without an address gets none, and the
  change applies anyway. **"End"** (*Beenden*) ends an assignment as of today; claims already
  generated remain unchanged. An assignment that only starts in the future can be
  changed as well; **"Withdraw assignment"** (*Zuweisung zurücknehmen*) withdraws
  it, and it then never takes effect. The table shows the **status** (active, from …,
  ended …, withdrawn); ended and withdrawn assignments have no actions left.
- **Fee-free:** a monthly fee of **€0** is allowed (the group's
  lower limit must be 0 for that). Such an assignment creates **no claims**,
  nothing is collected, and no mandate is needed; the member list shows
  "fee-free". This covers fee-free passive or honorary members: create a
  contribution group with a lower limit and default fee of €0. If a member is
  not to pay only **for a while**, enter a **contribution pause** instead (see
  below). The app records fee-free periods in the background
  (they show up in no list) so that a later fee increase does not claim them
  retroactively.
- **Assignments are never retroactive:** *valid from* must not lie in the
  past. Whatever is still to be claimed for a past period you create as a
  **single claim**: **"+ Single claim"** (*+ Einzelforderung*) offers a free
  amount with its own collection date, also without a mandate, e.g. for a
  back payment or a special fee.

The **claims** arise from the assignments by themselves: the app's daily run
creates a claim as soon as the collection date of its period falls into the
**early-warning window** (*Vorwarnfenster*) (default 21 days beforehand, see
13.5). A claim is the same row as an open item and therefore also appears
under *Bookings → Open items*; its state, dunning status and exceptions are
shown by the "Claims" segment (*Forderungen*) in Collection (13.8).

For a **new member**, the first collection date lies as far after joining as
the cycle's date lies after the start of its period (collection on the 15th with
a quarterly cycle: joining on 1 December → collection on 15 December). The first
claim is also created in the early-warning window, so possibly before the member
joins. If the member is entered so late that the pre-notification can no longer
go out in time, the first claim goes along with the cycle's next date – the
preview already says so when creating the assignment.

**The member list** (*Members* tab) shows for each member
the mandate (IBAN, marked *Draft* or *suspended* where applicable) and
the assignment: *Amount* is the amount per period (monthly fee × interval),
*Frequency* the interval, *Active* names the state of the assignment
(*active*, *from …*, *ended …*), and *Next due date* is the earliest date
among the member's still-due claims (open, in collection or returned; a
running deferral counts with its end). Members who pay by bank transfer show
"Bank transfer" instead of "no mandate". Everything else about a member is in
the menu (⋯) at the end of the row: **"Edit member"** (*Mitglied bearbeiten*)
opens the file (master data, Nextcloud account, leaving), **"Manage mandate"**
opens the file at the mandate, and **"Manage fee"** opens **"Change fee"**
right in the list (amount and interval; without a fee: **"Create assignment"**
with the member preselected). With several assignments the entry leads to
*Contributions → Contribution groups*. Clicking the name also opens the file.
*problems only* shows members without an email address and those whose direct-debit
assignment has no mandate.

#### Pausing a contribution

A member is abroad for half a year or temporarily cannot pay? Enter a
**contribution pause**. Membership, contribution group and mandate stay as they
are; there is just no contribution due.

**How to do it:** *Members* tab → click the member → section
**Contribution** → **"Pause contribution"** (*Beitrag pausieren*).

1. Choose the **first month without contribution** (the current month at the earliest).
2. Choose the **last month without contribution** – or leave **"still open"** if you
   do not know the end yet.
3. **"Save pause"** (*Pause eintragen*). The member receives an email.

Afterwards you see since when and until when the contribution is paused. At any time you can:

| You want to … | Click |
|---|---|
| add or move the end | **"Set end"** or **"Change end"** |
| end the pause right away | **"End from next month"** – the contribution resumes next month |
| drop a pause that has not started yet | **"Withdraw pause"** |

**Which emails the member receives:** when the pause is entered, when its end
changes or it is withdrawn, and two weeks before the end a reminder that the
contribution is about to resume. If the member has no email address, the message
after saving tells you.

**Whole months count.** Someone who pays €120 a year and pauses from April to June
pays €30 for January to March and €60 for July to December. With yearly or
half-yearly intervals there can therefore be two collections in one period. An
annual amount that the group does not otherwise prorate is reduced by the paused
months as well.

**What has already been announced or paid stays.** The app lists these
contributions below the pause. If the member should not pay them, cancel the claim
under *Collection → Claims*; if it has been paid, refund the amount as usual.

The member list then shows "paused" or "Paused until …" instead of "active".
Recurring donations continue during a contribution pause.

#### Reduced contributions with proof

> **Optional.** This feature is off as long as you do not mark a contribution group
> as reduced. If you do not need proofs, skip this section.

Many clubs offer a lower contribution to students, apprentices or people on a low
income – as long as they provide a proof. The app reminds them of the proof,
accepts it and switches the contribution when none arrives any more. All you have
to do is **look and confirm**.

**Setting it up once**

1. Create the group for the **regular** contribution if it does not exist yet (e.g.
   "Full contribution", €20).
2. Open the **reduced** group (e.g. "Students", €8) under *Contributions →
   Contribution groups → Edit*, or create it.
3. Turn on **"Reduced contribution: members must upload a proof"**.
4. Under **"Without a valid proof, this applies"** choose the regular group, and
   under **"What counts as proof?"** write in your own words what you want to see –
   such as "certificate of enrolment". The member reads exactly this text.

5. The toggle **"Members can request this reduction themselves"** is on. Turn it off
   if only the club should grant reductions.

Only suitable groups are offered: they must allow the same intervals and also state
their amounts per month or per year. If there are already members in the reduced
group, the app asks them for a proof from the next day; the dialog tells you
beforehand how many there are.

**What then happens by itself**

| When | What the app does |
|---|---|
| Someone joins the reduced group | Email asking for a proof. Deadline: **4 weeks** |
| A member **requests** a reduction | You get a **task**. The contribution stays as it is until you decide |
| The member uploads the proof | You get a **task** (clipboard in the header), and the list shows **"Check proof"** |
| You confirm or reject | The member receives an email |
| 4 weeks before the reduction ends | Email asking for a new proof |
| The deadline has passed and nothing arrived | The member moves to the **regular** group and is told by email what they pay now and from when |

As long as a proof is waiting for you to check it, **nothing** changes about the
contribution. A check that is left lying around never costs the member.

**Checking a proof**

1. Click the task (**"To the record"**) or open the member, section **Contribution**.
2. **"View document"**.
3. Set **until when** the reduction applies: one click on *In 6 months*,
   *In 12 months*, *End of year* or the end of a semester, or a date of your own. For permanent
   reductions there is **"Does not expire"**.
4. **"Confirm reduction"**.

If the proof is not suitable, click **"Reject proof …"** and state the reason. The
member reads it in the email and has at least two weeks to provide a new one.

*Example:* in October a certificate of enrolment for the winter semester arrives.
You click *End of winter semester (31 March)* and confirm. In early March the app
asks for the next certificate. If none arrives by 31 March, the full contribution
applies from the next collection that has not been announced yet.

**When someone requests a reduction.** If a member becomes unemployed, for example,
they do not have to write to the board first:

1. In **"My area"**, under *My contribution*, the member clicks **"Request a
   reduction"**. They see the reductions with amount and required proof, choose one,
   choose the file with the proof and click **"Send request"**.
2. You get a **task**, and the list shows the label **"Reduction requested"**. The record states from which to which group the member would
   like to move, what they would then pay and from when.
3. Check the proof as described above and click **"Confirm reduction"**. The app
   changes the contribution group and sends the member an email. Nothing else to do.

With **"Reject request …"** the current contribution stays in place; the member
receives your reason and can try again with a different proof. The reduction applies
from the next contribution that has not been announced yet, never retroactively. Only
active reductions are offered that belong to the member's group, allow their interval
and are cheaper. If there are none, the button is not shown.

**What the member sees.** Under **"My area"** the contribution states whether there
is something to do, by when, and what applies otherwise – with a button **"Upload
proof"** (PDF or photo). Whoever already has the next proof uploads it
with **"Upload new proof"**; the current reduction continues until you have checked
it. This requires self-service (13.11). Members without this
access are asked by email to send the proof to the board; you then upload it for
them in the record with **"Upload proof"**.

**Good to know**

- Members **without an email address** receive no email, but the deadline still runs.
  Talk to them yourself; the deadline is shown in the record.
- Whoever voluntarily pays **more** than the regular contribution keeps their amount
  when switched.
- If the proof arrives **after** the switch, the member requests the reduction again.
  Or you move the member back with *Change
  contribution group* and upload the proof in the record. Nothing changes
  retroactively.
- During a **contribution pause** all of this is on hold. A new deadline starts
  afterwards.
- Correct a wrong date with **"Change end"**.
- **Data protection:** the documents are stored inside the app, not in your files.
  Only administrators and bookkeepers can view them. Only the current proof is kept:
  rejected and superseded ones are deleted immediately, the rest as soon as the
  member no longer has a reduction. The data overview, backup and anonymization
  (13.13) include the proofs.

#### Recurring donations by direct debit

Under **"Contributions" → Donations** (*Spenden*) you create donations that are
collected repeatedly like a contribution, with the same mandate. **"+ Donation"**
(*+ Spende*) asks for the person, the **amount per collection**, the interval
(monthly, quarterly or yearly), the **first collection** and, if you like, the
last day. One person can have several donations side by side.

- **Together with the contribution:** the interval of a donation counts from its
  first collection, not from the schedule. If it falls on the collection date of
  the contribution, both go into the same run and into one pre-notification. The
  button **"With the contribution on …"** fills in that day. If you move the
  contribution's date later, the date of the donation stays as it is.
- **The amount** applies per collection and is never calculated pro rata. There
  is no lower limit.
- **Change or end** a donation in the menu (⋯) of its row. What has already been
  announced stays as announced. A donation that has not started yet is
  withdrawn.
- **The account** comes from the donation group, otherwise the *default revenue
  account for donations* (13.1) applies. The group "Spende" is created with the
  first donation; create further ones, for example for a building project with
  its own account, under *Contribution groups* with the type *Donation*.
- **Donations are not dunned.** If a direct debit is returned, the claim is shown
  as an exception. The member gets neither a payment request nor a bank fee
  passed on.

**External donors** are people or organisations who donate without being a
member. **"+ External donor"** (*+ Externer Spender*) admits them with address and
mandate. They do not count as members and have no contribution and no Nextcloud
account. The member list shows them only with the tick **"include external
donors"**. If someone becomes a member later, switch off *Not a member, donor
only* in the record; the other way round works once the contribution has ended.

Create a **one-off donation** as a single claim of the type *Donation* (13.8).
Section 13.12 explains how donations get into the donation receipt.

### 13.5 Collection: date, release and submission

In the **"Contributions" → Collection** tab, the **"Timeline & runs"**
(*Zeitstrahl & Läufe*) segment shows the contribution year with all
**collection dates** and a marker for TODAY (*HEUTE*). The dates come from
the **schedule** (the "Schedule" (*Terminplan*) button at the timeline, see
below) and from single claims with their own date. A click on a date shows its
milestones and – as long as nothing has been released – a **preview**: how
many claims with what total would be collected and which exceptions (13.9)
are pending. Before release there is no run, the preview saves nothing.

**Schedule.** The "Schedule" button at the timeline opens it as a dialog. For each
interval the collection day reads as a sentence: "Collection **14** days
**after** the start of each period". Periods start on the first of a month; to
collect on the 15th, enter 14, and the view names the day ("on day 15 of the
first month of the period"). "before" moves the collection ahead of the period
start. Below, the periods of a contribution year ("Quarter 1 · Jan–Mar") are listed
with their collection date and weekday; the dates update as you type. The
dialog starts with the year the timeline is showing, and the arrows page
through the years. **Change date** gives a single period a custom date,
picked as a date. It applies to the same period in every contribution year,
because what is stored is the distance from the period start – if the end of
February lies in between, the day can therefore shift by one in leap years, and
the view points this out. The app checks two rules before saving and names the
affected periods with their dates: no date may fall on or before that of the
previous period, and each stays within the contribution year of its period.
**Save** in the dialog's footer saves all changed intervals and closes it;
**Discard** on an interval brings back its saved state. Closing with unsaved
changes (Cancel, the X, Esc) first asks whether to save or discard them.
Intervals that no member uses are collapsed. If a member joins in the middle of
a period, the days for their first claim count from the joining date. At the
bottom, a deadline strip shows when, for the next collection, the claims are
created, the pre-notification goes out and the run should be released.

**A run belongs to exactly one collection date** and bundles all collectable
claims of that date. The sequence, with the default values of the adjustable
lead times:

| When | What happens |
|---|---|
| 21 days before collection – "early-warning window" (*Vorwarnfenster*) | The claims are created, the task list (13.9) announces the next run: number, total, exceptions |
| 14 days before collection – "pre-notification lead time" (*Vorabinfo-Vorlauf*) | The app sends the **pre-notification** by email – bundled per member, with amount, date, mandate reference, creditor ID and the earliest collection day. From then on the period is "closed": its amount no longer changes |
| 5 days before collection – "release lead time" (*Freigabe-Vorlauf*) | You **release the run and submit it**; from here "Release due" (*Freigabe fällig*) appears in the task list |
| Collection date | The bank debits, no earlier than that day; shifting to a business day is calculated by the bank |

The app sends the pre-notification only to members **with an email
address**; you have to give everyone else the pre-notification yourself, the
task list tracks them. Once you have done so, record it on the claim with
**"Informed by the club"** (*Vom Verein informiert*, 13.8); the exception then
disappears. Members paying by bank transfer get claims, but never
collection items, pre-notification or exceptions. You set the lead times:
*early-warning window*, *pre-notification lead time* and *release lead time*
are found together in the Nextcloud settings under *Fees & SEPA* →
"Contribution year and collection cycle" (*Beitragsjahr und
Einzugszyklus*). SEPA requires the pre-notification at least 14 days before the
collection unless the mandate agrees a shorter period.

**Adapting the text of the pre-notification.** Under *Nextcloud settings →
Vereinsbuchhaltung → Collection pre-notification*, administrators set the form of
address, the subject and the text. Without your own text, the app's default text
applies, in German either formal or informal. Your own text is sent exactly as
you write it. The app fills in these placeholders:

| Placeholder | Replaced by |
|---|---|
| `{name}`, `{vorname}` | the member's name and first name |
| `{verein}` | name of the club |
| `{positionen}` | the list of amounts with description and date; **required** |
| `{summe}` | total of all amounts |
| `{faelligkeit}` | earliest collection date |
| `{mandatsreferenz}`, `{glaeubiger_id}` | mandate reference and creditor ID; if the text leaves them out, the app adds them below the list |
| `{iban}` | the masked IBAN |
| `{aenderungsfrist}` | the day by which changes should be reported: collection date minus the *change deadline* (default 5 days) |

A **contribution group** can have its own text: *Contribution groups → Edit → Own
pre-notification for this group*. If one email contains claims from groups with
different texts of their own, the general text applies.

**One email for several members with the same account** is a switch in the same
section, off by default. If IBAN, account holder and email address match, for
example in a family, one joint email is sent. It lists the amounts per member
with the respective mandate reference. The collection itself stays separate for
each claim.

Release and submission are two steps for the chosen date:

- **Step 1 of 2 – "Release & create file"** (*Freigeben & Datei erzeugen*):
  amounts, IBAN and account holder of the items are frozen and the
  **pain.008 file** is created. Each item gets its own end-to-end ID, which
  is never reused. Exceptions do not block the release: claims without a
  collectible mandate stay open and do not enter the run, all others go into
  the file despite an exception. A date in the past doesn't block anything
  either.
- **Step 2 of 2 – "File has been submitted to the bank"** (*Datei ist bei der
  Bank eingereicht*): with **"Download XML"** you get the file and upload it
  in online banking, then you confirm the submission. This is final: from
  then on the run can neither be discarded nor moved, and the mandates
  involved record the collection – the 36-month period and the type of
  collection (first or recurring) depend on it.

> **Before the first real collection**, test the file against your bank's
> validation tool. The exact format varies slightly by institution.

**Accounts outside the EEA:** For a direct debit from an account in a SEPA
country outside the European Economic Area (such as Switzerland or the United
Kingdom; the country code of the IBAN decides) banks require the **BIC** and
the full **postal address** of the payer. The app therefore asks for the BIC
when the mandate is saved (also in self-service and in the member import) and
writes the address into the file – street and house number, postal code and
city, and the country. The mandate has no address of its own for the account
holder: the file gets the address from the **member record**, even if the
account belongs to someone else. Like BIC and IBAN, it is frozen at release.
If the BIC or part of the address (including the country) is missing, the
preview of the date reports an exception with *Action required* – the release
dialog lists these exceptions first –, and so does a released run. Like all
exceptions it blocks nothing – the direct debit is still in the file, but the
bank will probably reject it; the confirmation before you mark the file as
submitted therefore states once more how many direct debits are affected.
Complete the data (the BIC in the mandate, the address in the member record),
then discard the run and release the date again: only the new file contains
them, the old one stays unchanged. Runs released before this version have no
frozen address; they report the exception as well. Nothing changes for
accounts within the EEA.

As long as the file has **not been submitted**, the run can still be changed:

- **"Discard run"** (*Lauf verwerfen*) (a reason is mandatory) dissolves it:
  the items remain as history, the claims are free again and go into a new
  run, the end-to-end IDs are never used again. If mandate data has changed
  since the release, the run points this out – discard it then and release
  the date again, the new file contains the current data. The run names
  items whose mandate has since been revoked, suspended or ended separately:
  the file would still collect from them. You then confirm "submitted" only
  after an extra prompt – for example if the file is already at the bank.
- **"Move date"** (*Termin verschieben*) only works to a later date (an
  earlier date would fall below the lead times); the file then carries the
  new date, identifier and end-to-end IDs stay. Download it again
  afterwards.

If the file is already at the bank, do **not** discard it but confirm the
submission: discarding changes nothing at the bank, and the freed claims
could otherwise be collected a second time. A collection that has already
been submitted you recall at the bank.

On request, the app puts a **copy of the file** in a Nextcloud folder – "XML
storage" (*XML-Ablage*) under Nextcloud settings → *Fees & SEPA*;
off by default because the file contains all IBANs in plain text. In the run
view, by contrast, the IBAN is always masked.

### 13.6 When the money has arrived

As soon as the batch credit is on your club's account, you import the bank
statement as usual (chapter 3.2). The credit then appears in the **"Bank
reconciliation"** (*Bankabgleich*) segment (13.10): the app suggests which
items of the run it covers, you judge the rows and **post** the transaction
in one step – the claims it contains are settled as paid in the process, so
with 80 members that is one posting (after checking) instead of eighty
clicks. Returned rows stay open: that money hasn't arrived.

A posting for a collection never arises by itself: the bank statement is the
truth, and only your posting turns it into the entry (bank in debit, the
revenue accounts in credit).

### 13.7 Returned direct debits

If a collection comes back (account not covered, mandate disputed), the app
detects this on the next **bank-statement import**: the returned direct
debit appears in the **"Bank reconciliation"** segment (*Bankabgleich*)
(13.10), matched to the item it belongs to, with the **reason in plain
words**. After the import, the import dialog reports how many possible
returned direct debits were detected; a watch-folder run notes it in the
log. **Import rules do not book a detected returned direct debit**, even if
its text matches a rule: the transaction stays unassigned for the bank
reconciliation, otherwise the returned claim would still count as paid.

Only your **judgment and posting** triggers what the row and the preview
announce: the claim becomes open again, the mandate is blocked depending on
the reason, and the member receives a payment request (table of consequences
in 13.10, dunning levels in 13.8). After a returned direct debit, a claim is
**not collected again by direct debit**.

The detection uses the structured details of the bank statement (CAMT:
end-to-end ID, mandate reference, return reason); for formats without these
details it reads the purpose text if need be, and is then occasionally wrong.
That is why none of it is automatic: you judge every row – **"Reject"**
(*Ablehnen*) or **"Not assignable"** (*Nicht zuordenbar*) – and a judgment
can be changed until posting. A return often only arrives **after** the
batch credit has already been posted – it is detected then too, and the
claim becomes open again.

### 13.8 Claims, dunning status and exceptions

In the **"Contributions" → Collection** tab, the **"Claims"** segment
(*Forderungen*) – next to "Timeline & runs" (*Zeitstrahl & Läufe*) – shows
all claims against members: description, type (either "contribution"
(*Beitrag*), "fee" (*Gebühr*) or "donation" (*Spende*)), due date, amount, **state**, **dunning
status** and possible **exceptions**. The general open items without a
member (invoices and the like) still appear under *Bookings → Open items*.
Everyone from auditor up may read it; marking as paid, deferring, waiving
and cancelling are for bookkeepers and administrators.

**The state** is derived and stated in plain words: *open*, "in collection"
(*im Einzug*) (in a released or submitted run, the date still lies ahead of
us), "collected" (*eingezogen*) (date passed, no return), "returned"
(*zurückgegeben*) (returned direct debit), "settled (paid)" (*erledigt
(bezahlt)*) or "settled (waived)" (*erledigt (erlassen)*) and "cancelled"
(*storniert*). A **deferred** claim additionally carries the badge "deferred
until …" (*gestundet bis …*). The list defaults to the **unsettled** claims
(open, in collection, returned); the filters "State" (*Zustand*),
"Exception" (*Störfall*), *Member* (part of a name) and "Due from/to"
(*Fällig von/bis*) narrow it down. **Details** unfolds a claim. **"By
member"** (*Je Mitglied*) summarizes the same selection per member – the
dunning levels go out bundled per member.

**The dunning status** shows the level reached – one of "payment request"
(*Zahlungsaufforderung*), "payment reminder" (*Zahlungserinnerung*),
"dunning notice" (*Mahnung*) and "escalated to the board" (*An Vorstand
eskaliert*) – plus when it was sent and when the **next level falls due**
(interval: "dunning interval" (*Mahnabstand*) in the administration
settings, preset to 14 days). A **deferral pauses** payment reminder,
dunning notice and escalation up to and including its last day; after that
the dunning clock continues from the last level reached. Direct-debit claims
get the payment request only after a returned direct debit or a revocation,
bank-transfer claims shortly before the due date.

**The emails** go out bundled per member – one email with one line per open
claim, only to members with an email address. Each item carries its own
**GiroCode** as an image attachment (EPC QR): the member's banking app scans it
and prefills payee, IBAN, amount and purpose, so every claim is paid
individually instead of as one lump sum. The payee is the *Collecting account*
(13.1) – if it has no IBAN on file, there are no codes. If the server lacks the
PHP gd extension, the email goes out without a GiroCode (the email text then
doesn't promise one), and the error is written to the Nextcloud log.

**Exceptions** have two severity levels, "action required"
(*Handlungsbedarf*) and "notice" (*Hinweis*), and name the cause in plain
words – such as "Pre-notification could not be sent in time" (*Vorabinfo
konnte nicht rechtzeitig verschickt werden*), "no collectable mandate" (*kein
einzugsfähiges Mandat*) or a returned direct debit. Nobody acknowledges
them; they disappear as soon as the cause is fixed. **"Open member record"**
(*Mitglieder-Akte öffnen*) jumps to the member's record. For a returned
direct debit the **reason is in plain words**; the bank's return code is
seen only by bookkeepers and administrators, not by an auditor.

**Waiver and cancellation are different** – the dialogs say so, too:

| | Waiver | Cancellation |
|---|---|---|
| Meaning | The claim **was justified**, we waive it | The claim **should never have existed** (duplicate, by mistake) |
| When | **any time**, even after submission | **only before submission** |
| Required | Reason | Reason |

If a claim is already in a **submitted** run, there is only the waiver (or
marking it *paid*); in a **released** run you first discard the run
(*Timeline & runs*), because the generated file would otherwise still
contain the claim. The app points out both at the relevant place.

**"Mark as paid"** (*Als bezahlt markieren*) records the time, your name and
an optional note – no posting arises from it, you assign the payment to the
bank transaction as usual. **"Defer"** (*Stunden*) requires the "until" date
and a reason; each claim has at most one running deferral, **"Lift
deferral"** (*Stundung aufheben*) ends it early. A deferral (and a paid mark)
does not stop a collection that is already in a file or at the bank – the
app warns you then. **"+ Single claim"** creates a manual claim (free
amount, own collection date, also without a mandate), the same input as in
the *Contribution groups* tab. You can pick **several members at once**: each
gets its own claim with the same details. With the type *Donation* you collect a
one-off donation, also from external donors (13.4).

**"Informed by the club"** (*Vom Verein informiert*) records on an open
direct-debit claim that the club has announced the collection itself, for example
by letter or circular with amount, date, mandate reference and creditor ID. The
app then no longer sends a pre-notification, and the exception about the missing
one disappears. From then on, amount and interval are locked as after an email.
The details show who recorded it and when.

### 13.9 Tasks and notices in the header

The button with the clipboard in the header (from bookkeeper up, as long as
the contributions module is in use) gathers everything that needs attention
regarding members, mandates and claims. The number on the button counts only
the **action required** (*Handlungsbedarf*); **notices** (*Hinweise*) appear
in the window but don't draw attention to themselves. There is no
acknowledging: a task disappears by itself as soon as its cause is fixed.
**"To the record"** (*Zur Akte*) or **"To collection"** (*Zum Einzug*) take
you to where you fix it.

| Task | Severity | How it disappears |
|---|---|---|
| Direct debit wanted, but **no mandate** created yet | Action required | Create and activate a mandate, or switch the assignment to bank transfer (*Change fee* → payment method, 13.4) |
| **Paper mandate in draft**, signature missing | Action required | Enter the signature date and activate the mandate |
| Electronic mandate: link expired (notice as long as it is still valid) | Action required / notice | Send the link again or switch to paper |
| **Mandate blocked**, clarification pending – for a block after a returned direct debit with the reason in plain words | Action required | Resolve the case, unblock the mandate (note mandatory) |
| **Mandate lapsed**, but the assignment still requires direct debit | Action required | Obtain a new mandate or switch to bank transfer (*Change fee* → payment method, 13.4) |
| Mandate **without proof** (only active paper mandates; can be switched off with "Notify about mandates without proof" (*Auf Mandate ohne Nachweis hinweisen*) in the administration settings) | Notice | Upload the signed document in the mandate |
| Mandate **expires in N days** (N: "Expiry warning (days before expiry)" (*Ablauf-Vorwarnung (Tage vor Verfall)*) in the administration settings, preset to 180) | Notice | A submitted collection restarts the 36-month period |
| **Left**, but claims still open – the mandate stays active | Notice | Settle or waive the claims; the mandate then ends by itself |
| Returned direct debit **without re-collection** (one line with count and total) | Notice; **action required** as soon as a cause is urgent (account not usable, objection, deceased, technical, unknown – only *insufficient funds* (*Deckung fehlt*) stays a notice) | Claim paid or waived |
| Claims open **after revocation** of the mandate (one line) | Notice | Claim paid or waived; a new mandate takes them back into the collection |
| **Bank-transfer claims overdue** (one line) | Notice | Assign the payment or settle the claim |
| **Proof for a reduced contribution** submitted or reduction requested (13.4) | Action required | Confirm or reject it in the record |
| Reduction expired, but the contribution could **not be switched automatically** | Action required | Change the contribution group by hand |
| Pre-notification not sent in time, release due, submission overdue, dunning level escalated to the board, next run, member due for anonymization | depending on the case | see 13.5, 13.8 and 13.13 (member due for anonymization: a notice, never on its own) |

For a member whose mandate is in draft, blocked or lapsed, only the more
precise task is in the list instead of the general "no collectable mandate"
(*kein einzugsfähiges Mandat*) – the same problem doesn't appear twice.

Two notices arise from an **event** rather than a state: "Name: Nextcloud
account was deleted, the email address was taken over – please check"
(*Name: Nextcloud-Konto wurde gelöscht, die Mailadresse wurde übernommen – bitte
prüfen*) and "N members taken over — check names/email addresses" (*N Mitglieder
übernommen — Namen/Mailadressen prüfen*) (after the switch to member
management). These too don't have to be clicked away: they disappear after
**30 days**, earlier as soon as the member has a Nextcloud account again or
no longer exists (deleted or anonymized).

### 13.10 Bank reconciliation: reviewing and posting suggestions

**The bank statement is the truth.** A posting for a collection arises only
once the bank has booked the money – and even then not by itself: in the
**"Contributions" → Collection** tab, the **"Bank reconciliation"**
(*Bankabgleich*) segment shows which suggestions have arisen from the
bank-statement import and are waiting for your judgment. Everyone from
auditor up may read it; judging and posting are for bookkeepers and
administrators.

Two views, each with the number of waiting transactions:

- **Collections and returns** (*Einzüge und Rückgaben*): the batch credit of
  one of your own collections and returned direct debits.
- **Incoming payments** (*Zahlungseingänge*): credits without SEPA reference
  (an ordinary transfer) whose amount matches an open claim.

**Collection credit and returned direct debit.** Each transaction carries
amount, type and state at the top (*awaiting judgment* (*wartet auf Urteil*),
*ready to post* (*bereit zum Verbuchen*), *judged without assignment* (*ohne
Zuordnung beurteilt*)) as well as the progress, for a batch credit e.g.
**"4 of 12 judged"** (*4 von 12 beurteilt*). **"Review rows"** (*Zeilen
prüfen*) unfolds the rows: per row, what the bank reports (amount,
end-to-end ID, mandate reference), and the **suggestions** – all matching
items with member, claim, amount and collection date, plus the **reason in
plain words**:

| Reason | Means |
|---|---|
| Same end-to-end ID (*Gleiche End-to-End-ID*) | The ID the app wrote into the file comes back from the bank: the surest match. |
| Same mandate reference and same amount (*Gleiche Mandatsreferenz und gleicher Betrag*) | No match via the ID, but mandate and amount fit. If there are several items of this mandate with the same amount, all are offered for selection. |
| Same amount and same payer IBAN (*Gleicher Betrag und gleiche Zahler-IBAN*) | Only for a returned direct debit, only without references: the weakest match, the app tells you to check carefully. |

There is no figure like "92 % sure" (*92 % sicher*). Where several items
match, **none is preselected** – you choose. Per row you have three options:
**Assign** or **Confirm** (*Bestätigen*) (when there is exactly one
suggestion), **Reject** (*Ablehnen*) (the suggestion is wrong) or **Not
assignable** (*Nicht zuordenbar*) (there is no matching item). A judgment can
be changed again with **"Change judgment"** (*Urteil ändern*) as long as the
transaction isn't posted. An item belongs to at most **one** row: once a row
has it, the others no longer offer it.

For a batch credit, **"Confirm unambiguous suggestions"** (*Eindeutige
Vorschläge bestätigen*) saves the clicks: the button confirms all rows that
have exactly one match via end-to-end ID or mandate reference. Ambiguous
ones and the weakest match are left to you, and nothing is posted yet.

**Posting** only works once **all** rows are judged and at least one is
assigned to an item – the note beside the button says how many are still
missing. **"Post…"** (*Verbuchen…*) opens the **posting preview** (*Vorschau
der Buchung*):

- **Batch credit:** the bank in debit, the revenue in credit, **grouped by
  revenue account** ("4000 Membership fees · 80 items" (*4000
  Mitgliedsbeiträge · 80 Posten*)). The claims contained are settled as paid
  and linked to the posting. The revenue account comes from the claim,
  otherwise the **default revenue account** (*Standard-Erlöskonto*) applies,
  for donations the separate *default revenue account for donations*
  (Nextcloud settings → Vereinsbuchhaltung → Fees & SEPA).
- **Returned direct debit:** two counter-account lines in debit – the
  **revenue back** (*Erlös zurück*) to the claim's revenue account and the
  **bank fee** (*Bankgebühr*) to the "account for returned-debit fees"
  (*Konto für Rücklastschriftgebühren*), set in the same place – and the
  bank in credit.

**The posting date is the date of the bank transaction**, not of the
original collection. If the transaction falls in a **closed fiscal year**,
the preview says so before you click, and the button stays off; an
administrator can reopen the fiscal year in the Nextcloud settings
(Vereinsbuchhaltung → Fiscal year). The same applies to a total that doesn't
add up: if you have rejected rows, the rest doesn't cover the transaction –
the preview names the difference, and you then post the transaction by hand
under *Bookings → To assign*. A transaction that has already been posted
cannot be posted again.

**Returned direct debit: reason and consequences.** The **reason is stated in
plain words** ("Returned for lack of funds" (*Mangels Kontodeckung
zurückgegeben*), "Account not usable" (*Konto nicht nutzbar*), "Disputed by
the payer or without a valid mandate" (*Vom Zahlungspflichtigen
widersprochen oder ohne gültiges Mandat*) …); the **bank's ISO code** is
seen only by bookkeepers and administrators. Already at the row, and once
more in the preview, it says what happens **automatically** on posting, so
you aren't surprised:

| Reason | Mandate | Payment request | Fee |
|---|---|---|---|
| Insufficient funds | stays | immediately by email | fee claim if passing the fee on is switched on |
| Account not usable | is blocked | immediately by email | fee claim if passing the fee on is switched on |
| Objection, no mandate | is blocked | immediately by email | – |
| Payer deceased | is blocked | none | – |
| Technical error, unknown | stays | none | – |

In every case the claim becomes open again and is **not collected again by
direct debit**. If the mandate is already blocked or lapsed, it stays as it
is. The payment request only goes to members with an email address.

**Incoming payments.** Each suggestion reads "this credit matches claim X"
(*diese Gutschrift passt auf Forderung X*) with a reason (amount matches; if
the name is also in the payment text, the app says so) and the posting that
would arise: **bank to revenue account** (*Bank an Erlöskonto*). **"Confirm
and post"** (*Bestätigen und verbuchen*) posts the transaction to the claim's
revenue account and closes the claim as paid. **"Reject"** remembers that
this credit doesn't belong to this claim – the suggestion doesn't come back;
you then post the transaction by hand under *Bookings → To assign*. Both ask
for confirmation first. If the claim has no revenue account and no default
revenue account is set, the suggestion can only be confirmed once an
administrator sets one.

### 13.11 "My contribution": the area for members

Members don't have to bother the board for their own details: under **"My
area"** (*Mein Bereich*; "My contribution" in older versions) – a tab of its own in the app – they maintain
their contact details, change their fee and manage their direct-debit mandate
themselves. **No bookkeeping role** is needed for that, there is no application,
and every change takes effect at once; the only brake is a preview before
saving.

**Switching it on.** Two things have to come together:

1. An administrator switches on **"Enable the "My contribution"
   self-service"** under *Nextcloud settings → Vereinsbuchhaltung → Fees &
   SEPA → Contributions module*. It is off by default.
2. The member is linked to their Nextcloud account in the record (13.2) – after
   your confirmation, never on its own – and has confirmed the link via the
   link in their email.

Optionally, right below it: **"Members may switch their payment method to bank
transfer themselves under 'My contribution'"** (off by default). Only with this
additional toggle do members see the switch *Transfer it myself from now on
instead of direct debit* under *My contribution*; without it the payment method
stays with the board (13.4).

Whoever meets both sees "My area" with the **Contribution** sub-tab, even without any role in the app. If
the same person also has a role (say, the treasurer who is a member too), the
tab sits next to the others. A member only ever sees **their own** details there,
never those of other members; the record's internal note stays invisible to the
member.

If **expense reimbursement** (4.6) is switched on too, "My area" has a second
sub-tab **Expenses**. People who may submit invoices for payment (4.7) find the
sub-tab **Invoices** there. If only one of the features is on, the tab shows its
content without a sub-tab bar.

| Area | The member can | The member cannot |
|---|---|---|
| **My master data** (*Meine Stammdaten*) | change name, email, phone and address (**"Edit"**; the country is chosen from the country list). If the email address changes, the previous address also gets an email about it for safety | change member number or join and leave dates – those stay with the board |
| **My contribution** (*Mein Beitrag*) | raise the monthly fee or lower it down to the minimum, change the interval (only the allowed ones). The **"Preview"** (*Vorschau*) states "takes effect from … · first collection on … · amount …"; only then can they save. If the additional toggle is set (above), also: **switch the payment method from direct debit to bank transfer** (*Transfer it myself from now on instead of direct debit*) – the mandate stays in place and is simply no longer used; the member transfers open and future fees themselves. With a reduced contribution: **upload the proof**, otherwise **request a reduction** (13.4) | change the contribution group, pause the contribution, declare leaving, change their own minimum or see its reason; switch the payment method back to direct debit – the board does that via *Change fee* (13.4) |
| **My SEPA direct-debit mandate** (*Mein SEPA-Lastschriftmandat*) | record a mandate and grant it electronically (**"Mandat jetzt erteilen"**), confirm (**"Jetzt bestätigen"**) or discard an electronic draft you created, **change the bank details**, **change the account holder**, **revoke** the mandate | activate or suspend a mandate – that stays with the board |

If the member has recurring donations (13.4), the area shows them with amount,
interval and duration. Only the club can change them.

The IBAN is always shown to the member masked. **Changing the bank details**
involves the same distinction as in the record (13.2): if only the IBAN changed
(same account, same person), the mandate stays; if the account holder changes, a
new mandate is granted electronically and the old one ends as "replaced".

**The lock window.** Amount and interval no longer change once the
pre-notification (13.5) has been sent for a period – the member was told an
amount. A change that therefore could only take effect later is rejected by the
app with an explanation – the message states the date from which it would be
possible – instead of being silently postponed; the board can make it in the
record (13.4) – for periods already announced, nothing changes anyway.
What counts is the latest pre-notification sent, even if an earlier claim never
got one (because it was already paid or free of charge). An assignment that only
starts in the future is not locked: its change applies from its start.

**Changing the interval without a gap.** A change of interval must not leave any
time without a contribution. Once the contribution has been calculated for a
period, the change is only possible if the next period of the new interval
follows directly. Someone who wants to switch from monthly to yearly in February
therefore gets a rejection naming both dates: otherwise March to December would
remain without a contribution. Switching to a shorter interval always works,
switching to a longer one at the latest at the end of the contribution year.
This applies to members and to the administration alike.
The **payment method** has none either: if a member switches to bank transfer
after the pre-notification, the announced collection is dropped, the claim stays
open, and the next daily run sends the payment request with GiroCode (13.8). If
the claim is already in a released run, that collection still goes ahead.
The **IBAN** has no lock window: the pre-notification doesn't name it, or only
masked (placeholder `{iban}`), and
the run only freezes it at release – so it can be changed until then.

**Revocation.** The dialog shows the same things as in the record: the
revocation is final, the still-open total is named (the member gets a payment
request for it), and the first choice offered is "I only have a new account →
change IBAN". For a **suspended** mandate the IBAN can't be changed; the dialog
then refers the member to the club. After revoking a suspended mandate the
member cannot grant a new one either – only the club lifts the block. A **draft** can be discarded by the member
but not corrected (13.2).

**Receipt and trail.** The app confirms every change to the member by email:
what changed, from when, and which collection is the first one affected – also
when the board changes the fee (13.4; the email then names it as the
originator). Saving the contact details unchanged sends no email; contact
changes and activation links are limited per hour (20 and 5). The
email is the copy; the area has no event list of its own. In addition, an entry
appears in the member's Nextcloud **Activity** (Nextcloud only sends an email for
it on revocation, unless the member turned that off in their personal
settings). A mandate's history (13.2) shows the route of every change:
*Member* (via "My contribution"), *Club* (via the record, also on one's own) or
*System* (automatic) – for a person wearing both hats, the route counts, not the
person.

Members without a Nextcloud account can't reach "My contribution"; for them the
the board maintains the details in the record (13.2) and under *Contribution
groups* (13.4).

### 13.12 Contribution confirmation

An **informal confirmation** of the contributions paid in a contribution year –
for instance for a member's own records. It is a **print-ready page** (Ctrl+P or
⌘P, also to save as PDF), not a stored document: it is generated afresh from the
current state every time it is opened. **It is not an official donation receipt
under § 10b EStG** and has no tax effect – the page says so explicitly.

**Where.** The member opens it themselves under *My contribution → My
contribution confirmation* (*Meine Beitragsbestätigung*, 13.11): choose the
**contribution year**, **"Open"** (*Öffnen*). The board opens it in the
record (13.2) in the **"Contribution confirmation"** (*Beitragsbestätigung*)
section – the way for members without a Nextcloud account. Next to
**"Open"**, **"PDF"** downloads the same confirmation as a PDF file, for
instance to forward it by mail. There is no bulk run
for all members, no sending from the app and no link without signing in. The
choice offers the years with at least one paid contribution and the current one.

**What it contains.** The member's name, address and member number, below it for
each **paid contribution claim** the due period, the description and the
amount, finally the **total**. The following applies:

- **Contribution year, not fiscal year.** The contribution year begins in the
  month an administrator sets under *Contribution year and collection cycle*
  (13.1) – independent of the bookkeeping's fiscal year.
- **By due period, not by payment date.** A contribution for a period of the old
  year that is only paid in the new year counts towards the old year.
- **Paid contributions only.** Fees (such as passed-on return fees), cancelled
  and waived claims never count.

If the member's address is missing, a notice on the screen ("Adresse jetzt
hinterlegen" – "enter the address now") points it out; it doesn't appear in the
printout.

#### Donation receipts for fees and donations

If the club is tax-privileged, the app can issue the **official receipt for
monetary donations/membership fees** (*Bestätigung über
Geldzuwendungen/Mitgliedsbeiträge*) under § 10b EStG – following the binding
templates of the German Federal Ministry of Finance (letter of 07.11.2013): as a
**collective receipt** per donor and **calendar year**, or as a **single
receipt** for one monetary donation. It confirms membership fees and **monetary
donations** from members as well as from external donors (such as sponsors);
donations in kind are not covered. The receipt itself is always in German. *Not tax advice:* if in doubt, ask your tax
office or tax advisor whether your membership fees are deductible and who signs.

**Turning it on.** *Nextcloud settings → Vereinsbuchhaltung → Donation receipts*
(*Zuwendungsbestätigungen*, a section of its own among the modules,
administrators only). The switch **"Issue donation receipts"** takes effect
immediately; then the other details appear, which "Save" applies:

- the **basis of the tax privilege**: *exemption notice* (or annex to the
  corporation tax assessment, with the **assessment period**) or *assessment
  under § 60a AO*; plus **tax office**, **tax number** (if empty, the one from
  *Club → Club details*) and **date of the notice**;
- the **privileged purposes** as worded in the notice;
- **place** and **who signs** (name and role below the signature line) – or the
  **automated procedure** without a signature, if it has been notified to the
  tax office (R 10b.1 (4) EStR);
- the confirmation that the club does **not promote purposes for which
  membership fees are not deductible** – sports, cultural leisure activities,
  local heritage, leisure purposes (§ 10b (1) sentence 8 EStG). With this tick,
  members' collective receipts include their fees as well. Without it, the app
  only confirms donations and prints the template's sentence that the amount is
  not a non-deductible membership fee;
- the **donation accounts**: income accounts on which monetary donations are
  booked (such as *4100 Donations*);
- the **storage folder** (default *Vereinsbuchhaltung/Zuwendungsbestätigungen*,
  one subfolder per year; without a receipt storage user, inside the app).

The club's name and address come from *Club → Club details* (2.5); that card is
visible even when the invoice module is off. If anything is
missing, the record names it instead of issuing. If the notice is older than
**5 years** (exemption) or **3 years** (§ 60a AO), the app doesn't issue either –
the tax office does not accept such receipts (§ 63 (5) AO).

**Assigning donors.** Under *Bookings* → **"Donations"** (only visible while
the feature is on; bookkeepers and administrators) you see, per year, every
booking with a credit on a donation account – what counts is the share on the
donation accounts, so for a split booking only that part. For each donation you
choose the **donor**: a member, or a recipient from the invoices as an
**external donor** (**"New external donor"** creates one with an address). The
tick **"Waiver of expense reimbursement"** marks a donation made by waiving
reimbursement. Amount and date always come from the booking; if it changes, the
new state applies. Once a donation is confirmed, its donor can only be changed
after voiding the receipt; a recipient recorded as a donor cannot be deleted.

**Donations collected by direct debit** (13.4, 13.8) appear here by themselves as
soon as the collection is posted in the bank reconciliation, one row per
donation. The donor is already set, whether member or external donor. What
counts is the claim's type *Donation*, not the account. If the direct
debit is returned, the donation no longer counts. A donation that you only mark
as paid by hand has no booking and is therefore not confirmed.

**Single receipt.** **"Issue single receipt"** immediately issues the receipt
for one donation following the single template (at the earliest from the day it
was credited) – without an annex, with the amount, the date of the donation and
the waiver statement. That donation is then left out of the year's collective
receipt.

**Issuing.** In the record (13.2), the **"Donation receipt"** section lists every
completed calendar year with contributions (fees and assigned donations) and
their total; under *Bookings → Donations* the selected completed year lists all
donors, including external ones. **"Issue"** creates the collective receipt with
a sequential number (*ZB-2026-0001*) and stores the PDF
as the **duplicate** (§ 50 (7) EStDV, to be kept for ten years). The current year
can only be confirmed after it has ended. Page 1 is the receipt with the amount
in figures and words, followed by the **annex** listing every single payment
(date, waiver of reimbursement, type – *Geldzuwendung* or *Mitgliedsbeitrag* –,
amount) and the total. There is one valid collective receipt per donor and year;
donations confirmed individually are left out of it. Members
download it under *My contribution* (13.11); members without a Nextcloud
account get the PDF from the record.

**Which payments.** Unlike the informal confirmation, the **payment date**
counts, not the due period: the date of the posting that settled the
contribution, or without a posting the day it was marked as paid. Fees,
cancelled and waived claims never count.

**Correcting.** An issued receipt no longer changes. If it is wrong – or a
confirmed payment changed later (for instance through a returned direct debit;
the record then marks it as *outdated*) – it is **voided** with a reason; the PDF
stays as the duplicate. A new one can then be issued for that year (or that
donation). A receipt is also *outdated* when the amount or waiver of a confirmed
donation has changed. Issuing and
voiding are recorded in the change log.

**The informal contribution confirmation is not offered** while donation receipts
are turned on and include the fees: the official template confirms that no
further confirmations or contribution receipts are issued for the fees. If
membership fees are not deductible, it stays.

### 13.13 Data protection: data overview and anonymization

The module stores names, contact details and bank details. Two tools help meet
the obligations of the GDPR – both in the record (13.2), both for bookkeepers
and administrators.

**Data overview (information under Art. 15 GDPR).** A print-ready page with
everything stored about a member: master data including custom fields, SEPA direct-debit mandates (IBAN
masked) including returned debits, claims, contribution assignments and a list of the stored documents. In the
record: section **"Data overview (Art. 15 GDPR)"** (*Datenübersicht (Art. 15
DSGVO)*) → **"Open data overview"** (*Datenübersicht öffnen*); the member
themselves finds it under *My contribution → My data* (*Meine Daten*, 13.11).
Like the contribution confirmation, it is generated afresh on every opening and
isn't stored. The module offers no **structured export** under Art. 20.

**Anonymization (Art. 17 GDPR).** Whatever is an accounting record, the books
may not delete – commercial law requires that. Instead of deleting, the app
therefore blacks out the person and leaves the figures:

- **When.** A member is **due for anonymization** ten years after the end of the
  calendar year of their last related posting (paid claim, paid-out expense,
  posted returned debit, donation): a posting in 2026 makes them due from
  1 January 2037. A donation receipt counts with the day it was issued.
  Donations and receipts in the name of the invoice recipient created from the
  member count as well. The period is
  fixed and not a setting. In addition the member must have **left** and may have
  **no live mandate** any more (draft, active or suspended). Without any posting
  no period runs.
- **Who decides.** The app proposes: the task list (13.9) shows "… due for
  anonymization". A bookkeeper or administrator confirms **member by member**
  with **"Jetzt anonymisieren"** (*Anonymize now*) – after a clear confirmation
  prompt, because it can't be undone. Nothing happens automatically. The
  **"Anonymization (Art. 17 GDPR)"** section of the record states whether and
  from when the member is due.
- **What is blacked out.** The member's name, date of birth, contact details, internal note and custom fields;
  IBAN, BIC and account holder of all their mandates, also in the frozen
  collection items of the runs (there together with the frozen address for
  accounts outside the EEA); IP address and browser of the electronic
  consent; the mandate's uploaded proof file, as far as it can be removed; the documents in the record (deleted); the
  free text of the history – reasons for suspension, deferral, waiver and
  cancellation, the reason for an individual minimum, representation notes and
  the free text of a returned debit. The claims' debtor then reads "Anonymisiertes
  Mitglied" ("anonymized member"). An invoice recipient created from the member
  is blacked out as well (name, address, email, note); it disappears from the
  recipient selection and can no longer be edited, while the customer number
  and the invoices stay. The donation receipts of both are deleted together with
  their PDFs.
- **What stays.** Amounts, dates, states, return codes and mandate references –
  what the books document. The record is read-only afterwards and carries the
  anonymization note.

A deleted Nextcloud account doesn't trigger the anonymization, and the
anonymization doesn't dissolve the account link: the two are independent (when
an account is deleted, the member stays, the email address is taken over and a
task asks for a check, 13.9). Once the member is anonymized, the record stays
empty: the linked account has **no self-service** any more, so it cannot write
contact data back either, and deleting the account takes over no email address.

**Encrypted bank details.** The IBANs of members and payers – on mandates, in
collection items and in bank transactions – and the search values of the
assignment rules are stored encrypted in the database (AES-256-GCM). A database dump or backup that falls into the
wrong hands without the Nextcloud configuration doesn't reveal them. Nothing
changes in the app: whoever may see an IBAN sees it as before. The key is
derived from the `secret` in Nextcloud's `config.php`. Two things follow from
that: whoever controls the server itself can still read the IBANs – encryption
is no substitute for securing the server. And a database backup is only complete with
the matching `config.php` (12.3) – the app's own backup (*Backup and
migration*, 12.3), by contrast, holds the IBANs under its own password and
does not need `config.php`. The club's own IBANs (money accounts,
creditor IBAN) stay unencrypted; they are printed on every mandate form anyway.

---

## 14. Appendix: roles, account types, keyboard shortcuts, glossary

### 14.1 Roles and permissions

| Role | Read | Post/receipts | Operate members, mandates, fees, collection (13.2–13.10) | Fees module settings (13.1), permissions, year-end closing, reset |
|---|:---:|:---:|:---:|:---:|
| Auditor | ✓ | – | – | – |
| Bookkeeper | ✓ | ✓ | ✓ | – |
| Administrator | ✓ | ✓ | ✓ | ✓ |
| Nextcloud admin | ✓ | ✓ | ✓ | ✓ (always) |

The **interface for booking proposals from other apps** (4.1,
`docs/api/proposals.md`) follows these roles as well: the auditor reads
proposals, the account list and the cost centres, the bookkeeper delivers, withdraws, books and
dismisses them.

Within the **fees module** the boundaries are finer. The "Read" column applies
there to the **collection** only; what goes beyond it is listed here:

| In the fees module | Auditor | Bookkeeper | Administrator |
|---|:---:|:---:|:---:|
| View the collection: timeline, runs, claims, bank reconciliation (IBAN masked) | ✓ | ✓ | ✓ |
| View and edit members, mandates, contribution groups and assignments including documents and statistics (the "Members", "Contribution groups" and "Statistics" tabs) | – | ✓ | ✓ |
| Release, submit, discard, reschedule, edit claims, judge and post in the bank reconciliation, anonymize | – | ✓ | ✓ |
| Change collection days in the schedule (rescheduling) | – | ✓ | ✓ |
| Tasks in the header (13.9) | – | ✓ | ✓ |
| Warning window and pre-notification lead time, all settings (13.1), defining custom fields (13.2), mandate legal text | – | – | ✓ |
| "My contribution" (13.11) | independent of the role: the account link and the administration's toggle decide | | |

### 14.2 Account types and what they mean

| Type | Meaning | Nature | Cumulative? |
|---|---|---|---|
| Income | earnings (membership fees, donations) | credit | no (year-specific) |
| Expenses | expenditures (rent, insurance) | debit | no (year-specific) |
| Fixed/current asset | assets (other than bank/cash) | debit | no |
| Liability | debts | credit | no |
| Equity | equity / reserves | credit | – |
| Bank account (flag) | cash account (checking, savings, cash box) | debit | **yes** (account balance) |

"Cumulative" means: the account carries its balance across the year
boundary and shows the real account balance, not just the year's movement.
This only applies to cash accounts (bank flag).

### 14.3 Keyboard shortcuts (desktop)

- **N** – create a new posting
- **/** – focus search (the account-tree search in the Accounts tab,
  otherwise the posting search)
- **Esc** – closes the topmost open dialog, even from within an input field

### 14.4 Glossary

- **Debit / credit** – the two sides of a posting ("where to" / "where
  from").
- **Counter-account** – the account a bank transaction is assigned to (the
  "other side" next to the bank account).
- **Fiscal year / period** – the named accounting period with a from and to
  date, to which all reports refer. The default is the calendar year, but
  October–September, the school year or a semester work too (chapter 8.1). In
  the header the selection field is called "Period".
- **Posting number** – a continuous number per posting, restarting at 1
  every calendar year. Important for the gap check. As long as a year is
  still open, the numbers are provisional: if a posting is deleted, the
  following numbers automatically shift down so no gap remains. With the
  year-end closing they become final and no longer change.
- **Opening balance** – the starting balance of an account (e.g. the
  account balance as of 01/01).
- **Funds** – the balances of all cash accounts added up, the figure at the
  top right of the header. Individual accounts can be excluded from it
  (chapter 2.2); this has no effect on the cash report, the assets overview
  or the trial balance.
- **Reporting group** – a grouping (department, project), reported separately.
- **Finalization** – a closed, immutable fiscal year.
- **Short fiscal year** – a shortened fiscal year that arises when switching
  from one fiscal year to another (chapter 8.1).
- **Snapshot (plan snapshot)** – a frozen state of the financial plan at a
  point in time (e.g. "resolved at the general assembly").
- **Log (audit log)** – chronicle of all changes; individual entries cannot be changed or deleted.
- **Open item** – a receivable not yet paid (e.g. a fee, an invoice) with a
  due date; not a posting, but a memo list until payment.
- **Reserve** – club funds set aside (free, earmarked, or for replacement),
  kept as a flagged equity account.
- **CSV-CAMT / CAMT.053 / MT940** – the three formats banks offer a
  statement for download in. CAMT.053 (an XML file) is the most explicit
  and therefore the best choice; CSV is the most common, but every bank
  names its columns differently. See chapter 3.2.
- **Watch folder** – a Nextcloud folder from which the app reads in
  deposited bank statements on its own (chapter 3.3). It doesn't fetch
  anything from the bank; downloading remains manual work.
- **Pending transaction** – a payment shown by the bank but not yet posted
  for good. The app skips such transactions because the amount or text can
  still change before the final posting.
- **Split posting** – a posting whose amount is spread across several
  counter-accounts: a transfer covering a fee *and* a donation, an invoice
  split across two projects. Debit and credit stay equal in total, only one
  side has several rows (chapters 4.1 and 4.2).
- **Inactive account** – an account removed from all selection lists, whose
  posted amounts and history remain unchanged. The way to deal with
  accounts no longer needed but that can't be deleted because of existing
  postings (chapter 2.2).
- **Member** – a person or organization in the fees module's member list,
  also without a Nextcloud account (chapter 13.2).
- **Mandate** – a member's direct-debit authorization with IBAN, account holder
  and signature (paper or electronic); states *draft*, *active*, *suspended*,
  *ended*. Revoked, not deleted (chapter 13.2).
- **Mandate reference** – the identifier of a mandate (e.g. `M-17`) that appears
  on the payer's bank statement (chapter 13.2).
- **Contribution group / assignment** – the group carries the rules (minimum,
  allowed intervals), the assignment links a member to it: monthly fee,
  interval, payment method, validity (chapter 13.4).
- **Contribution year** – the frame of the contribution periods; begins in a
  configurable month and is independent of the fiscal year (chapter 13.1).
- **Interval** – the distance between two collections in months (1, 2, 3, 4, 6
  or 12; chapter 13.4).
- **Claim** – a contribution or fee a member owes; technically an open item with
  a member. The app derives its state (open, in collection, collected, returned,
  settled, cancelled) (chapter 13.8).
- **Pre-notification** – the email with which the app announces the collection;
  from its dispatch the period's amount is locked (chapter 13.5).
- **Run** – the collection for one date: items frozen at release together with
  the pain.008 file (chapter 13.5).
- **Returned debit** – a direct debit returned by the bank with a return reason;
  the app recognizes it in the statement and posts it after your judgement
  (chapters 13.7, 13.10).
- **GiroCode** – a QR code (EPC QR) in the attachment of the dunning emails that
  the banking app scans to prefill the transfer (chapter 13.8).
- **Anonymization** – blacking out a member's personal details after the
  retention period; amounts and dates stay (chapter 13.13).

---

## 15. Writing invoices (optional)

With the invoice module the association issues invoices in its own name – for hall rental, course fees, sponsoring or an anniversary booklet. Every finalized invoice is an **open item** in the app and is assigned to its payment automatically when the bank statement is imported. The module is optional and appears as the **Invoices** tab once it is turned on.

> **What it is not:** Membership fees stay in the membership module (chapter 13). A genuine membership fee is not a supply for consideration in VAT terms; an "invoice" for it is usually not needed.

### 15.1 Turning it on and the association's details

*Nextcloud settings → Vereinsbuchhaltung → Invoices* (administrators only):

1. **Turn on the invoice module.** The switch takes effect immediately; only then do the other cards of the section appear. The rarely changed switches **Use a structured payment reference** and **Create the e-invoice when finalizing** sit collapsed under *Advanced* (*Erweitert*) in the same card; the line next to it says which of them are on.
2. Enter the **details of the association** – they are at the top in the *Club* section (*Club details* card), because donation receipts need them too. Section 14 (4) UStG requires the name and address and the **tax number** (from the tax office) or the VAT ID. Register, board, phone and email additionally appear in the footer of the invoice. You maintain the name of the association further up under "Club". If it is too long for invoices or should read differently there, enter a **name on invoices**; it then appears in the letterhead, the sender line, the footer, the e-invoice and the invoice emails. The **account holder** (at most 70 characters, the limit of the GiroCode) appears in the payment block and the GiroCode; if empty, the name on invoices is used.
3. **Tax and payment:** Most small associations are **small businesses** (section 19 UStG) and do not show value added tax; the invoice then carries the required notice. Whether this applies to your association is determined by the tax office or your tax adviser. The app picks the **account for payment details and GiroCode** itself: the SEPA direct debit account, otherwise the only cash account with an IBAN. You only need to choose it if several cash accounts have an IBAN; if the IBAN is missing, the checklist hint leads straight to the account. If your association has several cash accounts with an IBAN (say one for the adults and one for the youth section), you can choose the account **per invoice** where needed: in the invoice editor under *More details* → **Bank account for payment**. Without a choice the default account set here applies; the selection only appears once two cash accounts have an IBAN. The **BIC** from the settings belongs to the default account and is therefore only printed for it – for another account it is left out (the IBAN is sufficient for SEPA transfers). Invoices from a batch or from a plan for recurring invoices are always created with the default account. If an account is deactivated later, invoices already written keep stating it; it can no longer be chosen anew. Also set the **payment term** in days and what it counts from: the **invoice date** or the **service date** (the end of a service period). Counting from the service date, negative days are possible too, e.g. −3 for "three days before the performance"; with a period they count from its start. The editor then fills in the due date itself and adjusts it when you change the invoice or service date – until you overwrite it by hand. It is never before the invoice date. You can also set default texts here if you like. A custom **tax note** and the **BIC** are in this card under *Advanced*; if either is filled in, that area is open.
4. **Invoice numbers:** The default is `RE-{JJJJ}-{NNNN}` (e.g. `RE-2026-0042`), restarting at 1 every year; credit notes are counted separately (`ST-…`). `{MM}` adds the month of the invoice date, e.g. `RE-{JJJJ}{MM}-{NNNN}` for `RE-202611-0001`; the counter can then also restart at 1 every month. Numbers are consecutive and unique – change the pattern only before you write the first invoice. With the switch **Assign invoice number by service date**, year and month of the number follow the service date instead of the invoice date (for a service period, its start): a performance in January 2027 that you already invoice in November 2026 then gets `RE-2027-0001`, and an invoice for 2026 after that again gets the next number of 2026. Each year (each month) keeps its own counter for this; the invoice date remains the day you issue the invoice. Credit notes always follow their own date. Even without the switch, an invoice dated in the old year can still be finalised after the turn of the year – it continues that year's numbers. Only for years that were already over before the update to this version is no counter reading known any more; the app rejects a date there.

As long as mandatory details are missing, no invoice can be finalized; the app tells you what is missing.

### 15.2 Recipients

When writing an invoice you choose the recipient from the recipients already created or from the **members** (the address comes from the member record); **New** creates a recipient, optionally with an email address for sending and – for authorities – the **Leitweg ID**. The address is copied into the invoice when it is finalized: later changes to the recipient never change a finished invoice.

**Changing or completing recipients:** the **Recipients** filter in the *Invoices* tab shows all recipients with address, email address and customer number. There you can search, create new ones, change them with the pencil or delete them. A recipient that is still used in a draft or a plan, or is entered as a donor, cannot be deleted. In the invoice editor the pencil next to the *Recipient* field opens the same details.

**Members who have moved:** the address from the member record is only copied the first time, so that a different billing address is kept. If the record later contains a different, complete address, the invoice editor points this out; **Adopt address** enters it for the recipient.

### 15.3 Writing an invoice

**Invoices → New invoice.** The draft saves itself shortly after every change. In the invoice list, clicking a column heading sorts the table; a second click reverses the order.

- **Invoice details:** invoice date, payment term and the **time of service** – a date or a period; either is mandatory.
- **Line items:** description, quantity, unit, unit price, optionally a discount and a description. Every line needs a **revenue account** (an income account); the payment is booked to it later. Use the arrows to reorder. The total updates as you type.
- **Tax and texts:** For small businesses the notice under section 19 UStG is added to the invoice automatically. If you are tax-exempt, enter the exemption notice (e.g. "Tax-exempt under section 4 no. 22 UStG"). Introduction, closing text and payment terms are free.
- **Preview** shows the PDF with a "DRAFT" watermark.

Accountants may create drafts; **finalizing, sending and cancelling** are reserved for administrators.

### 15.4 Finalizing

**Finalize …** checks the mandatory details (address and tax number of the association, recipient, time of service, line items, amount). Under **Please note** the editor lists hints that do not prevent finalizing: a line on an account of the non-material sphere (**donations and genuine membership fees are not invoiced** – use the donation receipt or the contributions module instead), a registered association without "e. V." in its name, and a missing bank account. Optionally the invoice prints a **note on non-profit status** (Settings → Club → Club details); it does not replace a VAT notice. After that:

- the invoice receives its **number** and is **immutable** – it can only be corrected by cancelling it;
- the **PDF** is created (PDF/A-3b, with a GiroCode to scan in the banking app) and stored as a file in the home of the receipt storage user under `Vereinsbuchhaltung/Rechnungen/<year>/` (the folder can be changed in the invoice settings; the path starts in that user's home, not in your own); the checksum (SHA-256) later shows whether the file was changed;
- the **open item** is created with the invoice number as its reference.

**Nothing is booked yet**: the app works on a cash basis, booking happens when the money arrives.

### 15.5 Sending

In the invoice details: **Send by email**. Recipient address, subject and text are prefilled and can be changed before sending; the PDF is attached. You maintain the template and its placeholders (`{nummer}`, `{betrag}`, `{faellig}`, `{verein}`, `{empfaenger}`) in the settings. Alternatively download the PDF and send or print it yourself.

**Copy to board:** Enter the board's email address in the settings under **Invoices → Emails and templates**. The send dialog then shows a **Copy to board** switch; when on, the email also goes as a blind copy to that address, and the recipient does not see it. Without an address the switch does not appear.

**Test send:** **Send test to me** in the send and dunning dialogs sends the same email, with “[TEST]” in the subject, to the email address of your Nextcloud account (personal settings). Nothing changes on the invoice: it does not count as sent, and there is no reminder, no log entry, no stored file and no copy to the board. Drafts have **Test send …** with the preview PDF, so you can check sender, logo and text before the first invoice goes out.

### 15.6 Assigning a payment

- **On import:** If the invoice number appears in the payment reference (also as `RE 2026 0042` or `RE20260042`) and the amount matches exactly, the import books the payment **on its own**: cash account to revenue account, with the invoice number as document reference. You can turn this off in the settings.
- **In Entries → To assign:** For everything else an incoming payment shows a **"✓ Invoice RE-…"** chip – number in the text, or amount and name match, or only the amount with exactly one open invoice. One click books it. If the amount is lower the chip reads "Partial payment on …" and the invoice stays open; if it is higher, split the transaction ("Split…") and assign the rest to another account.
- **From the invoice:** **Record payment** assigns a transaction or books a **cash payment** (cash account/cash box to revenue accounts).
- **Take over a payment:** If there is a **cancelled invoice of the same recipient** for which money has already come in, **Record payment** offers a third tab. It settles the new invoice with that money – fully or in part, at most up to the open remainder. The original payment booking stays. Only what shifts between the accounts of the two invoices is booked (for example from VAT to the revenue account), as a transfer without a cash account on the chosen day; if both invoices book to the same accounts, no booking is created. Both invoices show where the payment came from and where it went, and the amount to refund on the credit note drops accordingly. As long as the takeover exists, the original payment cannot be reverted – revert the takeover on the new invoice first.
- **Partial payments** are spread proportionally over the revenue accounts of the line items; with the last payment the totals per account match exactly.
- **Discount account:** Without any further setting, a line item's discount only reduces the revenue – for €100.00 with 20 %, €80.00 end up on the revenue account. If you choose a **discount account** in the settings under **Invoices → Tax, payment and texts → Advanced** (an income or expense account, e.g. "Discounts granted"), the app adds a second booking to every incoming payment: **discount account to revenue account** for the discount, on the day of the payment, with "Discount on Invoice RE-…" as its text. The revenue account then shows the full price (€100.00), the discount account the reduction (€20.00). A partial payment takes its share of the discount along, the last one the remainder; the cost centres of the line items apply to the discount booking as well. If the payment is reverted, the discount booking disappears with it. If you delete only the discount booking, the payment stays; as long as the invoice is not fully paid, the last payment makes up for the missing discount. The account applies to payments from the moment it is set; invoices already paid stay as they were booked.
- **Receipt:** On all three paths the app attaches the **invoice PDF** as a receipt to the payment booking, for partial payments to each one. The file is only linked, not copied: it stays in the invoice folder, and its integrity proof (SHA-256) stays valid. This also works if the invoice folder is not inside the watch folder. It requires a Nextcloud user for receipt storage (chapter 2.4); without one the PDF is stored inside the app, and the payment booking stays without a receipt.
- **Reverting:** If a payment's assignment is removed or its booking is deleted, the invoice opens again. In the details you can also do it with the arrow next to the payment. The link to the invoice PDF disappears with the booking; the file itself stays.

### 15.7 Cancelling and duplicating

**Cancel …** (administrator) creates a **credit note** with its own number that reverses all line items and refers to the invoice; the invoice counts as cancelled. A reason is required. If it was already paid, the booking stays: you assign the refund to the revenue account like any other outgoing payment, the amount is shown in the credit note. If you write a corrected invoice to the same recipient instead, take the payment over to it (chapter 15.6, *Take over a payment*); only the rest then has to be refunded.

**Duplicate** copies an invoice as a new draft – handy for recurring services.

### 15.8 Retention

Invoices have to be kept for **eight years**. The PDFs are files in Nextcloud; include them in your backup. A finalized invoice can no longer be changed in the app; the checksum in the document list shows if the file was changed outside the app.

### 15.9 Standard taxation (showing VAT)

If the association is not a small business (or has waived the small-business rule), switch the settings under **Tax** to **Standard taxation** and define:

- **VAT accounts** for 19 % and 7 % (liability accounts, for instance 1776 and 1771 in SKR 42). Without them an invoice with tax cannot be finalized.
- **Default rates** by sphere of the revenue account: ideal-purpose operation 7 % or 0 %, commercial operation 19 %. The rate is only a suggestion.

In the editor every line item then has a tax choice: **19 %**, **7 %**, **0 %** or **tax-exempt** (with exemption notice). The invoice shows the totals per tax rate; tax is calculated once per rate from the net total and rounded commercially, as the e-invoice requires. When a payment arrives, the amount is split proportionally over the **revenue accounts and the VAT accounts**; with the last payment all accounts match to the cent. A credit note reverses net, tax and gross.

The change only applies to **new** invoices. Finalized invoices keep their tax mode.

> **Note:** Whether and at which rate a supply is taxable depends on the sphere and the individual case. The tax office or your tax adviser decides that; the app only calculates with what you set.

### 15.10 E-invoice (ZUGFeRD and XRechnung)

Since 2025 businesses must be able to **receive** e-invoices; **issuing** them is becoming mandatory step by step for supplies between businesses (from 2027 above EUR 800,000 prior-year turnover, from 2028 for everyone). Small businesses and invoices to private persons are exempt (section 34a UStDV). If your association invoices businesses or public authorities, the app can create the matching e-invoice right away. A finalized invoice offers three formats in the **Documents** section:

| Format | File | For whom |
| --- | --- | --- |
| **ZUGFeRD PDF (EN 16931)** | PDF with embedded XML; an ordinary PDF to a human | Businesses that read invoices automatically |
| **XRechnung (CII XML)** | plain XML file | Authorities and municipalities |
| **XRechnung (UBL XML)** | plain XML file | Recipients that require UBL (for example via Peppol) |

- **Suggestion by recipient:** authorities → XRechnung, businesses and associations → ZUGFeRD, private persons → none. With *Create the e-invoice when issuing* ticked in the settings (default), the suggested format is created when you finalize, provided all details are there.
- **Mandatory details:** ZUGFeRD needs a complete address of the recipient. **XRechnung** additionally needs the **Leitweg ID** (on the recipient) or a buyer reference (on the invoice), phone number and email address of the association, the recipient's email address and the account with IBAN. The *Create e-invoice* choice lists what is missing before you create.
- **Checked and unchangeable:** every XML is checked against the schema of its format before it is stored; an invalid document is not saved. Like the PDF it is stored with a checksum in the receipt storage, one document per invoice and format (the XML is the original, section 14 UStG). The development team additionally checks the app's sample invoices in CI with the official KoSIT validator against the EN 16931 and XRechnung 3.0 rules.
- **Sending:** the send dialog can attach existing e-invoices. A ZUGFeRD PDF replaces the plain PDF, XRechnung XML is attached in addition. Authorities usually receive XRechnungen through a portal; download the XML file for that.
- **Credit note:** it is created as a credit note document (type 381) referring to the original invoice.

### 15.11 Line item templates

*Nextcloud settings → Vereinsbuchhaltung → Invoices → Line item templates* (administrator): create recurring services such as "Hall rental" or "Course fee" once, with description, unit, price, revenue account and tax. In the invoice editor, **Insert from template …** below the line items adds the chosen template as a **copy**; price, quantity and text stay editable afterwards, and later changes to the template do not affect existing invoices. Bookkeepers can use the templates but not change them.

### 15.12 Recurring invoices

For services at a fixed interval (hall rental, sponsoring, annual fee) a **plan** creates the invoices by itself. A plan is created where you otherwise write an invoice: **Invoices → New invoice**, then choose **Recurring invoice** under **Type** at the top (administrator only). The same editor shows the **Repetition** instead of the invoice data; you enter recipient, line items (also from templates), tax and texts as for an invoice. Alternatively **Recurring …** in the details of an existing invoice takes over recipient, line items and texts as a template for the plan.

Under **Repetition** you choose:

- **Interval:** monthly, quarterly, half-yearly or yearly, with **first invoice on** and an optional **end**. Dates are always counted from the start; the 31st becomes the 28th or 29th in February but goes back to the 31st afterwards.
- **Service period:** the period of the interval that starts with the invoice (for a monthly invoice on 1 June that is 1 to 30 June), or service date equal to invoice date.
- **Payment term** in days (empty = default from the settings).
- **Finalizing and sending:** Without the tick the plan creates **drafts** that you check and finalize. With **Finalize the invoice right away** the plan finalizes, creates the PDF and e-invoice and can **send the invoice by email**. If details are missing when finalizing, the draft stays and the plan states the reason in its overview.

In names and texts the run replaces `{monat}`, `{jahr}`, `{quartal}` and `{zeitraum}`: "Hall rental {monat} {jahr}" becomes "Hall rental June 2027".

All plans are in the **Recurring** tab of the invoice list: interval, next date, last run with a link to the invoice, errors. **Edit** opens the plan in the same editor – the line items can be changed too. Plans can also be **paused** and **deleted** (invoices already created remain). A paused or newly created plan **does not catch up on past dates**; it starts with the next date from today. The Nextcloud background job checks hourly; **Run due plans now** triggers it by hand.

### 15.13 Dunning

Invoices that are unpaid after the payment term are dunned in **three stages**: **payment reminder**, **1st dunning letter** and **2nd dunning letter** (final). Every stage is a **dunning letter as a PDF** with the open invoice and a **GiroCode for the remaining amount**, sent by email and stored unchangeably like the invoice.

- **Deadlines:** the reminder is due 7 days after the payment term, the 1st dunning letter 14 days after the reminder, the 2nd 14 days after the 1st. You set all deadlines and the payment deadline in the letter (7 days) under **Dunning** in the settings (subject and text per stage under **Emails and templates**). While a field is empty the default text shown in grey applies; **Use default text** copies it into the field so you can edit it (the same goes for the invoice email template). Placeholders: `{stufe}`, `{nummer}`, `{rechnungsdatum}`, `{betrag}`, `{rest}`, `{faellig}`, `{frist}`, `{verein}`, `{empfaenger}`.
- **In the list** an invoice shows its **dunning stage** and **Dunning due**; the filter **Dunning due** collects them.
- **Dun** (administrator): in the details click **Dun …**. The dialog suggests the next stage, address, subject and text; everything can be changed before sending. A stage cannot be repeated but can be skipped. The history is in the **Reminders and dunning letters** section, the PDFs are with the documents.
- **Automatic:** With **Send due dunning letters automatically by email** (off until you turn it on) the daily background job sends due stages by itself. Invoices whose recipient has no email address are skipped; they stay in the list as "Dunning due".
- **Copy to the board:** With **Mail copy to board** (off until you turn it on; needs the board's address right above it, both under **Emails and templates**) every dunning email also goes as a blind copy to the board, in the automatic run too. When dunning by hand, the **Copy to board** switch in the dialog can be changed per reminder.
- **Locks:** paid, cancelled and not yet due invoices, credit notes and drafts are never dunned. Partial payments reduce the amount in the letter. After the 2nd dunning letter the app stops; the association decides how to proceed (court order, waiver).

The app does not calculate dunning fees or default interest and does not give legal advice: texts and deadlines should suit your association.

### 15.14 Payment reference (RF) and audit

- **RF reference (ISO 11649):** On request (setting, on by default) the invoice prints a **structured payment reference** such as `RF18 RE20 2600 42` next to the payment reference. It contains the invoice number and two check digits and is part of the **GiroCode**. The bank matching recognizes it as the most reliable feature: if the reference is in the payment reference field and the amount matches, the import books by itself, even if the payer inserted spaces.
- **Swiss QR-bill (payment part with receipt):** If the association is based in **Switzerland or Liechtenstein** (country in the *Club details*), the invoice's cash account has an **IBAN starting with CH or LI** and the invoice is in **CHF or EUR**, the **payment part with receipt** including the Swiss QR Code is printed at the foot of the last page – on invoices and on dunning letters (there for the outstanding amount). Nothing needs to be configured. The payment block then only states the due date and points to the payment part; there is no GiroCode next to it. If there is not enough room below the line items, the payment part goes on a page of its own. The account holder is the name from the settings, its address that of the association; without the association's postal code or town no payment part is created. If the recipient has no address, the *Payable by* field is left blank to fill in. New invoice recipients are pre-filled with the association's country; for older recipients stored with country "DE" a look is worthwhile, otherwise "DE-" precedes the postal code. On the narrow receipt very long names are shortened ("..."); the payment part and the code carry them in full. With an ordinary IBAN the **reference** is the RF reference above (if it is switched off, only the invoice number is carried as a message in the code). With a **QR-IBAN** the app builds a **QR reference** from the digits of the invoice number (27 digits including the check digit; CHF only – the standard does not allow a QR-IBAN in euros, so the plain payment block is used then). If your bank requires its own customer number inside the QR reference, use the account's ordinary IBAN instead of the QR-IBAN. The bank matching recognises both references when they appear in the statement's payment reference text; if the bank delivers them only as a structured reference (camt.053), the invoice number carried as a message in the code is used. The payment part follows the SIX specifications (Implementation Guidelines QR-bill 2.4): structured addresses, Liberation Sans typeface, code 46 × 46 mm with the Swiss cross. In the PDF the dashed line with the note "Separate before paying in" replaces the perforation; those paying at a counter cut the payment part off. Drafts already show the payment part in the preview – with a QR-IBAN only after issuing, because the reference needs the invoice number.
- **Audit:** with the invoice module on, the receipts ZIP (button "Beleg-ZIP" in *Reports → Evaluation*, chapter 9.2) contains the folder `rechnungen/`: one subfolder per invoice with all documents (PDF, ZUGFeRD PDF, XRechnung XML, dunning letters), plus `uebersicht.csv` (number, date, recipient, net, tax, gross, paid, open, status, dunning stage) and `pruefsummen.txt` with the SHA-256 of every file and the finding `ok`, `changed` or `missing`. The invoices of a period are chosen by invoice date.

### 15.15 Invoices from a spreadsheet (bulk invoices)

When many people get an invoice at once – for example the participants of a rehearsal weekend who are not members – create the invoices from a spreadsheet instead of one by one. **Invoices → Import from spreadsheet** (accountants and up) reads an **Excel file (.xlsx)** or a **CSV file**; **Download template** provides a sample spreadsheet.

**Layout: one row per line item.** Rows of the same recipient become one invoice:

- If the column **Rechnung** (Invoice) holds a key (e.g. 1, 2, 3), all rows with that key form one invoice. This is only needed when the same person gets several invoices.
- Otherwise rows with the same **name**, **postal code** and **city** belong together, even if they are not next to each other.
- A row **without a name** belongs to the invoice of the row above – so the address only has to be in the first row of a recipient.

Recognized columns (order and spelling do not matter, English headings work too): **Name**, Name 2, Kind (person, organisation, authority), Street, Postal code, City, Country, Email, Customer number for the recipient; **Item**, Description, Quantity (empty = 1), Unit (piece, hour, day, month, lump sum, km …), **Unit price**, Discount, Tax rate, Revenue account (account number), Cost center (code or name), Delivery date for the line item. Instead of name and price, the column **Template** can name a line item template (15.11); values in the row take precedence over the template.

**Defaults for all invoices:** delivery date or period (otherwise from the delivery date column: one common date or the period from the earliest to the latest), a **revenue account** for items without their own, and header and footer text (pre-filled from the settings).

**Check** shows every invoice before anything is created, with recipient (**new** or **existing**), email address, line items and amount. **Errors** (e.g. an unreadable price or an unknown account) name the row; such invoices are skipped. **Notes** (missing address, no revenue account, no delivery date) do not prevent creating the drafts, but they do prevent finalizing later.

**Existing recipients** are recognized by customer number, otherwise by name with email address or name with postal code. They are never overwritten; only empty fields (such as a previously missing email address) are filled in. All other recipients are created.

**Create** produces drafts in a **project** with the name you entered. In the invoice list, the **Project** filter selects it; above the list you see count, total, paid and open, plus the bulk actions (administrators only):

- **Finalize all drafts** finalizes one after the other and shows the progress. An invoice with missing details stays a draft and is listed below with the reason; the others continue.
- **Send all invoices by email** sends the finalized, not yet sent invoices with the text from the settings (15.5), including an existing e-invoice. Invoices without an email address are listed below with a link to the PDF so you can print them.

As long as a project contains only drafts, **Delete project** removes it together with its drafts (newly created recipients are kept) – handy if the spreadsheet was not right yet. **Rename** works at any time.

---

*As of app version 0.35.0. For questions, contact your administrator.*
