# Booking proposals API

Interface for other Nextcloud apps to hand **booking proposals** to the
Vereinsbuchhaltung app (club bookkeeping). API version: **1**.

Base URL: `https://cloud.example.org/ocs/v2.php/apps/vereinsbuchhaltung/api/v1`

## What it is for, and what it is not

A membership app collects a fee run of 1,240.00 EUR (adults) and 360.00 EUR
(youth). The bank statement later shows a single credit of 1,600.00 EUR. The
bookkeeper has to split that credit across the right income accounts and
cost centres. With this interface your app can tell the bookkeeping in
advance *how* such a payment is composed, so the bookkeeper does not have to
work it out again.

A proposal is a note on the bookkeeper's "to assign" list. Deliberately:

- A proposal is **never a bank movement.** It does not change any cash
  balance, any "open" total, the number of unassigned bank rows, the account
  reconciliation or the duplicate check of the bank import. The real bank
  rows still come from the bank statement import.
- **Nothing is booked automatically.** A human with the bookkeeper role books
  a proposal as a booking of its own, or applies it as the split of a
  matching bank row, or dismisses it. Your app only delivers.
- The interface is **write-and-read-back** for proposals only. It cannot read
  bookings, bank rows, members or balances.
- `fileId` (a Nextcloud file) is shown to the bookkeeper as a link "Open
  file" only. **It is not attached as a receipt.**

## Authentication and roles

Use HTTP Basic authentication with a Nextcloud account and an **app
password** (Settings, Security, "Devices and sessions"). The account needs a
role in the bookkeeping app:

| Role | May do |
|---|---|
| Auditor (read) | `GET` endpoints: proposals, accounts, cost centres |
| Bookkeeper and above | additionally `POST` (deliver, replace) and `DELETE` (withdraw) |

Roles apply to the whole club book, not to a delivering app: every account
with the auditor role can read every proposal of the book, and every account
with the bookkeeper role can replace and withdraw every open proposal,
including those another app delivered.

**Scope of the credentials.** The interface itself only handles proposals,
but an app password is valid for the whole Nextcloud account. An account
with the bookkeeper role can therefore also call the bookkeeping app's own
internal routes (bookings, bank rows) with it. Use a dedicated Nextcloud
account that has exactly the role your app needs, and nothing else.

Requests authenticated with basic authentication (app password) need the
header `OCS-APIRequest: true`, **reading as well as writing.** Without it
Nextcloud itself rejects the request before it reaches the app: HTTP **412**
with the plain JSON body
`{"message":"CSRF check failed"}`, outside the OCS envelope. Ask for JSON with
`?format=json` or the header `Accept: application/json` (the examples use
`?format=json`).

**From the browser.** If your app calls the interface from its own frontend
inside a logged-in Nextcloud session, no basic authentication is needed:
send the session's request token in the header `requesttoken` (as
`@nextcloud/axios` does) instead of `OCS-APIRequest`; reading and writing
both work that way. The role rules are the same; the acting account is the
logged-in user.

Only `/ocs/v2.php` is supported. The routes also answer under
`/ocs/v1.php`, but with v1 semantics (HTTP 200 with the real status inside
the OCS envelope); do not use it.

All responses use the OCS envelope. The payload is `ocs.data`:

```json
{"ocs": {"meta": {"status": "ok", "statuscode": 200, "message": "OK"}, "data": { ... }}}
```

The account you authenticate with is recorded as the deliverer of the
proposals in the app's change log.

## Detecting the interface

Do not assume the app is installed. Read the capabilities and look for the
key:

```sh
curl -s -u USER:APP-PASSWORD -H 'OCS-APIRequest: true' \
  'https://cloud.example.org/ocs/v2.php/cloud/capabilities?format=json'
```

```json
{"ocs": {"data": {"capabilities": {"vereinsbuchhaltung": {"proposals": {
  "apiVersion": 1,
  "endpoint": "/ocs/v2.php/apps/vereinsbuchhaltung/api/v1"
}}}}}}
```

If `capabilities.vereinsbuchhaltung.proposals` is missing, the app is not
installed or too old. Use `endpoint` as the base path and check that
`apiVersion` is a version your code knows.

## The proposal object

Responses never contain an internal `id`; **identify a proposal by its
`externalRef` only.**

| Field | Type | Meaning |
|---|---|---|
| `externalRef` | string | Your reference, unique per proposal, 1 to 190 characters, no whitespace at the beginning or end |
| `date` | string | `YYYY-MM-DD`, the date of the expected booking, year 2000 to 2100 |
| `amountCents` | integer | Amount in cents, **signed**: positive is income, negative is expense or a reversal. Not 0; at most 100000000000 in absolute value |
| `description` | string | Text shown to the bookkeeper, 1 to 255 characters |
| `accountId` | integer or null | Proposed income or expense account (see `GET .../accounts`) |
| `costCenterId` | integer or null | Proposed cost centre (see `GET .../cost-centers`); only together with `accountId` and only if cost centres are enabled |
| `group` | string or null | Groups proposals that belong to one bank row, up to 190 characters (for example a run id) |
| `source` | string or null | Name of your app, up to 64 characters. Without it the user interface shows "Other app" |
| `fileId` | integer or null | Nextcloud file id of a document; shown as a link only. The bookkeeper can only open it with their own access to that file |
| `status` | string | `open`, `booked` or `dismissed` |
| `journalId` | integer or null | Set once `status` is `booked`, otherwise `null`. An opaque internal identifier of the booking: it is not shown in the user interface and is not stable across a backup and restore |
| `createdAt`, `updatedAt` | string | ISO 8601 timestamps in UTC |

On `POST`, the response additionally contains `created` (`true` if the
proposal is new, `false` if an existing one was returned or replaced).

Validation: `externalRef`, `description`, `group` and `source` must be valid
UTF-8 text. Numbers may be sent as JSON integers or as strings of digits
(`"124000"`, so plain form posts with `curl -d` work); **floating point
numbers (`1240.5`) and booleans are rejected.**

## Endpoints

### Deliver or replace a proposal: `POST /proposals`

Parameters: the fields above except `status`, `journalId`, `createdAt` and
`updatedAt`. Required: `externalRef`, `date`, `amountCents`, `description`.

`description`, `group` and `source` are trimmed; a `group` or `source` that
consists only of whitespace becomes `null`. `externalRef` is **not** trimmed:
a reference with whitespace at the beginning or end is rejected with **400**
(databases do not agree on whether `"a"` and `"a "` are equal).

`costCenterId` is rejected with **400** if the club does not use cost centres
for bookings, and also if you send it without an `accountId`. Call
`GET /cost-centers` first: if the list is empty, do not send `costCenterId`.

```sh
curl -s -u USER:APP-PASSWORD -H 'OCS-APIRequest: true' \
  -H 'Content-Type: application/json' \
  -X POST 'https://cloud.example.org/ocs/v2.php/apps/vereinsbuchhaltung/api/v1/proposals?format=json' \
  -d '{"externalRef": "demo:invoice:2027-0042", "date": "2027-03-01",
       "amountCents": 5950, "description": "Invoice 2027-0042", "accountId": 17,
       "source": "Demo App"}'
```

```json
{"ocs": {"meta": {"status": "ok", "statuscode": 201, "message": "OK"}, "data": {
  "externalRef": "demo:invoice:2027-0042", "date": "2027-03-01", "amountCents": 5950,
  "description": "Invoice 2027-0042", "accountId": 17, "costCenterId": null,
  "group": null, "source": "Demo App", "fileId": null, "status": "open",
  "journalId": null, "createdAt": "2027-03-01T08:15:02+00:00",
  "updatedAt": "2027-03-01T08:15:02+00:00", "created": true}}}
```

- New reference: HTTP **201**, `created: true`.
- Reference of an **open** proposal: the proposal is **replaced** with the
  data you sent (all fields; optional fields you leave out become `null`).
  HTTP **200**, `created: false`, `status: "open"`. If every field is the
  same as before, nothing is written: `updatedAt` stays as it was.
- Reference of a proposal that is already **booked** or **dismissed**:
  nothing is changed, the current state is returned, HTTP **200**,
  `created: false`. Only `externalRef` is checked in this case; the other
  fields are not validated, so the answer is 200 even if they would no
  longer be valid (for example an account deactivated since). This also
  holds if the financial year was closed in the meantime.

Both repeated deliveries answer 200 with `created: false`; the returned
`status` (`open` after a replacement, `booked` or `dismissed` if nothing was
changed) tells them apart. Check it if your app needs to know whether its
latest data was taken over.

If you replace an open proposal while the bookkeeper has it open in the
booking dialog, or while the chip still shows the old state, the booking is
refused with a conflict: nothing is booked, the dialog closes, and after the
reload the bookkeeper sees your new data. Every replacement advances
`updatedAt` by at least one second, so this also holds for a replacement in
the same second as the previous one.

One exception: right after the bookkeeper removes the assignment of a bank
row, a short-lived "Undo" restores that assignment together with the same
proposals, without this check. If you replace one of those proposals in that
moment, it is marked `booked` with the restored booking, which was made from
the earlier content.

### Read status: `GET /proposals`

Optional query parameters: `externalRef` (exact match) and `status` (`open`,
`booked`, `dismissed`; an empty `status=` is rejected with 400). The result is a list with at most 500 entries, sorted
by `date` descending (newest first), then newest delivery first.

A reference in the query string must be URL-encoded (it usually contains
colons and may contain spaces or `&`). Let curl do it:

```sh
curl -s -G -u USER:APP-PASSWORD -H 'OCS-APIRequest: true' \
  --data-urlencode 'format=json' \
  --data-urlencode 'externalRef=vereinsverwaltung:ruecklastschrift:2027-02-03:M-0042' \
  'https://cloud.example.org/ocs/v2.php/apps/vereinsbuchhaltung/api/v1/proposals'
```

The same applies to `DELETE` (use `curl -G -X DELETE --data-urlencode ...`).

```sh
curl -s -u USER:APP-PASSWORD -H 'OCS-APIRequest: true' \
  'https://cloud.example.org/ocs/v2.php/apps/vereinsbuchhaltung/api/v1/proposals?format=json&externalRef=demo:invoice:2027-0042'
```

```json
{"ocs": {"meta": {"status": "ok", "statuscode": 200, "message": "OK"}, "data": [
  {"externalRef": "demo:invoice:2027-0042", "status": "booked", "journalId": 311, "...": "..."}
]}}
```

An unknown reference gives an empty list, not an error.

### Withdraw a proposal: `DELETE /proposals`

Query parameter `externalRef` (required). Only **open** proposals can be
withdrawn; the proposal is removed.

```sh
curl -s -u USER:APP-PASSWORD -H 'OCS-APIRequest: true' -X DELETE \
  'https://cloud.example.org/ocs/v2.php/apps/vereinsbuchhaltung/api/v1/proposals?format=json&externalRef=demo:invoice:2027-0042'
```

```json
{"ocs": {"meta": {"status": "ok", "statuscode": 200, "message": "OK"},
 "data": {"externalRef": "demo:invoice:2027-0042", "withdrawn": true}}}
```

Withdrawing a proposal that is booked or dismissed gives **409**; an unknown
reference gives **404**. A `DELETE` repeated after a successful withdrawal
therefore gives 404 as well; treat that as success.

### Accounts: `GET /accounts`

The active income and expense accounts you may put into `accountId`, sorted
by number:

```sh
curl -s -u USER:APP-PASSWORD -H 'OCS-APIRequest: true' \
  'https://cloud.example.org/ocs/v2.php/apps/vereinsbuchhaltung/api/v1/accounts?format=json'
```

```json
{"ocs": {"data": [
  {"id": 17, "number": "4000", "name": "Membership fees", "type": "income"},
  {"id": 23, "number": "6100", "name": "Insurance", "type": "expense"}
]}}
```

### Cost centres: `GET /cost-centers`

Active cost centres for `costCenterId`:
`[{"id": 5, "code": "ERW", "name": "Adults"}, {"id": 6, "code": "JUG",
"name": "Youth"}]`. The list is empty if the club does not use cost centres;
then do not send `costCenterId`.

## Status model

- `open`: waiting for the bookkeeper. Only open proposals can be replaced or
  withdrawn by your app.
- `booked`: the bookkeeper has booked it (`journalId` is set). If the
  bookkeeper removes the assignment of the bank row or deletes the booking,
  the proposal becomes `open` again; changing only the account of the row
  keeps it booked.
- `dismissed`: the bookkeeper has discarded it. That does not necessarily
  mean your data was wrong: the bookkeeper also discards a proposal whose
  money was already booked another way. It stays dismissed; delivering the
  same reference again does not reopen it. Use a new reference if you
  really want a new proposal.

A proposal can stay `open` for a long time (for example until the bank
statement is imported). Neither a long-lasting `open` nor `dismissed` is an
error; do not treat them as one.

## Idempotency

`externalRef` is the idempotency key, per club book. Delivering the same
reference twice never creates a second proposal, so a retry after a timeout
is safe (two simultaneous deliveries of the same new reference also end with
one proposal; both get a success answer).

| State of the reference | `POST` | `DELETE` |
|---|---|---|
| unknown | creates, 201 | 404 |
| `open` | replaces, 200 (nothing written if every field is the same) | withdraws, 200 |
| `booked` | unchanged, 200, `created: false` (other fields not validated) | 409 |
| `dismissed` | unchanged, 200, `created: false` (other fields not validated) | 409 |

Choose references that stay stable and are unique over time, for example
`verein:sepa:<run>:<kind>:<category>`.

## Errors

Error messages are localised (the language of the account). Match on the
HTTP status and, for 400, on the field name at the start of the message,
never on the rest of the text.

| HTTP | Meaning |
|---|---|
| 400 | A field is invalid. The message starts with the field name, for example `amountCents: ...` |
| 401 | Not authenticated |
| 403 | The account has no sufficient role (reading needs auditor, writing needs bookkeeper) |
| 404 | Unknown reference (`DELETE`) |
| 412 | Header `OCS-APIRequest: true` missing. Sent by Nextcloud itself, outside the OCS envelope: `{"message":"CSRF check failed"}` |
| 409 | Conflict: withdrawing a booked or dismissed proposal, or the proposal changed while it was being replaced |
| 423 | The date lies in a closed financial year (only for new or open proposals) |
| 429 | 500 open proposals exist and your request would create another one; withdraw some first. Replacing an open proposal still works at the limit |

## Limits

- `externalRef` 1 to 190 characters without whitespace at the beginning or
  end, `description` 1 to 255, `group` up to 190, `source` up to 64.
- `date` a valid date in the years 2000 to 2100.
- `amountCents` an integer, not 0, absolute value at most 100000000000.
- At most **500 open proposals** per club (the limit applies only when a new
  proposal would be created); lists return at most 500 entries.
- The chip splits a bank row into at most **49 parts** (distinct accounts of
  one group); a larger group gets no chip but can still be booked by hand.
- The bookkeeper can only apply a group to a bank row if all its proposals
  have an `accountId`; proposals without one can still be booked by hand.

## What the bookkeeper sees

(For orientation; the user manual describes it in chapter 4.1.) Open
proposals appear in the section "Proposals from other apps" under "To
assign", for bookkeepers only. A chip "Split as proposed by ..." appears at
a bank row only if the match is unambiguous: one candidate (a group, or a
single proposal without group) adds up to the row amount, every proposal of
it has an account, all dates are within 7 days of the booking date, and the
candidate fits no other open bank row. A group with mixed signs gives no
chip. Two proposals of a group on the same account are merged into one part
with cost-centre shares. The chip's tooltip lists text and amount of each
proposal it stands for.

If all proposals of the chip are on one account, a click assigns the bank
row at once, with the cost-centre shares (a dialog opens first only if that
account requires a detail the proposals do not bring). If they are on
several accounts, the click opens the split dialog, where the bookkeeper can
still change accounts and amounts before confirming; the proposals are then
marked as booked with what was actually booked.

The bookkeeper is told to use "Create entry" only for money that never
appears as a bank row. If the bank row was already assigned without the
chip and no chip can be offered, the bookkeeper discards the proposals (see
the status model).

## Worked example 1: a SEPA collection in several proposals

The membership app runs a collection (run id `sepa-run-2027-01`). The bank
will show one credit of 1,600.00 EUR. Deliver one proposal per category, all
with the same `group`:

```sh
curl -s -u USER:APP-PASSWORD -H 'OCS-APIRequest: true' -H 'Content-Type: application/json' \
  -X POST 'https://cloud.example.org/ocs/v2.php/apps/vereinsbuchhaltung/api/v1/proposals?format=json' \
  -d '{"externalRef": "vereinsverwaltung:beitrag:2027-01:erwachsene",
       "date": "2027-01-05", "amountCents": 124000,
       "description": "Membership fees January 2027, adults",
       "accountId": 17, "costCenterId": 5,
       "group": "sepa-run-2027-01", "source": "Vereinsverwaltung"}'

curl -s -u USER:APP-PASSWORD -H 'OCS-APIRequest: true' -H 'Content-Type: application/json' \
  -X POST 'https://cloud.example.org/ocs/v2.php/apps/vereinsbuchhaltung/api/v1/proposals?format=json' \
  -d '{"externalRef": "vereinsverwaltung:beitrag:2027-01:jugendliche",
       "date": "2027-01-05", "amountCents": 36000,
       "description": "Membership fees January 2027, youth",
       "accountId": 17, "costCenterId": 6,
       "group": "sepa-run-2027-01", "source": "Vereinsverwaltung"}'
```

Both calls answer 201. (`costCenterId` is optional and only accepted if the
club uses cost centres; 5 is "Adults" and 6 is "Youth", as in the
cost-centre list above.) Once the bank row of 1,600.00 EUR is imported (within
7 days of 2027-01-05), the bookkeeper sees the chip "Split as proposed by
Vereinsverwaltung" at that row. Both proposals are on the same account, so they are merged into one part
on account 17 with two cost-centre shares (1,240.00 and 360.00 EUR); one
click on the chip assigns the bank row and marks both proposals `booked`.
Check with:

```sh
curl -s -u USER:APP-PASSWORD -H 'OCS-APIRequest: true' \
  'https://cloud.example.org/ocs/v2.php/apps/vereinsbuchhaltung/api/v1/proposals?format=json&status=booked'
```

If a member drops out before the debit is submitted, replace the affected
proposal with the corrected amount (same `externalRef`, status still `open`),
or withdraw it with `DELETE`.

## Worked example 2: a returned debit

A debit of 30.00 EUR for member M-0042 came back. Deliver a **negative**
proposal with its own reference and no group:

```sh
curl -s -u USER:APP-PASSWORD -H 'OCS-APIRequest: true' -H 'Content-Type: application/json' \
  -X POST 'https://cloud.example.org/ocs/v2.php/apps/vereinsbuchhaltung/api/v1/proposals?format=json' \
  -d '{"externalRef": "vereinsverwaltung:ruecklastschrift:2027-02-03:M-0042",
       "date": "2027-02-03", "amountCents": -3000,
       "description": "Returned debit M-0042",
       "accountId": 17, "source": "Vereinsverwaltung"}'
```

The bank statement shows a debit of 30.00 EUR; the bookkeeper sees the
proposal as a candidate for that row. A negative proposal on an income
account is a reversal of income: in simple booking mode the bookkeeper has to
choose the category by hand (a hint says so), in expert mode debit and credit
are prefilled.
