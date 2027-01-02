# Changelog (English)

[Deutsch](CHANGELOG.md) · **English**

This file tracks changes **from version 0.27.0 onward**. Older versions are
documented in German only – see [CHANGELOG.md](CHANGELOG.md) for the full
history.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
versioning follows [Semantic Versioning](https://semver.org/).

Do **not** use `###` sub-headings within a version section (nor `##`) –
Nextcloud's own "what's new" popup (`apps/updatenotification`) renders
Markdown headings as "[object Object]" since `marked` v18 (wrong renderer
callback signature, a Nextcloud core bug, reproduced 2026-08-23). Use a
**bold lead-in** at the start of a line instead, e.g. `**New:**`.

That popup reads `CHANGELOG.<language>.md` and falls back to this file. For
German-speaking accounts (`de`, `de_DE`), `npm run build` generates
`CHANGELOG.de.md` and `CHANGELOG.de_DE.md` from `CHANGELOG.md`
(scripts/changelog-de.mjs); both are not under version control.

## [Unreleased]

## [0.66.1] – 2027-01-02

**Changed:**
- **Document next to the details:** When you complete a submitted invoice (*Edit details*), the document is now shown right next to the fields on desktop, like the receipt preview for bookings. If there are several documents, you can switch between them (manual, chapter 4.7).

## [0.66.0] – 2027-01-02

**New:**
- **Submitting invoices (#498):** project leads submit invoices that the association should pay, with the contract and a project note, under *My area → Invoices*. A document and the project are enough. They can see there what is open and what has been paid. Administrators choose in the settings who may submit; no role or member record is needed (manual, chapter 4.7).
- **Transfer list (#498):** *Bookings → Expenses* has the filters “To transfer” (by due date, with the total and overdue ones) and “Awaiting bank transaction”. The overview shows the amount to transfer.
- **Required fields (#320):** custom fields for members can be made required. Without the entry, a member can't be added and their master data can't be saved; fee, mandate and leaving still work. The CSV import accepts such rows and marks them with “Information missing” in the member list.
- **Statistics (#320):** *Members → Statistics* shows for selected custom fields (yes/no and selection) how many members have which entry. A click opens the matching members, “CSV” downloads the totals (manual, chapter 13.2).
- **Documents in the record (#320):** PDFs and images can be stored for each member, for example the membership application. Only bookkeepers and administrators can see them.
- **Member list:** the filter “including former members” hides members who have left.
- **Fresh start without the old log (#497):** “Clear data set completely” can also clear the change log on request. An entry stating who did this and when always remains (manual, chapter 12.3).

**Changed:**
- **“Members” is a main tab of its own (#484)** with the member list, birthdays and anniversaries, and statistics. Collection, contribution groups and donations stay under *Contributions*. Old bookmarks still lead to the right place.
- **Leaving next to joining (#485):** in the member record the leaving date is now in the *Membership* section. The fields are now consistently called “Joining date” and “Leaving date”.

**Fixed:**
- **PayPal import (#491):** the import no longer stops when a rejected debit and its reversal have the same transaction code. Both transactions are imported and cancel each other out.

## [0.65.0] – 2026-12-28

**New:**
- **Pause a contribution:** in the member record you suspend a member's contribution for whole months, with or without a fixed end. The member is informed by email.
- **Reduced contributions with proof** (optional): members request a reduction in “My area” and upload the proof, the club checks it and sets the end. If no new proof arrives after that, the regular contribution automatically applies again (manual, chapter 13.4).
- **Custom fields for members** (#320): the administrator creates the club's own fields in the settings, such as role or licence. They appear in the member record, in the member list (column and filter) and in the list import.
- **Birthdays and anniversaries** (#320): a new sub-tab under *Contributions* shows who has a birthday or membership anniversary coming up.
- **Columns of the member list** can be shown and hidden under *Columns*.

**Changed:**
- **Members have a page of their own** instead of a popup. It also shows the contribution and open claims; the arrows at the top right take you through the list.
- **“Mandate signed on” is no longer prefilled with today.** Without a date a new mandate remains a draft.
- **Inactive contribution groups** can no longer be newly assigned, except through the list import. Whoever is already in one keeps paying as usual.

## [0.64.0] – 2026-12-27

**New:**
- **AI suggestions for open bank transactions (#5, experimental):** under *Bookings → To assign*, a button asks your Nextcloud's AI for accounts for transactions that match neither a rule nor an earlier assignment. Nothing is posted until you accept a suggestion; the app then offers to create a rule. The feature is off by default. Administrators switch it on after a privacy notice under *Nextcloud settings → Vereinsbuchhaltung → AI suggestions* (manual, chapter 4.1). How well the suggestions fit depends on the AI model: check each one before you accept it.

**Changed:**
- **Import asks for the cash account:** if there are several cash accounts but none has an IBAN yet, the preview asks once which account the statement belongs to and enters the IBAN there.
- **Closing a year shows what is still open:** before you close a period, the dialog lists bank transactions without an assignment, postings without a receipt, and whether the period is still running. You can still close it.

**Fixed:**
- **Bank transactions ended up in the cash box:** without an IBAN on the cash accounts, the app posted imported transactions to the cash account with the lowest number, which in the default chart of accounts is *1000 Kasse* instead of *1200 Bankkonto*. Cash boxes are now only used if there is no other cash account. Transactions already posted stay where they are: if you find a bank transaction under *Accounts → Kasse*, rebook it there to the bank account.
- **Sample club:** “Blumen für die Dirigentin” was posted as income instead of an expense.

## [0.63.0] – 2026-12-23

**New:**
- **Invoice inbox by email (#402):** if you wish, the app fetches invoices from a mailbox (IMAP) by itself. Attached PDFs and images arrive in the watch folder every 15 minutes and appear in the inbox there, with prefilled postings and receipt suggestions like any other file; a person always does the posting. Bookkeepers and administrators get a push notification or an email, depending on their personal settings. If you wish, only certain senders count. At most about 200 receipts or 500 MB arrive per day, the rest waits in the mailbox. Set it up under *Nextcloud settings → Vereinsbuchhaltung → Receipts* (manual, chapter 2.4).

**Changed:**
- **Receipt suggestions: demanding PDFs no longer slow down the app:** if reading a PDF takes too much time or memory, the app stops reading it. The receipt remains usable and is only suggested by its file name.

## [0.62.0] – 2026-12-23

**New:**
- **Invoices: list of recipients (#458):** the *Recipients* filter in the *Invoices* tab shows all invoice recipients. They can be searched, created, changed and deleted there; until now, changing them was only possible with the pencil in the invoice editor.
- **Invoices: notice about a changed member address (#458):** if the address in the member record differs from that of the invoice recipient, for example after a move, the invoice editor says so and offers *Adopt address*.
- **Contributions: your own text for the pre-notification (#405):** form of address, subject and text of the collection notice can be adapted under *Nextcloud settings → Vereinsbuchhaltung → Collection pre-notification*, with placeholders for example for the total, the collection date, the mandate reference and the day by which changes should be reported. Individual contribution groups can have their own text.
- **Contributions: one pre-notification for several members with the same account (#405):** if you wish, families with a shared IBAN, the same account holder and the same email address get only one email, with the amounts per member. The default remains one email per member.
- **Contributions: "Informed by the club" (#405):** if you have told a member about the collection yourself, record it on the claim. The app then no longer sends a pre-notification and reports no exception.
- **Contributions: recurring donations by direct debit (#406):** the sub-tab *Contributions → Donations* creates donations with a fixed amount and interval. They are collected with the same mandate as the contribution, if you wish on the same day and in the same pre-notification, and posted to their own revenue account. One-off donations are available as a single claim.
- **Contributions: donors who are not members (#406):** external donors get a record with a mandate but do not count as members.
- **Donation receipts: collected donations are already assigned (#406):** a donation collected by direct debit and posted appears under *Bookings → Donations* with its donor and goes into the receipt without further steps.

**Fixed:**
- **Invoices: recipient field with more than 200 recipients:** when opening a draft or a plan, the *Recipient* field could stay empty although a recipient was saved. It now always shows the recipient.

## [0.61.1] – 2026-12-22

**Security:**
- **Password link only to the account's own address:** the welcome email and the mandate request sent the link for setting the password of a newly created Nextcloud account to the email address of the member record, even if the account had a different one or the link to the account had not been confirmed yet. Whoever read that mailbox could take over the account. The link is now only included if the link to the account is in effect and both addresses match; otherwise the app tells you after sending why it is missing.
- **Opening balance in closed fiscal years:** through the API, a different notation of the date allowed an opening balance to be posted into a closed fiscal year. Only YYYY-MM-DD is accepted now.
- **The account list can no longer be blocked:** certain special characters in an account's description made the account list fail for everyone. An affected account becomes readable again with this update.
- **Restoring a backup no longer replaces the change log:** existing entries stay, those from the backup are added with a note, and the restore only succeeds together with its own log entry. If a change log entry cannot be written, the Nextcloud log now says so.
- **Direct debit run: submitting and discarding at the same time:** two simultaneous requests could both succeed; the claims of a submitted run were then released and could be collected a second time. Exactly one request wins now.
- **Folders in other users' home (#307):** the check for the folders of mandate proofs, invoices and cash reports could be bypassed with a special request.
- **Expenses: no second approval by the same person:** if the user ID consisted of digits only, a repeated approval counted as another one.
- **Members: rate limit for changing contribution and mandate:** every change sends an email; each action is now limited to 20 per hour.
- **Confirmation link invalid after an address change:** if a member's email address changes, a still open link for confirming the account link is no longer valid. Send the member a new one.
- **Short report:** the name of the fiscal year is now escaped in the heading of the budget.

**Fixed:**
- **Anonymization covers all donation receipts:** receipts in the name of the invoice recipient created from the member remained with name and address. They are now deleted as well. In return, donations and receipts count towards the ten-year period; a member may therefore become due for anonymization later than shown so far.

## [0.61.0] – 2026-12-21

**New:**
- **Split: negative partial amounts (#442):** in the *Split transaction* window a partial amount may now be negative – for instance a deposit refund or a credit the transaction already nets off (€100.00 out = €120.00 purchase and −€20.00 deposit). The negative row is booked on the opposite side. Cost centres of such a row take negative amounts too; previously the field reported “Each cost centre needs an amount greater than 0”.

**Fixed:**
- **A claim no longer stays “paid” when its booking disappears:** removing or changing the assignment of a bank transaction, or deleting the journal entry that had paid a membership claim (incoming payment, SEPA collective credit), used to leave the claim marked as paid – with no booking behind it. It is now open again, with an entry in the audit log.
- **A bank transaction is no longer booked twice:** when two requests assigned the same transaction at the same time (double click on a slow connection, two bookkeepers), two journal entries could result for one movement of money. The second request is now rejected with a note to reload the view.
- **Statement import no longer commits half an assignment:** if an automatic assignment (invoice payment, rule) failed midway, the transaction could remain assigned while the invoice stayed open. Each attempt is now rolled back as a whole; the transaction then stays under “To assign”.
- **Takeover of old contributions: annual amounts (#447):** annual contributions of the former contribution module that cannot be split into equal monthly amounts (for instance €50.00 a year) were left behind by the update; no claim was created for these members any more. The update now takes them over as an annual amount in a group “Beitrag 50,00 € im Jahr (übernommen)”, with a note in the member file and a task to check them. Members who have been given an assignment by hand in the meantime are not touched. Quarterly and half-yearly contributions without a whole monthly amount still fit no group and stay noted as before.
- **Takeover of old contributions: no month billed twice (#448):** when updating from a version before 0.35, the assignment taken over started in the month of the next due date. If that date was not the first of the month, the month was billed twice, because the former module had billed up to the day before. The assignment now starts in the following month.
- **Dunning and pre-notification mails are no longer sent twice (#449):** both background jobs sent the mail and recorded the send only afterwards. If a run was interrupted in between, or two ran at the same time, the same mail went out a second time. The send is now recorded first; if it fails, the record is taken back and the next run tries again.
- **Reset and anonymisation cover the former contribution module (#450):** the tables of the former contribution module remain after the update wherever they held data. Reset and anonymisation passed them by, so name and IBAN survived both. Reset now also deletes the old collective debits; anonymising a member deletes their old mandates and contributions that were not taken over.
- **Mandate reference is validated (#451):** a mandate reference entered by hand must now follow the SEPA rules (at most 35 characters, SEPA character set without spaces, no “/” at the start, at the end or doubled) and must not be in use yet. The same applies to the prefix of generated references and to the mandate reference in the member CSV import, there already in the preview.
- **Date filter of the entry list (#453):** typing the year into the date field lost the whole input, day and month included, after the first digit. The filter now leaves half-typed years alone.

**Improved:**
- **Contributions & SEPA load faster:** the list of direct debit runs, the timeline, the claims overview and the mandate list used to query the database and the file storage once per item, per claim and per mandate. They now fetch their figures in bulk; with several years of collection history that was tens of thousands of queries per request.
- **“To assign” with many transactions:** the list first shows 200 transactions and the rest via “Show more entries” – the page stays usable after a large first import.

## [0.60.0] – 2026-12-13

**New:**
- **Chart of accounts templates per kind of club (#4):** anyone who picks "I'm starting fresh" in the setup wizard now chooses a template: *General (lean)* – the previous standard chart of accounts, preselected –, *Choir*, *Orchestra / band* or *Sports club*. Every template is the standard chart of accounts with unchanged numbers and names plus accounts for the kind of club, such as concert income, choir direction, sheet music and music licensing, instruments, or coaches, sports facilities and sponsoring; the wizard shows which ones as you select. The added accounts come with a suggested sphere for the club to check with its tax adviser. The choice is only offered at the very first setup; existing charts of accounts stay untouched (manual chapter 2.2).
- **Booking proposals from other apps (#321):** Other Nextcloud apps can submit booking proposals through a versioned OCS interface (`/ocs/v2.php/apps/vereinsbuchhaltung/api/v1`, described in `docs/api/proposals.md`), for example a fee collection in several parts or a returned debit. The proposals appear in a section of their own under *To assign* (bookkeepers only): the bookkeeper creates a booking from one, dismisses it, or, when a bank row matches unambiguously, takes the chip "Split as proposed by …" and confirms the assignment themselves. A proposal never changes the cash balance, "open" totals or account reconciliation and is never booked automatically; removing the assignment or deleting the booking makes it open again (chapter 4.1 of the manual).
- **Take over the payment of a cancelled invoice** (#398). If an invoice was already paid and is cancelled in order to write a corrected one, the money received can now be taken over to the new invoice: **Record payment** shows the tab *Take over payment* as soon as there is a cancelled invoice of the same recipient with a payment received. The original payment booking stays; only what shifts between the accounts of the two invoices is booked. The amount to refund on the credit note drops accordingly, and both invoices refer to each other.
- **Discount account for invoices (#403):** if a discount account is chosen in the settings under *Invoices → Tax, payment and texts → Advanced*, the app rebooks the line items' discount in a second booking with every incoming payment: discount account to revenue account. The revenue account then shows the full price, the discount account the reduction granted; the manual counter-booking is no longer needed. Partial payments take their share of the discount along, the line items' cost centres apply to the discount booking as well, and it disappears when the payment is reverted. Without a discount account everything stays as before (manual chapter 15.6).
- **Invoice number by service year (#392):** with the new switch *Assign invoice number by service date* (admin settings → Invoices → Invoice numbers), year and month of the number follow the service date instead of the invoice date; for a service period, its start. A performance in January 2027 that is already invoiced in 2026 thus gets `RE-2027-0001`. The counters of the years keep running side by side: an invoice for 2026 afterwards gets the next number of 2026. Those who stay with the invoice date benefit as well – after the turn of the year, an invoice dated in the old year can still be finalised (manual chapter 15.1).
- **Swiss QR-bill** (#425). Associations in Switzerland and Liechtenstein get the **payment part with receipt** including the Swiss QR Code on invoices and dunning letters – automatically, as soon as the association's country is CH or LI, the cash account has an IBAN from there and the invoice is in CHF or EUR. With an ordinary IBAN the code carries the RF reference, with a QR-IBAN a QR reference built from the invoice number; the bank matching recognises both in the payment reference text. New invoice recipients are pre-filled with the association's country instead of Germany. The payment part follows the SIX specifications (Implementation Guidelines 2.4, Liberation Sans typeface shipped with the app) and stays PDF/A-3b (manual chapter 15.14).
- Invoices can state their own **bank account** per invoice (#428). If the association has several cash accounts with an IBAN – for adults and youth, say – the invoice editor offers **Bank account for payment** under *More details*; IBAN, GiroCode and e-invoice then state that account. Without a choice the account from the settings applies as before. The BIC from the settings is only stated for the default account. Invoices from batches and recurring plans are still created with the default account (manual chapter 15.1).
- **Cost centre and cost unit right when assigning (#429):** if the chosen
  contra account requires an entry ("… required"), the "Assign transaction"
  window opens under *To assign* with the fields for it – no more detour via
  reopening the booking. This applies to the selection in the list, the
  mobile account picker, "Apply suggestion" and undoing a removed
  assignment; if a rule already covers the entry, it is posted directly as
  before (chapter 4.1 of the manual).
- **Setting "Enforce mandatory entries" (#429):** off by default – the
  requirement on the account then stays a reminder. Switched on (admin
  settings → cost centres), the entry dialog, assigning, splitting and
  assigning an expense claim only save when every required entry covers the
  whole amount; the server rejects such bookings as well. Automatic
  bookings (import rules, direct debits, invoice payments, imports) stay
  exempt and still appear in the report "Mandatory accounts with an open
  amount" (chapter 5.8).
- **Journal: balance of the filtered bookings (#427):** as soon as the
  search or a filter is active in the Bookings tab (account, From/To, "no
  receipt only"), the filter row shows the balance of all matches on the
  right – on mobile in the count line above the cards. Without an account
  filter this is income minus expenses across the money accounts (transfers
  and the opening booking do not count); filtered to an account it is "Debit
  − credit" on that account, with "incl. sub-accounts" including its
  sub-accounts (chapter 9.1 of the manual).
- **Pre-fill a booking from the receipt:** "Create entry" in the watch
  folder's inbox reads the file and opens the new expense pre-filled with
  amount, receipt date, entry description ("Company – invoice number"),
  receipt no. and category – without AI. E-invoices (ZUGFeRD/Factur-X) are
  read completely, PDFs with a text layer only where a keyword such as
  "Gesamtbetrag" or "Invoice number" makes the value unambiguous; anything
  ambiguous stays empty; an amount in a foreign currency is not pre-filled
  but stated for converting, one in an unknown currency not at all. The
  category comes from earlier bookings with an e-invoice from the same
  company, from bank transactions paid to that company, or from an
  auto-assignment rule on the payee, with its origin shown. Every
  pre-filled field carries the mark "recognized" until it is changed; an
  info line adds the VAT per rate and the invoicing party's IBAN. Photos,
  scans and PDFs without a text layer open the dialog empty as before.
  Nothing is ever booked automatically (chapter 4.3 of the manual).
- **Split: the same account in several rows (#442):** in the "Split
  transaction" window an account can now be chosen in more than one row,
  for instance to put a €100 purchase as €50 with cost centre *Youth* and
  €50 with *Seniors* on the same expense account. One booking line per
  account is stored, with the cost-centre shares side by side; a hint in the
  window announces this. If only one account is left, the transaction is
  assigned to it in the ordinary way. The split in the entry dialog and split
  rules still take each account only once (chapter 4.1 of the manual).
- **Direct debits from accounts outside the EEA (#407):** For an account in a
  SEPA country outside the EEA (such as Switzerland or the United Kingdom)
  the mandate now requires the BIC – when it is created or changed, in
  self-service and already in the preview of the member import. For such
  accounts the collection file carries the payer's address from the member
  record (street, postal code and city, country), frozen at release like
  IBAN and BIC. If the BIC or part of the address is missing, the collection
  reports an exception with action required – listed first in the preview
  of the date, and in the released run –, and the confirmation before you
  mark the file as submitted states how many such direct debits there are.
  Nothing is blocked. A note under the mandate's BIC field says when the
  BIC is required. For accounts within the EEA the file stays unchanged
  (chapter 13.5 of the
  manual).

## [0.59.0] – 2026-12-08

**New:**
- **Financial plan: "Actuals from" a dimension value (#381):** the financial
  plan can take its actual from one value of a dimension (e.g. "Budget year
  2028") across all posting periods, regardless of the booking date; the plan
  stays that of the selected period, and the comparison is off in this mode.
  The "Unallocated" block shows entries of the period that are not assigned
  to any value of the dimension, with a CSV download (chapter 6 of the
  manual). The **structure report** (table view) offers "Actuals from" as
  well: columns of earlier periods are dropped with a notice, print, PDF and
  CSV name the source, the "Unallocated" block sits below the table (chapter
  7.4); the visual view stays with the posted actual.

## [0.58.0] – 2026-12-07

**New:**
- **Further dimensions besides cost centres (#354):** besides the cost
  centres you can create freely named dimensions, for example **cost units**
  for the summer fair 2026. Each amount of an entry line is assigned
  independently per dimension; the report evaluates per dimension with the
  "Report by" field, and the journal export gets one column per dimension
  (chapter 5.8 of the manual).
- **Defaults per dimension (#354):** rules, invoice items, contribution groups
  and the bulk import give one value per dimension; "… required" can be set
  per dimension on the account (chapter 5.8 of the manual).
- **Notices about new versions can be switched off:** the switch under
  *Settings → Display* (on by default) turns off, for everyone, the app's
  "What's new?" window and Nextcloud's notification "Vereinsbuchhaltung
  updated to version …", which so far reached members without a role too
  (chapter 12.0 of the manual).

**Fixed:**
- **Nextcloud's "What's new" in German:** the dialog Nextcloud offers after an
  update of the app showed German-speaking accounts the English changelog. The
  package now ships `CHANGELOG.de.md` and `CHANGELOG.de_DE.md`.
- **Opening balances no longer count as income (#393):** when an account
  that is not a cash/bank account carried an opening balance – for example
  a liability for deposits received – it appeared as income or expense of
  the year, although no money had moved. The opening entry stays visible on
  the account but no longer counts in the overview, the income/expense
  report, cash report, short report, spheres, cost centres, financial plan,
  structured report, multi-year overview and their exports.
- **Direct debit: preview after discarding a run:** when a run was discarded
  while another date was selected on the timeline – for example after moving
  it into the next contribution year – the preview of the original date
  showed the released claims only after reloading the page.

## [0.57.0] – 2026-11-25

**New:**
- **Payment term counted from the service date (#391):** in the invoice
  settings you choose whether the payment term counts from the **invoice
  date** or from the **service date**. Counting from the service date,
  negative days are possible too, e.g. −3 for "three days before the
  performance". The editor fills in the due date itself and adjusts it when
  you change the invoice or service date – until you overwrite it by hand.
- **One email on admission:** if you create a Nextcloud account without a
  password while admitting a member and send a welcome email, the link to set
  the password is in the welcome email; Nextcloud no longer sends its own
  invitation. If the member pays by direct debit and has no mandate yet, the
  email also asks them to enter their IBAN and mandate under "My area". The new
  placeholder `{naechste_schritte}` decides where these next steps appear in
  the text; without it they go at the end. The email is now sent even if the
  mandate or contribution fails during admission. Described in chapter 13.2 of
  the handbook.
- **Request a mandate by email:** in the *Mandate* section of the member
  record, **Request by email** asks a member with a linked account but no
  mandate to enter IBAN and mandate themselves under "My area" – the
  administration does not need to record an IBAN. If the link is not yet
  confirmed, the same email contains the confirmation step.

**Changed:**
- **Accounts you just created count as linked right away:** an account that
  has never logged in and that you may manage in Nextcloud (administration,
  delegated administration, group administration) is linked to the member
  immediately – without "Confirmation pending". Existing accounts still need
  confirmation via the email link.
- **Password confirmation before sending:** the welcome email and the mandate
  request can carry a password link. As in Nextcloud's user management,
  Nextcloud therefore asks for your password first unless you confirmed it
  just now.

**Fixed:**
- **First claim of new members:** the daily run created the first claim only
  on the joining date. By then there was usually no time left for the
  pre-notification, and the collection slipped to the next date of the cycle
  – with joining on 1 Dec and collection on the 15th, into January instead of
  15 Dec, although the preview on creation said 15 Dec. Now the first claim
  is created in the warning window like any other, i.e. even before the
  joining date. If a member is recorded so late that the pre-notification no
  longer fits, the preview says so. Withdrawing the assignment or leaving
  before the joining date cancels such claims again. Described in chapter 13.4
  of the handbook.
- **Changes to an assignment:** a claim the daily run had already created
  but not yet announced (no pre-notification, no payment request) kept the
  old amount after a change of amount, group or minimum, although the preview
  showed the new one. Now amount and description follow the change; period
  and collection date stay.
- **Tasks about mandates:** the tasks about a missing or expired mandate
  while direct debit is wanted now report a new member even before the
  joining date. A member with an expired mandate and a future assignment was
  missing entirely so far.
- **Comment icon on the overview (#395):** the **Recent entries** list now
  shows the comment icon just like the *Bookings* tab.
- **Invoice items under "Open items" (#396):** items belonging to an invoice
  offered **Paid** and **Cancel** there, although both only work in the
  *Invoices* tab – a click ended in an error message. Now **Go to invoice**
  leads straight to the invoice.

## [0.56.1] – 2026-11-24

**Fixed:**
- **CSV export of the filtered booking list:** when the booking list is
  filtered – by account, date range, search term or with **no receipt
  only** – the CSV export now contains exactly the bookings shown. Until
  now it always contained the whole journal of the financial year, whatever
  the filter.

**Security:**
- **Consent links for SEPA mandates:** when a member's e-mail address
  changes, the open consent links of their mandates become invalid. If the
  member consents while signed in to the app, the link from the e-mail no
  longer works either. A link that has already been used shows the IBAN
  masked only.
- **Warning to the old e-mail address:** removing your own e-mail address
  now also notifies the previous address. Until now the warning could be
  bypassed by deleting the address first and entering a new one afterwards.
- **IBAN of the counterparty:** in the list of bank transactions the
  counterparty's IBAN now leaves the server masked only – auditors see this
  list as well.
- **Returned direct debits in the bank import:** a detected SEPA return is no
  longer booked automatically by an import rule or by invoice matching; it
  stays unassigned for the bank reconciliation.
- **Change log:** a member leaving, and the withdrawal of that, are recorded
  with the acting user.

## [0.56.0] – 2026-11-22

**New:**
- **Visual structured report as PDF:** the **PDF** button is now also
  available in the visual view. It downloads key figures, status lights,
  largest deviations, trend and the breakdown with bars as a finished PDF file
  – for the chosen snapshot and comparison, with page numbers and a table
  header repeated on every page. *Print / PDF* remains available next to it.
  Described in chapter 7.5 of the manual.

**Changed:**
- **Changing the payment interval without a gap:** a change of interval that
  would leave time without a contribution is rejected with an explanation and
  both dates – for members and for the administration alike. Until now, a
  change from monthly to annual in February, for example, left March to
  December without a claim. A shorter interval is always possible, a longer
  one at the latest at the end of the contribution year. Described in
  chapter 13.11 of the manual.
- **BIC of a mandate:** a BIC that does not match the SEPA format is rejected
  on every input – in self-service, in the administration and in the CSV
  import.
- **Maximum contribution:** a monthly fee may be at most 1 million, an annual
  fee at most 12 million, and never negative. This also applies to individual
  minimum amounts and the amounts of a contribution group.

**Security:**
- **Member data overview:** start and end of an assignment must be a calendar
  date. The printable data overview used to output both fields unfiltered, so
  HTML could be injected through them.

**Fixed:**
- **SEPA file:** a single invalid BIC that was already stored made the direct
  debit file invalid for all payers. It is now left out when writing, like a
  missing BIC.
- **Claim run:** if the daily run failed on one assignment, none of the others
  got their claim either. Each assignment now runs on its own; the failed one
  appears as a task until the next clean run ("The daily run could not create
  a claim for …").
- **Lock window after the advance notice:** the latest advance notice sent is
  now decisive. An earlier claim without advance notice (paid, free of charge
  or from the time as a bank-transfer payer) used to lift the lock.
- **Self-service:** an assignment that only starts in the future can now be
  changed. Until now self-service refused this, pointing to an advance notice
  that did not exist.
- Very large amounts could overflow when converted to cents.

## [0.55.0] – 2026-11-22

**New:**
- **Structured report as PDF:** in the table view, the new **PDF** button next
  to *Print / PDF* and *CSV* downloads the report as a finished PDF file –
  with page numbers, a repeated table header and landscape format from five
  value columns on. The visual view stays a print page. Described in chapter
  7.4 of the manual.
- **PayPal import** (#375): the German PayPal activity download (CSV) is
  recognized by its content in the normal statement import and in the watch
  folder and posted to the PayPal cash account. Fees become bank transactions
  of their own ("PayPal fee for ..."), which one rule can post automatically;
  duplicates are recognized by the PayPal transaction code. Assignment works
  through the new field **PayPal address (optional)** on the bank account.
  The account reconciliation accepts PayPal files too. Described in
  chapter 3.2 of the manual.
- **Donation receipts for membership fees** (#10, part A): a tax-privileged
  club issues the official **collective receipt for monetary
  donations/membership fees** under § 10b EStG per member and calendar year –
  following the binding template of the German Federal Ministry of Finance,
  with the amount in figures and words and the annex listing every single
  payment. The payment date counts. The PDF is stored as the duplicate with a
  sequential number (*ZB-2026-0001*); a wrong receipt is voided with a reason.
  Members download their receipts under *My contribution*. Set it up in the
  *Donation receipts* settings section (exemption notice or assessment under
  § 60a AO, tax office, purposes, signature). The app only confirms fees once
  it is confirmed that they are deductible (no sports, culture, leisure or
  local heritage purposes); with a notice that is too old (§ 63 (5) AO) it
  issues nothing. The informal contribution confirmation is then not offered.
- **Donation receipts for monetary donations** (#10, part B): *Bookings →
  Donations* lists all bookings on the **donation accounts** chosen in the
  settings; for each donation you assign the donor – a member or an **external
  donor** (an invoice recipient, such as a sponsor) – optionally with a
  **waiver of expense reimbursement**. A donation can be **confirmed
  individually** right away (official single-receipt template); after the year
  ends, each donor gets a **collective receipt**, for members together with
  their fees. If membership fees are not deductible (as for sports clubs), the
  app only confirms donations and the informal contribution confirmation stays.
  Donations in kind are not covered.

**Changed:**
- The file name of the treasurer's report PDF now transliterates umlauts
  (ä → ae, ö → oe, ü → ue, ß → ss), so it saves without special characters on
  every system.
- **Settings page reordered:** the sections now follow the task instead of
  the order they were built in – *Basics* (club, permissions, receipts,
  automatic bank statement import, fiscal year), *Lists and reports*
  (display, status), *Modules* (fees & SEPA with the mandate legal text and
  the welcome email directly below, donation receipts as a section of their
  own, invoices, expenses, cost centres) and *Data and backup* (data import,
  backup and migration, reset). A table of contents with jump links sits at
  the top, and a question mark next to each section heading opens the
  matching handbook chapter. "Delete all data" now has its own *Reset*
  section directly below "Clear data set completely", with a note on how the
  two ways of deleting differ. "Bank data" is now called "Automatically import
  bank statements", "Data" is now "Data import". All existing jump addresses
  (`#settings-section_…`) keep working.
- **Handbook:** chapter 2 explains where the settings are (Personal or
  Administration) and in which order; the outdated paths via the "gear icon"
  and the never-existing "Basic settings" card are replaced by the real
  section and card names.
- **Switched-off modules without their cards:** when a module is off, the
  settings page only shows its switch and a note – for fees & SEPA (including
  the mandate legal text and the welcome email), invoices, donation receipts
  and the expense numbers. The table of contents marks it as "off". Saved
  details are kept.
- **Club details under "Club":** address, tax number, register and board are
  now in the *Club details* card of the *Club* section (previously "Details
  of the association on the invoice" under *Invoices*) and always visible –
  donation receipts need them too, so a club without the invoice module can
  still reach them. The jump address `#settings-section_rechnungen-angaben`
  keeps working.
- **Consistent saving:** module switches now take effect immediately
  everywhere (invoice module, cost centres, expense reimbursement, donation
  receipts – as the contributions module already did); if saving fails, the
  switch flips back. Everything else is saved by the button of its card, and
  only that card's fields: until now "Save" under club, display, receipts,
  bank statements or creditor ID also took along unsaved input from all the
  other cards of that group, and in the invoice cards saving one card
  discarded the input in the others.
- **Contributions module in the settings:** its switches ("Contributions"
  tab, self-service, switch to bank transfer) now save only themselves;
  until now they took along an unsaved creditor ID and account, and an error
  there made the switch fail. The *Direct debit: creditor ID and account* card
  only appears while the module is on.
- **"Advanced" in the invoice settings:** structured payment reference and
  e-invoice on finalizing as well as a custom tax note and the BIC sit
  collapsed under *Advanced*. The summary says which switches are on; if a
  field is filled in, the area is open.
- **Amounts in imports** are now read by one shared parser with fixed rules
  (CSV bank statement, CAMT.053, MT940, PayPal, XBUC, member CSV). What
  changes:
  - "1.234" in the CSV bank statement, XBUC and the member CSV now means
    1,234.00 EUR (previously 1.23 EUR). If both a dot and a comma occur, the
    last one is the decimal separator.
  - A trailing minus ("12,50-"), the typographic minus and the en dash
    ("–12,50") now count as negative; previously such amounts were partly
    read as positive.
  - Whole euros without decimals ("60," as in MT940, "12,-") stay readable.
  - Values with other text ("ca. 12,50", "12,50 S") are no longer accepted as
    an amount. In the CSV bank statement and in XBUC the import then stops and
    names the line or entry; previously the text was silently removed. An
    empty amount cell (such as a totals line) is still skipped.
  - CAMT.053 with a comma as decimal separator ("<Amt>12,50</Amt>"), which
    the standard does not allow but some programs produce, now stops the
    import and names the entry instead of being read.
  - In MT940 and the SEPA remittance information, "12.50" now means
    12.50 EUR (previously 1,250.00 EUR); banks write a comma there anyway.

**Security:**
- **GiroCode of an expense claim:** a line break in the account holder could
  make the GiroCode show a different IBAN and a higher amount. The account
  holder may no longer contain line breaks or control characters, and every
  GiroCode removes them from all free-text fields.
- **Backup from another Nextcloud:** backups now record which Nextcloud they
  were made on. If a backup comes from a different Nextcloud – including one
  reinstalled after a failure –, confirmed links between members and accounts
  no longer apply after the restore and have to be confirmed again. If the
  origin is missing, the links are kept, but the check and the report show a
  clear warning. In both cases the report lists every existing account and
  group that received a role. A backup of the same Nextcloud is restored
  unchanged (handbook 12.3).

**Fixed:**
- **CAMT import (e.g. CAMT.052 from VR banks):** if the counterparty name
  sits one level deeper (`<Cdtr><Pty><Nm>`, from version .08 on), the import
  showed the booking text, such as "Basislastschrift", instead of the name.
  Both forms are now recognised (#384).
- **Club logo:** uploading or removing the logo reloaded all settings and
  discarded unsaved input on the page.
- **CAMT.053 and MT940:** an entry with a missing or unreadable amount was
  silently dropped; the import now stops and names the entry.
- **Expense claims:** the account holder may not contain line breaks or
  control characters even in a draft.
- **Assigning a bank transaction:** a database error while loading the old
  booking could leave the booking in place when unassigning, or book twice
  when reassigning; the operation now aborts completely.
- **Raising the minimum of a contribution group** and changes to assignments
  run in one transaction: an error halfway leaves no partly raised group and
  no change without a history entry.

## [0.54.0] – 2026-11-17

**New:**
- **Treasurer's report and contribution confirmation as PDF** (#364): besides
  the print view, both are now available as a finished PDF file (PDF/A) with
  page numbers, repeated table headers and – for the treasurer's report –
  signature fields that stay together with the rest. The contribution
  confirmation can thus be downloaded in the member record and under *My
  contribution*. Optionally the app files the treasurer's report as a PDF in
  the report folder of the receipt storage when a fiscal year is closed
  (*gear icon → Fiscal year → File the treasurer's report*); if that fails,
  the year is closed anyway. The shared PDF foundation will later also serve
  the donation receipts.
- **Backup and migration** (#111): under *gear icon → Backup and migration*,
  administrators save the entire data set – bookkeeping, members, mandates,
  contributions, invoices, expenses, roles, change log and settings,
  optionally including receipts and documents – into a single file and
  restore it on the same or a different Nextcloud. The file is encrypted with
  a password of your choice (AES-256); without the password it cannot be
  opened. Restoring only works in an empty data set and only with the same
  app version; for that there is *Clear data set completely*, which – unlike
  *Delete all data* – also removes members, mandates and settings. Large
  backups can be picked from your own Nextcloud files instead of being
  uploaded. After restoring, a report lists missing files and users or groups
  that do not exist in the target; receipt storage, watch folder and the
  other folders have to be configured again in the target (handbook 12.3).
- **Annual fees** (#270): a contribution group can now state its amounts
  *per year* instead of *per month* (*Contributions → Contribution groups →
  Amounts apply*). A full contribution year then costs exactly the annual
  fee – €50 a year stays €50.00 instead of 12 × €4.17 = €50.04. Each group
  decides whether a partial year is prorated (annual fee × months ÷ 12,
  rounded to the cent) or the full annual fee is due. Dialogs, lists, "My
  contribution", receipt mails and the member import show and expect the
  annual fee for these groups; collection is once a year only. Existing
  groups keep their amounts per month.
- **Account reconciliation** (#159): on a cash account ("Accounts" tab) you
  can upload a bank statement and compare it row by row with the account.
  The app shows what is surplus in the app (entries recorded twice, for
  example), what is missing and what was dated in a different period, and
  for statements with balances it explains the difference to the account
  balance. It only compares – nothing is imported or stored. For everyone
  from the auditor role upwards; manual chapter 5.9.
- **Create previous period** (#349): under *Settings → Fiscal year* you can
  now also create a period *before* the first one. The list starts with the
  fiscal year in which the app was first opened; to post into an earlier
  year you previously had to know that it comes into being by itself with
  the first posting in it.
- **Import rules split transactions** (#163): besides the contra account, a
  rule can carry any number of **fixed shares** (account, amount, optionally
  a cost centre). On import these amounts go to their accounts and the rest
  to the contra account, then called the *remainder account* – say €10 of a
  membership fee to the youth department, €5 to the tennis department, the
  rest to the main club. If a transaction is smaller than the shares
  combined, it stays unassigned and is reported instead of being posted
  wrongly. For such rules, the suggestion under *To assign* opens the
  *Split transaction* dialog already filled in. Manual chapter 4.1.
- **CAMT.052 and ZIP archives in the bank statement import** (#359): besides
  CAMT.053, the import now also reads CAMT.052 reports, which some banks offer
  instead of CAMT.053. Statements bundled as a ZIP archive, e.g. one file per
  day, can be imported directly or dropped into the watch folder; the app
  reads every file in it. Manual chapter 3.2.
- **Save expense claims as drafts** (#356): under *My area → Expenses*,
  **Save as draft** keeps an incomplete claim, even without an amount,
  receipt or declaration, so it can be completed and submitted later. Only
  the member sees drafts; administrators learn about a claim only once it is
  submitted. Manual chapter 4.6.
- **Correct expense claims during review** (#353): administrators can correct
  the amount of a claim, with a reason, before it is fully approved. The
  original and the new amount stay traceable in the history, the member is
  notified by email, and approvals already given lapse. Manual chapter 4.6.
- **Claim travel expenses** (#353, stage 1): under *My area → Expenses*,
  members use **Claim travel expenses** to settle a trip: destination, start
  and end, and the items travel costs (means of transport, route, optional
  distance, amount) and parking fees. The actual costs are reimbursed; the
  app calculates the total from the items. Receipts are optional. The claim
  goes through approval and payment like an expense claim, can be saved as a
  draft, and correcting the amount leaves the submitted items unchanged.
  Daily allowances, mileage rates and overnight stays will follow later.
  Manual chapter 4.6.
- **Invoice PDF as the payment's receipt** (#366): when an incoming payment is
  assigned to an invoice – on import, via the chip in *To assign* or with
  *Record payment* – the app attaches the invoice PDF as a receipt to the
  payment booking, for partial payments to each one. The file is only linked
  and stays in the invoice folder, which does not need to be inside the watch
  folder. Manual chapter 15.6.

**Fixed:**
- After importing a bank statement, *Entries → All entries* shows the
  entries booked by import rules right away, including splits and cost
  centres; before, they only appeared after switching tabs (#358).
- Treasurer's report: the signature lines no longer end up alone on a new page;
  they move together with the *Completeness* section (#361).

**Changed:**
- Treasurer's report: every printed page shows "Page n of m" at the bottom (#362).
  Chrome and Edge support this; Firefox and Safari still print the report
  without page numbers.

## [0.53.0] – 2026-11-12

**New:**
- **Cost centres on the entry line** (#7, optional, switched off by
  default): an amount on an income or expense account can be allocated to
  one or more cost centres – €1,000 equipment, of which €600 seniors and
  €400 under-19s, in one entry on one account. Switch it on under
  *Settings → Cost centres*; create cost centres under *Reports → Cost
  centres → Manage cost centres*. The "Cost centre" field is available in
  the entry dialog and in "Split…" for a bank transaction; entering one is
  always optional. The new report *Reports → Cost centres* shows income,
  expenses and result per cost centre by account, plus "Without cost centre"
  and the reconciliation with the account balances, also as a print page and
  CSV. With the feature on, the journal export gets a last column
  "Kostenstellen". Reporting groups and
  spheres are unchanged. Manual chapter 5.8.
- **Cost centre on import rules** (#331): a rule can set a cost centre in
  addition to the contra account. When it applies during import, or its
  suggestion is accepted, the whole amount belongs to that cost centre. If
  the default cannot be applied (cost centre inactive, contra account
  carries none), the transaction is assigned without a cost centre as
  before.
- **Cost centre required** (#334): new switch on an income or expense
  account. The entry dialog and the split dialog then remind you of the cost
  centre with the amount not yet allocated – saving stays possible – and the
  *Cost centres* report lists "Mandatory accounts with an open amount", also
  on the print page and in the CSV.
- **Cost centres on invoices** (#332): every invoice item can carry a cost
  centre. When a payment is booked – by bank transaction or in cash – the
  revenue per revenue account is distributed proportionally across the cost
  centres of the items. Copies, cancellations and recurring invoices take
  them over; in the batch import the "Kostenstelle" column means the real
  cost centre when the feature is switched on.
- **Cost centres for expense claims and SEPA collection** (#333): the
  dialog "Umsatz einer Auslage zuordnen" asks for the cost centre. Every
  contribution group can carry a default cost centre; bulk credits,
  returned debits and single incoming payments are booked with it.
- **Budget per cost centre** (#335): planned values for income and
  expenses can be stored per cost centre and financial year (button
  "Budget planen" in the cost-centre report). Report, print page and CSV
  show plan, actual and variance.
- For existing installations nothing changes unless you switch it on: no new
  column in the journal export, no new field, no new report. If the feature
  is switched off again, the allocations stay saved.
- **Club currency** (#202): selectable under *Settings → Club* – euro, CHF,
  GBP, DKK, SEK, NOK, PLN or CZK. The sign follows every amount in the
  interface, reports, exports, invoices and emails; the number format stays
  German (`1.234,50 CHF`). Bank statements without a currency take the club
  currency.
- SEPA direct debit and GiroCode exist only in euros: in other currencies
  mandates, the direct debit run and the SEPA settings are hidden and
  blocked. Switching away from the euro is blocked while mandates are in
  force, a released collection is waiting to be submitted or assignments are
  still paid by direct debit.
- **Structured report, visual view:** next to the template there is a
  "Table | Visual" switch. The view shows the same template as key figures,
  traffic lights and bars: budget and actual for income, expenses and result
  with time-proportional budget and linear forecast, the status of the
  accounts, the largest overruns and shortfalls, a **trend** chart
  (cumulative actual per month with a budget line) and the "Breakdown by
  template". "As of" (a month or all entries) and "Compare against" (full plan
  or time-proportional) are selectable. The choice between Table and Visual
  is remembered in the browser and is part of the link (`view=visual`); the
  browser also remembers the comparison basis. Administrators set the
  status thresholds club-wide under *Settings → Status in the structured
  report*. In the visual view "Print / PDF" opens a print-ready page that is
  also readable in black and white. Clicking an account without sub-accounts
  in the breakdown or in the deviation lists jumps to the bookings list
  filtered to that account; the list's account filter is now part of the
  link (`account=`). The table, its print and its CSV stay unchanged.
- **Date filter in the bookings list** (#328): The fields “From” and
  “To” narrow the journal to a range of booking dates, both days
  included; each field works on its own, and the cross next to them clears
  the filter. The range is part of the link like the account filter
  (`from=`, `to=`). The jump from the visual view of the structured report
  sets “To” to the last day of the chosen snapshot month, so the list adds
  up to the figure that was clicked. With “Current” it stays unfiltered.
- **Account filter “incl. sub-accounts” in the bookings list** (#326): when
  the journal is filtered to an account that has sub-accounts, a checkbox
  next to it also shows the bookings of all sub-accounts at any depth; in
  the link this is `sub=1`. In the visual view of the structured report
  parent accounts are therefore links too – in the breakdown and in the
  deviation lists – and the list adds up to the figure that was clicked. If
  a row does not count the sub-accounts because they sit in another section
  of the template, the jump filters the account alone.

**Fixed:**
- **A contribution-free assignment stopped the daily claim run:** With an
  assignment at a monthly contribution of 0 € (for example a group
  “Dormant”), the run aborted there – every assignment after it got no claim
  that day or on any following day. The run now records the contribution-free
  period as intended and carries on; the next run catches up on the claims
  that were missed.
- **A duplicate account number ended in a server error** (#327): Creating
  an account with a number that was already taken, or changing an account to
  such a number, answered with “Internal server error”. The app now says
  that the account number is already in use, and the dialog stays open with
  what was entered.
- **Print page of the visual structured report** (#329): In the breakdown, a
  heading or an account with rows below it is no longer the last line of a
  page while its rows start on the next one. The header row of the table
  stays on one line (“Ist zu Plan” used to wrap with large amounts).

## [0.52.0] – 2026-11-09

**New:**
- **Test sending** of invoices and reminders ([#216](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/216)): "Send test to me" sends
  the email with "[TEST]" in the subject to your own address. The invoice stays
  unchanged. Drafts: "Test send …" with a preview PDF.
- **Accounts:** short name and description ([#201](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/201)). The short name appears in
  selection lists, the journal and the account tree; reports show the full name.
- **Long club names on invoices** ([#238](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/238)): optional "Name on invoices" and
  "Account holder"; the PDF wraps long names cleanly.
- **Mobile:** compact header that collapses when scrolling; the booking list
  gets much more room.

**Changed:**
- **A member's link to a Nextcloud account** only counts once the member has
  confirmed it via an email link; existing links stay confirmed ([#295](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/295)).
- **Direct debit run:** items with a revoked or suspended mandate show up as a
  deviation; submitting then requires confirmation ([#302](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/302)).

**Security:**
- Several smaller safeguards ([#295](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/295)–[#307](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/307)): roles of deleted users and
  groups expire, closed years stay locked, anonymisation is complete, a direct
  debit run cannot be released twice, uploads and imports are limited against
  manipulated files.

**Fixed:**
- Nextcloud's **integrity check** reported an extra file in
  `vendor/horstoeko/invoicesuite` after the first e-invoice; the package now
  includes it.

**Update note:** migrations run automatically (new columns for accounts and
account links, an index for the direct debit run).

## [0.51.0] – 2026-11-06

**New:**
- **Expense claim number** (`AUSL-2026-0012`): assigned on submission, part of
  the transfer's payment reference, shown in "My area" and searchable. The
  pattern is configurable under *Settings → Expense reimbursement*; existing
  requests are numbered retroactively.
- **Prepare transfer:** Girocode and copyable details. "Transfer completed"
  only notes it and can be reverted.
- **Assign a bank transaction to a claim:** under *To assign*, the chip
  "✓ Expense claim …" recognizes the number (or IBAN and amount); otherwise
  "Assign to expense claim…". Books to the expense account and pays out, with
  no double booking.
- **Revert payout:** restores request, open item and receipts; also applies
  when the booking is deleted.
- **"Open expense claims" tile** on the overview.
- **Dutch** ([#279](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/279)): the whole interface and emails to members.
- **Receipt preview:** "Take over receipt" sits next to the file name
  ([#281](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/281)). Saving without a receipt asks first while a file is still in the
  preview: *Take over and save* · *Save without receipt* · *Back*.
- **Nextcloud 35** is supported (Nextcloud 33 to 35).

**Changed:**
- "Book payout" is now "Book without bank transaction" (cash payments).
- Emails to accounts in a language without a translation (e.g. French):
  English instead of German. `de_AT` and `de_CH` stay German (formal).
- Manual and audit guide: anyone whose language is not German gets the English
  version.
- The six daily background jobs may slip into the maintenance window.
- "New" menu, colors and consent page follow Nextcloud standards
  ([#265](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/265)); settings use `IAppConfig`/`IUserConfig` ([#262](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/262)).

**Security:**
- **Password required** for "Delete all data", granting or revoking roles, and
  the xbuc import with "delete everything first" ([#260](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/260)).
- **Another user's home:** receipt storage, watch folder and the folder picker
  in another user's home can now only be chosen by a Nextcloud administrator.
  Folders already saved stay valid; changes appear in the audit log.
- **Error messages:** file paths, SQL and mail server texts go to the log
  only; the browser shows a generic message ([#261](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/261)).
- **Mandate consent page:** invalid and expired links are now actually
  throttled ([#259](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/259)).

**Fixed:**
- **Package 0.50.0 incomplete** ([#269](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/269)): GiroCode, e-invoice and reading
  receipt PDFs did nothing because library code was missing from the tarball.
  The release now checks every autoloader reference.
- **`occ` crash on Nextcloud 34** ([#268](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/268)): the bundled `symfony/console` 7.4
  overrode the server's (failure in commands of other apps, e.g. Collabora).
- **"Today" in club time instead of UTC** ([#263](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/263)): between 00:00 and 02:00
  German time, "today" was still yesterday – in due dates, overdue status,
  cut-off dates, default dates, mandate signature date and "Created on".
  Dunning deadlines count from the club day of sending; the consent note shows
  date, time and time zone.
- **Account form:** Nextcloud settings for new accounts (required email,
  generate ID, invitation) caused an error 500 after being toggled ([#262](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/262)).
- **Switching periods quickly:** a late response overwrote the receipt counts
  and transactions of the new period ([#255](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/255), [#256](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/256)).
- **Receipt suggestions** stayed outdated after an invoice payment or a
  re-booking in the account statement.
- **Previews** (imports, bulk invoices, assignment, due-date plan) triggered
  "changed by another person" in other open browsers ([#250](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/250)). Your own
  change was loaded a second time after saving ([#251](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/251)).

**Improved:**
- **Startup:** main file 3.5 → 1.9 MB (−46 %); rarely used tabs, dialogs and
  charts load only when opened. Initial values and translations arrive with the
  page ([#257](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/257), [#264](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/264)).
- **Booking list:** 200 rows per step ("Show more bookings"), unchanged rows
  are not redrawn ([#254](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/254)).
- **After saving:** journal, balances and periods reload in parallel instead of
  one after another ([#251](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/251)).
- **Open items:** only the selected status is loaded, counters come from the
  database. **To assign:** only open transactions. **Account statement and
  receipt counters:** only the selected period ([#255](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/255)).
- **Task list:** 11 instead of 70 database queries per call (test instance); on
  window focus at most once per minute ([#252](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/252)).
- **Watch folder:** folder scan cached for up to 5 minutes, fewer PDF reads per
  request ([#256](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/256)).

**Update note:** migrations run automatically (numbers for existing expense
claims, new database indexes).

## [0.50.0] – 2026-11-01

**New:**
- **Bulk invoices:** *Invoices → Import from spreadsheet* creates one draft
  invoice per recipient from an XLSX or CSV file. The preview shows errors per
  row. Then finalize all, email them, or print a list. See manual 15.15.
- **Invoice numbers with month:** new placeholder `{MM}`; the counter can
  restart at 1 every month.
- **Expenses like the paper form:** invoice number, supplier, account holder
  and a mandatory declaration. Several invoices via "Submit and add another".

**Changed:**
- Receipt preview: e-invoices open without the attachments sidebar.
- "Latest bookings" shows receipt suggestions and paperclip like the booking list.

## [0.49.0] – 2026-11-01

**New:**
- **Expense reimbursement:** Members submit an expense they paid privately,
  with a receipt, under *My area → Expenses*. At least N different
  administrators approve it under *Bookings → Expenses* (N and the switch are
  in the settings, 2 by default; nobody can approve their own request). The
  last approval creates the open item "Expense – to be paid"; "Book payout"
  opens the posting dialog and attaches the receipts. A rejection is
  immediate and final; hash-chained history; emails to administrators and
  member. See manual 4.6.
- **Have the mandate text confirmed again:** Under *Settings → Mandate legal
  text* a card shows who has confirmed the current version. "Send for
  reconfirmation …" sends everyone else a link; one click confirms, the
  mandate stays unchanged. Also for a single member from the member record;
  the self-service shows "Mandate text updated". Paper mandates can be
  confirmed electronically this way too.

**Changed:**
- "My contribution" is now called **"My area"** (sub-tabs "Contribution" and
  "Expenses").
- A paper mandate confirmed electronically counts as having proof.

## [0.48.0] – 2026-10-31

**New:**
- **Receipt suggestions from the watch folder** ([#222](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/222),
  [#229](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/229)): The app
  reads the files in the watch folder in the background (file name, PDF text
  layer and ZUGFeRD/XRechnung data; photos by file name only) and suggests
  matching receipts. "Certain" means invoice number and amount match, and
  unambiguously so; "possible" means only the invoice number, or amount and
  date. In the posting dialog, the "Pick from folder" side panel shows a
  "Suggestions" section with the reasons, and one click takes the receipt
  over. In the posting list, an icon marks postings without a receipt that
  have a suggestion; "Assign n receipts" links all certain suggestions at
  once after confirmation. Nothing is ever linked without confirmation.
- On the desktop, the "Pick from folder" side panel in the posting dialog
  remembers whether it was open last time ([#230](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/230)).

**Fixed:**
- If a new posting was opened before the accounts had loaded, "Cancel"
  wrongly asked "Discard changes?".

**Documentation:**
- The manual explains that one parent folder is enough as the watch folder,
  because subfolders are scanned too ([#223](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/223)).

## [0.47.0] – 2026-10-31

**New:**
- **Receipt preview next to the receipt picker** ([#231](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/231)):
  On the desktop, clicking a file in the watch folder shows it right next to
  the list instead of in a new tab – PDFs in the browser's viewer, images as
  images. In the posting dialog, form, list and preview sit side by side, so
  invoice and posting can be compared. Choosing a receipt for a bank
  transaction or for several postings shows at the top what the receipt is
  for. The file being viewed is highlighted in the list, ↑/↓ move on. In a
  narrow window the preview takes the place of the list; on mobile it still
  opens in a new tab.

**Changed:**
- In the "Receipts in the watch folder" dialog and when choosing a receipt
  for a bank transaction or for marked postings, "Close" or "Cancel" and
  "Apply" now sit at the bottom right of the dialog on the desktop, like in
  the other dialogs, instead of below the file list.

**Fixed:**
- Posting dialog on phones: "From folder…" lines up with "Take photo" and
  "File…" instead of sitting slightly lower.

## [0.46.0] – 2026-10-30

**New:**
- **Tidy up the receipt folder**: in the watch folder inbox, open receipts and
  folders containing open receipts get a checkbox, plus "select all open"
  (respects the search) and shift-click for ranges. "Move to…" puts the
  selection into a subfolder of the watch folder, e.g. `_Clarify`, optionally
  creating it. Files with the same name get a number instead of being
  overwritten, assigned receipts stay put, and every move is recorded in the
  audit log.
- **Find duplicates**: the new "Duplicates" view groups files with identical
  content and marks each copy as *assigned*, *keep* or *can go*. If copies hang
  on different postings, the app warns "possibly booked twice". "Select all
  'can go'" and "Move to… `_Duplicates`" collect the redundant copies; deleting
  happens in the Files app – the app itself never deletes anything.

**Changed:**
- **Invoice storage folder** (#212): the field now has the folder picker known
  from receipts and SEPA mandates. Below it, the storage user and the full path
  down to the year folder are shown – the path starts in that user's home, not
  in your own. Previously, a path without the shared folder in front silently
  created a second folder with the same name.
- Notifications (toasts) use Nextcloud's new, accessible presentation and still
  appear at the top right.

**Fixed:**
- The **bank statement watch folder** no longer moves receipts to `fehler/`
  (#220). The statement import leaves PDFs and images alone; the settings now
  also detect when the statement and receipt watch folders are the same or
  nested folders even though they are entered for two different users (via a
  share).
- With stacked dialogs, **Escape** now only closes the topmost one – also during
  the opening animation. Previously, e.g. Escape in the revocation dialog could
  close the member record underneath as well.

## [0.45.1] – 2026-10-29

**Changed:**
- **Bank details on invoices without a detour through the settings** (#215).
  If no account for payment details and GiroCode is chosen, the app uses the
  SEPA direct debit account, otherwise the only cash account with an IBAN. A
  club with one current account only needs the IBAN on the account in the
  chart of accounts – which a bookkeeper may enter, too. If the IBAN is
  missing, the "bank details" checklist item leads straight to editing the
  account; it only goes to the settings ("Steuer, Zahlung und Texte" card) when
  several accounts have an IBAN. The checklist only counts the bank details as
  done once the account has an IBAN.
- **Sortable invoice list** (#213): clicking a column heading sorts the table,
  a second click reverses the order.

**Fixed:**
- The **finalize invoice** dialog showed fulfilled recommendations with a green
  check but with the wording of the problem – e.g. "the club name lacks the
  suffix "e. V."" although it was entered correctly. Recommendations now only
  appear while they are open (#214).

## [0.45.0] – 2026-10-28

**New:**
- **Emails in the club's name** (#205). All emails the app sends (invoices,
  dunning letters, pre-notifications, mandate confirmations, receipts, welcome
  emails) show the club name as the sender and in the footer instead of the
  Nextcloud's name; the club logo appears at the top (embedded, no remote
  images). If a club email is set, replies go there. The sender address stays
  the one from the Nextcloud mail settings. Without club details nothing
  changes.
- **Invoice editor checklist with links** (#204). Open items lead to where they
  can be fixed: club details, tax number, VAT accounts and bank account to the
  settings (administrators only), recipient, delivery date, line items and tax
  note to the field in the editor.

**Fixed:**
- A **SEPA mandate** confirmed via the email link showed "Proof: missing" with
  a warning marker. The logged consent is the proof; the row now says
  "electronic consent" (#153).
- **Invoice PDF:** "TCPDF ERROR: Could not include font definition file:
  dejavusans" when another app had loaded its own TCPDF copy first. The fonts
  now always come from the app itself (#206).

## [0.44.0] – 2026-10-28

**New:**
- **Copy to the board.** Under Settings → Invoices → *Dunning* the administrator
  enters the board's email address. The **Mail copy to board** switch sends every
  dunning email additionally as a blind copy to it, in the automatic dunning run
  too. The "Send invoice by email" and "Send reminder" dialogs show a **Copy to
  board** switch when an address is stored (preset from the setting for
  reminders). The recipient does not see the address.
- A **draft** shows "ENTWURF" in the PDF heading, at the invoice number and in
  the payment reference.

**Changed:**
- **Invoice PDF:** more even spacing (the subject follows the information block
  instead of sitting at a fixed 98 mm, room between introduction, table, total
  and notes), the discount column only appears when a line has a discount, the
  footer is untangled (columns, bold headings, centered page number) and the
  sender line no longer sits on its rule.
- **Date and time follow the locale.** Timestamps (invoice history, audit log,
  plan snapshots) show in the person's locale and time zone instead of a raw UTC
  value; plain dates follow the locale (31.01.2026, 31/01/2026 for en_GB).
- **Settings → Invoices reorganized:** invoice numbers sit under "Tax, payment
  and texts", followed by item templates and dunning (deadlines only). All email
  texts (invoice and dunning stages) and the board copy are grouped in the new
  "Emails and templates" card.
- **Invoice editor and details:** spacing smoothed (header, total, data,
  document list), item fields labelled on phones, empty discount rows hidden in
  the card view, and the amount no longer runs under the close button.

## [0.43.0] – 2026-10-27

**New:**
- **Hints while writing invoices:** the editor warns under "Please note" when a
  line is on an account of the non-material sphere (donations and genuine
  membership fees are not invoiced) or a registered association has no "e. V."
  in its name. Neither prevents finalizing. Plus an optional **note on
  non-profit status** in the invoice footer (Settings → Invoices).
- "Delete all data" now states explicitly that all invoices including their
  PDF and e-invoice are deleted too, and reminds of the eight-year retention
  period (back up the receipts ZIP first).
- **Invoice module (optional).** The association issues invoices in its own
  name: *Invoices* tab, turned on under Nextcloud settings → Vereinsbuchhaltung
  → Invoices. Recipients come from their own master data or from the members;
  an invoice has several line items with quantity, unit, price, discount and
  revenue account, plus service date or period and the notice for small
  businesses (section 19 UStG) or tax exemption. The draft saves itself;
  **finalizing** (administrators only) checks the mandatory details under
  section 14 (4) UStG, assigns a consecutive number (`RE-2026-0042`, pattern
  and counter configurable), creates the open item and generates the PDF
  (PDF/A-3b with GiroCode, stored as a file with its SHA-256). Corrections are
  made with a **credit note** from its own number range.
- **Payment matching for invoices.** The bank statement import books a payment
  whose reference contains the invoice number (also `RE 2026 0042`) and whose
  amount matches exactly on its own (cash account to revenue account, with the
  invoice number as document reference; can be turned off). Everything else is
  suggested in *Entries → To assign* as a "✓ Invoice …" chip – by number, by
  amount and name, or by amount alone. **Partial payments** are spread to the
  cent over the revenue accounts, **cash payments** can be booked directly,
  and every payment can be reverted.
- **Invoice by email** with the PDF attached, template with placeholders.
  **Duplicate** copies an invoice as a new draft.
- **Standard taxation for invoices.** Besides small businesses, associations
  can show VAT: tax rate per line item (19 %, 7 %, 0 %, exempt), totals per
  rate, default by sphere of the revenue account. Payments are spread to the
  cent over revenue and VAT accounts.
- **E-invoice.** For every finalized invoice you can create **ZUGFeRD** (EN
  16931, PDF with embedded XML) or **XRechnung** (CII or UBL, credit note
  document for cancellation invoices). The app suggests the format by recipient
  type, lists missing mandatory details (Leitweg ID, contact, bank details),
  checks every XML against the schema, stores it unchangeably with a checksum
  and attaches it to the email on request. It is built on the library
  `horstoeko/invoicesuite`; in CI the official KoSIT validator checks the sample
  invoices against XRechnung 3.0.
- **Line item templates.** Create recurring services once (unit, price,
  revenue account, tax); the editor inserts them as a copy.
- **Recurring invoices.** A plan creates drafts at an interval (monthly to
  yearly) and, if you want, finalizes and sends them. Placeholders `{monat}`,
  `{jahr}`, `{quartal}`, `{zeitraum}`; pausing and an overview with the last
  run and errors.
- **Dunning for invoices.** Payment reminder, 1st and 2nd dunning letter as
  a PDF with a GiroCode for the remaining amount, by email, with deadlines and
  texts in the settings. Dunning stage and "Dunning due" in the list; on
  request the daily background job dunns by itself (off by default).
- **RF reference (ISO 11649)** on the invoice and in the GiroCode; the bank
  matching recognizes it as the most reliable feature.
- **Audit:** the receipts ZIP contains the invoices with documents, an
  overview (CSV) and checksums.

**Changed:**
- **Minimum version: Nextcloud 33 and PHP 8.2.** Nextcloud 31 and 32 are past
  their end of maintenance; the PDF library of the invoice module requires
  PHP 8.2. The release package now contains TCPDF (LGPL-3.0, trimmed to the
  fonts that are needed) and `horstoeko/invoicesuite` (MIT) for the e-invoice.
- Open items that belong to an invoice can no longer be paid or deleted by
  hand in *Entries → Open items*; that happens through the invoice.
- **Tables on phones:** lists with many columns (invoices, financial plan,
  contribution groups, cost centres, rules, periods, permissions, spheres,
  structure, invoice lines, invoice templates) show as cards with column
  labels below 640 px instead of scrolling sideways. On larger screens tables
  are never narrower than readable; the member list scrolls sideways instead
  of squeezing the name column.

**Fixed:**
- **Settings unified.** All on/off settings (Contributions tab, self-service,
  invoice module, automatic matching, e-invoice, dunning, return-debit fees,
  mandate notice, collection-file storage, statement folder) are now identical
  switches with a short name and an explanation below; before, switches and
  checkboxes were mixed. The contributions switches sit in their own
  "Contributions module" card and take effect immediately. The statement
  folder has a real switch instead of "leave the user empty".
- **Dunning and email texts:** next to subject and text there is a **Use default
  text** button that copies the (so far only grey) default text into the field
  so you can edit it.
- **The "Show the Contributions tab in the main navigation" switch works
  again.** The tab stayed visible as soon as members existed, even with the
  switch off. An explicit setting now wins; only while the switch was never
  set does the tab appear with the first member. Member data is kept when the
  tab is hidden.

## [0.42.0] – 2026-10-25

**New:**
- **IBANs encrypted in the database.** The bank details of members and payers –
  on mandates, amendments and collection items and the counterparty accounts
  of bank transactions – and the search values of the assignment rules are now
  stored encrypted in the database (AES-256-GCM, key derived from the `secret` in
  `config.php`). A database dump or backup no longer reveals them. The update
  encrypts existing data once; nothing changes in the app. **Important for
  backups:** without the matching `config.php` the IBANs can no longer be read
  after a restore (handbook 12.3 and 13.13).
- **One receipt for several entries at once** – with a watch folder set up.
  Under *All entries*, the journal on desktop now has a selection column at
  the front; shift-click selects a range, the box in the header takes all
  entries shown. "Assign receipt…" in the bar below the list opens the
  folder, and the chosen file is then attached to every selected entry – for
  example a collective invoice or an annual contract. Links that already
  exist are skipped; entries of closed fiscal years cannot be selected.
  Together with "no receipt only" and the search, this quickly finds all
  entries that still lack a receipt.

**Changed:**
- **Schedule without "offset" and "period index".** The collection day now
  reads as a sentence – "Collection 14 days after the start of each period" –
  with the periods of the contribution year listed below, each with its
  collection date and weekday, updating as you type. A custom date for a
  single period is picked as a date instead of a period index with an offset.
  Dates that would overtake the previous period or fall outside the
  contribution year are reported before saving, with both dates. Intervals
  without members are collapsed. The schedule opens as its own dialog
  instead of below the timeline and pages through the contribution years.
- **Deadlines before the collection as a timeline.** The schedule and the
  settings show on a real date when the claims are created, the
  pre-notification goes out and the run should be released. The fields in
  the settings are named after what happens ("Claims are created",
  "Pre-notification to members", "Release the run by").
- **The app loads faster.** The app's JavaScript bundle is about half its
  previous size (main page 5.4 → 2.8 MiB, settings 4.0 → 1.4 MiB) because only
  the Nextcloud building blocks actually used are shipped. Noticeable on the
  first open after the update and on slow connections.

**Fixed:**
- **Schedule also checks years without 29 February.** A date that only
  overtakes the next period in non-leap years (such as February 28 days
  after the period start, March on the first) used to be accepted.

## [0.41.2] – 2026-10-24

**Fixed:**
- **Special characters from the xbuc import** (issue #112). Multiply encoded
  umlauts such as `M&amp;#252;ller` are now read as "Müller" instead of
  `M&üller`. The update repairs booking texts, document numbers and account
  names already stored with such codes once – in closed fiscal years too,
  since only the spelling changes, never amount, account or date. Every change
  is listed in the audit log with the old and new text ("Special characters
  repaired"). Re-importing a file that was already imported does not create
  duplicates because of this.

## [0.41.1] – 2026-10-24

**Fixed:**
- **Creating a Nextcloud account failed with "Password confirmation is
  required"** (issue #150). Like the user management, Nextcloud requires a
  recently confirmed password for this; the app now asks for it when needed.
  Cancelling the dialog leaves the member record or the admission dialog open
  and unchanged.
- **Statements with an account number instead of an IBAN end up on the right
  cash account** (issue #154). The app matches MT940 statements with "bank
  code/account number" (in either order) and CSV files with a bare account
  number via the IBAN on the cash account. Once a cash account has an IBAN, a
  transaction that matches none or several of multiple bank accounts is no
  longer silently posted to the first bank account; the app explains what is
  missing, and the import preview points it out beforehand. Without any IBAN
  on file, nothing changes.

**Changed:**
- **The schedule shows the collection day as a date** (issue #149): next to
  each offset it says what it results in, e.g. "on day 15 of each month" for
  offset 14.

## [0.41.0] – 2026-10-23

**New:**
- **Change the payment method later.** "Change fee" now also offers the
  payment method. Individual members can be switched from direct debit to bank
  transfer and back without ending and re-creating the assignment. The switch
  takes effect at once; there is no lock window: a collection already
  announced is dropped, the claim stays open, and the next daily run sends the
  payment request with GiroCode. Only a run that has already been released is
  still collected. An existing mandate stays valid and is simply no longer
  used. The member gets the change confirmed by email, and the assignment
  history records it.
- **Self-service: members switch to bank transfer themselves.** A new toggle
  in the basic settings (off by default, requires the "My contribution"
  self-service) lets members switch their payment method there from direct
  debit to bank transfer – in this direction only. Switching back to direct
  debit is done by the board via "Change fee". Receipt email and activity
  entry as for amount and interval changes.

**Changed:**
- **"Change fee" for bank-transfer payers.** Preview and receipt email name
  the next due date ("due on …") instead of a first collection.

**Fixed:**
- **Member list: fee total for the selected period.** The summary row only
  projected today's running fees to twelve months and ignored the period
  selector – assignments starting in the future were missing even when that
  future year was selected. It now sums the fees of all assignments within the
  period selected above and names it ("… in 2027"); with no financial year
  selected, the next twelve months from today apply.

## [0.40.0] – 2026-10-19

**Changed:**
- **Entry dialog: receipt picker next to the form.** "Pick from folder" no
  longer opens a second dialog; the entry dialog widens and shows the watched
  folder as a side panel, so date, amount and text stay visible while picking
  (on mobile the picker replaces the form until it is closed).
- **Entry dialog: Save and Cancel always visible.** The button bar sticks to
  the bottom; a shadow shows that there is more content below.
- **Receipts are stored on save.** For existing entries too, attached files
  and files picked from the folder are only uploaded or linked when you click
  "Save"; until then they are listed as pending and closing asks first.
  Likewise, unlinking or deleting a receipt only takes effect on save – until
  then it is shown struck through and can be restored with "Undo".
- **Comment as popover.** The comment icon in the entry list and account
  statement shows the comment in a popover on hover (or keyboard focus)
  instead of a tooltip.

**Added:**
- **Unsaved changes warning.** Closing the entry dialog with changed fields or
  receipts not yet uploaded asks whether to discard the changes.

**Fixed:**
- The icon in the "Pick from folder" button was still misaligned.

## [0.39.0] – 2026-10-18

**Changed:**
- **Structured report: manage templates freely.** The app creates the two
  formerly built-in templates as ordinary templates the first time the tab is
  opened – they can now be edited and deleted directly. "More actions → Add
  standard templates" brings them back in their current version. New is "New
  template" to start from scratch (all accounts with budget, actual and
  balance). Saved print or CSV links to the former built-in templates
  (`template=builtin:…`) no longer work; the interface then selects the first
  existing template.

## [0.38.0] – 2026-10-17

**New:**
- **Structured report by template** (Reports → Structured report): the same
  budget and postings, structured by a template – with a print page and CSV
  export. Built in are "Budget by title groups (funding body)" (income and
  expenses, each split into the non-profit area and the projects per title
  group) and "Result by area and project" (non-profit area, then income,
  expenses and difference per project). Own templates are created as a copy:
  sections, grouping levels, columns (budget, actual, actual − budget, also
  for earlier periods) and groups can be set freely without changing accounts
  or analysis groups. Accounts no template covers appear under "Accounts not
  covered", so the grand total always matches the financial plan.
- **Financial plan with a comparison period** (#114): for every account the
  financial plan shows the value of another period – the previous year's
  actual by default, switchable to its plan – together with the change in
  euros and percent. The total tiles, the print view (then in landscape)
  and the CSV export (three columns at the end) use the comparison too.
- Inactive accounts are marked "inactive" in the financial plan and no
  longer get a budget field unless they already have a budget.

## [0.37.0] – 2026-10-17

**New:**
- **Financial plan as a tree:** budget and actual are summed over the account
  hierarchy. When the budget sits on a summary account and entries are posted
  to its sub-accounts, those entries count towards the summary account – an
  overrun is visible at a glance. The financial plan opens expanded down to
  the budget level, can be fully expanded or collapsed and filtered to "Only
  items needing attention" (expenses over budget, entries without a budget,
  budget conflicts). Budget snapshots are shown as a tree, too.
- **One budget level per branch:** once an account has a budget, its parent
  and sub-accounts are locked for further budget figures ("Budgeted on …").
  Older double budgets are marked as budget conflicts and can be resolved by
  setting one of the figures to 0.
- **Budget vs. actual as a print page** for the board, down to the budget
  level, to a fixed level or complete; items needing attention are marked
  with symbols that remain readable in black and white.

**Changed:**
- **Financial-plan CSV export:** new columns level, budget Σ, actual Σ,
  difference Σ and status – **the column order has changed**. If you process
  the file in your own spreadsheet, adjust the column mapping.
- **Treasurer's report: budget vs. actual down to the budget level.** When
  the budget sits on a summary account and entries are posted to its
  sub-accounts, the treasurer's report now shows one row with plan and actual
  including the sub-accounts – instead of the budget against €0 and the
  actual against a €0 budget on separate rows. Income and expenses are listed
  separately, items needing attention carry the same marks as the
  financial-plan print. Totals and the result are unchanged (#139).

## [0.36.2] – 2026-10-13

**New:**
- **Comments on entries:** The entry dialog can hold a note on the entry,
  e.g. for a later review or the audit. It is not part of the posting itself
  and therefore stays editable in a closed fiscal year; every change is
  recorded in the change log. In the lists an icon shows the comment as a
  tooltip; on mobile it appears on the card.
- **Account sheet as CSV and print view:** The account statement in the
  Accounts tab can be exported for the selected period – with the balance
  carried forward, running balance and a totals row, optionally including
  sub-accounts.
- **Sortable account statement:** Clicking a column header sorts the table;
  each row keeps its running balance.

**Improved:**
- Long account names in the account list show the full name on hover.

**Fixed:**
- "Pick from folder" in the entry dialog: on the first open after loading
  the page, the entry dialog kept pulling the focus out of the popup's search
  field, so typing went nowhere. The entry, account, import, split, help,
  setup and "What's new" dialogs now also reliably take the focus every time
  they open.

## [0.36.1] – 2026-10-11

**New:**
- **"Nextcloud account?" column in the member list:** "Yes" for a linked
  account, "Link suggestion …" when exactly one account carries the member's
  email address, otherwise "No".
- **Create a Nextcloud account when admitting a member:** "Admit member" can
  ask for the details of the user management (account name, password or
  invitation by email, groups, storage, language); it can be done later in the
  record. Only administrators and group administrators see the section.
- **Welcome email:** A template in the settings ("Welcome email") can be sent
  when admitting a member and from the record to the member's email address –
  independent of the Nextcloud account, adaptable for the individual case.

**Changed:**
- **Change bank details (My contribution):** The first choice now reads "Same
  account holder, only the IBAN has changed".
- **Default fee setting removed:** The setting is gone; amount and interval
  come from the contribution group. In the CSV import, a row with a start
  date but no amount uses the usual amount of its contribution group.

## [0.36.0] – 2026-10-11

**New:**
- **Search by amount:** A number in the search field such as `12,50` or
  `1.250` now also finds postings and transactions of exactly that amount
  under *All entries* and *To assign* – for split postings also a single
  part. Text and entry number match as before.
- **Receipts right while assigning:** Under *To assign* every row has a
  paperclip. It queues one or more receipts from the watch folder; on
  assigning they are attached to the new posting – also via a suggestion or
  "Split…".
- **Folder tree in the watch folder:** The dialog shows the subfolders with
  counts of open and assigned receipts, and for each file its status and a
  clickable entry number. Only folders with open receipts are expanded; the
  search also knows entry numbers. If you prefer the plain list, untick
  "Show folders".

**Changed:**
- **Smoother search with many postings:** Under *All entries* the search
  field no longer lags while typing, even with several hundred postings.

## [0.35.0] – 2026-10-10

**New:**
- **Members as master data of their own:** a person or an organization with a
  record, member number, join and leave dates, no Nextcloud account needed; an
  account is only linked after you confirm it. The payers of the previous
  module become members on update, and a task asks you to check names and
  email addresses (issue #65).
- **Mandates with a lifecycle:** draft, active, suspended, ended – on paper
  (the signature date releases the mandate) or electronically. Change the bank
  details without a new signature, proof stored as a file in Nextcloud, a
  history of every change, and automatic expiry after 36 months without a
  collection, with an advance warning (issues #66, #100).
- **Electronic mandate:** the member grants it via a one-time link in an email,
  and the consent activates the mandate at once. The mandate text is versioned
  (mandatory block plus your own wording) and can be maintained in the settings
  (issues #67, #101).
- **Correct or discard a draft:** a mandate in draft can be corrected or
  discarded with a reason, without activating it first (issue #118).
- **Contribution groups, assignments and claims:** monthly fee with a minimum,
  interval and payment method (direct debit or transfer); partial months count
  in full. Claims are created automatically, plus manual one-off claims
  (issue #68).
- **Contribution year independent of the fiscal year:** it starts in a freely
  chosen month and determines the contribution periods (issues #68, #101).
- **Intake wizard and CSV import:** master data, mandate and contribution in
  three steps, the last two can be skipped. The CSV import creates members
  together with mandate and contribution and shows in a dry run beforehand what
  would be created (issue #69).
- **Collection cycle:** schedule per interval; the daily run creates claims,
  announces the next collection and sends the pre-notification by email
  (14 days ahead by default). A missed deadline blocks nothing, it shows up as
  a task (issue #70).
- **Release and submission:** "Freigeben & Datei erzeugen" freezes amounts and
  bank details and creates the pain.008 file, "Datei ist bei der Bank
  eingereicht" is a step of its own. Until then the run can be discarded or
  postponed; a copy of the file in a Nextcloud folder is optional
  (issues #71, #103).
- **"Collection" tab:** timeline with a preview of the next run, runs, claims
  with dunning status, exceptions, deferral, waiver and cancellation, and the
  bank reconciliation. Auditors see the collection read-only, with the IBAN
  masked (issues #102–#105).
- **Bank reconciliation:** the bank statement import recognizes end-to-end ID,
  mandate reference and return reason (CAMT, MT940, CSV) and suggests, with a
  reason, which items a transaction covers. Nothing is posted before you have
  judged it: collective credits grouped by revenue account, returned debits
  with a fee account, incoming payments as a suggestion (issues #72, #105).
- **Returned debits and dunning:** the return reason is shown in plain
  language, and depending on the reason the mandate is suspended. Payment
  request, payment reminder and dunning letter go out bundled per member
  (interval adjustable, a deferral pauses them), after that a task for the
  board appears; the bank fee can optionally be passed on (issues #72, #73).
- **Dunning emails carry a GiroCode for the first time:** every item is
  attached to the email with its own GiroCode (EPC QR) so it can be paid
  individually with a banking app. Per item the recipient, IBAN, amount and
  payment reference (with the claim number) are also listed in the text; the
  bank reconciliation suggests the claim whose number is named first. The
  emails name the period in month names ("Vollmitglied, November 2026"). If PHP
  lacks the gd extension, the email goes out without a GiroCode and the error is
  logged (issues #73, #120).
- **"My contribution" for members:** members with a linked Nextcloud account
  maintain their contact details, monthly fee (not below the minimum) and
  interval there, and grant, change or revoke their mandate – effective
  immediately, with a preview and a receipt email; returned direct debits
  appear there in plain language, never as a bank code. The area is off by
  default and is switched on under Settings → Fees & SEPA (issues #74–#76,
  #122).
- **Contribution confirmation:** a print-ready, informal confirmation of the
  contributions paid per contribution year, for members under "My
  contribution", for the board in the record. It does not replace a
  donation receipt under § 10b EStG (issue #77).
- **Data protection:** the data overview provides the information required by
  Art. 15 GDPR; the anonymization blacks out name, contact details, bank
  details and free text of a member who has left, ten years after the end of
  the year of the last booking and only on your confirmation (issue #78).
- **Interface and emails in English, informal German for members:** all texts of
  the module are translated, and the source texts use the formal form. Members
  whose Nextcloud account is set to informal German are addressed informally in
  emails and in "My contribution", without an account the formal form applies;
  the mandate text stays German (issue #106).
- **Tasks in the header:** the clipboard (from bookkeeper up) collects what
  needs attention – from a missing mandate to a release that is due; the number
  counts action items only. A task disappears by itself as soon as its cause
  is resolved (issues #99, #117).
- **Settings at a glance:** under Nextcloud settings → Vereinsbuchhaltung →
  Fees & SEPA the whole module can be operated: mandate reference prefix,
  expiry warning, proof folder, contribution year, release lead time, accounts
  for revenue and return fees, passing on fees, dunning interval, XML storage
  and self-service (issue #101).

**Changed:**
- **App Store description:** A section of its own on member management and SEPA
  direct debit, plus two screenshots (timeline, member list).
- **Copy email addresses:** a button above the member list copies the addresses
  of the members shown (without those who have left, each once) for bulk mails;
  in the CSV import the mandate confirmation now sits directly above the import button.
- **Interval with names:** contribution group, assignment and "My contribution"
  say "monthly", "quarterly" or "every 2 months" instead of month numbers; a
  group's allowed intervals are small checkboxes in one row.
- **Manual rendered readably:** the page opened by "Open full manual" in the help now shows
  tables, numbered lists, code spans and a clickable table of contents instead
  of raw Markdown lines. New is "The process at a glance" (13.0) at the start of
  the contributions chapter.
- **Old contributions and SEPA module replaced:** mandates and fees of the
  previous flat module are carried over on update (issue #107): each mandate
  keeps its old reference and signing date, each fee becomes an assignment in a
  group named "Beitrag … im Monat (übernommen)". An amount that cannot be split
  into equal monthly amounts (for example 100.00 € yearly) is not carried over:
  the old amount is written to the member record's note and a task points to it.
  Carried-over rows leave the old tables; the old batch collections have no
  counterpart in the new model and stay untouched in the database.
- **Claims are read-only in the open-items view:** contribution and fee claims
  can no longer be paid, cancelled, reopened or deleted under Bookings → Open
  items; "Im Einzug bearbeiten" jumps to the "Collection" tab. Free items
  without a member behave as before (issue #121).
- **Deadlines before the collection in one place:** early-warning window,
  pre-notification lead and release lead are found together in the Nextcloud
  settings (Fees & SEPA); an example line converts them to a collection date.
  The schedule in the Collection tab only displays them.
- **Change the fee as an administrator:** amount and interval of an assignment
  can now be changed in the administration (any amount above the lower limit), the
  contribution group can be switched, both with an "effective from" preview and
  right in the ⋯ menu of the member row; before, only the member could change
  them. An assignment that only starts in the future can also be changed or
  withdrawn, and the assignment table shows the status. The member gets the
  change confirmed by email (in the language of their account); the message says
  whether it went out.
- **Fee-free and pauses:** a monthly fee of €0 is possible (group lower limit 0):
  no claims are created, nothing is collected, no mandate is needed; the member
  list shows "fee-free". A "Ruhend" (dormant) group works as a pause or passive
  membership. The CSV import knows amount 0 too: without IBAN, start date and
  frequency; the preview checks the group's lower limit and interval beforehand.
- **Country as a selection:** in the file, the admission dialog and "My
  contribution" the country is chosen from all countries of the world (named in
  your language); new members start in your country. The dialogs for the bank
  details and the mandate use Nextcloud's standard components.
- **Open items with counts:** the filters show their numbers, a new "Overdue"
  filter lists exactly the items the red badge on the tab counts; the table no
  longer clips the due date and the actions.
- **Delete lock for members:** a member can only be deleted as long as nothing
  is attached to them – no mandate (not even a draft or an ended one), no
  assignment, no claim. Otherwise the record names the reason; for data
  protection cases there is anonymization (issues #65, #68).
- **Role hardening:** every endpoint of the contributions module explicitly
  requires a role. Only administrators change the warning window and the
  pre-notification lead time, assignments are readable from bookkeeper up only,
  auditors see an old IBAN masked; a typo in a role name now locks out instead
  of letting everyone in (issue #119).
- **Reset clears the collection too:** "Delete all data" now also removes
  direct-debit runs, collection items, returned direct debits and dunning
  levels that would otherwise point at deleted records; members, mandates,
  contribution groups and assignments stay (issue #123).
- **GiroCode library in the package:** the app now ships `chillerlan/php-qrcode`
  (version 5, PHP 8.1 is enough) in the `vendor/` directory; for the GiroCode
  attachment PHP should have the gd extension (issues #73, #120).

## [0.34.6] – 2026-10-09

**Changed:**
- **Sign and colour on amounts are now a setting:** the tables on the
  overview, under "All entries" and under "To assign" show the amount
  neutrally again by default, as before 0.34.5; sign and colour can be turned
  on in the Nextcloud settings under "Display". The entry cards on mobile stay
  as they were.

## [0.34.5] – 2026-10-09

**New:**
- **Income or expense at a glance:** amounts on the overview, under "All
  entries" and under "To assign" now carry a sign and a colour – income green,
  expenses red, transfers neutral.
- **Account filter by category:** in the journal, "Income", "Expenses" and the
  other categories can be picked directly in the account filter.

**Changed:**
- **Cash report hides spheres without activity:** the sphere overview only
  lists spheres with income or expenses.

**Fixed:**
- **Account filter missed split entries:** every line of an entry counts now,
  not only the first debit and credit line.
- **Group headings in account fields were clickable:** the category headings in
  all account pickers are now locked.
- **"&" in an account name showed up as `&amp;` in the budget view:** translated
  texts with placeholders are no longer encoded twice.

## [0.34.4] – 2026-09-29

**Fixed:**
- **Bank statement import duplicated transactions that were already booked:**
  when a bank export overlapped bookings from the xbuc import, duplicate
  detection missed two cases and added the transaction to "To assign" a second
  time (issue #112). Affected were booking texts with encoded umlauts
  ("M&amp;#252;ller" instead of "Müller") and bank-internal transactions
  without a counterparty, such as the account closing. Both are now recognised
  as existing bookings; transactions imported earlier are not affected.
- **Switching tabs right after opening the app was lost:** clicking another tab
  while the app was still loading jumped back to the tab of the start URL.
- **Amount field reverted to an outdated value:** after quickly focusing,
  typing and leaving, an invalid entry restored the second-to-last instead of
  the last valid amount.

## [0.34.3] – 2026-09-15

**Fixed:**
- **"First steps" forgot entries from other financial years:** switching to a
  financial year without entries made "Record first entry" and "Enter opening
  balance for a cash/bank account" show up as open again, even though entries
  existed in another period (issue #60). The card now counts all periods - it
  describes the state of the association, not that of the selected year.

## [0.34.2] – 2026-09-14

**Fixed:**
- **An account's category could not be cleared:** deleting the text in the
  “Category" field of the account dialog left the previous category in place;
  only a single blank space worked (issue #59). An emptied field now clears
  the category as expected.

## [0.34.1] – 2026-09-13

**Fixed:**
- **Duplicate accounts in the autocomplete:** Frequently used accounts were
  also listed in their category group and showed up twice in a row when
  searching. Now listed once.
- **Search field in the "Pick receipt from folder" popup sometimes didn't
  react:** A fast click could leave focus stuck on the modal backdrop, so
  clicks and typing went nowhere. Fixed – the same fix now applies to the
  account, bank account, and member dialogs.
- **Icon in the "Pick from folder" button was misaligned:** The button was
  too narrow for icon and text together.
- **The getting-started card briefly flashed on load:** It appeared for a
  moment even when everything was already set up.
- **Period selector stayed empty after a load error:** A single failed
  request left it empty with no error and no retry. Now retries up to
  three times, then shows an error.

## [0.34.0] – 2026-09-12

**New:**
- **Watch folder for receipts.** Besides the internal storage and the user
  folder managed by the app there is a third storage type (cog → *Receipts*
  → "Storage type"): a folder in the Files app whose files, including all
  subfolders, can be picked when booking ("Pick from folder", with search
  and preview). The files stay where they are – renaming or reorganising
  them inside the watch folder does not break the link, the app remembers
  the Nextcloud file id. Receipts uploaded or photographed from the app are stored under
  `<folder>/<year>/` and may be reorganised afterwards. The folder has to
  exist in the Files app beforehand and must not overlap with the watched
  folder for bank statements. It is chosen by clicking in the folder tree
  of the user's home ("Choose folder…" next to the path field) – a typo in
  the path is ruled out. The same tree is now available for the watched
  folder for bank statements.
- **The overview reports documents without an entry.** If the watch folder
  holds a file that is not attached to any entry yet, the overview shows
  "x documents not yet assigned to an entry" – an invoice still to be paid,
  for instance. "View" opens the inbox with "Create entry" per file. A second
  tile warns about receipts whose file was deleted or moved out of the watch
  folder; the audit ZIP keeps listing such receipts in `fehlende_dateien.txt`.
- **The app never deletes a file in the watch folder.** "Delete receipt"
  means "Unlink" there – the files also stay when an entry is deleted or
  all data is wiped. The same file may be attached to several entries, e.g.
  a split invoice.
- **When switching on**, receipts the app stored under
  `<folder>/<entry id>/` so far get their file id filled in – the existing
  receipt folder can become the watch folder directly. If a different folder
  is chosen, the old receipts count as missing until they are moved there.

**Changed:**
- The Nextcloud viewer only opens a receipt when the file lives in the home
  of the signed-in user; everyone else gets the app's own view. Until now the
  viewer failed for anyone who did not own the storage folder.
- Opening a receipt no longer creates folders, and receipts from the
  internal storage stay readable after switching the storage type.

## [0.33.0] – 2026-09-10

**New:**
- **The fiscal year no longer has to match the calendar year.** Under the gear
  icon → *Fiscal year* you can now choose when it starts: presets cover the
  calendar year, October–September, the school year August–July and half-year
  periods (semesters), plus a custom rule with any start day and a period length
  of 1 to 12 months (divisors of 12). Clubs with a deviating fiscal year previously had to add up
  their figures outside the app (issue #8).
- **The header's “Year" has become a “Period".** Every period carries a freely
  editable name – suggested as “2026" for a calendar year, “2025/26" for a
  deviating one and “2025/26-1" for a winter semester. Entry numbers, reports,
  the budget, the receipt ZIP and the year-end lock all refer to the period
  rather than to a year number.
- **Periods can be maintained individually.** The boundary between two open
  periods can be moved – the way to a short transitional fiscal year. An empty
  period at either end of the chain can be removed, and the next one created at
  the press of a button.
- **Switching shows what it will do first.** Before a changed rule takes effect,
  a preview lists the resulting periods, how many bookings will change period,
  and which budget figures would be lost – because when two periods merge, an
  account can only keep one of the two figures. Locked periods block the switch:
  what the general meeting approved does not move afterwards.
- **The cash report names the actual key dates.** The asset overview used fixed
  column headers “Balance Jan 1" and “Balance Dec 31"; it now shows the first
  and last day of the selected fiscal year.
- **The monthly chart on the dashboard follows the fiscal year.** It always ran
  from January to December; with October–September it now starts in October,
  and a semester shows six months.

**Changed:**
- The settings section *Year-end closing* is now called *Fiscal year* and holds
  the rule and the list of periods alongside the locking.
- The xbuc import now derives a file's fiscal year from its date range instead
  of the calendar year. A file for a deviating fiscal year could not be assigned
  at all before. Bookings outside the range are dated to the first or last day
  of the period rather than to January 1 / December 31.
- Existing installations are unaffected: the migration creates one period per
  previous calendar year, running Jan 1 to Dec 31 and named after the year.
  Entry numbers and existing locks are left untouched. If you change nothing,
  you notice nothing.

**Fixed:**
- Opening the booking dialog before the account list had loaded left the cash
  account empty – and booking then only reported that it was a required field.
  The preselection is now filled in as soon as the accounts arrive.
- Switching the period right after loading occasionally showed the journal
  and evaluation of the previous period: of several simultaneous requests the
  last to arrive won, not the last one made. A choice made before the periods
  had loaded did not stick either.

## [0.32.0] – 2026-09-07

**New:**
- **Entries can be edited straight from the account statement.** When you spot
  a mistake while going through an account in the *Accounts* tab, you can fix
  it on the spot: the pencil at the end of the row opens the same entry dialog
  as the *Entries* tab – for the description, both accounts, and turning the
  entry into a split entry. Until now you had to note the entry number, switch
  views and search for it there (issue #39).
- **Receipts are visible in the account statement.** If an entry has a receipt
  attached, the row shows the paperclip and a click opens it. That includes
  the auditor role, which cannot change anything otherwise.
- **A tidier row:** *Reassign* and *Delete* now live in the three-dot menu,
  exactly as in the *Entries* tab. Otherwise the row would have wrapped onto a
  second line in narrow windows.

**Fixed:**
- **The account statement refreshes after an entry is edited.** Description,
  contra account and running balance used to sit there outdated until the next
  account switch whenever the entry had been changed elsewhere.

## [0.31.2] – 2026-09-07

**Fixed:**
- **In Firefox the year in date fields is fully visible again.** Since version
  109 Firefox draws a calendar button inside the input, but does not account
  for it in the width Nextcloud gives to every input field – it therefore
  covered the last digits of the year, turning "07/09/2026" into a visible
  "07/09/202" (issue #43). Every date field in the app is now wide enough:
  entry date, next and first due date, mandate date, opening balance, open
  items, SEPA due date and the short report's period.
- **On phones the buttons inside dialogs are thumb-sized again.** The 44px
  minimum for touch targets only applied outside dialogs – Nextcloud attaches
  dialog content to a different place in the page, so the rule never reached
  it. In the entry dialog *Cancel* and *Book* were only 34px tall and the
  *Income*/*Expense* toggles 40px; this now applies in every dialog. The round
  help button next to the spheres is properly round again – it was stretched
  into an oval on phones and on the desktop alike – and grows to full
  touch-target size under a finger.
- **The receipt ZIP export contains all receipts again.** With the receipt
  storage set to *app-internal*, the archive came out empty and listed every
  receipt in `fehlende_dateien.txt` as not found – even though each one opened
  and downloaded perfectly on its own (issue #40). The files were never gone:
  while building the archive the app read them in a way that only exists for
  storage inside the Nextcloud file tree, not for the app-internal one. Only
  the ZIP export was affected, and only with app-internal storage. On top of
  that, `fehlende_dateien.txt` now states the reason for each entry instead of
  reporting every failure as "not found".

## [0.31.1] – 2026-09-06

**Fixed:**
- **The report sub-tabs are fully reachable again on narrow screens.** The bar
  holding *Summary*, *Reporting groups*, *Spheres*, *Reserves*, *Budget* and
  *Log* ran off the screen and could not be swiped – it ended after *Spheres*,
  and the *More exports* button was out of reach as well (issue #38). The bar
  can now be swiped sideways and indicates at its edges that there is more to
  come; jumping straight to one of the later tabs from the help or the bottom
  bar scrolls it into view automatically. The same applies to the sub-tabs
  under *Entries* and *Contributions* and – with the Nextcloud sidebar open or
  with longer labels – on the desktop too.
- **Amount fields now show the amount the way it appears next to them:
  "20.000,00 €" instead of "20000".** In the budget, the *Plan* column was a
  bare number sitting next to the formatted *Actual* and *Difference* columns –
  with four- and five-digit figures it was hard to tell 5,000 from 50,000
  (issue #34). The same applies to every other amount field: entry amount and
  split lines, opening balance, open items, membership fees and the default
  fee. While editing, the field still shows the bare value so that typing does
  not fight a live format; both notations are accepted – "20000", "20.000,00"
  or "20000.5". Anything unreadable restores the previous value instead of
  silently setting it to 0.
- **The treasurer's report and the short report moved into the *More exports*
  menu on phones.** As separate buttons they no longer fitted into the row and
  pushed the menu off screen. The short report's date field is now part of that
  menu; nothing changes on the desktop.

## [0.31.0] – 2026-09-04

**New:**
- **The header now shows the funds across all cash accounts, no longer just
  the first one.** Until now the top right only ever showed the first cash
  account by account number – anyone running a cash box (1000) and a bank
  account (1200) therefore saw the cash box of all things, while the bank
  account stayed invisible (issue #31). The figure is now called *Funds* and
  adds up every cash account; the tooltip breaks it down by account and names
  the transactions not yet assigned. If the club runs only one cash account,
  its name still appears there – nothing changes for those clubs.
- **Individual cash accounts can be left out of that figure.** For cash
  accounts the account dialog offers a new *Counts towards the funds shown in
  the header* flag (default: on). A fixed-term deposit account can thus stay
  out of the day-to-day figure without disappearing from the books: **the
  cash report, the assets overview and the trial balance keep counting every
  cash account.** The flag is display only and is therefore not locked by the
  finalization of a fiscal year either.
- **The cash-account table on the dashboard and in the evaluation has a
  total row** – as soon as the club runs more than one cash account; with a
  single one it would merely repeat the row above it. If at least one account
  is excluded from the funds figure, an *of which funds (header)* row appears
  below it, and the accounts concerned are marked as such in the list – so it
  stays clear how the figure at the top comes about.

**Changed:**
- **Clicking an account that has sub-accounts now expands them.** Previously
  this only worked through the small arrow in front of it, which was easy to
  miss. Collapsing still goes through the arrow – a second click on the row
  deliberately does not collapse it again, otherwise you could not select a
  parent account without closing it.
- **The posting text now grows with its content.** Longer text wraps and is
  shown in full instead of running off the side of the field – when creating
  a posting as well as when editing one. The value itself stays single-line,
  so nothing changes for the journal, exports or the API.
- **Dialogs have a little more room to the edge.** Content and buttons used to
  sit rather close to it.

**Fixed:**
- **The charts ignored dark mode.** Axis labels and grid lines stayed black
  and were barely visible on a dark background – both on the overview and in
  the reports. The cause was a check for a `theme--dark` class that Nextcloud
  never sets, so the condition was always false. The charts now read their
  colours straight from Nextcloud's design variables and therefore follow any
  theme – light, dark, high contrast, and club colours set through the
  theming app. Changing the theme while the app is open redraws them.
- **Success and error messages (toasts) appeared at the bottom left.**
  Nextcloud still shows its own messages at the top right, so one screen ended
  up with two kinds of toast in two different corners. `@nextcloud/dialogs`
  7.5.0 moved them to the bottom left and dropped the position option; the app
  now puts them back where they belong.
- **The active button had a white border.** Visible on the *Income/Expense*
  switch in the posting dialog, on active filter chips, on the underline of
  the active sub-tab and on the side selector when reassigning. Nextcloud
  claims `button.active` for its own pressed state and overrode the app's
  border colour.
- **The focus ring was clipped in the posting dialog.** Tabbing through the
  dialog showed only a sliver of the ring around *Income* and *Expense* –
  the switch cut it off.
- **The posting dialog could be scrolled sideways.** The hidden receipt file
  input claimed its full intrinsic width and pushed the dialog past its edge,
  producing a scrollbar.
- **Accounts with sub-accounts broke out of the account tree.** They were
  bold and noticeably taller than their siblings, and their columns sat a few
  pixels further right. The cause was the expand arrow: on parent accounts it
  is a button, and Nextcloud gives every button a minimum height of 34px plus
  a margin – which grew the row to 46px while leaf rows stayed at 29px. All
  rows are now the same height and weight; the arrow alone marks an account
  as having children. The faint placeholder dot in front of accounts without
  sub-accounts is gone as well – it looked like a bullet point; the
  placeholder still keeps the column aligned.
- **Text hugged the edge in the "What's new" dialog.** It now uses the same
  inner spacing as every other dialog.

## [0.30.0] – 2026-08-31

**New:**
- **Receipts can now be attached while creating a posting on the desktop,
  too.** On the desktop the *New posting* dialog shows the same *Receipts*
  section as the edit dialog: the selected files sit in a list (with a remove
  button) and are uploaded as soon as the posting is saved. Until now this
  only existed in the mobile view (windows up to 640 px) – on the desktop you
  had to save the posting first and then open it again (issue #29).
  File type and size are checked **as soon as you pick a file**: anything the
  server will not take (only PDF, JPG, PNG, GIF, WebP; 20 MB at most) is
  reported by name right away instead of after the posting has been saved. If
  an upload fails anyway – a dropped connection, say – the files concerned stay
  in the dialog and can be sent to the meanwhile created posting via *Upload
  again*, while the other receipts are already attached. While saving and
  uploading, the button is disabled so that a second click cannot turn into a
  second posting.

**Fixed:**
- **The *Attach* button could only be reached with the mouse.** The file field
  behind it was hidden via `hidden` and therefore dropped out of the tab order –
  anyone operating the app from the keyboard could not get to the receipts at
  all. The field is now focusable and shows the focus on the button, on mobile
  as well as on the desktop.

## [0.29.1] – 2026-08-30

**Fixed:**
- **Success and error messages (toasts) rendered as bare text in the
  top-left corner.** Since 0.29.0, confirmations such as "Settings saved."
  sat unstyled across the header instead of appearing as a box at the
  bottom left. The cause was updating `@nextcloud/dialogs` to 7.5.0: the
  library's toasts now carry hashed CSS classes whose styling only its
  bundled stylesheet knows – up to 7.4.1, Nextcloud's server CSS had
  quietly styled the then-global Toastify class names, so the app's missing
  stylesheet import never showed. Both script entry points now load the
  stylesheet themselves; a static test and a sharpened e2e test guard this
  (the previous one only checked that the message text appears, not that
  it is styled).

## [0.29.0] – 2026-08-30

**Changed:**
- **"Cost center" is now "reporting group".** The report, the *Manage
  reporting groups* button, the field in the account dialog, all messages,
  the in-app help and the manual now use this term; in German
  *Auswertungsgruppe*. The trigger was a question from an accountant (issue
  #7): in cost accounting, a cost center is a **second dimension on each
  posting line** – an amount is allocated across cost centers independently of
  the account it is posted to. This app does something else: it groups
  **accounts**, and an account belongs to at most one group. The old name
  therefore promised a capability that does not exist – and strictly speaking
  there is no such thing as a result per cost center anyway, because a cost
  center carries costs, not income.
  **Nothing about the functionality changes**: the same three groupings, the
  same assignments, the same figures. Groups you created, their codes and
  names are kept unchanged; no conversion is needed. To split one amount
  across two groups, you still create two accounts for it (ideally as
  sub-accounts of a shared parent) and split the posting across them with
  *Split…*; manual chapter 5.4 now says so explicitly.
  Internally everything stays as it was – table `vbh_costcenters`, column
  `cost_center_id`, setting `cost_center_mode` and the `/api/costcenters`
  route are unchanged, and there is no migration. Older entries in the audit
  log keep their original wording.

**Fixed:**
- **A deleted collecting account blocked the entire settings page.** If a
  collecting account had been selected under "Contributions & SEPA" and the
  data was then wiped via "Delete all data" (or an import with reset), the
  setting pointed at an account that no longer existed. From then on **every**
  save on the settings page failed with "The selected collecting account was
  not found." – including the club name or the receipt storage, because the
  page always sends the full set of fields. Resetting the data and deleting a
  single account now clear that setting as well, and it is only validated when
  it actually changes, so an account that became invalid later (after removing
  its IBAN, say) no longer paralyses the other sections.

- **A deleted Nextcloud user blocked the entire settings page.** If a Nextcloud
  user was configured under "Receipts" (receipt storage) or "Bank data"
  (watched folder) and that user was later deleted in Nextcloud, **every** save
  on the settings page failed with "The specified Nextcloud user for the … does
  not exist." – including the club name, because the page always sends the full
  set of fields. Deleting a Nextcloud user now clears both settings as well:
  the receipt storage falls back to the app-internal storage and the watched
  folder is switched off. The user is also only validated when it actually
  changes – for the deletions the app never learns about (a foreign user
  backend, a restored database dump, a deletion while the app was disabled).

- **No Nextcloud user could be selected in the settings any more.** This
  affected "Receipts" (receipt storage) and "Bank data" (watched folder):
  both dropdowns only offered "— internal (AppData) —" resp. "— off —", the
  list of Nextcloud users stayed empty. When the settings moved into the
  Nextcloud settings (0.25.0), the page lost its binding to the user list –
  the list was still being loaded, but no longer passed on to those two
  sections. As a result, receipts could no longer be stored in a user's folder
  and the watched folder could not be set up.

- **Illegible labels and wrongly coloured buttons.** The app used Nextcloud's
  light status background tones as text and accent colours: "Expense" in the
  posting dialog was white on pale pink, the remainder shown while splitting
  was barely readable, edge markers and warning stripes faded to pastels. The
  dark theme was also tied to the operating system setting instead of the
  choice in the Nextcloud profile – picking "Dark theme" there while the
  system was light produced light colours on a dark background. And several
  of the app's buttons (the income/expense toggle, the checklist links,
  "Skip", the suggestion chips) were painted blue by Nextcloud's generic
  button rule. An automated contrast sweep across twelve views in light and
  dark theme found nine WCAG AA violations before and none after; Nextcloud's
  high-contrast themes are now picked up correctly as well. Two superfluous
  separator lines in the header area are gone, too.

## [0.28.0] – 2026-08-24

**Fixed:**
- **The interface stayed German even with Nextcloud set to English.** Until
  now the app loaded its translation bundle straight from the app directory as
  a file (`l10n/<language>.json`). Nextcloud's shipped `.htaccess` only serves
  files with certain extensions from there – `.json` is not among them, so the
  request ends up in `index.php` and comes back as a 404. The attempt
  therefore failed silently in **every** normal installation and the app kept
  showing its German source strings (typical nginx configurations behave the
  same way). Translations now come from a dedicated endpoint
  (`/api/l10n/<language>`), which is not affected by that restriction.
  Server-side text – manual, audit guide, error messages – was never affected.

- **The confirmation for posting a SEPA collection showed a red "Delete"
  button.** Two dialogs were affected – "Mark collection as executed" and
  "Undo return" – both left the button label to the dialog's default, which is
  meant for deleting actions. They now read "Post" and "Undo" and are no longer
  red. The default label is translatable as well; until now it read "Löschen"
  even in the English interface.

- **The buttons in the SEPA collection list were cut off.** The action column
  is fixed at 160 pixels – a width meant for three icon buttons. The four text
  buttons ("Show rows", "Download XML", "Mark as collected", "Discard") wrapped
  onto separate lines there, the widest one stuck out of the column, and that
  made the table wider than its frame: the buttons sat half outside on the
  right, and the "Created" column was clipped on the left. From 900 pixels of
  window width they now sit side by side; below that they still stack, but
  inside the column. The same applied to "Undo return" in the expanded
  collection list.

- **"The accounting was changed by another person" – after your own entry.**
  The app compares its state with the server every 20 seconds, but a change
  detected that way only counted as your own for 15 seconds. Since the
  comparison runs less often than that window – and is deferred further while
  an import is running – the app regularly reported your own larger actions as
  someone else's change. The measure is no longer a fixed window but the moment
  your state last provably matched the server: anything you wrote after that
  explains the difference. Genuine changes by other people are still reported.

- **Sphere, reserve and cost center names stayed German.** They came from
  fixed strings in `ReportService` and never went through translation, so the
  English interface read "Ideeller Bereich" instead of "Non-profit purpose".
  This affected the sphere overview, the reserves overview and the built-in
  cost center names.

- **22 missing English translations added.** Among them the default-fee hint
  in the member import, the labels on the SEPA collection cards ("Total",
  "Due", "created"), the "What's new" dialog and the first-run hints in the
  help – all of which showed up in German in the English interface. A sweep
  of all 850 strings in the code against `l10n/en.json` now comes back
  without a gap.

**New:**
- **Member lists with English column headings.** The CSV import now recognises
  English column names alongside the German ones (`Name`, `Email`, `IBAN`,
  `BIC`, `Mandate`, `Amount`, `Frequency`, `Start date` plus common variants)
  as well as English frequency values (`monthly`, `quarterly`, `semiannual`,
  `yearly`, `annually`). The English manual already described these column
  names – now they actually work. Existing German lists keep working
  unchanged.

## [0.27.2] – 2026-08-23

**Fixed:**
- **"What's new" popup from Nextcloud showed "[object Object]" instead of
  text.** The 0.27.1 entry still had a `### Fixed` sub-heading in its
  changelog entry; Nextcloud's popup renderer (`marked` v18) can no longer
  process Markdown headings correctly (see note above) and shows
  "[object Object]" in its place, while the rest of the text renders fine.
  From this version on, changelog entries avoid `###` headings.

## [0.27.1] – 2026-08-23

**Fixed:**
- **Broken "what's new" popup from Nextcloud itself.** After updating to
  0.27.0, Nextcloud's own app-update popup (independent of this app's
  in-app dialog) showed "What's new in {app} 0.27.0" followed by
  "[object Object]" instead of actual text. Cause: since 0.27.0, `info.xml`
  carried the app name in two `<name>` elements (German/English) for a
  localized App Store title – but Nextcloud's update notification reads the
  name at that point without a language code and can't handle multiple
  `<name>` elements (a Nextcloud core bug). `<name>` is single-language
  again; `<summary>`/`<description>` remain bilingual.

## [0.27.0] – 2026-08-22

### New
- **README, manual and audit guide are now also available in English.**
  README.md, CHANGELOG.md (from this version onward) and HANDBUCH.md are now
  also available as `*.en.md`, with a language switcher at the top of each
  file. `info.xml` now carries `<name>`/`<summary>`/`<description>` in both
  languages, so the App Store automatically shows the right one. The manual
  served in-app (`/api/help/handbuch`) and the printable audit guide for
  auditors (`/api/help/pruefleitfaden`) now detect the user's Nextcloud
  language setting and serve English instead of German once it's set to
  English. The chapter deep links from the in-app help (HelpModal) now point
  to language-independent anchors (`section-<chapter>`) instead of slugs
  derived from the (then translated) heading text.
