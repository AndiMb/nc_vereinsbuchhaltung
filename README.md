# Vereinsbuchhaltung – Nextcloud-App

**Deutsch** · [English](README.en.md)

Eine schlanke Buchhaltungs-App für Vereine, direkt in Nextcloud integriert. Kontenrahmen und Buchungen können aus einer **„zero Buchhaltung"-.xbuc-Datei** importiert werden, Kontoumsätze kommen als **CSV-CAMT, CAMT.053 oder MT940** von der Bank – wahlweise per Upload oder vollautomatisch aus einem überwachten Nextcloud-Ordner. Die App arbeitet nach den Regeln der **doppelten Buchführung** (Soll/Haben) mit frei definierbarem Kontenrahmen. Optional zieht sie Mitgliedsbeiträge per **SEPA-Lastschrift** ein – vom CSV-Massenimport für 80–100 Mitglieder bis zum fertigen pain.008-XML für die Bank.

## 🎬 Die App in zwei Minuten

[![App zur Vereinsbuchhaltung für Nextcloud – Video ansehen](https://img.youtube.com/vi/pxH3CKygV9c/maxresdefault.jpg)](https://youtu.be/pxH3CKygV9c)

**[App zur Vereinsbuchhaltung für Nextcloud](https://youtu.be/pxH3CKygV9c)** – Kasse führen, Beiträge einziehen, Rechnungen schreiben, planen und die Kassenprüfung vorbereiten. · [English version](https://youtu.be/QxIaGEKdo5s)

> 📖 **Einsteiger-Leitfaden:** Das beiliegende **[HANDBUCH.md](HANDBUCH.md)** führt Schatzmeisterinnen Schritt für Schritt durch die App – von der Ersteinrichtung über die laufende Buchung bis zum Jahresabschluss und der Kassenprüfung.

## Funktionsumfang

### Einstieg & Hilfe
- **Setup-Assistent** beim ersten Start (noch keine Konten vorhanden): drei Wege zur Auswahl – xbuc-Datei übernehmen, Standard-Kontenrahmen anlegen oder erst mit Beispieldaten ausprobieren
- **Kontenrahmen-Vorlagen je Vereinsart**: wer neu anfängt, wählt im Setup-Assistenten zwischen dem schlanken Standard-Kontenrahmen und Vorlagen für Chor, Orchester / Musikverein und Sportverein – der Standard plus passende Konten mit vorgeschlagener Sphäre, mit Vorschau vor dem Anlegen
- **Beispielverein** (Verwalter): vollständiger Datenbestand zum gefahrlosen Ausprobieren, mit Hinweisbanner und Zurücksetzen-Knopf; „Alle Daten löschen" macht daraus wieder eine leere Buchhaltung
- **Einrichtungs-Checkliste** auf dem Dashboard: offene Schritte (Verein benennen, Kontenrahmen, Anfangsbestand, Berechtigungen, erste Buchung, Sphären) mit Direktsprung, ausblendbar
- **Hilfe im Programm**: Hilfe-Knopf im Header öffnet das passende Kapitel zum aktiven Tab; von dort führt ein Link ins beiliegende Handbuch, das die App selbst als lesbare Seite ausliefert (`/api/help/handbuch`) – auf Deutsch, wenn die Nextcloud-Sprache der Nutzerin oder des Nutzers Deutsch ist, sonst auf Englisch
- **Sprachen der Oberfläche**: Deutsch (Sie und Du), Englisch und Niederländisch
- **Erste-Buchung-Tour**: einmalige Drei-Schritte-Hervorhebung der Felder im Buchungsdialog (Desktop, Einfach-Modus)
- **Willkommenshinweis für Revisoren** beim ersten Login mit der Rolle, inkl. Prüfleitfaden zum Ausdrucken

### Import
- **Sicherung und Umzug**: der gesamte Bestand samt Mitgliedern, Mandaten, Einstellungen und – auf Wunsch – Belegen in einer passwortverschlüsselten Datei; einspielbar in eine leere Vereinsbuchhaltung derselben Version, auch auf einer anderen Nextcloud
- **xbuc-Import** (zero Buchhaltung): übernimmt Kontenbaum und alle Buchungen aus einer `.xbuc`-Datei
  - **Merge-Modus** (Standard): nur fehlende Konten werden angelegt, bereits vorhandene Buchungen werden per Fingerprint übersprungen – mehrere Jahres-Dateien lassen sich nacheinander importieren
  - **Geschäftsjahr-Prüfung**: Jahr aus der Datei oder manuell wählbar; Buchungen außerhalb des Geschäftsjahres werden gemeldet und können automatisch auf den 01.01./31.12. datiert werden
  - **Anfangsbestände**: werden beim Mehrjahres-Import erkannt und übersprungen, wenn sie durch Vorjahresbuchungen abgedeckt sind (mit Abweichungswarnung)
  - Buchungen ohne Gegenkonto landen als offene Bankbuchungen im Tab „Zuzuordnen"
  - Reset-Modus (nur Verwalter): alle Daten werden vorher gelöscht
- **Kontoauszüge** in fünf Formaten, einzeln oder gebündelt als **ZIP-Archiv** – das Format wird am **Inhalt** erkannt, die Dateiendung spielt keine Rolle:
  - **CSV-CAMT** (Sparkasse, Volksbank/VR-NetWorld, …): automatische Erkennung von Trennzeichen und Zeichensatz, deutsches Zahlen- und Datumsformat
  - **CAMT.053 (XML)**: das ISO-20022-Standardformat – Vorzeichen, Datum und Zahlungsbeteiligte sind eindeutig ausgezeichnet statt geraten; vorgemerkte Umsätze (`PDNG`) werden übersprungen, Sammelbuchungen bleiben eine Zeile mit Posten-Hinweis
  - **CAMT.052 (XML)**: Umsatz- bzw. Tagesreports, wie sie manche Institute statt CAMT.053 anbieten – gleich aufgebaut, gleich behandelt
  - **MT940** (SWIFT, oft als `.sta`): mehrteilige Verwendungszwecke und Namen werden zusammengesetzt, Storni (`RC`/`RD`) kehren die Richtung um
  - **PayPal** (Aktivitätsdownload als CSV): Zuordnung zum PayPal-Geldkonto über dessen PayPal-Adresse, Gebühren als eigene Bankbuchungen, Dubletten am Transaktionscode erkannt
  - **Dublettenerkennung** per SHA-256-Hash, zusätzlich gegen bereits per xbuc importierte Buchungen und – formatübergreifend – gegen vorhandene Bankbuchungen über Datum/Betrag/Text (auch bei abweichendem Valutadatum). Derselbe Auszug lässt sich also gefahrlos in einem anderen Format erneut einlesen
  - 0-€-Buchungen (z. B. ABSCHLUSS) werden übersprungen; bank-interne Buchungen ohne Zahlungsbeteiligten (ENTGELTABSCHLUSS …) bleiben buchbar
  - Import direkt im Tab „Buchungen" mit Drag-&-Drop, Vorschau und Erfolgsübersicht
- **Wachordner** (Einstellungen → Vereinsbuchhaltung → *Kontoauszüge automatisch einlesen*): den heruntergeladenen Auszug in einen Nextcloud-Ordner legen genügt – ein stündlicher Hintergrundjob liest ihn ein, verschiebt ihn nach `verarbeitet/` und fehlerhafte Dateien mitsamt Begründung nach `fehler/`. Gelöscht wird nichts. Setzt System-Cron voraus

### Buchhaltung
- **Doppelte Buchführung**: Buchungssätze mit Soll-/Haben-Konten und fortlaufender Buchungsnummer (je Geschäftsjahr neu beginnend ab 1)
- **Kontenrahmen** frei pflegbar mit Hierarchie (Über-/Unterkonten), Kontotypen, Bankkonto-Flag und Eröffnungssaldo
- **Buchungsdialog mit Einfach-Modus** (Einnahme/Ausgabe + Kategorie + Geldkonto) und Experten-Modus (Soll/Haben direkt)
- **Splittbuchungen**: ein Betrag auf mehrere Gegenkonten – im Buchungsdialog über *Betrag aufteilen* und beim Zuordnen eines Bankumsatzes über *Aufteilen…*. Das Geldkonto bleibt eine Zeile über den vollen Betrag, aufgeteilt wird die Gegenseite; eine Restanzeige zeigt, was noch fehlt, gespeichert wird erst, wenn die Aufteilung aufgeht. Alle Auswertungen rechnen zeilenweise und weisen die Teilbeträge getrennt aus
- **Konten auf inaktiv setzen**: bebuchte Konten lassen sich nicht löschen, wohl aber stilllegen – sie verschwinden aus den Auswahllisten, Beträge und Historie bleiben; im Kontenbaum bleiben sie gekennzeichnet sichtbar
- **Mehrere Bankkonten**: am Geldkonto lässt sich die IBAN hinterlegen; beim Zuordnen wählt die App daraufhin das Geldkonto, auf dem der Umsatz gebucht wurde (ohne IBAN-Treffer das erste Bankkonto, wie bisher)
- **Bankbuchungen zuordnen**: jede importierte Bankbuchung wird einem Gegenkonto zugeordnet, woraus automatisch ein Buchungssatz entsteht
- **Buchungsvorschläge anderer Apps**: andere Nextcloud-Apps (etwa eine Vereinsverwaltung) liefern über eine versionierte OCS-Schnittstelle Vorschläge, die unter „Zuzuordnen“ erscheinen – als eigene Buchung anzulegen, zu verwerfen oder, wenn eine Gruppe eindeutig zu einem Bankumsatz passt, als dessen Aufteilung zu übernehmen; gebucht wird nie automatisch (Beschreibung für Entwickler: `docs/api/proposals.md`)
  - **Zuordnungs-Vorschläge** aus Regeln und der bisherigen Zuordnungshistorie, per Klick übernehmbar
  - **KI-Vorschläge** (experimentell, ab Werk aus) für Umsätze ohne Regel und Historie, über den KI-Anbieter der Nextcloud (TaskProcessing); nur auf Knopfdruck, ohne IBANs, gebucht wird erst nach Bestätigung
  - **Auto-Zuordnungsregeln** (Zahlungspartner / Verwendungszweck / IBAN enthält Suchtext → Gegenkonto): verwaltbar im Unterreiter „Regeln" (Tab Buchungen), oder per Blitz-Button direkt aus einer gebuchten Bankbuchung; mit **festen Anteilen** teilt eine Regel einen Umsatz auf mehrere Konten auf (z. B. 10 € an die Jugendabteilung, der Rest an den Hauptverein)
- **Belege** (PDF/Bilder, max. 20 MB) an Buchungssätze anhängen – Ablage intern (AppData), in einem von der App verwalteten Nextcloud-Ordner oder in einem **Wächter-Ordner**; schon beim Anlegen der Buchung oder nachträglich, auf Mobilgeräten direkt mit der Kamera fotografiert
  - **Wächter-Ordner**: ein Ordner in der Dateien-App, dessen Dateien samt Unterordnern beim Buchen zur Auswahl stehen (Suche, Vorschau, Mehrfachauswahl) – als Ordnerbaum mit Zählern für offene und zugeordnete Belege oder als einfache Liste, je Datei mit Status und Buchungsnummer; unter „Zuzuordnen“ lassen sich Belege schon vor dem Zuordnen per Büroklammer vormerken; die Dateien bleiben liegen, Umbenennen und Umsortieren innerhalb des Ordners brechen die Verknüpfung nicht (Nextcloud-Datei-ID); Uploads aus der App landen unter `<Ordner>/<Jahr>/`; die App löscht dort nie etwas, „Beleg löschen" löst nur die Verknüpfung; offene Belege lassen sich im Eingangskorb auswählen und in einen Unterordner verschieben (z. B. `_Klären`), die Ansicht „Dubletten“ findet Dateien mit gleichem Inhalt; am Desktop zeigt die **Belegvorschau** eine angeklickte Datei direkt neben der Liste (im Buchungsdialog neben Formular und Liste, ↑/↓ blättern); **Belegvorschläge**: die App liest Dateiname, PDF-Text und ZUGFeRD/XRechnung-Daten der Dateien und schlägt passende Belege vor („sicher“ = Rechnungsnummer und Betrag eindeutig, „möglich“ = Nummer allein oder Betrag und Datum) – oben in der Seitenleiste „Aus Ordner wählen“ und als Symbol in der Buchungsliste; „n Belege zuordnen“ verknüpft alle sicheren nach Bestätigung, ohne Bestätigung wird nie etwas verknüpft
  - **Rechnungseingang per E-Mail**: holt PDFs und Bilder alle 15 Minuten aus einem IMAP-Postfach in den Wächter-Ordner und benachrichtigt Buchhalter und Verwalter per Push oder E-Mail; gebucht wird erst durch einen Menschen
- **Offene Posten** (Tab Buchungen → Offene Posten): schlanke Ad-hoc-Liste unbezahlter Forderungen (z. B. Mitgliedsbeiträge, Rechnungen) mit Debitor, Betrag, Fälligkeit und optionalem Konto; Status offen/bezahlt/storniert, Dashboard-Hinweis bei überfälligen Posten – bewusst keine vollständige Mitgliederverwaltung
- **Rücklagen** (§ 62 AO: freie / zweckgebundene / Wiederbeschaffungsrücklage): Eigenkapital-Konten entsprechend kennzeichenbar, eigener Bericht mit Saldo je Art; Zuweisungen sind normale Buchungen (Experten-Modus)
- **Kommentar an Buchungen**: freier Hinweis zur Buchung (etwa für die Kassenprüfung), in den Listen als Symbol mit Tooltip; gehört nicht zum Buchungssatz und bleibt deshalb auch im abgeschlossenen Geschäftsjahr änderbar, jede Änderung wird protokolliert
- **Abweichendes Geschäftsjahr** (Einstellungen → Vereinsbuchhaltung → *Geschäftsjahr*): das Geschäftsjahr muss nicht dem Kalenderjahr entsprechen. Vorlagen für Kalenderjahr (Vorgabe), Oktober–September, Schuljahr August–Juli und halbjährliche Zeiträume (Semester), dazu eine eigene Regel mit beliebigem Starttag und einer Periodenlänge von 1 bis 12 Monaten (Teiler von 12). Jeder Zeitraum trägt eine frei änderbare Bezeichnung („2026", „2025/26", „2025/26-1"); die Umstellung zeigt vorher, wie viele Buchungen den Zeitraum wechseln (Issue #8)
- **Zeitraumfilter**: alle Auswertungen beziehen sich auf das im Header gewählte Geschäftsjahr; Bestandskonten kumulativ, Erfolgskonten zeitraumbezogen
- **Festschreibung (Jahresabschluss)**: Verwalter schließen ein Geschäftsjahr ab – Buchungen, Belege und Zuordnungen dieses Zeitraums sind danach unveränderlich (Schreibversuche liefern HTTP 423); Wiedereröffnen nur durch Verwalter, beides wird protokolliert. Solange ein Zeitraum festgeschrieben ist, lässt sich die Geschäftsjahr-Regel nicht umstellen

### Auswertungen & Export
- **Übersicht (Dashboard)**: KPI-Kacheln mit Vorjahresvergleich, Hinweis auf nicht zugeordnete Buchungen, überfällige offene Posten, Dokumente im Wächter-Ordner ohne Buchung (mit Eingangskorb und „Buchung anlegen") sowie Belege mit fehlender Datei, monatliches Einnahmen-/Ausgaben-Diagramm
- **Saldenliste**: alle Konten mit Soll/Haben/Saldo, hierarchische Darstellung, optional inkl. Unterkonten
- **Kontoauszug**: Buchungshistorie je Konto inkl. laufendem Saldo und Saldovortrag; falsch zugeordnete Buchungen lassen sich direkt dort auf ein anderes Konto **umbuchen** (jede Seite der Buchung, nur die Kontozuordnung ändert sich, protokolliert, gesperrt in abgeschlossenen Jahren); Spalten per Klick sortierbar, **Kontenblatt** als CSV oder druckfertige Seite
- **Auswertungsgruppen**: Einnahmen/Ausgaben/Ergebnis je Auswertungsgruppe mit Buchungs-Drilldown; drei Modi (2. Zahlengruppe der Kontonummer, je Konto oder **frei definierte Auswertungsgruppen** mit ausdrücklicher Konto-Zuordnung einzeln bzw. per Mehrfachauswahl), Namen per UI änderbar
- **Steuerliche Sphären** (ideeller Bereich, Vermögensverwaltung, Zweckbetrieb, wirtschaftlicher Geschäftsbetrieb): je Konto zuweisbar (einzeln oder per Mehrfachauswahl im Bericht „Sphären"), eigener Bericht mit Einnahmen/Ausgaben/Ergebnis je Sphäre; Dashboard-Warnleiste bei Annäherung an die Freigrenze für den wirtschaftlichen Geschäftsbetrieb (§ 64 Abs. 3 AO) – ersetzt keine steuerliche Beratung
- **Finanzplan**: geplante Beträge je Konto und Jahr, Soll-Ist-Vergleich mit farbiger Abweichung – als Baum über die Kontenhierarchie summiert (eine Planungsebene je Zweig, Filter „Nur Auffälligkeiten"), auch als druckfertige Seite für den Vorstand; Vergleich mit einem anderen Zeitraum (vorbelegt: Ist des Vorjahres) samt Veränderung in Euro und Prozent
  - **Notizen je Planzahl** (z. B. Herleitung „40 Mitglieder × 25 €")
  - **Plan-Stände**: kompletten Plan als benannten, datierten Stand einfrieren (z. B. „Beschluss MV") und später mit dem aktuellen Plan vergleichen
- **Gliederungsbericht nach Vorlage**: Plan und Buchungen nach einer Vorlage gegliedert – zwei Standardvorlagen (Haushaltsplan nach Titelgruppen für Zuwendungsgeber, Ergebnis je Bereich und Projekt), die sich wie jede Vorlage bearbeiten, löschen und zurückholen lassen; neue Vorlagen bei null oder als Kopie, mit frei wählbaren Abschnitten, Spalten (Plan/Ist, auch Vorperioden) und Gruppen; druckfertig, als PDF-Datei (Seitenzahlen, wiederholter Tabellenkopf, Querformat bei vielen Spalten) und als CSV. Dazu eine **visuelle Ansicht** derselben Vorlage: Kennzahlen, Ampeln, Verlauf und Balken mit wählbarem Stand, druckfertig und als PDF-Datei, mit Sprung von jedem Konto in die passenden Buchungen
- **Kassenbericht (druckfertig)**: eigenständige Druckseite für die Mitgliederversammlung – Vereinsname, Vermögensübersicht der Geldkonten (Bestand 01.01./31.12.), Einnahmen-/Ausgaben-Rechnung, Soll-Ist-Vergleich, Sphärenübersicht (steuerlich) mit Freigrenzen-Hinweis, Vollständigkeitsvermerk, Abschlussvermerk und Unterschriftszeilen; Drucken über den Browser oder als fertige **PDF-Datei** (PDF/A, „Seite x von y“, Unterschriftsfelder bleiben beim Vollständigkeitsvermerk); auf Wunsch legt die App das PDF beim Jahresabschluss im Berichtsordner ab
- **Kurzbericht für Vorstandssitzungen (druckfertig)**: kompakte Druckseite mit wählbarem Stichtag – Kontostände seither, Bewegungen, Finanzplan-Kurzfassung; optional im Corporate Design (Vereinslogo + Akzentfarbe, unter Einstellungen → Vereinsbuchhaltung → Verein hinterlegbar)
- **CSV-Exporte** (für Kassenprüfung/Excel): Journal, Saldenliste, Einnahmen-/Ausgaben-Übersicht, Soll-Ist-Vergleich (inkl. Notizen)
- **Kostenstellen** (optional, ab Werk aus): ein Betrag auf einem Einnahmen-/Ausgabenkonto lässt sich einer oder mehreren Kostenstellen zuordnen (1.000 € Ausrüstung, davon 600 € Senioren und 400 € A-Junioren – eine Buchung, ein Konto); eigener Bericht je Kostenstelle mit Abstimmung gegen die Kontensalden, Druckseite und CSV. Neben den Kostenstellen lassen sich weitere **Dimensionen** anlegen (z. B. Kostenträger für ein Sommerfest), die je Buchungszeile unabhängig zugeordnet und einzeln ausgewertet werden; Regeln, Rechnungspositionen, Beitragsgruppen und der Sammelimport geben je Dimension einen Wert vor, „verpflichtend“ gilt am Konto je Dimension. Finanzplan und Gliederungsbericht können ihr Ist aus einem Dimensionswert über alle Buchungszeiträume nehmen (z. B. „Budgetjahr 2028“), mit Aufstellung der nicht zugeordneten Buchungen
- **Mehrjahresübersicht** (CSV-Matrix, Spalten = Jahre): Erfolgsrechnung nach Konten (Einnahmen/Ausgaben/Ergebnis) + Vermögen zum Jahresende sowie Ergebnis je Auswertungsgruppe/Projekt und nach steuerlichen Sphären über alle Jahre; zusätzlich als Liniendiagramm (Berichte → Auswertung) für Sitzungspräsentationen
- **Geldkonten-Abstimmung**: Kontostand (Journal) vs. offene (nicht zugeordnete) Bankbuchungen, mit Summe über alle Geldkonten
- **Geldbestand in der Kopfzeile**: die Kontostände aller Geldkonten als eine Zahl; einzelne Konten (z. B. Festgeld) lassen sich davon ausnehmen, ohne dass sie aus Kassenbericht, Vermögensübersicht oder Saldenliste verschwinden

### Kassenprüfung
- **Änderungsprotokoll** (Berichte → Protokoll, für alle Leseberechtigten): wer hat wann Buchungen angelegt/geändert/gelöscht, zugeordnet, importiert, Belege oder Berechtigungen geändert, Jahre abgeschlossen; übersteht bewusst auch „Alle Daten löschen" und das Einspielen einer Sicherung; leeren lässt es sich nur zusammen mit dem gesamten Bestand, und ein Eintrag darüber bleibt
- **Beleg-ZIP**: alle Belege eines Jahres als ZIP-Download, ein Ordner je Buchung (`NNNN_Datum_Beschreibung/`); fehlende Dateien werden aufgelistet statt den Export abzubrechen
- **Filter „nur ohne Beleg"** im Journal: zeigt Buchungen ohne angehängten Beleg
- **Journal-Filter nach Datum und Konto**: Buchungsdatum „Von“ / „Bis“ sowie ein Konto, auf Wunsch samt allen Unterkonten; beides steht im Link der Seite
- **Suche nach Text oder Betrag** im Journal und unter „Zuzuordnen“: `12,50` oder `1.250` findet auch Buchungen über genau diesen Betrag, bei Splittbuchungen auch Teilbeträge; flüssig auch bei vielen hundert Buchungen
- **Lückenprüfung**: Warnhinweis über dem Journal bei fehlenden oder doppelten Buchungsnummern im gewählten Jahr (zusätzlich als Vollständigkeitszeile im Kassenbericht). In einem offenen Geschäftsjahr hält die App die Nummerierung selbst lückenlos – gelöschte Buchungen lassen die nachfolgenden Nummern aufrücken, mit dem Jahresabschluss werden sie festgeschrieben
- **Kontoabstimmung** am Geldkonto: einen Kontoauszug der Bank hochladen und Zeile für Zeile mit dem Konto vergleichen – was zu viel ist (z. B. doppelt gebucht), was fehlt, was zeitlich verschoben ist, dazu die Erklärung der Saldendifferenz; es wird nur verglichen, nichts importiert
- **Prüfleitfaden** (Berichte → Auswertung): druckfertige 1-Seiten-Kurzanleitung für Kassenprüfer/innen – Rolle, Prüfschritte, wo was zu finden ist; mit Vereinsname im Kopf

### Mitgliedsbeiträge & SEPA-Lastschrift
Optionales Zusatzmodul (Reiter „Mitglieder" und „Beiträge", erscheinen automatisch sobald ein Mitglied angelegt ist oder über Nextcloud-Einstellungen → Vereinsbuchhaltung → Beiträge & SEPA einschaltbar), erreichbar für Verwalter **und Buchhalter** (der Einzug lesend auch für Revisoren) – nur die Grundeinstellungen (Gläubiger-ID, einziehendes Konto) bleiben Verwaltern vorbehalten.
- **Mitglieder** (Person oder Organisation, auch ohne Nextcloud-Konto; eine Kontoverknüpfung entsteht nur nach Bestätigung, außer bei einem gerade selbst angelegten Konto) mit einem dreistufigen Aufnahme-Assistenten: Stammdaten → SEPA-Mandat → Beitrag
- **Zusatzfelder für Mitglieder**: eigene Felder wie Status, Funktion, Gruppe oder Lizenz (Text, Zahl, Datum, Ja/Nein, Auswahl), als Spalte und Filter in der Mitgliederliste und im CSV-Import, auf Wunsch als Pflichtfeld und mit Statistik (auch als CSV)
- **Dokumente je Mitglied**: Aufnahmeantrag, Lizenz und andere Dateien (PDF oder Bild) direkt in der Akte
- **Beitragspausen**: ein Mitglied zahlt ab einem Monat nicht, mit offenem oder festem Ende, mit Mail bei Beginn und Ende
- **Ermäßigte Beiträge mit Nachweis** (freiwillig): Mitglieder laden ihren Nachweis hoch, der Verein bestätigt ihn bis zu einem Datum; ohne neuen Nachweis gilt danach automatisch der normale Beitrag; Mitglieder können eine Ermäßigung selbst beantragen
- **Geburtstage und Jubiläen** der Mitglieder als Liste für die nächsten Monate oder ein ganzes Jahr
- **Mandate mit Lebenszyklus**: Entwurf, aktiv, ausgesetzt, erloschen – auf Papier oder elektronisch per Einmal-Link, Änderung der Bankverbindung als Amendment, Nachweis-Upload, 36-Monats-Verfall mit Vorwarnung; **widerrufen statt gelöscht**, damit erzeugte Einzüge nachvollziehbar bleiben; nach einer neuen Fassung des Mandatstexts lassen sich alle (oder einzelne) per Mail-Link **erneut bestätigen**, ohne neues Mandat und ohne Neueingabe, im Self-Service auch direkt in der Sitzung
- **Beitragsgruppen und Zuweisungen**: Monats- oder **Jahresbeitrag** (ein angebrochenes Jahr wahlweise anteilig oder voll) mit Untergrenze, Turnus und Zahlungsart (Lastschrift oder Überweisung) je Mitglied; die Forderungen entstehen automatisch aus dem Terminplan, manuelle Einzelforderungen sind möglich. Standardbeitrag und Standard-Turnus der Gruppe belegen „Mitglied aufnehmen" vor und gelten auch im CSV-Import, wenn eine Zeile ein Startdatum, aber keinen eigenen Betrag hat – bei 80–100 Mitgliedern mit demselben Satz sonst 80–100 Mal derselbe Wert von Hand
- **Regelmäßige Spenden**: fester Betrag und Turnus, eingezogen mit demselben Mandat und in derselben Vorabinfo wie der Beitrag, auch von **externen Spendern** ohne Mitgliedschaft; eigenes Erlöskonto, Spender in der Zuwendungsbestätigung schon zugeordnet
- **CSV-Massenimport**: legt Mitglieder samt Mandat und Zuweisung an; Prüflauf zeigt je Zeile, was entstehen würde, bevor etwas angelegt wird; Spaltennamen deutsch/englisch, beliebige Reihenfolge, unbekannte Spalten werden übergangen; E-Mail-Validierung akzeptiert Umlaute im lokalen Teil (z. B. `m.müller@gmx.de`)
- **Einzugszyklus**: Zeitstrahl der Einzugstermine, Vorabinfo per E-Mail (Standard 14 Tage vorher, eigener Text je Verein oder Beitragsgruppe, auf Wunsch eine Mail je Familie), **Freigabe** (Beträge und Bankdaten werden eingefroren, die **pain.008**-Datei entsteht) und Einreichung als zwei getrennte Schritte; Lauf verwerfen oder nach hinten verschieben, solange nichts eingereicht ist
- **Konten außerhalb des EWR** (etwa Schweiz, Vereinigtes Königreich): das Mandat verlangt die BIC, die Einzugsdatei trägt die bei der Freigabe eingefrorene Anschrift des Zahlers, und fehlende Angaben meldet der Einzug als Störfall
- **Bankabgleich**: Sammelgutschriften, Rücklastschriften (mit Grund in Klartext) und Zahlungseingänge aus dem Kontoauszugs-Import erscheinen als Vorschläge mit Begründung und werden erst nach Ihrem Urteil verbucht
- **Zuwendungsbestätigungen** (optional, für steuerbegünstigte Vereine): amtliche Bestätigungen nach BMF-Muster über Mitgliedsbeiträge und Geldspenden – einzeln oder als Sammelbestätigung je Kalenderjahr, für Mitglieder und externe Spender, mit fortlaufender Nummer, abgelegtem Doppel und Storno mit Grund; Mitglieder laden ihre Bestätigungen unter *Mein Beitrag*
- **Mahnwesen und Aufgaben**: Zahlungsaufforderung, Zahlungserinnerung und Mahnung nach Abstand; Stundung, Erlass und Storno; eine Aufgabenliste für Störfälle statt stiller Fehler
- **Mein Bereich** mit „Beitrag“ (Self-Service für verknüpfte Konten) und **Auslagen** (Mitglieder reichen Belege ein oder rechnen **Reisekosten** ab, Anträge lassen sich als Entwurf speichern, mindestens N Verwalter geben frei und können den Betrag mit Begründung korrigieren, danach offener Posten zur Überweisung, Historie mit Hash-Kette) und **Rechnungen** (freigeschaltete Nextcloud-Nutzer, etwa Projektverantwortliche, reichen Rechnungen zur Zahlung durch den Verein ein), informelle **Beitragsbestätigung** (Druckseite oder PDF), **Datenübersicht** nach Art. 15 DSGVO und Anonymisierung nach Ablauf der Aufbewahrungsfrist

### Rechnungen
- **Rechnungen im Namen des Vereins** (optionaler Reiter *Rechnungen*, in den Einstellungen einzuschalten): Empfänger aus Stammdaten oder Mitgliedern, mehrere Positionen mit Menge, Einheit, Preis, Rabatt und Erlöskonto, Leistungsdatum oder -zeitraum, Hinweis nach § 19 UStG (Kleinunternehmer) oder Steuerbefreiung – mit allen Pflichtangaben nach § 14 Abs. 4 UStG
- **Festschreiben**: fortlaufende, einmalige Nummer (`RE-2026-0042`, Muster einstellbar), danach unveränderlich; PDF/A-3b mit GiroCode, abgelegt als Datei mit Prüfsumme; Korrektur nur per **Stornorechnung**
- **Offener Posten und Zahlungsabgleich**: jede Rechnung ist ein offener Posten mit Referenz; der Kontoauszug-Import bucht Zahlungen mit passender Rechnungsnummer und genauem Betrag selbst, sonst schlägt *Buchungen → Zuzuordnen* die Rechnung vor (Nummer, Betrag und Name, Betrag). Teilzahlungen verteilen sich cent-genau auf die Erlöskonten, Barzahlungen lassen sich direkt buchen; das Rechnungs-PDF hängt automatisch als Beleg an der Zahlungsbuchung (verknüpft, nicht kopiert)
- **Versand per E-Mail** mit PDF im Anhang und anpassbarer Vorlage; Absender, Logo und Fußzeile der Mails sind die des Vereins, Antworten gehen an die E-Mail des Vereins
- **Regelbesteuerung**: Steuersatz je Position (19 %, 7 %, 0 %, steuerfrei), Summen je Satz, Zahlung cent-genau auf Erlös- und Umsatzsteuerkonten
- **E-Rechnung**: ZUGFeRD (EN 16931, Hybrid-PDF) und XRechnung (CII und UBL), Formatvorschlag nach Empfänger, Schemaprüfung vor dem Speichern, Beispielrechnungen in der CI gegen den KoSIT-Validator
- **Schweizer QR-Rechnung**: Vereine in der Schweiz und in Liechtenstein bekommen auf Rechnungen und Mahnungen den Zahlteil mit Empfangsschein und Swiss QR Code (CHF oder EUR, QR-Referenz oder Creditor Reference); der Zahlungsabgleich erkennt beide Referenzen
- **Positionsvorlagen**, **wiederkehrende Rechnungen** (Pläne mit Takt, Entwurf oder automatisches Festschreiben und Versand) und **Mahnwesen** (Erinnerung, 1. und 2. Mahnung als PDF mit GiroCode, manuell oder per Hintergrundjob)
- **RF-Referenz (ISO 11649)** auf der Rechnung und im GiroCode, Zuordnung im Bankabgleich; Rechnungen mit Übersicht und Prüfsummen im Kassenprüfungs-ZIP

### Organisation & Sicherheit
- **Berechtigungsrollen**: Verwalter – Buchhalter – Revisor (nur Lesen); NC-Admins sind immer Verwalter; Rollen für Nutzer und Gruppen
- **Gemeinsamer Datenbestand** (`user_id = '__verein__'`): alle berechtigten Nutzer arbeiten auf denselben Daten
- **Kollaboration**: Änderungen anderer Personen werden per Polling (20 s + bei Fenster-Fokus) erkannt und die Ansicht automatisch aktualisiert; **optimistisches Locking** beim Bearbeiten von Buchungen verhindert stilles Überschreiben (Konfliktmeldung statt Datenverlust)
- Destruktive Aktionen (Alles löschen, xbuc-Reset) nur für Verwalter, jeweils mit Bestätigungsdialog

### Mobile Bedienung
- **Bottom-Navigation mit „+"-Knopf** (neue Buchung) auf Mobilgeräten (≤ 640 px); Desktop-Ansicht bleibt unverändert
- **Karten statt Tabellen**: Journal (nach Monat gruppiert), Bankbuchungen, Saldenliste, Auswertungsgruppen, Kontoauszug sowie Mitgliederliste und SEPA-Einzug als Karten mit Drilldown und Zurück-Leisten
- **Auswahl-Sheet** für Konten/Kategorien: durchsuchbar, mit Zuordnungs-Vorschlag, Gruppe „Zuletzt verwendet" (gerätelokal) und Wisch-nach-unten zum Schließen
- **Schnellerfassung**: großes Betragsfeld, native Datumswahl, Belegfoto per Kamera direkt beim Anlegen

## Architektur

```
vereinsbuchhaltung/
├── appinfo/           info.xml, routes.php
├── lib/
│   ├── AppInfo/       Application.php (DI, Middleware-Registrierung)
│   ├── Controller/    Page, Account, Transaction, Import, Journal, Report,
│   │                  Budget, Permission, Rule, Export, Settings, Attachment,
│   │                  OpenItem, Branding (Logo/Farbe), Help (Handbuch,
│   │                  Prüfleitfaden), Demo (Beispielverein),
│   │                  Sync (Kollaboration), Year (Jahresabschluss), Audit,
│   │                  CostCenter, Member, MemberImport, Mandate, MandateConsent,
│   │                  MandateLegalText, ContributionGroup, Assignment, Claim,
│   │                  DueDateSchedule, DebitBatch, SepaImport,
│   │                  BankReconciliation, Self, Task (Beiträge & SEPA, Rollen
│   │                  siehe Handbuch 14.1)
│   ├── Db/            Entities + QBMapper (accounts, bank_tx, journal, journal_line,
│   │                  costcenters, budgets, budget_snapshots, open_items,
│   │                  permissions, rules, attachments, year_close, audit_log,
│   │                  members, mandates, contribution_groups, assignments,
│   │                  debit_batches, debit_items, returned_debits,
│   │                  dunning_notices, bank_tx_sepa_details, tasks)
│   │                  + TransactionRunner (DB-Transaktionsklammer)
│   ├── Middleware/    PermissionMiddleware (Rechteprüfung, 403/423),
│   │                  RevisionMiddleware (Änderungsstand für das Polling),
│   │                  RequiresRole (Attribut zur Rechteprüfung je Methode)
│   ├── Migration/     Schema-Migrationen (vbh_* Tabellen)
│   ├── BackgroundJob/ ImportWatchFolderJob (stündlicher Blick in den Wachordner),
│   │                  ReceiptIndexJob (Belegindex für Belegvorschläge, alle 10 Min.),
│   │                  MailInboxJob (Rechnungseingang per E-Mail, alle 15 Min.),
│   │                  ContributionDueCycleJob (täglicher Einzugszyklus:
│   │                  Forderungen, Vorabinfo), DunningLadderJob (Mahnstufen),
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
│   │                  (Frequenz-Schlüssel), MemberService, MemberImportService,
│   │                  MandateService (Lebenszyklus), ContributionGroupService,
│   │                  AssignmentService, ClaimService, ClaimGenerationService
│   │                  (Forderungen aus dem Terminplan),
│   │                  ContributionPreNotificationService (Vorabinfo per Mail),
│   │                  DebitBatchService (Freigabe & Einreichung),
│   │                  DunningLadderService (Mahnwesen)
│   ├── Service/Sepa/  MemberCsvParser, PainXmlBuilder (pain.008-XML),
│   │                  SepaCreditor, SepaReference (Referenzen), SepaText,
│   │                  SepaMatchingService/SepaImportConfirmationService
│   │                  (Bankabgleich)
│   └── Service/Statement/
│                      Umsatzquellen: StatementParser (Schnittstelle),
│                      Camt053Parser, Mt940Parser, StatementParserRegistry
│                      (Formaterkennung am Inhalt), RowNormalizer
│                      (kanonische Zeilenform + Dedup-Hash für alle Quellen)
├── src/               Vue 3-Frontend (Composition API via setup(), reactive() als
│   │                  Composable-Singletons statt Vuex/Pinia)
│   ├── App.vue        Shell: Header/Navigation/Jahresauswahl, Tab-Router,
│   │                  Top-Level-Modals, Composable-Bootstrap in mounted()
│   ├── composables/   geteilter Zustand als reactive()-Singletons je Fachbereich
│   │                  (useAuth, useYears, useAccounts, useBalances, useJournal,
│   │                  useOpenItems, usePermissions, useSync, useCostCenters,
│   │                  useRules, useSort, useConfirm, useMembers, useMandates,
│   │                  useAssignments, useContributionGroups, useClaims,
│   │                  useDebitRuns)
│   ├── components/    Tabs (DashboardTab/BookingsTab/AccountsTab/ReportsTab/
│   │                  ContributionsTab), Dialoge (BookingDialog/
│   │                  SplitAssignDialog/AccountDialog/ImportDialog/
│   │                  BudgetSnapshotModal/HelpModal/SetupWizard),
│   │                  Beiträge & SEPA (MembersList/MemberPage/
│   │                  MemberImportDialog/MemberCard/MandatePanel/
│   │                  ContributionGroupsPanel/EinzugPanel), Berichte-Pflege
│   │                  (RulesPanel/CostCenterPanel/SphereAssignPanel),
│   │                  Settings-* (Club/Attachments/StatementWatch/
│   │                  SepaBasics/Permissions/XbucImport/YearClose),
│   │                  Mobil (MobileNav/BookingCard/AccountPickerSheet),
│   │                  SetupChecklist
│   ├── lib/           zustandslose Helfer (format.js, split.js – die Regeln der
│   │                  Splittbuchung, frequency.js – Beitragsfrequenzen,
│   │                  geteilt von App.vue und den Dialogen)
│   ├── styles.css     globale .vbh-* Utility-Styles
│   ├── api.js         API-Client (axios + @nextcloud/router)
│   └── main.js        Einstieg
├── templates/         main.php
├── tests/             Unit-Tests + Beispiel-Dateien
├── deploy/            vbh-deploy.sh (Server-Update aus dem GitHub-Release)
├── img/               app.svg + Screenshots für den App Store
└── .github/workflows/ ci.yml (Lint, Build, PHPUnit, Schemaprüfung bei jedem Push),
                       release.yml (Tag v* → signiertes Paket, GitHub-Release,
                       Meldung an den App Store)
```

### Datenmodell

| Tabelle | Zweck |
|---|---|
| `vbh_accounts` | Kontenrahmen (Nr., Name, Typ, Hierarchie, Eröffnungssaldo, IBAN bei Geldkonten, Auswertungsgruppe, Geldbestand-Kennzeichen) |
| `vbh_bank_tx` | importierte Bankbuchungen inkl. Dedup-Hash und Zuordnungsstatus |
| `vbh_journal` | Buchungssätze (Datum, Beschreibung, Belegnr., Buchungsnr.) |
| `vbh_journal_line` | Soll-/Haben-Zeilen je Buchungssatz (Betrag in Cent) |
| `vbh_dimensions` | Dimensionen der Zuordnung an der Buchungszeile (Kostenstellen, Kostenträger …; Name in Mehrzahl und Einzahl, aktiv, Reihenfolge) |
| `vbh_booking_cc` | Einträge der Dimensionen („Kostenstellen“) an der Buchungszeile (Kürzel, Name, aktiv) – nicht zu verwechseln mit `vbh_costcenters` |
| `vbh_line_alloc` | Verteilung einer Buchungszeile auf Kostenstellen (Zeile, Kostenstelle, Betrag); ohne Einträge verhält sich die App wie ohne die Funktion |
| `vbh_dim_defaults` | Vorgaben je Dimension (Trägerart: Regel, Regelteil, Rechnungsposition, Beitragsgruppe; Träger, Wert) – höchstens ein Wert je Dimension |
| `vbh_acc_req_dims` | Dimensionen, in denen ein Konto eine Zuordnung verlangt („… verpflichtend“) |
| `vbh_cc_budgets` | Budget je Kostenstelle und Geschäftsjahr (Plan Einnahmen, Plan Ausgaben) – unabhängig vom Finanzplan je Konto in `vbh_budgets` |
| `vbh_costcenters` | Auswertungsgruppen (Kürzel, Name); Konten verweisen über `vbh_accounts.cost_center_id` darauf. Tabellen- und Spaltenname stammen aus der Zeit, als die Auswertungsgruppe „Kostenstelle" hieß – sie bleiben, damit bestehende Installationen ohne Migration weiterlaufen |
| `vbh_budgets` | Finanzplan (Konto × Jahr × Betrag in Cent + Notiz) |
| `vbh_budget_snapshots` | eingefrorene Plan-Stände (Jahr, Label, Zeitpunkt) |
| `vbh_budget_snap_items` | Positionen eines Plan-Stands (inkl. eingefrorener Konto-Stammdaten) |
| `vbh_report_templates` | eigene Vorlagen des Gliederungsberichts (Name, Definition als JSON) |
| `vbh_open_items` | offene Posten (Debitor, Betrag, Fälligkeit, Status, optional Konto/Buchung); zugleich die Forderungen des Beitragsmoduls (Mitglied, Art, Zuweisung, Periode, Stundung, Erledigungsvermerk) |
| `vbh_rules` | Auto-Zuordnungsregeln (Feld, Suchtext, Gegenkonto, Priorität) |
| `vbh_attachments` | Belege je Buchungssatz (Dateiname, MIME, Größe; im Wächter-Ordner zusätzlich Nextcloud-Datei-ID und Besitzer) |
| `vbh_receipt_hashes` | Zwischenspeicher der Inhalts-Prüfsummen für die Dubletten-Suche im Wächter-Ordner (Datei-ID, Größe, Änderungszeit, SHA-256) |
| `vbh_receipt_index` | Zwischenspeicher der aus Belegdateien gelesenen Merkmale für die Belegvorschläge (Datei-ID, Größe, Änderungszeit, Quelle, Status, Referenz-Kerne, Beträge, Daten, E-Rechnungs-Angaben) |
| `vbh_permissions` | Berechtigungen (principal_type, principal_id, Rolle) |
| `vbh_periods` | Geschäftsjahre (Bezeichnung, Von/Bis) samt Festschreibung (wann, von wem) |
| `vbh_audit_log` | Änderungsprotokoll (Zeitpunkt, Nutzer, Aktion, Objekt, Details) |
| `vbh_members` | Mitglieder (Person oder Organisation, Kontaktdaten, Mitgliedsnummer, Ein-/Austritt, optionale Verknüpfung mit einem Nextcloud-Konto) |
| `vbh_member_fields` | Zusatzfelder der Mitglieder (Bezeichnung, Typ, Bereich, Auswahlmöglichkeiten, Pflichtfeld, Statistik); die Werte stehen am Mitglied |
| `vbh_member_documents` | Dokumente der Mitglieder (Bezeichnung, Dateiname, Zeitpunkt); die Dateien liegen im App-Datenbereich |
| `vbh_mandates` (+ `vbh_mandate_amendments`, `_events`, `_legal_text_versions`, `_activation_tokens`) | SEPA-Lastschriftmandate mit Lebenszyklus (Entwurf, aktiv, ausgesetzt, erloschen), Änderungen der Bankverbindung, Ereignisverlauf, Rechtstext-Fassungen und Einmal-Links |
| `vbh_contribution_groups`, `vbh_assignments` (+ `vbh_assignment_events`) | Beitragsgruppen und die Zuweisungen der Mitglieder (Monatsbeitrag, Turnus, Zahlungsart, Gültigkeit) |
| `vbh_debit_batches`, `vbh_debit_items` | Lastschriftläufe (freigegeben, eingereicht, verworfen) und ihre bei der Freigabe eingefrorenen Posten – bleiben auch nach einem Verwerfen als Historie bestehen |
| `vbh_returned_debits`, `vbh_dunning_notices` | Rücklastschriften und versandte Mahnstufen |
| `vbh_bank_tx_sepa_details`, `vbh_incoming_pay_rejects` | SEPA-Detailzeilen der importierten Bankumsätze (Bankabgleich) und abgelehnte Zahlungseingangs-Vorschläge |
| `vbh_tasks` | Aufgaben und Hinweise, die aus Ereignissen entstehen |

Beträge werden durchgängig als **Integer in Cent** gespeichert (keine Float-Rundungsfehler).

## Installation

Die App ist im **Nextcloud App Store** veröffentlicht (signiert): in Nextcloud unter *Apps → Deine Apps / Büro* nach „Vereinsbuchhaltung" suchen und installieren. Das ist der empfohlene Weg – Updates kommen dann über den üblichen App-Store-Mechanismus.

Alternativ lässt sich das Tarball eines [GitHub-Releases](https://github.com/AndiMb/nc_vereinsbuchhaltung/releases) nach `<nextcloud>/apps/` entpacken (siehe auch [`deploy/README.md`](deploy/README.md) für die Server-Automatisierung).

**Unterstützt:** Nextcloud 33–35, PHP 8.2–8.5, SQLite/MySQL/PostgreSQL.

## Entwicklung

**Voraussetzungen:** PHP ≥ 8.2, Node ≥ 22 / npm ≥ 10, eine Nextcloud-Instanz (≥ 33).

```bash
# 1. Frontend bauen
npm install
npm run build           # erzeugt js/vereinsbuchhaltung-main.js

# 2. App nach Nextcloud bringen
#    Ordner "vereinsbuchhaltung" nach <nextcloud>/apps/ kopieren oder verlinken,
#    dann in Nextcloud unter "Apps" aktivieren.

# 3. Datenbank-Migration ausführen (nach Updates)
php occ upgrade         # oder: php occ migrations:migrate vereinsbuchhaltung
```

> **Keine lokale Nextcloud?** Schnellster Weg zum Testen:
> ```bash
> docker run -d -p 8080:80 \
>   -v "$PWD":/var/www/html/custom_apps/vereinsbuchhaltung \
>   nextcloud
> ```
> Anschließend `http://localhost:8080` aufrufen, einrichten, App aktivieren.

### CI

`.github/workflows/ci.yml` läuft bei jedem Push und Pull Request: ESLint, Produktions-Build, PHP-Syntaxprüfung auf 8.1 und 8.4, `composer validate`, PHPUnit und die Validierung der `info.xml` gegen das App-Store-Schema.

### Release & Deployment

Ein Git-Tag `v<version>` (muss der `<version>` in `appinfo/info.xml` entsprechen und einen Abschnitt `## [x.y.z]` in der [CHANGELOG.md](CHANGELOG.md) haben) stößt `release.yml` an. Der Workflow baut das Frontend, signiert die App mit dem von Nextcloud ausgestellten Zertifikat (`appinfo/signature.json`), veröffentlicht `vereinsbuchhaltung-<version>.tar.gz` (+ SHA-256) als GitHub-Release und meldet es dem Nextcloud App Store.

Die im App Store gezeigten Screenshots werden per URL aus `img/screenshots/` auf `main` geladen – neue Bilder müssen also **vor** dem Release gepusht sein.

Auf eigenen Servern holt `deploy/vbh-deploy.sh` das neueste Release, prüft die Prüfsumme und führt `occ upgrade` aus. **Vor Releases mit Datenbank-Migration: Datenbank-Backup anlegen** – das Skript-Rollback stellt nur den App-Ordner wieder her, nicht das Schema.

## Erste Schritte

Beim allerersten Start begrüßt ein **Setup-Assistent** mit drei Wegen (xbuc übernehmen / neu anfangen / Beispieldaten). Wer ihn überspringt, arbeitet die folgenden Schritte ab – die **Einrichtungs-Checkliste** auf dem Dashboard zeigt dabei laufend, was noch offen ist.

1. **Berechtigungen** (Nextcloud-Einstellungen → Vereinsbuchhaltung → Berechtigungen; Verwalter ohne Nextcloud-Adminrechte finden die Seite unter *Persönlich*, Administratoren unter *Verwaltung*) → Nutzer oder Gruppen als Buchhalter oder Verwalter eintragen.
2. **Einstellungen → Vereinsbuchhaltung → Datenübernahme → Aus „zero Buchhaltung" importieren** → `.xbuc`-Datei wählen → Vorschau prüfen → Importieren.
   - Mehrere Jahres-Dateien nacheinander importieren: der Merge-Modus (Standard) übernimmt nur fehlende Konten und neue Buchungen.
   - Alternativ: Tab **Konten** → *Standard-Kontenrahmen anlegen* und Konten manuell erstellen.
3. Tab **Buchungen** → *Kontoumsätze importieren* → Kontoauszug der Bank hochladen (CSV-CAMT, CAMT.053 oder MT940). Wer das regelmäßig tut: Einstellungen → Vereinsbuchhaltung → *Kontoauszüge automatisch einlesen* erspart den Upload.
4. Tab **Buchungen → Zuzuordnen** → jede Bankbuchung einem Gegenkonto zuordnen (Vorschläge per Klick übernehmen; Regeln automatisieren wiederkehrende Buchungen).
5. Tab **Übersicht** → Dashboard mit KPI-Kacheln und Monatschart.
6. Tab **Berichte** → Auswertung (inkl. Kassenbericht, Kurzbericht, Beleg-ZIP und Prüfleitfaden), Auswertungsgruppen, Finanzplan (inkl. Plan-Notizen, Plan-Ständen und CSV-Export), Gliederung, Sphären, Rücklagen, Protokoll.
7. Werden Mitgliedsbeiträge per SEPA-Lastschrift eingezogen: Reiter **„Mitglieder"** und **„Beiträge"** (erscheinen nach Einstellungen → Vereinsbuchhaltung → Beiträge & SEPA → Schalter im *Beitragsmodul*, oder automatisch beim ersten Mandat).
8. Nach Kassenprüfung und Entlastung: **Einstellungen → Vereinsbuchhaltung → Geschäftsjahr → Zeiträume** → Zeitraum abschließen (festschreiben).

## Roadmap

- **Umsätze direkt bei der Bank abrufen (FinTS/HBCI)**, statt sie herunterzuladen. Der MT940-Parser dafür steht schon, das Format liefert FinTS zurück. Offen sind vor allem die nicht-technischen Fragen: Produktregistrierung bei der Deutschen Kreditwirtschaft, Speicherung der Bankzugangsdaten und der TAN-Dialog. Ausgeschlossen bleibt der Weg über einen Aggregator – die Kontoumsätze würden dann über die Cloud eines Dritten laufen
- Budget-Ampel („Wie stehen wir zum Plan?") auf dem Dashboard
- Automatischer Zahlungsabgleich für offene Posten (Vorschläge per Zahlungspartner-Abgleich wie bei den Auto-Zuordnungsregeln)

## Lizenz

AGPL-3.0-or-later
