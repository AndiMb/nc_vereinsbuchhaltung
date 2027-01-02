# Konzepte und Entwurfsentscheidungen

> **Zum Nachschlagen.** Was gilt und was offen ist, steht allein in
> [`anforderungen.md`](anforderungen.md). Diese Datei erklärt nur das Warum.

Verdichtete Fassung der früheren Konzept-, Anforderungs-, Design- und
Review-Dokumente (Stand: Version 0.60.0, Dezember 2026). Sie hält fest, was
sich weder aus dem Code noch aus dem [Handbuch](../HANDBUCH.md) ablesen lässt:
warum etwas so gebaut wurde, welche Alternativen verworfen wurden und was
bewusst offen blieb. Die Originale sind gelöscht; die versionierten unter ihnen
stehen weiter in der Git-Historie, die Angabe „Quelle" nennt den früheren
Dateinamen.

Architekturentscheidungen mit Dauerwirkung stehen als ADR unter
[`docs/adr/`](adr/). Dokumente, auf deren Abschnittsnummern der Code verweist,
bleiben eigenständig – siehe [letzter Abschnitt](#weiterhin-eigenständige-dokumente).

Noch nicht Umgesetztes sammelt [`anforderungen.md`, Abschnitt 18](anforderungen.md#18-offen).

## Grundlagen

### Abweichendes Geschäftsjahr (Zeiträume statt Kalenderjahr)
- **Stand:** umgesetzt in v0.33.0 (Issue #8)
- **Zweck:** Vereine mit Geschäftsjahr Oktober–September, August–Juli oder Semestern abbilden. Die Jahreszahl als Schlüssel ist überall durch eine Perioden-ID ersetzt.
- **Kernentscheidungen:**
  - Eine Regel erzeugt die Zeiträume, Presets füllen sie vor; einzelne Grenzen sind nachträglich verschiebbar (Rumpfjahr). Die Bezeichnung ist gespeicherter, frei änderbarer Text; die Regel schlägt sie nur vor.
  - Kein Parallelbetrieb von `year` und `period_id`: zwei Wahrheiten für dieselbe Frage hatten schon einmal Fehler verursacht. Der Abschluss-Marker liegt auf der Periode, die eigene Abschluss-Tabelle entfiel.
  - Periodenlänge nur als Teiler von 12, sonst wandert das Geschäftsjahr gegen den Kalender.
  - Zeiträume entstehen bei Bedarf, nie auf Vorrat. Das Laden der Liste legt den laufenden Zeitraum an – eine schreibende GET-Anfrage, bewusst in Kauf genommen, weil sonst am ersten Tag das neue Geschäftsjahr in der Auswahl fehlte.
  - Regelwechsel wird abgelehnt, solange ein Zeitraum festgeschrieben ist. Zeiträume mit unveränderten Grenzen behalten ID, Nummern und Planwerte; nur wo Buchungen zusammenlaufen, wird nach Datum neu nummeriert. Planwerte folgen dem Zeitraum mit der größten Überschneidung.
  - Lehren: Index und Spalte nie im selben Migrationsschritt entfernen; Buchungsnummern vor dem Umhängen auf negative Zwischenwerte parken, erst umhängen, dann nummerieren; `IQueryBuilder::set()` quotet auch den Wert als Spaltennamen.
- **Bewusst ausgeklammert / offen:**
  - Beiträge bleiben am Startdatum des Mitglieds: „jährlich" heißt zwölf Monate ab Anker, nicht „je Geschäftsjahr".
  - Monatsgruppen im Journal bleiben Kalendermonate.
  - Semester-Preset beginnt am 1. Oktober; abweichende Hochschulen nehmen „Eigene Regel".
- **Quelle:** `GESCHAEFTSJAHR-KONZEPT.md`

### Vereinswährung einstellbar
- **Stand:** umgesetzt in v0.53.0 (Issue #202)
- **Zweck:** Vereine außerhalb des Euroraums stellen genau eine Vereinswährung ein, die in Oberfläche, Berichten, PDFs, Mails und Exporten erscheint.
- **Kernentscheidungen:**
  - Eine Währung je Verein, keine Fremdwährungsbuchungen, keine Umrechnung, keine Migration bestehender Datensätze.
  - Feste Liste von Währungen mit zwei Nachkommastellen, weil die App durchgehend in Cent rechnet.
  - Zahlenformat bleibt deutsch (`1.234,50 CHF`); nur das Zeichen wechselt. Bei EUR bleibt jede Ausgabe zeichengleich.
  - Gesetzliche Euro-Grenzen (Freigrenze wirtschaftlicher Geschäftsbetrieb, Kleinunternehmergrenze) bleiben in €: Es sind Beträge des deutschen Rechts, keine Vereinsbeträge.
  - Verworfen: Platzhalter `{currency}` in jedem Text (gleicher Katalogaufwand, Formatierung bliebe verstreut) und nachträgliches Ersetzen von „€“ in der Ausgabe (würde die Rechtsgrenzen mit ersetzen). Stattdessen ein zentraler Dienst als einzige Quelle.
  - SEPA-Lastschrift, SEPA-Überweisungsdatei und GiroCode sind außerhalb des Euro in Oberfläche **und** Server gesperrt.
  - Umstellsperre weg vom Euro, solange Mandate gelten oder ein freigegebener Sammeleinzug offen ist (in der Umsetzung erweitert um Zuweisungen per Lastschrift); zurück auf EUR ist immer erlaubt.
- **Bewusst ausgeklammert / offen:**
  - Gebietsschemaabhängiges Zahlenformat (`CHF 1’234.50`).
  - Die damals ausgeklammerte Schweizer QR-Rechnung kam in v0.60.0 (#425).
- **Quelle:** `specs/2026-11-09-vereinswaehrung-design.md`, `plans/2026-11-09-vereinswaehrung.md`

### Sicherung und Umzug (vollständiger Export/Import)
- **Stand:** umgesetzt in v0.54.0 (Issue #111)
- **Zweck:** Verwalter sichern den gesamten Bestand in eine passwortverschlüsselte Datei und spielen sie in derselben oder einer anderen Nextcloud ein – ohne Datenbank- oder Serverzugriff (Managed Hosting).
- **Kernentscheidungen:**
  - Tabellenweise mit unveränderten IDs: Das Schema hat keine Fremdschlüssel, IDs stecken zudem in JSON-Feldern, Einstellungen, Dateipfaden und der Hash-Kette der Auslagen. Der Preis ist, dass nur in einen **leeren** Bestand eingespielt wird – kein Überschreiben, kein Zusammenführen.
  - Gleiche App-Version auf beiden Seiten, damit die Sicherung keine Migrationslogik braucht.
  - Passwort ist Pflicht und wird nirgends gespeichert. „Falsches Passwort“ und „beschädigte Datei“ sind technisch nicht unterscheidbar, daher eine gemeinsame Meldung.
  - Verschlüsselte Spalten (IBANs) liegen in der Sicherung im Klartext und werden im Ziel mit dessen Schlüssel neu verschlüsselt; instanzgebundene Werte (Datei-IDs, Ordner, Ablage-Nutzer) werden ersetzt bzw. sind im Ziel neu einzustellen.
  - Ein zentrales Verzeichnis nennt jede Tabelle und jede Einstellung genau einmal als gesichert oder ausgenommen; ein Test lässt die CI rot werden, wenn eine neue Tabelle fehlt.
  - Benutzer und Rollen kommen unverändert mit; wer einspielt, wird Verwalter; unbekannte Namen werden aufgelistet.
  - „Bestand vollständig leeren“ als eigene Aktion neben „Alle Daten löschen“; Rollen und Änderungsprotokoll bleiben.
  - Das Protokoll lässt sich beim vollständigen Leeren auf Wunsch mitleeren (#497), für den Neubeginn nach einer Testphase. Ein Eintrag darüber bleibt zwingend stehen. Verworfen: das Protokoll einzeln leeren (Spuren im laufenden Betrieb verwischbar) und es beim Einspielen zu ersetzen (mit einer selbst gebauten Sicherung austauschbar).
- **Bewusst ausgeklammert / offen:**
  - Zeitgesteuerte Sicherungen und Ablage in einem Nextcloud-Ordner.
  - Einlesen von Sicherungen älterer Versionen.
  - Hintergrundverarbeitung: Sehr große Bestände können an Laufzeitgrenzen scheitern (dann ohne Belege sichern).
- **Quelle:** `specs/2026-11-12-export-import-design.md`, `plans/2026-11-12-export-import.md`

## Buchen, Bank und Import

### Buchungen aus dem Kontoauszug bearbeiten
- **Stand:** umgesetzt in v0.32.0 (Issue #39)
- **Zweck:** Buchungen direkt im Kontoauszug eines Kontos bearbeiten, Belege öffnen und löschen, ohne in den Reiter „Buchungen" zu wechseln und dort erneut zu suchen.
- **Kernentscheidungen:**
  - Reine Verdrahtung im Frontend, kein Backend-Eingriff: Die Auszugszeile wird über ihre Journal-ID in die Journalzeile übersetzt und an die bestehenden Dialoge gereicht. Keine Logikdopplung, die Sperre für N:M-Splittbuchungen wirkt dadurch automatisch.
  - Zeilenlayout wie im Reiter „Buchungen": Beleg, Bearbeiten, dazu ein Menü mit „Umbuchen" und „Löschen". Menü statt drittem Symbol, damit die Zeile einzeilig bleibt. „Löschen" ging über den Wortlaut des Issues hinaus, weil sonst ein Ein-Punkt-Menü entstanden wäre.
  - Fehlt die Journalzeile im Speicher, wird das Journal einmal nachgeladen und erst dann eine Meldung gezeigt. Verworfen: das Journal bei jedem Reiterwechsel mitzuladen – eine Anfrage je Wechsel für einen seltenen Fall.
  - Abgeschlossene Zeiträume exakt wie im Reiter „Buchungen", kein Sonderweg im Kontoauszug.
  - Bei „inkl. Unterkonten" kann dieselbe Buchung zweimal erscheinen; beide Zeilen öffnen denselben Dialog – bewusst kein Fehler.
- **Quelle:** `claudedocs/workflow_issue39_kontoauszug_aktionen.md`

### Schnelleres Buchen und Belegübersicht
- **Stand:** umgesetzt in v0.36.0 (ohne Issue-Nummer im Änderungsprotokoll); offen ist nur das gemeinsame Aktionsmenü (siehe unten)
- **Zweck:** Flüssige Suche bei mehreren hundert Buchungen samt Betragssuche, Beleg aus dem Wächter-Ordner schon beim Zuordnen einer Bankbuchung vormerken, Ordnerbaum mit Status „offen/zugeordnet".
- **Kernentscheidungen:**
  - Alle Zeilen bleiben im DOM – keine Seitenaufteilung, kein virtuelles Scrollen –, damit Strg+F im Browser weiter funktioniert.
  - Eigentliche Ursache des Ruckelns war Layout, nicht JavaScript: Der flexible Container zwang den Browser, bei jedem Layout die Tabellenhöhe zu messen. `contain: size` am Buchungen-Tab behebt das; Sichtbarkeit wird direkt per `hidden` gesetzt, das Suchfeld ist nicht reaktiv gebunden. Gemessen bei rund 900 Buchungen: 8–17 ms statt 50–510 ms je Tastendruck.
  - Zahlen in der Suche nach deutscher Schreibweise; ein Treffer auf Betrag, Nummer *oder* Text genügt, auch auf Teilbeträge einer Splittbuchung.
  - Belege werden nach dem Zuordnen im Frontend über die vorhandenen Endpunkte verknüpft. Verworfen: Verknüpfen im Zuordnen-Endpunkt (vermischt Zuständigkeiten, Atomarität bringt wenig) und automatisches Öffnen des Buchungsdialogs (unterbricht die Massenarbeit).
  - Buchungsnummern je Datei liefert das Backend, weil das Frontend nur den gewählten Zeitraum kennt. Die Zähler am Ordner gelten immer für alle Dateien, unabhängig von Filter und Suche.
  - Die App liest den Wächter-Ordner nur; sie verschiebt, benennt und markiert nichts.
- **Bewusst ausgeklammert / offen:**
  - Ein gemeinsames Aktionsmenü statt eines Menüs je Zeile wurde zurückgestellt; darin steckt der Rest der Verzögerung beim Leeren der Suche (400–600 ms).
  - „Rückgängig" nach dem Entfernen einer Zuordnung legt die Buchung neu an, Belegverknüpfungen gehen dabei verloren.
  - Automatische Belegvorschläge waren ausgeklammert (heute eigenes Thema „Beleg-Erkennung").
- **Quelle:** `claudedocs/anforderungen_buchen_belege_komfort.md`, `claudedocs/design_buchen_belege_komfort.md`

### Journal: Saldo der gefilterten Buchungen
- **Stand:** umgesetzt in v0.60.0 (Issue #427).
- **Zweck:** Wer das Journal filtert, sieht die Summe der Treffer, ohne zu exportieren.
- **Kernentscheidungen:**
  - Rechenweise hängt vom Filter ab: ohne Kontofilter Einnahmen minus Ausgaben (Umbuchungen zählen 0), mit Filter auf ein Konto Soll minus Haben zeilengenau auf diesem Konto samt Unterkonten.
  - Gerechnet wird über alle Treffer, nicht nur die angezeigten Zeilen; ohne Filter steht nichts da.
  - Reine Frontend-Rechnung, kein Backend. Der Tooltip nennt die Rechenweise.
- **Bewusst ausgeklammert / offen:** laufender Saldo je Zeile, Saldo im CSV-Export und in anderen Listen.
- **Quelle:** `specs/2026-12-10-issues-425-427-428-429-design.md` (Teil 1), `plans/2026-12-10-journal-filtersaldo.md`

### Kontoabstimmung
- **Stand:** umgesetzt in v0.54.0 (Issue #159)
- **Zweck:** Je Geldkonto wird ein Kontoauszug mit dem verglichen, was die App führt: zu viel (Dublettenkandidaten), fehlend, zeitlich verschoben – samt restloser Erklärung der Saldendifferenz.
- **Kernentscheidungen:**
  - Anlass: Buchungen ohne Bankumsatz (Altimport, Handeingabe) wurden nie gegen Bankdaten geprüft; Dubletten blieben unbemerkt.
  - Reiner Bericht ohne Aktionen: Gelöscht und gebucht wird über Sprunglinks an den vorhandenen Stellen mit deren Regeln.
  - Der Auszug wird nur im Arbeitsspeicher ausgewertet und verworfen – keine Tabelle, kein Verlauf, kein Protokolleintrag; das Ergebnis gibt es als CSV.
  - Ab Revisor, ausdrücklich deklariert, weil der Endpunkt ein POST ist, aber nur liest.
  - Abgleich als Mengen mit Vielfachheit in drei Stufen (Schlüssel, Textähnlichkeit, Datumstoleranz ±3 Tage, einstellbar 0–10).
  - Vorrangregel: Bedient wird zugeordnet vor Buchung vor nicht zugeordnet – als Dublettenkandidat bleibt zuerst der nicht zugeordnete Umsatz, zuletzt der bereits verbuchte.
  - App-Saldo = Kontostand + nicht zugeordnete Umsätze des Kontos; ein nicht erklärbarer Rest wird ausdrücklich ausgewiesen und mit Bruchstellen im Auszug begründet.
  - Die Salden lesen die Parser über eine zusätzliche Schnittstelle; Import-Parser und Dubletten-Hash blieben unangetastet.
  - Begriff bewusst abgegrenzt vom SEPA-„Bankabgleich“ und von der Geldkonten-Abstimmung der Kontenübersicht.
- **Bewusst ausgeklammert / offen:**
  - Aktionen aus der Ansicht (Dublette löschen, fehlende Zeile übernehmen).
  - Abgleich über mehrere Konten in einem Lauf; automatische Abstimmung beim Import oder im Hintergrund.
- **Quelle:** `specs/2026-11-12-kontoabstimmung-design.md`, `plans/2026-11-12-kontoabstimmung.md`

### Importregeln mit Aufteilung
- **Stand:** umgesetzt in v0.54.0 (Issue #163)
- **Zweck:** Eine Importregel bucht beliebig viele feste Beträge auf je ein Konto und den Rest auf das Restkonto – etwa feste Abteilungsanteile eines Mitgliedsbeitrags.
- **Kernentscheidungen:**
  - Anti-Ziel: nie still einen falschen Betrag auf ein Abteilungskonto buchen. Ist der Umsatz kleiner als die festen Anteile, greift die Regel nicht; der Umsatz bleibt unzugeordnet und wird gemeldet – keine Ausweichregel.
  - Das bisherige Gegenkonto wird zum Restkonto. Eine Regel ohne Anteile verhält sich exakt wie zuvor, deshalb keine Datenmigration.
  - Umsatz gleich Summe der Anteile: kein Restteil über 0.
  - Beträge gelten ohne Vorzeichen, also für Ein- und Ausgänge gleich.
  - Eigene Tabelle für die Anteile statt einer JSON-Spalte: Konto- und Kostenstellenbezüge wären in JSON versteckt (Konto löschen, „Kostenstelle in Verwendung“) und datenbankabhängig zu durchsuchen.
  - Fehlen die Anteile in einer Anfrage (alter Client), bleiben gespeicherte stehen.
  - Der Vorschlag in „Zuzuordnen“ öffnet den Aufteilen-Dialog vorbelegt, statt sofort zu buchen; die Rechnungserkennung geht weiterhin jeder Regel vor.
- **Bewusst ausgeklammert / offen:**
  - Prozentuale Anteile, Anteile mit Bedingungen, verschachtelte Regeln.
  - „Regel anlegen“ aus einer bereits aufgeteilten Buchung.
  - Nachträgliches Anwenden von Regeln auf schon importierte Umsätze.
- **Quelle:** `specs/2026-11-13-regel-aufteilung-design.md`, `plans/2026-11-13-regel-aufteilung.md`

### Kodierte Sonderzeichen aus dem xbuc-Import
- **Stand:** umgesetzt in v0.41.2 (Issue #112); der abgetrennte Teil „Kontoabstimmung" in v0.54.0 (Issue #159)
- **Zweck:** Mehrfach kodierte Sonderzeichen (HTML-Entitäten) beim xbuc-Import richtig auflösen und bereits gespeicherte Buchungstexte, Belegnummern und Kontonamen reparieren.
- **Kernentscheidungen:**
  - Eine gemeinsame Stelle für die Entitäten-Logik, genutzt von Import, Dublettenabgleich und Reparatur. Der Import-Hash bleibt unberührt, damit bestehende Umsätze nicht als neu gelten.
  - Reparatur automatisch per Migration beim Update – kein Knopf, kein occ-Befehl.
  - Ein Protokolleintrag je geändertem Datensatz mit vorher/nachher, Akteur „system".
  - Abgeschlossene Geschäftsjahre werden mit repariert: Es ändert sich nur die Zeichendarstellung, keine Beträge, Konten oder Daten, und das Protokoll macht es nachvollziehbar.
  - Vorsichtige Auswahl: Beim Import dürfen nackte `#NNN;` ergänzt werden (xbuc-Format). Im Bestand könnte „Rechnung #12;" echter Text sein – repariert wird nur bei einer Entität mit `&` oder einem nackten Code ab 128 bzw. 20.
  - Ein Text darf durch die Reparatur nie leer werden; ein zweiter Lauf ändert nichts.
- **Bewusst ausgeklammert / offen:**
  - Keine Heuristik für bereits halb aufgelöste Reste wie `&ü`. Sie sollte nur nachgezogen werden, wenn eine Prüfung der Produktivdaten Treffer zeigt; ob diese Prüfung stattfand, ist nicht dokumentiert.
  - Woher die doppelte Kodierung ursprünglich kam, blieb ungeklärt.
- **Quelle:** `claudedocs/workflow_issue112_entities.md`

### Dublettenbereinigung per Abgleich mit dem Bankexport (Einmal-Analyse)
- **Stand:** als lokales Einmal-Werkzeug umgesetzt und gelaufen; bewusst nie ins Repo übernommen, kein Produktfeature. Folgearbeiten im Produkt: bessere Dublettenerkennung in v0.34.4 und v0.41.2 (Issue #112), Kontoabstimmung in v0.54.0 (Issue #159).
- **Zweck:** Für eine Instanz mit mehrfach importierten Bankumsätzen eine nachvollziehbare Liste erzeugen, welche nicht zugeordneten Umsätze zu löschen sind, damit Anzahl und Saldo mit der Bank übereinstimmen.
- **Kernentscheidungen:**
  - Multimengen- statt Mengenvergleich: Der Import-Hash behandelt identische Buchungen am selben Tag absichtlich als Dublette, die App kann also auch zu wenige Zeilen haben. „App hat mehr als die Bank → löschen" wäre falsch.
  - Einlesen nur mit den Produktiv-Parsern und der Produktiv-Normalisierung, nie nachgebaut. Der Import-Hash bleibt unangetastet, sonst gälte jeder Umsatz wieder als neu.
  - Strikt lesend, lokal, ohne Nextcloud; Daten über vorhandene GET-Endpunkte. Verworfen: Skript auf dem Produktivserver, SQL-Export (Tabulatoren und Umbrüche im Verwendungszweck), neuer occ-Befehl (wäre Produktcode).
  - Der weiche Schlüssel nutzt den Betrag ohne Vorzeichen; für den Abgleich kam das Vorzeichen hinzu, sonst sehen Lastschrift und Rücklastschrift wie eine Dublette aus.
  - Zugeordnete Umsätze werden nie Löschkandidat, solange eine nicht zugeordnete Alternative existiert.
  - Beweis über den Saldo: Die Differenz zerfällt in Eröffnungsbestand, Bankumsätze und Buchungen ohne Bankumsatz – jeder Teil ist nur auf eine Weise behebbar.
  - Lehre: Die Löschliste blieb leer; die Abweichung lag an Buchungssätzen ohne Bankumsatz (xbuc-Altbestand) und an doppelt kodierten Sonderzeichen.
- **Bewusst ausgeklammert / offen:** automatisches Löschen; Eigenüberträge zwischen zwei Vereinskonten wären mit dem weichen Schlüssel das größte Fehlerrisiko.
- **Quelle:** `claudedocs/anforderungen_dublettenabgleich_csv.md`, `claudedocs/design_dublettenabgleich_csv.md`

### Schnittstelle für Buchungsvorschläge anderer Apps
- **Stand:** umgesetzt in v0.60.0 (Issue #321); Beschreibung in `docs/api/proposals.md`.
- **Zweck:** Andere Nextcloud-Apps liefern über eine versionierte OCS-Schnittstelle Buchungsvorschläge (Summen je Einzug und Art); der Buchhalter bucht oder verwirft sie unter „Zuzuordnen“. Die fremde App schreibt nie ins Journal.
- **Kernentscheidungen:**
  - Eigene Tabelle statt Zeilen bei den Bankumsätzen (Abweichung vom Wortlaut im Issue): Der Hauptfall ist die Aufteilung einer Sammelgutschrift, die schon als echte Bankzeile dasteht – als Bankzeilen würden Vorschläge Bestand, Abstimmung und Dublettenprüfung verfälschen. Verworfen auch ein reines CSV-Importformat.
  - Idempotent über `externalRef`: offen → ersetzen, gebucht/verworfen → unverändert 200 noch vor der Validierung, damit erneutes Senden gefahrlos ist.
  - „Als gebucht markieren“ läuft in derselben Transaktion wie die Buchung statt über einen eigenen Endpunkt; sonst droht eine Doppelbuchung.
  - `fileId` ist nur ein Link, kein Beleganhang; öffentliche Antworten ohne interne ID, weil sie Sicherung und Wiederherstellung nicht übersteht.
- **Bewusst ausgeklammert / offen:**
  - Einzelzahlungen mit Namen, Mitgliederdaten, Fremdwährung, Stapel-Anlage, Webhooks.
  - Zurückgestellte Folgethemen: Hinweis auf offene Vorschläge außerhalb von „Zuzuordnen“, Dimension in `GET /cost-centers`, Aktion „durch diese Bankzeile erledigt“, eigene Rolle unterhalb des Buchhalters für liefernde Apps.
  - Bekannte Randfälle: „Rückgängig“ direkt nach dem Aufheben schickt keinen Stand; der XBUC-Import öffnet Vorschläge gelöschter Buchungen nicht wieder; die Obergrenze von 500 ist nicht atomar.
- **Quelle:** `specs/2026-12-12-buchungsvorschlaege-schnittstelle-design.md`, `plans/2026-12-12-buchungsvorschlaege-schnittstelle.md`, Abschlussberichte der Umsetzung

## Belege

### Belegvorschläge aus dem Wächter-Ordner
- **Stand:** umgesetzt in v0.48.0 (Issues #222, #229)
- **Zweck:** Die App liest die Dateien im Wächter-Ordner und schlägt zu Buchungen ohne Beleg passende Dateien vor – im Buchungsdialog und als Symbol in der Buchungsliste.
- **Kernentscheidungen:**
  - Nie automatisch verknüpfen, nur vorschlagen: Eine falsche stille Zuordnung fiele erst bei der Kassenprüfung auf. Die Sammelbestätigung sicherer Vorschläge nimmt fast dieselbe Arbeit ab.
  - „Sicher“ nur bei Rechnungsnummer **und** Betrag, eindeutig in beide Richtungen; sonst höchstens „möglich“. Betrag allein ergibt keinen Vorschlag (zu oft Zufall).
  - Kein rotes Zeichen für „nichts gefunden“: Viele Buchungen (Beiträge, Gebühren) brauchen keinen Beleg aus dem Ordner; dafür gibt es den Filter „nur ohne Beleg“.
  - Stufen unterscheiden sich in der Form, nicht nur in der Farbe (Barrierefreiheit).
  - Gespeichert werden nur abgeleitete Merkmale je Datei (Referenz-Kerne, Beträge, Daten), nie der PDF-Volltext. Kundennummern bleiben als Merkmal erhalten und werden erst durch den Betrag eindeutig; IBANs werden verworfen, weil sie nichts unterscheiden.
  - Keine neuen Abhängigkeiten: PDF-Text- und ZUGFeRD-Leser lagen schon im Paket.
  - Der Belegindex ist als gemeinsame Grundlage für eine spätere KI-Erkennung (Quelle `ai`) angelegt, statt einer eigenen Erkennungstabelle.
- **Bewusst ausgeklammert / offen:**
  - OCR bzw. KI für Fotos und Scan-PDFs. Der KI-Kontovorschlag für Bankumsätze (Issue #5) ist umgesetzt, siehe unten. Entwurf dazu: `docs/specs/beleg-erkennung-design.md`.
  - Unterordner (z. B. Kreditoren/Debitoren) als Signal für Einnahme/Ausgabe – Ordnernamen sind frei gewählt.
  - Vorschläge für noch nicht gebuchte Bankumsätze in „Zuzuordnen“; Symbole im Reiter „Konten“.
- **Quelle:** `specs/2026-10-31-beleg-vorschlaege-design.md`, `plans/2026-10-31-beleg-vorschlaege.md`

### Buchung aus Beleg vorbelegen (Belegerkennung Stufe 1, ohne KI)
- **Stand:** Stufe 1 umgesetzt in v0.60.0 (PR #440 und Nachzug #441, ohne eigene Issue-Nummer). Stufe 2 (KI) nicht umgesetzt; Bezug: Issues #5, #402, #426.
- **Zweck:** „Buchung anlegen“ im Eingangskorb des Wächter-Ordners öffnet eine neue Ausgabe, vorbelegt mit dem, was sich sicher aus dem Beleg lesen lässt. Gebucht wird nie automatisch.
- **Kernentscheidungen:**
  - Lieber leer als falsch: Mehrdeutigkeit lässt das Feld leer. Die ursprüngliche Regel „letztes Summen-Schlüsselwort gilt“ wurde verworfen (rät bei Skonto und Anzahlung); verschiedene Beträge, unbekannte oder abseits stehende Währung → kein Betrag.
  - Vorschlag auf Abruf beim Klick statt im Belegindex gespeichert: keine Migration, kein Neuaufbau, und der Kontovorschlag veraltet nicht. Verworfen auch eine eigene Erkennungstabelle – erst für asynchrone KI-Aufgaben nötig.
  - Firma wird nie frei aus dem Text gelesen, sondern nur gegen bekannte Namen gesucht (frühere E-Rechnungen, Empfänger ausgehender Zahlungen). Hingenommenes Restrisiko: ein bekannter Zahlungsdienst auf dem Beleg wird als Firma genommen.
  - Kontovorschlag in fester Reihenfolge (frühere Buchung mit E-Rechnung, Bankhistorie, Bankregel auf den Zahlungspartner), nur aktive Aufwandskonten; bei Gleichstand ist die nächste Quelle dran. Regeln auf den Verwendungszweck zählen nicht, weil ihre Suchwörter in zu vielen Rechnungen stehen.
- **Bewusst ausgeklammert / offen:**
  - Stufe 2: lokales Modell über Nextcloud TaskProcessing für Fotos, Scans und Text-PDFs ohne sicheren Treffer; füllt dieselbe Antwortstruktur und ergänzt Freigabe, Protokoll und Automatik. Davor steht ein Prototyp (Treffsicherheit an echten Belegen, Laufzeit), beschrieben im älteren Entwurf `docs/specs/beleg-erkennung-design.md` §10; die Erkennungstabelle wird dann neu bewertet.
  - Belege aus dem Dialog-Upload und Ablagearten ohne Wächter-Ordner, Umsatzsteuer buchen (#417), XRechnung ohne PDF, E-Mail-Eingang (#402).
- **Quelle:** `specs/2026-12-12-belegvorbelegung-stufe1-design.md`, `plans/2026-12-12-belegvorbelegung-stufe1.md`, Abschlussberichte der Umsetzung

### KI-Kontovorschläge für Bankumsätze
- **Stand:** umgesetzt in v0.64.0 (Issue #5), als experimentell gekennzeichnet.
- **Zweck:** Konten für offene Bankumsätze vorschlagen, zu denen weder Regel noch Historie passt.
- **Kernentscheidungen:**
  - Nur Nextclouds TaskProcessing (`core:text2text`), keine eigene Modellanbindung.
  - Lokale und externe Anbieter erlaubt, anders als im Entwurf zur Belegerkennung: Verwalter schalten nach einem Datenschutzhinweis frei, das Protokoll hält es fest. Die Freigabe hängt an der Instanz und fehlt in der Sicherung.
  - Die KI ist die letzte Quelle nach Buchungsvorschlägen, Regeln und Historie und läuft nur auf Knopfdruck.
  - Namen und Verwendungszweck gehen unverändert mit, IBANs nie.
  - Keine eigene Tabelle: Stand und Antwort stehen in den TaskProcessing-Aufgaben. Weil Nextcloud sie rund sechs Monate aufhebt, löscht die App sie selbst.
  - Kein Vertrauenswert der KI: Er wäre geraten. Stattdessen darf sie „kein Konto“ antworten, und der Chip nennt die Herkunft.
  - Regeln werden nach der Übernahme nur angeboten, weil sie beim Import ohne Rückfrage buchen.
- **Bewusst ausgeklammert / offen:**
  - Treffsicherheit mit echten Modellen und Umsätzen ist nicht gemessen.
  - Historie auch über IBAN und normalisierten Namen, Abgleich offener Umsätze mit Belegen: beides senkte die Zahl der KI-Anfragen.
  - Vorschläge sieht nur, wer gefragt hat.

### Belegerkennung mit lokaler KI
- **Stand:** teilweise umgesetzt. Der Teil ohne KI ist in v0.60.0 enthalten („Buchung aus dem Beleg vorbelegen“: E-Rechnung vollständig, Text-PDF über Schlüsselwörter, Kategorie aus der Historie, Marke „erkannt“), aufbauend auf dem Belegindex aus v0.48.0. Es fehlt alles, was ein Sprachmodell braucht: Anbindung an Nextclouds TaskProcessing, Fotos und Scans, Kontowahl durch die KI, Freigabe-Einstellung, Hintergrund-Automatik, Ergebnistabelle. Für Belege gibt es dazu nichts im Code.
- **Zweck:** Belege nicht mehr abtippen. Die App liest Betrag, Datum, Firma, Rechnungsnummer, MwSt. und IBAN aus und füllt die Buchung vor; ein Mensch bestätigt immer.
- **Kernentscheidungen:**
  - Nur Nextclouds TaskProcessing-Schnittstelle, keine eigene Modellanbindung, keine API-Schlüssel in der App.
  - Nur lokale Anbieter: Die Funktion ist zunächst aus; ein Verwalter schaltet sie mit der Bestätigung „Anbieter läuft lokal“ frei, das wird protokolliert.
  - E-Rechnungen werden deterministisch gelesen, haben Vorrang und funktionieren ohne Freigabe (nichts verlässt den Server).
  - Kontovorschlag: erst Historie derselben Firma, dann Bankregel, erst zuletzt die KI; Herkunft wird angezeigt.
  - Jedes Feld wird einzeln geprüft; Ungültiges bleibt leer statt geraten. Nie automatisch buchen.
  - Bildmodelle bekommen Dateien nur aus einem Mount des Aufgaben-Nutzers. Belege in der App-internen Ablage lassen sich deshalb nicht als Foto auslesen.
  - Aufgabentypen nur über ID-Zeichenketten und Laufzeitprüfung ansprechen, weil Bildanalyse erst ab NC 32, OCR ab NC 33 existiert.
  - Prompt fest, englisch und versioniert (lokale Modelle halten Formatvorgaben so am zuverlässigsten ein).
- **Bewusst ausgeklammert / offen:**
  - Prototyp vor der Umsetzung: Funktionieren Text- und Bildaufgaben gegen einen lokalen OpenAI-kompatiblen Endpunkt? Trefferquote an etwa 20 echten Belegen? Erscheinen App-Aufgaben im Assistenten-Verlauf des Ablage-Nutzers? Laufzeit ohne GPU (bestimmt die Drosselung)?
  - Reine Bild-PDFs, XRechnung als XML-Datei im Eingangskorb.
  - Abgleich Beleg ↔ Bankumsatz (vermutlich größter Nutzen), offener Posten „zu zahlen“ aus IBAN und Betrag.
  - MwSt. bleibt reine Information, die App bucht keine Umsatzsteuer aus Belegen.
- **Quelle:** `docs/specs/beleg-erkennung-design.md` (bleibt erhalten, Anforderungen dort eingearbeitet)

## Planung und Berichte

### Finanzplan als Baum (hierarchischer Soll-Ist-Vergleich)
- **Stand:** umgesetzt in v0.37.0 (PR #138)
- **Zweck:** Plan und Ist werden über die Kontenhierarchie summiert, damit ein Plan auf einem Sammelkonto gegen die Buchungen seiner Unterkonten steht. Je Zweig gibt es genau eine Planungsebene.
- **Kernentscheidungen:**
  - Keine Datenbankänderung: Der Planbaum ist reine Laufzeitberechnung, zustandslos wie die übrige Summenlogik. Bildschirm, CSV und Druck beziehen dieselben Knoten aus einem gemeinsamen Dienst, damit die Zahlen nie auseinanderlaufen.
  - Baum-Elternteil ist der nächste Vorfahr, der budgetierbar und vom selben Typ ist. Fremde Zwischenkonten werden übersprungen; ein Ausgabenkonto unter einem Einnahmenkonto ist eine eigene Wurzel.
  - Plan 0 gilt als „kein Plan“. Deshalb ist 0 immer speicherbar – nur so lassen sich Altkonflikte bereinigen. Eine reine Notizänderung an einem Konfliktposten bleibt ebenfalls erlaubt.
  - Altkonflikte (Plan auf Ober- und Unterkonto) werden additiv gerechnet und markiert, nicht still korrigiert. Die Gesamtsummen bleiben dadurch identisch zur früheren flachen Rechnung.
  - „Überschritten“ gilt nur für Ausgaben: Ein Einnahmenrückstand ist im laufenden Jahr normal und wäre als Auffälligkeit nur Rauschen.
  - Ein Unterkonto unter einem Planposten hat keine eigene Differenz, sonst stünde dort das volle Ist als scheinbare Überschreitung.
  - Plan-Stände frieren keine Hierarchie ein; sie werden über die aktuelle Kontenstruktur dargestellt, Positionen gelöschter Konten als Wurzeln mit eingefrorener Nummer.
  - Markierungen im Druck sind Zeichen statt Farbe (Schwarzweißdruck). Die Druckspalte heißt „Ist/Plan“, weil ein nacktes Prozentzeichen die Übersetzungsfunktion bricht.
- **Bewusst ausgeklammert / offen:**
  - Der Kurzbericht rechnet weiterhin flach (nur eigene Werte je Konto).
- **Quelle:** `finanzplan-hierarchie-design.md`

### Finanzplan mit Vergleichsperiode
- **Stand:** umgesetzt in v0.38.0 (Issue #114)
- **Zweck:** Beim Aufstellen des Plans steht je Zeile der Wert einer Vergleichsperiode (vorbelegt: Ist der Vorperiode, umschaltbar auf deren Plan) samt Veränderung in Euro und Prozent.
- **Kernentscheidungen:**
  - Der Vergleich ist eine weitere Wertspalte im Planbaum, keine eigene Baumlogik. Δ und Δ % rechnet der Server, damit Bildschirm, Druck und CSV dieselben Zahlen zeigen.
  - Δ = Plan Σ − Vergleichswert; Δ % bezieht sich auf den Betrag des Vergleichswerts und entfällt bei Basis 0 („—“).
  - Unterkonten unter einem Planposten zeigen nur den Vergleichswert, kein Δ – sonst stünde dort je Zeile −100 %.
  - Die Oberfläche übergibt die Wahl immer ausdrücklich an Druck und CSV, damit der Ausdruck nie stillschweigend eine andere Vorbelegung bekommt als der Bildschirm.
  - CSV: Die drei Vergleichsspalten werden hinten angehängt statt hinter der Differenz eingefügt, damit positionsbasierte Auswertungen nicht brechen. Δ % steht ohne Pluszeichen, weil der Schutz gegen Formel-Injektion sonst ein Hochkomma voranstellt. Ohne Vergleich bleibt das Format bytegleich.
  - Druck im Querformat nur bei aktivem Vergleich (acht Zahlenspalten).
  - Inaktive Konten bleiben als Zeile sichtbar („nicht mehr aktiv“), damit die Summen nachvollziehbar sind; ein Altplan ≠ 0 bleibt editierbar, um ihn auf 0 setzen zu können.
- **Bewusst ausgeklammert / offen:**
  - Es gilt immer die heutige Kontenstruktur: Ein umgehängtes Konto zählt mit seinem Vorjahreswert unter dem neuen Elternkonto.
  - Ein Konto, das heute nicht mehr Einnahme oder Ausgabe ist, fehlt im Baum ganz – auch mit seinem Vorjahreswert in den Summen.
  - Eingefrorene Plan-Stände als Vergleichsbasis.
  - Abweichung zum Vorjahr zählt nicht als Auffälligkeit im Filter.
- **Quelle:** `finanzplan-vergleichsperiode-anforderungen.md`, `finanzplan-vergleichsperiode-design.md`

### Kassenbericht: Soll-Ist-Vergleich bis zur Planungsebene
- **Stand:** umgesetzt in v0.37.0 (Issue #139)
- **Zweck:** Der Kassenbericht zeigt den Soll-Ist-Vergleich aus demselben Planbaum wie der Finanzplan: eine Zeile je Planposten mit Plan und Ist samt Unterkonten, statt Plan gegen 0 und Ist gegen 0 auf getrennten Zeilen.
- **Kernentscheidungen:**
  - Einnahmen und Ausgaben stehen getrennt statt gemischt nach Kontonummer, weil ein gemischter Baum mit Einrückung unlesbar wird.
  - Zeichen und Legende werden mit dem Finanzplan-Druck geteilt (gleiche Symbole, keine neuen Texte).
  - Die Legende wird immer gedruckt, auch ohne markierte Zeile: Sie enthält den Satz, dass Plan und Ist alle Unterkonten einschließen, und erklärt die Tabelle erst.
  - Der Konflikthinweis steht auch im Kassenbericht, weil Plansummen bei Doppelplanung doppelt zählen.
  - Zweige mit Σ Plan = 0 und Σ Ist = 0 entfallen ganz. Gibt es nur Planwerte von 0, entfällt der Abschnitt (gewollt).
  - Bei einem Plankonflikt erscheint ein ungeplantes Geschwisterkonto doch, mit leerer Differenz. Die Annahme „Unterkonten erscheinen nie“ gilt nur ohne Konflikte.
  - Summen und Ergebnis sind identisch zur früheren flachen Rechnung (Σ über die Wurzeln = Σ aller eigenen Werte).
- **Bewusst ausgeklammert / offen:**
  - Kurzbericht bleibt flach.
  - Hebt sich ein Zweig durch Ausgleich auf Σ = 0 auf, während ein Kind ≠ 0 ist, bleibt das Kind eingerückt ohne sichtbares Elternkonto. Sehr selten, Zahlen stimmen, bewusst nicht behandelt.
- **Quelle:** `kassenbericht-planebene-design.md`

### Gliederungsbericht mit Vorlagen (Anforderungen)
- **Stand:** umgesetzt in v0.38.0 (ohne Issue-Nennung im Änderungsprotokoll); seither erweitert (visuelle Ansicht v0.53.0, PDF v0.55.0/0.56.0)
- **Zweck:** Dieselben Plan- und Ist-Zahlen in frei wählbarer Gliederung ausgeben, etwa für einen Zuwendungsgeber (Einnahmen/Ausgaben, darin ideell und Projekte) und für den Vorstand (Ergebnis je Bereich und Projekt).
- **Kernentscheidungen:**
  - Kein fest einprogrammierter Sonderbericht je Empfänger, sondern ein allgemeiner, konfigurierbarer Bericht. Beide Zieldarstellungen sind nur Vorlagen, weil sie dieselben Zahlen in anderer Reihenfolge sind.
  - Die nötigen Merkmale gibt es schon: Typ, Sphäre am Konto, Kontenhierarchie, Kostenstelle. Vorlagen enthalten keine festen Kontonummern (außer bewusst gewählten Gruppen) und funktionieren so mit jedem Kontenrahmen.
  - Umgruppieren geschieht nur im Bericht: Berichtsgruppen fassen Kostenstellen oder einzelne Konten zusammen, ohne Stammdaten zu ändern.
  - Kein Konto darf doppelt oder gar nicht zählen; Konten ohne Sphäre bzw. nicht erfasste Konten bekommen einen eigenen Abschnitt, damit die Gesamtsumme zum Finanzplan passt.
  - Abweichende Zeilenbezeichnungen löst der Verein durch Umbenennen der Konten, nicht durch Überschreibung je Vorlage.
  - Rücklagenentnahme und -zuführung sind gewöhnliche Konten ohne Sonderbehandlung im Ergebnis.
  - Kein eigener Verwendungsnachweis: Dieselbe Vorlage mit Plan, Ist und Differenz ergibt ihn.
- **Bewusst ausgeklammert / offen:**
  - Eingefrorener Plan-Stand als Spaltenquelle (Spalten kennen nur Plan, Ist, Differenz).
  - XLSX-Export.
  - Abweichende Zeilenbezeichnungen je Vorlage.
- **Quelle:** `gliederungsbericht-anforderungen.md`, eingearbeitet in `docs/specs/gliederungsbericht-design.md`

### Gliederungsbericht: Vorlagen löschen und neu anlegen
- **Stand:** umgesetzt in v0.39.0 (ohne Issue-Nennung im Änderungsprotokoll)
- **Zweck:** Die mitgelieferten Vorlagen sind keine schreibgeschützten Code-Vorlagen mehr, sondern normale, änderbare und löschbare Vorlagen. Zusätzlich lässt sich eine Vorlage bei null anlegen.
- **Kernentscheidungen:**
  - „Löschen“ heißt: Die Standardvorlagen werden einmalig je Verein in eigene Vorlagen umgewandelt. Preis dafür: Verbesserungen aus Updates kommen nur noch über „Standardvorlagen hinzufügen“ an.
  - Ein Vermerk hält fest, dass angelegt wurde. Wer alle Vorlagen löscht, bekommt sie nicht ungefragt zurück; „Alle Daten löschen“ setzt den Vermerk zurück (erst nach dem Commit, damit kein Vermerk ohne Vorlagen bleibt).
  - Angelegt wird beim ersten lesenden Aufruf, auch durch einen Revisor: Systemaktion, keine Bearbeitung.
  - Schutz gegen doppeltes Anlegen über die Nextcloud-Sperre plus zweite Prüfung statt einer Marker-Tabelle mit Unique-Index. Verworfen, weil sie eine Migration für einen Fall kostet, der nur beim allerersten Öffnen eintreten kann. Restrisiko bei abgeschaltetem Locking ist hingenommen und durch Löschen behebbar.
  - Der Vermerk muss über die App-Konfiguration mit leerbarem Cache gelesen werden, sonst sieht die zweite Prüfung den Wert eines parallelen Requests nicht.
  - Texte werden in der Sprache der Person festgeschrieben, die das Anlegen auslöst; danach frei umbenennbar.
  - Erneutes Hinzufügen erzeugt bewusst gleichnamige Vorlagen und weist darauf hin, statt vorhandene zu überschreiben.
- **Bewusst ausgeklammert / offen:**
  - Gespeicherte Druck- oder CSV-Links auf die früheren eingebauten Vorlagen liefern 404; nur die Oberfläche fällt sauber auf die erste vorhandene Vorlage zurück.
  - Das einmalige Anlegen läuft in einem Lesezugriff und erzeugt keinen Eintrag im Änderungsprotokoll.
- **Quelle:** `gliederungsbericht-vorlagen-verwalten-anforderungen.md`, `gliederungsbericht-vorlagen-verwalten-design.md`

### Gliederungsbericht: visuelle Ansicht (Soll-Ist)
- **Stand:** umgesetzt in v0.53.0 (ohne eigenes Issue; Folgekorrekturen #326, #328, #329; PDF der Ansicht seit v0.56.0)
- **Zweck:** Der Gliederungsbericht zeigt Plan und Ist der Periode zusätzlich als Kennzahlen, Balken und Ampeln – für alle, die den Haushalt unterjährig steuern, auch am Handy.
- **Kernentscheidungen:**
  - Datenquelle ist nur die App; das Vorbild (ein Dashboard aus Excel-Ständen) wird nicht eingelesen.
  - Die Ansicht übernimmt von der Vorlage nur die Gliederung und rechnet immer Plan gegen Ist der Periode; Vorjahresvergleiche bleiben der Tabelle vorbehalten.
  - Gerechnet wird am Server, weil die Druckseite dieselbe Logik braucht. Der Status kommt für beide Vergleichsbasen mit, Umschalten lädt nicht nach.
  - Ampel-Schwellen gelten vereinsweit, nicht je Person oder Vorlage.
  - „Aktuell“ zählt den laufenden Kalendermonat, nicht den Monat der letzten Buchung: Eine vordatierte Buchung verschiebt den Zeitanteil nicht.
  - Ampelverteilung und größte Abweichungen zählen Konten auf der Planungsebene, unabhängig von der Vorlage – so zählt kein Konto doppelt.
  - Verworfen: Positionsliste mit Detail-Drawer; Aufklappen, Ampelfilter und Sprung zu den Buchungen decken das ab. Keine Information steht nur in Farbe oder Tooltip.
- **Bewusst ausgeklammert / offen:**
  - Planung je Monat bzw. saisonale Planverteilung (zeitanteiliger Plan und Hochrechnung sind linear).
  - Schwellen je Person oder Vorlage; Vorperioden-Vergleich und CSV der visuellen Ansicht.
- **Quelle:** `specs/2026-11-10-gliederungsbericht-visuell-design.md`, `plans/2026-11-10-gliederungsbericht-visuell.md`

## Kostenstellen und Dimensionen

### Kostenstellen an der Buchungszeile (Etappe 1 und Folgeetappen)
- **Stand:** umgesetzt in v0.53.0 (Issue #7; Etappe 1 als PR #330; Folgeetappen #331, #334, #332, #333, #335). Seit v0.58.0 zu „Dimensionen“ verallgemeinert.
- **Zweck:** Ein Betrag auf einem Einnahmen- oder Ausgabenkonto lässt sich einer oder mehreren Kostenstellen (Abteilung, Mannschaft, Projekt) zuordnen; Regeln, Rechnungen, Auslagen und SEPA-Einzug liefern Vorgaben, ein Bericht wertet aus.
- **Kernentscheidungen:**
  - Zwei Vorgaben über allem: Abwärtskompatibilität und „unsichtbar für alle, die es nicht brauchen“. Ab Werk aus; ausgeschaltet sind Oberfläche, Journal-Antwort und CSV zeichengleich; Ausschalten löscht nichts.
  - Eigene Verteilungstabelle neben der Buchungszeile. Verworfen: dasselbe Konto mehrfach je Buchung (bräche die Regel „ein Konto je Buchung“, auf der Umbuchen aufbaut), automatische Unterkonten (blähen den Kontenplan auf), Umbenennen der alten `CostCenter`-Klassen (rund 800 Fundstellen ohne Nutzen).
  - Kostenstellen bilden keine Sphären ab; die Sphäre bleibt Eigenschaft des Kontos. Die alten „Kostenstellen“ heißen Auswertungsgruppen.
  - Erhaltungsregel: Fehlt die Verteilung in einer Änderung (alter Client, Modul aus), bleibt sie bei gleichem Konto und Betrag erhalten.
  - Ein einziger Schreiber für alle Wege. Vorgaben scheitern weich: Kein Import, keine Zahlung, kein Einzug scheitert an einer Kostenstelle.
  - „Ohne Kostenstelle“ ist Kontensumme minus Verteiltes – die Abstimmung mit den Salden gilt per Konstruktion.
  - Rechnungszahlungen werden je Erlöskonto anteilig nach Positionsnetto verteilt; das Budget je Kostenstelle ist vom Finanzplan unabhängig.
- **Bewusst ausgeklammert / offen:**
  - Umlageschlüssel; Kostenstelle je Mitglied oder an Positionsvorlagen; Plan je Kostenstelle und Konto.
  - Mandantenfähigkeit (#346, offen); DATEV-Export.
  - Überholt: „Pflichtkonto nur als Warnung“ – seit v0.60.0 sperrt die Handeingabe (#429), automatische Wege bleiben weich.
- **Quelle:** `specs/2026-11-11-kostenstellen-design.md`, `specs/2026-11-11-kostenstellen-folgeetappen-design.md`, `plans/2026-11-11-kostenstellen.md`, `plans/2026-11-11-kostenstellen-folgeetappen.md`

### Buchungsdimensionen und Vorgaben je Dimension
- **Stand:** Etappe 1 (Dimensionen) und Etappe 3 (Vorgaben, Pflicht je Dimension) umgesetzt in v0.58.0 (Issue #354); Etappe 4 siehe nächster Abschnitt. Etappe 2 (Kreuzbericht) nicht umgesetzt.
- **Zweck:** Neben den Kostenstellen lassen sich frei benannte Dimensionen (Kostenträger, Budgetjahr …) anlegen; jeder Betrag auf einem Ertrags-/Aufwandskonto wird je Dimension unabhängig zugeordnet und ausgewertet.
- **Kernentscheidungen:**
  - Frei definierbare Dimensionen statt einer festen zweiten, weil mit Kostenträger und Budgetjahr schon drei Zuordnungen gewünscht waren.
  - Bestehendes Modell verallgemeinert: Kostenstellen sind die Werte einer automatisch angelegten Standarddimension. Verworfen: neues Modell mit sauberen Namen (Migration echter Buchungsdaten, API- und Sicherungsbruch) und ein zweiter Mechanismus daneben. Preis: Code-Namen `CostCenter…`/`BookingCostCenter…` meinen „Wert einer Dimension“.
  - Leitregel „eine Dimension = wie vorher“: Oberfläche, Journal-Antwort und CSV bleiben zeichengleich. Deshalb hat die Standarddimension keinen gespeicherten Namen, solange sie nicht umbenannt ist, und `dimension_id NULL` zählt überall zu ihr.
  - Zwei Prädikate: „mehrere Dimensionen im Bestand“ steuert Anzeige und Auswertung, „aktive Dimensionen“ die Eingabefelder.
  - Summe je Zeile und Dimension ≤ Zeilenbetrag; über Dimensionen hinweg darf sie den Betrag übersteigen. Berichte rechnen deshalb immer genau eine Dimension (sonst Doppelzählung).
  - Kürzel bleibt über alle Dimensionen eindeutig, weil Etikett, Protokoll, CSV und Sammelimport nur das Kürzel nennen. Höchstens 6 Dimensionen: Bedien-, keine Datengrenze.
  - Vorgaben in einer Verknüpfungstabelle (verworfen: JSON-Liste je Träger, Spalte je Dimension). Die alten Einzelspalten werden als Spiegel der Standarddimension mitgeschrieben, damit ein Rückschritt auf die Vorversion nichts verliert. Vorgaben scheitern immer weich: kein Import, Einzug oder Zahlungseingang bricht ab.
- **Bewusst ausgeklammert / offen:**
  - Kreuzbericht zweier Dimensionen: Konzept liegt vor (anteilige Rechnung, wenn eine Zeile in beiden Dimensionen verteilt ist, mit Ausweis der geschätzten Summe; exakte Speicherung je Kombination verworfen). Kein Issue dazu.
  - Entfernen der alten Spiegelspalten (frühestens eine Version später; noch vorhanden).
  - Hierarchien, Rechte je Dimension (#346), Umlageschlüssel, DATEV-Export KOST1/KOST2, Vorgaben mit Aufteilung auf mehrere Werte, Dimensionen an Eröffnungsbuchungen, Demodaten und XBUC-Import.
- **Quelle:** `specs/2026-12-01-buchungsdimensionen-design.md`, `specs/2026-12-02-dimensionen-vorgaben-design.md`, `plans/2026-12-01-buchungsdimensionen.md`, `plans/2026-12-02-dimensionen-vorgaben.md`

### Finanzplan und Gliederungsbericht: Ist aus einem Dimensionswert
- **Stand:** umgesetzt in v0.59.0 (Issue #381), Finanzplan und Gliederungsbericht (Tabellenansicht).
- **Zweck:** Das Ist kann wahlweise aus allen Beträgen kommen, die einem Dimensionswert zugeordnet sind (z. B. „Budgetjahr 2028“), unabhängig vom Buchungsdatum. Damit lassen sich Haushaltsjahre abbilden, die vom Buchungsjahr abweichen.
- **Kernentscheidungen:**
  - Auswahl „Ist aus“ im Bericht statt fester Verknüpfung Zeitraum ↔ Wert. Verworfen: Hinterlegung in den Zeitraum-Einstellungen (Migration, Sicherung, das abweichende Ist wäre nicht sofort erkennbar) und ein eigener Bericht „Haushaltsjahr“ (doppelter Baum und Export). Die feste Verknüpfung könnte später aufsetzen.
  - „Nicht zugeordnet“ = Zeilen, die im Zeitraum gebucht und in der Dimension ganz oder teilweise ohne Wert sind. Verworfen: „alles, was nicht dem gewählten Wert gehört“ – dann erschiene ein korrekt dem Vorjahr zugeordneter Anteil als Lücke.
  - Kopfzeile nennt überall Quelle und „alle Buchungszeiträume“, damit niemand die Zahlen für Kassenflüsse des Jahres hält.
  - Vergleichsspalte, Stichtag und Spalten früherer Zeiträume sind in diesem Modus aus: Sie beziehen sich auf Kalenderzeiträume.
  - Beim Wechsel des Zeitraums fällt die Auswahl zurück, weil „2028“ zum Zeitraum 2029 fast immer ein Versehen wäre; der Server prüft die Passung bewusst nicht.
  - Nur Einnahmen-/Ausgabenkonten, ohne Eröffnungsbuchungen; gerechnet wird mit den zugeordneten Teilbeträgen, Erstattungen mindern.
- **Bewusst ausgeklammert / offen:**
  - Erwartete, noch nicht gezahlte Beträge (Forderungen).
  - Visuelle Plan-Ist-Ansicht, Kurzbericht und Planstände bleiben beim Buchungs-Ist.
  - Mehrere Werte oder Dimensionen zugleich.
- **Quelle:** `specs/2026-12-07-finanzplan-ist-aus-dimension-design.md`, `plans/2026-12-07-finanzplan-ist-aus-dimension.md`, `plans/2026-12-07-gliederung-ist-aus-dimension.md`

### Dimensionen beim Zuordnen, Pflichtangaben erzwingbar
- **Stand:** umgesetzt in v0.60.0 (Issue #429).
- **Zweck:** Verlangt das gewählte Konto eine Pflichtangabe, lässt sie sich direkt beim Zuordnen eines Bankumsatzes eingeben; auf Wunsch wird die Pflicht zur Sperre.
- **Kernentscheidungen:**
  - Der Aufteilen-Dialog öffnet sich mit einem vorbelegten Teil. Verworfen: eigener schlanker Dialog (dritte Stelle mit derselben Eingabe) und der Buchungsdialog mit gesperrten Feldern (anderer Endpunkt, kennt keine Bankumsätze).
  - Konten ohne Pflichtdimension werden weiter mit einem Klick zugeordnet.
  - Erzwingen ist eine Einstellung, Standard aus: Die Pflicht war bewusst als Erinnerung eingeführt (#334).
  - Die Sperre gilt nur an Hand-Endpunkten (auch serverseitig). Automatische Wege (Regeln, Einzug, Rechnungszahlung, Importe) buchen weiter durch und erscheinen im Bericht „Pflichtkonten mit offenem Betrag“ – keine Automatik darf an einer fehlenden Angabe scheitern.
  - Abweichung vom Entwurf: Auch das Rückgängigmachen einer aufgehobenen Zuordnung öffnet den Dialog.
- **Bewusst ausgeklammert / offen:** Sperre für automatische Buchungen, unterschiedliche Strenge je Dimension, Sammelkorrektur im Bericht.
- **Quelle:** `specs/2026-12-10-issues-425-427-428-429-design.md` (Teil 2), `plans/2026-12-10-zuordnen-dimensionen-pflicht.md`

## Rechnungen und Spenden

### Sammelrechnungen aus einer Tabelle
- **Stand:** umgesetzt in v0.50.0 (Issue #243); Spalte „Kostenstelle“ seit v0.53.0 bei eingeschaltetem Modul die echte Kostenstelle (#332)
- **Zweck:** Aus einer XLSX- oder CSV-Liste entsteht je Empfänger ein Rechnungsentwurf, gesammelt in einem benannten Projekt (Stapel), das sich gemeinsam festschreiben, versenden und auswerten lässt.
- **Kernentscheidungen:**
  - Tabellenaufbau „eine Zeile pro Position“: Positionen sind je Person ganz individuell; Gruppierung über Kennzeichen, sonst Name + PLZ + Ort, sonst Fortsetzungszeile.
  - XLSX wird direkt gelesen (eigener kleiner Leser, erstes Blatt, gespeicherte Formelwerte) – kein Umweg über CSV, keine neue Bibliothek.
  - Entwürfe plus Sammelaktion statt sofort fertiger Rechnungen: Durchsehen bleibt möglich.
  - Festschreiben und Senden ohne Sammel-Endpunkte: Der Client ruft die Einzelaktionen nacheinander auf – kurze Anfragen, Fortschritt, Fehler je Rechnung, unveränderte Rollenprüfung.
  - Vorhandene Empfänger werden nie überschrieben, nur leere Felder ergänzt (Nutzerentscheidung, bewusst anders als beim Mitglieder-Import).
  - Fehlerhafte Gruppen werden übersprungen, der Rest in einer Transaktion angelegt; ein Stapel ist nur löschbar, solange er nur Entwürfe enthält (Rückweg nach verunglücktem Import, neue Empfänger bleiben).
  - Die Stapel-Zugehörigkeit setzt nur der Import; „Duplizieren“ übernimmt sie nicht.
- **Bewusst ausgeklammert / offen:**
  - Mehrere Tabellenblätter, Spaltenzuordnung per Hand.
  - Ändern vorhandener Empfänger durch den Import.
  - Serverseitige Sammel-Endpunkte.
- **Quelle:** `specs/2026-11-01-sammelrechnungen-design.md` (kein Plan)

### Bankkonto je Rechnung
- **Stand:** umgesetzt in v0.60.0 (Issue #428).
- **Zweck:** Vereine mit mehreren Geldkonten bestimmen je Rechnung, welche IBAN genannt wird.
- **Kernentscheidungen:**
  - Nur an der Einzelrechnung; Sammelrechnungen und wiederkehrende Pläne bleiben beim Standardkonto.
  - Kein stilles Ausweichen: Verliert das gewählte Konto seine IBAN oder wird es deaktiviert, fehlt die Bankverbindung, und die Checkliste vor dem Ausstellen meldet es.
  - Die BIC ist eine globale Einstellung und wird deshalb nur beim Standardkonto genannt; der Kontoinhaber bleibt der globale.
- **Bewusst ausgeklammert / offen:** BIC je Konto, Bankkonto für Rechnungsläufe und -pläne.
- **Quelle:** `specs/2026-12-10-issues-425-427-428-429-design.md` (Teil 3; kein eigener Plan)

### Schweizer QR-Rechnung (Zahlteil)
- **Stand:** umgesetzt in v0.60.0 (Issue #425), über den Entwurf hinaus auch mit QR-IBAN und QR-Referenz.
- **Zweck:** Rechnungen und Mahnschreiben von Vereinen in der Schweiz und in Liechtenstein tragen den genormten Zahlteil mit Empfangsschein.
- **Kernentscheidungen:**
  - Vollständiger Zahlteil nach SIX-Vorgaben statt nur eines Swiss QR Codes im GiroCode-Kasten: Letzteres wäre keine gültige QR-Rechnung.
  - Automatisch, sobald Vereinsland CH/LI, IBAN von dort und Währung CHF oder EUR; keine eigene Einstellung. Anti-Ziel: Euro-Vereine sehen keinerlei Änderung am Rechnungsbild.
  - Die vorhandene RF-Referenz wird als Typ SCOR wiederverwendet (funktioniert mit gewöhnlicher IBAN). QR-IBAN mit QRR war zunächst zurückgestellt und kam beim Bau doch hinzu.
  - Zahlungserinnerungen und Mahnungen tragen den Zahlteil mit dem Restbetrag.
- **Bewusst ausgeklammert / offen:** Schweizer MwSt und Steuertexte, camt.053/054-Import, Swiss QR in Beitragsmahnungen und Auslagen, Zahlteil ohne Betrag, Gutschriften.
- **Quelle:** `specs/2026-12-10-issues-425-427-428-429-design.md` (Teil 4; kein eigener Plan)

### Zuwendungsbestätigung (Spendenbescheinigung)
- **Stand:** umgesetzt in v0.55.0 (Issue #10) – in wesentlichen Punkten anders als hier geplant. Das Dokument ist nur die Anforderungsaufnahme vom Stand 0.34.0; ein Entwurf dazu lag nicht bei.
- **Zweck:** Aus gebuchten Zahlungen die amtliche Bestätigung nach § 10b EStG ausstellen – Einzelspende, Sammelbestätigung, Mitgliedsbeiträge.
- **Kernentscheidungen:**
  - Amtliche Muster sind im Wortlaut verbindlich; der Betrag in Buchstaben ist Pflichtangabe und ein eigener, getesteter Baustein.
  - Mitgliedsbeiträge sind nicht für jeden Zweck bescheinigungsfähig (Sport, Freizeit-Kultur, Heimatpflege). Deshalb ein ausdrücklicher Schalter mit Vorgabe „aus".
  - Storno statt Löschen (Haftung für unrichtige Bestätigungen); das Doppel ist Pflicht, nicht Komfort.
  - Jede Bestätigung speichert eine Momentaufnahme von Spender- und Vereinsdaten, damit das Doppel nach Umzug oder neuer Steuernummer zeigt, was ausgestellt wurde.
  - Doppelausstellung wird technisch gesperrt, weil die Sammelbestätigung ausdrücklich erklärt, dass keine weitere Bestätigung erging.
  - Überholt: ODT als Hauptformat. Der Grund war das damalige Prinzip „keine Produktivabhängigkeit", mit dem echtes PDF ausschied; ausgeliefert wird PDF. Ebenfalls überholt: manuelle Buchungsauswahl ohne Kennzeichnung – heute gibt es Spendenkonten und eine Spenderzuordnung je Buchung.
- **Bewusst ausgeklammert / offen:**
  - Sachzuwendungen und Aufwandsspenden (eigenes Muster) – weiterhin nicht enthalten.
  - Elektronische Bestätigung über ELSTER, Zuwendungsempfängerregister.
  - Eigene Vorlagen mit Platzhaltern; bekannter Fallstrick: Textverarbeitungen zerlegen Platzhalter in mehrere Textläufe.
  - Kein Steuerrat; die Texte sollten fachlich gegengelesen sein.
- **Quelle:** `claudedocs/anforderungen_issue10_zuwendungsbestaetigung.md`

## Mitglieder

### Zusatzfelder für Mitglieder
- **Stand:** umgesetzt in v0.65.0 (Issue #320).
- **Zweck:** Vereine halten eigene Angaben zu Mitgliedern fest (Status, Funktion, Gruppe, Lizenz), ohne dass die App für jede ein festes Feld bekommt; Umsteiger bringen ihre Benutzerfelder mit.
- **Kernentscheidungen:**
  - Festlegungen in `vbh_member_fields`, Werte als JSON am Mitglied (`custom_values`, Feld-ID → Wert) statt in einer eigenen Wertetabelle: Löschen, Anonymisierung und Sicherung erfassen sie so ohne eigenen Code je Weg. Gefiltert wird ohnehin im Browser.
  - Sieben Typen: Text (ein- und mehrzeilig), Zahl, Datum, Ja/Nein, Auswahl (eine/mehrere). Ja/Nein kennt „keine Angabe“.
  - Auswahlmöglichkeiten haben feste IDs: Umbenennen wirkt überall, Entfernen geht nur unbenutzt. Der Typ steht fest, sobald ein Wert existiert.
  - Import nach Bezeichnung der Spalte. Hauptnamen fester Spalten sind als Feldname gesperrt; bloße Zweitnamen (z. B. „Gruppe“ für die Beitragsgruppe) nicht, dort gewinnt das Zusatzfeld.
  - Bereiche (eigene Überschriften in Akte und Datenübersicht) sind bloßer Text am Feld (`section`), keine eigene Tabelle: Einen Bereich gibt es, solange ein Feld ihn nennt; die Reihenfolge folgt den Feldern.
  - Festgelegt werden die Felder in den Einstellungen, nur vom Verwalter; ausgefüllt von allen, die Mitglieder bearbeiten (ab Buchhalter). Im Self-Service nur über die Datenübersicht, weil Art. 15 DSGVO sie einschließt.
- **Bewusst ausgeklammert / offen:**
  - Rechte je Feld, Bearbeiten durch das Mitglied.
  - Aus demselben Issue: Mitglieder als eigener Hauptreiter.
- **Quelle:** Issue #320 (keine Spec)

### Pflichtfelder und Statistik der Zusatzfelder
- **Stand:** umgesetzt, noch nicht veröffentlicht (Issue #320).
- **Zweck:** Der Verein stellt sicher, dass wichtige Angaben (Status, Eintrittsart) vorliegen, und sieht ihre Verteilung ohne Umweg über eine Tabellenkalkulation.
- **Kernentscheidungen:**
  - Fehlt eine Pflichtangabe, sperrt das die Stammdaten, auch im Bestand; der Server prüft mit. Beitrag, Mandat, Austritt, Dokumente und Self-Service bleiben frei. Beim Einschalten nennt die App die Zahl der Lücken. Verworfen: im Bestand nur hinweisen.
  - Der CSV-Import übernimmt Zeilen mit Lücke und markiert sie („Angabe fehlt“), damit ein Umstieg nicht an alten Daten scheitert; falsche Werte bleiben Fehler. Verworfen: Zeile ablehnen.
  - Externe Spender und Anonymisierte sind ausgenommen, Ausgetretene nicht.
  - Ausgewertet werden nur Ja/Nein und Auswahl, gerechnet im Browser aus der geladenen Mitgliederliste. Der CSV-Export enthält nur Summen.
- **Bewusst ausgeklammert / offen:** Stichtage (frühere Werte werden nicht gespeichert), Druckfassung, Kreuztabellen; Bestandserhebung an Verbände und Trainerverwaltung sind eigene Themen.
- **Quelle:** Issue #320 (keine Spec)

### Dokumente je Mitglied
- **Stand:** umgesetzt, noch nicht veröffentlicht (Issue #320).
- **Zweck:** Aufnahmeantrag, Lizenzen und Ähnliches liegen beim Mitglied statt in einem getrennten Ordner.
- **Kernentscheidungen:**
  - Eigener Abschnitt in der Akte mit Tabelle `vbh_member_documents` statt eines Feldtyps „Datei“: Filter, Statistik und Import passen nicht zu Dateien, und ein Mitglied hat oft mehrere.
  - Ablage im App-Datenbereich wie die Ermäßigungsnachweise, nicht in einem Nextcloud-Ordner: So gilt allein das Recht der App (ab Buchhalter).
  - Sicherung, Zurücksetzen, Löschen und Anonymisierung erfassen die Dateien; die Datenübersicht nennt sie.
- **Bewusst ausgeklammert / offen:** Hochladen und Ansehen durch das Mitglied, Ablaufdaten. Für Führungszeugnisse nicht gedacht (§ 72a Abs. 5 SGB VIII lässt keine Kopie zu).
- **Quelle:** Issue #320 (keine Spec)

### Mitglieder-Seite statt Dialog
- **Stand:** umgesetzt in v0.65.0.
- **Zweck:** Aufnahme und Akte waren ein langes Popup; als Seite haben sie Platz für Abschnitte, eine Adresse und eine Zurück-Taste.
- **Kernentscheidungen:**
  - Die Seite tritt im Unterreiter „Mitglieder“ an die Stelle der Liste (`/contributions/members/<id>`, `…/new`, `…/new-donor`). Die Liste bleibt im Hintergrund stehen, damit Suche, Filter und Rollposition erhalten bleiben.
  - Welche Seite offen ist und ob es ungespeicherte Eingaben gibt, hält `useMemberPage.js`; alle Wege dorthin (Aufgaben, Forderungen, Spenden) gehen darüber.
  - Stammdaten brauchen „Speichern“ (Leiste unten), alles andere wirkt sofort wie zuvor. Nach dem Speichern bleibt die Seite offen.
  - Beim Wechsel in einen anderen Reiter bleibt ein Entwurf stehen; nachgefragt wird erst, wenn er verloren ginge.
  - Blättern folgt der Liste, wie sie beim Öffnen gefiltert war: Wer „nur Auffälligkeiten“ abarbeitet, verliert die Reihe nicht, wenn ein Mitglied nach dem Bearbeiten aus dem Filter fällt.
  - Der Beitrag wird auf der Seite gezeigt, geändert wird er mit denselben Dialogen wie in der Liste.
  - Das Unterschriftsdatum des Mandats ist bei der Aufnahme nicht vorbelegt: Sonst entstünde allein durch die IBAN ein aktives Mandat ohne belegte Unterschrift.

### Beitragspausen
- **Stand:** umgesetzt in v0.65.0.
- **Zweck:** Ein Mitglied zahlt eine Zeit lang nicht, ohne Austritt und ohne Umweg über eine Gruppe „Ruhend“.
- **Kernentscheidungen:**
  - Eigene Tabelle `vbh_member_pauses` mit Start- und optionalem Endmonat **je Mitglied**, nicht je Zuweisung: So übersteht die Pause einen Gruppenwechsel.
  - Nur ganze Monate, nie rückwirkend. Der Abrechnungszeitraum wird um die Pausenmonate zerlegt (`PausePlan`); jedes Stück wird eine eigene Forderung mit eigenem Termin.
  - Angekündigte und bezahlte Forderungen bleiben; die Akte listet sie auf. Die App storniert nichts von selbst.
  - Mails bei Eintrag, Änderung und Rücknahme sowie zwei Wochen vor dem Ende. Am Ende selbst keine weitere.
  - Verworfen: die Pause als 0-€-Zuweisung. Dafür hätte jemand zwei Termine von Hand treffen müssen, und ein offenes Ende wäre nicht abbildbar.
- **Bewusst ausgeklammert / offen:**
  - Pause durch das Mitglied beantragen. Regelmäßige Spenden laufen weiter.

### Ermäßigte Beiträge mit Nachweis
- **Stand:** umgesetzt in v0.65.0.
- **Zweck:** Ermäßigungen gelten nur so lange, wie ein geprüfter Nachweis vorliegt – ohne dass der Verein Fristen im Kopf behält.
- **Kernentscheidungen:**
  - Kein eigener Schalter in den Einstellungen: „ermäßigt“ ist eine Beitragsgruppe mit Rückfallgruppe (`fallback_group_id`). Ohne eine solche Gruppe ist nirgends etwas davon zu sehen.
  - Die Rückfallgruppe muss dieselben Turnusse und dieselbe Betragsangabe haben, damit der automatische Wechsel nicht scheitern kann. Scheitert er doch, entsteht eine Aufgabe.
  - Feste Fristen (4 Wochen zum Einreichen, mindestens 2 nach einer Ablehnung) statt Einstellungen: weniger zu erklären.
  - Ein wartender Nachweis hält die Frist an; Versäumnisse des Vereins treffen nie das Mitglied.
  - Prüfen dürfen alle, die Mitglieder bearbeiten (ab Buchhalter).
  - Ein Antrag des Mitglieds ist ein eingereichter Nachweis für eine Gruppe, in der die Zuweisung noch nicht ist (keine eigene Tabelle, keine zweite Prüfansicht). Erst die Anerkennung wechselt die Gruppe. Wechselt der Verein sie vorher von Hand, bleibt der Nachweis in der Prüfung.
  - Beantragbar ist nur, was zur Gruppe des Mitglieds gehört, dessen Turnus erlaubt und günstiger ist; je Gruppe abschaltbar (`self_apply`).
  - Die Dateien liegen im App-Datenbereich, nicht in den Dateien des Vereins. Behalten wird nur der geltende Nachweis.
- **Bewusst ausgeklammert / offen:**
  - Hochladen ohne Nextcloud-Konto (Einmal-Link in der Mail); bis dahin lädt der Verein den Nachweis in der Akte hoch.
  - Rückwirkende Ermäßigung bei verspätetem Nachweis.

### Geburtstage und Jubiläen
- **Stand:** umgesetzt in v0.65.0 (Issue #320).
- **Zweck:** Der Vorstand sieht rechtzeitig, wem zu gratulieren und wer zu ehren ist.
- **Kernentscheidungen:**
  - Das Geburtsdatum ist ein festes Feld (`birth_date`), kein Zusatzfeld: Nur so weiß die App, was sie auswerten soll. Es wird anonymisiert und steht in der Datenübersicht.
  - Gerechnet wird im Browser aus der ohnehin geladenen Mitgliederliste (`src/lib/anniversaries.js`). Der 29. Februar fällt in anderen Jahren auf den 28.
  - Jubiläen nach 10, 20, 25, 30 … Jahren und 75; nicht einstellbar.
- **Bewusst ausgeklammert / offen:** Erinnerungen, Glückwunsch-Mails, Export; das Mitglied sieht und ändert sein Geburtsdatum nicht selbst im Self-Service (nur in der Datenübersicht).

## Reviews

### Usability-Review der Gesamt-App (Personas)
- **Stand:** durchgeführt auf 0.22.2; der einzige hohe Befund (mobile Kontoauswahl hinter dem Buchungsdialog) behoben in v0.22.3. Ein niedriger Befund ist noch offen (siehe unten), der zweite (gemischtsprachige Fehlerdatei im Wachordner) ist inzwischen erledigt.
- **Zweck:** Prüfung der ganzen App außerhalb des Beitragsmoduls mit acht Personas – Ersteinrichtung, Umstieg per xbuc, laufender Betrieb, Kassenprüfung, Jahresabschluss, Rechtevergabe, mobile Erfassung, Nutzer ohne Rolle.
- **Kernentscheidungen:**
  - Faustregel für Personas: Rolle × Gerät × Vereinsgröße/-komplexität × Zeitpunkt im Vereinsjahr deckt die meisten realistischen Lücken ab.
  - Rechte immer doppelt prüfen: Oberfläche *und* direkte API-Aufrufe (403 für Revisor-Schreibzugriffe und für Nutzer ohne Rolle). Verstecken ist keine Rechteprüfung.
  - Mobile Bedienung mit echten Klick-Koordinaten prüfen, nicht mit synthetischem `.click()` – der hohe Befund war nur so sichtbar (Stacking-Context von `#content`, Dialoge werden an `body` gehängt).
  - Rollenwechsel in getrennten Browser-Kontexten testen, sonst geht die Verwalter-Sitzung verloren.
  - Statische Prüfwerkzeuge gegen den Stand davor vergleichen, nicht absolut lesen.
- **Bewusst ausgeklammert / offen:**
  - Einrichtungs-Checkliste: „Sphären zuordnen" gilt auf einer Instanz ohne Konten als erledigt (leere Liste erfüllt `every`). Weiterhin so in `src/lib/setupSteps.js`.
  - Der xbuc-Mehrjahresimport wurde nie mit einer echten Datei durchgespielt; im Repo liegt bis heute keine xbuc-Testdatei.
  - Die Testfälle selbst (je Persona 6–9 Schritte) gehen mit dem Löschen verloren; die E2E-Suite deckt sie nur teilweise ab.
- **Quelle:** `APP-REVIEW.md`

### Usability-Review „Beiträge & SEPA" (Personas)
- **Stand:** durchgeführt am Vorläufermodul; alle sieben Befunde behoben in v0.22.2. Das geprüfte flache Modul wurde mit v0.35.0 durch das Mitglieder-/SEPA-Modul ersetzt – Befundliste und Testfälle sind damit historisch.
- **Zweck:** Prüfung, ob eine ehrenamtliche Kassiererin ohne Buchhaltungs- oder IT-Hintergrund Mitglieder, Beiträge und Einzug allein bedienen kann (Chor mit rund 90 Mitgliedern, Desktop und Handy).
- **Kernentscheidungen:**
  - Die Rolle Buchhalter bekommt volle Rechte auf Beiträge. Das hebt eine frühere Festlegung im Navigationskonzept („nur Verwalter", als Datenschutz-Entscheidung) bewusst auf; zur Wahl standen volle Rechte, nur lesend oder unverändert. Rechtevergabe und Jahresabschluss bleiben Verwalter-Sache.
  - Listen auf dem Handy als Karten statt als gequetschte Tabelle; seltene Aktionen ins Menü, damit die Aktionsspalte auch am Desktop nicht abgeschnitten wird.
  - E-Mail-Prüfung mit eigenem Validator, weil die PHP-Standardprüfung Umlaute im lokalen Teil ablehnt.
  - Bestätigungsdialoge für nicht zerstörende Aktionen bekommen eigene Beschriftung und Farbe, nie den roten „Löschen"-Knopf.
  - Ein vereinsweiter Standardbeitrag wurde eingeführt und in v0.36.1 wieder entfernt: Betrag und Turnus kommen von der Beitragsgruppe.
  - Für gut befunden und beibehalten: Mandat und Beitrag getrennt und beide optional; Import immer mit zeilenweiser Vorschau; Fehlertexte nennen das konkrete Problem; SEPA-Fachbegriffe in Alltagssprache.
- **Bewusst ausgeklammert / offen:**
  - Testdaten-Rezept, das weiter taugt: rund 90 synthetische Mitglieder mit Umlaut-Namen und -Adressen, einem ermäßigten Fall, einem Überweiser ohne IBAN, einer ungültigen IBAN, Betrag 0 und einer Namensdublette.
  - Die mobile Einzugsliste wurde nur leer geprüft; ein Durchlauf mit gefüllten Karten stand aus (betrifft das alte Modul).
- **Quelle:** `BEITRAEGE-REVIEW.md`

### Code-Review des Mitglieder- und SEPA-Moduls (v0.34.5–v0.35.0)
- **Stand:** teilweise abgearbeitet. Nachweislich behoben: doppelter Einzug bei gleichzeitiger Freigabe (Issue #301), wirkungsloser Brute-Force-Schutz am Einmal-Link (#259), „heute" in UTC (#263), Lücken der Anonymisierung (#296, #303; Vermerke in Ereignissen werden geleert), nicht wiederaufsetzbare Migration 138 (prüft jetzt je Zeile). Die volle IBAN auf einem verbrauchten Einmal-Link ist ebenfalls behoben (wird maskiert). Der Rest (Issues #447–#451) ist seit v0.61.0 behoben.
- **Zweck:** Durchsicht des großen Beitrags eines zweiten Entwicklers (Mitglieder, Mandate, Lastschriftläufe, Mahnwesen, Selbstbedienung) auf Sicherheit, Datenübernahme und Release-Disziplin.
- **Kernentscheidungen:**
  - Ergebnis: keine Injection-Funde; Geld durchgehend in ganzen Cent; jede neue Controller-Methode mit Rollenprüfung; Selbstbedienung bestimmt das Mitglied serverseitig; Einmal-Link mit gehashtem Token, Ablauf und Einmalnutzung; das Journal bleibt unangetastet.
  - Bleibende Folge für die Arbeit: Seit v0.35.0 gibt es eine Produktivabhängigkeit (QR-Code-Bibliothek), `vendor/` gehört ins Release-Paket. Lokale Testfehler ohne `composer install` oder bei CRLF-Checkout sind umgebungsbedingt.
  - Reihenfolge-Leitlinie: Befunde am Update-Pfad zuerst, weil sie jede bestehende Installation treffen; danach Geld und Datenschutz.
- **Bewusst ausgeklammert / offen:**
  - Bewusst so entschieden und im Code begründet: Wer den Aktivierungslink versenden darf, bekommt ihn auch angezeigt. Offen bleibt, dass damit eine Zustimmung im Namen des Mitglieds möglich wäre.
  - Kleinere, nicht erfasste Punkte: Die Übernahme der E-Mail-Adressen in Migration 158 liest eine Spalte, die es nie gab; übernommene Mitglieder tragen das Update-Datum als Eintrittsdatum.
  - Entwicklerskripte unter `tests/dev/` enthalten weiterhin lokale Pfade als Vorgabewerte.
- **Quelle:** `claudedocs/review_v0.35.0_mitglieder_sepa.md`

### Code-Review: Performance und Nextcloud-Standards (Sammel-Issue #249)
- **Stand:** umgesetzt in v0.51.0 (Issues #253–#265, Sammel-Issue #249; Vorarbeiten #250–#252). #253 und #258 nennt das Änderungsprotokoll nicht einzeln, beide Issues sind geschlossen.
- **Zweck:** Die Befunde eines Reviews zu Sicherheit, Ladezeit und Nextcloud-Standards abarbeiten – in vier gestapelten PRs (Sicherheit, Backend-Listen, Frontend, Standards).
- **Kernentscheidungen:**
  - Gestapelte PRs statt paralleler, weil sie dieselben Dateien berühren.
  - „Heute“ folgt der Zeitzone des Servers (Rückfall Europe/Berlin). Gespeicherte Zeitstempel bleiben UTC; nur fachliche Tagesdaten (Fälligkeit, Stichtage, Unterschriftsdatum) und gedruckte Standangaben folgen der Vereinszeit.
  - Konfigurations-APIs vollständig umgestellt statt schrittweise; je Schlüssel genau ein Typ, weil typisierte Getter bei Altwerten mit anderem Typ eine Ausnahme werfen.
  - Listen laden nur noch den sichtbaren Ausschnitt (offene Umsätze, gewählter Status, gewählter Zeitraum); Zähler kommen als Aggregat aus der Datenbank.
  - Passwortbestätigung für Zurücksetzen und Rollenvergabe, obwohl rund 70 E2E-Specs diese Endpunkte nutzen – vorab gegen die Testinstanz abgesichert.
  - Kein php-scoper in diesem Paket; Namensraum-Präfixe für Bibliotheken wurden als eigenes Issue (#275, geschlossen) abgetrennt.
- **Quelle:** `plans/2026-11-01-review-issues-249.md` (keine Spec; maßgeblich waren die Issue-Texte)

## Rechnungen einreichen

### Rechnungen zur Zahlung durch den Verein (#498)
- **Stand:** umgesetzt.
- **Zweck:** Projektverantwortliche bekommen Rechnungen, die der Verein zahlen soll (z. B. Saalmiete mit Vertrag). Sie reichen sie in der App ein, statt sie per Mail zu schicken; der Schatzmeister sieht, was noch zu überweisen ist.
- **Kernentscheidungen:**
  - Dritte Antragsart `invoice` in `vbh_reimbursements` statt eines eigenen Moduls: Freigabe, Hash-Kette, offener Posten, GiroCode, Zuordnung des Kontoumsatzes, Sicherung und Zurücksetzen gelten damit ohne zweite Fassung. `member_id` ist 0, der Antrag gehört dem Konto in `submitted_by`.
  - Berechtigung als Liste von Nutzern und Gruppen, keine Rolle: Die Rollen bauen aufeinander auf und öffnen alle die Buchhaltung, der Einreicher soll nichts davon sehen. Ein Mitgliedseintrag ist nicht nötig, Projektverantwortliche sind nicht immer Mitglied.
  - Niederschwellig: nur Dokument und Projekt. Die übrigen Angaben stehen im Dokument; wer bezahlt, prüft sie dort ohnehin.
  - Betrag, Rechnungssteller und Datum heben beim Ändern die Freigabe auf, die IBAN nicht, denn sie darf erst nach der Freigabe ergänzt werden. Dafür nennt die Überweisung, wer sie danach geändert hat, und verlinkt das Dokument zum Vergleich.
  - Das Projekt steht nicht im Verwendungszweck: Es ist intern, der Empfänger braucht seine Rechnungsnummer.
- **Verworfen:** Pflicht-IBAN beim Einreichen; Erklärung zum Ankreuzen wie bei Auslagen; zusätzlicher Bestätigungsklick für die IBAN; Projekte als eigene Stammdaten (Freitext und Kostenstelle genügen).
- **Bewusst ausgeklammert / offen:** Texterkennung, Sammelüberweisung (pain.001), Teilzahlungen, wiederkehrende Rechnungen, Verbindlichkeitskonto.

## Öffentlichkeitsarbeit

### Werbevideo „Für den Vorstand“
- **Stand:** umgesetzt (kein Issue, keine App-Version): Videos deutsch und englisch fertig und seit 22.11.2026 in README und `info.xml` verlinkt; Pipeline versioniert unter `docs/video-v3/`.
- **Zweck:** Ein rund zweiminütiges Video je Sprache zeigt dem Vereinsvorstand, was die App kann – unter der Klammer „digitale Souveränität mit Cloud-Komfort“.
- **Kernentscheidungen:**
  - Zielgruppe Vorstand statt Kassenführung: Jede Funktion wird als Nutzen formuliert, nicht als Bedienschritt; Detailfunktionen (Experten-Modus, Gliederungsbericht, Kontoabstimmung) bleiben draußen.
  - Anti-Ziele: keine Mockups (nur die echte App), keine Funktionsliste, keine Klick-für-Klick-Abläufe, keine echten Personendaten oder vollständigen IBANs im Zoom.
  - Mischform: Die Aufnahme der echten App an Wortzeiten bleibt in der eigenen Pipeline; Schnitt, Karten, Einblendungen und Zooms entstehen nachträglich in HyperFrames – änderbar ohne Neuaufnahme. HyperFrames kann die App nicht selbst bedienen.
  - Verworfen: neuer Ordner neben v3 (zwei auseinanderlaufende Kopien) und der eingebaute Beispielverein als Datenbasis (kein englischer Datensatz, keine fälligen Beiträge zum Stichtag).
  - Eigene Aufnahme-Instanz, erfundene Demodaten, zweite Person in einem getrennten Browser-Prozess (Kontexte im selben Prozess teilen Cookies).
  - Alle Skripte liegen im Repo, nur Build-Ergebnisse nicht – Lehre aus dem Verlust früherer Skripte.
  - Abweichung von der Spec: Stimme über ElevenLabs statt edge-tts.
- **Bewusst ausgeklammert / offen:**
  - Niederländische Fassung; Teaser oder Langfassung.
- **Quelle:** `specs/2026-11-15-werbevideo-vorstand-design.md`, `plans/2026-11-15-werbevideo-vorstand.md`

## Weiterhin eigenständige Dokumente

Alle liegen unter `docs/specs/` und sind auf die geltenden Regeln verdichtet. Weil der
Code auf ihre Abschnittsnummern verweist, dürfen sich diese nicht verschieben.

| Dokument | Wofür | Wichtigste Festlegungen |
|---|---|---|
| [`beitraege-sepa-modul-spec.md`](specs/beitraege-sepa-modul-spec.md) | Beiträge, Mandate, Einzug, Mahnwesen, Self-Service, DSGVO | Nichts bucht automatisch; eine Freigabe je Lauf; höchstens ein Einzug je Forderung; Self-Service über bestätigte Kontoverknüpfung; Anonymisierung nach 10 Jahren |
| [`reimbursement-design.md`](specs/reimbursement-design.md) | Auslagen und Reisekosten | N verschiedene Verwalter geben frei, nie der Einreicher; Historie als Hash-Kette; gebucht wird erst mit dem Kontoumsatz |
| [`rechnungsmodul-design.md`](specs/rechnungsmodul-design.md) | Rechnungen und E-Rechnung | Ist-Prinzip ohne Forderungskonto; Festgeschriebenes ist unveränderlich; Storno als eigene Rechnung; Abschnitt „Später“ ist offen |
| [`gliederungsbericht-design.md`](specs/gliederungsbericht-design.md) | Vorlagendefinition (§3.2), Rechenregeln (§4) | Kein Konto doppelt oder vergessen; Bildschirm, Druck und CSV aus einer Zeilenliste |
| [`NAVIGATION-KONZEPT.md`](specs/NAVIGATION-KONZEPT.md) | Wohin eine neue Funktion gehört | Laufende Arbeit in Reiter, Pflege am Gegenstand, Einstellungen nur für den ganzen Verein |
| [`beleg-erkennung-design.md`](specs/beleg-erkennung-design.md) | Entwurf, noch nicht gebaut | Nur lokale KI über TaskProcessing, nach Freigabe; Vorschläge, nie automatisch buchen |
