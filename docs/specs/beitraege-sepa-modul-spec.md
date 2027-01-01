# Spec: Beiträge und SEPA

**Stand:** umgesetzt seit v0.35.0 (PR [#98](https://github.com/AndiMb/nc_vereinsbuchhaltung/pull/98)), im Dezember 2026 auf den geltenden Stand verdichtet. Die ausführliche Fassung mit Umbaupfad, Ticketzuordnung und Prototypen steht in der Git-Historie dieser Datei.

Diese Datei hält die Einzelheiten des Moduls zum Nachschlagen fest; die geltenden Anforderungen stehen in [anforderungen.md](../anforderungen.md). Die Bedienung beschreibt das [Handbuch](../../HANDBUCH.md) (Kapitel 13).

- **Abschnittsnummern nicht verschieben.** Hunderte Kommentare in Code und Tests verweisen darauf („Spec §3.5“).
- Kürzel wie **T31** in Code-Kommentaren meinen Tickets eines Entscheidungsprozesses außerhalb dieses Repos. Ihr Ergebnis steht im jeweils danebenstehenden Abschnitt.

## 1. Zielbild und Prämissen

### 1.1 Ziel

Mitglieder (auch ohne Nextcloud-Konto), SEPA-Mandate mit vollem Lebenszyklus, Beitragsgruppen mit anteiligem Beitrag und Untergrenzen, ein automatischer Einzugszyklus mit ausdrücklicher Freigabe, strukturierte Rücklastschrift-Erkennung mit Mahnwesen, Self-Service, Beitragsbestätigungen und ein DSGVO-konformes Löschkonzept.

### 1.2 Umbau-Härte

- Die Kern-Buchhaltung (Journal, Konten, `vbh_open_items`) bekommt nur additive Migrationen. Der Import-Hash (`RowNormalizer::computeHash()`) darf nicht kippen.
- Das frühere flache Beitragsmodul ist entfernt (Migration `000157`), seine Daten hat Migration `000158` übernommen. `vbh_open_items.mandate_id` bleibt als ungenutzte Altspalte stehen. Alt-Tabellen gibt es nur noch auf Instanzen, auf denen sich etwas nicht übernehmen ließ.

### 1.3 Prämissen

- Keine Vereins-Besonderheiten im Code; ein Verein je Nextcloud-Instanz.
- „Der Bankauszug ist die Wahrheit“: keine Buchung ohne bestätigten Bankumsatz, nichts bucht automatisch.
- Einreichung bei der Bank von Hand (XML herunterladen und hochladen).
- Zahler = Mitglied (keine Familien- oder Sammelmandate, §10).
- Rücklastschriften kommen nur aus dem eigenen Bankimport oder von Hand.

### 1.4 Hausregeln

- Oberfläche, Kommentare und Commits deutsch; Bezeichner (Klassen, Tabellen, Spalten, Methoden) englisch.
- Enum-Werte deutsch, wo es ein Fachbegriff ist, englisch, wo es Technik ist (§13.1).
- Alle deutschen Mail- und Oberflächentexte in **Sie-Form**. Bei verknüpftem Konto mit Sprache `de` liefert `l10n/de.json` die Du-Fassung.

## 2. Domänenmodell

### 2.1 Gesamtbild

```text
Verein (Creditor) ······················ App-Konfiguration

Mitglied (Member) ─┬─ 0..1 Kontoverknüpfung → Nextcloud-Konto (unique)
                   ├─ 0..n Mandat (Mandate) · höchstens EIN LEBENDES · IBAN + Kontoinhaber am Mandat
                   │     ├─ 0..n MandateAmendment (offene Meldung an die Bank)
                   │     ├─ 0..n MandateEvent (Historie, nur anfügen)
                   │     └─ 1 MandateLegalTextVersion (festgelegt bei Anzeige)
                   └─ 0..n Zuweisung (Assignment) → Beitragsgruppe (Contribution Group)
                         ├─ 0..n AssignmentEvent (Historie, nur anfügen)
                         └─ 0..n Forderung (Claim) · hängt immer am Mitglied, die Zuweisung ist optional
                               ├─ 0..1 Einzugsposten (Debit Item) → 0..1 Rücklastschrift (Returned Debit)
                               ├─ 0..n Mahnversand (Dunning Notice), je Stufe
                               └─ 0..1 aktive Stundung

Lastschriftlauf (Debit Batch) ─── 1..n Einzugsposten · EIN Einzugstermin · entsteht erst bei Freigabe
```

### 2.2 Entitäten im Detail

#### Verein (Creditor)

Einmalige Konfiguration: Name, IBAN, Gläubiger-Identifikationsnummer.

#### Mitglied (Member)

| Feld | Regel |
|---|---|
| `member_type` | `person` (Vorgabe) oder `organisation` |
| `first_name`, `last_name` / `organization_name` | Pflicht je nach Typ |
| `email` | optional, **nicht** eindeutig (Familienadressen sind normal); Voraussetzung für Lastschrift |
| `phone`, Adresse | optional |
| `member_number` | optional, eindeutig, **nie automatisch vergeben** oder vorgeschlagen |
| `joined_at`, `left_at` | der Zeitraum *ist* der Status, es gibt kein Archivfeld; `left_at` darf in der Zukunft liegen |
| `nc_user_id` | optional, eindeutig; sagt „dieses Konto *ist* dieses Mitglied“, ist kein Zugriffsrecht (§3.1) |
| `internal_note` | im Self-Service nicht sichtbar |

Kontaktdaten pflegt das Mitglied, Vereinsdaten der Verein. Bewusst nicht erfasst: Anrede. Das Geburtsdatum (`birth_date`, optional) kam in v0.65.0 für Geburtstage und Jubiläen hinzu.

Wird das Nextcloud-Konto gelöscht, leert das nur `nc_user_id`. Die Mailadresse des Kontos wandert nach `member.email`, **nur wenn das Feld leer ist**, und es entsteht eine Aufgabe.

Seit v0.62.0 gibt es auch Akten externer Spender (#406): mit Mandat, aber nicht als Mitglied gezählt.

#### Mandat (Mandate)

Vier Zustände, nur `aktiv` ist einzugsfähig. Je Mitglied gibt es höchstens ein Mandat, das nicht `erloschen` ist.

| Zustand | Bedeutung |
|---|---|
| `entwurf` | Daten liegen vor, Unterschrift oder Zustimmung fehlt |
| `aktiv` | einzugsfähig |
| `ausgesetzt` | vorübergehend gesperrt (`manuell` oder `ruecklastschrift`) |
| `erloschen` | endgültig, mit Grund `widerrufen`, `ersetzt`, `verfallen`, `beendet` oder `verworfen` |

- **Aktivierung:** `papier` durch die Kassenführung, Pflicht ist das Unterschriftsdatum. Ein fehlender Nachweis ist nur ein abschaltbarer Hinweis. `elektronisch` (Nextcloud-Konto oder Einmal-Link per Mail) aktiviert sich mit der Zustimmung selbst; als Beweis werden Textversion, Zeitpunkt, IP, User-Agent und handelnde Person gespeichert. `qes` ist vorgesehen, aber nicht umgesetzt.
- **Entwurf (#118):** Die Kassenführung kann IBAN, BIC und Kontoinhaber ohne Amendment korrigieren (macht einen verschickten Einmal-Link ungültig) oder den Entwurf mit Pflicht-Notiz verwerfen. Das Mitglied darf den eigenen Entwurf nur verwerfen.
- **Änderung der Bankverbindung:**

  | Fall | Folge |
  |---|---|
  | IBAN/BIC neu, Kontoinhaber gleich | dasselbe Mandat, `MandateAmendment` (`account`), keine neue Unterschrift |
  | anderer Kontoinhaber | **neues Mandat**, das alte endet mit `ersetzt` |
  | Name derselben Person geändert | stille Korrektur |

  Ein Amendment ist `open`, bis ein eingereichter Posten es überträgt (`transmitted`). Kommt dieser Posten zurück, ist es wieder `open`.
- **Sequenztyp:** immer `RCUR`, nie `FRST` (§8).
- **Verfall:** 36 Monate nach `last_presented_due_date`, ersatzweise nach dem Unterschriftsdatum. Der Tageslauf setzt `verfallen` und warnt 180 Tage vorher. `last_presented_due_date` wird bei der Einreichung gesetzt und nie zurückgenommen, auch nicht nach einer Rücklastschrift.
- **Sperre:** nur von Hand mit Pflicht-Notiz aufzuheben, nie automatisch. Offene Forderungen bleiben offen.
- **Widerruf/Austritt:** Ein Widerruf ist endgültig. Nach dem Austritt endet das Mandat automatisch, **sobald keine Forderung mehr offen ist**.
- **Historie:** Jede Änderung steht im `MandateEvent` mit `actor_type` (`member`, `staff`, `system`), Person und Stellvertretungs-Notiz, die IBAN nur maskiert.
- **Mandatsreferenz:** `<Präfix>-<laufende Nummer>`, überschreibbar, eindeutig und nach SEPA-Regeln geprüft (#451).
- **Formular:** Das druckbare Mandatsformular entsteht aus demselben versionierten Rechtstext wie die elektronische Zustimmung.

#### Beitragsgruppe (Contribution Group)

Name, Untergrenze, Standardbeitrag, erlaubte Turnusse (Teilmenge von 1, 2, 3, 4, 6, 12 Monaten), Standardturnus, aktiv. Keine Historisierung: Was ein Mitglied wann schuldete, steht in der Forderung.

Betragsbasis `month`, `year` (§3.3) oder, nur bei Spendengruppen, `interval`. Spendengruppen (#406) haben einen festen Betrag je Einzug, keine Untergrenze, keine anteilige Berechnung und auf Wunsch ein eigenes Erlöskonto.

#### Zuweisung (Assignment)

Verbindet Mitglied und Gruppe für einen Zeitraum (`valid_from`, `valid_to`), mit Turnus, Betrag und Zahlungsart `direct_debit` (Vorgabe) oder `ueberweisung`.

- `valid_from` liegt nie in der Vergangenheit; Nachforderungen laufen über eine manuelle Einzelforderung.
- Mehrere Zuweisungen je Mitglied sind erlaubt, zur selben Gruppe aber nicht überlappend.
- Eine individuelle Untergrenze ersetzt die der Gruppe **in beide Richtungen**; nur die Kassenführung setzt sie.
- Jede Änderung steht im `AssignmentEvent`.

#### Forderung (Claim)

Zeile in `vbh_open_items` mit `member_id`, keine eigene Tabelle. Typ `beitrag`, `gebuehr` oder `spende`; Bezeichnung ist bei manuellen Forderungen Pflicht.

In `status` stehen nur `open`, `paid`, `cancelled` und `waived`. Der fachliche Zustand ist **abgeleitet**:

| Zustand | Ableitung |
|---|---|
| offen | kein Posten in lebendem Lauf, nicht erledigt |
| im Einzug | Posten in freigegebenem oder eingereichtem Lauf, Termin noch nicht erreicht |
| eingezogen | Posten in eingereichtem Lauf, Termin vorbei, keine Rücklastschrift – oder als bezahlt vermerkt |
| zurückgegeben, wieder offen | Rücklastschrift am Posten |
| storniert | `cancelled_at` gesetzt |

`prenotified_at` ist die Sperrgrenze für Änderungen. Eine Forderung hat **höchstens einen Einzugsposten**, es gibt keinen Wiedereinzug.

#### Einzugsposten (Debit Item)

Momentaufnahme, die **erst bei der Freigabe** entsteht: Betrag, IBAN, BIC, Kontoinhaber, Mandatsreferenz, `EndToEndId`, Verwendungszweck, Amendment-Angaben (`SMNDA`). Posten und XML-Zeile sind dieselbe Wahrheit. Ein eigener Status existiert nicht.

#### Lastschriftlauf (Debit Batch)

Bündelt alle an einem Einzugstermin fälligen Posten, über alle Turnusse, zu einer pain.008-Datei. **Vor der Freigabe existiert kein Lauf**, davor ist er eine Abfrage.

`freigegeben` → `eingereicht` oder `verworfen` (beide endgültig; Verwerfen mit Begründung). Der Termin lässt sich nur nach hinten verschieben. `msg_id` und `creation_date_time` werden bei der Freigabe eingefroren, die XML-Datei ist damit byte-identisch wieder erzeugbar.

#### Rücklastschrift (Returned Debit)

Höchstens eine je Einzugsposten: Rückgabecode (bei „unbekannt“ mit Freitext), Eingang, Quelle `import` oder `manual`, Bankgebühr laut Auszug.

#### Mahnversand (Dunning Notice)

Eine Zeile je Forderung und Stufe mit Versandzeitpunkt. Das ist die einzige gespeicherte Angabe des Mahnwesens, alles andere wird abgeleitet.

#### Zuordnungs-Vorschlag (Settlement Proposal)

„Diese Gutschrift passt auf diese offene Forderung“, mit Begründung statt Prozentzahl. Bestätigen setzt die Forderung auf bezahlt. Ein unbeurteilter Vorschlag hält die Mahnuhr an, ein abgelehnter bleibt abgelehnt (`vbh_incoming_pay_rejects`).

#### Rechtstext-Version (MandateLegalTextVersion)

Eigene Tabelle, getrennt von den Mailtexten. Eine neue Version entsteht, wenn der Verwalter den Rahmen ändert oder ein Update den Pflichtblock. Bestehende Mandate behalten ihre Version.

#### Terminplan (Due Date Schedule)

**Einstellung, keine Entität und kein Generator.** Je Turnus ein Standard-Einzugstag und je Periode eine überschreibbare Zeile (Schlüssel ist der Periodenindex, nicht das Datum). Termine dürfen sich nicht überholen und müssen im Beitragsjahr liegen.

### 2.3 Begriffe im Code

`Member`, `Mandate`, `MandateAmendment`, `MandateEvent`, `MandateLegalTextVersion`, `ContributionGroup`, `Assignment`, `AssignmentEvent`, `Claim` (auf `OpenItem`), `DunningNotice`, `SettlementProposal`, `DebitBatch`, `DebitItem`, `ReturnedDebit`.

## 3. Fachregeln

### 3.1 Mitgliederverwaltung

- **Aufnahme** in drei Schritten: Stammdaten, Mandat, Beitrag. Mandat und Beitrag sind überspringbar. Fehlt die Mailadresse, fällt die Zahlungsart sichtbar auf Überweisung zurück.
- **CSV-Import legt nur an, gleicht nie ab.** Eine Zeile ist ein Mitglied mit zwei optionalen Blöcken (Mandat, Zuweisung).
  - Doppelt sind Zeilen mit vorhandener Mitgliedsnummer oder vorhandenem Konto (übersprungen); gleiche Namen ergeben nur eine Warnung. Die Mailadresse ist kein Schlüssel.
  - Eine Zeile mit IBAN, Kontoinhaber und Mandatsdatum ergibt ein aktives Mandat; die Bestätigung „die unterschriebenen Mandate liegen vor“ ist die nötige Handlung.
  - Startdatum ohne Betrag nimmt Betrag und Turnus aus der Gruppe. Ohne Startdatum oder auflösbare Gruppe entsteht kein Beitrag.
- **Kontoverknüpfung gilt erst nach Bestätigung durch das Mitglied (#295).** Die Verwaltung verknüpft, ein Einmal-Link (7 Tage, nur als Hash gespeichert) geht an die Mailadresse **des Mitglieds**, und nur das verknüpfte, angemeldete Konto kann bestätigen. Grund: Die Mailadresse im Nextcloud-Profil setzt jedes Konto selbst und ungeprüft. Vorschläge anhand der Mailadresse sind nie vorausgewählt.
- **Austritt** ist ein Vorgang mit Wirkungsvorschau: Offene Zuweisungen enden, offene Forderungen bleiben und werden weiter gemahnt.
- **Löschen** nur, solange weder Mandat (auch kein Entwurf) noch Zuweisung noch Forderung am Mitglied hängt. Sonst hilft die Anonymisierung (§3.8).

### 3.2 Mandats-Lifecycle

Modell siehe [§2.2](#mandat-mandate). Geprüft wird das Mandat zweimal: bei der Forderungserzeugung und bei der Freigabe. Nach der Einreichung prüft nichts mehr.

Nachweise sind echte Nextcloud-Dateien im Ordner `mandate_document_folder` (Vorgabe `/SEPA-Mandate`), referenziert über die Datei-ID.

### 3.3 Beitragsgruppen und Zuweisungen

**Leitsatz:** Der Monatsbeitrag ist das Atom. Einzugsbetrag = Monatsbeitrag × Turnusmonate; es wird nicht geteilt oder gerundet.

- **Ausnahme Jahresbetrag (#270):** Bei Betragsbasis `year` stehen die Beträge in eigenen Spalten (`*_annual_*`), erlaubt ist nur Turnus 12. Ein volles Jahr kostet genau den Jahresbetrag. Im angebrochenen Jahr gilt je nach Schalter `prorate` der volle Betrag oder Jahresbetrag × Monate ÷ 12, kaufmännisch gerundet. Nur dort wird geteilt (`ContributionAmount`). Die Basis einer Gruppe steht fest, sobald sie Zuweisungen hat.
- **Beitragsjahr** je Verein mit einstellbarem Startmonat. Periode und Einzugstermin sind verschiedene Dinge.
- **Anteilig** monatsgenau: Angebrochene Monate zählen an beiden Enden voll.
- **Höhere Untergrenze:** hebt betroffene Zuweisungen nach einer Vorschau an; individuelle Untergrenzen bleiben unberührt.
- **Eine Wirksamkeitsregel für alles** (Gruppe, Turnus, Betrag, Untergrenze): wirkt ab der ersten Periode ohne versandte Vorabinfo. Eingezogene Perioden werden nie neu berechnet, es gibt kein Guthaben und keine Erstattung.
- **Manuelle Einzelforderung:** freier Betrag, Pflicht-Bezeichnung, eigener Termin, auch ohne aktives Mandat.

### 3.4 Self-Service

**Leitsatz:** Vertrauen statt Antrag. Änderungen wirken sofort; Leitplanken sind Regeln (Untergrenze, erlaubte Turnusse, Vorabinfo), nicht Menschen.

**Zugang:** über die bestätigte Kontoverknüpfung und `self_service_enabled`, nicht über eine Rolle. Eigener Controller unter `/api/self/*`; die `PermissionMiddleware` löst das Mitglied auf, jede Abfrage filtert darauf. Kein `#[PublicPage]`. Ort: „Mein Bereich → Beitrag“.

| Darf (sofort wirksam) | Darf nicht |
|---|---|
| Mandat erfassen und elektronisch erteilen, widerrufen, eigenen Entwurf verwerfen | Mandat aktivieren, sperren oder Entwurf korrigieren |
| IBAN ändern; Kontoinhaber wechseln (neues Mandat) | einen einzelnen Einzug aussetzen |
| Beitrag erhöhen, senken bis zur Untergrenze; Turnus wechseln | Gruppe wechseln, individuelle Untergrenze ändern |
| Kontaktdaten pflegen, eigene Daten einsehen | Austritt erklären, Forderung als erledigt vermerken |

**Sperrfenster:**

- IBAN: keines, die Änderung gilt bis zur Freigabe.
- Betrag und Turnus: gesperrt, sobald `prenotified_at` gesetzt ist. Der Self-Service **lehnt** eine Änderung, die erst später wirken dürfte, mit Erklärung ab (#76), statt sie zu verschieben. In der Akte wird die Wirksamkeit nur im Ereignis festgehalten.
- Ein neuer Turnus wirkt ab der ersten Periode, die vollständig hinter der letzten eingezogenen liegt.
- Weicht ein freigegebener, noch nicht eingereichter Lauf von den aktuellen Mandatsdaten ab, warnt die App. Er lässt sich verwerfen und neu freigeben.

**Pflicht in der Oberfläche:** Vorschau vor jedem Speichern („Wirkt ab … · erster Einzug am … · Betrag“); IBAN immer maskiert; Rücklastschriften im Klartext, nie als Code; andere Mitglieder nie sichtbar. Widerruf und Kontoinhaberwechsel zeigen Endgültigkeit und offene Summe und bieten den Ausweg („Ich habe nur ein neues Konto“) als Hauptaktion an.

**Benachrichtigungen:** Aufgabe, wo Handlung nötig ist; Aktivitäten-Feed für jede Änderung (Mail-Voreinstellung: an bei Widerruf, aus sonst); immer eine Quittungsmail an das Mitglied, bei neuer Mailadresse an die alte **und** die neue.

**Stellvertretung:** Die Kassenführung handelt für das Mitglied (`actor_type: staff` mit Notiz).

### 3.5 Einzugszyklus

**Leitsatz:** Eine Freigabe, eine Statusmaschine, keine Automatik, die zweimal Geld anfasst.

| Zeitpunkt (einstellbar) | Wer | Was |
|---|---|---|
| D − 21 | – | Aufgabe „Nächster Lauf am …“ mit Anzahl, Summe, Störfällen |
| D − 14 | Tageslauf | Vorabinfo, setzt `prenotified_at` |
| D − 5 | Kassenführung | Freigabe und Einreichung |
| D | Bank | früheste Belastung |

- **Ein Lauf = ein Einzugstermin**, nicht ein Turnus. Dazu gehören auch manuelle und anteilige erste Forderungen mit diesem Termin.
- **Freigeben** erzeugt Momentaufnahme und pain.008 in einem Zug. **Einreichen** ist der zweite Schritt und setzt `last_presented_due_date`.
- Ein verworfener Lauf gibt die Forderungen wieder frei; `EndToEndId`s werden nie wiederverwendet.
- **Nachzügler** fahren am nächsten Termin ihres Turnus, dessen Vorabinfo-Frist noch läuft.
- **Geschäftstage rechnet die Bank.** Die Vorabinfo nennt den „frühesten Einzug“.
- **Störfälle blockieren nie** und werden nicht quittiert; sie sind eine Abfrage (§7).
- **Überweiser** bekommen Forderungen, aber weder Einzugsposten noch Vorabinfo noch Störfall.
- **Kein Wiedereinzug:** Nach einer Rücklastschrift folgt eine Zahlungsaufforderung (§3.6).
- **Verpasste Frist:** blockiert und verschiebt nichts, die Aufgabe wird nur dringender.
- Die XML-Ablage in einem Nextcloud-Ordner ist freiwillig und zunächst aus, weil die Datei alle IBANs im Klartext enthält.
- „Vom Verein informiert“ (#405) ersetzt die Vorabinfo an einer Forderung.

### 3.6 Rücklastschriften und Mahnwesen

**Rückgabe-Klassen**, fest aus dem ISO-Code abgeleitet (`ReturnReasonClassifier`), nicht gespeichert:

| Klasse | Codes | Mandat | Zahlungsaufforderung | Aufgabe |
|---|---|---|---|---|
| `insufficient_funds` | AM04, MS03 | – | sofort | Hinweis |
| `account_unusable` | AC01, AC04, AC06, AC13, AG01, RC01, BE05 | sperren | sofort | dringend |
| `disputed` | MD01, MD06, MS02, SL01 | sperren | sofort | dringend |
| `deceased` | MD07 | sperren | nein | dringend |
| `technical` | AM05, AG02, FF01, FF05, TM01, DT01, RR01–04, FOCR, CNOR, DNOR | – | nein | dringend |
| `unknown` | alle übrigen | – | nein | dringend |

Kein Code beendet ein Mandat automatisch.

**Bankgebühr weitergeben:** zunächst aus; genau die Gebühr laut Auszug, automatisch nur bei `insufficient_funds` und `account_unusable`. Die Gebührenforderung wird nie eingezogen.

**Mahnstufen**, gebündelt je Mitglied:

| Stufe | Name | Auslöser |
|---|---|---|
| 0 | Zahlungsaufforderung | sofort nach Rücklastschrift oder Widerruf mit offenen Forderungen; bei Überweisern mit Vorabinfo-Vorlauf |
| 1 | Zahlungserinnerung | Zahlungsziel + Mahnabstand (Vorgabe 14 Tage) |
| 2 | Mahnung | + Mahnabstand, kündigt die Eskalation an |
| – | Eskalation | + Mahnabstand: Aufgabe für den Vorstand, danach keine Automatik |

- Eine Stundung nimmt die Forderung aus der Mahnung; danach läuft die Uhr von der erreichten Stufe weiter.
- Spenden (`spende`) sind freiwillig und werden nicht gemahnt.
- **Storno** („hätte nie existieren dürfen“) geht nur vor der Einreichung, **Erlass** („war berechtigt, wir verzichten“) jederzeit. Beide verlangen eine Begründung.
- Zahlungseingänge erzeugen Vorschläge, sie erledigen nichts von selbst.
- Mitglieder sehen je Klasse einen Klartext. Die Codes sehen nur `buchhalter` und `verwalter`.

### 3.7 Beitragsbestätigung

Informeller Beleg, **keine** Zuwendungsbestätigung nach § 10b EStG (die ist ein eigenes Modul).

- Live-Ansicht zum Drucken, kein gespeichertes Dokument und kein Sammellauf.
- Umfasst das **Beitragsjahr**, nicht das Geschäftsjahr: bezahlte Beitragsforderungen mit Summe, ohne Gebühren.
- Zugeordnet nach **Fälligkeitsperiode**, nicht nach Zahlungsdatum.
- Zugang über den Self-Service oder die Kassenführung, kein Link ohne Anmeldung.

### 3.8 DSGVO

- **Frist:** 10 Jahre nach Ende des Kalenderjahres der letzten zugehörigen Buchung, fest im Code. Spenden und Zuwendungsbestätigungen zählen mit. Zusätzlich muss das Mitglied **ausgetreten** sein und darf **kein lebendes Mandat** haben.
- **Auslöser:** Die App schlägt vor, die Kassenführung bestätigt je Mitglied. Nie automatisch, weil unumkehrbar.
- **Umfang:** Name und Kontakt, Bankdaten aller Mandate, Freitexte in der verknüpften Historie. Codes, Beträge, Daten und Status bleiben.
- **Geschwärzt bleibt geschwärzt (#296):** Kein Weg schreibt Personendaten zurück.
- **Auskunft (Art. 15):** druckbare „Datenübersicht“ in der Akte und unter „Meine Daten“. Kein maschinenlesbarer Export (Art. 20).
- **„Alle Daten löschen“ (#123):** entfernt in einer Transaktion Buchungen, Forderungen und alles, was daran hängt (Läufe, Posten, Rücklastschriften, Mahnungen, Abgleichdaten).
  - **Bleibt:** Mitglieder, Mandate, Gruppen, Zuweisungen, Historien, Rechtstexte, Einstellungen, Änderungsprotokoll.
  - Verweise auf Gelöschtes werden gelöst. Eine Sperre bleibt, übertragene Amendments werden wieder `open`, `last_presented_due_date` bleibt (die Vorlage bei der Bank ist geschehen).
  - XML-Kopien im Nextcloud-Ordner bleiben liegen.
  - `ResetServiceTest` verlangt für jede neue Tabelle die Entscheidung „leeren“ oder „behalten“.

### 3.9 Rollen und Rechte

**Leitsatz:** laufende Arbeit = `buchhalter`, Einstellungen = `verwalter`. Self-Service ist keine Rolle.

| Handlung | ab Rolle |
|---|---|
| Einzug lesen (Läufe, Forderungen, Rücklastschriften), IBAN maskiert | `revisor` |
| Mitgliederakten, Zuweisungen, volle IBAN | `buchhalter` |
| Freigabe, Einreichung, Mandate, Untergrenzen, Erledigen, Erlass, Stundung, Import, Einzugstage | `buchhalter` |
| Einstellungen (Beitragsjahr, Vorläufe, XML-Ablage, Self-Service, Gebührenkonto, Rechtstext), Rechtevergabe | `verwalter` |

- Jede Controller-Methode des Moduls trägt ausdrücklich `#[RequiresRole]`, gesichert durch `ControllerRoleDeclarationTest`. Ausgenommen sind der Self-Service und die öffentliche Zustimmungsseite.
- **Personalunion:** Der Kanal entscheidet, nicht die Person. Über „Mein Bereich“ handelt ein `member`, über die Akte `staff`, auch an der eigenen.

### 3.10 Kontierung

- **Sammelgutschrift:** wird über den vorhandenen Weg `BookingService::assignParts()` gebucht, aufgeteilt nach Erlöskonto aus dem Lauf, erkannt über `batch_reference` (= `PmtInfId`). Buchen und Erledigen sind ein Schritt.
- **Rücklastschrift:** zwei Gegenzeilen, Ursprungsbetrag (OAMT) zurück auf das Erlöskonto, Gebühr (COAM) auf das „Konto für Rücklastschriftgebühren“.
- **Erlass und Storno:** kein Buchungssatz.
- **Jahresgrenze:** Es zählt das Datum des Bankumsatzes; `PeriodService::assertOpen()` prüft dessen Periode.

### 3.11 Textbausteine

| Text | Regeln |
|---|---|
| Vorabinfo-Mail (T31) | Liste mit Bezeichnung, Periode, Betrag; „Frühester Einzug“ als eigene Zeile; Hinweis auf die Änderungsgrenze; Betreff ohne „SEPA“; Anrede „Guten Tag {Name},“. Seit v0.62.0 anpassbar, auch je Gruppe, und auf Wunsch je Konto gebündelt (`PreNotificationTemplate`); `{positionen}` ist Pflicht, Mandatsreferenz und Gläubiger-ID werden sonst angehängt. |
| Zahlungsaufforderung, Erinnerung, Mahnung (T32) | gebündelt je Mitglied, Grund je Position, Einzelüberweisungen mit GiroCode je Position, kein Rechtsvokabular |
| Self-Service-Quittung (T33) | ein Gerüst mit vier Bausteinen: was, ab wann, welcher Einzug, Stellvertretung. Bei neuer Mailadresse eigene Warnung an die alte Adresse, neue maskiert, ohne Rücknahme-Link |
| Mandats-Rechtstext (T34) | geschützter Pflichtblock der Deutschen Kreditwirtschaft und freier Rahmen; Version festgelegt bei Anzeige; für Papier und elektronisch derselbe Text; **nur Deutsch** |

GiroCode mit `chillerlan/php-qrcode`. Fehlt `gd` oder die Bibliothek, geht die Mail ohne Code raus, und der Fehler steht im Log.

## 4. Datenmodell

| Tabelle | Inhalt |
|---|---|
| `vbh_members` | Mitglied |
| `vbh_mandates`, `vbh_mandate_events`, `vbh_mandate_amendments`, `vbh_mandate_activation_tokens`, `vbh_mandate_legal_text_versions` | Mandat |
| `vbh_contribution_groups`, `vbh_assignments`, `vbh_assignment_events` | Beitrag |
| `vbh_open_items` (geteilt) | Forderung |
| `vbh_debit_batches`, `vbh_debit_items`, `vbh_returned_debits` | Einzug |
| `vbh_dunning_notices`, `vbh_incoming_pay_rejects` | Mahnversand, abgelehnte Vorschläge |
| `vbh_bank_tx_sepa_details` | SEPA-Angaben zum Bankumsatz (§5) |

`vbh_bank_tx` bleibt unverändert, damit der Import-Hash stabil bleibt.

## 5. Bankimport

`vbh_bank_tx_sepa_details` hält eine Zeile je Einzelumsatz (`TxDtls` in camt) bzw. je MT940- oder CSV-Buchung mit Referenz.

| Feld | camt / MT940 / Sparkassen-CSV | Zweck |
|---|---|---|
| `end_to_end_id` | `Refs/EndToEndId` / `EREF+` / „Kundenreferenz (End-to-End)“ | Zuordnung Stufe 1 |
| `mandate_reference` | `Refs/MndtId` / `MREF+` / „Mandatsreferenz“ | Zuordnung Stufe 2 |
| `return_reason_code` | `RtrInf/Rsn/Cd` / `?34` (nur 901–918, **nie raten**) / – | Klasse (§3.6) |
| `return_reason_text` | `RtrInf/AddtlInf` / Verwendungszweck / Verwendungszweck | Anzeige |
| `original_amount_cents` | `AmtDtls/TxAmt` / `OAMT+`, `/OCMT/` / „Lastschrift Ursprungsbetrag“ | Betrag der Forderung |
| `charges_cents` | `Chrgs` / `COAM+`, `/CHGS/` / „Auslagenersatz Ruecklastschrift“ | Gebühr |
| `gvc` | `BkTxCd/Prtry/Cd` / Anfang von `:86:` / – | Erkennung |
| `batch_reference` | `Btch/PmtInfId` / `KREF+` / „Sammlerreferenz“ | Zuordnung zum Lauf |

- **Rückgabe erkannt an:** GVC 108/109 oder `RtrInf` (camt), GVC (MT940), negativem Betrag mit Ursprungsbetrag oder Auslagenersatz (CSV). Für Formate ohne Referenzen bleibt die Textsuche.
- **Zuordnung** in drei Stufen, alle nur als Vorschlag: `end_to_end_id`; Mandatsreferenz + Betrag; Betrag + IBAN (nur bei Rückgabe-Signal). Bei mehreren Treffern stehen alle zur Wahl, ohne Treffer entsteht eine Aufgabe.
- **Dubletten:** höchstens eine Rücklastschrift je Posten.
- **Sammler:** Gebucht wird erst, wenn alle Einzelzeilen beurteilt sind.
- MT940: Teilfelder erst zusammensetzen, dann an den SEPA-Präfixen trennen, weil Präfixe über Feldgrenzen umbrechen.

## 6. Oberfläche

- Reiter **Mitglieder** mit Mitgliederliste, *Geburtstage und Jubiläen* und *Statistik*; Revisoren sehen ihn nicht.
- Reiter **Beiträge** mit *Einzug*, *Beitragsgruppen* und *Spenden*. Revisoren sehen nur *Einzug*.
- *Einzug* enthält Zeitstrahl und Läufe, Forderungen und den Bankabgleich.
- Die Akte ist seit v0.65.0 eine eigene Seite an der Stelle der Liste.
- Aufgaben stehen in einem Flyout mit Zähler, erreichbar aus der ganzen App.
- Einstellungen liegen unter *Nextcloud-Einstellungen → Vereinsbuchhaltung*.

## 7. Tageslauf und Aufgaben

| Job | Wirkung |
|---|---|
| Einzugszyklus | Forderungen anlegen, Vorabinfos versenden |
| Mandatsverfall | `verfallen` nach 36 Monaten |
| Austritt | Zuweisungen beenden; Mandat beenden, sobald nichts mehr offen ist |
| Mahnstufen | Stufe 1 und 2 (Stufe 0 kommt ereignisgesteuert) |

Alle Läufe sind wiederholbar. Der Versand wird **vor** der Mail vermerkt und bei einem Fehler zurückgenommen, damit nichts doppelt rausgeht (#449).

Die **Aufgabenliste** ist eine Abfrage ohne Quittieren, mit den Schweregraden `handlungsbedarf` und `hinweis`: kein Mandat trotz Lastschrift · Entwurf wartet auf Unterschrift oder Zustimmung (ab 14 Tagen dringend) · Mandat gesperrt, beendet, ohne Nachweis oder bald verfallen · Vorabinfo nicht zustellbar · ausgetreten mit offenen Forderungen · Mahnung eskaliert · Freigabe fällig oder Einreichung überfällig · überfällige Überweiser, Rücklastschriften, Forderungen nach Widerruf · anonymisierungsreif · Konto gelöscht.

Gespeichert sind nur „Konto gelöscht“ und „N Mitglieder übernommen“. Sie verschwinden nach 30 Tagen oder sobald sie sich erledigt haben.

## 8. SEPA-Regelwerk

Geprüft im August 2026 gegen EPC SDD Core Rulebook 2025 v1.1, EPC-Richtlinien zu pain.008, Bundesbank-Verfahrensregeln und DK-Anlage 3.

| Regel | Vorgabe | Umsetzung |
|---|---|---|
| Kontowechsel | `AmdmntInd=true`, `OrgnlDbtrAcct=SMNDA` bei **jedem** Wechsel, `OrgnlDbtrAgt` leer | `MandateAmendment` |
| Sequenztyp | `FRST` seit 11/2016 freiwillig, auch nach Amendment weiter `RCUR` | immer `RCUR` |
| Vorlagefrist | D−1 bis D−14 | Puffer einstellbar, Vorgabe 5 Tage |
| Mandatsverfall | 36 Monate nach der letzten vorgelegten, auch gescheiterten Lastschrift | §2.2 |
| Vorabinfo | 14 Tage, formfrei, Betrag und Fälligkeit; verkürzbar | §3.5 |
| Mandatstext | „SEPA-Lastschriftmandat“, Mustertext der DK, Referenz, Name, IBAN, Gläubiger-ID, Zahlungsart, Datum, Unterschrift | §3.11 |
| Aufbewahrung | mindestens 14 Monate nach Erlöschen | überdeckt durch §3.8 |
| Rückgabe | D+5; autorisiert 8 Wochen; nicht autorisiert 13 Monate | endgültig nach etwa 14 Monaten |
| Elektronisch ohne QES | zulässig, Beweislast beim Gläubiger | Beweisangaben am Mandat |

## 9. Banking-API (nur geprüft)

- Über PSD2-Schnittstellen lassen sich **keine Lastschriften einreichen**, nur über EBICS, FinTS, Datei-Upload oder einen Zahlungsdienstleister.
- Zu selbst betriebener Software passen nur FinTS/EBICS direkt oder ein eigenes Konto beim Dienstleister. Sammeldienste verlangen den App-Anbieter als Vertragspartner.
- Empfehlung, falls es je gebraucht wird: FinTS oder EBICS als freiwilliger Komfort, ohne Beteiligung am Zahlungsstrom.

## 10. Bewusst nicht enthalten

- **Familien- und Sammelmandate:** nicht verbaut, aber nicht vorgesehen.
- **Automatische Einreichung** (EBICS).
- **Self-Service ohne Nextcloud-Konto:** wäre eine öffentlich erreichbare Fläche mit Bankdaten. Ausnahme ist der Einmal-Link für die Mandatserteilung.
- **Wiedereinzug nach Rücklastschrift:** Nachrüsten hieße, „ein Posten je Forderung“ aufzugeben.
- **Vorabinfo auf Papier:** ohne Mailadresse keine Lastschrift. Von Hand informieren und vermerken geht seit v0.62.0.
- **Eigener Bankkalender**, **Jahres-Vorabinfo**, **Self-Service nur zum Lesen**.

## 11. Abgrenzung zum offenen Posten

Forderung und offener Posten sind technisch dieselbe Zeile. „Forderung“ heißt sie in der Oberfläche, wenn sie eine `member_id` hat; „offener Posten“ ist der Oberbegriff. *Buchungen → Offene Posten* zeigt Forderungen **nur lesend**: Die allgemeinen Schreibwege lehnen sie mit 400 ab (#121), die Regeln aus §3.6 setzt allein der `ClaimService` durch.

## 12. Umbaupfad

Abgeschlossen, siehe §1.2.

## 13. Sprachregeln

### 13.1 Enum-Werte

Fachbegriffe deutsch (`aktiv`, `beitrag`, `freigegeben`), Technik und ältere Bestandswerte englisch (`direct_debit`, `open`, `month`). Neue Werte in einer vorhandenen Spalte folgen deren Sprache; deshalb heißt der Erlass in `vbh_open_items.status` `waived`. Bestehende Werte werden nicht nachträglich übersetzt.

### 13.2 Quelle der Rücklastschrift

Zweiwertig: `import` oder `manual`. Eine Anbindung fremder Apps gibt es nicht.

## 14. Bekannte Grenzen

- Die Anonymisierung schwärzt Freitextfelder, nicht aber Personendaten, die schon beim Entstehen im Satz eines Ereignisses standen (etwa „Aktivierungslink versendet an …“). Dokumentiert in `MemberAnonymizationService`.
- **Offene Entscheidung:** Nach „Alle Daten löschen“ legt der Tageslauf Forderungen ab `valid_from` neu an, auch für längst abgerechnete Zeiträume, und verschickt Vorabinfos. Abhilfe heute: Zuweisungen vorher beenden und neu anlegen (Handbuch 12.1). Eine Lösung bräuchte einen Stichtag in `ClaimGenerationService`.
