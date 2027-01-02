# Anforderungen

**Dieses Dokument ist die einzige maßgebliche Liste der geltenden Anforderungen.**
Wer etwas ändert oder neu baut, prüft gegen diese Datei; andere Dokumente müssen
dafür nicht gelesen werden. Stand: 02.01.2027, Version 0.66.0.

- **Zitieren:** Jede Anforderung hat eine Kennung (z. B. `BU-3`). Kennungen werden
  nie neu vergeben; Neues kommt ans Ende des Abschnitts, Entfallenes wird gelöscht.
- **Pflegen:** Wer eine Regel ändert, ändert sie hier im selben Pull Request.
- **Bei Widerspruch** zu einem anderen Dokument gilt diese Datei. Weicht der Code
  ab, ist das ein Fehler in einem von beiden und wird geklärt, nicht übergangen.
- **Nachschlagen** (nur bei Bedarf): Begründungen und verworfene Alternativen in
  [`konzepte.md`](konzepte.md), Einzelheiten wie Datenmodell, Codetabellen und
  JSON-Schemata in [`specs/`](specs/), Bedienung im [Handbuch](../HANDBUCH.md).

Inhalt: [Grundsätze](#1-grundsätze) · [Rollen](#2-rollen-und-rechte) ·
[Buchen und Bank](#3-buchen-bank-und-import) · [Belege](#4-belege) ·
[Geschäftsjahr, Währung, Sicherung](#5-geschäftsjahr-währung-sicherung) ·
[Planung und Berichte](#6-planung-und-berichte) · [Dimensionen](#7-kostenstellen-und-dimensionen) ·
[Rechnungen](#8-rechnungen) · [Spenden](#9-spenden-und-zuwendungsbestätigungen) ·
[Mitglieder](#10-mitglieder) · [Beiträge und SEPA](#11-beiträge-mandate-und-einzug) ·
[Mahnwesen](#12-rücklastschriften-und-mahnwesen) · [Mein Bereich](#13-mein-bereich-self-service) ·
[Auslagen](#14-auslagen-und-reisekosten) · [Datenschutz](#15-datenschutz-und-löschen) ·
[Oberfläche](#16-oberfläche-und-sprache) · [Technik](#17-technik-und-qualität) ·
[Offen](#18-offen) · [Nicht vorgesehen](#19-bewusst-nicht-vorgesehen)

## 1. Grundsätze

Gelten für jede Funktion.

- **G-1 Der Bankauszug ist die Wahrheit.** Automatische Wege buchen nur, was ein Bankumsatz belegt. Rechnungen, Forderungen und Auslagen werden erst mit der Zahlung gebucht (Ist-Prinzip, kein Forderungs- oder Verbindlichkeitskonto). Von Hand buchen bleibt möglich.
- **G-2 Vorschlagen statt handeln.** Erkanntes und KI-Ergebnisse bestätigt ein Mensch. Von selbst bucht die App nur beim Import: nach einer Importregel des Vereins oder bei eindeutiger Rechnungszahlung (RE-9).
- **G-3 Lieber leer als falsch.** Mehrdeutiges bleibt leer und wird gemeldet, nie geraten.
- **G-4 Ein Geldvorgang, eine Buchung.** Doppelklick, parallele Anfragen und Wiederholungen dürfen nichts doppelt buchen, einziehen oder versenden.
- **G-5 Festgeschriebenes bleibt.** Abgeschlossene Zeiträume, ausgestellte Rechnungen, eingereichte Läufe und Historien sind unveränderlich; korrigiert wird durch Storno oder Gegenbuchung.
- **G-6 Nachvollziehbar.** Fachliche Änderungen stehen im Änderungsprotokoll, mit Person und Zeitpunkt.
- **G-7 Optionales bleibt unsichtbar.** Wer ein Modul nicht nutzt, sieht nichts davon; bestehende Ausgaben bleiben zeichengleich. Ausschalten löscht nichts.
- **G-8 Eine Rechenstelle.** Bildschirm, Druck, PDF und CSV beziehen dieselben Zahlen aus demselben Dienst.
- **G-9 Allgemein für Vereine.** Keine Sonderfälle einzelner Vereine im Code; ein Verein je Nextcloud-Instanz.
- **G-10 Bedienbar ohne Buchhaltungs- oder IT-Kenntnisse**, auch am Handy.

## 2. Rollen und Rechte

| Rolle | Darf |
|---|---|
| Revisor | lesen; im Beitragsmodul nur den Einzug, IBAN maskiert; Kontoabstimmung |
| Buchhalter | zusätzlich laufende Arbeit: buchen, Belege, Mitglieder, Mandate, Einzug, Rechnungsentwürfe, Auslagen auszahlen; volle IBAN |
| Verwalter | zusätzlich Einstellungen, Rollen, Jahresabschluss, Zurücksetzen, Sicherung; Rechnungen festschreiben, versenden, stornieren; Auslagen freigeben |
| Nextcloud-Admin | immer wie Verwalter |
| Mitglied (keine Rolle) | „Mein Bereich“ über die bestätigte Kontoverknüpfung |
| Einreicher (keine Rolle) | nur Rechnungen einreichen und die eigenen Einreichungen verfolgen; vom Verwalter freigeschaltete Nextcloud-Nutzer und -Gruppen |

- **RO-1** Der Server prüft jedes Recht; Verstecken in der Oberfläche genügt nicht.
- **RO-2** Controller-Methoden des Beitragsmoduls tragen ausdrücklich `#[RequiresRole]`; ebenso jeder POST, der nur liest.
- **RO-3** Bei Personalunion entscheidet der Weg: „Mein Bereich“ handelt als Mitglied, die Akte als Verein.
- **RO-4** Zurücksetzen, Sicherung, Rollenvergabe und die Freischaltung zum Einreichen von Rechnungen verlangen die Passwortbestätigung.
- **RO-5** Das Einreichen von Rechnungen ist keine Rolle und folgt aus keiner: Auch ein Verwalter braucht die Freischaltung. Geprüft wird an der Kennung des angemeldeten Kontos; Fremdes verhält sich wie nicht vorhanden. Mit dem Nextcloud-Konto verfallen Freischaltung und Zugriff.

## 3. Buchen, Bank und Import

- **BU-1** Ein Bankumsatz wird höchstens einmal gebucht. Verschwindet die Buchung, sind Forderung, Rechnung, Auslage oder Vorschlag wieder offen.
- **BU-2** Umsätze lassen sich aufteilen, auch mit demselben Konto in mehreren Zeilen und mit negativen Teilbeträgen (Buchung auf der Gegenseite).
- **BU-3** Der Import-Hash (`RowNormalizer::computeHash()`) ändert sich nie; sonst gälten alle Umsätze als neu. Dieselbe Datei lässt sich gefahrlos erneut einlesen, auch über Formate hinweg.
- **BU-4** Jeder Zuordnungsversuch beim Import gelingt ganz oder gar nicht.
- **BU-5** Ist das Geldkonto eines Auszugs nicht eindeutig, fragt die Vorschau danach. Importierte Umsätze landen nicht stillschweigend in der Kasse.
- **BU-6 Regeln mit Aufteilung:** beliebig viele feste Beträge, der Rest aufs Restkonto. Ist der Umsatz kleiner als die festen Anteile, greift die Regel nicht. Rechnungstreffer gehen jeder Regel vor.
- **BU-7** Rangfolge der Kontovorschläge: Buchungsvorschläge anderer Apps, Regeln, Historie, zuletzt KI. Die Herkunft wird angezeigt.
- **BU-8 KI-Kontovorschläge** (experimentell): nur über Nextclouds TaskProcessing, nur auf Knopfdruck, erst nach Freigabe durch den Verwalter mit Datenschutzhinweis und Protokolleintrag. Lokale und externe Anbieter sind erlaubt. Namen und Verwendungszweck gehen mit, IBANs nie. Die KI darf „kein Konto“ antworten; Vertrauenswerte werden nicht angezeigt.
- **BU-9 Kontoabstimmung:** vergleicht einen Auszug mit dem Bestand und erklärt die Saldendifferenz restlos. Reiner Bericht, der Auszug wird nicht gespeichert. Zugeordnete Umsätze sind als Letzte Dublettenkandidat.
- **BU-10 Schnittstelle für andere Apps** ([`api/proposals.md`](api/proposals.md)): liefert nur Vorschläge, nie Buchungen. Idempotent über `externalRef`; Antworten ohne interne ID.
- **BU-11 Buchungsliste:** alle Zeilen bleiben im DOM (Strg+F funktioniert), Suche auch nach Beträgen in deutscher Schreibweise. „Zuzuordnen“ zeigt zunächst 200 Umsätze.
- **BU-12 Filtersaldo:** über alle Treffer. Ohne Kontofilter Einnahmen minus Ausgaben, mit Kontofilter Soll minus Haben samt Unterkonten.
- **BU-13** Aktionen im Kontoauszug verhalten sich genau wie unter „Buchungen“.
- **BU-14 PayPal-Import:** Wiedererkannt wird ein Umsatz am Transaktionscode. Haben genau zwei Zeilen denselben Code und heben ihre Beträge sich auf (abgelehnte Abbuchung und Rückbuchung), werden beide übernommen. Jeder andere doppelte Code bricht den Import mit Fehlermeldung ab.

## 4. Belege

- **BE-1** Die App liest den Wächter-Ordner; sie verschiebt, benennt und markiert darin nichts. Eigene Uploads und der E-Mail-Eingang legen Dateien dort ab.
- **BE-2** Belegvorschläge werden nie von selbst verknüpft. „Sicher“ nur bei Rechnungsnummer **und** Betrag, eindeutig in beide Richtungen; Betrag allein ergibt keinen Vorschlag. Sichere Vorschläge lassen sich gesammelt bestätigen.
- **BE-3** Gespeichert werden nur abgeleitete Merkmale, nie der Volltext; IBANs werden verworfen.
- **BE-4 Buchung aus Beleg vorbelegen:** E-Rechnung und Text-PDF, ohne KI. Uneindeutiger Betrag oder fremde Währung bleibt leer; die Firma wird nur gegen bekannte Namen gesucht. Kontovorschlag: frühere E-Rechnung, Bankhistorie, Regel auf den Zahlungspartner.
- **BE-5** Aufwendige PDFs dürfen die App nicht bremsen; das Lesen bricht an Zeit- und Speichergrenzen ab, der Beleg bleibt nutzbar.
- **BE-6 Rechnungseingang per E-Mail** (IMAP, freiwillig): Anhänge landen im Eingangskorb. Das Postfach wird nur gelesen, die Abholmenge ist begrenzt.

## 5. Geschäftsjahr, Währung, Sicherung

- **GJ-1** Zeiträume haben eine Perioden-ID, freie Bezeichnung und verschiebbare Grenzen; Länge ein Teiler von 12 Monaten, Rumpfjahr möglich. Nirgends dient die Jahreszahl als Schlüssel.
- **GJ-2** Zeiträume entstehen bei Bedarf, nicht auf Vorrat. Ein Regelwechsel ist gesperrt, solange ein Zeitraum festgeschrieben ist.
- **GJ-3** In abgeschlossene Zeiträume wird nicht gebucht, auch nicht über die Schnittstelle. Vor dem Abschluss nennt die App, was offen ist; sie verhindert ihn nicht.
- **GJ-4** Beiträge folgen dem Beitragsjahr, nicht dem Geschäftsjahr.
- **WA-1** Genau eine Vereinswährung mit zwei Nachkommastellen, keine Umrechnung. Gesetzliche Euro-Grenzen bleiben in Euro. Zahlenformat bleibt deutsch.
- **WA-2** SEPA-Lastschrift und GiroCode sind außerhalb des Euro in Oberfläche und Server gesperrt. Weg vom Euro geht es nur ohne geltende Mandate, Lastschrift-Zuweisungen und offenen Einzug.
- **SI-1** Sicherung nur verschlüsselt mit Pflicht-Passwort, das nirgends gespeichert wird. Eingespielt wird nur in einen leeren Bestand derselben App-Version.
- **SI-2** Beim Einspielen werden IBANs mit dem Schlüssel des Ziels neu verschlüsselt, das vorhandene Änderungsprotokoll bleibt (Einträge der Sicherung kommen gekennzeichnet hinzu), und wer einspielt, wird Verwalter.
- **SI-3** Jede Tabelle und Einstellung ist als gesichert oder ausgenommen eingetragen (`BackupSchema`).
- **SI-4** Die Liste der Konten, die Rechnungen einreichen dürfen, kommt nicht in die Sicherung. Stammt die Sicherung von einer anderen Instanz, lösen sich eingereichte Rechnungen von ihren Konten.

## 6. Planung und Berichte

- **PB-1** Plan und Ist summieren sich über die Kontenhierarchie desselben Typs; je Zweig eine Planungsebene. Plan 0 heißt „kein Plan“ und ist immer speicherbar.
- **PB-2** Doppelplanung auf Ober- und Unterkonto wird markiert und addiert, nicht still korrigiert.
- **PB-3** „Überschritten“ gibt es nur bei Ausgaben. Unterkonten eines Planpostens zeigen keine eigene Differenz.
- **PB-4 Vergleichsperiode:** Δ = Plan Σ − Vergleichswert; bei Basis 0 kein Prozentwert. Neue CSV-Spalten kommen ans Ende.
- **PB-5** Der Kassenbericht nutzt den Planbaum des Finanzplans, Einnahmen und Ausgaben getrennt. Der Kurzbericht rechnet weiter flach.
- **PB-6 Gliederungsbericht:** frei gestaltbare Vorlagen statt Sonderberichten. Kein Konto zählt doppelt oder fehlt; nicht erfasste Konten bekommen einen eigenen Abschnitt, damit die Summe zum Finanzplan passt. Umgruppiert wird nur im Bericht.
- **PB-7** Mitgelieferte Vorlagen sind gewöhnliche Vorlagen; gelöschte kommen nicht ungefragt zurück. Ändern ab Buchhalter.
- **PB-8 Visuelle Ansicht:** immer Plan gegen Ist des Zeitraums, linear gerechnet, Ampel-Schwellen vereinsweit.
- **PB-9 „Ist aus“ einem Dimensionswert:** unabhängig vom Buchungsdatum. Kopfzeile nennt Quelle und „alle Buchungszeiträume“; Vergleichsspalten und Stichtag sind dann aus.
- **PB-10** Eine Aussage steht nie nur in Farbe oder Tooltip, auch im Druck.

## 7. Kostenstellen und Dimensionen

- **DI-1** Ab Werk aus. Mit nur einer Dimension sehen Oberfläche, Journal und CSV aus wie zuvor.
- **DI-2** Bis zu 6 frei benannte Dimensionen; Kostenstellen sind die Standarddimension. Kürzel sind über alle Dimensionen eindeutig.
- **DI-3** Je Zeile und Dimension wird höchstens der Zeilenbetrag verteilt. Berichte rechnen immer genau eine Dimension. „Ohne“ = Kontensumme minus Verteiltes.
- **DI-4** Fehlt die Verteilung in einer Änderung, bleibt sie bei gleichem Konto und Betrag erhalten.
- **DI-5** Vorgaben scheitern weich: Kein Import, Einzug oder Zahlungseingang bricht an einer Dimension ab.
- **DI-6** Pflichtangaben sind eine Erinnerung; „erzwingen“ ist einstellbar (Standard aus) und sperrt nur Handeingaben, auch serverseitig. Automatisch Gebuchtes erscheint im Bericht der offenen Pflichtkonten.
- **DI-7** Die steuerliche Sphäre bleibt Eigenschaft des Kontos. „Auswertungsgruppe“ ist etwas anderes als „Kostenstelle“.

## 8. Rechnungen

- **RE-1** Optionaler Reiter. Rechnung = Dokument + offener Posten. Pflichtangaben nach § 14 Abs. 4 UStG prüft eine Checkliste vor dem Festschreiben.
- **RE-2** Umsatzsteuer: Kleinunternehmer (§ 19 UStG), Befreiungstext oder Steuersatz je Position.
- **RE-3** Nach dem Festschreiben unveränderlich, Empfängeranschrift eingefroren, Aufbewahrung 8 Jahre. Fortlaufende Nummern entstehen beim Festschreiben unter Sperre, wahlweise nach Leistungsdatum.
- **RE-4** Storno ist eine eigene Stornorechnung mit eigenem Nummernkreis, nie „Gutschrift“. Eine Zahlung lässt sich auf die neue Rechnung übernehmen.
- **RE-5** E-Rechnung als ZUGFeRD und XRechnung; ungültige Dokumente werden nicht abgelegt. Bei E-Rechnungen ist das XML das Original.
- **RE-6** Beträge in Cent, Mengen in Zehntausendsteln, Sätze in Basispunkten.
- **RE-7** Teilzahlungen verteilen sich ohne Centverlust auf die Erlöskonten und sind exakt rücknehmbar. Rabatte bucht die App auf Wunsch auf ein Rabattkonto um.
- **RE-8 Bankabgleich**, stärkste Stufe zuerst: Rechnungsnummer oder RF-Referenz, Betrag + Name, Betrag allein (je genau eine Rechnung).
- **RE-9** Der Import bucht eine Zahlung nur selbst, wenn die Rechnungsnummer im Zweck steht, genau eine Rechnung passt und der Betrag dem Rest entspricht; abschaltbar.
- **RE-10** Mahnungen: Erinnerung, 1. und 2. Mahnung, automatisch nur auf Wunsch, ohne Gebühren und Zinsen.
- **RE-11** Wiederkehrende Rechnungen entstehen als Entwurf, auf Wunsch festgeschrieben und versendet; Versäumtes wird nicht nachgeholt.
- **RE-12 Sammelrechnungen** (XLSX/CSV): eine Zeile je Position. Vorhandene Empfänger werden nur ergänzt, nie überschrieben. Fehlerhafte Gruppen werden übersprungen.
- **RE-13 Bankkonto je Rechnung:** nur an der Einzelrechnung. Fehlt dem Konto die IBAN, meldet es die Checkliste; kein stilles Ausweichen.
- **RE-14 Schweizer QR-Rechnung:** automatisch bei Vereinsland CH/LI, dortiger IBAN und CHF oder EUR; andere Vereine sehen keine Änderung.
- **RE-15** Mitgliedsbeiträge sind keine Rechnungen und bleiben im Beitragsmodul.

## 9. Spenden und Zuwendungsbestätigungen

- **SP-1** Amtlicher Wortlaut nach § 10b EStG, Betrag auch in Buchstaben. Mitgliedsbeiträge nur, wenn der Verein es ausdrücklich einschaltet.
- **SP-2** Keine Zuwendung wird doppelt bestätigt. Storno statt Löschen; das Doppel zeigt, was damals ausgestellt wurde.
- **SP-3** Regelmäßige Spenden per Lastschrift: fester Betrag je Einzug, dasselbe Mandat wie der Beitrag, keine Mahnung.
- **SP-4** Externe Spender haben eine Akte mit Mandat, zählen aber nicht als Mitglied.

## 10. Mitglieder

- **MI-1** Eintritts- und Austrittsdatum *sind* der Status. Die Mitgliedsnummer ist optional, eindeutig und wird nie automatisch vergeben. E-Mail-Adressen sind nicht eindeutig.
- **MI-2** Aufnahme und Akte sind eine Seite mit eigener Adresse. Stammdaten brauchen „Speichern“, alles andere wirkt sofort. Ungespeichertes geht nicht ohne Rückfrage verloren.
- **MI-3 CSV-Import** legt nur an und gleicht nie ab, immer mit Vorschau je Zeile. Doppelt ist, wer Mitgliedsnummer oder Konto teilt; gleiche Namen ergeben nur eine Warnung.
- **MI-4 Kontoverknüpfung** gilt erst, wenn das Mitglied sie über den Einmal-Link an *seine* hinterlegte Adresse bestätigt. Eine neue Adresse macht den Link ungültig.
- **MI-5 Löschen** nur ohne Mandat, Zuweisung und Forderung, sonst Anonymisierung. **Austritt** zeigt vorher die Folgen; offene Forderungen bleiben.
- **MI-6 Zusatzfelder:** sieben Typen, legt der Verwalter fest. Der Typ steht fest, sobald ein Wert existiert; Auswahlwerte lassen sich nur unbenutzt entfernen.
- **MI-7 Pflichtfelder** sperren nur das Speichern der Stammdaten, auch im Bestand. Der Import übernimmt Lücken und markiert sie. Externe Spender und Anonymisierte sind ausgenommen.
- **MI-8 Statistik** nur über Ja/Nein- und Auswahlfelder; der Export enthält nur Summen.
- **MI-9 Dokumente** liegen im App-Datenbereich, sichtbar ab Buchhalter. Nicht für Führungszeugnisse.
- **MI-10** Das Geburtsdatum ist ein festes, freiwilliges Feld. Jubiläen: 10, 20, 25, 30 … und 75 Jahre.

## 11. Beiträge, Mandate und Einzug

**Beiträge**

- **BT-1** Der Monatsbeitrag ist das Atom: Einzug = Monatsbeitrag × Turnusmonate, ohne Teilen. Ausnahme sind Gruppen mit Jahresbetrag (nur Turnus 12), im angebrochenen Jahr auf Wunsch anteilig.
- **BT-2** Anteilig wird monatsgenau gerechnet, angebrochene Monate zählen voll. Turnusse: 1, 2, 3, 4, 6, 12 Monate, je Gruppe erlaubt.
- **BT-3** Änderungen wirken ab der ersten Periode ohne versandte Vorabinfo. Eingezogenes wird nie neu berechnet, es gibt kein Guthaben. Zuweisungen beginnen nie in der Vergangenheit.
- **BT-4** Die Untergrenze kommt aus der Gruppe; eine individuelle ersetzt sie in beide Richtungen und wird nur vom Verein gesetzt.
- **BT-5 Beitragspause:** ganze Monate, nie rückwirkend, je Mitglied. Angekündigte und bezahlte Forderungen bleiben; Spenden laufen weiter.
- **BT-6 Ermäßigung:** Gruppe mit Rückfallgruppe gleicher Turnusse und Betragsangabe. Ohne gültigen Nachweis gilt automatisch wieder der normale Beitrag. Frist 4 Wochen, nach Ablehnung mindestens 2; ein wartender Nachweis hält sie an. Erst die Anerkennung wechselt die Gruppe.

**Mandate**

- **MA-1** Höchstens ein nicht erloschenes Mandat je Mitglied; nur `aktiv` ist einzugsfähig. Zahler = Mitglied.
- **MA-2** Aktiv wird ein Mandat durch das Unterschriftsdatum (Papier, nie vorbelegt) oder elektronische Zustimmung mit gespeicherten Beweisangaben.
- **MA-3** Neue IBAN bei gleichem Kontoinhaber: dasselbe Mandat mit Änderungsmeldung an die Bank. Neuer Kontoinhaber: neues Mandat.
- **MA-4** Verfall 36 Monate nach der letzten Vorlage, Warnung 180 Tage vorher. Eine Sperre hebt nur ein Mensch auf, mit Notiz. Ein Widerruf ist endgültig.
- **MA-5** Nach dem Austritt endet das Mandat, sobald keine Forderung mehr offen ist.
- **MA-6** Die Mandatsreferenz ist eindeutig und folgt den SEPA-Regeln. Der Mandatstext ist versioniert, für Papier und elektronisch derselbe, nur Deutsch.

**Einzug**

- **EI-1** Eine ausdrückliche Freigabe je Lauf, danach Einreichung bei der Bank von Hand. Ein Lauf = ein Einzugstermin. Vor der Freigabe existiert kein Lauf.
- **EI-2** Vorgaben (einstellbar): Hinweis 21, Vorabinfo 14, Freigabe 5 Tage vor dem Einzug.
- **EI-3** Mit der Freigabe sind Daten und XML eingefroren und byte-gleich wieder erzeugbar. Der Termin lässt sich nur nach hinten verschieben. Von gleichzeitigem Einreichen und Verwerfen gewinnt genau eins.
- **EI-4** Höchstens ein Einzugsposten je Forderung, kein Wiedereinzug. Sequenztyp immer `RCUR`.
- **EI-5** Lastschrift nur, wenn das Mitglied vorab informiert ist: per Mail oder als „vom Verein informiert“ vermerkt. Texte sind anpassbar, je Konto auf Wunsch gebündelt.
- **EI-6** Störfälle und verpasste Fristen blockieren nie; sie erscheinen als Aufgabe. Aufgaben sind eine Abfrage ohne Quittieren.
- **EI-7** Forderungen aus Beiträgen lassen sich nur im Beitragsmodul ändern, unter „Offene Posten“ nur lesen.
- **EI-8** Die Sammelgutschrift wird nach Erlöskonten aufgeteilt gebucht; Buchen und Erledigen sind ein Schritt.
- **EI-9** Die XML-Ablage in Nextcloud ist zunächst aus (IBANs im Klartext).

**Beitragsbestätigung**

- **BB-1** Informeller Beleg je Beitragsjahr nach Fälligkeit, ohne Gebühren; ausdrücklich keine Zuwendungsbestätigung. Kein Zugang ohne Anmeldung.

## 12. Rücklastschriften und Mahnwesen

- **RM-1** Der Rückgabecode wird nie geraten. Er bestimmt Sperre, Aufforderung und Aufgabe; kein Code beendet ein Mandat. Unbrauchbares Konto, Widerspruch und Todesfall sperren es.
- **RM-2** Zuordnung nur als Vorschlag: `EndToEndId`, Mandatsreferenz + Betrag, Betrag + IBAN.
- **RM-3** Bankgebühren weiterzugeben ist zunächst aus, höchstens in Höhe des Auszugs, und wird nie eingezogen.
- **RM-4** Stufen: Aufforderung, Erinnerung, Mahnung (Abstand 14 Tage, einstellbar), danach Aufgabe für den Vorstand. Gebündelt je Mitglied, kein Rechtsvokabular.
- **RM-5** Ein ungeprüfter Zahlungsvorschlag und eine Stundung halten die Mahnuhr an.
- **RM-6** Storno („hätte nie bestehen dürfen“) nur vor der Einreichung, Erlass jederzeit; beide mit Begründung, ohne Buchungssatz.
- **RM-7** Der Versand wird vor der Mail vermerkt und bei einem Fehler zurückgenommen.

## 13. Mein Bereich (Self-Service)

- **SE-1** Nur mit bestätigter Kontoverknüpfung und eingeschalteter Funktion. Jede Abfrage ist auf das eigene Mitglied begrenzt.
- **SE-2** Vertrauen statt Antrag: IBAN, Beitrag (bis zur Untergrenze), Turnus, Kontaktdaten und Widerruf wirken sofort. Nur eine Ermäßigung wird beantragt.
- **SE-3** Nicht möglich: Gruppe direkt wechseln, einzelnen Einzug aussetzen, Pause beantragen, Austritt erklären, Forderung erledigen, Mandat aktivieren.
- **SE-4** Nach der Vorabinfo sind Betrag und Turnus gesperrt; die Änderung wird mit Erklärung abgelehnt, nicht verschoben. Die IBAN bleibt bis zur Freigabe änderbar.
- **SE-5** Vor jedem Speichern steht, ab wann was gilt. IBAN maskiert, Rückgabegründe im Klartext.
- **SE-6** Jede Änderung wird per Mail quittiert, eine neue Mailadresse an die alte und die neue. Mailauslösende Änderungen sind gedrosselt.

## 14. Auslagen und Reisekosten

- **AU-1** Ab Werk aus. Ein Antrag = eine Rechnung mit mindestens einem Beleg, IBAN und bestätigter Erklärung; Reisekosten als eigene Art mit tatsächlichen Kosten.
- **AU-2** N verschiedene Verwalter geben frei (Standard 2), nie der Einreicher; mindestens N+1 Verwalter nötig. N gilt, wie es bei Einreichung war.
- **AU-3** Ablehnung sofort endgültig mit Begründung; Rückzug nur vor der ersten Freigabe. Eine Betragskorrektur hebt Freigaben auf.
- **AU-4** Die Historie ist eine Hash-Kette, in die nur angefügt wird. Mitglieder sehen den Stand, nicht die Namen der Freigebenden.
- **AU-5** Die letzte Freigabe erzeugt den offenen Posten in derselben Transaktion. Erledigt wird er nur über den Antrag; er zählt nicht als Forderung.
- **AU-6** Gebucht wird mit dem Kontoumsatz (erkannt an der Nummer `AUSL-…`), bei Barzahlung ohne ihn. Der Betrag muss stimmen.
- **AU-7** Doppelte Belege ergeben einen Hinweis, keine Sperre. Mitglieder sehen nie den Wächter-Ordner.
- **AU-8** Ausschalten sperrt nur neue Anträge.
- **AU-9** Rechnungen einreichen (#498): Freigeschaltete Konten reichen unbezahlte Rechnungen ein, der Verein zahlt an den Rechnungssteller. Eigener Schalter, ab Werk aus, unabhängig von den Auslagen. Pflicht sind nur Dokument und Projekt.
- **AU-10** Betrag, Rechnungssteller und Rechnungsdatum müssen vor der Freigabe feststehen, die IBAN vor der Überweisung. Buchhalter und Verwalter ergänzen sie, am Desktop mit dem Dokument neben den Feldern; jede Änderung steht mit altem und neuem Wert und Namen in der Historie, die IBAN nur maskiert. Nach der Überweisung ändert sich nichts mehr.
- **AU-11** Eigene Zahl nötiger Freigaben (Standard 1), nie durch den Einreicher. Ändern sich Betrag, Rechnungssteller oder Rechnungsdatum, verfallen die Freigaben; eine neue IBAN lässt sie bestehen, die Überweisung weist darauf hin. Eine Freigabe gilt nur für den Stand, den die freigebende Person gesehen hat.
- **AU-12** Wer nicht mehr einreichen darf, sieht die eigenen Einreichungen weiter, lädt aber nichts mehr hoch.
- **AU-13** „Zu überweisen“ zeigt alle freigegebenen Anträge nach Fälligkeit mit Summe und Überfälligen.

## 15. Datenschutz und Löschen

- **DS-1** Anonymisierung frühestens 10 Jahre nach dem Kalenderjahr der letzten Buchung, nur bei Ausgetretenen ohne lebendes Mandat und ohne offene Auslage. Die App schlägt vor, ein Mensch bestätigt.
- **DS-2** Sie umfasst Name, Kontakt, Bankdaten, Zusatzfelder, Dokumente, Freitexte und Zuwendungsbestätigungen. Kein Weg schreibt Geschwärztes zurück.
- **DS-3** Die Datenübersicht (Art. 15 DSGVO) nennt alles zum Mitglied Gespeicherte.
- **DS-4** IBANs liegen verschlüsselt und werden maskiert angezeigt, wo die volle nicht nötig ist.
- **DS-5** „Alle Daten löschen“ behält Mitglieder samt Dokumenten, Mandate, Gruppen, Zuweisungen, Rechnungsempfänger, Nummernkreise, Zuwendungsbestätigungen, Rollen, Einstellungen und Protokoll. „Bestand vollständig leeren“ behält nur Rollen, Protokoll, Ablage-Einstellungen und die Dateien in eigenen Nextcloud-Ordnern. Nur dabei lässt sich auf ausdrücklichen Wunsch auch das Protokoll leeren; es bleibt immer ein Eintrag mit Person, Zeitpunkt, Anzahl und Zeitraum, auch über weitere Leerungen hinweg.
- **DS-6** Neue personenbezogene Daten brauchen immer: Anonymisierung, Datenübersicht, Sicherung und Reset-Entscheidung.

## 16. Oberfläche und Sprache

- **UI-1** Regelmäßige Arbeit in die Hauptnavigation, Pflege dorthin, wo der Gegenstand zu sehen ist, in die Einstellungen nur, was den ganzen Verein betrifft.
- **UI-2** Reiter optionaler Module erscheinen nur, wenn sie eingeschaltet sind oder Daten haben. Navigation ändert keine Rechte.
- **UI-3** Am Handy Karten statt gequetschter Tabellen, seltene Aktionen im Menü. Alles ist mit der Tastatur bedienbar.
- **UI-4** Rot und „Löschen“ nur für zerstörende Aktionen. Fehlermeldungen nennen das konkrete Problem, Fachbegriffe stehen in Alltagssprache.
- **UI-5** Oberfläche, Handbuch, README und Änderungsprotokoll auf Deutsch und Englisch.
- **UI-6** Deutsche Texte in Sie-Form; Texte für Mitglieder brauchen zusätzlich die Du-Fassung in `l10n/de.json`.
- **UI-7** Commits und Kommentare deutsch, Bezeichner englisch, Fachbegriffe in Enum-Werten deutsch.

## 17. Technik und Qualität

- **TE-1** Nextcloud 33–35, PHP 8.2–8.5. SQLite, MariaDB/MySQL und PostgreSQL; Migrationen vor einem Release auf MariaDB und PostgreSQL prüfen, weil SQLite Längen nicht prüft.
- **TE-2** Journal, Konten und offene Posten bekommen nur additive Migrationen. Migrationen müssen nach einem Abbruch wiederholbar sein.
- **TE-3** Geld immer in ganzen Cent.
- **TE-4** Fachliche Tage folgen der Zeitzone des Vereins, Zeitstempel sind UTC.
- **TE-5** `@nextcloud/vue` nur je Komponente importieren ([ADR-0001](adr/0001-nextcloud-vue-einzelimporte.md)).
- **TE-6** E-Rechnung nur über `EInvoiceWriter`; mPDF kommt wegen seiner Lizenz nie ins Paket ([ADR-0002](adr/0002-invoicesuite-fuer-die-e-rechnung.md)). Neue Abhängigkeiten müssen zur AGPL-3.0-or-later passen.
- **TE-7** KI nur über Nextclouds TaskProcessing, ohne eigene Schlüssel; ohne Anbieter verschwindet die Funktion.
- **TE-8** Eine neue Tabelle braucht Einträge in `BackupSchema` und `ResetServiceTest` sowie im Handbuch 12.1.
- **TE-9** Listen laden nur den sichtbaren Ausschnitt, Zähler kommen aus der Datenbank.
- **TE-10** Vor dem Merge grün: ESLint, Stylelint, Vitest, Build, PHPUnit, PHPStan, php-cs-fixer, KoSIT-Validator, E2E.

## 18. Offen

Noch **keine** geltenden Anforderungen. Wünsche aus Issues sind nicht zugesagt.

**Offene Issues**

| Issue | Thema | Stand |
|---|---|---|
| [#492](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/492) | DOSB-Bestandserhebung für Sportvereine | nicht entschieden, Rückfragen gestellt; berührt G-9 |
| [#490](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/490) | Qualifikationen: Lizenzen, Fortbildungen, Führungszeugnis | nicht entschieden; berührt MI-9 |
| [#488](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/488) | Kleinbetragsrechnungen bis 250 € als eigene Rechnungsart (§ 33 UStDV) | im Issue ausgearbeitet; ungeklärt, ob auch wiederkehrend |
| [#487](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/487) | Regeln hängen einen im Zweck genannten Beleg an | Rückfragen gestellt; berührt BE-2 |
| [#485](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/485) | Feste Felder Geschlecht und aktiv/passiv | nicht entschieden; der Austritt steht bereits beim Eintritt |
| [#426](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/426) | Rechnungen aus Vertrags-PDFs, Verträge erstellen | nicht entschieden |
| [#417](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/417) | Vor- und Umsatzsteuer über Steuercodes am Konto buchen | nicht entschieden |
| [#346](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/346) | Getrennte Bücher je Abteilung | zurückgestellt; bis dahin Kostenstellen oder eigene Instanz; berührt G-9 |
| [#151](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/151) | Mitglieder ins Nextcloud-Adressbuch übertragen | wartete auf #320, das inzwischen abgeschlossen ist |
| [#5](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/5) | KI-Kontovorschläge | umgesetzt (BU-8), Issue noch offen; Treffsicherheit nicht gemessen |

**Geplant oder angedacht, ohne eigenes Issue**

- Belege mit lokaler KI auslesen (Fotos, Scans). Vorher Prototyp; Entwurf in [`specs/beleg-erkennung-design.md`](specs/beleg-erkennung-design.md). Zu klären: Der Entwurf erlaubt nur lokale Anbieter, BU-8 auch externe.
- Offene Bankumsätze mit Belegen abgleichen; Historie auch über IBAN.
- Kreuzbericht über zwei Dimensionen; alte Spiegelspalten der Kostenstellen entfernen.
- Kilometersätze, Pauschalen und Übernachtungen bei Reisekosten.
- Nachweis einer Ermäßigung ohne Nextcloud-Konto hochladen.
- Rechnungen: Beitragsrechnung, Angebot und Auftragsbestätigung, Soll-Buchung.
- Schnittstelle: Hinweis auf offene Vorschläge, eigene Rolle für liefernde Apps.

**Bekannte Lücken**

- Nach „Alle Daten löschen“ legt der Tageslauf Forderungen ab Zuweisungsbeginn neu an und verschickt Vorabinfos. Abhilfe: Zuweisungen vorher beenden (Handbuch 12.1).
- Die Einrichtungs-Checkliste meldet „Sphären zuordnen“ ohne Konten als erledigt.
- Personendaten, die im Satz eines Ereignisses stehen, erfasst die Anonymisierung nicht.
- Wer den Aktivierungslink eines Mandats versenden darf, sieht ihn und könnte im Namen des Mitglieds zustimmen.
- „Rückgängig“ nach dem Aufheben einer Zuordnung verliert die Belegverknüpfung.
- Der xbuc-Mehrjahresimport wurde nie mit einer echten Datei geprüft.

## 19. Bewusst nicht vorgesehen

Vor einem Vorschlag in diese Richtung die Begründung in [`konzepte.md`](konzepte.md) oder [`specs/`](specs/) lesen.

- **Buchen:** Fremdwährungen, prozentuale Regelanteile, nachträgliches Anwenden von Regeln, Löschen aus der Kontoabstimmung.
- **Dimensionen:** Umlageschlüssel, Hierarchien, DATEV-Export.
- **Berichte:** XLSX-Export, Planung je Monat, eingefrorener Planstand als Spalte.
- **Sicherung:** zeitgesteuert, Einspielen älterer Versionen, Zusammenführen mit vorhandenem Bestand.
- **Rechnungen:** Mahngebühren und Zinsen, Schweizer MwSt.
- **Spenden:** Sach- und Aufwandsspenden, ELSTER.
- **Beiträge:** Familien- und Sammelmandate, automatische Einreichung (EBICS/FinTS), Wiedereinzug, Vorabinfo auf Papier durch die App, Self-Service ohne Nextcloud-Konto (Ausnahme: Einmal-Link für das Mandat).
- **Mitglieder:** Rechte je Zusatzfeld, Glückwunsch-Mails, automatisch vergebene Mitgliedsnummern.
- **Auslagen:** Überweisungsdatei (pain.001), Höchstbetrag, Nachbesserungsschleife.
