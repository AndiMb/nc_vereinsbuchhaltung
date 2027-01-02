# Handbuch Vereinsbuchhaltung

**Deutsch** · [English](HANDBUCH.en.md)

Ein Praxis-Handbuch für Schatzmeisterinnen und Schatzmeister – von der
Ersteinrichtung bis zum Jahresabschluss. Es beschreibt die App-Version
**0.35.0** und orientiert sich am tatsächlichen Jahresablauf, nicht an
Menüstrukturen: Was muss ich wann tun, und worauf ist dabei zu achten?

---

## Inhaltsverzeichnis

1. [Worum es geht – und ein bisschen Buchführung](#1-worum-es-geht--und-ein-bisschen-buchf%C3%BChrung)
2. [Ersteinrichtung (einmalig)](#2-ersteinrichtung-einmalig)
3. [Daten ins System bringen](#3-daten-ins-system-bringen)
4. [Die laufende Arbeit: buchen und zuordnen](#4-die-laufende-arbeit-buchen-und-zuordnen)
5. [Auswertungen verstehen](#5-auswertungen-verstehen)
6. [Finanzplan (Budget)](#6-finanzplan-budget)
7. [Berichte, Exporte und der Kassenbericht](#7-berichte-exporte-und-der-kassenbericht)
8. [Geschäftsjahr und Festschreibung](#8-gesch%C3%A4ftsjahr-und-festschreibung)
9. [Kassenprüfung vorbereiten und begleiten](#9-kassenpr%C3%BCfung-vorbereiten-und-begleiten)
10. [Mehrere Personen an der Buchhaltung (Kollaboration)](#10-mehrere-personen-an-der-buchhaltung-kollaboration)
11. [Unterwegs: die App auf dem Smartphone](#11-unterwegs-die-app-auf-dem-smartphone)
12. [Wenn etwas schiefgeht – Hilfe und Sicherheit](#12-wenn-etwas-schiefgeht--hilfe-und-sicherheit)
13. [Mitgliedsbeiträge und SEPA-Lastschrift](#13-mitgliedsbeitr%C3%A4ge-und-sepa-lastschrift)
14. [Anhang: Rollen, Kontotypen, Tastenkürzel, Glossar](#14-anhang-rollen-kontotypen-tastenk%C3%BCrzel-glossar)
15. [Rechnungen schreiben (optional)](#15-rechnungen-schreiben-optional)

---

## 1. Worum es geht – und ein bisschen Buchführung

Die Vereinsbuchhaltung ist eine App **in Nextcloud**. Sie ersetzt die
Tabellenkalkulation für die Vereinsfinanzen und führt die Bücher nach den
Regeln der **doppelten Buchführung** – sauber, nachvollziehbar und prüffähig.

**Warum doppelte Buchführung?** Jede Buchung wird auf zwei Konten gebucht,
einmal im *Soll* (links, „wo kommt das Geld hin?") und einmal im *Haben*
(rechts, „wo kommt es her?"). Beispiel *Mitgliedsbeitrag 25 € auf dem
Girokonto*:

| Soll (Aufwand/Aktiv) | Haben (Ertrag/Passiv) | Betrag |
|---|---|---|
| 1200 Bank | 4000 Mitgliedsbeiträge | 25 € |

Dadurch bleibt die Buchhaltung immer in sich stimmig: Die Summe aller
Soll-Buchungen gleicht der Summe aller Haben-Buchungen, und der
Geldkontostand stimmt am Ende mit dem Bankauszug überein. Wer das Prinzip
noch nie bewusst angewandt hat, kann beruhigt sein: **Der Einfach-Modus der
App nimmt Ihnen die Soll-/Haben-Denke ab** – Sie sagen nur noch „Einnahme
Mitgliedsbeitrag auf Girokonto", und die App baut den korrekten Satz.

**Was die App nicht ist:** keine Lohn- oder Anlagenbuchhaltung, keine
Mitgliederverwaltung, kein Steuerprogramm. Sie ist das Herzstück der
Vereinsfinanzen – Konten, Buchungen, Belege, Auswertungen – und das
prüffähig dokumentiert.

---

## 2. Ersteinrichtung (einmalig)

Die Ersteinrichtung macht einmal eine **Verwalterin oder ein Verwalter**.
Ohne diese Rolle ist nur Lesen oder Buchen möglich (siehe Anhang 14.1).

**Wo die Einstellungen stehen.** Die Einstellungen der App liegen nicht in der
App selbst, sondern in den Einstellungen der Nextcloud – und sind nur Verwaltern
zugänglich:

- **Verwalter ohne Nextcloud-Adminrechte:** oben rechts auf das eigene
  Profilbild → *Persönliche Einstellungen* → links unter *Persönlich* der
  Eintrag **Vereinsbuchhaltung**.
- **Nextcloud-Administratoren:** Profilbild → *Verwaltungseinstellungen* →
  links unter *Verwaltung* der Eintrag **Vereinsbuchhaltung**.

Schneller geht es über die Einrichtungs-Checkliste (2.0) und die Hinweise auf
dem Dashboard: Sie springen direkt an die passende Stelle. Dieses Handbuch
schreibt den Weg kurz als *Nextcloud-Einstellungen → Vereinsbuchhaltung →
Abschnitt*.

Ganz oben auf der Seite steht ein Inhaltsverzeichnis (**„Auf dieser Seite"**)
mit Sprunglinks zu allen Abschnitten; das Fragezeichen neben einer
Abschnittsüberschrift öffnet das passende Kapitel dieses Handbuchs. Die
Abschnitte stehen in dieser Reihenfolge:

| Gruppe | Abschnitte (Kapitel) |
|---|---|
| Grundlagen | Verein mit Vereinsname, Vereinswährung, Corporate Design und Angaben des Vereins (2.5, 2.6) · Berechtigungen (2.1) · Belege (2.4) · Kontoauszüge automatisch einlesen (3.3) · Geschäftsjahr (8.1) |
| Listen und Berichte | Darstellung – Beträge in den Buchungslisten neutral oder mit Vorzeichen und Farbe, für alle Nutzer gleich; Hinweise auf neue Versionen (12.0) · Ampel im Gliederungsbericht (7.5) |
| Module | Beiträge & SEPA (13.1) · Zusatzfelder für Mitglieder (13.2) · Mandats-Rechtstext (13.2) · Willkommens-Mail (13.2) · Vorabinfo zum Einzug (13.5) · Zuwendungsbestätigungen (13.12) · Rechnungen (15.1) · Auslagenerstattung (4.6) · Rechnungen einreichen (4.7) · Kostenstellen (5.8) |
| Daten und Sicherung | Datenübernahme aus „zero Buchhaltung" (3.1) · Sicherung und Umzug (12.3) · Zurücksetzen mit *Alle Daten löschen* (12.1) |

**Ausgeschaltete Module** zeigen nur ihren Schalter und einen Hinweis; ihre
übrigen Karten erscheinen erst, wenn das Modul an ist (im Inhaltsverzeichnis
steht dann nicht mehr „ausgeschaltet"). Das betrifft Beiträge & SEPA (samt
Mandats-Rechtstext und Willkommens-Mail), Zuwendungsbestätigungen, Rechnungen
und die Auslagennummern. Gespeicherte Angaben bleiben beim Ausschalten erhalten.
Die **Angaben des Vereins** (Anschrift, Steuernummer, Register, Vorstand)
stehen dagegen immer unter *Verein*: Rechnungen und Zuwendungsbestätigungen
brauchen sie gleichermaßen.

**Speichern.** **Modulschalter wirken sofort** – ein Speichern ist nicht nötig,
eine Meldung oben rechts bestätigt es; scheitert es, springt der Schalter
zurück und der Grund steht in der Karte. **Alle anderen Angaben speichert der
Knopf „Speichern" ihrer Karte**, und zwar nur die Felder dieser Karte: Wer in
zwei Karten etwas ändert, speichert beide einzeln.

### 2.0 Der Start-Assistent und die Checkliste

Beim allerersten Öffnen – solange noch kein einziges Konto existiert –
begrüßt Sie ein kleiner **Assistent** mit drei Wegen:

- **„Ich habe Daten aus ‚zero Buchhaltung'"** → öffnet direkt den
  xbuc-Import (Kapitel 3.1).
- **„Ich fange neu an"** → fragt nach der Vereinsart (allgemein, Chor,
  Orchester / Musikverein, Sportverein) und legt den passenden Kontenrahmen
  an (Kapitel 2.2, Weg B).
- **„Erst mit Beispieldaten ausprobieren"** → legt einen kompletten
  **Beispielverein** an: Konten, Buchungen, Belege, Planwerte. Alles lässt
  sich gefahrlos durchklicken. Solange die Beispieldaten aktiv sind, steht
  oben ein Banner *„Beispieldaten aktiv"* mit dem Knopf **„Zurücksetzen &
  mit echten Daten starten"** – der räumt alles wieder ab (Kapitel 12.1).

Der Assistent erscheint nur einmal je Gerät; „Überspringen" ist jederzeit
möglich. Danach übernimmt die **Einrichtungs-Checkliste** auf dem Dashboard:
Sie listet die noch offenen Schritte (Verein benennen, Kontenrahmen,
Anfangsbestand, Berechtigungen, erste Buchung, Sphären zuordnen), hakt
Erledigtes automatisch ab und springt per Klick an die richtige Stelle. Wer
sie nicht braucht, blendet sie aus.

> **Tipp:** Die Beispieldaten sind der schnellste Weg, die App kennenzulernen –
> gerade vor der Übergabe an eine Nachfolgerin oder einen Nachfolger im
> Schatzmeisteramt.

### 2.1 Berechtigungen vergeben

*Nextcloud-Einstellungen → Vereinsbuchhaltung* (siehe oben) → Abschnitt **Berechtigungen**. Dort werden
Nextcloud-Nutzer oder -Gruppen mit einer Rolle ausgestattet:

- **Verwalter** – darf alles, inkl. Berechtigungen, Geschäftsjahr, Alle-Daten-löschen
  und den Einstellungen des Beitragsmoduls (Kapitel 13.1).
- **Buchhalter** – liest und schreibt Buchungen, Belege, Zuordnungen, sowie
  Mitglieder, SEPA-Mandate und den Beitragseinzug (Kapitel 13.2–13.10).
- **Revisor** – darf nur lesen (für die Kassenprüfung), im Beitragsmodul den
  Einzug mit maskierter IBAN.

Mitglieder, die ihre eigenen Angaben unter „Mein Beitrag" pflegen sollen
(Kapitel 13.11), brauchen **keine** Rolle – für sie zählt die Verknüpfung ihres
Nextcloud-Kontos mit der Mitgliederakte.

> **Hinweis:** Nextcloud-Administratoren sind *immer* Verwalter, unabhängig
> von dieser Liste. In der Regel genügen zwei Verwalter und beliebig viele
> Buchhalter; die Kassenprüfer bekommen die Rolle „Revisor".

### 2.2 Kontenrahmen anlegen

Es gibt zwei Wege:

**Weg A – aus „zero Buchhaltung" importieren (empfohlen, wenn vorhanden):**
*Nextcloud-Einstellungen → Vereinsbuchhaltung → Datenübernahme* → *Aus „zero Buchhaltung" (.xbuc)*. Das übernimmt den
kompletten Kontenbaum inkl. Hierarchie und der bisherigen Buchungen.
Details siehe Kapitel 3.1.

**Weg B – Standard-Kontenrahmen oder manuell:**
Tab **Konten** → Button *Standard-Kontenrahmen anlegen* erzeugt einen
erprobten Rahmen (Bank, Kasse, Mitgliedsbeiträge, Spenden, Versicherungen
…). Einzelne Konten lassen sich anschließend anlegen, umbenennen oder
verschieben (Über-/Unterkonten über das Feld „Übergeordnet").

**Vorlage je Vereinsart:** Wer im Start-Assistenten (Kapitel 2.0) „Ich fange
neu an" wählt, sucht vorher eine Vorlage aus: **Allgemein (schlank)** – das
ist der Standard-Kontenrahmen und vorgewählt –, **Chor**, **Orchester /
Musikverein** oder **Sportverein**. Jede Vorlage enthält den vollständigen
Standard-Kontenrahmen mit denselben Nummern und Namen und fügt nur Konten
hinzu; welche, zeigt der Assistent beim Auswählen. Die Zusatzkonten stehen
in der Kategorie „Einnahmen" bzw. „Ausgaben" und bringen eine Sphäre mit
(I = ideeller Bereich, Z = Zweckbetrieb, W = wirtschaftlicher
Geschäftsbetrieb, Kapitel 5.6):

| Nr. | Chor | Orchester / Musikverein | Sportverein |
|---|---|---|---|
| 4010 | | | Aufnahmegebühren (I) |
| 4020 | | | Abteilungsbeiträge (I) |
| 4310 | Konzerteinnahmen / Eintrittsgelder (Z) | Konzerteinnahmen / Eintrittsgelder (Z) | Eintrittsgelder Sportveranstaltungen (Z) |
| 4320 | Auftrittshonorare (Z) | Auftrittshonorare (Z) | |
| 4330 | | | Start- / Meldegelder (Einnahmen) (Z) |
| 4400 | Bewirtungserlöse (W) | Bewirtungserlöse (W) | Bewirtungserlöse (W) |
| 4410 | | | Werbung / Sponsoring (W) |
| 4500 | | Ausbildungsbeiträge / Unterricht (Z) | |
| 5020 | | | Platz- / Hallenkosten (I) |
| 5030 | | | Pflege der Sportanlage (I) |
| 5110 | Verbandsbeiträge (I) | Verbandsbeiträge (I) | Verbandsabgaben (I) |
| 5210 | Chorfahrten / Reisekosten (I) | Konzertreisen / Fahrtkosten (I) | Fahrtkosten Wettkämpfe (Z) |
| 5220 | | | Start- / Meldegelder (Ausgaben) (Z) |
| 5500 | Chorleitung / Honorare (I) | Dirigent / Honorare (I) | Übungsleiter / Trainer (I) |
| 5510 | Stimmbildung / Fortbildung (I) | Ausbilder / Jugendausbildung (Z) | Aus- und Fortbildung / Lizenzen (I) |
| 5520 | | | Schiedsrichter (Z) |
| 5600 | Noten / Notenmaterial (I) | Noten / Notenmaterial (I) | Sportgeräte / Material (I) |
| 5610 | GEMA / Lizenzen (Z) | GEMA / Lizenzen (Z) | Sportkleidung / Trikots (I) |
| 5620 | | Instrumente: Anschaffung (I) | |
| 5630 | | Instrumente: Reparatur und Pflege (I) | |
| 5700 | Chorkleidung (I) | Uniformen / Trachten (I) | |
| 5800 | Wareneinkauf Bewirtung (W) | Wareneinkauf Bewirtung (W) | Wareneinkauf Bewirtung (W) |

Die Vorlage gibt es **nur bei der allerersten Einrichtung**, solange noch
kein Konto existiert; ein bestehender Kontenrahmen bleibt unberührt. Danach
sind alle Konten gewöhnliche Konten: umbenennen, ergänzen, stilllegen (Schalter
„Konto aktiv") oder – solange nichts darauf gebucht ist – löschen. Die
Kontonamen werden wie alle Kontonamen so gespeichert, wie sie angelegt wurden,
und nicht übersetzt.

> **Sphären sind Vorschläge, keine Steuerberatung:** Die vorbelegten Sphären
> sind für die meisten Vereine dieser Art sinnvoll, aber nicht für jeden
> richtig – ob etwa Konzerteinnahmen zum Zweckbetrieb oder zum
> wirtschaftlichen Geschäftsbetrieb gehören, hängt von der Satzung und den
> Umständen ab. Im Sportverein stehen die Konten des Übungsbetriebs der
> Mitglieder (Sportstätte, Übungsleiter, Geräte, Kleidung) wie die
> Mitgliedsbeiträge im ideellen Bereich, die Wettkampfkonten (Fahrten,
> Start- und Meldegelder, Schiedsrichter) im Zweckbetrieb. Prüfen Sie die
> Zuordnung mit Ihrer Steuerberatung und ändern Sie sie bei Bedarf im
> Konto-Dialog (Kapitel 5.6).

Jedes Konto hat:
- eine **Nummer** (frei, z. B. 1200),
- einen **Namen**,
- optional einen **Kurznamen**: Er steht in den Auswahllisten und im Journal
  statt des Namens – praktisch bei langen Bezeichnungen; die Suche findet
  weiter beide. Der Kopf des Kontos und die Berichte zeigen den vollen Namen,
  im Kontenbaum erscheint er beim Darüberfahren,
- optional eine **Beschreibung** (Markdown: **fett**, *kursiv*, Listen,
  Links): Sie steht im Konto über den Buchungen und erklärt z. B. neuen
  Kassenwarten, wofür das Konto da ist,
- einen **Typ** (Einnahmen, Ausgaben, Anlage/Umlauf, Verbindlichkeit,
  Eigenkapital),
- ggf. das Flag **Bankkonto** (für Geldkonten – nur diese kumulieren über
  die Geschäftsjahresgrenze),
- bei Geldkonten optional die **IBAN**. Rechnungen nennen sie als
  Bankverbindung (15.1). Für den Kontoauszug-Import braucht sie nur, wer
  mehrere Konten führt: Dann entscheidet sie darüber, auf welchem
  Geldkonto ein importierter Umsatz gebucht wird. Das klappt auch mit
  Auszügen, die statt der IBAN nur die Kontonummer oder „BLZ/Kontonummer"
  nennen (MT940, manche CSV) – beides steckt in der IBAN. Steht an einem
  Geldkonto eine IBAN und passt ein Umsatz zu keinem oder zu mehreren
  Geldkonten, lehnt die App die Zuordnung mit einer Erklärung ab, statt zu
  raten; die Import-Vorschau weist vorab darauf hin. Steht noch an keinem
  Geldkonto eine IBAN, fragt der Import nach dem Konto und trägt die IBAN
  selbst ein (Kapitel 3.2). Ohne jede IBAN landet alles auf dem ersten
  Geldkonto, das keine Kasse ist. Leerzeichen spielen keine Rolle, die App speichert sie einheitlich.
  Wird das Bankkonto-Kennzeichen wieder entfernt, verschwindet auch die IBAN,
- bei Geldkonten das Kennzeichen **„Zählt in den Geldbestand oben in der
  Kopfzeile"** (Vorgabe: an). Es steuert allein die eine Zahl über der
  Oberfläche – Kassenbericht, Vermögensübersicht und Saldenliste rechnen
  unverändert mit allen Geldkonten. Abwählen lohnt sich z. B. bei einem
  Festgeldkonto, das nicht zum Tagesgeschäft gehört,
- einen **Eröffnungssaldo** (Anfangsbestand, z. B. der Kontostand zum
  01.01.).

> **Konten löschen:** Nur solange auf ihnen **nichts gebucht** ist und sie
> keine Unterkonten haben. Sonst lehnt die App das Löschen mit einer
> Erklärung ab – sonst verschwänden die gebuchten Beträge aus Saldenliste
> und Kassenbericht, ohne dass es jemandem auffiele.
>
> **Konten stilllegen statt löschen:** Für genau diesen Fall gibt es im
> Konto-Dialog den Schalter **„Konto aktiv"**. Ein Konto, das Sie ausschalten,
> verschwindet aus allen Auswahllisten (Buchen, Zuordnen, Umbuchen) – die
> gebuchten Beträge, alle Berichte und die Historie bleiben unverändert. Im
> Kontenbaum steht es weiterhin, kursiv und mit dem Vermerk *inaktiv*, und
> lässt sich jederzeit wieder einschalten. So räumen Sie Konten aus dem Weg,
> die Sie nicht mehr brauchen, aber auch nicht löschen dürfen.

### 2.3 Eröffnungssalden eintragen

Wer nicht frisch bei 0 € beginnt, trägt die Anfangsbestände der Geldkonten
(Giro, Tagesgeld, Kasse) als Eröffnungssaldo ein – Tab *Konten* → Konto
anklicken → *Eröffnungssaldo*. Die App erzeugt daraus automatisch die
Eröffnungsbuchung gegen das Eigenkapitalkonto. Damit stimmt der Bestand
vom ersten Tag an.

> **Achtung:** Der Eröffnungssaldo wirkt sich auf den Bestand aus. Wer
> später von einer echten Buchhaltungsdatei (xbuc) importiert, sollte die
> Salden *nicht* doppelt anlegen – der Import bringt sie mit.

### 2.4 Belegablage einrichten (Verwalter)

*Nextcloud-Einstellungen → Vereinsbuchhaltung → Belege* → *Art der Ablage*. Drei Möglichkeiten:

- **intern (AppData):** nur über die App sichtbar.
- **Nextcloud-Ordner, von der App verwaltet:** die App legt je Buchung
  einen Unterordner unter dem gewählten Pfad an (z. B.
  „Vereinsbuchhaltung/Belege/<BuchungsID>/"). Die Belege sind so auch in
  Nextcloud durchsuchbar.
- **Wächter-Ordner (Archiv in der Dateien-App):** ein Ordner, den ihr
  selbst in der Dateien-App anlegt und pflegt – mit beliebigen
  Unterordnern, etwa je Jahr oder Lieferant. Alle Beleg-Dateien darin
  (PDF, JPG, PNG, GIF, WebP) stehen beim Buchen zur Auswahl, und die
  Übersicht meldet, welche noch keiner Buchung zugewiesen sind. Die App
  merkt sich die Nextcloud-Datei-ID: Umbenennen und Verschieben innerhalb
  des Ordners sind unschädlich. Belege, die ihr in der App hochladet oder
  fotografiert, legt sie unter `<Ordner>/<Jahr>/` ab. Gelöscht wird dort
  nie etwas – „Beleg löschen" löst nur die Verknüpfung.

**Ein Ordner genügt:** Als Wächter-Ordner reicht ein einziger übergeordneter
Ordner. Seine Unterordner werden mitdurchsucht, auch verschachtelt – etwa
`Belege/Kreditoren`, `Belege/Debitoren`, `Belege/Spenden` oder
`Belege/Rechnung_Gagen`, oder je ein Ordner pro Jahr und Monat darunter.
Ordner und Dateien, deren Name mit einem Punkt beginnt, werden übersprungen.
Die Grenze von 5000 Dateien gilt für den ganzen Baum, nicht je Ordner.
Dateien dürfen innerhalb des Wächter-Ordners frei verschoben und umbenannt
werden; wer sie aus dem Wächter-Ordner hinausschiebt, dessen Belege gelten
als fehlend.

Einen Ordner im Home eines anderen Nutzers wählen oder ändern dürfen nur
Nextcloud-Administratoren, das gilt auch für den Wachordner aus Abschnitt 3.3
und für die Ordner der Mandats-Nachweise, der Rechnungen und der SEPA-XML-
Dateien, die im Home des Belegablage-Nutzers liegen.
Verwalter ohne diese Rechte wählen ihr eigenes Home, ein bereits eingerichteter
fremder Ordner bleibt gültig.

Der Wächter-Ordner muss vorher existieren und darf sich nicht mit dem
Wachordner für Kontoauszüge (Abschnitt 3.3) überschneiden. Sobald ein
Nutzer gewählt ist, öffnet „Ordner wählen…" den Ordnerbaum seines Homes;
Ordner anklicken und „Übernehmen" – im Wächter-Modus lässt sich der Pfad
nicht von Hand eintippen. Beim Umschalten
trägt die App für Belege, die sie bisher selbst im Nutzerordner abgelegt
hat, die Datei-ID nach – der bisherige Belegordner kann also direkt zum
Wächter-Ordner werden. Wählt ihr einen anderen Ordner, gelten die alten
Belege als fehlend, bis ihr sie hineinschiebt. Belege aus der internen
Ablage bleiben, wo sie sind, und bleiben lesbar.

**Rechnungseingang per E-Mail:** Mit eingerichtetem Wächter-Ordner holt die
App Rechnungen auch selbst aus einem Postfach ab. Einrichten unter
*Nextcloud-Einstellungen → Vereinsbuchhaltung → Belege* → Karte
*Rechnungseingang per E-Mail*: einschalten, IMAP-Server, Benutzername und
Passwort eintragen, „Verbindung prüfen und speichern". Gespeichert wird nur,
wenn die Anmeldung gelingt.

- **Ein eigenes Postfach** nur für Rechnungen ist am besten, etwa
  `rechnungen@verein.de`. Abgeholt wird, was nach dem Einschalten eintrifft;
  ältere Nachrichten bleiben, wo sie sind. Schaltet ihr den Abruf aus und
  später mit demselben Zugang wieder ein, holt er das Versäumte nach. Bei
  einem anderen Server, Benutzernamen oder Ordner beginnt er neu: Was in der
  Zwischenzeit kam, seht ihr bitte selbst durch. Nummeriert der Anbieter das
  Postfach neu, etwa bei einem Umzug, bekommt ihr dazu eine Nachricht.
- **Was passiert:** Alle 15 Minuten legt die App angehängte PDFs und Bilder
  bis 20 MB in den Wächter-Ordner, Unterordner `E-Mail-Eingang/<Jahr>/`. Im
  Eingangskorb legt ihr daraus eine Buchung an oder ordnet den Beleg einer
  vorhandenen zu, wie bei jeder anderen Datei (Abschnitt 4.3). „Jetzt abrufen"
  wartet nicht auf den nächsten Lauf. Das Postfach liest die App nur:
  Nachrichten bleiben dort, auch als ungelesen.
- **Tagesgrenze:** An einem Tag holt die App höchstens rund 200 Belege oder
  500 MB ab. Der Rest bleibt im Postfach und folgt ab dem nächsten Tag; ihr
  bekommt dazu eine Nachricht. So kann niemand Speicher und Eingangskorb mit
  massenhaft E-Mails füllen. Was ihr nicht wollt, löscht ihr im Postfach, dann
  holt die App es nicht mehr ab.
- **Benachrichtigung:** Buchhalter und Verwalter bekommen eine Nachricht mit
  Dateinamen und Absender, ohne Anhang. Ob als Push-Nachricht oder E-Mail,
  stellt jede Person selbst ein: *Persönliche Einstellungen →
  Benachrichtigungen → Vereinsbuchhaltung*. Dafür muss die Nextcloud-App
  „Aktivitäten" aktiv sein. Nextcloud-Administratoren ohne Rolle in der App
  werden nur benachrichtigt, wenn es sonst niemanden gibt. Schlägt der Abruf
  länger als sechs Stunden fehl, erfahren es die Verwalter.
- **Was nicht übernommen wird:** Andere Dateitypen, etwa ZIP, Word oder eine
  XRechnung als reine XML-Datei. Die Nachricht nennt solche Anhänge, damit
  ihr sie im Postfach anseht. Rechnungen, die nur als Text oder Link in der
  Mail stehen, und Bilder in der Signatur übergeht die App ohne Meldung.
- **Nur bestimmte Absender:** Auf Wunsch zählen nur eingetragene Adressen oder
  Domains. Das hält Werbung fern, ist aber kein Schutz vor Betrug:
  Absenderangaben lassen sich fälschen. Prüft bei jeder Rechnung, ob es die
  Leistung gab und ob die IBAN stimmt.
- **Schadsoftware:** Was eine Datei ist, entscheidet die App am Inhalt, nicht
  am Namen; Programme kommen so nicht in den Ordner. Auch ein PDF kann aber
  schädlich sein. Ist in der Nextcloud ein Virenscanner eingerichtet (App
  „Antivirus for files"), prüft er jeden Anhang beim Speichern, und
  abgelehnte Dateien werden gemeldet. Ohne Virenscanner gilt dieselbe
  Vorsicht wie im Mailprogramm.
- **Anbieter:** Die Verbindung ist immer verschlüsselt. Google und einige
  andere verlangen ein App-Passwort. Microsoft 365 lässt für IMAP keine
  Anmeldung mit Passwort mehr zu und funktioniert deshalb nicht; dort hilft
  eine Weiterleitung an ein anderes Postfach. Ein Mailserver im internen Netz
  muss von der Nextcloud-Administration erlaubt sein
  (`allow_local_remote_servers`).
- **Zugangsdaten:** Das Passwort liegt verschlüsselt in der Datenbank, wird
  nie wieder angezeigt und steht nicht in der Sicherung (Kapitel 12). Wer
  Server oder Benutzername ändert, gibt es neu ein.

### 2.5 Verein benennen (Verwalter)

*Nextcloud-Einstellungen → Vereinsbuchhaltung → Verein* → Karte *Vereinsname*: Namen eintragen und speichern. Er erscheint im Kopf des
Kassenberichts (Kapitel 7). Kleine Sache, großer Effekt auf der
Mitgliederversammlung.

Auch die E-Mails der App (Rechnungen, Mahnungen, Vorabankündigungen,
Willkommens-Mails, Mandatsbestätigungen) tragen dann den Vereinsnamen als
Absender und in der Fußzeile statt des Namens der Nextcloud. Die
Absenderadresse bleibt die aus den Mail-Einstellungen der Nextcloud. Steht
in der Karte *Angaben des Vereins* eine E-Mail des Vereins, gehen
Antworten an diese Adresse.

**Angaben des Vereins.** Ebenfalls unter *Verein* steht die Karte *Angaben
des Vereins*: Anschrift, Steuernummer bzw. USt-IdNr., Vereinsregister,
Vorstand, Telefon, E-Mail und ein optionaler Hinweis auf die
Gemeinnützigkeit. Rechnungen (Kapitel 15.1) und Zuwendungsbestätigungen
(13.12) nehmen Name, Anschrift und Steuernummer von hier; deshalb ist die
Karte immer sichtbar, auch wenn das Rechnungsmodul aus ist.

**Vereinswährung.** Auf derselben Seite steht die Karte *Vereinswährung*.
Ab Werk rechnet die App in Euro. Zur Wahl stehen außerdem Schweizer Franken
(CHF), Britisches Pfund (GBP), Dänische, Schwedische und Norwegische Krone
(DKK, SEK, NOK), Złoty (PLN) und Tschechische Krone (CZK). Die Währung
bestimmt das Zeichen hinter jedem Betrag – in der Oberfläche, in Berichten,
Exporten, Rechnungen und E-Mails. Das Zahlenformat bleibt deutsch
(`1.234,50 CHF`). Umgerechnet wird nichts: Alle Beträge eines Vereins stehen
in einer Währung. Gesetzliche Grenzen wie die Freigrenze von 45.000 € oder
die Kleinunternehmergrenzen nach § 19 UStG nennt die App weiter in Euro.

SEPA-Lastschrift und GiroCode gibt es nur in Euro. In jeder anderen Währung
blendet die App Mandate, den Lastschriftlauf und die SEPA-Einstellungen aus;
Rechnungen, Zahlungsaufforderungen und Auslagenüberweisungen kommen ohne
GiroCode. Vereine in der Schweiz und in Liechtenstein bekommen auf Rechnungen
stattdessen den Zahlteil der QR-Rechnung (Kapitel 15.14). Weg vom Euro lässt sich nur umstellen, wenn kein Mandat mehr gilt
(alle erloschen), kein freigegebener Sammeleinzug auf die Einreichung
wartet und keine Beitragszuweisung mehr per Lastschrift läuft – solche
Zuweisungen vorher auf Überweisung umstellen. Nach dem Speichern lädt die Seite neu.

### 2.6 Corporate Design (optional)

*Nextcloud-Einstellungen → Vereinsbuchhaltung → Verein* → Karte *Corporate Design*: ein **Vereinslogo**
(PNG, JPG oder WebP) hochladen und eine **Akzentfarbe** wählen. Beides erscheint
automatisch im **Kurzbericht für Vorstandssitzungen** (Kapitel 7.3) – der
Kassenbericht selbst bleibt bewusst schlicht/neutral. Das Logo steht außerdem
auf den Rechnungen und im Kopf der E-Mails der App, dort anstelle des Logos
der Nextcloud. Ganz optional: ohne Logo funktioniert der Kurzbericht genauso
gut, nur ohne Wiedererkennung.

### 2.7 Geschäftsjahr festlegen (nur, wenn es kein Kalenderjahr ist)

Ab Werk rechnet die App im **Kalenderjahr** (1. Januar bis 31. Dezember).
Wer das so hält, kann diesen Punkt überspringen – es ist nichts
einzustellen.

Läuft Ihr Geschäftsjahr anders – von Oktober bis September, im Schuljahr
von August bis Juli, oder semesterweise –, dann stellen Sie das **einmal zu
Beginn** ein: *Nextcloud-Einstellungen → Vereinsbuchhaltung → Geschäftsjahr* (nur Verwalter). Wie das geht und
was dabei mit vorhandenen Buchungen passiert, steht in **Kapitel 8.1**.

> **Am besten zuerst:** Die Umstellung ordnet jede vorhandene Buchung dem
> passenden Zeitraum zu und vergibt die Buchungsnummern neu. Das ist
> gewollt und unproblematisch – aber je weniger schon gebucht ist, desto
> weniger gibt es zu prüfen. Sobald ein Zeitraum festgeschrieben ist, geht
> die Umstellung gar nicht mehr (Kapitel 8.1).

---

## 3. Daten ins System bringen

### 3.1 xbuc-Import aus „zero Buchhaltung"

Wer bisher mit *zero Buchhaltung* gearbeitet hat, kann Konten und Buchungen
komplett übernehmen: *Nextcloud-Einstellungen → Vereinsbuchhaltung → Datenübernahme* → *Aus „zero Buchhaltung" (.xbuc)* →
Datei wählen.

- **Merge-Modus (Standard):** Nur fehlende Konten werden angelegt,
  bereits vorhandene Buchungen werden per Fingerprint erkannt und
  übersprungen. So lassen sich mehrere Jahres-Dateien **nacheinander**
  importieren, ohne Duplikate zu erzeugen.
- **Geschäftsjahr:** Die App liest den Datumsbereich der Datei und sucht
  den Zeitraum, in den er fällt (Kapitel 8.1). Passt keiner oder soll es
  ein anderer sein, wählen Sie ihn aus der Liste Ihrer Zeiträume. Buchungen
  außerhalb dieses Zeitraums werden gemeldet und können auf seinen ersten
  bzw. letzten Tag datiert werden – bei einem Geschäftsjahr Oktober bis
  September also auf den 01.10. bzw. den 30.09., nicht auf 01.01./31.12.
- **Anfangsbestände** beim Mehrjahres-Import: werden erkannt und
  übersprungen, wenn sie schon durch Vorjahresbuchungen abgedeckt sind –
  bei Abweichungen warnt die App.
- **Reset-Modus** („Vorher alle Daten löschen", nur Verwalter): ersetzt
  alle Daten komplett. **Vorsicht:** unwiderruflich (siehe 12.1).

> **Wichtig:** Der Merge-Import blockiert, wenn ein betroffener Zeitraum
> bereits **abgeschlossen** ist (Kapitel 8). Ein abgeschlossener Zeitraum
> ist festgeschrieben und darf nicht mehr verändert werden – auch nicht per
> Import.

**Umlaute und Sonderzeichen:** zero Buchhaltung schreibt sie teils als Code
(`M&#252;ller`, `M#252;ller`, auch mehrfach kodiert). Der Import übersetzt
jede dieser Formen zurück. Texte, die ältere Versionen der App mit solchen
Codes gespeichert haben, hat das Update auf 0.41.2 einmalig repariert; die
Änderungen stehen unter *Berichte* → *Protokoll* als „Sonderzeichen
repariert", mit altem und neuem Text. Das gilt auch für abgeschlossene
Zeiträume – geändert wurde nur die Schreibweise.

### 3.2 Kontoauszüge importieren (Bankumsätze)

Für die laufenden Umsätze: Tab **Buchungen** → *Umsätze importieren* →
Datei der Bank hierher ziehen oder wählen.

**Welches Format?** Die App erkennt vier und bestimmt das Format am Inhalt –
die Dateiendung ist ihr egal:

| Format | Im Onlinebanking meist so benannt | Empfehlung |
|---|---|---|
| **CSV-CAMT** | „CSV-CAMT-Format", „Umsätze als CSV" | funktioniert, aber jede Bank baut die Spalten anders |
| **CAMT.053** (XML) | „CAMT", „ISO 20022", „XML" | **beste Wahl**, wenn angeboten |
| **CAMT.052** (XML) | „CAMT.052", „Umsatzreport", „Tagesreport" | gut, wenn es kein CAMT.053 gibt |
| **MT940** | „MT940", „SWIFT", Datei endet oft auf `.sta` | ebenfalls gut |

**ZIP-Archive:** Liefert die Bank ihre Auszüge gebündelt als ZIP, etwa eine
CAMT-Datei je Tag, nehmt einfach das ZIP: Die App liest jede Datei darin.
Alle Dateien im Archiv müssen dasselbe Format haben; Tage ohne Umsatz und
macOS-Beigaben (`__MACOSX`, `.DS_Store`) stören nicht. Grenzen: höchstens
400 Dateien und entpackt höchstens 20 MB. Das gilt auch für den Wachordner
(Abschnitt 3.3).

CAMT.052 ist in den Buchungen gleich aufgebaut wie CAMT.053. Untertägige
Reports enthalten oft noch vorgemerkte Umsätze; die übernimmt die App wie
bei CAMT.053 erst, wenn ein späterer Report sie als gebucht meldet. Doppelt
gemeldete Buchungen erkennt die Dublettenprüfung.

Warum CAMT.053 die beste Wahl ist: dort sind Vorzeichen, Datum und
Zahlungsbeteiligte eindeutig ausgezeichnet. Bei der CSV muss die App die
Spalten anhand ihrer Überschriften erraten – das klappt bei den gängigen
Instituten, aber eben nicht mit Sicherheit.

> **Mehrere Bankkonten?** Dann kommt es zusätzlich darauf an, dass der Auszug
> das eigene Konto nennt und an jedem Geldkonto die **IBAN** steht – daran
> erkennt die App, auf welchem Geldkonto zu buchen ist (Kapitel 2.2).
> CAMT.053 führt die IBAN immer, MT940 häufig nur „BLZ/Kontonummer", die CSV
> je nach Institut; Kontonummer und BLZ gleicht die App mit der IBAN am
> Geldkonto ab. Ein Auszug ganz ohne Kontoangabe landet auf dem ersten
> Geldkonto, das keine Kasse ist – im Zweifel CAMT.053 nehmen.
>
> **Beim ersten Import fragt die App selbst:** Gibt es mehrere Geldkonten,
> aber noch keine IBAN, erscheint in der Vorschau *„Zu welchem Geldkonto
> gehört der Auszug?"*. Die App trägt die IBAN aus der Datei am gewählten
> Konto ein, danach fragt sie nicht mehr.

- **Dublettenprüfung:** bereits importierte Buchungen werden automatisch
  erkannt – auch gegen zuvor per xbuc importierte und **auch über
  Formatgrenzen hinweg**. Man kann dieselbe Datei also gefahrlos erneut laden,
  und ebenso denselben Auszug einmal als CSV und einmal als CAMT.
- **Vorgemerkte Umsätze** (in CAMT als „PDNG", in der CSV an „Umsatz
  vorgemerkt" in der Spalte *Info* erkennbar) werden übersprungen. Sie ändern
  sich beim endgültigen Buchen oft noch – sie jetzt zu übernehmen hieße, sie
  später ein zweites Mal zu bekommen.
- **0-€-Buchungen** (z. B. ABSCHLUSS) und bank-interne Buchungen werden
  sinnvoll behandelt (übersprungen bzw. buchbar gelassen).
- **Sammelbuchungen** (eine Lastschrifteinreichung mit vielen Einzelposten)
  bleiben *eine* Buchung – so, wie die Bank sie auch gebucht hat. Im
  Verwendungszweck steht ein Hinweis auf die Zahl der Posten.
- **SEPA-Bezug (Beitragsmodul):** Wer das Beitragsmodul nutzt, bekommt eine
  Zusatzauswertung. Die App liest aus dem Auszug End-to-End-ID, Mandatsreferenz
  und Rückgabegrund (bei CAMT.053 am genauesten) und legt für Einzugsgutschriften,
  Rücklastschriften und passende Zahlungseingänge Vorschläge im Segment
  *Bankabgleich* ab (Kapitel 13.10). Die Umsätze selbst bleiben unter *Zuzuordnen*;
  verbucht wird erst nach Ihrem Urteil.
- Nach dem Import erscheint eine Vorschau mit *neu* / *Dubletten* / *gesamt*.

#### PayPal-Umsätze importieren

Auch der Aktivitätsdownload von PayPal lässt sich im normalen Import laden
(*Umsätze importieren*); die App erkennt ihn am Inhalt, ebenso der
Wachordner (Kapitel 3.3). So kommt das PayPal-Konto als eigenes Geldkonto
in die Buchhaltung.

1. **Export bei PayPal:** *Aktivitäten* → *Berichte* → *Aktivitätsdownload*.
   Bei privaten Konten geht es auch über *Kontoauszüge* → *Aktivitäten
   herunterladen*. Wählen Sie das Format **CSV** mit „Alle Transaktionen"
   und den gewünschten Zeitraum. Erkannt wird der deutschsprachige
   Aktivitätsdownload.
2. **Geldkonto anlegen:** Im Tab **Konten** ein Geldkonto für PayPal
   anlegen und im Feld **PayPal-Adresse (optional)** die E-Mail-Adresse des
   PayPal-Kontos eintragen, etwa `kasse@example.org`. Das Feld erscheint
   nur bei Bankkonten; mehrere Adressen trennen Sie durch Kommas. Der Import
   ordnet die Zeilen über diese Adresse zu. Fehlt eine passende Adresse,
   nennt die Vorschau die Adresse aus der Datei und bittet Sie, sie
   einzutragen. PayPal-Umsätze landen nie auf dem Girokonto.
3. **Datei laden** wie jeden Kontoauszug und die Vorschau prüfen.

**Welche Zeilen übernommen werden:**

- Jede Zeile mit der *Auswirkung auf Guthaben* **Soll** oder **Haben** in
  der Vereinswährung. Das schließt noch *ausstehende* Zeilen ein, damit das
  PayPal-Guthaben in der App mit dem Guthaben bei PayPal übereinstimmt.
- Hinweiszeilen („Memo") und Zeilen in Fremdwährung werden übersprungen; die
  Vorschau zeigt, wie viele („{n} übersprungen"). Bei einer
  Währungsumrechnung trägt die Zeile in Vereinswährung den Betrag.

**Gebühren:** Eine Gebühr wird zu einer eigenen Bankbuchung mit dem
Gegenüber „PayPal" und dem Verwendungszweck „PayPal-Gebühr zu
<Transaktionscode>". Die Hauptbuchung steht mit dem Bruttobetrag.

Alle Gebühren lassen sich mit *einer* Auto-Zuordnungsregel buchen (Kapitel
4.1): Sie passt auf den Verwendungszweck „PayPal-Gebühr" und zeigt auf ein
Konto für Bankgebühren, etwa „Nebenkosten des Geldverkehrs".

Der Gebührentext folgt der Sprache beim Import; der Wachordner nutzt die
Standardsprache der Instanz. Bei gemischten Sprachen legen Sie die Regel je
Sprache an oder nehmen stattdessen den Zahlungspartner: Regelfeld *Zahlungspartner*,
Wert „PayPal". Diese Regel trifft unabhängig von der Sprache, passt aber
auch auf jeden anderen Umsatz, dessen Zahlungspartner „PayPal" enthält, was
selten vorkommt. Als Standard empfiehlt sich die Regel auf den
Verwendungszweck.

**Verwendungszweck der Hauptbuchung:** Betreff, Hinweis und
Artikelbezeichnung (alle nicht leeren, durch „ / " verbunden), gefolgt von „· PayPal <Transaktionscode>". Ist der Name
leer (etwa bei „Bankgutschrift auf PayPal-Konto"), steht stattdessen der
Name der zugehörigen Transaktion.

**Dubletten:** Die App erkennt Umsätze am PayPal-Transaktionscode. Sich
überschneidende oder wiederholte Exporte und der Wechsel einer Zeile von
*Ausstehend* auf *Abgeschlossen* erzeugen keine Dubletten.

**Abgelehnte Abbuchungen:** PayPal führt eine abgelehnte Abbuchung und ihre
Rückbuchung unter demselben Transaktionscode. Die App übernimmt beide; sie
heben sich auf. Ordnen Sie beide demselben Konto zu.

**Aufladung vom Bankkonto:** Die „Bankgutschrift auf PayPal-Konto" steht
auch im Auszug des Girokontos. Das ist eine Umbuchung zwischen zwei eigenen
Geldkonten und wird wie jede andere Umbuchung behandelt (Regel oder
manuelle Zuordnung, Kapitel 4.1).

**Umstieg von einem eigenen Umwandlungsskript:** Was früher per Skript
importiert wurde, erkennt die App nicht als Dublette. Exportieren Sie die
erste PayPal-Datei deshalb ab dem Tag nach dem letzten Skript-Import.
Steht in der Spalte für das eigene Konto einer Bank-CSV eine Bezeichnung, die
mit „PayPal" beginnt (etwa ein Konto-Spitzname), behandelt die App sie als
PayPal-Konto. Benennen Sie den Spitznamen dann um oder tragen Sie im Export
die IBAN-Spalte ein.

**Ausstehende Zahlungen, die später scheitern:** Legt PayPal dafür keine
Gegenzeile an, bleibt die Buchung in der App stehen. Die Kontoabstimmung
(Kapitel 5.9) zeigt die Differenz.

### 3.3 Kontoauszüge automatisch einlesen (Wachordner)

Wer jeden Monat dasselbe tut, kann sich den Upload sparen:
*Nextcloud-Einstellungen → Vereinsbuchhaltung → Kontoauszüge automatisch einlesen* (nur
Verwalter). Nach dem Einschalten werden ein
Nextcloud-Nutzer und ein Ordner in dessen Dateien eingetragen, zum Beispiel
`Vereinsbuchhaltung/Kontoauszüge`. „Ordner wählen…" neben dem Pfadfeld
öffnet den Ordnerbaum des Nutzer-Homes; Ordner anklicken und „Übernehmen".
Das Home eines anderen Nutzers dürfen nur Nextcloud-Administratoren wählen.

Ab dann genügt es, den im Onlinebanking heruntergeladenen Auszug in diesen
Ordner zu legen – auch vom Handy oder direkt aus der Nextcloud-App heraus.
Stündlich sieht die App nach und liest neue Dateien ein. Anschließend
wandert die Datei nach `verarbeitet/`; ließ sie sich nicht lesen, nach
`fehler/`, mit einer Textdatei daneben, die den Grund nennt. **Gelöscht wird
nichts.** PDFs und Bilder bleiben unangetastet liegen: sie sind Belege, keine
Kontoauszüge. Der Wachordner darf deshalb auch nicht mit dem Wächter-Ordner
für Belege zusammenfallen – die Einstellungen weisen das ab, auch wenn
derselbe Ordner bei zwei Nutzern als Freigabe eingetragen ist.

> **Was das nicht ist:** ein Abruf bei der Bank. Den Auszug herunterladen
> muss weiterhin ein Mensch – die App holt ihn sich nicht selbst.

> **Voraussetzung:** Die Nextcloud-Instanz muss Hintergrundaufgaben per
> **System-Cron** ausführen (Verwaltung → Grundeinstellungen). Steht dort
> „AJAX", laufen sie nur, solange jemand Nextcloud geöffnet hat – der
> Wachordner reagiert dann unzuverlässig. Im Zweifel die verwaltende Person
> fragen.

Der Vorgang steht anschließend im Änderungsprotokoll (Kapitel 9.2), erkennbar
am Akteur „automatisch (Wachordner)".

Die importierten Umsätze landen im Tab **Buchungen → Zuzuordnen** und
warten dort auf ihre Zuordnung (Kapitel 4.1).

> **Hinweis:** Der Import eines Kontoauszugs erzeugt *noch keine*
> Buchungssätze, sondern nur die rohen Bankumsätze – gleich, aus welchem
> Format und ob von Hand oder über den Wachordner. Erst die **Zuordnung** zu
> einem Gegenkonto macht daraus eine Buchung. Das ist Absicht: So bleiben Sie
> Herr darüber, was tatsächlich gebucht wird.

---

## 4. Die laufende Arbeit: buchen und zuordnen

Die meiste Zeit verbringen Sie mit zwei Tätigkeiten: **Bankbuchungen
zuordnen** und **manuelle Buchungen** erfassen (Barausgaben, Überweisungen
ohne CSV, interne Umbuchungen).

### 4.1 Bankbuchungen zuordnen

Tab **Buchungen → Zuzuordnen**. Jede offene Bankbuchung wird einem
**Gegenkonto** zugeordnet – per Dropdown oder (mobil) Auswahl-Sheet. Aus
der Zuordnung entsteht automatisch der Buchungssatz:

- *Geldeingang* (Mitgliedsbeitrag rein): Soll Bank / Haben Mitgliedsbeiträge.
- *Geldausgang* (Versicherung raus): Soll Versicherungen / Haben Bank.

**Erleichterungen:**

- **Zuordnungs-Vorschläge:** Die App schlägt ein Gegenkonto vor, sobald es
  eine passende Regel oder eine bisherige Zuordnung an diesen
  Zahlungspartner gibt. Ein Klick auf „✓ Vorschlag übernehmen" genügt.
- **KI-Vorschläge (optional, experimentell):** Für Umsätze, zu denen weder eine Regel noch
  eine frühere Zuordnung passt, fragt der Knopf **„KI-Vorschläge holen"** die
  KI Ihrer Nextcloud. Die Antworten erscheinen nach kurzer Zeit als
  „✓ KI-Vorschlag"; gebucht wird erst, wenn Sie einen übernehmen. Prüfen Sie
  jeden: Eine KI irrt sich auch bei eindeutig klingenden Umsätzen. Danach
  bietet die App an, für den Zahlungspartner eine Regel anzulegen. Eine Regel
  bucht beim nächsten Import ohne Rückfrage, deshalb entsteht sie nur auf
  Ihren Klick.
  - *Einschalten (Verwalter):* *Nextcloud-Einstellungen → Vereinsbuchhaltung →
    KI-Vorschläge*. Voraussetzung ist ein KI-Anbieter für Texte, den ein
    Nextcloud-Administrator einrichtet. Ab Werk ist die Funktion aus.
  - *Datenschutz:* An den Anbieter gehen Zahlungspartner, Verwendungszweck,
    Betrag und die Kontenliste – darin stehen oft Namen von Mitgliedern. IBANs
    entfernt die App vorher. Läuft der Anbieter nicht auf eigener Technik,
    braucht der Verein eine Rechtsgrundlage und einen Vertrag zur
    Auftragsverarbeitung (Art. 28 DSGVO). Die App löscht ihre Anfragen aus
    Nextcloud, sobald alle Umsätze darin zugeordnet sind, spätestens nach etwa
    zwei Wochen und beim Ausschalten sofort. Was der Anbieter selbst
    speichert, kann sie nicht beeinflussen.
- **Auto-Zuordnungsregeln:** Wiederkehrende Buchungen (z. B. „Miete
  Vermieter Müller → 5100 Miete") lassen sich automatisieren. Eine Regel
  kann direkt aus einer bereits gebuchten Transaktion per **Blitz-Button**
  angelegt werden, oder gepflegt im Unterreiter *Regeln* (Tab Buchungen,
  nur Verwalter/Buchhalter). Beim Import
  können Regeln automatisch angewendet werden (Häkchen „Auto-Zuordnungsregeln
  anwenden"); über den Wachordner (Kapitel 3.3) geschieht das immer.
- **Umsatz per Regel aufteilen:** Unter dem Regelformular lassen sich
  **feste Anteile** hinzufügen – je Anteil ein Konto, ein Betrag und, bei
  eingeschalteten Kostenstellen, wahlweise eine Kostenstelle. Greift die
  Regel, gehen diese Beträge auf ihre Konten, und was übrig bleibt, landet
  auf dem **Restkonto** (das Feld „Gegenkonto" heißt dann so). Beispiel:
  Vom Mitgliedsbeitrag gehen 10 € an die Jugendabteilung und 5 € an die
  Tennisabteilung, der Rest bleibt beim Hauptverein. Die Anteile gelten für
  Ein- und Ausgänge gleich. Ist ein Umsatz **kleiner** als die Anteile
  zusammen (etwa ein ermäßigter Beitrag), greift die Regel nicht: Der Umsatz
  bleibt unter *Zuzuordnen* liegen, und der Wachordner meldet ihn als nicht
  zugeordnet – so wird nie still ein falscher Betrag gebucht. In der
  Zuordnungsliste öffnet „✓ Vorschlag übernehmen" bei einer solchen Regel
  den Dialog *Umsatz aufteilen* mit den fertig berechneten Teilen; gebucht
  wird erst, wenn Sie dort bestätigen. Wird ein Konto gelöscht, das in einem
  Anteil vorkommt, entfällt die ganze Regel. Jedes Konto darf in einer Regel
  nur einmal vorkommen – auch nicht zugleich als Anteil und als Restkonto.
- **Suche nach Text oder Betrag:** Das Suchfeld über der Liste findet
  Zahlungspartner und Verwendungszweck – und mit einer Zahl wie `12,50`,
  `1.250` oder `18,75 €` auch Umsätze über genau diesen Betrag. Ein Punkt
  trennt Tausender, das Komma die Cent. Dieselbe Suche gilt unter *Alle
  Buchungen*; dort findet ein Betrag auch einen einzelnen Teilbetrag einer
  Splittbuchung, und Text oder Buchungsnummer passen wie bisher.
- **Belege gleich mitgeben:** Mit eingerichtetem Wächter-Ordner (Abschnitt
  2.4) trägt jede Zeile eine **Büroklammer**. Darüber merken Sie einen oder
  mehrere Belege aus dem Ordner vor; sie erscheinen als kleine Marken unter
  dem Umsatz, ein × nimmt einen wieder heraus. Sobald Sie den Umsatz
  zuordnen – über die Auswahl, einen Vorschlag oder „Aufteilen…" –, hängen
  die vorgemerkten Belege an der neuen Buchung. Ein vorgemerkter Beleg wird
  bei den anderen Umsätzen nicht mehr angeboten.

Wer eine Zuordnung versehentlich vorgenommen hat, kann sie jederzeit wieder
entfernen („– nicht zugeordnet –") – solange der Zeitraum noch offen ist.

**Kostenstelle gleich beim Zuordnen:** Verlangt das gewählte Konto eine
Kostenstelle oder eine andere Angabe (Schalter „… verpflichtend" am Konto,
Kapitel 5.8), wird nicht sofort gebucht. Es öffnet sich das Fenster **Umsatz
zuordnen** mit dem Umsatz, dem Konto und den Feldern für die Angaben – auch
anteilig über „Auf mehrere verteilen…". **Zuordnen** bucht, **Abbrechen**
lässt den Umsatz unzugeordnet, und „Aufteilen…" wechselt in die Aufteilung
auf mehrere Konten. Bringt ein Vorschlag aus einer Regel die Angabe schon
für den ganzen Betrag mit, wird wie gewohnt direkt gebucht. Konten ohne
Pflichtangabe ordnen Sie weiter mit einem Klick zu; wer dort eine
Kostenstelle angeben will, öffnet die Buchung danach oder nimmt
„Aufteilen…" mit mindestens zwei Zeilen – auch auf demselben Konto, etwa je
Teilbetrag mit eigener Kostenstelle (siehe unten). Eine einzelne Zeile nimmt
die Aufteilung nicht an.

**Ein Umsatz, der mehreres zugleich enthält: „Aufteilen…"**

Manchmal steckt in einer einzigen Überweisung mehr als eine Sache – jemand
zahlt seinen Jahresbeitrag und legt eine Spende obendrauf, oder eine Rechnung
gehört zur Hälfte auf zwei Projekte. So ein Umsatz gehört nicht auf *ein*
Gegenkonto.

Klicken Sie in der Zeile auf **„Aufteilen…"**. Es öffnet sich ein Fenster mit
dem Umsatz oben und einer Liste darunter: je Zeile ein Konto und ein
Teilbetrag, „+ Zeile hinzufügen" für weitere. Rechts oben steht immer, wie
viel noch offen ist („Rest: 70,00 €") bzw. „✓ geht auf". **Zuordnen** lässt
sich erst, wenn die Aufteilung aufgeht – so kann kein Betrag verloren gehen.
„Rest übernehmen" schreibt den offenen Betrag in die letzte Zeile.

Beispiel: 250,00 € Eingang von Frau Meier → 180,00 € auf *Mitgliedsbeiträge*,
70,00 € auf *Spenden*. Daraus entsteht **eine** Buchung mit drei Zeilen; im
Kassenbericht und in der Auswertung nach Gruppen erscheinen beide Beträge
getrennt.

Dasselbe Konto darf auch in mehreren Zeilen stehen – etwa, um jedem
Teilbetrag eine eigene Kostenstelle zu geben. Beispiel: 100,00 € Einkauf im
Supermarkt → 50,00 € auf *Veranstaltungskosten* mit der Kostenstelle
*Jugend*, 50,00 € auf *Veranstaltungskosten* mit *Senioren*. Solche Zeilen
fasst die App beim Speichern zu **einer** Buchungszeile zusammen, hier über
100,00 € auf *Veranstaltungskosten*; die Kostenstellen-Anteile (50,00 €
Jugend, 50,00 € Senioren) stehen daran nebeneinander, genau wie mit „Auf
mehrere verteilen…" (Kapitel 5.8). Das Fenster weist darauf hin, sobald ein
Konto zweimal gewählt ist. Bleibt nach dem Zusammenfassen wie hier nur ein
Konto übrig, wird der Umsatz diesem Konto gewöhnlich zugeordnet, nicht als
Aufteilung. Die Aufteilung im Buchungsdialog (*Betrag aufteilen*) und
Aufteilungsregeln nehmen weiterhin jedes Konto nur einmal.

Ein Teilbetrag darf auch **negativ** sein – etwa für Pfand oder eine
Gutschrift, die der Umsatz schon verrechnet. Beispiel: 100,00 € Ausgang an den
Getränkehändler → 120,00 € auf *Veranstaltungskosten* und −20,00 € auf
*Pfand*. Die negative Zeile bucht die App auf der Gegenseite, hier 20,00 € im
Haben von *Pfand*; die Teilbeträge ergeben mit ihrem Vorzeichen zusammen den
Umsatz. Kostenstellen einer negativen Zeile bekommen ebenfalls negative
Beträge (im Beispiel −20,00 € *Jugend*) und mindern im Bericht die
Kostenstelle. Nur 0 ist als Teilbetrag nicht erlaubt. Steht ein Konto sowohl
mit positivem als auch mit negativem Betrag in der Aufteilung, verrechnen Sie
die beiden bitte selbst in einer Zeile. Die Aufteilung im Buchungsdialog nimmt
weiterhin nur positive Beträge.

> Ein aufgeteilter Umsatz zeigt in der Liste „Aufgeteilt auf mehrere Konten"
> statt eines Kontonamens – ein einzelnes Konto gibt es dort ja nicht mehr.
> Für Vorschläge merkt sich die App eine solche Zuordnung bewusst **nicht**:
> ein Vorschlag „Konto X" wäre für einen geteilten Umsatz falsch. Aufheben und
> neu vergeben geht wie sonst auch.

**Vorschläge aus anderen Apps**

Andere Nextcloud-Apps können Ihnen Buchungsvorschläge schicken – etwa
eine Vereinsverwaltung, die einen Beitragseinzug oder eine Rücklastschrift
meldet. Ein Vorschlag ist nur ein Merkzettel: Er ändert weder den
Geldbestand noch die „offen“-Summen, zählt nicht als Bankumsatz und wird nie
von selbst gebucht. Gebucht wird erst, wenn Sie es tun. Wie andere Apps
Vorschläge liefern, steht in `docs/api/proposals.md`.

Gibt es offene Vorschläge, erscheint über der Liste unter *Zuzuordnen* der
Abschnitt **„Vorschläge aus anderen Apps“** – nur für Buchhalter (und
Verwalter), nie für Revisoren. Jede Zeile nennt Datum, Text, Betrag, das
vorgeschlagene Konto („kein Konto vorgeschlagen“, wenn die App keines
genannt hat) und die liefernde App („Andere App“, wenn sie sich nicht
genannt hat). Hat die App einen Beleg in der Nextcloud genannt, führt
„Datei öffnen“ dorthin; angehängt wird er der Buchung nicht.

- **Buchung anlegen** öffnet den Buchungsdialog, vorbelegt mit Datum, Text,
  Betrag und Konto; als Geldkonto ist das erste Geldkonto des Kontenrahmens
  gewählt (im Standard-Kontenrahmen die Kasse). Die Art folgt dem
  Vorzeichen: ein positiver Betrag ist eine Einnahme, ein negativer eine
  Ausgabe. Gebucht wird erst, wenn Sie den Dialog bestätigen; danach gilt
  der Vorschlag als gebucht und verschwindet aus dem Abschnitt. Liegt das
  Datum in einem festgeschriebenen Geschäftsjahr, ist der Knopf gesperrt.
  Passt das vorgeschlagene Konto nicht zur Art – etwa eine Rücklastschrift
  (negativer Betrag) auf einem Einnahmenkonto –, bleibt die Kategorie im
  einfachen Modus leer, und ein Hinweis bittet Sie, eine Kategorie zu
  wählen oder im Expertenmodus zu buchen; dort sind Soll und Haben bereits
  vorbelegt.
  **„Buchung anlegen“ ist für Geld, das nie als Bankumsatz kommt** (etwa
  bar). Kommt das Geld über den Kontoauszug, warten Sie auf den Bankumsatz
  und nehmen Sie dort den Chip (unten). Sonst steht die Einnahme zweimal im
  Journal: einmal aus dem Vorschlag und noch einmal, wenn der Umsatz aus dem
  Kontoauszug zugeordnet wird.
- **Verwerfen** fragt zur Sicherheit nach und nimmt den Vorschlag dann aus
  dem Abschnitt, ohne zu buchen. Die liefernde App sieht ihn danach als
  verworfen; er kommt nicht wieder, auch wenn sie ihn erneut meldet.
- **Chip „Aufteilung laut …“:** Passt ein Vorschlag zu einem offenen
  Bankumsatz, bietet die Zeile den Chip „Aufteilung laut *App*“ an, wie
  sonst „✓ Vorschlag übernehmen“. Er erscheint nur, wenn die Zuordnung
  eindeutig ist: Genau ein Vorschlag – oder eine ganze Gruppe, die die
  App zusammen gemeldet hat, etwa die Beiträge eines Einzugs – ergibt
  zusammen den Betrag des Umsatzes, alle Vorschläge davon haben ein Konto,
  ihr Datum liegt höchstens 7 Tage vom Buchungsdatum entfernt, und
  derselbe Vorschlag passt zu keinem anderen offenen Umsatz. Gemischte
  Vorzeichen innerhalb einer Gruppe (Beiträge und eine Gebühr in einem
  Betrag) ergeben keinen Chip; die Vorschläge bleiben im Abschnitt. Zwei
  Vorschläge einer Gruppe auf demselben Konto werden zu einem Teil
  zusammengefasst, ihre Kostenstellen zu Anteilen daran. Zeigen Sie mit der
  Maus auf den Chip, nennt er Text und Betrag jedes Vorschlags, für den er
  steht.
  Was ein Klick tut, hängt an den Konten: Stehen alle Vorschläge auf
  **einem** Konto, ordnet der Klick den Umsatz sofort zu, wie „✓ Vorschlag
  übernehmen“, samt den Anteilen je Kostenstelle. Nur wenn das Konto eine
  Pflichtangabe verlangt, die die Vorschläge nicht mitbringen, öffnet sich
  erst *Umsatz zuordnen*. Verteilen sich die Vorschläge auf **mehrere**
  Konten, öffnet der Chip *Umsatz aufteilen*: Konten und Beträge können Sie
  dort noch ändern, ehe Sie bestätigen; die Vorschläge gelten dann als mit
  dem gebucht, was Sie tatsächlich gebucht haben.
  Hat die liefernde App einen Vorschlag geändert, während Sie ihn vor sich
  hatten (Dialog offen oder Chip noch im alten Stand), bucht die App nicht:
  Sie sehen eine Meldung, der Dialog schließt sich, und Vorschläge und Chips
  werden neu geladen. Ausgenommen ist „Rückgängig“ direkt nach dem Aufheben
  einer Zuordnung: Es stellt die vorige Zuordnung mit denselben Vorschlägen
  wieder her, auch wenn die App einen davon gerade geändert hat.
- **Umsatz schon zugeordnet:** Ist der Bankumsatz bereits ohne den Chip
  zugeordnet – durch eine Regel beim Import, von Hand oder weil kein Chip
  möglich war –, bleiben die Vorschläge offen. Wollen Sie sie mit diesem
  Umsatz verbinden, löschen Sie dessen Buchung unter *Alle Buchungen*
  (Belege, die an ihr hängen, gehen dabei mit): Der Umsatz steht wieder
  unter *Zuzuordnen*, und passen die Vorschläge, erscheint der Chip. Ist
  kein Chip möglich (gemischte Vorzeichen, mehr als 7 Tage Abstand, ein
  mehrdeutiger Betrag) und das Geld schon anders gebucht, **verwerfen** Sie
  die Vorschläge – „Buchung anlegen“ buchte es ein zweites Mal.
- **Wieder offen:** Löschen Sie die Buchung oder heben Sie die Zuordnung
  des Umsatzes auf, sind die Vorschläge wieder offen und stehen im
  Abschnitt. „Rückgängig“ nach dem Aufheben stellt die Zuordnung samt ihren
  Vorschlägen wieder her; angeboten wird es nur bei einem Umsatz mit einem
  Gegenkonto, nicht bei einem aufgeteilten. Ordnen Sie den Umsatz nur neu
  zu (etwa mit einem anderen Konto), bleiben die Vorschläge gebucht; nur
  wenn Sie dabei den Chip mit anderen Vorschlägen bestätigen, treten diese
  an ihre Stelle.

### 4.2 Manuelle Buchungen anlegen

Button **„+ Neu"** (oben rechts, oder mobil der große „+"-Knopf), dann **Buchung**. Das Menü bietet je nach Rolle und eingeschaltetem Rechnungsmodul auch **Mitglied** (Beiträge eingeschaltet) und **Rechnung** an. Wiederkehrende Rechnungen legen Sie in der Rechnungsliste unter „Wiederkehrend" oder im Rechnungseditor an.

**Einfach-Modus** (Standard): Sie wählen nur *Einnahme* oder *Ausgabe*,
eine **Kategorie** (Wofür? z. B. „Versicherungen") und ein **Geldkonto**
(Bank oder Kasse), dazu Datum, Betrag und Buchungstext. Die App baut den
Soll-/Haben-Satz korrekt zusammen.

**Experten-Modus** (Schalter „Experten-Modus"): Wer Soll und Haben direkt
wählen will – nötig für Buchungen, die nicht eindeutig Einnahme/Ausgabe
sind (z. B. interne Umbuchungen Bank → Tagesgeld, Rückstellungen).

Jeder Buchung lässt sich eine **Belegnummer** zuordnen (z. B. die
Rechnungsnummer) – optional, aber für die Kassenprüfung hilfreich.

**Betrag aufteilen (Splittbuchung):** Der Schalter *Betrag aufteilen* macht
aus der einen Kategorie eine Liste – dasselbe wie beim Zuordnen (Kapitel 4.1),
nur für eine Buchung, die Sie selbst erfassen. Oben steht der **Gesamtbetrag**,
darunter die Aufteilung mit laufender Restanzeige; das Geldkonto bleibt eine
einzige Zeile über den vollen Betrag. Im Experten-Modus können Sie zusätzlich
wählen, **welche Seite** aufgeteilt wird (Soll oder Haben).

> Beim allerersten Öffnen des Buchungsdialogs am Desktop führt eine kurze
> **Drei-Schritte-Tour** durch die wichtigsten Felder (Einnahme/Ausgabe,
> Kategorie, Geldkonto). Sie erscheint nur einmal und lässt sich
> überspringen.

### 4.3 Belege anhängen

An jede Buchung lassen sich **Belege** anhängen (PDF, JPG, PNG, GIF, WebP;
max. 20 MB pro Datei). Fünf Wege:

- **Beim Anlegen:** im Dialog *Neue Buchung* im Bereich *Belege* über
  „Anhängen" – mobil zusätzlich über „Fotografieren" direkt mit der Kamera.
  Die Dateien werden hochgeladen, sobald die Buchung gespeichert ist.
- **Nachträglich:** Buchung öffnen (Stift-Symbol) → Bereich *Belege* →
  „Anhängen".
- **Aus dem Wächter-Ordner** (wenn eingerichtet, Abschnitt 2.4): „Aus
  Ordner wählen" zeigt die Dateien des Ordners mit Suche über Dateiname,
  Unterordner und Buchungsnummer und einer Vorschau vor der Zuordnung.
  Standardmäßig nur die noch nicht zugewiesenen („nur offene"); dieselbe
  Datei darf aber auch an mehreren Buchungen hängen (z. B. eine aufgeteilte
  Sammelrechnung).
- **Schon beim Zuordnen** eines Bankumsatzes über die Büroklammer in der
  Zeile (Abschnitt 4.1) – ohne Umweg über *Alle Buchungen*.
- **An mehrere Buchungen auf einmal** (mit Wächter-Ordner, am Desktop): in
  *Alle Buchungen* die Buchungen über die Kästchen vorne markieren – mit
  Umschalt-Klick einen ganzen Bereich, mit dem Kästchen im Kopf alle
  angezeigten –, dann in der Leiste unter der Liste „Beleg zuordnen…". Die
  gewählte Datei hängt danach an jeder markierten Buchung; wo sie schon hing,
  bleibt es bei einer Verknüpfung. Praktisch zusammen mit „nur ohne Beleg"
  und der Suche, etwa für alle Abbuchungen eines Jahresvertrags.
- **Mehrere Dateien** gleichzeitig sind möglich.

**Vorschläge:** Mit eingerichtetem Wächter-Ordner (Abschnitt 2.4) schlägt die
App zu einer Buchung passende Belege vor. Dazu liest sie die Dateien des
Ordners: immer den Dateinamen, den Inhalt nur bei PDFs mit Textebene und bei
E-Rechnungen (ZUGFeRD/XRechnung). Fotos und eingescannte Bilder werden nur
über ihren Namen berücksichtigt; eine Texterkennung (OCR) gibt es nicht. Das
Lesen übernimmt ein Hintergrundjob, der alle 10 Minuten läuft (empfohlen
ist der System-Cron der Nextcloud), und zusätzlich bei Bedarf beim Öffnen
eines Dialogs.

- **sicher:** Die Rechnungsnummer der Buchung steht in der Datei, und der
  Betrag ist derselbe – und das Paar ist in beide Richtungen eindeutig
  (die Datei passt zu keiner anderen Buchung, die Buchung zu keiner anderen
  Datei).
- **möglich:** nur die Rechnungsnummer, oder Betrag und Datum zusammen (das
  Datum der Datei liegt von 90 Tage vor bis 10 Tage nach dem Buchungsdatum).
- Im Buchungsdialog steht in der Seitenleiste „Aus Ordner wählen" oben der
  Abschnitt **Vorschläge** mit „sicher" oder „möglich" und dem Grund je
  Datei, etwa „Rechnungsnr. … im Dateinamen" oder „Betrag … im Beleg". Ein
  Klick übernimmt die Datei in die Warteliste, genau wie die Auswahl aus der
  Liste; angehängt wird sie wie sonst erst mit „Speichern". Solange noch
  Dateien gelesen werden, steht dort „n Belege werden noch gelesen".
- In der Buchungsliste und unter **Letzte Buchungen** in der Übersicht zeigt
  ein Symbol an jeder Buchung ohne Beleg, dass ein Vorschlag vorliegt: Büroklammer mit Häkchen für „sicher", Fragezeichen im
  Kreis für „möglich". Ein Klick öffnet die Buchung mit der Seitenleiste –
  auch auf dem Smartphone.
- Der Knopf **„n Belege zuordnen"** über der Liste öffnet einen Dialog mit
  allen sicheren Paaren. Zugeordnet werden nur die angehakten; das Häkchen
  lässt sich je Paar entfernen. Paare, die sich nicht mehr zuordnen lassen
  (Datei inzwischen anderweitig vergeben, nicht mehr im Ordner oder
  Geschäftsjahr abgeschlossen), werden mit Grund gemeldet. Buchungen in
  abgeschlossenen Geschäftsjahren bekommen gar keinen Vorschlag.
- **Es wird nie ohne Bestätigung verknüpft.** Vorschläge und Dialog gibt es
  nur für Nutzer mit Schreibrecht und nur mit eingerichtetem Wächter-Ordner.

**Ordnerbaum oder Liste:** Die Dateien des Wächter-Ordners erscheinen als
**Ordnerbaum**. Jeder Ordner nennt, wie viele Belege darin noch offen und
wie viele schon zugeordnet sind (Unterordner eingerechnet); aufgeklappt sind
beim Öffnen nur die Ordner mit offenen Belegen. Jede Datei trägt ihren
Status – *offen* oder *zugeordnet* mit der Buchungsnummer, ein Klick auf die
Nummer öffnet die Buchung. Wer lieber die einfache Liste aller Dateien sieht,
nimmt den Haken **„Ordner anzeigen"** heraus; der Ordner steht dann klein
unter dem Dateinamen. Die Wahl merkt sich der Browser.

**Belegvorschau** (am Desktop): Ein Klick auf einen Dateinamen zeigt die
Datei direkt neben der Liste – PDFs im Viewer des Browsers (mit Zoom und
Blättern), Bilder als Bild. Im Buchungsdialog bleibt das Formular daneben
stehen, so lassen sich Datum, Betrag und Rechnungssteller mit der Buchung
vergleichen. Bei der Belegauswahl zu einem Bankumsatz oder zu mehreren
Buchungen steht über der Liste, wofür der Beleg gesucht wird. Die gerade
angesehene Datei ist in der Liste farbig markiert; mit den Pfeiltasten ↑/↓
blättert ihr zur nächsten oder vorigen. Ist das Browserfenster schmaler als
etwa 1500 Pixel, steht die Vorschau anstelle der Liste, „Liste" führt
zurück. Bleibt die Vorschau leer – etwa weil ein Hoster das Einbetten von
Dateien sperrt –, öffnet das Pfeil-Symbol oben rechts die Datei in einem
neuen Tab. Auf dem Smartphone öffnet sich die Datei wie bisher im neuen Tab.

**Offene Belege wegsortieren** (Buchhalter und Verwalter): Im Eingangskorb
hat jede offene Datei ein Kästchen, ebenso jeder Ordner mit offenen
Belegen. „alle offenen auswählen" nimmt alle, die zur Suche passen – auch
in zugeklappten Ordnern –, Umschalt-Klick einen Bereich. „Verschieben
nach…" legt die Auswahl in einen Unterordner des Wächter-Ordners, etwa
`_Klären` für alles, was mit der Geschäftsstelle zu besprechen ist; ein
neuer Unterordner lässt sich dabei gleich anlegen. Die Dateien bleiben im
Wächter-Ordner und lassen sich weiter zuordnen. Gleichnamige Dateien im Ziel
werden nicht überschrieben, sondern durchnummeriert („Rechnung (2).pdf").
Zugeordnete Dateien lassen sich nicht verschieben, und aus dem Wächter-Ordner
hinaus geht es nur in der Dateien-App.

**Dubletten finden:** Die Ansicht **„Dubletten"** oben im Eingangskorb zeigt
Dateien mit genau gleichem Inhalt – dieselbe Rechnung, zweimal abgelegt,
unter anderem Namen oder in einem anderen Ordner. Je Kopie steht dabei:
*zugeordnet* (hängt an einer Buchung), *behalten* (keine Kopie ist
zugeordnet, die älteste bleibt) oder *kann weg*. Hängen zwei Kopien an
verschiedenen Buchungen, warnt die Gruppe „evtl. doppelt gebucht".
„Alle ‚kann weg' auswählen" und danach „Verschieben nach…" `_Dubletten`
sammelt die überzähligen Kopien in einem Ordner, den ihr anschließend in der
Dateien-App löscht – die App selbst löscht nichts. Verglichen wird nur der
exakte Inhalt: ein zweiter Scan derselben Rechnung ist für die App eine
andere Datei. Die erste Suche liest alle gleich großen Dateien einmal und
kann bei großen Ordnern einen Moment dauern; danach geht es schneller.

Mit Wächter-Ordner zeigt die **Übersicht** außerdem „x Dokumente noch
keiner Buchung zugewiesen": alles, was im Ordner liegt, aber noch an keiner
Buchung hängt – etwa eine Rechnung, die noch zu überweisen ist. „Ansehen"
öffnet den Eingangskorb, „Buchung anlegen" übernimmt die Datei gleich in
eine neue Buchung. Eine zweite Kachel warnt, wenn die Datei zu einem Beleg
in der Dateien-App gelöscht oder aus dem Wächter-Ordner hinausgeschoben
wurde; zurück im Ordner oder aus dem Papierkorb wiederhergestellt ist sie
wieder da.

**Buchung aus dem Beleg vorbelegen:** „Buchung anlegen" im Eingangskorb liest
die Datei vorher und füllt die neue Buchung mit dem vor, was sich sicher
lesen lässt – ganz ohne KI. Der Knopf zeigt dabei kurz einen Ladekreis; der
Dialog öffnet sich als **Ausgabe** mit der Datei in der Warteliste.

- **Was vorbelegt wird:** Betrag, Belegdatum, Buchungstext („Firma –
  Rechnungsnummer", fehlt eines von beiden, nur das andere), Beleg-Nr. (die
  Rechnungsnummer) und die Kategorie (im Experten-Modus das Aufwandskonto im
  Soll). Das Geldkonto bleibt das Standard-Geldkonto. Fehlt das Belegdatum,
  steht wie sonst das heutige Datum da.
- **Marke „erkannt":** Jedes vorbelegte Feld trägt sie, bis ihr es ändert.
  Unter dem Formular nennt eine Infozeile, woraus gelesen wurde („Erkannt
  aus E-Rechnung" oder „Erkannt aus dem PDF-Text"), dazu die Mehrwertsteuer
  je Satz und die IBAN des Rechnungsstellers, soweit vorhanden. Die Zeile
  ist nur zur Information: Gebucht wird der Bruttobetrag, die Umsatzsteuer
  bucht die App nicht. Lautet ein Beleg auf eine andere Währung als die
  des Vereins, bleibt der Betrag leer, und die Infozeile nennt Betrag und
  Währung zum Umrechnen. Bei E-Rechnungen steht die Währung in der
  Rechnung, bei PDFs mit Textebene zählt ein Währungszeichen oder -code
  neben dem Gesamtbetrag (etwa „$", „USD" oder „CHF"); ohne eine solche
  Angabe gilt die Währung des Vereins. Neben dem Gesamtbetrag heißt direkt
  davor oder dahinter, auch in Klammern, oder zwischen Schlüsselwort und
  Betrag („Gesamtbetrag (EUR): 119,00"). Steht dort eine Währung, die die
  App nicht kennt, stehen zwei verschiedene Währungen da oder steht eine
  Währung nur weiter hinten in der Zeile, bleibt der Betrag leer.
- **E-Rechnungen** (ZUGFeRD/Factur-X, also ein PDF mit eingebetteter
  Rechnung) werden vollständig und exakt gelesen. Gutschriften und eigene
  Ausgangsrechnungen des Vereins, die im Ordner liegen, ergeben keine
  Vorbelegung.
- **PDFs mit Textebene:** Der Betrag nur, wenn genau ein Betrag hinter
  einem Wort wie „Gesamtbetrag", „Rechnungsbetrag", „Summe brutto" oder „zu
  zahlen" steht und dazwischen nur Wörter wie „brutto" oder „inkl. MwSt.";
  Zwischensummen, Netto-, Steuer- und Rabattzeilen zählen nicht, ebenso
  wenig Zeilen wie „Total paid" oder „Total weight 2,50 kg"; ein
  Prozentsatz davor schadet nicht. Nennen mehrere solche Zeilen
  verschiedene Beträge (etwa Gesamtbetrag und Zahlbetrag nach Skonto oder
  nach einer Anzahlung), bleibt der Betrag leer. Das Datum hinter
  „Rechnungsdatum" oder „Belegdatum" – steht eines davon im Text, zählt nur
  dieses –, sonst hinter einem allein stehenden „Datum" (nicht Liefer-,
  Bestell- oder Fälligkeitsdatum, nicht „Datum der Lieferung"); enthält der
  Text gar kein solches Wort, gilt ein Datum nur, wenn es das einzige im
  Text ist. Die Rechnungsnummer hinter „Rechnungsnummer", „Rechnungs-Nr."
  oder „Belegnummer", sofern sie eine Ziffer enthält, kein Datum und keine
  andere Nummer wie „Kundennr. 12345" ist.
  Englische Schlüsselwörter wie „Total", „Invoice date" oder „Invoice no."
  erkennt die App ebenso, unabhängig von der Spracheinstellung. Den
  Firmennamen liest die App nicht frei aus dem Text, sondern sucht darin
  nach Firmen, die sie schon kennt: aus früheren E-Rechnungen und aus
  Bankumsätzen, bei denen der Verein gezahlt hat. Der eigene Vereinsname
  zählt nicht, ebenso wenig Zahlungspartner, von denen auch Geld
  eingegangen ist (etwa Mitglieder); kommen zwei verschiedene bekannte
  Firmen im Text vor, bleibt die Firma leer. Steht nur eine bekannte Firma
  auf dem Beleg, die gar nicht die Rechnung stellt (etwa die Bank des
  Vereins oder ein Zahlungsdienst), kann die App sie für den
  Rechnungssteller halten – ihr Name steht dann im Buchungstext, wo ihr ihn
  seht. **Ist etwas mehrdeutig, bleibt das Feld leer** – lieber leer als
  falsch.
- **Woher die Kategorie kommt:** Am Feld steht die Herkunft. Zuerst zählt
  eine **frühere Buchung** der letzten 24 Monate, an der eine E-Rechnung
  derselben Firma hängt („aus früherer Buchung"), dann **Bankumsätze**, mit
  denen der
  Verein an diese Firma gezahlt hat („aus Bankumsätzen"), zuletzt eine
  **Auto-Zuordnungsregel** auf den Zahlungspartner, deren Suchtext in der
  Firma oder im Beleg vorkommt („aus Bankregel"; Regeln auf den
  Verwendungszweck und Aufteilungsregeln zählen nicht). Vorgeschlagen werden
  nur aktive Ausgabekonten; bei mehreren Treffern das häufigste Konto. Sind
  zwei Konten gleich häufig, entscheidet die nächste Quelle.
- **Fotos und Scans bleiben leer:** Bilder und PDFs ohne Textebene liest die
  App nicht (eine Texterkennung gibt es nicht); dann öffnet sich der Dialog
  wie bisher leer mit der Datei in der Warteliste – ohne Fehlermeldung.
  Ebenso, wenn sich eine Datei nicht lesen lässt.
- **Gebucht wird nie automatisch.** Die Vorbelegung ist ein Vorschlag:
  prüfen, bei Bedarf ändern, dann „Buchen". Wer den Dialog ohne eigene
  Eingabe schließt, wird nicht nach dem Verwerfen gefragt. Liegt das
  Belegdatum in einem gesperrten Zeitraum, greift beim Speichern die übliche
  Prüfung.

Die Vorbelegung gibt es nur über „Buchung anlegen" im Eingangskorb, also
mit eingerichtetem Wächter-Ordner; im Buchungsdialog hochgeladene Belege
werden nicht gelesen.

Der **Büroklammer-Indikator** in der Buchungsliste zeigt sofort, ob und
wie viele Belege vorliegen – fehlende Belege sind so auf einen Blick
sichtbar (wichtig für Kapitel 9).

> **Tipp:** Gewöhnen Sie sich an, Belege *sofort* beim Buchen
> anzuhängen. Nachträgliches Zusammensuchen ist der häufigste
> Zeitfresser vor der Kassenprüfung.

### 4.4 Buchungen korrigieren und löschen

Solange der Zeitraum **offen** ist, lassen sich Buchungen jederzeit ändern
(Stift-Symbol) oder löschen (Papierkorb). Bei der Bearbeitung zeigt die App
jederzeit den aktuellen Stand – hat zwischenzeitlich eine andere Person
dieselbe Buchung geändert, erscheint eine Konfliktmeldung statt einer
stillen Überschreibung (Kapitel 10).

Auch **Splittbuchungen** lassen sich bearbeiten: Der Dialog öffnet sich mit
der bestehenden Aufteilung, Beträge lassen sich verschieben und Zeilen
entfernen oder ergänzen. Gespeichert wird auch hier erst, wenn die Aufteilung
aufgeht. Nur Buchungen, die auf **beiden** Seiten mehrere Konten haben, bleiben
außen vor – die App erzeugt solche nicht, sie könnten allenfalls aus
Fremddaten stammen; die App zeigt sie an und warnt beim Bearbeiten.

**Kommentar an einer Buchung.** Im Buchungsdialog steht unter den Konten das
Feld **Kommentar** – für Hinweise, die zur Buchung gehören, aber nicht in den
Buchungstext: „Beleg nachgereicht", „mit Vorstand abgestimmt", eine Rückfrage
der Kassenprüfung. Eine Buchung mit Kommentar trägt in den Listen (Reiter
**Buchungen** und Kontoauszug) ein Sprechblasen-Symbol; beim Daraufzeigen
erscheint der Text, mobil steht er direkt auf der Karte. Der Kommentar gehört
**nicht zum Buchungssatz**: Er lässt sich auch in einem **abgeschlossenen**
Geschäftsjahr noch ergänzen oder ändern (der Dialog zeigt dann nur
*Kommentar speichern*). Ändern dürfen ihn Buchhalter und Verwalter, die
Kassenprüfung liest ihn. Jede Änderung steht mit altem und neuem Text im
**Änderungsprotokoll**. In den Exporten erscheint der Kommentar nicht.

### 4.5 Offene Posten (unbezahlte Forderungen)

Tab **Buchungen → Offene Posten**. Eine schlanke Liste für Forderungen, die
noch nicht bezahlt sind – z. B. ein ausstehender Mitgliedsbeitrag oder eine
gestellte Rechnung. Der Debitor (Name der zahlungspflichtigen Person oder
Stelle) wird hier als Freitext eingetragen, es gibt keine Mitglieder-Stammdaten
dahinter. Die Forderungen an **Mitglieder** (Beiträge und Gebühren aus dem
Beitragsmodul, Kapitel 13) stehen mit dem Mitgliedsnamen als Debitor ebenfalls
in dieser Liste; angelegt und verwaltet werden sie im Reiter *Beiträge*
(Kapitel 13.4 und 13.8). Ebenso stehen die offenen Posten **festgeschriebener
Rechnungen** hier nur zur Ansicht: Zahlung und Storno laufen im Reiter
*Rechnungen*, **Zur Rechnung** führt direkt dorthin.

Ein neuer Posten braucht: **Debitor**, **Betrag**, optional **Fälligkeit**
und ein **Konto** (für die spätere Buchung). Ist die Fälligkeit
überschritten, markiert die App den Posten als „überfällig" – das
Dashboard zeigt dann zusätzlich eine Kachel „Überfällige offene Posten"
mit Direktsprung zur Liste. Auch der Reiter **Offene Posten** trägt ein rotes
**Abzeichen** mit der Zahl der überfälligen Posten; beim Daraufzeigen nennt die
App sie ausgeschrieben („3 überfällige offene Posten").

Über der Liste grenzen **Filter-Chips mit Zählern** die Ansicht ein: *Offen*,
*Überfällig* (erscheint nur, solange es überfällige gibt; sie sind eine
Teilmenge von *Offen* und genau die Zahl aus dem Abzeichen), *Bezahlt*,
*Erlassen* (nur, wenn es Erlassenes gibt), *Storniert* und *Alle*. Wird der
letzte überfällige Posten bezahlt, verschwindet der Chip, und die Liste fällt
auf *Offen* zurück statt auf eine leere Ansicht.

Sobald das Geld eingegangen ist, wird der Posten manuell **als bezahlt
markiert** (Button „Bezahlt"). Der eigentliche Zahlungseingang wird wie
gewohnt als Bankbuchung importiert und zugeordnet (Kapitel 4.1) oder
manuell gebucht (Kapitel 4.2) – die App gleicht offene Posten aktuell
**nicht automatisch** gegen Bankbuchungen ab. Ein Posten lässt sich auch
**stornieren** (erledigt sich anders, z. B. Beitragsbefreiung) oder bei
Bedarf **wieder öffnen**.

**Forderungen an Mitglieder sehen Sie hier nur.** Beitrags- und
Gebührenforderungen (Kapitel 13.8) stehen in derselben Liste, tragen die Marke
*Beitrag* bzw. *Gebühr* und lassen sich an dieser Stelle nicht ändern: Statt
*Bezahlt*, *Stornieren* und *Wieder öffnen* steht der Knopf **„Im Einzug
bearbeiten"** (für Revisoren „Im Einzug ansehen"). Er springt nach *Beiträge →
Einzug → Forderungen*, eingegrenzt auf das Mitglied. Nur dort gelten die Regeln
der Forderungen: Der Vermerk „bezahlt" hält Ihren Namen und eine Notiz fest, ein
Storno braucht eine Begründung und geht nur vor der Einreichung, ein Verzicht
heißt Erlass – und eine Forderung wird nie gelöscht. Die freien Posten ohne
Mitglied (Rechnungen und Ähnliches) bearbeiten Sie weiter hier, wie oben
beschrieben.

---

### 4.6 Auslagenerstattung

Hat ein Mitglied etwas für den Verein aus eigener Tasche bezahlt (Porto,
Material, Fahrtkosten), reicht es den Beleg in der App ein. Mindestens **N
verschiedene Verwalter** geben die Auslage frei; **erst danach** entsteht ein
offener Posten zur Überweisung. Jeder Schritt steht unveränderbar in der
Historie des Antrags.

**Einschalten (Verwalter).** *Nextcloud-Einstellungen → Vereinsbuchhaltung →
Auslagenerstattung*: der Schalter **„Auslagenerstattung aktivieren"** und die
Zahl der **nötigen Freigaben** (ab Werk 2). Niemand kann den eigenen Antrag
freigeben; deshalb braucht es mindestens **N + 1 Verwalter**, sonst springt der
Schalter zurück und die Karte nennt den Grund. Der Schalter wirkt sofort (mit
der eingetragenen Zahl); eine später geänderte Zahl übernimmt „Speichern". Als Verwalter zählen alle Personen mit der Rolle
Verwalter (einzeln oder über eine Gruppe) und die Nextcloud-Administratoren.
Die Funktion hängt nicht am Self-Service „Beitrag": ein Mitglied braucht nur das
verknüpfte Nextcloud-Konto (13.2).

**Einreichen (Mitglied).** Unter *Mein Bereich → Auslagen* (der Reiter „Mein
Bereich" heißt in älteren Versionen „Mein Beitrag", siehe 13.11) wählt das
Mitglied **Auslage einreichen**. Der Dialog folgt dem früheren Papierformular:

- **Rechnung:** Betrag, Rechnungsdatum (nicht in der Zukunft), Zweck /
  Vereinsbezug und optional Rechnungsnummer und Lieferant / Shop.
- mindestens ein **Beleg** (PDF oder Foto, bis 20 MB).
- **Kontoverbindung:** **Kontoinhaber** (vorbelegt mit dem Kontoinhaber des
  SEPA-Mandats oder dem Namen des Mitglieds; wer für ein Kind oder den Partner
  einreicht, trägt hier den tatsächlichen Inhaber ein) und **IBAN**. Beides ist
  aus dem SEPA-Mandat vorbelegt, falls es eines gibt.
- **Erklärung:** Das Mitglied bestätigt per Häkchen, dass die Auslagen im
  Auftrag des Vereins entstanden sind, von ihm bezahlt wurden und nicht
  anderweitig erstattet wurden. Ohne Häkchen lässt sich nicht einreichen; der
  bestätigte Wortlaut steht in der Historie des Antrags.

**Reisekosten (Mitglied).** Für eine Fahrt im Auftrag des Vereins – zum
Turnier, zur Fortbildung, zur Sitzung des Verbands – wählt das Mitglied
**Reisekosten abrechnen**. An die Stelle der Rechnung treten die
**Reiseangaben**:

- **Reiseziel**, **Beginn** und **Ende** (Datum mit Uhrzeit; die Reise darf
  nicht in der Zukunft beginnen).
- die **Positionen**, höchstens 20: **Fahrtkosten** mit Verkehrsmittel (eigenes
  Auto, Bus und Bahn, Fahrrad, Sonstiges), Strecke, wahlweise Entfernung in
  Kilometern und Betrag, sowie **Parkgebühren** mit Betrag und optionalem
  Hinweis. Weitere Positionen fügen **+ Fahrtkosten** und **+ Parkgebühren**
  hinzu.

Erstattet werden die **tatsächlichen Kosten**, die das Mitglied je Position
einträgt – der Fahrkartenpreis, die Spritkosten, die Parkgebühr. Den
Gesamtbetrag rechnet die App aus den Positionen; als Datum des Antrags gilt
der Tag des Reisebeginns. **Belege sind freiwillig**: Fahrkarten oder
Parkscheine lädt das Mitglied hoch, soweit vorhanden, für die Fahrt mit dem
eigenen Auto genügen die Angaben. Zweck, Kontoverbindung und Erklärung sind
dieselben wie bei einer Auslage. Tagespauschalen (Verpflegungsmehraufwand),
Kilometersätze und Übernachtungen lassen sich in dieser Stufe noch nicht
abrechnen.

Danach ist die Reisekostenabrechnung ein gewöhnlicher Antrag: Sie bekommt eine
Auslagennummer, läuft durch dieselben Freigaben, lässt sich als Entwurf
speichern, zurückziehen und auszahlen. In den Listen trägt sie die Markierung
**Reisekosten**, die Einzelansicht zeigt die Reiseangaben mit allen Positionen.
Korrigiert ein Verwalter den Betrag, bleiben die Positionen so stehen, wie das
Mitglied sie eingereicht hat. Wird das Mitglied anonymisiert, löscht die App
Strecken und Hinweise der Positionen, denn dort kann die Wohnadresse stehen;
Ziel, Zeiten, Verkehrsmittel und Beträge bleiben als Beleg.

**Mehrere Rechnungen** reicht das Mitglied als **getrennte Anträge** ein. Mit
**Einreichen und weitere erfassen** bleiben Kontoverbindung und Erklärung
ausgefüllt, nur die Rechnung ist wieder leer. Jeder Antrag wird einzeln
freigegeben oder abgelehnt und einzeln ausgezahlt.

**Entwürfe.** Fehlt noch etwas – die Rechnung ist unterwegs, die IBAN liegt
zu Hause –, speichert **Als Entwurf speichern** den Stand, auch ohne Betrag,
Beleg oder Erklärung. Entwürfe stehen unter *Mein Bereich → Auslagen* über
der Liste der Anträge; ein Klick öffnet den Entwurf wieder im selben Dialog.
Dort lässt er sich ergänzen, erneut speichern, löschen (zweimal klicken) oder
einreichen. Die Erklärung wird erst beim Einreichen bestätigt, sie wird nie
mit dem Entwurf gespeichert. Einen Entwurf sieht nur das Mitglied selbst:
Verwalter finden ihn weder in *Buchungen → Auslagen* noch in einer Zahl, er
hat keine Auslagennummer, und seine Belege liegen in der App-Ablage, nicht im
Wächter-Ordner. Erst mit **Einreichen** entsteht daraus ein gewöhnlicher
Antrag mit Nummer, Erklärung und Benachrichtigung der Verwalter. Entwürfe
gehören nicht zum Bestand des Vereins: Sie sind nicht in der Sicherung
enthalten und verschwinden, wenn das Mitglied gelöscht oder anonymisiert wird.

Die Belege landen in der Belegablage: im Wächter-Ordner
unter `<Ordner>/<Ausgabejahr>/`, sonst in der App-Ablage. Das Mitglied sieht den
Wächter-Ordner nie. Solange noch keine Freigabe vorliegt, kann es Belege
nachreichen, entfernen (einer bleibt) oder den Antrag **zurückziehen**.

**Freigeben (Verwalter).** *Buchungen → Auslagen* zeigt alle Anträge, vorn der
Filter **Zu prüfen** mit den Anträgen, die noch Ihre Freigabe brauchen, und
**Zu überweisen** mit den freigegebenen samt Summe. Jeder
Antrag hat die Einzelansicht mit Rechnungsangaben, Kontoverbindung, Belegen,
Verlauf und diesen Knöpfen (die Freigaben ersetzen die
Vermerke „sachlich richtig“ und „rechnerisch richtig“ des Papierformulars:
Wer wann freigegeben hat, steht im Verlauf):

- **Freigeben:** zählt Ihre Stimme (jede Person höchstens einmal). Mit der letzten
  nötigen Freigabe wechselt der Antrag auf *Freigegeben*, der offene Posten
  entsteht, und das Mitglied bekommt eine Mail.
- **Ablehnen:** mit Pflichtbegründung. Eine Ablehnung gilt **sofort und
  endgültig** und braucht keine zweite Stimme; das Mitglied erfährt den Grund
  per Mail. Es reicht bei Bedarf einen neuen Antrag ein.
- **Betrag korrigieren:** mit Pflichtbegründung, solange der Antrag noch nicht
  vollständig freigegeben ist – etwa wenn der Beleg weniger ausweist als
  beantragt oder ein Posten nicht erstattungsfähig ist. Der ursprüngliche und
  der neue Betrag stehen samt Begründung im Verlauf, die Einzelansicht zeigt
  „beantragt: …, korrigiert“, und das Mitglied bekommt eine Mail. **Bereits
  erteilte Freigaben verfallen**, denn sie galten dem alten Betrag: Der Antrag
  steht wieder auf *Eingereicht* und braucht alle Freigaben neu – auch Ihre,
  die Korrektur selbst ist keine Freigabe. Ist das Mitglied nicht
  einverstanden, kann es den Antrag zurückziehen.
- **Den eigenen Antrag** (wenn Sie als Verwalter selbst Auslagen einreichen)
  können Sie nicht freigeben oder ablehnen.

Die Zahl der nötigen Freigaben hält der Antrag **bei der Einreichung** fest.
Ändern Sie die Einstellung später, gilt für laufende Anträge weiter der alte
Wert. Stößt die App auf denselben Beleg in einem anderen Antrag, zeigt der
Antrag einen **Dubletten-Hinweis**; blockiert wird nichts.

**Auslagennummer.** Jeder Antrag bekommt beim Einreichen eine fortlaufende Nummer
wie *AUSL-2026-0012* (je Jahr von 1 an; bestehende Anträge bekamen sie
nachträglich). Sie steht im Antrag, in der Liste, im Verwendungszweck der
Überweisung und bei den Mitgliedern unter *Mein Bereich → Auslagen*; die Suche in
*Buchungen → Auslagen* findet sie. Das Muster ändern Sie unter *Einstellungen →
Auslagenerstattung → Auslagennummern* (Platzhalter wie bei den
Rechnungsnummern); schon vergebene Nummern bleiben.

**Auszahlen (Buchhalter und Verwalter).** Der freigegebene Antrag steht auch
unter *Buchungen → Offene Posten*, gekennzeichnet als „Auslage – zu
überweisen". Wählen Sie im Antrag **Überweisung vorbereiten**: Ein Fenster zeigt
den **Girocode** (mit der Banking-App scannen) und daneben Empfänger, IBAN,
Betrag und Verwendungszweck zum Kopieren. Der Verwendungszweck lautet
*AUSL-2026-0012 - <Zweck>* und ist bei Bedarf auf 140 Zeichen gekürzt. Haben Sie
die Überweisung ausgelöst, wählen Sie **Überweisung abgeschlossen**: Der Antrag
merkt sich das („Überweisung angewiesen"), bleibt aber freigegeben. Gebucht wird
erst, wenn der Kontoumsatz da ist. Falsch angeklickt? **Vormerkung zurücknehmen**
macht es rückgängig.

**Kontoumsatz zuordnen.** Der Umsatz erscheint nach dem Import unter *Buchungen →
Zuzuordnen*. Steht die Auslagennummer im Verwendungszweck (oder stimmen IBAN und
Betrag überein), zeigt die Zeile den Chip **„✓ Auslage AUSL-…"**. Für jede andere
Überweisung, etwa ohne Nummer im Text, wählen Sie **Einer Auslage zuordnen…** und
suchen die Auslage selbst aus; der Betrag muss übereinstimmen. In beiden Fällen
wählen Sie das **Aufwandskonto**. Mit **Zuordnen und buchen** wird der Umsatz
gebucht, der Antrag *Ausgezahlt*, der offene Posten erledigt, die Belege hängen
an der Buchung, und das Mitglied bekommt eine Mail. So steht dieselbe Zahlung
nie zweimal in den Büchern. Der Posten zählt nicht als Forderung (keine
„überfälligen" Posten, keine Mahnung); eine Auslage lässt sich nur über den
Antrag erledigen, nicht über *Bezahlt* oder *Stornieren* in der Liste.

**Zahlung zurücknehmen.** Ein ausgezahlter Antrag hat den Knopf **Zahlung
zurücknehmen**: Die Buchung wird gelöscht, ein zugeordneter Kontoumsatz erscheint
wieder unter *Zuzuordnen*, der Antrag ist wieder freigegeben, der Posten offen,
und die Belege liegen wieder beim Antrag. Dasselbe passiert, wenn jemand die
Buchung der Auszahlung selbst löscht oder die Zuordnung des Umsatzes aufhebt. Die
Historie hält es fest.

**Ohne Kontoumsatz (Barzahlung).** Gibt es keinen Kontoumsatz, wählen Sie im Antrag
**Ohne Kontoumsatz buchen**: Es öffnet sich der normale Buchungsdialog, vorbelegt
mit Betrag, Text und der Auslagennummer als Referenz. Sie wählen Aufwandskonto,
Geldkonto und ggf. Kostenstelle; die üblichen Regeln des Geschäftsjahres gelten.
Mit dem Speichern wird der Antrag *Ausgezahlt*. Benutzen Sie diesen Weg nicht für
eine Überweisung, die später im Kontoauszug auftaucht, sonst entsteht eine
Doppelbuchung.

**Kachel auf der Übersicht.** Solange Anträge weder ausgezahlt noch abgelehnt
oder zurückgezogen sind, zeigt die Übersicht die Kachel **Offene Auslagen** mit
Anzahl, Summe und der Aufteilung in „warten auf Freigabe", „zu überweisen" und „warten auf den Kontoumsatz".
*Ansehen* führt zu *Buchungen → Auslagen*.

**Historie.** Jeder Antrag führt eine Historie, die sich nur ergänzen lässt:
Einreichung, jede Freigabe (mit „1 von 2"), Ablehnung, Rückzug, Belege und die
Auszahlung, jeweils mit Person und Zeitpunkt. Die Einträge sind verkettet; wer
einen Eintrag nachträglich ändern würde, bricht die Kette. Das Mitglied sieht
Status, Zeitpunkte und Begründung, aber **nicht**, welche Verwalter
freigegeben haben. Verwalter, Buchhalter und Revisoren sehen die Namen.

**Mails.** Ein neuer Antrag geht per Mail an alle Verwalter (außer dem
Einreicher). Das Mitglied bekommt eine Mail bei der endgültigen Freigabe, bei
einer Ablehnung und bei der Auszahlung; Teilfreigaben lösen keine Mail aus.

**Ausschalten und Datenschutz.** Ausgeschaltet nimmt die App keine neuen Anträge
mehr an; bestehende bleiben sichtbar und lassen sich weiter bearbeiten. Ein
Mitglied mit unerledigten Anträgen lässt sich nicht anonymisieren (13.13);
nach der Anonymisierung ist die Erstattungs-IBAN gelöscht, der Beleg bleibt.

### 4.7 Rechnungen zur Zahlung einreichen

Projektverantwortliche bekommen Rechnungen, die der Verein bezahlen soll, zum
Beispiel für eine Saalmiete. Statt sie per Mail zu schicken, reichen sie
Rechnung, Vertrag und weitere Dokumente in der App ein. Der Verein prüft und
überweist **direkt an den Rechnungssteller**. Was jemand schon selbst bezahlt
hat, gehört dagegen in die Auslagen (4.6).

**Einschalten (Verwalter).** *Nextcloud-Einstellungen → Vereinsbuchhaltung →
Auslagenerstattung*, Karte **Rechnungen einreichen**: Schalter, die **Gruppen und
Nutzer**, die einreichen dürfen, und die Zahl der nötigen Freigaben (ab Werk 1).
Nextcloud fragt beim Speichern nach Ihrem Passwort. Die Funktion ist unabhängig
von der Auslagenerstattung und ab Werk aus.

- Die Ausgewählten brauchen **keine Rolle und keinen Mitgliedseintrag**. Sie
  sehen nur das Formular und ihre eigenen Einreichungen, nichts aus der
  Buchhaltung.
- Auch Verwalter und Buchhalter reichen nur ein, wenn sie ausgewählt sind.
- Niemand gibt die eigene Rechnung frei. Für eine Freigabe braucht es deshalb
  mindestens zwei Verwalter.

**Einreichen.** Unter *Mein Bereich → Rechnungen* genügen **Dokument und
Projekt**. Freiwillig sind Kostenstelle, Bemerkung, Betrag, Fälligkeit,
Rechnungssteller, Rechnungsdatum und IBAN. Die Liste zeigt zu jeder Rechnung den
Stand: *wartet auf Freigabe*, *wird überwiesen*, *Überweisung ist unterwegs* oder
*Bezahlt* mit Datum. Bis zur ersten Freigabe lassen sich Dokumente nachreichen und
die Rechnung zurückziehen.

**Angaben ergänzen (Buchhalter, Verwalter).** Die Rechnung erscheint unter
*Buchungen → Auslagen* mit der Kennzeichnung *Rechnung*. **Angaben bearbeiten**
zeigt das Dokument direkt neben den Feldern, sodass sich die Angaben abschreiben
lassen. Bei mehreren Dokumenten wechseln die Knöpfe mit den Dateinamen die Anzeige;
auf dem Smartphone öffnen Links die Dokumente im neuen Tab. Nötig sind:

- vor der Freigabe Betrag, Rechnungssteller und Rechnungsdatum,
- vor der Überweisung die IBAN.

Jede Änderung steht mit altem und neuem Wert und Namen im Verlauf. Ändern sich
Betrag, Rechnungssteller oder Rechnungsdatum nach der Freigabe, **verfallen die
Freigaben**. Eine neue IBAN lässt sie bestehen; der Überweisungsdialog sagt dann,
wer sie wann eingetragen hat. Nach der Überweisung sind die Angaben gesperrt.

**Freigeben (Verwalter).** Wie bei den Auslagen. Wer die Angaben ergänzt hat, darf
auch freigeben. Hat sich die Rechnung geändert, seit Sie sie geöffnet haben, lehnt
die App die Freigabe ab und zeigt den neuen Stand.

**Überweisen.** Der Filter **Zu überweisen** ist die Arbeitsliste: alle
freigegebenen Rechnungen und Auslagen, die frühesten Fälligkeiten zuerst, mit
Gesamtsumme und den überfälligen in Rot. **Überweisen** öffnet den Girocode und
die Dokumente. Vergleichen Sie Empfänger und IBAN mit dem Dokument. Im
Verwendungszweck stehen die Rechnungsnummer des Rechnungsstellers und unsere
Nummer, nicht das Projekt. Danach steht die Rechnung unter **Wartet auf
Kontoumsatz**, bis Sie den Umsatz wie in 4.6 zuordnen; die gewünschte Kostenstelle
ist dabei vorbelegt. Alle Dokumente hängen danach an der Buchung.

**Mails.** Eine neue Rechnung geht an Verwalter und Buchhalter (außer dem
Einreicher). Wer eingereicht hat, bekommt eine Mail bei Freigabe, Ablehnung und
Bezahlung, sofern im Nextcloud-Konto eine Adresse steht.

**Ausschalten, Konten und Umzug.** Ausgeschaltet oder ohne Freischaltung kommt
nichts Neues herein; die eigenen Einreichungen bleiben lesbar. Wird ein
Nextcloud-Konto gelöscht, verfällt die Freischaltung, und die Rechnungen gehören
keinem Konto mehr. Die Liste der Freigeschalteten steht nicht in der Sicherung:
Wählen Sie sie nach einem Umzug neu aus.

---

## 5. Auswertungen verstehen

Alle Auswertungen beziehen sich auf den **im Header gewählten Zeitraum** –
das ist Ihr Geschäftsjahr, beim Kalenderjahr also z. B. „2026", bei einem
abweichenden Geschäftsjahr „2025/26" (Kapitel 8.1). „Alle Zeiträume" ist
ebenfalls möglich. Bestandskonten (Bank, Kasse) zeigen den kumulierten
Kontostand, Erfolgskonten (Einnahmen/Ausgaben) nur die Bewegung des
gewählten Zeitraums.

### 5.1 Übersicht (Dashboard)

KPI-Kacheln: **Einnahmen**, **Ausgaben**, **Ergebnis** des Zeitraums –
jeweils im Vergleich mit dem **vorherigen Zeitraum** (bei Semestern also
mit dem Semester davor, nicht mit „Jahr minus eins"). Dazu ein Hinweis auf
*nicht zugeordnete* Bankbuchungen („Jetzt zuordnen" springt direkt dorthin)
und ein monatliches Einnahmen-/Ausgaben-Diagramm. Es läuft über den
gewählten Zeitraum: bei einem Geschäftsjahr Oktober bis September beginnt
es im Oktober, bei einem Semester zeigt es sechs Balken. Das Dashboard ist
der erste Blick nach dem Login: stimmt alles grob?

### 5.2 Saldenliste

Tab **Berichte → Auswertung**. Listet alle Konten mit Soll, Haben und
Saldo – hierarchisch, optional inklusive Unterkonten. Hier sehen Sie auf
einen Blick, was im gewählten Zeitraum auf jedem Konto passiert ist. Auch
als CSV exportierbar.

### 5.3 Kontoauszug

Auf jedes Konto klicken (in der Saldenliste oder im Konten-Tab) zeigt den
**Kontoauszug**: jede Buchung mit laufendem Saldo und Saldovortrag vom
ersten Tag des gewählten Zeitraums. Ideal, um einen einzelnen Bank- oder
Kassenbestand gegen den Bankauszug abzugleichen.

**Sortieren.** Ein Klick auf eine Spaltenüberschrift (Nr., Datum,
Beschreibung, Gegenkonto, Soll, Haben, Saldo) sortiert die Tabelle danach, ein
zweiter Klick dreht die Richtung. Jede Zeile behält dabei ihren laufenden
Saldo aus der zeitlichen Reihenfolge, der Saldovortrag bleibt oben. Beim
Wechsel auf ein anderes Konto gilt wieder die zeitliche Reihenfolge.

**Kontenblatt exportieren.** Neben den Summen stehen **CSV** und **Drucken**:
Sie liefern das Kontenblatt des Kontos für den gewählten Zeitraum – mit
Saldovortrag, laufendem Saldo und Summenzeile, bei „inkl. Unterkonten" samt
der Buchungen der Unterkonten. *Drucken* öffnet eine druckfertige Seite in
einem neuen Tab (dort drucken oder als PDF speichern), etwa zum Abheften für
die Kassenprüfung. Exportiert wird immer in zeitlicher Reihenfolge.

Lange Kontonamen kürzt die Kontenliste links ab; beim Daraufzeigen erscheint
der vollständige Name.

**Buchung bearbeiten.** Fällt beim Durchsehen ein Fehler auf, korrigieren Sie
ihn an Ort und Stelle – ohne ins Journal zu wechseln und ohne sich die
Buchungsnummer zu notieren. Der Stift ✎ am Zeilenende öffnet denselben
Buchungsdialog wie der Reiter **Buchungen**: Buchungstext, Datum, Betrag,
beide Konten und die Umwandlung in eine Splittbuchung. Nach dem Speichern
aktualisiert sich der Auszug samt laufendem Saldo sofort.

Hängt ein **Beleg** an der Buchung, steht die Büroklammer 📎 daneben – ein
Klick zeigt ihn. Das gilt auch für die Kassenprüfung, die sonst nichts ändern
darf.

**Falsch zugeordnete Buchung umbuchen.** Soll sich nur die Kontozuordnung
ändern, geht das schneller als über den Buchungsdialog: hinter den drei
Punkten ⋮ am Zeilenende liegt *Umbuchen* (mobil: *„Falsch zugeordnet? Auf ein
anderes Konto umbuchen…"*), das die Kontoauswahl öffnet. Sind mehrere Seiten
beteiligt, wählen Sie zuerst, welche umgebucht werden soll – voreingestellt
ist das gerade geöffnete Konto, das Gegenkonto steht ebenfalls zur Wahl.
Im selben Menü liegt *Löschen*.

Dabei ändert sich **nur die Kontozuordnung dieser einen Seite**: Betrag,
Datum, Beschreibung, Belege und die Gegenseite bleiben unverändert, Soll und
Haben können also nicht auseinanderlaufen. Buchungen aus einem
abgeschlossenen Geschäftsjahr lassen sich nicht umbuchen, und jede Umbuchung
steht mit Herkunfts- und Zielkonto im **Änderungsprotokoll**.

### 5.4 Auswertungsgruppen

Tab **Berichte → Auswertungsgruppen**. Einnahmen, Ausgaben und das Ergebnis je
**Auswertungsgruppe** (z. B. Abteilungen, Projekte, Veranstaltungen) mit
Drilldown bis zu den einzelnen Buchungen. Namen lassen sich direkt hier
anpassen.

> **Eine Auswertungsgruppe fasst Konten zusammen – sie ist keine zweite
> Dimension der Buchung.** Jedes Konto gehört zu höchstens einer Gruppe; ein
> einzelner Betrag lässt sich deshalb nicht auf mehrere Gruppen verteilen.
> Wer 1.000 € für Trikots auf zwei Mannschaften aufteilen möchte, legt dafür
> zwei Konten an (am besten als Unterkonten eines gemeinsamen Kontos
> „Trikots"), ordnet jedes seiner Gruppe zu und teilt die Buchung mit
> **„Aufteilen…"** bzw. *Betrag aufteilen* darauf auf – siehe Kapitel 4.1. In
> der Saldenliste lassen sich die Unterkonten mit *inkl. Unterkonten* wieder
> zur Gesamtsumme zusammenziehen. Bis Version 0.28.0 hieß die
> Auswertungsgruppe „Kostenstelle"; der Begriff ist bewusst aufgegeben worden,
> weil eine Kostenstelle in der Kosten- und Leistungsrechnung genau jene
> zweite Dimension je Buchungszeile bezeichnet. Diese zweite Dimension gibt
> es inzwischen als eigene, zuschaltbare Funktion: mit **Kostenstellen**
> (Kapitel 5.8) verteilen Sie einen Betrag auf demselben Konto auf mehrere
> Mannschaften, ohne Unterkonten anzulegen.

Wie die App die Konten zu Auswertungsgruppen zusammenfasst, entscheidet der
**Auswertungsgruppen-Modus** (Auswahl „Gruppierung" in der Kopfzeile des Berichts,
nur Verwalter; weiter unten in diesem Kapitel beschrieben):

| Modus | Auswertungsgruppe ist … | Passt, wenn … |
|---|---|---|
| 2. Zahlengruppe der Kontonummer | die zweite Zahlengruppe, z. B. `111 51 2021` → `51` | der Kontenrahmen die Auswertungsgruppe in der Nummer trägt |
| Jedes Konto eine eigene | das Konto selbst | jedes Einnahmen-/Ausgabenkonto für sich ausgewertet werden soll |
| **Frei definierte Auswertungsgruppen** | die am Konto hinterlegte Auswertungsgruppe | die Auswertungsgruppe sich nicht aus der Kontonummer ergibt |

Der dritte Modus macht keine Annahme über den Kontenrahmen: Auswertungsgruppen
werden über den Button **„Auswertungsgruppen verwalten"** oben rechts im Bericht
**Berichte → Auswertungsgruppen** angelegt (Kürzel + Name) und Konten ihnen
ausdrücklich zugeordnet (nur Verwalter/Buchhalter, Moduswechsel selbst nur
Verwalter) – so lassen sich auch Konten mit ganz unterschiedlichen Nummern zu
einem Projekt bündeln. Zuordnen geht auf zwei Wegen:

- einzeln im **Konto-Dialog** (Tab Konten → Konto bearbeiten → *Auswertungsgruppe*);
  ein neues Unterkonto übernimmt die Auswertungsgruppe seines Überkontos,
- für viele Konten auf einmal im Dialog **„Auswertungsgruppen verwalten"**
  (ankreuzen, Auswertungsgruppe wählen, *Zuweisen*). Bei der Baumzeile
  „– nicht zugeordnet" öffnet der Button *Konten zuordnen* direkt denselben
  Dialog.

Angelegte Auswertungsgruppen erscheinen im Bericht auch dann, wenn ihnen noch kein
Konto zugeordnet ist – so fällt eine vergessene Zuordnung auf. Wird eine
Auswertungsgruppe gelöscht, verlieren ihre Konten nur die Zuordnung; **Buchungen
bleiben unverändert**, eine Auswertungsgruppe trägt selbst keine Beträge.

### 5.5 Geldkonten-Abstimmung

Im Dashboard und in der Auswertung: **Kontostand** (aus dem Journal) vs.
**offene** (noch nicht zugeordnete) Bankbuchungen. So erkennen Sie sofort:
„Mein Bankkontostand stimmt, aber es gibt noch X € unzugeordnete Umsätze,
die ich noch bearbeiten muss."

Führt der Verein mehr als ein Geldkonto, steht unter der Tabelle die
**Summe** über alle Geldkonten. Ist mindestens eines davon vom Geldbestand
abgewählt (siehe Kapitel 2.2), kommt darunter die Zeile *davon Geldbestand
(Kopfzeile)* – so ist zu sehen, wie die Zahl oben in der Kopfzeile zustande
kommt und welches Geld nicht darin steckt.

**Geldbestand in der Kopfzeile:** Rechts oben zeigt die App den
zusammengezählten Bestand **aller** Geldkonten, nicht nur eines. Führt der
Verein genau ein Geldkonto, steht dort weiterhin dessen Name. Die
Aufschlüsselung nach Konten erscheint als Tooltip, wenn die Maus auf der
Zahl steht; Screenreader lesen sie ohne Umweg mit vor.

Ob ein Geldkonto mit dem Kontoauszug der Bank übereinstimmt, prüft die
**Kontoabstimmung** (Kapitel 5.9).

### 5.6 Steuerliche Sphären

Gemeinnützige Vereine müssen ihre Einnahmen und Ausgaben in bis zu vier
steuerliche Sphären trennen. Davon hängt ab, ob Steuern anfallen und ob die
Gemeinnützigkeit selbst gefährdet ist. Die App hilft, diese Trennung
sichtbar zu machen – **sie ersetzt keine steuerliche Beratung.**

| Sphäre | Beispiele | Steuerlich |
|---|---|---|
| **Ideeller Bereich** | Mitgliedsbeiträge, echte Spenden, Zuschüsse ohne Gegenleistung | nicht steuerbar |
| **Vermögensverwaltung** | Zinsen, Mieteinnahmen aus Vereinsräumen, Erträge aus Geldanlagen | grundsätzlich nicht steuerbar |
| **Zweckbetrieb** | Eintritt zu Konzerten/Sportveranstaltungen, Kursgebühren | steuerbegünstigt trotz „Geschäft" |
| **Wirtschaftlicher Geschäftsbetrieb** | Vereinsgaststätte, Werbung mit Gegenleistung, Warenverkauf | grundsätzlich steuerpflichtig oberhalb der Freigrenze |

**Zuordnen:** Im Konto-Dialog (Tab Konten) gibt es das Feld „Steuerliche
Sphäre" – für alle Einnahmen-/Ausgaben-Konten (Geldkonten und Eigenkapital
sind ausgenommen). Für viele Konten auf einmal: Button **„Sphären zuordnen"**
oben rechts im Bericht **Berichte → „Sphären"** öffnet einen Dialog mit
Mehrfachauswahl und Namensvorschlägen (nur Verwalter/Buchhalter).

**Auswerten:** Tab Berichte → „Sphären" zeigt Einnahmen/Ausgaben/Ergebnis je
Sphäre inkl. eines Buckets „nicht zugeordnet" (dort öffnet der Button
*Konten zuordnen* direkt den Zuordnungsdialog). Der Kassenbericht enthält
denselben Abschnitt, die Mehrjahresübersicht eine zusätzliche Matrix.

> **Freigrenze wirtschaftlicher Geschäftsbetrieb:** aktuell 45.000 €
> Bruttoeinnahmen pro Jahr (§ 64 Abs. 3 AO, Stand seit 2020) – als Summe über
> alle wirtschaftlichen Aktivitäten zusammen. Wird sie überschritten, wird
> der **gesamte** wirtschaftliche Geschäftsbetrieb steuerpflichtig, nicht nur
> der übersteigende Teil. Das Dashboard zeigt eine Ampel (grün/gelb/rot),
> sobald es Einnahmen im wirtschaftlichen Geschäftsbetrieb gibt.

### 5.7 Rücklagen

Gemeinnützige Vereine dürfen (und sollen) einen Teil ihrer Mittel als
**Rücklage** zurücklegen, statt alles im selben Jahr auszugeben (§ 62 AO).
Die App unterscheidet drei Arten:

| Rücklagen-Art | Zweck |
|---|---|
| **Freie Rücklage** | allgemeine Reserve, gesetzlich begrenzt zulässig |
| **Zweckgebundene Rücklage** | für ein konkretes, noch nicht umgesetztes Vorhaben (z. B. „Rücklage Vereinsheim-Sanierung") |
| **Wiederbeschaffungsrücklage** | für den absehbaren Ersatz von Anlagegütern (z. B. Vereinsbus) |

**Einrichten:** Für die Rücklage wird ein eigenes **Eigenkapital-Konto**
angelegt (Tab Konten → Typ „Eigenkapital") und im Konto-Dialog die
gewünschte **Rücklagen-Art** ausgewählt.

**Zuweisen:** Es gibt dafür keinen eigenen Knopf – eine Rücklagenzuweisung
ist eine ganz normale Buchung im **Experten-Modus** (Kapitel 4.2): Soll das
Rücklage-Konto, Haben das Konto, von dem die Mittel kommen (meist das
allgemeine Eigenkapitalkonto).

**Auswerten:** Tab Berichte → „Rücklagen" zeigt den aktuellen Saldo je Art
sowie die beteiligten Konten – so ist auf einen Blick sichtbar, wie viel
bereits zurückgelegt wurde.

### 5.8 Kostenstellen (optional)

Mit **Kostenstellen** ordnen Sie einen einzelnen Betrag einer Abteilung,
Mannschaft oder einem Projekt zu – auch anteilig. Das klassische Beispiel:
1.000 € für Trikots auf dem Konto „Ausrüstung", davon 600 € für die Senioren
und 400 € für die A-Junioren. Es bleibt **eine** Buchung auf **einem** Konto;
ein eigenes Konto je Mannschaft ist dafür nicht nötig.

Die Funktion ist **ab Werk ausgeschaltet**. Wer sie nicht braucht, sieht von
ihr nichts.

**Drei Begriffe, drei Fragen:**

| Begriff | Beantwortet | Hängt an |
|---|---|---|
| **Sphäre** (Kapitel 5.6) | Wie ist der Betrag steuerlich einzuordnen? | dem Konto |
| **Auswertungsgruppe** (Kapitel 5.4) | Welche Konten gehören für den Bericht zusammen? | dem Konto |
| **Kostenstelle** | Für welche Abteilung, Mannschaft, welches Projekt war das Geld? | dem einzelnen Betrag einer Buchung |

Kostenstellen haben keine steuerliche Bedeutung und ersetzen die Sphären
nicht.

**Einschalten:** *Einstellungen → Vereinsbuchhaltung → Kostenstellen →
Kostenstellen aktivieren* (nur Verwalter). Der Schalter wirkt sofort.

**Anlegen:** Tab **Berichte → Kostenstellen → Kostenstellen verwalten**. Jede
Kostenstelle hat ein Kürzel (höchstens acht Zeichen, z. B. `SEN`) und einen
Namen. Eine Kostenstelle, der schon Beträge zugeordnet sind, lässt sich nicht
löschen, aber **deaktivieren**: Sie steht dann beim Buchen nicht mehr zur
Auswahl, ihre bisherigen Beträge bleiben im Bericht.

**Zuordnen beim Buchen:** Im Buchungsdialog erscheint unter dem Buchungstext
das Feld **Kostenstelle**, sobald ein Einnahmen- oder Ausgabenkonto gewählt
ist. Die Angabe ist immer freiwillig.

- Eine Kostenstelle wählen – der ganze Betrag der Zeile ist zugeordnet.
- **Auf mehrere verteilen…** – je Kostenstelle ein Betrag. Was Sie nicht
  verteilen, bleibt „ohne Kostenstelle"; das ist erlaubt. Mehr als den Betrag
  der Zeile können Sie nicht verteilen.
- Bei einer Aufteilung auf mehrere Gegenkonten (*Betrag aufteilen*) hat jede
  Zeile ihr eigenes Feld. Dasselbe gilt für **„Aufteilen…"** beim Zuordnen
  eines Bankumsatzes (Kapitel 4.1). Dort ist auch ein zweiter Weg zu „Auf
  mehrere verteilen…" möglich: dasselbe Konto in mehreren Zeilen, je
  Teilbetrag mit eigener Kostenstelle – gespeichert als eine Buchungszeile mit
  den Anteilen nebeneinander.

Geld-, Bestands- und Durchlaufkonten tragen keine Kostenstelle. Buchungen mit
Kostenstelle zeigen in der Buchungsliste ein kleines Etikett mit dem Kürzel
(bei mehreren z. B. „SEN +1"). Ändern Sie später den Betrag einer Zeile,
wandert eine einzelne Kostenstelle mit; eine Aufteilung auf mehrere bleibt
stehen und muss gegebenenfalls angepasst werden.

**Vorgabe an einer Importregel:** Eine Regel (Tab Buchungen → Regeln) kann
neben dem Gegenkonto eine Kostenstelle vorgeben. Greift die Regel beim
Import, wird der ganze Betrag dieser Kostenstelle zugeordnet; übernehmen
Sie den Vorschlag einer Regel in der Zuordnungsliste, gilt dasselbe. Ist
die Kostenstelle inzwischen inaktiv oder trägt das Gegenkonto keine
Kostenstelle, wird der Umsatz trotzdem zugeordnet, nur ohne Kostenstelle.
Eine Kostenstelle, auf die noch eine Regel zeigt, lässt sich nicht löschen.

**Rechnungen:** Im Rechnungseditor (Kapitel 15) hat jede Position neben dem
Erlöskonto das Feld **Kostenstelle**. Wird die Rechnung bezahlt – per
Bankumsatz oder bar –, verteilt die App den Erlös je Erlöskonto anteilig auf
die Kostenstellen der Positionen; Positionen ohne Kostenstelle bleiben
„ohne“, die Umsatzsteuer trägt keine. Bei Teilzahlungen wird jede Zahlung
für sich anteilig verteilt; über mehrere Teilzahlungen kann die Summe je
Kostenstelle deshalb um einen Cent je Zahlung vom Betrag der Position
abweichen. Kopie, Storno und wiederkehrende Rechnungen übernehmen die
Kostenstellen. Im Sammelimport meint die Spalte *Kostenstelle* bei
eingeschalteter Funktion diese Kostenstelle (Kürzel oder Name); eine Tabelle,
die dort noch Auswertungsgruppen nennt, meldet die Zeile dann als Fehler.
Eine Rabattposition mindert den Anteil ihrer Kostenstelle.

**Auslagen:** Der Dialog „Umsatz einer Auslage zuordnen“ hat unter dem
Aufwandskonto das Feld **Kostenstelle**; die Buchung der Auszahlung trägt
sie.

**Beiträge und SEPA-Einzug:** Jede Beitragsgruppe (Kapitel 13) kann eine
Kostenstelle als Vorgabe tragen. Beim Verbuchen einer Sammelgutschrift im
Bankabgleich ordnet die App den Beitrag jedes Mitglieds der Kostenstelle
seiner Gruppe zu – in einer Buchung, je Erlöskonto summiert; Beiträge aus
Gruppen ohne Vorgabe bleiben ohne. Dasselbe gilt für einen einzeln
zugeordneten Zahlungseingang. Eine Rücklastschrift nimmt den Erlös wieder
aus der Kostenstelle heraus, sofern der Einzug ihn ihr zugeordnet hatte; die
Bankgebühr gehört keiner. Die Vorgabe
gilt für Forderungen, die der Einzugszyklus aus einer Zuweisung erzeugt –
von Hand angelegte Forderungen haben keine Gruppe und bleiben ohne. Ist
die Kostenstelle inaktiv, wird ohne sie verbucht; die Verbuchung scheitert
daran nie.

**Kostenstelle verpflichtend:** Soll auf einem Konto möglichst jeder Betrag
eine Kostenstelle bekommen, setzen Sie im Kontodialog (Tab Konten → Konto
bearbeiten) den Schalter **Kostenstelle verpflichtend**. Er steht nur bei
Einnahmen- und Ausgabenkonten. Das Kennzeichen ist zunächst eine Erinnerung,
keine Sperre: Buchungs-, Zuordnen- und Aufteilen-Dialog zeigen an der Zeile
den noch nicht zugeordneten Betrag, speichern lässt sich trotzdem. Der Bericht führt oben
den Block **Pflichtkonten mit offenem Betrag** – dort stehen auch Beträge
aus automatisch erzeugten Buchungen, an die im Dialog niemand erinnert
wurde. Ein Klick auf das Konto führt zu den Buchungen. Wird ein solches
Konto später zum Bestands- oder Geldkonto, fällt das Kennzeichen weg.

**Pflichtangaben erzwingen:** Soll aus der Erinnerung eine Sperre werden,
schalten Sie in den Verwaltungseinstellungen bei den Kostenstellen
**Pflichtangaben erzwingen** ein. Dann lässt sich eine Buchung von Hand –
im Buchungsdialog, beim Zuordnen und Aufteilen eines Bankumsatzes und beim
Zuordnen einer Auslage – nur speichern, wenn jede verlangte Angabe den
ganzen Betrag der Zeile abdeckt; die Meldung nennt Konto, Angabe und den
noch offenen Betrag. Das gilt auch, wenn Sie eine ältere Buchung ohne die
Angabe im Buchungsdialog ändern – selbst wenn Sie dort nur den Text
anpassen; Belege anhängen und Kommentare über die Liste bleiben ohne die
Angabe möglich. **Automatische Buchungen bleiben ausgenommen:** Import-Regeln,
Einzüge, Rechnungszahlungen und Importe buchen weiter, damit kein
Kontoauszug und kein Einzug an einer fehlenden Angabe hängen bleibt – was
dabei offen bleibt, steht wie bisher unter *Pflichtkonten mit offenem
Betrag*. Eine deaktivierte Dimension wird nicht verlangt.

**Auswerten:** Tab **Berichte → Kostenstellen** zeigt je Kostenstelle die
Einnahmen und Ausgaben nach Konten und das Ergebnis, darunter den Block
**Ohne Kostenstelle** mit allem, was nicht zugeordnet ist. Die Gesamtsumme
am Ende ist dieselbe wie in den übrigen Berichten; der Bericht weist das
eigens aus („entspricht dem Ergebnis laut Kontensalden"). Ein Klick auf ein
Konto führt zu seinen Buchungen. Über **Drucken** und **CSV** gibt es den
Bericht druckfertig bzw. als Tabelle.

**Budget je Kostenstelle:** Ist im Kopfbereich ein Geschäftsjahr gewählt,
steht im Bericht der Knopf **Budget planen** (ab Rolle Buchhalter). Der
Dialog nimmt je Kostenstelle einen Planwert für die Einnahmen und einen für
die Ausgaben auf; gespeichert wird beim Verlassen des Feldes, ein leeres
Feld heißt „kein Plan“. Der Bericht stellt dann je Kostenstelle **Plan**,
**Ist** und **Abweichung** (Ist minus Plan) für Einnahmen, Ausgaben und
Ergebnis nebeneinander – auch für Kostenstellen, auf die noch nichts
gebucht wurde – und ebenso auf der Druckseite und in der CSV-Datei. Bei
„Alle Zeiträume“ gibt es keinen Plan. Ein Plan ist keine Buchung: er lässt
sich auch für ein abgeschlossenes Geschäftsjahr ändern und ändert keine
Summe. Das Budget je Kostenstelle ist unabhängig vom Finanzplan je Konto
(Kapitel 6). Ein Geschäftsjahr, das solche Planwerte trägt, lässt sich nicht
entfernen. Werden die Geschäftsjahre später umgestellt, wandern diese
Planwerte nicht mit und sind neu einzugeben.

Der Journal-Export (CSV) bekommt bei eingeschalteter Funktion eine
zusätzliche letzte Spalte **Kostenstellen**, z. B. `SEN 600,00 | AJU 400,00`.
Die bisherigen Spalten bleiben an ihrer Stelle. Gibt es weitere Dimensionen,
kommt je Dimension eine eigene Spalte dazu (siehe unten).

**Weitere Dimensionen:** Eine Kostenstelle beantwortet *wer*: Welche
Abteilung oder Mannschaft hat das Geld ausgegeben oder eingenommen? Manchmal
brauchen Sie eine zweite, davon unabhängige Frage: *wofür*? Dafür legen Sie
eine weitere **Dimension** an – zum Beispiel **Kostenträger**. Eine Dimension
ist eine zusätzliche Zuordnung für jeden Betrag, mit eigenen Einträgen und
unabhängig von den Kostenstellen. „Dimension“ ist nur das Wort für den
Oberbegriff, wenn Sie eine anlegen oder umbenennen. Überall sonst zeigt die
App den Namen, den Ihr Verein vergeben hat – „Kostenstelle“, „Kostenträger“.

**Beispiel Sommerfest:** Das Sommerfest 2026 soll sich über alle Abteilungen
hinweg auswerten lassen. Sie legen die Dimension „Kostenträger“ an und darin
den Eintrag „Sommerfest 2026“. Dann buchen Sie:

| Buchung | Kostenstelle (wer) | Kostenträger (wofür) |
|---|---|---|
| Fahrzeugmiete | Allgemein | Sommerfest 2026 |
| Tombolapreise | Jugend | Sommerfest 2026 |

Die Auswertung nach Kostenträgern zeigt, was das Fest insgesamt gekostet hat.
Die Auswertung nach Kostenstellen zeigt, was die Jugend über alle Vorhaben
hinweg ausgegeben hat. Beide Zuordnungen gelten für denselben Betrag; die
Summen aller Dimensionen dürfen also den Betrag übersteigen – 100 € können
zugleich ganz zur Jugend und ganz zum Sommerfest gehören. Die Grenze gilt je
Dimension für sich: Innerhalb einer Buchungszeile dürfen die Beträge einer
Dimension zusammen höchstens den Betrag der Zeile ergeben.

**Anlegen, umbenennen, deaktivieren, löschen:** Tab **Berichte →
Kostenstellen → Kostenstellen verwalten**. Dort legt **Weitere Dimension
anlegen** eine neue an: Sie geben die Bezeichnung in der Mehrzahl und in der
Einzahl ein (je höchstens 64 Zeichen), z. B. „Kostenträger“ und
„Kostenträger“ oder „Budgetjahre“ und „Budgetjahr“. Jede Dimension hat einen
eigenen Block mit ihren Einträgen, die Sie wie Kostenstellen anlegen und
pflegen. Eine Dimension lässt sich **umbenennen**, mit **Nach oben** und
**Nach unten** in der Reihenfolge verschieben und **deaktivieren**.
**Löschen** geht nur, solange sie noch keinen Eintrag hat; sonst deaktivieren
Sie sie. Auch die Dimension „Kostenstellen“ lässt sich umbenennen und
deaktivieren, aber nicht löschen. Deaktivieren Sie die erste Dimension
(„Kostenstellen“), fallen damit auch alle Vorgaben weg – aus Importregeln,
Rechnungspositionen, Beitragsgruppen und dem Sammelimport. Eine Dimension
bleibt immer aktiv: Die letzte aktive lässt sich weder deaktivieren noch
löschen.

**Zuordnen beim Buchen:** Im Buchungsdialog erscheint je aktiver Dimension ein
eigenes Feld, beschriftet mit dem Namen der Dimension. Es verhält sich wie das
Kostenstellenfeld: eine Auswahl ordnet den ganzen Betrag der Zeile zu,
**Auf mehrere verteilen…** teilt ihn auf. Jede Dimension hat ihren eigenen
Rest „ohne …“. Dasselbe gilt für **Aufteilen…** beim Bankumsatz und für den
Dialog der Auslagen. In der Buchungsliste trägt die Zeile je Dimension ein
Etikett.

**Auswerten:** Gibt es mehr als eine Dimension, steht im Bericht über den
Zahlen das Feld **Auswertung nach**. Es nennt auch deaktivierte Dimensionen,
denn ihre bisherigen Zuordnungen bleiben auswertbar. Sie wählen die
Dimension; Überschriften, Budget, Druck und CSV folgen der Auswahl. Im Tab Berichte heißt der Eintrag
dann **Kostenstellen und Dimensionen**. Die Journal-Exportdatei (CSV) bekommt
je Dimension eine eigene letzte Spalte, benannt nach der Dimension.

**Vorgaben und Pflicht je Dimension:** Importregeln (und ihre Teile),
Rechnungspositionen und Beitragsgruppen geben je aktiver Dimension einen Wert
vor. Im Formular steht dafür je Dimension ein eigenes Auswahlfeld, beschriftet
mit dem Namen der Dimension. Beim Bankimport bucht eine passende Regel den
ganzen Betrag auf jeden nutzbaren Wert; die Zahlung einer Rechnung verteilt
sich je Dimension auf die Positionen, und der Einzug nimmt die Vorgaben der
Beitragsgruppe. In den Listen stehen die Kürzel mit „ · “ getrennt, die Spalte
heißt bei mehreren Dimensionen **Vorgaben**. Ist eine Dimension oder ein Wert
inzwischen deaktiviert, zeigt das Formular die Vorgabe als „Kostenträger:
SOFE (deaktiviert)“ mit **Entfernen**; automatische Wege lassen sie still
weg, die Vorgabe selbst bleibt gespeichert.

Im **Sammelimport** von Rechnungen hat jede weitere Dimension eine eigene
Spalte, erkannt an der Bezeichnung in Einzahl oder Mehrzahl (z. B.
*Kostenträger*). Die Spalte *Kostenstelle* gilt immer für die erste Dimension,
auch nach deren Umbenennung; zusätzlich erkennt der Import die erste Dimension
an ihrer neuen Bezeichnung. Heißt eine Dimension wie eine feste Spalte oder
deren Alias, bekommt sie keine Spalte; tragen zwei Dimensionen dieselbe
Überschrift, gilt die erste.

Im **Kontodialog** gibt es je aktiver Dimension den Schalter
**{Dimension} verpflichtend**. Der Buchungsdialog zeigt den Hinweis in der
jeweiligen Dimension, und der Bericht einer Dimension führt unter
*Pflichtkonten mit offenem Betrag* die Konten auf, die diese Dimension
verlangen. „… verpflichtend“ ist eine Erinnerung, kein Schloss: Das Speichern
bleibt auch ohne Wert möglich – es sei denn, die Einstellung
**Pflichtangaben erzwingen** ist eingeschaltet (siehe oben); sie gilt für
jede Dimension, die ein Konto verlangt.

**Weitere Regeln:** Die Dimensionen sind in dieser Ausbaustufe bewusst einfach
gehalten.

- **Einträge lassen sich nicht in eine andere Dimension verschieben.** Legen
  Sie sie in der richtigen Dimension an.
- **Kürzel sind über alle Dimensionen eindeutig.** Dasselbe Kürzel kann nicht
  in zwei Dimensionen vorkommen.
- Es gibt **höchstens 6 Dimensionen**.
- Eine Dimension, die schon Einträge hat, lässt sich **nicht löschen**,
  sondern nur deaktivieren. Eine **deaktivierte** Dimension zeigt beim Buchen
  kein Feld mehr; was ihr schon zugeordnet ist, bleibt bestehen und im Bericht.
  Diese Zuordnungen lassen sich am Buchungsdialog **entfernen**, aber nicht
  neu hinzufügen.

**Wieder ausschalten:** Feld, Etikett, Bericht und Exportspalte verschwinden.
Die gespeicherten Zuordnungen bleiben erhalten – auch wenn Sie in der
Zwischenzeit Buchungen bearbeiten – und erscheinen wieder, sobald Sie die
Funktion erneut einschalten. Nur wer an einer Zeile das Konto oder den Betrag
ändert, während die Funktion aus ist, verliert die Zuordnung dieser Zeile.

**Alle Daten löschen** (Kapitel 12.1) entfernt auch die Kostenstellen, die
weiteren Dimensionen, ihre Zuordnungen sowie die Vorgaben und Pflichtdimensionen.

### 5.9 Kontoabstimmung: Geldkonto gegen den Kontoauszug prüfen

Stimmt das Geldkonto in der App mit dem überein, was die Bank ausweist? Die
**Kontoabstimmung** vergleicht einen Kontoauszug Zeile für Zeile mit den
Bewegungen eines Geldkontos und zeigt, was nicht zusammenpasst – etwa eine
doppelt erfasste Buchung oder einen Umsatz, der nie in der App angekommen
ist. Sie ist die Prüfung, die Kassenprüfer am Jahresende verlangen, und sie
steht allen ab der Rolle Revisor offen.

**Es wird nur verglichen.** Der Auszug wird weder importiert noch
gespeichert; Buchungen und Bankumsätze bleiben, wie sie sind. Zum Einlesen
von Umsätzen dient weiter der Import (Kapitel 3.2). Auch eine PayPal-Datei
lässt sich abgleichen: Die Salden stammen aus der Spalte „Guthaben", und nur
Geldkonten mit passender PayPal-Adresse nehmen die Datei an (Kapitel 3.2).

**So geht es:**

1. Reiter **Konten** → das Geldkonto anklicken → **Kontoabstimmung**.
2. **Datei wählen**: den Kontoauszug aus dem Onlinebanking, in denselben
   Formaten wie beim Import (CSV-CAMT, CAMT.053, MT940, PayPal-CSV). Der Abgleich
   startet sofort.
3. Optional den Zeitraum mit **Von** und **Bis** einengen und erneut
   **Abgleichen**. Ohne Angabe gilt der Zeitraum des Auszugs; über ihn
   hinaus reicht der Vergleich nie – ein weiter gefasster Zeitraum wird auf
   den ersten und letzten Buchungstag des Auszugs begrenzt.

Enthält der Auszug mehrere Konten, zählen nur die Zeilen des gewählten
Geldkontos; maßgeblich ist dessen IBAN (Kapitel 2.2). Gehört der Auszug zu
einem anderen Konto, sagt die Meldung, welche IBAN in der Datei steht.
Nennt der Auszug kein Konto oder trägt das Geldkonto keine IBAN, gilt er
für das gewählte Konto.

**Was das Ergebnis zeigt:**

| Liste | Bedeutung | Typische Ursache |
|---|---|---|
| **Zu viel in der App** | Bewegungen auf dem Konto, die der Auszug nicht kennt | doppelt gebucht, falsches Geldkonto, falscher Betrag oder Tag |
| **Fehlt in der App** | Zeilen des Auszugs ohne Buchung und ohne Bankumsatz | Auszug nicht importiert, Umsatz verworfen, Barbewegung vergessen |
| **Zeitlich verschoben** | Zeilen mit Gegenstück, das aber außerhalb des Zeitraums gebucht ist | Buchung über den Monats- oder Jahreswechsel hinweg |

Als Bewegung der App zählen die Buchungen auf dem Geldkonto **und** die noch
nicht zugeordneten Bankumsätze dieses Kontos – ein importierter, aber noch
nicht zugeordneter Umsatz gilt also nicht als fehlend. Der Eröffnungssaldo
(Kapitel 2.3) ist keine Bewegung, sondern Anfangsbestand. Aus „Zu viel in der
App" führt **Zur Buchung** in die Buchungsliste des Tages, **Zum Umsatz** zu
den noch zuzuordnenden Bankumsätzen.

**Datumstoleranz:** Bank und Buchung tragen nicht immer denselben Tag
(Buchungstag, Wertstellung, Belegdatum). Die Toleranz – ab Werk 3 Tage,
höchstens 10 – erlaubt diesen Abstand. Gleicher Betrag am selben Tag hat
stets Vorrang.

**Saldenprüfung:** Trägt der Auszug Salden (MT940, CAMT.053, CSV mit
Saldospalte), stellt die App Anfangs- und Endsaldo der Bank dem eigenen
Stand gegenüber. „App" ist der Kontostand laut Buchungen zuzüglich der noch
nicht zugeordneten Bankumsätze; die Differenz ist App − Bank. Darunter
steht, wie sich die Differenz am Ende zusammensetzt: Differenz am Anfang,
zu viel, fehlend, verschoben. Bleibt ein **nicht erklärter Rest**, passen
Zeilen und Salden des Auszugs nicht zusammen – die App nennt dann die
Stellen, an denen die Salden des Auszugs nicht lückenlos aufgehen (meist
fehlen Zeilen). Eine Differenz schon am Anfang weist auf einen falschen
Eröffnungssaldo (Kapitel 2.3) oder einen Fehler vor dem Zeitraum hin.
Auszüge ohne Salden werden nur zeilenweise verglichen.

**Als CSV herunterladen** sichert das Ergebnis, etwa für die Kassenprüfung.

> **Nicht verwechseln:** Die *Geldkonten-Abstimmung* (Kapitel 5.5) zeigt nur,
> wie viel an Bankumsätzen noch nicht zugeordnet ist. Der *Bankabgleich* des
> Beitragseinzugs (Kapitel 13.10) verbucht Lastschriften und
> Rücklastschriften. Die Kontoabstimmung prüft dagegen, ob Konto und
> Kontoauszug übereinstimmen – und ändert nichts.

---

## 6. Finanzplan (Budget)

Tab **Berichte → Finanzplan**. Für jedes Einnahmen- und Ausgabenkonto
lässt sich ein **Planbetrag** je Zeitraum eintragen – bei einer
Semester-Regel also je Semester. Die App zeigt daneben den **Ist-Wert** und
die farbige **Abweichung** – so sehen Sie frühzeitig, ob z. B. die
Versicherungen über dem Plan liegen.

**Planen auf Ober- und Unterkonten.** Der Finanzplan folgt der
Kontenhierarchie (Überkonto im Kontenplan). Oft wird auf einem
Sammelkonto geplant („544 01 Mitgliedsbeiträge", 50.000 €), gebucht aber
auf dessen Unterkonten („544 01 02 Dachverband"). Deshalb gilt:

- **Ist und Differenz schließen alle Unterkonten ein.** Das Sammelkonto
  zeigt die Summe seiner Unterkonten und vergleicht sie mit seinem Plan.
  Wurde zusätzlich direkt auf dem Sammelkonto gebucht, steht darunter
  „davon direkt …".
- **Je Zweig wird auf genau einer Ebene geplant.** Trägt ein Konto einen
  Planwert, sind die Planfelder seiner Ober- und Unterkonten gesperrt; sie
  zeigen stattdessen, auf welchem Konto der Plan liegt. Ein Oberkonto ohne
  eigenen Plan zeigt die Summe der Pläne darunter. Ein Planwert von 0 zählt
  nicht als Plan.
- **Aufklappen:** Beim Öffnen ist jeder Zweig bis zu dem Konto aufgeklappt,
  das den Plan trägt. Mit dem Pfeil vor dem Kontonamen, „Alle aufklappen"
  und „Alle zuklappen" sehen Sie mehr oder weniger Details.
- **Auffälligkeiten:** „überschritten" markiert Ausgaben über Plan, „ohne
  Plan" Buchungen auf Konten, für die weder dort noch auf einem Oberkonto
  geplant wurde. Ein eingeklapptes Konto mit solchen Buchungen darunter
  trägt „ungeplant darunter". Der Schalter **Nur Auffälligkeiten** blendet
  alles andere aus. Mindereinnahmen gelten bewusst nicht als
  Auffälligkeit – im laufenden Jahr sind sie der Normalfall; die Farbe der
  Differenz zeigt sie trotzdem.
- **Plankonflikt:** Stammen Planwerte aus der Zeit vor dieser Regel und
  liegen in einem Zweig auf mehreren Ebenen, weist ein Hinweis darauf hin
  und die Summen zählen beide. Setzen Sie einen der Werte auf 0.
- **Drucken / PDF:** Der Soll-Ist-Vergleich lässt sich als druckfertige
  Seite für den Vorstand öffnen – bis zur Planungsebene, bis zu einer
  festen Ebene oder mit allen Unterkonten.
- **Vergleich mit dem Vorjahr:** Über der Tabelle wählen Sie unter
  **Vergleich mit** einen anderen Zeitraum – vorbelegt ist der Zeitraum
  davor – und ob mit dessen **Ist** oder dessen **Plan** verglichen wird.
  Drei Spalten zeigen dann den Vergleichswert, die Veränderung Δ (Plan
  minus Vergleichswert, eine Erhöhung ist also positiv) und Δ in Prozent;
  auch die Summenkacheln nennen den Vergleich. Grün heißt mehr Einnahmen
  oder weniger Ausgaben. Unter einem Planposten steht nur der
  Vergleichswert, verglichen wird beim Planposten. Druckansicht und
  CSV-Export übernehmen den gewählten Vergleich (gedruckt wird dann im
  Querformat, im CSV stehen die drei Spalten am Ende). Inaktive Konten
  bleiben mit ihrem Vergleichswert sichtbar, tragen „nicht mehr aktiv"
  und bekommen kein Planfeld mehr.

- **Notiz je Planzahl:** Herleitung festhalten, z. B. „40 Mitglieder ×
  25 €". Macht den Plan nachvollziehbar und bei der MV verteidigbar.
- **Plan-Stände (Snapshots):** Den kompletten Plan als benannten, datierten
  Stand einfrieren – typischerweise „Beschluss MV". Später lässt sich der
  eingefrorene Stand mit dem aktuellen Plan vergleichen, etwa wenn der
  Plan im Laufe des Jahres angepasst wurde.

**Ist aus einem Dimensionswert („Ist aus“).** Manche Pläne folgen nicht
dem Buchungsdatum, sondern einem Projekt oder Budgetjahr. Beispiel: Ein
Zuschuss von 96.000 € wird am 01.07.2027 gezahlt und deckt Juli 2027 bis
Juni 2028; je 48.000 € ordnen Sie den Werten „2027“ und „2028“ der Dimension
„Budgetjahr“ zu (Kapitel 5.8). Die Schlussabrechnung für 2028, die erst im
März 2029 bezahlt wird, gehört trotzdem zu „2028“. Damit der Finanzplan
„Budgetjahr 2028“ so zeigt, wählen Sie neben **Vergleich mit** das Feld
**Ist aus**:

- **Auswahl:** Vorbelegt ist „Buchungen des Zeitraums“. Zur Wahl stehen alle
  Werte aller Dimensionen, beschriftet mit „Dimension: Code Name (alle
  Buchungszeiträume)“; inaktive Werte tragen „(inaktiv)“. Das Feld
  erscheint nur, wenn Kostenstellen bzw. Dimensionen eingeschaltet sind und
  Werte existieren. Ein Wechsel des Zeitraums stellt die Auswahl auf
  „Buchungen des Zeitraums“ zurück.
- **Was „Ist“ dann bedeutet:** Es zählen alle Beträge, die dem gewählten
  Wert zugeordnet sind, **unabhängig vom Buchungsdatum** – nur auf
  Einnahmen- und Ausgabenkonten, ohne Eröffnungsbuchungen. Der **Plan**
  bleibt der Plan des gewählten Zeitraums. Es sind zugeordnete Beträge, keine
  Kassenzahlen des Zeitraums: Eine Zahlung vom 01.07.2027 kann je zur Hälfte
  in „2027“ und „2028“ stehen.
- **Kein Vergleich:** In diesem Modus ist **Vergleich mit** abgeschaltet.
  Die Überschrift nennt die Quelle („Ist aus Budgetjahr: 2028, alle
  Buchungszeiträume“); CSV-Export und Druckansicht benennen sie ebenfalls.
- **Nicht zugeordnet:** Unter der Tabelle zeigt der Block „Nicht zugeordnet
  (gebucht im Zeitraum)“ die Buchungszeilen auf Einnahmen- und
  Ausgabenkonten, die im gewählten Zeitraum gebucht sind, deren Betrag aber
  keinem (oder nur teilweise einem) Wert **dieser Dimension** zugeordnet ist.
  Sie fehlen also im „Ist“ oben. Eine Zuordnung zu einem **anderen** Wert
  derselben Dimension gilt als erledigt – diese Zeilen erscheinen hier nicht.
  Der Block nennt Summen für Einnahmen und Ausgaben, lässt sich je Konto bis
  zu den Buchungszeilen aufklappen und bietet die Zeilen als CSV-Download an.
  Sind alle Buchungen zugeordnet, steht dort „Alle Buchungen des Zeitraums
  haben eine Zuordnung in „Dimension“.“

---

## 7. Berichte, Exporte und der Kassenbericht

### 7.1 CSV-Exporte

In den Tabs **Buchungen** und **Berichte** gibt es jeweils
Download-Buttons (Pfeil-nach-unten-Symbol):

- **Journal** (alle Buchungssätze des gewählten Zeitraums)
- **Saldenliste**
- **Einnahmen-/Ausgaben-Übersicht**
- **Soll-Ist-Vergleich** (Finanzplan, inkl. Notizen; mit Spalte „Ebene"
  für die Gliederung in Excel, Plan/Ist je Konto und über die Unterkonten
  summiert sowie den Auffälligkeiten als Text)
- **Mehrjahresübersicht** (Matrix: Erfolgsrechnung + Vermögen + Auswertungsgruppen
  + steuerliche Sphären über alle Zeiträume)

Die CSV-Dateien eignen sich für die Weitergabe an Steuerberatung oder
Kassenprüfung oder für die eigene Analyse in Excel. Format: Semikolon-
getrennt, UTF-8 mit BOM (Excel-tauglich), deutsches Zahlenformat.

> **Die Dateinamen tragen die Bezeichnung des Zeitraums**, nicht mehr eine
> Jahreszahl: `journal_2025-26.csv` statt `journal_2025.csv` (der
> Schrägstrich aus „2025/26" wird zum Bindestrich, weil er in Dateinamen
> nichts zu suchen hat). Dasselbe gilt für das Beleg-ZIP (Kapitel 9.2).

> **Splittbuchungen im Journal-Export:** Eine Buchung, deren Betrag auf
> mehrere Gegenkonten verteilt ist, belegt dort mehrere Zeilen – jede mit
> derselben Buchungsnummer und ihrem Teilbetrag. So weist ein Journal
> Splittbuchungen üblicherweise aus; die Summe der Zeilen ergibt den
> Buchungsbetrag.

> **Mehrjahres-Trend als Diagramm:** In Berichte → Auswertung zeigt ein
> Liniendiagramm Einnahmen, Ausgaben und Ergebnis über alle Zeiträume – auf
> einen Blick statt als Tabelle. Praktisch für die Präsentation vor dem
> Vorstand oder der Mitgliederversammlung.

### 7.2 Kassenbericht (druckfertig)

Tab **Berichte → Auswertung** → Button **„Kassenbericht"** (nur bei
gewähltem Zeitraum). Öffnet eine eigene, druckoptimierte Seite mit:

- Vereinsname, Bezeichnung des Geschäftsjahres (z. B. „2025/26") und
  Erstellungsdatum
- **Vermögensübersicht** der Geldkonten (Bestand am ersten und am letzten
  Tag des Geschäftsjahres sowie Veränderung). Die Spalten nennen die
  echten Stichtage: bei einem Geschäftsjahr Oktober bis September also
  *Bestand 01.10.2025* und *Bestand 30.09.2026* statt 01.01./31.12.
- **Einnahmen-/Ausgaben-Rechnung** nach Konten mit Summen und Ergebnis
- **Soll-Ist-Vergleich**, sofern Planwerte existieren – bis zur
  Planungsebene: Ein Konto mit Plan zeigt Plan und Ist einschließlich aller
  Unterkonten, Auffälligkeiten sind wie im Finanzplan-Druck markiert
- **Vollständigkeitshinweis** (Buchungszahl, Nummernkreis,
  Lücken-/Dublettenprüfung)
- **Abschlussvermerk** („abgeschlossen am … von …" bzw. „noch nicht
  abgeschlossen")
- Unterschriftszeilen für Schatzmeister/in und Kassenprüfer/in

Drucken oder „Als PDF speichern" über den Browser (**Strg+P** bzw. **⌘+P**
auf dem Mac). Dieser Bericht ist das Dokument für die
Mitgliederversammlung.

Daneben lädt **„PDF"** denselben Bericht als fertige PDF-Datei herunter
(auf dem Handy im Menü *Weitere Exporte* als **„Kassenbericht (PDF)"**):
mit Kopf- und Fußzeile, „Seite x von y", Tabellenköpfen, die sich auf jeder
neuen Seite wiederholen, und Unterschriftsfeldern („Ort, Datum") für
Schatzmeister/in und Kassenprüfer/in, die nie vom Vollständigkeitshinweis
getrennt werden. Die Datei ist PDF/A und eignet sich zum Ablegen. Beim
Abschluss eines Geschäftsjahres kann die App sie selbst ablegen (Kapitel 8.2).

### 7.3 Kurzbericht für Vorstandssitzungen (druckfertig)

Tab **Berichte → Auswertung** → Button **„Kurzbericht"**. Anders als der
Kassenbericht (Kapitel 7.2, immer ein ganzes Geschäftsjahr) bezieht sich der
Kurzbericht auf einen frei wählbaren **Zeitraum „seit …"** – typischerweise
seit der letzten Vorstandssitzung. Die App merkt sich das zuletzt gewählte
Datum geräte-lokal als Vorschlag für das nächste Mal.

Inhalt: Kontostände der Geldkonten zum Stichtag und heute, Bewegungen seit
dem Stichtag (Einnahmen/Ausgaben/Ergebnis) sowie eine kurze
Finanzplan-Kurzfassung des laufenden Zeitraums (Plan vs. bisheriges Ist). Ist
unter *Nextcloud-Einstellungen → Vereinsbuchhaltung → Verein* (Kapitel 2.6) ein Logo und eine Akzentfarbe
hinterlegt, erscheinen beide automatisch im Kopf des Berichts.
Wie beim Kassenbericht: Drucken oder „Als PDF speichern" über den Browser.

### 7.4 Gliederungsbericht nach Vorlage (druckfertig)

Tab **Berichte → Gliederung**. Derselbe Plan und dieselben Buchungen wie im
Finanzplan, aber gegliedert nach einer **Vorlage** – etwa so, wie ein
Zuwendungsgeber den Haushaltsplan oder Verwendungsnachweis sehen möchte, oder
so, wie der Vorstand sehen will, was die Projekte den Verein kosten.

**Zwei Standardvorlagen** legt die App beim ersten Öffnen des Reiters an:

- **Haushaltsplan nach Titelgruppen (Zuwendungsgeber):** zuerst die
  Einnahmen, dann die Ausgaben; darin jeweils der ideelle Bereich nach
  Kontenhierarchie und danach die Projekte je Auswertungsgruppe mit
  „Summe der Titelgruppe". Am Ende eine Zusammenfassung nach Hauptgruppen
  (oberste Kontoebene). Spalten: Plan Vorjahr und Plan des gewählten
  Zeitraums; Plannotizen erscheinen als Erläuterung unter dem Konto.
- **Ergebnis je Bereich und Projekt:** der ideelle Bereich mit Einnahmen,
  Ausgaben und Ergebnis, danach je Projekt Einnahmen, Ausgaben und
  Differenz und zuletzt der Saldo – so ist auf einen Blick zu sehen, was der
  Verein aus eigenen Mitteln für seine Projekte aufbringt. Spalten: Plan und
  Ist des Vorjahres und des gewählten Zeitraums.

Beide trennen den ideellen Bereich von den Projekten über die **Sphäre** der
Konten (Kapitel 5.6); Projekte sind die Auswertungsgruppen der Konten mit
Sphäre Zweckbetrieb (Kapitel 5.4). Ohne gepflegte Sphären steht alles unter
„Ohne Sphäre" – der Bericht weist darauf hin.

**Vorlagen anpassen.** Die Standardvorlagen sind gewöhnliche Vorlagen: Sie
lassen sich **bearbeiten**, **kopieren** und **löschen** (Rolle Buchhalter
oder Verwalter). Gelöschte Vorlagen kommen nicht von selbst zurück; über
**Weitere Aktionen → Standardvorlagen hinzufügen** legt die App beide in der
aktuellen Fassung erneut an – vorhandene Vorlagen bleiben dabei unberührt.
Mit **Neue Vorlage** beginnen Sie bei null: Das Gerüst zeigt alle Konten mit
Plan, Ist und Saldo und braucht nur noch einen Namen. Gibt es keine Vorlage,
bietet der Reiter beide Wege direkt an.

Der Dialog zum Anlegen und Bearbeiten hat vier Bereiche:

- **Allgemein:** Name, Plannotizen als Erläuterung, Gesamtzeile am Ende.
- **Struktur:** Abschnitte schränken die Konten nach Kontoart, Sphäre oder
  Gruppe ein und können weitere Abschnitte enthalten. Gliederungsebenen
  teilen die Konten eines Abschnitts weiter auf – nach Kontoart, Sphäre,
  Gruppe oder einzeln als Konto (als Baum, bis zur Planungsebene, bis zu
  einer festen Ebene oder vollständig). Mit ↑/↓ werden Abschnitte und Ebenen
  verschoben; rechts zeigt eine Vorschau das Gerüst des Berichts.
- **Spalten:** bis zu acht Spalten aus Plan, Ist oder „Ist − Plan", jeweils
  für den gewählten Zeitraum oder bis zu drei Zeiträume davor.
- **Gruppen:** Auswertungsgruppen umbenennen, mehrere zu einer Gruppe
  zusammenfassen oder einzelne Konten samt Unterkonten einer anderen Gruppe
  zuordnen – ohne Konten oder Auswertungsgruppen selbst zu ändern.

Ob eine Summenzeile eine **Summe** oder ein **Ergebnis** (Einnahmen −
Ausgaben) zeigt, ergibt sich von selbst: Sind an ihrer Stelle nur Einnahmen
oder nur Ausgaben erlaubt, ist es eine Summe, sonst ein Ergebnis.

**Nichts geht verloren:** Erfasst kein Abschnitt ein Konto mit Werten, steht
es am Ende unter „Nicht erfasste Konten", und ein Hinweis nennt es. Zählt ein
Konto in mehreren Abschnitten, wird es markiert. Die Gesamtzeile umfasst
immer alle Einnahmen und Ausgaben und stimmt mit dem Finanzplan überein.

**PDF** lädt den Bericht als fertige PDF-Datei herunter – mit Seitenzahlen,
auf jeder Seite wiederholtem Tabellenkopf und ab fünf Wertspalten automatisch
im Querformat. Der Dateiname lautet *Gliederungsbericht-<Vorlage>-<Zeitraum>.pdf*
(Umlaute werden umschrieben). Zur PDF-Datei der visuellen Ansicht siehe
Kapitel 7.5.

**Drucken / PDF** öffnet den Bericht als druckfertige Seite (ab fünf Spalten
im Querformat), **CSV** liefert dieselben Zeilen mit einer Spalte „Ebene" zum
Gliedern in der Tabellenkalkulation.

**Ist aus einem Dimensionswert:** Wie im Finanzplan lässt sich in der Ansicht
**Tabelle** das Ist aus einem Wert einer Dimension nehmen (z. B. „Budgetjahr
2028“) – über alle Buchungszeiträume und unabhängig vom Buchungsdatum. So
bleibt ein Haushaltsjahr auch über Periodengrenzen zusammen. Das Feld **Ist
aus** steht neben der Vorlagenauswahl und erscheint nur, wenn Kostenstellen
bzw. Dimensionen eingeschaltet sind und Werte existieren. Dann bleiben nur
die Spalten des gewählten Zeitraums (z. B. Plan, Ist, „Ist − Plan“); Ist und
Differenz kommen aus dem Wert; **Spalten früherer
Zeiträume entfallen**, ein Hinweis nennt, wie viele ausgeblendet sind. Der
Plan bleibt der des gewählten Zeitraums. Überschrift, Druckansicht, PDF und
CSV nennen die Quelle, und der Block **Nicht zugeordnet** erscheint wie im
Finanzplan (Kapitel 6). Die **visuelle Ansicht** bleibt beim Buchungs-Ist,
ebenso deren Druck und PDF. Ein Wechsel des Zeitraums stellt die Auswahl auf
„Buchungen des Zeitraums“ zurück.

### 7.5 Gliederungsbericht visuell: Plan gegen Ist

Tab **Berichte → Gliederung**, Schalter **Tabelle | Visuell** neben der
Vorlagenauswahl. Die visuelle Ansicht zeigt dieselbe Vorlage als Kennzahlen,
Ampeln und Balken – gedacht für die Frage „Liegen wir im Plan?“, etwa vor
einer Vorstandssitzung. Die Tabelle, ihr Druck und ihr CSV bleiben
unverändert. Die Wahl merkt sich der Browser, und sie steckt im Link
(`view=visual`); wer den Link weitergibt, öffnet dieselbe Ansicht.

Die Ansicht spricht von **Plan** und **Ist**.

**Stand und Vergleich.** Zwei Auswahlfelder steuern alle Zahlen:

- **Stand:** ein Monat der Periode (voreingestellt der zuletzt abgeschlossene)
  oder „Aktuell (alle Buchungen)“. Bei einem Monat zählen nur Buchungen bis
  zum Ende dieses Monats.
- **Vergleich gegen:** „Jahresplan“ oder „Zeitanteilig“. Zeitanteilig ist der
  Plan mal vergangene Monate geteilt durch die Monate der Periode; das
  funktioniert auch für kurze und nicht kalendergleiche Geschäftsjahre. Es
  unterstellt, dass sich der Plan gleichmäßig auf die Monate verteilt.

**Aufbau von oben nach unten:**

- **Kennzahlen** für Einnahmen, Ausgaben und Ergebnis: Ist, Plan,
  Ausschöpfung (beim Ergebnis die Differenz), Ampel, zeitanteiliger Plan und
  eine **Hochrechnung** bis zum Periodenende. Die Hochrechnung ist linear;
  saisonale Posten wie Jahresbeiträge verzerren sie.
- **Ampel der Ausgabenkonten** und **Ampel der Einnahmenkonten:** wie viele
  Konten in welchem Status stehen. Ein Klick auf eine Stufe filtert den
  Aufriss darunter. Die Zahlen beziehen sich auf die Konten der
  Planungsebene, unabhängig von der Vorlage, und können daher von den Zeilen
  einer Vorlage abweichen.
- **Größte Überschreitungen** (Ausgaben) und **größte Lücken** (Einnahmen):
  bis zu sieben Konten je Liste. Ein Klick auf einen Eintrag öffnet wie im
  Aufriss die Buchungen des Kontos.
- **Verlauf:** Diagramm mit dem kumulierten Ist je Monat für Einnahmen und
  Ausgaben, der Plan-Linie und der gestrichelten Hochrechnung.
- **Aufriss nach Vorlage:** jede Zeile der Vorlage mit Ampel und Balken;
  Kontoäste lassen sich ein- und ausklappen. Ein Klick auf ein Konto öffnet
  die Buchungsliste der Periode, gefiltert auf dieses Konto. Bei einem Konto
  mit Unterkonten – auch in den Abweichungslisten – ist dort „inkl.
  Unterkonten“ eingeschaltet, weil seine Zahl die Unterkonten einschließt.
  Zählt eine Zeile die Unterkonten nicht mit (sie stehen in einem anderen
  Abschnitt der Vorlage), filtert der Sprung nur das Konto selbst; zählt sie
  nur einen Teil davon, ist die Bezeichnung kein Link. Mit
  einem Monat als Stand endet die Liste am letzten Tag dieses Monats (Feld
  „Bis“ der Buchungsliste) und summiert sich so zum angeklickten Ist; mit
  „Aktuell“ bleibt sie ohne Datumsfilter.

Tragen die Unterkonten eines Oberkontos eigene Planwerte, zählen in den
Ampelzahlen und Abweichungslisten die Unterkonten; Buchungen direkt auf dem
Oberkonto gehen dann nur in die Kennzahlen und den Aufriss ein. Steht der
Plan auf dem Oberkonto oder nirgends, zählt das Oberkonto samt seinen
Unterkonten als ein Posten.

**Die Ampel.** Jeder Status erscheint mit Symbol und Text, nie nur als Farbe.
Mit den Standardschwellen gilt, bezogen auf den Vergleichswert (Plan):

| Art | Grün | Orange | Rot |
|---|---|---|---|
| Ausgaben | unter 80 % – „im Rahmen“ | 80–120 % – „beobachten“ | über 120 % – „überschritten“ |
| Einnahmen | ab 100 % – „im Plan“ | 80–100 % – „beobachten“ | unter 80 % – „unter Plan“ |
| Ergebnis | mindestens Plan – „im Plan“ | bis 20 % darunter – „leicht unter Plan“ | mehr – „deutlich unter Plan“ |

„Ungeplant“ heißt: Ist ohne Plan; die Zeile ist schraffiert bzw. gestrichelt,
bei Einnahmen zählt sie als gut. Ein Unterkonto, dessen Plan auf dem Oberkonto
steht, trägt statt dessen „im Oberkonto geplant“.

**Kein Plan.** Ist für die Periode kein Plan erfasst, weist ein Hinweis auf
den Finanzplan hin, in dem die Planwerte stehen.

**Schwellen anpassen.** *Nextcloud-Einstellungen → Vereinsbuchhaltung*, Abschnitt **Ampel im
Gliederungsbericht** (nur Rolle Verwalter): fünf Schwellen, vereinsweit
dieselben für alle. Zulässig sind ganze Zahlen von 0 bis 999. Bei den Ausgaben
muss „orange ab“ unter „rot über“ liegen, bei den Einnahmen „rot unter“ unter
„grün ab“. **Standardwerte** stellt die Vorgaben wieder her.

**Drucken / PDF** öffnet in der visuellen Ansicht eine druckfertige Seite für
den gewählten Stand und Vergleich: Kennzahlen, Ampelzahlen, Abweichungen,
Verlauf und Aufriss mit Balken. Sie ist auch in Schwarzweiß lesbar. **PDF**
lädt denselben Inhalt als fertige PDF-Datei herunter, ebenfalls für den
gewählten Stand und Vergleich, mit Seitenzahlen und auf jeder Seite
wiederholtem Kopf des Aufrisses (Dateiname
*Gliederungsbericht-visuell-<Vorlage>-<Zeitraum>.pdf*). Ein CSV der visuellen
Ansicht gibt es nicht; das CSV der Tabelle bleibt.

Am Handy stapeln sich die Kacheln, und die Zeilen des Aufrisses brechen auf
zwei Zeilen um.

---

## 8. Geschäftsjahr und Festschreibung

Ein Kernstück für eine saubere Vereinsbuchhaltung: ein **abgeschlossenes**
Geschäftsjahr ist **festgeschrieben** – seine Buchungen, Belege und
Zuordnungen können danach nicht mehr geändert oder gelöscht werden. So
bleibt das, was die Mitgliederversammlung entlastet hat, unveränderlich.

Zuvor muss aber feststehen, *was* das Geschäftsjahr überhaupt ist. Die App
rechnet nicht mehr zwingend im Kalenderjahr: ein Geschäftsjahr ist ein
benannter **Zeitraum** mit Von- und Bis-Datum. Es darf vom Kalenderjahr
abweichen und kürzer als zwölf Monate sein.

### 8.1 Das Geschäftsjahr festlegen

*Nextcloud-Einstellungen → Vereinsbuchhaltung → Geschäftsjahr* (nur Verwalter). Oben steht die **Regel**,
nach der Zeiträume entstehen, darunter die **Zeiträume** selbst (die dritte
Karte, *Kassenbericht ablegen*, beschreibt Kapitel 8.2).

**Karte 1: die Regel.** Zur Auswahl stehen vier Vorlagen und eine eigene:

| Vorlage | Zeitraum | typisch für |
|---|---|---|
| **Kalenderjahr** (Vorgabe) | 1. Januar – 31. Dezember | die meisten Vereine |
| **Oktober – September** | 1. Oktober – 30. September | Sportvereine, deren Saison im Herbst beginnt |
| **August – Juli (Schuljahr)** | 1. August – 31. Juli | Kindergärten, Fördervereine an Schulen |
| **Semester** | 1. Oktober und 1. April, je sechs Monate | studentische Vereine, Hochschulgruppen |
| **Eigene Regel** | Starttag, Startmonat und Länge frei | alles andere |

Bei der eigenen Regel geben Sie den **Starttag** (1–31), den **Startmonat**
und die **Länge** an. Wählbar sind nur Längen, die 12 teilen: 1, 2, 3, 4, 6
oder 12 Monate. Der Grund ist einfach: bei einer anderen Länge – etwa fünf
Monaten – würde das Geschäftsjahr Jahr für Jahr gegen den Kalender laufen
und nach ein paar Zeiträumen in einem ganz anderen Monat beginnen als am
Anfang.

Einen Starttag, den es im Zielmonat nicht gibt, kürzt die App auf den
Monatsletzten: Starttag 31 ergibt im Februar den 28. bzw. 29. Gerechnet
wird trotzdem weiter mit dem ursprünglichen Starttag – der März beginnt
also wieder am 31., nicht am 28.

**Vorher sehen, was passiert.** Der Knopf **„Vorschau"** zeigt, bevor
irgendetwas gespeichert wird:

- die künftigen Zeiträume mit Bezeichnung, Von und Bis,
- wie viele Buchungen dabei den Zeitraum wechseln,
- wie viele **Planwerte verloren gehen**. Das passiert, wenn zwei bisherige
  Zeiträume zu einem neuen verschmelzen: ein Konto kann dort nur einen
  Planbetrag haben, der andere wird verworfen und lässt sich nicht
  wiederherstellen.

Erst in diesem Dialog steht **„Übernehmen"**. Die Umstellung ordnet danach
jede Buchung ihrem neuen Zeitraum zu und vergibt die Buchungsnummern je
Zeitraum neu (nach Datum, lückenlos ab 1). Der Vorgang steht im
Änderungsprotokoll.

> **Gesperrt, sobald etwas festgeschrieben ist:** Ist auch nur ein Zeitraum
> abgeschlossen, lehnt die App die Umstellung ab und nennt die betroffenen
> Zeiträume. Sie müssten erst wiedereröffnet werden (Kapitel 8.4). Das ist
> Absicht: ein festgeschriebenes Geschäftsjahr soll nicht nachträglich
> andere Grenzen bekommen.

**Karte 2: die Zeiträume.** Eine Liste mit **Bezeichnung**, **Von–Bis**,
**Status** und den Aktionen.

- Die **Bezeichnung** schlägt die App vor – „2026" beim Kalenderjahr,
  „2025/26" bei einem abweichenden Geschäftsjahr, „2025/26-1" und
  „2025/26-2" bei Semestern. Ein Klick darauf macht sie änderbar; „Saison
  25/26" oder „Wintersemester 2025/26" geht genauso. Sie muss nur eindeutig
  bleiben, weil sie überall in der App und in den Dateinamen auftaucht.
- Die **Grenze zwischen zwei offenen Zeiträumen** lässt sich über das
  Datumsfeld beim Bis-Datum verschieben; der folgende Zeitraum beginnt dann
  am Tag darauf. Das ist der Weg zum **Rumpfgeschäftsjahr** beim Umstieg:
  Wer zum 1. Oktober 2026 auf ein Geschäftsjahr Oktober–September wechselt,
  lässt das Jahr 2026 am 30. September enden – übrig bleiben neun Monate,
  die als eigenes, kurzes Geschäftsjahr abgerechnet werden.
- **„Nächsten Zeitraum anlegen"** (Knopf über der Liste) hängt hinten einen
  weiteren Zeitraum nach der geltenden Regel an. Nötig ist das selten – die
  App legt einen Zeitraum von allein an, sobald eine Buchung hineinfällt.
- **„Vorherigen Zeitraum anlegen"** (daneben) stellt vorne einen Zeitraum
  voran. Die Liste beginnt mit dem Geschäftsjahr, in dem die App zum ersten
  Mal geöffnet wurde; wer ein früheres Jahr nachbuchen oder dafür planen
  will, legt es hier an. Auch das geht von allein, sobald eine Buchung mit
  einem früheren Datum erfasst wird – der Knopf zeigt den Zeitraum nur schon
  vorher in der Auswahl.
- **„Entfernen"** gibt es nur für einen leeren Zeitraum am Anfang oder am
  Ende der Kette (weder Buchungen noch Planwerte). In der Mitte entstünde
  sonst ein Loch, in das keine Buchung mehr gehört.
- **„Abschließen"** und **„Wiedereröffnen"** wie bisher – dazu die
  folgenden Abschnitte.

> **Bestehende Buchhaltungen ändern sich durch das Update nicht.** Für
> jedes bisherige Kalenderjahr entsteht ein Zeitraum 01.01.–31.12. mit der
> Jahreszahl als Bezeichnung. Buchungsnummern und bereits abgeschlossene
> Jahre bleiben unangetastet. Wer im Kalenderjahr rechnet, merkt vom
> Umbau nichts außer dem neuen Wort „Zeitraum" in der Kopfzeile.

**Was dem Zeitraum folgt** – und was nicht. Dem gewählten Zeitraum folgen:
das Auswahlfeld in der Kopfzeile, die Buchungsnummern, alle Berichte und
CSV-Exporte samt Dateinamen, der Finanzplan und die Plan-Stände, das
Beleg-ZIP, die Festschreibung, der Saldovortrag im Kontoauszug, das
Monatsdiagramm der Übersicht und der Vergleich der Kennzahlen mit dem
vorherigen Zeitraum.

Bewusst *nicht* umgestellt sind drei Dinge:

- **Mitgliedsbeiträge und SEPA** (Kapitel 13) folgen ihrem eigenen
  **Beitragsjahr** (Nextcloud-Einstellungen → Vereinsbuchhaltung → Beiträge &
  SEPA) und dem Terminplan, nicht dem Beginn des Geschäftsjahres: wann eine
  Periode fällig wird, richtet sich nach dem Einzugstag des Turnus und dem
  Beginn der Zuweisung.
- Die **Monatsgruppierung im Buchungsjournal** bleibt kalendarisch: die
  Gruppe „Oktober 2025" heißt Oktober 2025, egal wo im Geschäftsjahr sie
  liegt.
- Der **Rücklagenbericht** (Kapitel 5.7) ist weiterhin kumulativ und kennt
  keinen Zeitraumfilter – eine Rücklage ist ein Bestand, kein
  Jahresergebnis.

### 8.2 Zeitraum abschließen

*Nextcloud-Einstellungen → Vereinsbuchhaltung → Geschäftsjahr* → Karte *Zeiträume* (nur Verwalter). Bei Bedarf
„Abschließen" bestätigen; der Dialog nennt Bezeichnung und Von–Bis, damit
nicht der falsche Zeitraum erwischt wird. Der Zeitraum ist danach mit einem
🔒 in der Auswahl in der Kopfzeile markiert.

**Vorher prüft die App, was noch offen ist**, und nennt es im Dialog:

- **Bankumsätze ohne Zuordnung.** Sie fehlen im Kassenbericht und lassen sich
  nach dem Abschluss nicht mehr zuordnen. Ein Link führt zu *Zuzuordnen*.
- **Der Zeitraum läuft noch.** Buchungen bis zum letzten Tag wären danach
  nicht mehr möglich.
- **Buchungen ohne Beleg** – nur ein Hinweis, denn nicht jede Buchung braucht
  einen. Eröffnungsbuchungen zählen nicht mit.

Die Hinweise sperren nichts. Wer gute Gründe hat, wählt „Trotzdem abschließen".

**Kassenbericht ablegen.** In derselben Einstellung, Karte *Kassenbericht
ablegen*, legt der Schalter **„Beim Abschließen den Kassenbericht als PDF
ablegen"** beim Abschluss den Kassenbericht (Kapitel 7.2) als PDF ab – im
Home des Nutzers der Belegablage unter dem **Ablageordner für Berichte**
(Standard `Vereinsbuchhaltung/Berichte`; ein fehlender Ordner wird angelegt).
Damit ist der Stand des abgeschlossenen Jahres als Datei festgehalten; das
Änderungsprotokoll vermerkt Datei und Prüfsumme. Nach dem Abschluss nennt eine
Meldung den Pfad. Wird ein Jahr wiedereröffnet und erneut abgeschlossen, kommt
eine weitere Datei hinzu („… (2).pdf"); die frühere bleibt liegen. Ohne
eingerichtete Belegablage entsteht keine Datei. Scheitert das Ablegen, ist
der Zeitraum trotzdem abgeschlossen; die Meldung nennt den Grund. Den
Ordner in einem fremden Home umstellen dürfen nur Nextcloud-Administratoren
(wie beim Rechnungsordner).

### 8.3 Was gesperrt ist – und was nicht

Nach dem Abschluss sind im betreffenden Zeitraum **nicht mehr möglich**:
Buchungen anlegen/ändern/löschen, Bankbuchungen zuordnen oder Zuordnungen
entfernen, Belege anhängen oder löschen, Eröffnungssalden ändern, der
xbuc-Import (Merge). Die App zeigt abgeschlossene Buchungen nur noch
lesend an; Schreibversuche werden mit einer klaren Meldung abgewiesen.

**Möglich bleibt:** alles Lesen, alle Auswertungen, Exporte und der
Kassenbericht. Auch der Import *roher* Bankumsätze geht weiterhin – erst die
Zuordnung wäre gesperrt.

Gesperrt sind außerdem die **Eigenschaften eines Kontos, die in die Zahlen
eingehen**: Kontoart, Geldkonto-Kennzeichen, Sphäre, Rücklagen-Art und
Auswertungsgruppe. Das betrifft nur Konten, die im abgeschlossenen Zeitraum
auch tatsächlich bebucht sind. Der Grund: Aus einem Einnahmekonto ein
Ausgabekonto zu machen, dreht das Vorzeichen in allen Auswertungen – der
Kassenbericht des abgeschlossenen Geschäftsjahres sähe hinterher anders
aus, ohne dass jemand eine Buchung angefasst hätte. Das gilt auch für das
**Zuordnen und Lösen in der Übersicht der Auswertungsgruppen** und für das
**Löschen einer Gruppe**, an der ein solches Konto hängt. **Frei änderbar
bleiben** Nummer, Name, Kategorie, Überkonto und der Aktiv-Schalter; sie
ändern nur Beschriftung und Sortierung. Eine Ausnahme bei der Nummer: Werden
die Auswertungsgruppen aus der Kontonummer gebildet (zweite Zahlengruppe),
lässt sich diese Zahlengruppe nicht mehr ändern – sonst wanderte das Konto in
eine andere Gruppe. Wer eine gesperrte Eigenschaft doch ändern muss, eröffnet
den Zeitraum wieder (Kapitel 8.4) und schließt ihn danach erneut ab.

Gesperrt ist außerdem die **Umstellung der Geschäftsjahres-Regel** und das
Verschieben der Grenze zu einem abgeschlossenen Zeitraum (Kapitel 8.1). Die
Bezeichnung selbst bleibt änderbar – sie ist nur eine Beschriftung.

> **Für den Wachordner heißt das:** Legt jemand einen Auszug ab, der in
> einen abgeschlossenen Zeitraum fällt, werden die Umsätze eingelesen,
> bleiben aber unzugeordnet liegen – auch dann, wenn eine Regel greifen
> würde. Der Auszug
> landet trotzdem in `verarbeitet/`; die Zahl der nicht zugeordneten Umsätze
> vermerkt das Änderungsprotokoll (Kapitel 9.2) beim Eintrag
> „Wachordner-Import".

### 8.4 Zeitraum wiedereröffnen (Ausnahmefall)

Nur Verwalter, nur in Ausnahmefällen (z. B. Korrektur vor der
Kassenprüfung, oder weil die Geschäftsjahres-Regel doch noch umgestellt
werden muss). Der Vorgang wird im **Änderungsprotokoll** festgehalten.
Im Normalfall schließt man ein Geschäftsjahr endgültig ab.

### 8.5 Wann abschließen?

Typischer Reihenfolge:

1. Alle Bankumsätze des Zeitraums importiert und zugeordnet.
2. Belege vollständig (Kapitel 9.1 prüfen).
3. Kassenprüfung durchgeführt.
4. **Erst dann** den Zeitraum abschließen – meist kurz nach der MV, in der
   Entlastung erteilt wurde.

> **Empfehlung:** Schließen Sie das *vorletzte* Geschäftsjahr ab, sobald
> die Kassenprüfung vorliegt, und lassen Sie das laufende sowie das direkt
> zurückliegende offen, bis die MV entlastet hat.

---

## 9. Kassenprüfung vorbereiten und begleiten

Die App unterstützt die Kassenprüfung gezielt. Kassenprüfer bekommen die
Rolle **Revisor** (nur Lesen) und können alles einsehen, ohne versehentlich
etwas zu verändern. Beim ersten Login mit dieser Rolle erscheint ein kurzer
Willkommenshinweis, der die wichtigsten drei Stellen nennt.

### 9.0 Der Prüfleitfaden zum Mitgeben

Berichte → Auswertung → Button **„Prüfleitfaden"**. Das ist eine
druckfertige **einseitige Kurzanleitung für Kassenprüfer/innen** – mit dem
Vereinsnamen im Kopf, der Erklärung der Revisor-Rolle, den empfohlenen
Prüfschritten und der Angabe, wo was zu finden ist. Ausdrucken oder als PDF
mitgeben (Strg+P bzw. ⌘P) erspart der Prüfperson, sich in dieses ganze
Handbuch einzulesen.

### 9.1 Vor der Prüfung: Vollständigkeit herstellen

- **Filter „nur ohne Beleg"** im Tab Buchungen (Journal): zeigt alle
  Buchungen ohne angehängten Beleg. Diese vorab zu klären spart in der
  Prüfung Rückfragen. Der Knopf **CSV** exportiert dabei genau die
  angezeigten Buchungen – das gilt für jeden Filter der Liste, auch für die
  Suche; ohne Filter kommt das ganze Journal des Geschäftsjahres.
- **Datumsfilter „Von“ / „Bis“** im Journal: grenzt die Liste auf eine
  Spanne des Buchungsdatums ein, beide Tage eingeschlossen – etwa ein Quartal
  oder einen einzelnen Tag. Jedes Feld gilt für sich; das Kreuz daneben hebt
  den Filter auf. Die Spanne steht wie der Kontofilter im Link der Seite.
- **Saldo der gefilterten Buchungen:** Sobald die Suche oder ein Filter
  greift, steht rechts in der Filterzeile (am Handy über den Karten) der
  **Saldo** aller Treffer – auch derer, die erst nach „Weitere Buchungen anzeigen“
  erscheinen. Ohne Kontofilter sind das Einnahmen minus Ausgaben, also was
  die Treffer an Bank und Kasse bewegen; Umbuchungen zwischen Geldkonten,
  Buchungen ohne Geldkonto (etwa eine Forderung) und die Eröffnungsbuchung
  zählen nicht. Ist auf ein Konto gefiltert, heißt die Angabe **Soll − Haben**
  und meint die Bewegung auf diesem Konto – mit „inkl. Unterkonten“ samt
  seinen Unterkonten –, bei einer Splittbuchung also nur ihren Teil auf dem
  Konto. Bei einem Ertragskonto ist dieser Wert daher negativ.
- **Kontofilter „inkl. Unterkonten“** im Journal: Ist auf ein Konto mit
  Unterkonten gefiltert, erscheint daneben dieses Häkchen. Eingeschaltet
  zeigt die Liste die Buchungen des Kontos und aller seiner Unterkonten in
  jeder Tiefe – so, wie Berichte die Zeile eines Oberkontos rechnen. Ohne
  das Häkchen bleibt es bei genau dem einen Konto.
- **Lückenprüfung:** Über dem Journal erscheint automatisch ein
  Warnhinweis, falls Buchungsnummern fehlen oder doppelt sind. Im
  Kassenbericht steht dasselbe als Vollständigkeitszeile. In einem offenen
  Zeitraum hält die App die Nummerierung selbst lückenlos (gelöschte
  Buchungen lassen die nachfolgenden Nummern aufrücken); ein Hinweis hier
  bedeutet also, dass am Datenbestand vorbei etwas verändert wurde.
- **Offene Bankbuchungen:** Dashboard → „nicht zugeordnet" – sollte vor
  der Prüfung bei 0 stehen.

### 9.2 Während der Prüfung: alles griffbereit

- **Kassenbericht** drucken (Kapitel 7.2) – die Grundlage der Prüfung.
- **Beleg-ZIP** (Button „Beleg-ZIP" in Berichte → Auswertung): lädt alle
  Belege des gewählten Zeitraums als ZIP herunter, ein Ordner je Buchung
  (`NNNN_Datum_Beschreibung/`). So lassen sich Belege sortiert
  durchblättern, ohne die App. Fehlende Dateien werden in einer
  `fehlende_dateien.txt` vermerkt statt den Export abzubrechen.
- **Kontoauszüge** für die Geldkonten zum Abgleich mit den Bankauszügen.
- **Änderungsprotokoll** (Tab Berichte → **Protokoll**): wer hat wann was
  geändert – Buchungen, Zuordnungen, Belege, Berechtigungen, abgeschlossene
  und wiedereröffnete Zeiträume, Umstellungen der Geschäftsjahres-Regel.
  Sichtbar für alle Leseberechtigten. Das Protokoll
  übersteht bewusst auch „Alle Daten löschen". Leeren lässt es sich nur
  zusammen mit dem gesamten Bestand (Kapitel 12.3), und auch dann bleibt ein
  Eintrag darüber stehen.

### 9.3 Nach der Prüfung

Protokoll ggf. mit den Kassenprüfern gemeinsam durchgehen. Bei
Beanstandungen: den Zeitraum noch offen lassen, korrigieren, dann
abschließen (Kapitel 8). Bei Entlastung: Zeitraum abschließen.

---

## 10. Mehrere Personen an der Buchhaltung (Kollaboration)

Mehrere Personen können **gleichzeitig** an derselben Buchhaltung arbeiten
– alle berechtigten Nutzer sehen denselben Datenbestand. Typisches
Szenario: Schatzmeisterin bucht, eine Stellvertreterin ordnet parallel zu.

**So funktioniert die Abstimmung:**

- Die App prüft alle 20 Sekunden (und bei jedem Aktivwerden des
  Browser-Fensters), ob sich etwas geändert hat. Ist das der Fall, wird die
  eigene Ansicht automatisch aktualisiert – mit einem Hinweis, falls eine
  *andere* Person geändert hat.
- Eigene Änderungen aktualisieren die Ansicht still, ohne Hinweis.
- **Optimistisches Locking:** Bearbeiten zwei Personen *dieselbe* Buchung
  gleichzeitig, gewinnt die erste Speicherung. Die zweite erhält eine
  Konfliktmeldung („zwischenzeitlich von einer anderen Person geändert")
  und kann die Buchung neu öffnen – es geht **keine** Änderung verloren,
  nichts wird still überschrieben.

> **Praxis-Tipp:** Große Aktionen (kompletter Jahres-Import, Alle-Daten-
> löschen) besser kurz mit den anderen abstimmen – die App synchronisiert
> zwar, aber Zwischenstände können verwirren.

---

## 11. Unterwegs: die App auf dem Smartphone

Auf Mobilgeräten (bis 640 px Breite) schaltet die App automatisch in eine
**touch-optimierte Ansicht**:

- **Untere Navigationsleiste** mit den Haupt-Tabs und einem zentralen
  **„+"-Knopf** für neue Buchungen.
- **Karten statt Tabellen:** Journal (nach Monaten gruppiert), Bankbuchungen,
  Saldenliste, Auswertungsgruppen, Kontoauszug sowie – wo genutzt – die
  Mitgliederliste (Reiter „Mitglieder") und der Einzug (Reiter „Beiträge",
  Kapitel 13) erscheinen
  als Karten statt als breite Tabelle. Praktisch, um in der Chorprobe oder
  Vorstandssitzung kurz nachzusehen, ob ein Beitrag abgebucht ist. Konten und
  Auswertungsgruppen haben eine Listen-/Detail-Ansicht mit „‹ Zurück"-Leiste.
- **Auswahl-Sheet für Konten/Kategorien:** statt Dropdown öffnet ein
  durchsuchbares Sheet von unten. Es merkt sich die **„zuletzt verwendeten"**
  Konten (max. 5, gerätelokal) und schlägt Zuordnungen vor. Nach unten
  wischen schließt es.
- **Schnellerfassung:** großes Betragsfeld, native Datumswahl, und Belege
  direkt über die **Kamera** fotografieren – ideal für die Quittung an der
  Tankstelle oder im Supermarkt.

Die Desktop-Ansicht bleibt davon unberührt; die Daten sind auf beiden
Wegen dieselben. Alles, was nicht primär mobil gebraucht wird
(Kontenrahmen pflegen, Finanzplan, Berechtigungen, Import), ist bewusst
nur am Desktop erreichbar – dort gehört es hin.

---

## 12. Wenn etwas schiefgeht – Hilfe und Sicherheit

### 12.0 Hilfe direkt in der App

Oben im Kopf sitzt ein **Hilfe-Knopf (?)**. Er öffnet ein kleines
Hilfe-Fenster mit Kurzinfos zum gerade geöffneten Tab (Ersteinrichtung,
Buchen & zuordnen, Konten, Berichte, Beiträge & SEPA, Sphären); in den
einzelnen Ansichten führen ebenfalls Hilfe-Symbole genau dorthin. Von jedem
Kapitel führt ein Link **direkt in dieses Handbuch** – die App liefert es
selbst als lesbare Seite aus, es muss also nichts auf GitHub gesucht werden.

**Was ist neu?** Nach einem Update öffnet sich einmal das Fenster **„Was ist
neu?"** (nur für Verwalter, Buchhalter und Revisoren); im Hilfe-Fenster holt
der Link **„Was ist neu in Version …?"** es jederzeit zurück. Zusätzlich meldet
**Nextcloud selbst** allen, die die App nutzen – auch Mitgliedern ohne Rolle –,
in der Glocke: „Vereinsbuchhaltung wurde auf Version … aktualisiert".

Beides schaltet ein Verwalter unter *Nextcloud-Einstellungen →
Vereinsbuchhaltung → Darstellung → Hinweise auf neue Versionen* für alle ab
(Schalter **Nach einem Update auf Neuerungen hinweisen**, ab Werk an). Die
Nextcloud-Meldung verschwindet dann auch aus Push und Benachrichtigungs-Mail;
der Link im Hilfe-Fenster bleibt.

> **Für Nextcloud-Administratoren:** Der Schalter betrifft nur die Meldung zu
> dieser App. Für **alle Apps** der Instanz schaltet sie nur
> `occ config:app:set updatenotification app_updated.enabled --value=false --type=boolean`
> ab.

### 12.1 „Alle Daten löschen" / Reset

*Nextcloud-Einstellungen → Vereinsbuchhaltung → Zurücksetzen* → *Alle Daten löschen* (nur Verwalter, mit
Bestätigungsdialog) entfernt Konten, Buchungen, Importe, Belege, offene Posten
(auch die Forderungen an Mitglieder), **alle Auslagenanträge samt Historie und Belegen** (Kapitel 4.6), **alle Rechnungen samt PDF und E-Rechnung** (Rechnungen sind acht Jahre aufzubewahren: vorher mit dem Beleg-ZIP unter Berichte → Auswertung sichern), die Vorlagen des
Gliederungsberichts (danach stehen wieder die beiden Standardvorlagen bereit)
und die Zeiträume samt ihrer Festschreibung. **Das Änderungsprotokoll bleibt erhalten.** Mitglieder,
Mandate, Beitragsgruppen und Zuweisungen (Kapitel 13) gehören nicht zum
Buchungsbestand und bleiben unberührt (der Einzug wird mitgeräumt, siehe unten).
Ebenso bleiben die **Entwürfe von Auslagen**, die Mitglieder noch nicht
eingereicht haben (4.6) – sie gehören den Mitgliedern, nicht der Buchhaltung.
Auch ausgestellte **Zuwendungsbestätigungen** (13.12) bleiben samt PDF: Ihr
Doppel ist zehn Jahre aufzubewahren, und es enthält die bestätigten Zahlungen selbst.
Die **Spenderzuordnungen** der Buchungen dagegen werden mit den Buchungen gelöscht.
Dasselbe gilt für die **Vorgaben je Dimension** (an Regeln, Rechnungspositionen und Beitragsgruppen)
und die **Pflichtdimensionen** der Konten: Sie gehen mit den Dimensionen, auf die sie zeigen.
Auch die **Vorschläge aus anderen Apps** (4.1) werden gelöscht.
Gleiches gilt für den Reset-Modus beim xbuc-Import. Beides ist
unwiderruflich – also nur nach Rücksprache und nie aus Versehen. Wer wirklich
alles entfernen will, auch Mitglieder, Mandate und Einstellungen – etwa um
eine Sicherung einzuspielen –, nimmt *Bestand vollständig leeren* (12.3).

**Beiträge und SEPA (Kapitel 13):** Der Reset nimmt auch den Einzug mit – die
**Lastschrift-Läufe** samt ihren Posten (mit den IBANs im Klartext, bei Konten
außerhalb des EWR auch mit der Anschrift des Zahlers), die
**Rücklastschriften** und den **Mahnstand** der Forderungen. Sie hängen an den
Forderungen, die mit den offenen Posten verschwinden, und blieben sonst ohne
Bezug stehen; gelöscht wird alles zusammen oder gar nichts. **Mitglieder,
Mandate samt Verlauf, Beitragsgruppen, Zuweisungen, der Rechtstext und die
Einstellungen bleiben.** An den Mandaten fallen nur Verweise auf Gelöschtes weg:
eine **Sperre nach Rücklastschrift bleibt** (entsperren müssen Sie wie immer von
Hand, 13.7), verliert aber den Verweis auf die gelöschte Rücklastschrift, und eine
**Kontoänderung**, die ein Einzug schon gemeldet hatte, gilt wieder als noch zu
melden und läuft beim nächsten Einzug noch einmal mit. Das Datum der **letzten
Vorlage** bleibt, damit die 36-Monats-Frist weiter von der tatsächlich letzten
Lastschrift an läuft.

Zwei Folgen, auf die Sie achten sollten: Die **Zuweisungen laufen weiter**, und
der tägliche Lauf (13.4) legt ihre Forderungen deshalb neu an – ab dem Zeitraum,
in dem die jeweilige Zuweisung beginnt, auch für Zeiträume, die schon abgerechnet
waren. Wer das nicht möchte, beendet die Zuweisungen mindestens einen Tag vor dem
Zurücksetzen (eine heute beendete Zuweisung gilt bis zum Abend noch als laufend)
und legt sie danach mit heutigem Beginn neu an. Die **XML-Kopien** der Läufe in
der Ablage (13.5) bleiben im Nextcloud-Ordner liegen: die App weiß nicht, welche
Dateien dazugehören, und löscht dort nichts – Sie können sie von Hand entfernen.

Derselbe Knopf ist der harmlose Weg aus den **Beispieldaten** heraus
(Kapitel 2.0): Solange das Banner „Beispieldaten aktiv" steht, gibt es
nichts zu verlieren.

### 12.2 Falsche Buchung – was tun?

Solange der Zeitraum offen ist: Buchung öffnen (Stift) und korrigieren,
oder löschen und neu anlegen. Bei Konflikten mit einer anderen Person: neu
öffnen und erneut speichern. Ein abgeschlossener Zeitraum lässt sich nur
nach Wiedereröffnung (Verwalter, Kapitel 8.4) korrigieren.

### 12.3 Sicherung und Umzug

*Nextcloud-Einstellungen → Vereinsbuchhaltung → Sicherung und Umzug* (nur Verwalter) sichert den **gesamten
Bestand** in eine einzige, verschlüsselte Datei (`.vbhbackup`) und spielt eine
solche Datei wieder ein – auf derselben Nextcloud oder auf einer anderen. Das
ist der Weg für den Umzug auf einen neuen Server und für eine Sicherung, die
ohne Zugriff auf Datenbank und `config.php` auskommt.

**Was in der Sicherung steckt:** Konten, Buchungen, Geschäftsjahre samt
Festschreibung, Bankumsätze und Regeln, offene Posten, Rechnungen,
Auslagenanträge, Kostenstellen und weitere Dimensionen (samt Vorgaben und Pflichtdimensionen), Finanzplan und Berichtsvorlagen, Mitglieder,
Mandate samt Verlauf, Beitragsgruppen, Zuweisungen, Lastschrift-Läufe, die
Rollen, das Änderungsprotokoll und die Einstellungen des Vereins samt Logo.
Mit dem Schalter *Belege und Dokumente mitsichern* (Vorgabe: an) kommen die
Dateien dazu: Buchungsbelege, Rechnungs-PDF und E-Rechnungen, Belege der
Auslagenanträge, Mandatsnachweise und Dokumente der Mitglieder. Ohne den Schalter ist die Datei klein,
im Ziel fehlen dann aber alle Dateien.

**Was nicht mitkommt:** alles, was an der jeweiligen Nextcloud hängt – die
Belegablage und der Wächter-Ordner (Kapitel 5), die Ordner für
Mandatsnachweise, Rechnungen und SEPA-Dateien, der Zugang zum Rechnungspostfach sowie offene Aktivierungslinks
für Mandate. Diese Einstellungen richten Sie im Ziel neu ein. Die
eingespielten Dateien liegen dort zunächst in der app-internen Ablage und
lassen sich wie gewohnt öffnen und herunterladen.

**Sicherung erstellen:** Passwort vergeben (mindestens zehn Zeichen, zweimal
eingeben), *Sicherung erstellen* – der Download startet von selbst. Die Datei
ist mit diesem Passwort verschlüsselt (AES-256). **Das Passwort wird nirgends
gespeichert: Ohne es lässt sich die Sicherung nicht mehr öffnen**, auch nicht
vom Entwickler der App. Bewahren Sie es getrennt von der Datei auf. Fehlt beim
Sichern eine Datei in der Ablage (in der Dateien-App gelöscht oder
verschoben), bricht die Sicherung nicht ab, sondern nennt die fehlenden
Dateien je Art beim Namen. Solange eine Sicherung erstellt oder eingespielt
wird, sollte niemand in der Buchhaltung arbeiten – sonst hält die Sicherung
womöglich einen Zwischenstand fest.

**Sicherung einspielen:** geht nur in einen **leeren Bestand** und nur mit
**derselben Version** der App, mit der die Sicherung erstellt wurde – bringen
Sie im Zweifel erst beide Seiten auf denselben Stand und sichern Sie dann neu.
Datei hochladen oder, bei großen Sicherungen, in die eigenen
Nextcloud-Dateien legen und über *Aus Nextcloud-Dateien wählen* auswählen (so
umgehen Sie die Upload-Grenze des Servers). Nach *Sicherung prüfen* zeigt die
App, von welchem Verein, welchem Stand und welcher Version die Datei stammt und
was sie enthält; erst *Jetzt einspielen* schreibt. Meldet die App dabei einen
Fehler, ist der Bestand unverändert leer. Bricht dagegen nur die Verbindung ab
(etwa weil ein vorgeschalteter Proxy bei einer sehr großen Sicherung die
Geduld verliert), arbeitet der Server womöglich weiter: Seite nach einigen
Minuten neu laden und den Bestand prüfen, bevor Sie es erneut versuchen. Lässt
sich ein Datensatz in der Datenbank des Ziels nicht speichern, nennt die
Meldung Tabelle und Datensatz. Am Ende steht ein Bericht: wie viele
Datensätze und Dateien übernommen wurden, welche Dateien fehlen und welche
Benutzer oder Gruppen aus den Rollen es auf dieser Nextcloud nicht gibt. Die
Rollen kommen aus der Sicherung; **wer einspielt,
bleibt in jedem Fall Verwalter**. Das Änderungsprotokoll des Ziels bleibt
dagegen stehen: Die Einträge der Sicherung kommen hinzu und tragen den Vermerk
„aus einer Sicherung übernommen“; das Einspielen selbst steht als eigener Eintrag darüber. Rollen für Konten, die es im Ziel nicht gibt,
vergeben Sie unter *Berechtigungen* neu oder legen die Konten mit demselben
Namen an. Die IBANs der Mitglieder werden im Ziel mit dessen eigenem Schlüssel
neu verschlüsselt – die `config.php` der alten Nextcloud braucht es dafür
nicht.

**Sicherung von einer anderen Nextcloud:** Rollen und Mitglied-Verknüpfungen
hängen an Benutzer- und Gruppennamen, und auf einer anderen Nextcloud kann
derselbe Name einem anderen Menschen gehören. Die App merkt sich deshalb beim
Sichern, auf welcher Nextcloud die Datei entstanden ist (erkannt an der
Kennung der Nextcloud-Installation). Beim Einspielen gibt es drei Fälle:

- **Dieselbe Nextcloud** (etwa nach *Bestand vollständig leeren*): Alles wird
  wie gesichert übernommen, auch die Verknüpfungen.
- **Eine andere Nextcloud:** *Sicherung prüfen* weist darauf hin. Bestätigte
  Verknüpfungen von Mitgliedern mit Konten werden zurückgesetzt – jedes
  Mitglied bestätigt sie neu (13.2). Das gilt auch, wenn Sie Ihre Nextcloud
  nach einem Ausfall **neu installiert** haben: Eine neue Installation hat
  eine neue Kennung und zählt als andere Nextcloud. Stellen Sie dagegen die
  ganze Nextcloud samt `config.php` wieder her, bleibt es dieselbe.
- **Unbekannte Herkunft** (die Datei enthält keine Angabe dazu, etwa weil die
  Quelle keine Kennung hatte): Verknüpfungen werden wie gesichert
  übernommen, *Sicherung prüfen* und der Bericht warnen aber deutlich.
  Prüfen Sie dann unter *Mitglieder*, ob jedes verknüpfte Konto dem richtigen
  Menschen gehört.

Stammt die Sicherung nicht nachweislich von dieser Nextcloud, nennt der
Bericht außerdem **jedes vorhandene Konto und jede vorhandene Gruppe, die eine
Rolle bekommen hat**. Prüfen Sie diese Liste unter *Berechtigungen*, bevor
jemand weiterarbeitet. Sicherungen einer anderen App-Version lassen sich
ohnehin nicht einspielen (siehe oben).

**Bestand vollständig leeren:** bereitet das Einspielen vor und geht weiter
als *Alle Daten löschen* (12.1): Es entfernt auch Mitglieder, Mandate,
Beitragsgruppen und die Einstellungen des Vereins samt der von der App
abgelegten Belege und Dokumente. Zur Bestätigung ist der Vereinsname
einzutippen. Bestehen bleiben die Rollen, das Änderungsprotokoll, die
Einstellungen zur Ablage und alles, was in Ihren eigenen Nextcloud-Ordnern
liegt (Wächter-Ordner, Mandatsnachweise, SEPA-Dateien). Unwiderruflich – vorher
sichern und die Sicherung prüfen.

**Neubeginn nach einer Testphase:** Setzen Sie im selben Dialog den Haken
*Auch das Änderungsprotokoll leeren*. Dann verschwinden auch die
Protokolleinträge. Übrig bleibt ein Eintrag, wer wann wie viele Einträge aus
welchem Zeitraum gelöscht hat; er lässt sich nicht entfernen. Das geht auch
nachträglich, wenn der Bestand schon leer ist. Spielen Sie danach eine
Sicherung ein, kommen deren Protokolleinträge wieder hinzu – auch die aus der
Testphase, falls die Sicherung sie enthält. Die App zu löschen und neu zu
installieren ist dafür nicht nötig.

**Umzug in Kurzform:** alte und neue Nextcloud auf dieselbe App-Version
bringen → in der alten *Sicherung erstellen* (mit Belegen) → in der neuen die
App installieren, Datei einspielen → Ablage und Ordner neu einstellen, Rollen
prüfen → stichprobenartig Salden, einen Beleg und ein Mandat ansehen.

**Datenbank-Backup vor Updates:** Die Sicherung der App ersetzt nicht das
Backup des Servers. Vor jedem Update, das eine Datenbank-Migration enthält,
sollte ein Datenbank-Backup (mysqldump) gemacht werden – das App-Deployment
stellt nur den Programmcode, nicht das Datenbankschema wieder her. Im
Zweifel die verwaltende Person fragen.

Zu einem vollständigen Datenbank-Backup gehört neben der Datenbank die `config.php`
der Nextcloud. Die IBANs der Mitglieder liegen verschlüsselt in der Datenbank,
der Schlüssel hängt am `secret` in der `config.php` (13.13). Eine Datenbank
ohne die passende `config.php` lässt sich zwar einspielen, die
Bankverbindungen sind danach aber nicht mehr lesbar. Die `config.php` deshalb
sichern, aber **getrennt** vom Datenbank-Dump aufbewahren: Liegen beide
zusammen, schützt die Verschlüsselung nicht, wenn das Backup abhandenkommt.

---

## 13. Mitgliedsbeiträge und SEPA-Lastschrift

Ein **optionales Zusatzmodul**. Wer Beiträge per Überweisung bekommt oder gar
keine erhebt, kann dieses Kapitel überspringen – ohne angelegtes Mitglied
verhält sich die App genau wie bisher.

Mitglieder, Mandate, Beiträge und den Einzug (13.2–13.10) dürfen **Verwalter
und Buchhalter** pflegen – ein Mandat verknüpft zwar eine Person mit ihrer
Bankverbindung, aber das ist keine schwerere Verantwortung als jede andere
Buchung. **Revisoren** sehen den Einzug (Läufe, Forderungen, Bankabgleich) nur
lesend, die IBAN bleibt für sie maskiert. Alle **Einstellungen** des Moduls
(13.1: Gläubiger-ID, einziehendes Konto, Vorlaufzeiten, Konten und Abstände,
Mandatstext, die Schalter für den Reiter und für „Mein Beitrag") bleiben
Verwaltern vorbehalten – das sind einmalige Weichenstellungen für den ganzen
Verein, keine laufende Arbeit. Die **Mitglieder selbst** brauchen keine Rolle:
ihren Bereich „Mein Beitrag" beschreibt 13.11, die Beitragsbestätigung 13.12,
die Datenschutz-Werkzeuge 13.13.

### 13.0 Der Ablauf im Überblick

Wer das Modul neu einführt, geht diese Schritte der Reihe nach; jeder verweist
auf den Abschnitt, der ihn genau beschreibt.

| Schritt | Was passiert | Wo | Abschnitt |
|---|---|---|---|
| **1. Einrichten** | Gläubiger-ID, einziehendes Konto, Fristen vor dem Einzug, Rechtstext des Mandats | *Nextcloud-Einstellungen → Vereinsbuchhaltung → Beiträge & SEPA* | 13.1 |
| **2. Beitragsgruppen anlegen** | das Regelwerk je Mitgliedsart: Untergrenze, Standardbeitrag, erlaubte Turnusse | Reiter *Beiträge → Beitragsgruppen* | 13.4 |
| **3. Mitglieder aufnehmen** | einzeln mit dem Aufnahme-Assistenten (Stammdaten → Mandat → Beitrag) oder als Liste per CSV | Reiter *Mitglieder* | 13.2, 13.3 |
| **4. Mandate einholen** | Unterschrift auf Papier oder per Einmal-Link; erst ein **aktives** Mandat ist einzugsfähig | Menü ⋯ → *Mandat verwalten* | 13.2 |
| **5. Beiträge zuweisen und pflegen** | Zuweisung zu einer Beitragsgruppe; später Beitrag ändern, Gruppe wechseln, pausieren, beenden | Menü ⋯ der Mitgliederzeile, *Beitragsgruppen* | 13.4 |
| **6. Einziehen** | Termin, Vorabinfo an die Mitglieder, Freigabe, Einreichung der SEPA-Datei bei der Bank | *Beiträge → Einzug* | 13.5 |
| **7. Geld abgleichen** | Zahlungseingänge den Läufen zuordnen, Rücklastschriften bearbeiten | *Einzug*, Bankabgleich | 13.6, 13.7, 13.10 |
| **8. Nachhalten** | offene Forderungen, Mahnstand, Störfälle, Aufgaben | *Einzug → Forderungen*, Aufgaben in der Kopfzeile | 13.8, 13.9 |
| **9. Bei Bedarf** | Beitragsbestätigung, Datenübersicht, Anonymisierung | Akte des Mitglieds oder *Mein Beitrag* | 13.12, 13.13 |

Sollen Mitglieder ihre Angaben selbst pflegen, schalten Sie zusätzlich „Mein
Beitrag" frei (13.11). Der Rest des Kapitels ist zum Nachschlagen gedacht: Sie
müssen es nicht der Reihe nach lesen.

### 13.1 Was Sie vorher brauchen

1. Eine **Gläubiger-Identifikationsnummer**. Die vergibt die Deutsche
   Bundesbank kostenlos auf Antrag; sie sieht aus wie `DE98ZZZ09999999999` und
   weist Ihren Verein bei jedem Einzug als Zahlungsempfänger aus.
2. Ein **schriftliches Mandat je Mitglied**. Die App verwaltet die Angaben,
   ersetzt aber nicht die unterschriebene Einzugsermächtigung – die gehört in
   Ihre Unterlagen.
3. Ein **Geldkonto mit hinterlegter IBAN** in der Kontenliste. Auf dieses Konto
   wird eingezogen.

Gläubiger-ID und einziehendes Konto tragen Sie unter *Nextcloud-Einstellungen
→ Vereinsbuchhaltung → Beiträge & SEPA* in der Karte *Lastschrift: Gläubiger-ID
und Konto* ein. Darüber, in der Karte *Beitragsmodul*, steht der Schalter, der
die Reiter **„Mitglieder"** und **„Beiträge"** in der Hauptnavigation
einblendet (siehe 13.2) – ist bereits ein Mitglied angelegt, erscheinen sie
automatisch, auch ohne den Schalter.

> **Zahlen fast alle Mitglieder denselben Beitrag** (z. B. 8 € monatlich, der
> Normalfall bei einem Chor oder Sportverein)? Dann legen Sie dafür eine
> **Beitragsgruppe** an (13.4): Ihren *Standardbeitrag* und *Standard-Turnus*
> schlägt „Mitglied aufnehmen" (13.2) künftig vor, statt dass Sie ihn bei jedem
> einzelnen Mitglied neu eintippen. Auch beim CSV-Import (13.3) greift der
> Standardbeitrag der Gruppe, wenn eine Zeile ein Startdatum, aber keinen
> eigenen Betrag hat – abweichende Einzelfälle (Ermäßigung, Ehrenmitglied)
> tragen Sie einfach mit eigenem Betrag ein.

**Alle Einstellungen im Überblick.** Was das Modul einstellbar macht, steht unter
*Nextcloud-Einstellungen → Vereinsbuchhaltung* – und ist nur Verwaltern
zugänglich:

| Karte / Abschnitt | Was Sie dort einstellen |
|---|---|
| *Beiträge & SEPA → Beitragsmodul* | der Schalter für die Reiter „Mitglieder" und „Beiträge", der Schalter für den Self-Service „Mein Beitrag" und der Zusatzschalter, ob Mitglieder dort ihre **Zahlungsart selbst auf Überweisung** umstellen dürfen (13.11) |
| *… → Lastschrift: Gläubiger-ID und Konto* | **SEPA-Gläubiger-ID** und **Einziehendes Konto** |
| *… → Beitragsjahr und Einzugszyklus* | **Beitragsjahr beginnt im** (Monat, Standard Januar – unabhängig vom Geschäftsjahr; bestimmt die Beitragsperioden und die Beitragsbestätigung, 13.12) und die drei **Fristen vor dem Einzug** – **Vorwarnfenster** (Standard 21 Tage), **Vorabinfo-Vorlauf** (Standard 14) und **Freigabe-Vorlauf** (Standard 5; alle 13.5). Eine Beispielzeile rechnet sie auf einen Einzugstermin um, ein Hinweis erscheint bei unüblicher Reihenfolge |
| *… → Ablage der Einzugsdatei (XML)* | zusätzliche Kopie der pain.008-Datei in einem Nextcloud-Ordner (13.5), standardmäßig aus |
| *… → Mandate* | **Mandatsreferenz-Präfix**, **Ablauf-Vorwarnung** (Tage vor Verfall, Standard 180), **Nachweis-Ordner** und **Auf Mandate ohne Nachweis hinweisen** (13.2, 13.9) |
| *… → Rücklastschriften und Mahnwesen* | **Konto für Rücklastschriftgebühren (Aufwand)**, **Standard-Erlöskonto für Beitragsforderungen (Ertrag)**, **Standard-Erlöskonto für Spenden (Ertrag)**, **Rücklastschriftgebühren an das Mitglied weiterbelasten** (standardmäßig aus) und **Mahnabstand (Tage)** (13.7, 13.8, 13.10) |
| *Mandats-Rechtstext* (eigener Abschnitt direkt darunter) | der Text auf Mandatsformular und Zustimmungsseite (13.2) |
| *Willkommens-Mail* (eigener Abschnitt direkt darunter) | Betreff und Text der Mail an neu aufgenommene Mitglieder (13.2) |
| *Vorabinfo zum Einzug* (eigener Abschnitt direkt darunter) | Anrede, Betreff und Text der Einzugsankündigung, Änderungsfrist, eine Mail für mehrere Mitglieder mit demselben Konto (13.5) |

Sind die Reiter „Mitglieder" und „Beiträge" ausgeschaltet, zeigt der Abschnitt nur die Karte
*Beitragsmodul*; *Lastschrift: Gläubiger-ID und Konto*, alle übrigen Karten
und die drei Abschnitte darunter erscheinen, sobald sie an sind. Die Schalter
der Karte *Beitragsmodul* wirken sofort und speichern nur sich selbst,
Gläubiger-ID und Konto speichert der Knopf ihrer Karte.

Nachweis-Ordner und XML-Ablage liegen im Home des Nutzers, den Sie unter
*Belege* für die Ablage im Nextcloud-Dateibaum gewählt haben (2.4); ohne ihn
lassen sich keine Nachweise hochladen und die XML-Ablage nicht einschalten.

Der **Terminplan** (Einzugstag je Turnus, einzelne Perioden mit abweichendem
Termin) lässt sich auch als Buchhalter anpassen – das ist die
Terminverschiebung. Sie finden ihn im Reiter „Beiträge" → Einzug am Zeitstrahl
(13.5). Die **Fristen vor dem Einzug** ändern dagegen nur Verwalter, und zwar
hier in den Nextcloud-Einstellungen: *Forderungen entstehen* (Vorwarnfenster),
*Vorabinfo an Mitglieder* (Vorabinfo-Vorlauf) und *Lauf freigeben bis*
(Freigabe-Vorlauf), jeweils in Tagen vor dem Einzug. Sie bestimmen, wann
Aufgaben und Vorabinfo-Mails ausgelöst werden und ab wann eine Periode für
Änderungen gesperrt ist. Eine kleine Fristen-Leiste rechnet die Werte auf einen
Beispieltermin um; im Terminplan steht dieselbe Leiste nur zur Ansicht.

### 13.2 Mitglieder, Mandate und Beiträge

Im **Reiter „Mitglieder"** (Hauptnavigation, nicht die
Nextcloud-Einstellungen – das ist laufende Arbeit, keine Einstellung) führen Sie
die Mitglieder, soweit die App sie für das Geld braucht: Name (Person oder
Organisation), Kontaktdaten, Mitgliedsnummer sowie Eintritts- und
Austrittsdatum. Bei der Anschrift wählen Sie das **Land** aus der Liste aller
Länder; vorbelegt ist das Land der Person, die die App gerade bedient (aus ihrer
Nextcloud-Sprache, sonst aus dem Browser, sonst Deutschland), bei einem
vorhandenen Mitglied bleibt der gespeicherte Wert. Eine vollständige
Mitgliederverwaltung ist das nicht, und ein Mitglied braucht kein
Nextcloud-Konto; ein vorhandenes lässt sich in der Akte
verknüpfen (*Nextcloud-Konto* → *Vorschläge suchen*, erst nach Ihrer
Bestätigung – die Mailadresse liefert nur den Vorschlag).

**Das Mitglied bestätigt die Verknüpfung.** Die Mailadresse im
Nextcloud-Profil trägt jede Nutzerin und jeder Nutzer selbst ein, ungeprüft.
Ein Vorschlag beweist also nicht, dass das Konto dem Mitglied gehört. Deshalb
gilt eine Verknüpfung erst, wenn das Mitglied sie bestätigt: Beim Verknüpfen
geht ein Einmal-Link an die **Mailadresse in der Akte** (ohne sie lässt sich
nicht verknüpfen). Das Mitglied meldet sich mit dem verknüpften Konto an und
bestätigt; mit einem anderen Konto geht es nicht. Bis dahin steht die
Verknüpfung auf **„Bestätigung ausstehend"**: das Konto sieht keinen
Self-Service, und Mitteilungen gehen nicht an seine Adresse. Der Link gilt
7 Tage; in der Akte lässt er sich mit *Bestätigungslink erneut senden* neu
verschicken. Vorschlag und Rückfrage nennen die **Benutzer-ID** des Kontos –
Anzeigename und Mailadresse kann jedes Konto frei wählen, die ID nicht.
Verknüpfungen, die schon vor dieser Regel bestanden, gelten als bestätigt.

**Ausnahme: ein Konto, das Sie gerade selbst angelegt haben.** Hat sich ein
Konto noch nie angemeldet und dürfen Sie es in Nextcloud verwalten
(Administration, delegierte Administration, Gruppen-Administration für seine
Gruppen), gilt die Verknüpfung sofort – ohne Bestätigungslink. Ein fremdes
Konto, das sich als Mitglied ausgibt, musste sich angemeldet haben, um seine
Profil-Mail zu setzen, und fällt damit nicht unter die Ausnahme.

Die Mitgliederliste zeigt in der Spalte **„Nextcloud-Konto?"**, ob ein Konto
verknüpft ist: „Ja", „Bestätigung ausstehend", ein Link **„Vorschlag …
verknüpfen"** mit der Benutzer-ID (genau ein Konto trägt die Mailadresse des
Mitglieds; verknüpft wird nach einer Rückfrage), bei mehreren Treffern ein
Knopf in die Akte, sonst „Nein".

Beim **Aufnehmen** lässt sich gleich ein **Nextcloud-Konto anlegen**
(*Nextcloud-Konto für dieses Mitglied anlegen*): Kontoname (aus dem Namen
vorgeschlagen), Anzeigename, E-Mail, Passwort, Gruppen, Speicherplatz und
Sprache, also dieselben Angaben wie in der Benutzerverwaltung. Bleibt das
Passwort leer und geht eine Willkommens-Mail raus, steht der Link zum
Festlegen des Passworts in der Willkommens-Mail, und Nextcloud schickt keine
eigene Einladung – das Mitglied bekommt eine Mail statt zwei. Ohne
Willkommens-Mail schickt Nextcloud wie gewohnt seine Einladung. Den Abschnitt
sehen nur Nextcloud-Administratoren, delegierte Administratoren und
Gruppen-Administratoren (diese für ihre Gruppen); die Rechte und
Passwortregeln sind die von Nextcloud. Das neue Konto wird mit der Akte
verknüpft und gilt sofort (siehe oben). Scheitert das Anlegen, ist das Mitglied trotzdem aufgenommen – in
der Akte unter *Nextcloud-Konto* → *Neues Nextcloud-Konto anlegen …* lässt es
sich nachholen.

Die **Willkommens-Mail** geht an die Mailadresse der Akte, unabhängig davon, ob
das Mitglied ein Konto hat. Die Vorlage (Betreff und Text mit Platzhaltern wie
`{name}`, `{vorname}`, `{verein}`, `{mitgliedsnummer}`, `{beitritt}`,
`{cloud}` und `{naechste_schritte}`) pflegen Verwalter in den Nextcloud-Einstellungen unter
*Willkommens-Mail*. Beim Aufnehmen ist sie eingeklappt und lässt sich für das
einzelne Mitglied anpassen; aus der Akte schickt *Willkommens-Mail senden …*
sie später nach. Dazu kommen die **nächsten Schritte** des Mitglieds: das
Passwort für ein neu angelegtes Konto und, wenn das Mitglied per Lastschrift
zahlt und noch kein Mandat hat, die Bitte, unter „Mein Bereich" die IBAN zu
hinterlegen und das Mandat zu erteilen (dort wählt es auch den Turnus, falls
die Gruppe mehrere erlaubt). Sie stehen dort, wo im Text
`{naechste_schritte}` steht; fehlt der Platzhalter, stehen sie am Ende, und
gibt es keine Schritte, fällt er weg. Ihre Texte gibt die App vor, in der
Sprache und Anrede des Mitglieds. Der Passwort-Link geht nur mit, wenn die
Verknüpfung gilt und die Mailadresse der Akte auch im Nextcloud-Konto steht;
fehlt er deshalb, sagt es Ihnen die App nach dem Versand. Weil die Mail einen Passwort-Link
tragen kann, fragt Nextcloud vor dem Versand wie in der Benutzerverwaltung
nach Ihrem Passwort, wenn Sie es nicht gerade erst bestätigt haben.

**Mandat per Mail anfragen.** Hat ein Mitglied ein verknüpftes Nextcloud-Konto,
aber noch kein Mandat, bittet *Per Mail anfragen* im Abschnitt *Mandat* der
Akte es, IBAN und Mandat selbst in „Mein Bereich" zu hinterlegen – eine IBAN
müssen Sie dafür nicht erfassen. Ist die Verknüpfung noch nicht bestätigt,
enthält dieselbe Mail den Bestätigungsschritt (ein älterer Bestätigungslink
verfällt). Voraussetzung ist, dass „Mein Bereich" in den Einstellungen
eingeschaltet ist.

Zwei weitere Angaben hängen am Mitglied, beide optional und jederzeit
nachzutragen:

| Angabe | Was dort hineingehört |
|---|---|
| **Mandat** | IBAN, BIC (nur bei Konten außerhalb des EWR Pflicht, 13.5), Kontoinhaber, Unterschriftsart (Papier oder elektronisch) und das Datum, an dem das Mandat unterschrieben wurde |
| **Beitrag** | die Zuweisung zu einer Beitragsgruppe: Monatsbeitrag, Turnus, Zahlungsart und Beginn (siehe 13.4) |

**Die IBAN steht am Mandat, nicht am Mitglied** – ein Mitglied ohne Mandat hat
in der App schlicht keine Bankverbindung. Der Knopf **„＋ Mitglied"** (Reiter
„Mitglieder") öffnet die Seite **„Mitglied aufnehmen"** (den **Aufnahme-Assistenten**):
Stammdaten → Mandat → Beitrag. Mandat und Beitrag lassen sich überspringen und
später nachholen – das Mandat in der Personenakte (Menü ⋯ → **„Mandat
verwalten"**), den Beitrag im Reiter *Beitragsgruppen* (13.4):

- **nur das Mitglied** – ohne Bankverbindung und ohne Beitrag.
- **Beitrag ohne Mandat** – für Überweiser und Barzahler (Zahlungsart
  *Überweisung*). Die App legt bei Fälligkeit trotzdem eine Forderung an, dann
  eben als Erinnerung.
- **Mandat ohne Beitrag** – wenn Sie nur gelegentlich etwas einziehen (über eine
  Einzelforderung, siehe 13.4).

> **Tragen Sie die E-Mail-Adresse ein.** Ohne sie kann die App die gesetzlich
> vorgeschriebene Vorankündigung nicht verschicken, und Sie müssen jedes
> Mitglied selbst benachrichtigen. Die Liste weist Sie bei jeder Zeile ohne
> Adresse darauf hin; über *nur Auffälligkeiten* sehen Sie alle auf einmal. Ohne
> Adresse lässt sich keine Lastschrift anlegen: der Assistent stellt die
> Zahlungsart dann auf *Überweisung*.

**Die Seite eines Mitglieds (Akte).** Ein Klick auf den Namen öffnet sie anstelle
der Liste. Links – auf schmalen Bildschirmen oben – springen Sie zu den Abschnitten.
Ändern Sie etwas an den Stammdaten, erscheint unten eine Leiste mit **„Speichern"**
und **„Verwerfen"**; alles andere (Mandat, Nextcloud-Konto, Austritt …) wirkt sofort
und braucht kein Speichern. **„Zur Mitgliederliste"** führt zurück, Suche und Filter
sind noch da. Bei ungespeicherten Eingaben fragt die App vorher nach. Jede Seite hat
eine eigene Adresse: Sie lässt sich als Lesezeichen ablegen, und die Zurück-Taste
des Browsers funktioniert.

**Sammelmail an die Mitglieder.** Der Knopf **„E-Mail-Adressen kopieren"** über
der Liste legt die Adressen der gerade gezeigten Mitglieder in die
Zwischenablage, durch Semikolon getrennt – einfügen im E-Mail-Programm, am
besten ins Feld „Bcc", damit die Empfänger einander nicht sehen. Ausgetretene
Mitglieder fehlen, jede Adresse steht nur einmal (Familien teilen sich oft eine),
und die Meldung nennt, wie viele Mitglieder mangels Adresse nicht dabei sind.
Mit der Suche oder *nur Auffälligkeiten* schränken Sie den Empfängerkreis vorher ein.

Die **Mandatsreferenz** vergibt die App selbst: Präfix und laufende Nummer (etwa
`M-17`; das Präfix stellt die Verwaltung unter *Mandate* ein, im Assistenten und
im Mandat lässt sich die Referenz auch von Hand vorgeben). Sie erscheint auf dem
Kontoauszug des Zahlers – teilen Sie sie ihm zusammen mit dem Mandatsformular
mit.

> Ein Mandat wird **widerrufen, nicht gelöscht**. Bereits erzeugte Einzüge
> verweisen darauf, und dieser Nachweis muss erhalten bleiben. Ein Mandat, das
> nie wirksam war, lässt sich als Entwurf verwerfen (siehe unten); auch das
> bleibt unter *Frühere Mandate* nachvollziehbar.

**Das Mandat in der Personenakte führen.** Über das Menü (⋯) der Zeile →
**„Mandat verwalten"** öffnet die Akte beim Abschnitt *SEPA-Mandat*. Er zeigt
den Zustand in Klartext, Referenz, Kontoinhaber, IBAN/BIC, Unterschriftsart
und -datum, das Ablaufdatum nach der 36-Monats-Regel und ob ein Nachweis
vorliegt – dazu die Hinweise, was gerade zu tun ist („Unterschrift fehlt",
„Klärung offen", „neues Mandat einholen", „Mandat ohne Nachweis", „Mandat
läuft in … Tagen ab"). *Verlauf* nennt zu jeder Änderung, wer sie wann
gemacht hat; unter *Frühere Mandate* stehen die beendeten.

| Zustand | Bedeutung | Das können Sie tun |
|---|---|---|
| **Entwurf** | Angaben liegen vor, die Unterschrift fehlt | Papier: das Unterschriftsdatum eintragen und **Aktivieren** – das Datum ist Pflicht und das Gate. Elektronisch: **Einmal-Link senden** bzw. erneut senden; die Akte zeigt, wann und an wen er ging und ob er abgelaufen ist. Bei Tippfehlern oder wenn das Mandat nicht zustande kommt: **Entwurf korrigieren** oder **Entwurf verwerfen** |
| **Aktiv** | einzugsfähig | **Bankverbindung ändern**, **Sperren**, **Mandat widerrufen** |
| **Ausgesetzt** | vorübergehend nicht einzugsfähig | **Entsperren**, **Mandat widerrufen** |
| **Erloschen** | widerrufen, ersetzt, verfallen, beendet oder als Entwurf verworfen | **Mandat anlegen** für ein neues |

**Sperren und Entsperren** verlangen jeweils eine Notiz; sie steht im Verlauf.
Eine Sperre beendet nichts, offene Forderungen bleiben offen. Eine Sperre nach
einer Rücklastschrift setzt die App selbst und kennzeichnet sie als solche –
entsperren müssen Sie von Hand, sobald der Fall geklärt ist. Endet ein
gesperrtes Mandat (etwa durch Widerruf), kann sich das Mitglied unter *Mein
Beitrag* kein neues Mandat selbst erteilen; das neue legen Sie an.

**Bankverbindung ändern** deckt drei Fälle ab: nur die **IBAN** hat sich
geändert (dasselbe Mandat bleibt, eine neue Unterschrift ist nicht nötig; die
Änderung meldet die App der Bank mit dem nächsten Einzug, bis dahin steht sie
als „offen" unter *Änderungen der Bankverbindung*), nur der **Name** war falsch
geschrieben (stille Korrektur) oder der **Kontoinhaber wechselt** (ein neues
Mandat entsteht, das alte ist „ersetzt"; mit Unterschriftsdatum ist es sofort
aktiv, ohne bleibt es Entwurf).

**Einen Entwurf korrigieren oder verwerfen.** Solange ein Mandat Entwurf ist,
wurde über es nie etwas eingezogen – deshalb brauchen Sie weder Widerruf noch
Amendment. **Entwurf korrigieren** ändert IBAN, BIC und Kontoinhaber direkt (der
Dialog ist mit den bisherigen Werten vorbelegt, jede Korrektur steht im
Verlauf, die IBAN dort nur maskiert). Bei einem **elektronischen** Entwurf macht
die Korrektur den bereits verschickten Einmal-Link ungültig – senden Sie danach
einen neuen; bei einem **Papier**-Entwurf müssen die Angaben zum unterschriebenen
Formular passen. **Entwurf verwerfen** beendet den Entwurf endgültig; der Grund
ist Pflicht und steht im Verlauf. Das Mandat erscheint danach unter *Frühere
Mandate* als „Entwurf verworfen" (kein Widerruf – es war nie wirksam, also geht
auch keine Zahlungsaufforderung raus) und für das Mitglied lässt sich ein neues
Mandat anlegen. Auch das Mitglied selbst kann unter *Mein Beitrag* seinen
Entwurf verwerfen, aber nicht korrigieren – es erteilt danach das Mandat mit den
richtigen Angaben neu.

**Der Widerruf ist endgültig** – ein widerrufenes Mandat lässt sich nicht
wieder aktivieren. Der Dialog zeigt die noch offene Summe und bietet als
erste Wahl an, was meist gemeint ist: *„Ich habe nur ein neues Konto → IBAN
ändern"*. Für offene Forderungen erhält das Mitglied eine Zahlungsaufforderung.

**Nachweis und Formular:** Das unterschriebene Mandat laden Sie als Datei
hoch (es landet im Nachweis-Ordner in Nextcloud) und können es wieder
herunterladen; **Mandatsformular öffnen** zeigt das druckfertige Formular
(Strg+P bzw. ⌘P).

**Das elektronische Mandat – was das Mitglied sieht.** **Einmal-Link senden**
schickt dem Mitglied eine Mail an seine hinterlegte Adresse (ohne Adresse geht
das nicht); kommt die Mail nicht an, zeigt die Akte den Link gleich nach dem
Senden zum direkten Weitergeben. Der Link gilt 14 Tage und nur einmal; er öffnet
ohne Anmeldung eine Seite mit dem Mandatstext,
den Angaben zum Konto und dem Knopf **„Ich stimme zu und erteile das Mandat"**.
Mit der Zustimmung ist das Mandat sofort aktiv – ein Papierformular braucht es
dafür nicht. Als Nachweis hält das Mandat fest, wann zugestimmt wurde, von
welcher IP-Adresse und mit welchem Browser, und unter welcher Fassung des
Mandatstexts. Ist der Link abgelaufen oder verloren, senden Sie einen neuen; der
alte wird damit ungültig.

**Der Mandatstext.** Der Text auf jedem Mandatsformular und auf der
Zustimmungsseite besteht aus einem **Pflichtblock**, den das Lastschriftverfahren
vorschreibt und der sich nicht ändern lässt, und einem **Rahmentext**, den Sie
ergänzen können – etwa um Hinweise zum Beitragseinzug oder zum Datenschutz.
Verwalter pflegen ihn unter *Nextcloud-Einstellungen → Vereinsbuchhaltung →
Mandats-Rechtstext*: Die Vorschau zeigt den Text mit Ihrem Vereinsnamen,
**„Neue Version speichern"** legt eine neue Fassung an. Frühere Fassungen bleiben
im Versionsverlauf; bestehende Mandate behalten die Fassung, die ihnen beim
Erteilen angezeigt wurde. Ändert ein App-Update den Pflichtblock, legt die App
selbst eine neue Fassung an und übernimmt Ihren Rahmentext. Den Mandatstext gibt
es nur auf Deutsch.

**Neue Fassung bestätigen lassen.** Eine neue Fassung ändert bestehende Mandate
nicht – wer schon ein Mandat hat, behält die Fassung, der er zugestimmt hat. Wollen
Sie, dass alle die neue bestätigen, zeigt der Abschnitt *Mitglieder die neue
Fassung bestätigen lassen* (unter dem Rahmentext), wie viele wirksame Mandate die
aktuelle Fassung schon tragen, wie viele noch nicht und wen Sie nicht per Mail
erreichen (nur auf Papier: das Mandatsformular drucken Sie in der Akte).
**„Zur erneuten Bestätigung anschreiben …"** schickt den übrigen je eine Mail mit
einem Link. Der Link öffnet ohne Anmeldung den aktuellen Mandatstext mit den
bisherigen Angaben (Referenz, Kontoinhaber, IBAN); ein Klick bestätigt. Es entsteht
**kein neues Mandat**: Referenz, Bankverbindung und Status bleiben, das Mandat wird
währenddessen unverändert weiter eingezogen – auch bei Mitgliedern, die nicht
reagieren. Als Nachweis ersetzt die Bestätigung Zeitpunkt, IP-Adresse, Browser und
Fassung des Mandats; im Verlauf steht, dass und wann zuvor zugestimmt wurde. Der
Versand ist ein Knopfdruck von Ihnen, nichts läuft von allein. Wer schon einen
gültigen Link hat, wird übersprungen, außer Sie setzen den Haken, ihn zu erinnern
(der frühere Link wird dann ungültig). Auch Papier-Mandate lassen sich so
elektronisch bestätigen; die Bestätigung zählt dort ebenfalls als Nachweis.

**Einzeln aus der Akte und im Self-Service.** Hat ein Mandat die aktuelle Fassung
noch nicht bestätigt, zeigt die Akte (*Mandat verwalten*) die Zeile *Mandatstext*
mit dem Stand des Links und den Knopf **„Zur Bestätigung des Mandatstexts
anschreiben"** (danach **„Erneut …"**); er schickt nur diesem Mitglied den Link und
zeigt ihn zum Weitergeben, falls die Mail nicht ankommt. Ohne Mailadresse bleibt der
Knopf aus. Mitglieder mit Konto sehen unter *Mein Beitrag* den Hinweis **„Mandatstext
aktualisiert"**: **„Neuen Text lesen und bestätigen"** zeigt den Text und bestätigt in
der angemeldeten Sitzung – ohne Mail-Umweg; wie bei jeder Änderung kommt eine
Quittungsmail, und im Verlauf steht der Konto-Name statt einer Mailadresse.

**Austritt und Löschen.** In der Akte steht das *Austrittsdatum* im Abschnitt
*Mitgliedschaft* neben dem Eintrittsdatum. Mit **„Austritt erklären"** gilt
der Austritt zum gewählten Datum (auch in der Zukunft); er lässt sich zurücknehmen,
solange er noch nicht wirksam sein muss. **Löschen** lässt sich ein Mitglied nur,
solange nichts an ihm hängt: kein Mandat (auch kein Entwurf und kein beendetes –
sie bleiben als Nachweis erhalten), keine Zuweisung und keine Forderung. Sonst
nennt die Akte statt des Knopfes den Grund. Für Datenschutzfälle gibt es die
Anonymisierung statt des Löschens (13.13). Mit dem Austritt enden alle
Zuweisungen des Mitglieds, auch seine regelmäßigen Spenden (13.4). Will es
weiter spenden, legen Sie danach eine neue Spende an.

**Beitrag auf der Seite des Mitglieds.** Der Abschnitt *Beitrag* zeigt
Beitragsgruppe, Betrag, Turnus und Zahlungsart, darunter die offenen Forderungen.
**„Beitrag ändern"**, **„Beitragsgruppe wechseln"** und **„Beitrag zuweisen"** wirken
wie in den Beitragsgruppen (13.4). Mit den Pfeilen oben rechts blättern Sie zum
vorherigen und nächsten Mitglied, in der Reihenfolge und mit dem Filter der Liste,
aus der Sie kommen.

**Spalten der Liste.** Über **„Spalten"** blenden Sie in der Mitgliederliste aus, was
Sie nicht brauchen; der Browser merkt sich die Auswahl.

**Geburtstage und Jubiläen.** Der Unterreiter von *Mitglieder* zeigt, wer in den nächsten drei Monaten,
in diesem oder im nächsten Jahr Geburtstag hat (dafür das *Geburtsdatum* in den
Stammdaten eintragen) oder ein Vereinsjubiläum feiert: nach 10, 20, 25, 30, 40 Jahren
und so weiter ab dem Beitritt. Runde Geburtstage (18, dann alle zehn Jahre, ab 70 alle
fünf) stehen fett. Ausgetretene, externe Spender und anonymisierte Mitglieder fehlen.

**Zusatzfelder.** Was der Verein über seine Mitglieder noch festhalten will –
Status aktiv/passiv, Funktion, Gruppe, Lizenz, Prüfungsdatum –, legen Sie selbst
als Feld an: *Nextcloud-Einstellungen → Vereinsbuchhaltung* → **„Zusatzfelder für
Mitglieder"** (nur Verwalter; der Link *Zusatzfelder verwalten* auf der Seite eines
Mitglieds führt dorthin). Jedes Feld hat eine Bezeichnung und einen Typ:

| Typ | Beispiel |
|---|---|
| Text, einzeilig (bis 500 Zeichen) | Lizenznummer |
| Text, mehrzeilig (bis 5000 Zeichen) | Werdegang |
| Zahl | Handicap |
| Datum | Prüfung am |
| Ja/Nein | Fotofreigabe – „keine Angabe" bleibt davon unterschieden |
| Auswahl (eine) | Status: aktiv, passiv |
| Auswahl (mehrere) | Funktion: Vorstand, Jugend, Trainer |

Ausgefüllt werden die Felder von Buchhaltern und Verwaltern beim Aufnehmen und in
der Akte, im Abschnitt *Weitere Angaben*. Eigene Abschnitte entstehen über den
**Bereich**: Felder mit demselben Bereich, zum Beispiel „Graduierungen“, stehen dort
zusammen unter dieser Überschrift, ebenso in der Datenübersicht. Mit **„In der
Mitgliederliste zeigen"** wird das Feld zur Spalte der Liste; bei Ja/Nein und
Auswahl steht zusätzlich ein Filter darüber (mit „ohne Angabe"). Die Suche findet
die Inhalte aller Zusatzfelder. Die Pfeile ändern die Reihenfolge.

**Pflichtfeld.** Mit **„Pflichtfeld"** lässt sich ein Mitglied ohne diese Angabe nicht
aufnehmen, und in der Akte bleibt *Speichern* aus, bis sie ergänzt ist; die Leiste
unten nennt, was fehlt. Das gilt für alle Mitglieder, auch für ausgetretene, nicht
aber für externe Spender. Beitrag, Mandat, Austritt und Dokumente gehen auch ohne die
Angabe, ebenso die Änderungen des Mitglieds selbst. Schon beim Einschalten sehen Sie, bei
wie vielen Mitgliedern sie fehlt. In der Mitgliederliste tragen diese die Marke
**„Angabe fehlt"**; *nur Auffälligkeiten* zeigt sie auf einmal. Bei Ja/Nein ist auch
„Nein" eine Angabe.

**Statistik.** Felder vom Typ Ja/Nein und Auswahl lassen sich mit **„In der Statistik
auswerten"** zählen. Der Unterreiter *Mitglieder → Statistik* zeigt dann je Feld, wie viele
Mitglieder welche Angabe haben, zum Beispiel aktive und passive, mit Anteil und „ohne
Angabe". Ein Klick auf einen Wert öffnet die Mitgliederliste mit genau diesen
Mitgliedern. Gezählt wird der heutige Stand ohne Ausgetretene, externe Spender und
anonymisierte Mitglieder; frühere Stände speichert die App nicht. Bei „Auswahl (mehrere)"
zählt ein Mitglied bei jeder seiner Angaben, die Summe kann also über 100 % liegen.
**„CSV"** lädt alle Zahlen herunter, ohne Namen.

- **Umbenennen** geht jederzeit, auch bei einer Auswahlmöglichkeit: Die neue
  Beschriftung gilt sofort bei allen Mitgliedern.
- Eine Auswahlmöglichkeit, die noch bei einem Mitglied gewählt ist, lässt sich
  nicht entfernen. Den **Typ** können Sie nur ändern, solange das Feld bei
  niemandem ausgefüllt ist.
- **Löschen** entfernt das Feld samt den Einträgen aller Mitglieder; die Rückfrage
  nennt, wie viele es sind.
- Namen fester Felder und Importspalten (E-Mail, Straße, IBAN …) sind vergeben.

Unter *Mein Beitrag* erscheinen die Felder nicht, wohl aber in der Datenübersicht
(13.13), die auch das Mitglied abrufen kann. Erfassen Sie deshalb nur, was der
Verein wirklich braucht, und keine Bemerkungen, die das Mitglied nicht lesen soll.

**Dokumente.** Im Abschnitt *Dokumente* der Akte legen Sie Dateien zu einem Mitglied ab,
zum Beispiel den Aufnahmeantrag oder eine Trainerlizenz: PDF oder Bild bis 20 MB, auf
Wunsch mit eigener Bezeichnung. Das wirkt sofort, ohne *Speichern*; bei einem neuen
Mitglied erscheint der Abschnitt nach dem Aufnehmen. Sehen und löschen können die Dateien
nur Buchhalter und Verwalter. In der Datenübersicht (13.13) steht, welche Dokumente es
gibt. Mit dem Löschen oder Anonymisieren des Mitglieds verschwinden sie.

> **Führungszeugnisse gehören nicht hierher.** In der Kinder- und Jugendhilfe dürfen
> Träger nach § 72a Abs. 5 SGB VIII nur festhalten, dass und mit welchem Datum ein
> Führungszeugnis eingesehen wurde und ob eine einschlägige Verurteilung vorliegt, nicht
> aber eine Kopie ablegen. Dafür eignet sich ein Zusatzfeld vom Typ Datum.

### 13.3 Viele Mitglieder auf einmal aufnehmen

Für einen Chor mit 200 Stimmen ist das Formular der falsche Weg. Nutzen Sie
im Reiter „Mitglieder" den Knopf **„Liste einlesen"**: eine
**CSV-Datei**, eine Zeile je Mitglied.

Erwartet werden diese Spalten – **Reihenfolge und Schreibweise sind egal**, und
unbekannte Spalten werden einfach übergangen:

| Spalte | Beispiel | Pflicht? |
|---|---|---|
| Name *oder* Konto *oder* Vorname + Nachname *oder* Organisation | `Katrin Brunner`, `k.brunner`, `Katrin` + `Brunner`, `Musikhaus Beispiel GmbH` | ja – eines davon; bei Vorname/Nachname ist der Nachname Pflicht |
| Geburtsdatum | `24.08.1987` | nein; nur bei Personen |
| Mitgliedsnummer | `0815` | nein, aber harter Dublettenschlüssel (siehe unten) |
| Eintritt | `01.03.2019` | nein – darf in der Vergangenheit liegen, ohne Angabe gilt der Importtag |
| Straße, PLZ, Ort, Telefon | `Musterweg 12`, `12345`, `Musterstadt`, `0123 456789` | nein |
| E-Mail | `k.brunner@example.org` | nein, aber dringend empfohlen |
| IBAN | `DE02 1203 0000 0000 2020 51` | nur wenn eingezogen werden soll |
| BIC | meist leer | nein – Pflicht bei Konten außerhalb des EWR (13.5) |
| Kontoinhaber | `Peter Brunner` | nein, sonst Anzeigename des Mitglieds |
| Mandat am | `15.01.2026` | ja, sobald eine IBAN dasteht |
| Mandatsreferenz | `ALT-0001` | nein, sonst vergibt die App eine |
| Beitragsgruppe | `Chormitglieder` | ja, sobald ein Beitrag entstehen soll – gibt es nur eine Gruppe, darf die Spalte fehlen |
| Betrag | `8,00` | nur wenn ein Beitrag entstehen soll – der **Monatsbeitrag**, unabhängig vom Turnus (bei einer Beitragsgruppe mit Beträgen *pro Jahr* der **Jahresbeitrag**, siehe 13.4). **`0`** bedeutet beitragsfrei (Passiv-, Ehren-, Fördermitglieder, Pausen). Leer, aber mit Start: der Standardbeitrag der Beitragsgruppe |
| Frequenz | `monatlich` | nein – ohne Angabe gilt **jährlich**, bei leerem Betrag der Standard-Turnus der Beitragsgruppe; bestimmt nur den Turnus, nicht den Betrag |
| Start | `01.02.2026` | ja, sobald ein Betrag über 0 dasteht – darf nicht in der Vergangenheit liegen. Bei **0 €** darf er fehlen: die Zuweisung gilt dann ab dem Importtag |

Eine Zeile ganz ohne IBAN und ohne Betrag ist gültig – dann entsteht nur das
Mitglied, Mandat und Beitrag lassen sich jederzeit über die Personenakte
nachtragen. Eine **beitragsfreie** Zeile (Betrag `0`) braucht dazu nur die
Beitragsgruppe – etwa „Ehrenmitglieder" mit 0 € Untergrenze (13.4): weder IBAN und
Mandat noch Startdatum oder Frequenz sind nötig, es wird nie etwas eingezogen.
Die Vorschau prüft vorher, ob der Betrag zur Untergrenze und der Turnus zur
Gruppe passt.

**Zusatzfelder (13.2)** werden mit eingelesen, wenn die Spalte so heißt wie das
Feld (Groß- und Kleinschreibung ist egal). Legen Sie die Felder also vor dem Import
an. Auswahlwerte müssen einer vorhandenen Auswahlmöglichkeit entsprechen, mehrere
trennen Sie mit Komma oder `|`; Ja/Nein-Felder verstehen `ja` und `nein`. Passt ein
Wert nicht, meldet das Prüfen die Zeile als Fehler. Fehlt dagegen ein **Pflichtfeld**,
wird die Zeile übernommen: Das Prüfen weist darauf hin, und das Mitglied trägt in der
Liste die Marke „Angabe fehlt", bis Sie sie ergänzen. So kommen auch die
Benutzerfelder aus einem anderen Vereinsprogramm mit.

Den Namen liest die App so: Ist **Organisation** gefüllt, entsteht eine
Organisation; sonst eine Person mit genau den Feldern **Vorname**/**Nachname**.
Steht nur **Name** da, wird er am ersten Leerzeichen geteilt – ein Name ohne
Leerzeichen oder mit Rechtsform (GmbH, e. V., eG, Stiftung …) gilt als
Organisation. Die Vorschau kennzeichnet Organisationen; „Nachname" allein ohne
Spalte „Vorname" wirkt wie „Name".

Datumsangaben dürfen `15.01.2026` oder `2026-01-15` lauten, Beträge `42,50`
oder `42.50`. Eine **Vorlage** zum Ausfüllen können Sie direkt herunterladen.

Englische Spaltenüberschriften versteht die App ebenfalls (`Name`, `Email`,
`IBAN`, `BIC`, `Mandate`, `Amount`, `Frequency`, `Start date`, `First name`,
`Last name`, `Organization`, `Street`, `ZIP`, `City`, `Phone`, `Joined`) – praktisch,
wenn die Liste aus einem englischsprachigen Programm kommt. Bei der Frequenz
gilt dasselbe: `monthly`, `quarterly`, `semiannual` und `yearly` werden neben
den deutschen Wörtern erkannt.

> **Beitragsgruppe mit Standardbeitrag (13.4)?** Dann darf die Betrag-Spalte
> für Zeilen mit demselben Satz leer bleiben – solange ein Startdatum dasteht,
> übernimmt die App automatisch Standardbeitrag und Standard-Turnus der
> Beitragsgruppe der Zeile. Nur Sonderfälle brauchen dann noch einen eigenen
> Betrag. Lässt sich keine Gruppe bestimmen (mehrere Gruppen, aber keine Spalte
> „Beitragsgruppe"), entsteht kein Beitrag; die Vorschau nennt den Grund.

Der Ablauf ist zweistufig: **„Prüfen"** ändert nichts und zeigt Ihnen für jede
Zeile, was entstehen würde und was nicht stimmt. Erst danach übernehmen Sie.
Fehlerhafte Zeilen werden übersprungen und einzeln benannt – ein Tippfehler in
Zeile 143 macht die 142 Zeilen davor nicht wertlos.
Das Prüfen meldet auch eine ungültige IBAN-Form, einen Beitragsbeginn in der
Vergangenheit und eine Mitgliedsnummer, die schon weiter oben in der Datei steht.

**Der Import legt nur an, er gleicht nie ab:** eine Zeile, deren
Mitgliedsnummer oder Nextcloud-Konto bereits existiert, wird komplett
übersprungen (kein doppeltes Mitglied, kein zweites Mandat). Trägt eine Zeile
denselben Namen wie ein bereits vorhandenes Mitglied, warnt die App nur –
Namen sind in Vereinen zu oft mehrdeutig, um sie als Dublettenschlüssel zu
verwenden. Eine Zeile ohne Mailadresse landet automatisch bei der Zahlungsart
„Überweisung", nicht bei Lastschrift (bei Zeilen mit IBAN warnt die Vorschau davor).

**Jedes per Import angelegte Mandat wird sofort aktiv.** Sobald mindestens
eine Zeile ein Mandat anlegen würde, verlangt die App vor dem Übernehmen die
Bestätigung „die unterschriebenen Mandate liegen vor" – das ersetzt die sonst
manuelle Freigabe je Mandat und setzt voraus, dass Sie die Papierform
tatsächlich vorliegen haben.

### 13.4 Beitragsgruppen, Zuweisungen und Fälligkeit

Was ein Mitglied zahlt, steht in einer **Zuweisung** zu einer
**Beitragsgruppe** (Reiter **„Beiträge" → Beitragsgruppen**):

- Die **Beitragsgruppe** trägt das Regelwerk: *Name*, *Untergrenze* und
  *Standardbeitrag* (je Monat), die *erlaubten Turnusse* in Monaten samt
  *Standard-Turnus* und ob die Gruppe *aktiv* ist. Eine inaktive Gruppe wird nicht mehr
  neu vergeben und lässt sich nicht beantragen; wer schon darin ist, zahlt normal
  weiter. Nur der Listenimport (13.3) kann sie noch zuweisen. Eine höhere Untergrenze
  setzen Sie über **„Untergrenze anheben"**: die Vorschau nennt vorher die
  betroffenen Zuweisungen, und bereits eingezogene Perioden werden nie neu
  berechnet.
- **Beträge pro Jahr:** Steht der Beitrag in Ihrer Satzung als Jahresbetrag
  (etwa 50 € im Jahr), stellen Sie an der Gruppe **„Beträge gelten" → *pro
  Jahr*** ein. Untergrenze, Standardbeitrag und der Beitrag jeder Zuweisung
  sind dann Jahresbeträge, und ein volles Beitragsjahr kostet genau diesen
  Betrag – 50 € lassen sich nicht ohne Rest auf zwölf Monate verteilen
  (12 × 4,17 € wären 50,04 €). Eingezogen wird bei diesen Gruppen nur
  jährlich. Der Schalter **„Angebrochenes Beitragsjahr anteilig berechnen"**
  legt fest, was bei Ein- oder Austritt im laufenden Jahr gilt: eingeschaltet
  Jahresbeitrag × Monate ÷ 12, auf den Cent gerundet (50 € ab Juni sind
  29,17 €), ausgeschaltet der volle Jahresbeitrag. Den Schalter können Sie
  jederzeit ändern, er wirkt auf künftig erzeugte Forderungen. Die Angabe *pro
  Monat* oder *pro Jahr* selbst steht fest, sobald die Gruppe Zuweisungen
  hat; eine Zuweisung wechselt auch nicht zwischen Gruppen mit
  unterschiedlicher Angabe – beenden Sie sie und legen Sie eine neue an.
- Die **Zuweisung** verbindet ein Mitglied mit einer Gruppe: *Monatsbeitrag*,
  *Turnus*, *Zahlungsart* (*Lastschrift* oder *Überweisung*) sowie *Gültig ab*
  und optional *Gültig bis*. Der **Monatsbeitrag ist der Ausgangswert**: der
  Betrag je Periode ergibt sich aus Monatsbeitrag × Turnus (10 € im Monat bei
  einem Turnus von 3 Monaten heißen 30 € je Quartal). **„Vorschau"** nennt vor
  dem Anlegen die erste Periode, den Einzugsbetrag und den voraussichtlichen
  Einzugstermin. **„Beitrag ändern"** (Menü ⋯ an der Zuweisung oder
  Menü ⋯ des Mitglieds → *Beitrag ändern*) stellt Monatsbeitrag, Turnus und
  Zahlungsart neu ein: beliebig über der Untergrenze, etwa wenn ein Mitglied
  ausnahmsweise mehr geben möchte. Die Vorschau erscheint von selbst und nennt, ab
  wann die Änderung gilt – bei einem schon angekündigten Einzug erst danach;
  gespeichert wird erst, wenn sie zum Stand der Felder passt. Eine Forderung,
  die der Tageslauf schon angelegt, aber noch nicht angekündigt hat (keine
  Vorabinfo, keine Zahlungsaufforderung), rechnet die App dabei neu: Betrag und
  Bezeichnung folgen der Änderung, Zeitraum und Einzugstermin bleiben. **Die Zahlungsart
  wirkt sofort** und kennt kein Sperrfenster: Stellen Sie auf *Überweisung* um,
  wird ab jetzt nichts mehr eingezogen, auch ein schon angekündigter Einzug
  nicht – offene wie künftige Forderungen überweist das Mitglied selbst, die
  Zahlungsaufforderung mit GiroCode kommt mit dem nächsten Tageslauf (13.8);
  nur ein bereits freigegebener Lauf wird noch ausgeführt.
  Ein bestehendes **Mandat bleibt dabei gültig** und wird nur nicht mehr genutzt;
  Sie können jederzeit auf *Lastschrift* zurückstellen (ohne einzugsfähiges
  Mandat erscheint dann eine Aufgabe, 13.9). So stellen Sie einzelne Personen
  um, ohne die Zuweisung zu beenden und neu anzulegen. **Das Mitglied bekommt die
  Änderung per E-Mail bestätigt** (Betrag, Turnus, Beitragsgruppe oder
  Zahlungsart, ab wann sie gilt, erster betroffener Einzug), in der Sprache
  seines Kontos; die Meldung nach
  dem Speichern sagt, ob die Mail rausging – ein Mitglied ohne Adresse bekommt keine,
  und die Änderung gilt trotzdem. **„Beenden"** beendet eine
  Zuweisung zum heutigen Tag; bereits erzeugte Forderungen bleiben unverändert. Eine
  Zuweisung, die erst künftig beginnt, lässt sich ebenfalls ändern; **„Zuweisung
  zurücknehmen"** nimmt sie zurück, sie wird dann nie wirksam. Die Tabelle nennt den
  **Status** (aktiv, ab …, beendet …, zurückgenommen); an beendeten und
  zurückgenommenen Zuweisungen gibt es keine Aktionen mehr.
- **Beitragsfrei:** Ein Monatsbeitrag von **0 €** ist erlaubt (die
  Untergrenze der Gruppe muss dafür 0 sein). Für eine solche Zuweisung entstehen
  **keine Forderungen**, es wird nichts eingezogen, und es ist kein Mandat nötig;
  die Mitgliederliste zeigt „beitragsfrei“. So lassen sich beitragsfreie
  Passiv- oder Ehrenmitglieder abbilden: Legen Sie dafür eine Beitragsgruppe mit
  0 € Untergrenze und Standardbeitrag an. Soll ein Mitglied nur **eine Zeit lang**
  nicht zahlen, tragen Sie stattdessen eine **Beitragspause** ein (siehe unten).
  Beitragsfreie Perioden hält die App im Hintergrund fest (sie erscheinen in
  keiner Liste), damit eine spätere Betragserhöhung sie nicht nachfordert.
- **Zuweisungen gelten nie rückwirkend:** *Gültig ab* darf nicht in der
  Vergangenheit liegen. Was für eine zurückliegende Zeit noch zu fordern ist,
  legen Sie als **Einzelforderung** an (**„+ Einzelforderung"**: freier Betrag
  mit eigenem Einzugstermin, auch ohne Mandat, z. B. für eine Nachzahlung oder
  eine Sondergebühr).

Aus den Zuweisungen entstehen die **Forderungen** von selbst: der tägliche Lauf
der App legt eine Forderung an, sobald der Einzugstermin ihrer Periode ins
**Vorwarnfenster** fällt (Standard 21 Tage vorher, siehe 13.5). Eine Forderung
ist dieselbe Zeile wie ein offener Posten und steht deshalb auch unter *Buchungen
→ Offene Posten*; ihren Zustand, Mahnstand und die Störfälle zeigt das Segment
*Forderungen* im Einzug (13.8).

Bei einem **neuen Mitglied** liegt der erste Einzugstermin so weit nach dem
Beitritt wie der Termin des Turnus nach dem Periodenbeginn (Einzug am 15. bei
Quartalsturnus: Beitritt am 1.12. → Einzug am 15.12.). Die erste Forderung
entsteht ebenfalls im Vorwarnfenster, also auch schon vor dem Beitritt. Wird das
Mitglied so spät erfasst, dass die Vorabinfo nicht mehr rechtzeitig rausgehen
kann, fährt die erste Forderung mit dem nächsten Termin des Turnus mit – das
sagt schon die Vorschau beim Anlegen.

**Die Mitgliederliste** (Reiter *Mitglieder*) zeigt je Mitglied das
Mandat (IBAN, bei Bedarf mit der Marke *Entwurf* oder *ausgesetzt*) und die
Zuweisung: *Betrag* ist der Betrag je Periode (Monatsbeitrag × Turnus),
*Frequenz* der Turnus, *Aktiv* nennt den Zustand der Zuweisung (*aktiv*,
*ab …*, *beendet …*), und *Nächste Fälligkeit* ist der früheste Termin unter den
noch fälligen Forderungen des Mitglieds (offen, im Einzug oder zurückgegeben;
eine laufende Stundung zählt mit ihrem Ende). Wer per Überweisung zahlt, steht
mit „Überweisung" statt „kein Mandat" da. Alles Weitere zu einem Mitglied steht im
Menü (⋯) am Zeilenende: **„Mitglied bearbeiten"** öffnet die Akte (Stammdaten,
Nextcloud-Konto, Austritt), **„Mandat verwalten"** die Akte beim Mandat und
**„Beitrag ändern"** öffnet gleich in der Liste den Dialog für Betrag und Turnus
(ohne Beitrag heißt der Eintrag **„Beitrag zuweisen"** und öffnet „Zuweisung anlegen"
mit dem Mitglied vorbelegt), **„Beitragsgruppe wechseln"** den Wechsel in eine
andere Gruppe: deren Standardbeitrag ist eingetragen, die Vorschau prüft Untergrenze
und erlaubten Turnus der neuen Gruppe. Hat ein Mitglied mehrere Zuweisungen, führen
beide Einträge zu *Beiträge → Beitragsgruppen*.
Ein Klick auf den Namen öffnet ebenfalls die Akte. *nur
Auffälligkeiten* zeigt Mitglieder ohne E-Mail-Adresse und solche, deren
Lastschrift-Zuweisung kein Mandat hat.

#### Beitrag pausieren

Ein Mitglied ist ein halbes Jahr im Ausland oder kann vorübergehend nicht zahlen?
Tragen Sie eine **Beitragspause** ein. Mitgliedschaft, Beitragsgruppe und Mandat
bleiben, wie sie sind; es fällt nur kein Beitrag an.

**So geht es:** Reiter *Mitglieder* → Mitglied anklicken → Abschnitt
**Beitrag** → **„Beitrag pausieren"**.

1. **Erster Monat ohne Beitrag** wählen (frühestens der laufende Monat).
2. **Letzter Monat ohne Beitrag** wählen – oder **„noch offen"** stehen lassen,
   wenn Sie das Ende noch nicht kennen.
3. **„Pause eintragen"**. Das Mitglied bekommt eine Mail.

Danach steht dort, seit wann und bis wann pausiert wird. Das können Sie jederzeit tun:

| Sie möchten … | Klicken Sie auf |
|---|---|
| ein Ende nachtragen oder verschieben | **„Ende festlegen"** bzw. **„Ende ändern"** |
| die Pause sofort beenden | **„Zum nächsten Monat beenden"** – ab dem nächsten Monat läuft der Beitrag wieder |
| eine Pause streichen, die noch nicht begonnen hat | **„Pause zurücknehmen"** |

**Welche Mails das Mitglied bekommt:** wenn die Pause eingetragen wird, wenn sich
ihr Ende ändert oder sie zurückgenommen wird, und zwei Wochen vor dem Ende eine
Erinnerung, dass der Beitrag bald wieder läuft. Hat das Mitglied keine
E-Mail-Adresse, sagt es Ihnen die Meldung nach dem Speichern.

**Gerechnet wird in ganzen Monaten.** Wer jährlich 120 € zahlt und von April bis
Juni pausiert, zahlt 30 € für Januar bis März und 60 € für Juli bis Dezember. Bei
jährlichem oder halbjährlichem Turnus kann es deshalb zwei Einzüge in einem
Zeitraum geben. Auch ein Jahresbeitrag, den die Gruppe sonst nicht anteilig
berechnet, wird um die Pausenmonate gekürzt.

**Was schon angekündigt oder bezahlt ist, bleibt bestehen.** Die App nennt diese
Beiträge unter der Pause. Soll das Mitglied sie nicht zahlen, stornieren Sie die
Forderung unter *Einzug → Forderungen*; ist schon bezahlt, erstatten Sie den
Betrag wie sonst auch.

In der Mitgliederliste steht statt „aktiv" dann „pausiert" oder „Pause bis …".
Regelmäßige Spenden laufen während einer Beitragspause weiter.

#### Ermäßigte Beiträge mit Nachweis

> **Freiwillig.** Diese Funktion ist aus, solange Sie keine Beitragsgruppe als
> ermäßigt markieren. Brauchen Sie keine Nachweise, können Sie den Abschnitt
> überspringen.

Viele Vereine haben einen günstigeren Beitrag für Studierende, Auszubildende oder
Menschen mit wenig Geld – solange sie einen Nachweis vorlegen. Die App erinnert
an den Nachweis, nimmt ihn entgegen und stellt den Beitrag um, wenn keiner mehr
kommt. Sie müssen nur noch **ansehen und bestätigen**.

**Einmal einrichten**

1. Legen Sie die Gruppe für den **normalen** Beitrag an, falls es sie noch nicht
   gibt (z. B. „Vollbeitrag", 20 €).
2. Öffnen Sie die **ermäßigte** Gruppe (z. B. „Studierende", 8 €) unter *Beiträge →
   Beitragsgruppen → Bearbeiten*, oder legen Sie sie neu an.
3. Schalten Sie **„Ermäßigter Beitrag: Mitglieder müssen einen Nachweis
   hochladen"** ein.
4. Wählen Sie bei **„Ohne gültigen Nachweis gilt"** die normale Gruppe, und
   schreiben Sie bei **„Was ist ein Nachweis?"** in Ihren Worten hin, was Sie
   sehen möchten – etwa „Immatrikulationsbescheinigung". Das Mitglied liest genau
   diesen Text.

5. Der Schalter **„Mitglieder können diese Ermäßigung selbst beantragen"** ist an.
   Schalten Sie ihn aus, wenn nur der Verein ermäßigen soll.

Zur Auswahl stehen nur passende Gruppen: Sie müssen dieselben Turnusse erlauben
und ihre Beträge ebenso pro Monat oder pro Jahr angeben. Sind schon Mitglieder in
der ermäßigten Gruppe, bittet die App sie ab dem nächsten Tag um einen Nachweis;
der Dialog sagt vorher, wie viele das sind.

**Was dann von selbst passiert**

| Wann | Was die App tut |
|---|---|
| Jemand kommt in die ermäßigte Gruppe | Mail mit der Bitte um einen Nachweis. Frist: **4 Wochen** |
| Ein Mitglied **beantragt** eine Ermäßigung | Bei Ihnen erscheint eine **Aufgabe**. Der Beitrag bleibt, bis Sie entscheiden |
| Das Mitglied lädt den Nachweis hoch | Bei Ihnen erscheint eine **Aufgabe** (Klemmbrett in der Kopfzeile), in der Liste die Marke **„Nachweis prüfen"** |
| Sie bestätigen oder lehnen ab | Das Mitglied bekommt eine Mail |
| 4 Wochen vor dem Ende der Ermäßigung | Mail mit der Bitte um einen neuen Nachweis |
| Die Frist ist vorbei und nichts kam | Das Mitglied wechselt in die **normale** Gruppe und erfährt per Mail, was es jetzt zahlt und ab wann |

Solange ein Nachweis auf Ihre Prüfung wartet, ändert sich **nichts** am Beitrag.
Eine Prüfung, die liegen bleibt, geht also nie zulasten des Mitglieds.

**Einen Nachweis prüfen**

1. Aufgabe anklicken (**„Zur Akte"**) oder das Mitglied öffnen, Abschnitt
   **Beitrag**.
2. **„Dokument ansehen"**.
3. Festlegen, **bis wann** die Ermäßigung gilt: ein Klick auf *In 6
   Monaten*, *In 12 Monaten*, *Jahresende* oder ein Semesterende, oder ein eigenes
   Datum. Für dauerhafte Ermäßigungen gibt es **„Gilt ohne Ablauf"**.
4. **„Ermäßigung bestätigen"**.

Passt der Nachweis nicht, klicken Sie auf **„Nachweis ablehnen …"** und schreiben
den Grund dazu. Das Mitglied liest ihn in der Mail und hat mindestens zwei Wochen
Zeit für einen neuen.

*Beispiel:* Im Oktober kommt eine Immatrikulationsbescheinigung für das
Wintersemester. Sie klicken auf *Ende Wintersemester (31.03.)* und bestätigen.
Anfang März bittet die App um die nächste Bescheinigung. Kommt bis zum 31. März
keine, gilt ab dem nächsten noch nicht angekündigten Einzug der Vollbeitrag.

**Wenn jemand eine Ermäßigung beantragt.** Wird zum Beispiel jemand arbeitslos,
muss der Vorstand nicht erst angeschrieben werden:

1. Das Mitglied klickt in **„Mein Bereich"** bei *Mein Beitrag* auf **„Ermäßigung
   beantragen"**. Es sieht die Ermäßigungen mit Betrag und nötigem Nachweis, wählt
   eine aus, wählt die Datei mit dem Nachweis und klickt auf **„Antrag absenden"**.
2. Sie bekommen eine **Aufgabe**, in der Liste steht die Marke **„Ermäßigung
   beantragt"**. In der Akte steht, von welcher in welche Gruppe
   das Mitglied wechseln möchte, was es dann zahlt und ab wann.
3. Sie prüfen wie oben und klicken auf **„Ermäßigung bestätigen"**. Die App wechselt
   die Beitragsgruppe und schickt dem Mitglied eine Mail. Mehr ist nicht zu tun.

Mit **„Antrag ablehnen …"** bleibt alles beim bisherigen Beitrag; das Mitglied
bekommt Ihre Begründung und kann es mit einem anderen Nachweis erneut versuchen.
Die Ermäßigung gilt ab dem nächsten noch nicht angekündigten Beitrag, nie
rückwirkend. Angeboten werden nur aktive Ermäßigungen, die zur Gruppe des Mitglieds
gehören, seinen Turnus erlauben und günstiger sind. Gibt es keine, fehlt der Knopf.

**Was das Mitglied sieht.** Unter **„Mein Bereich"** steht beim Beitrag, ob etwas zu
tun ist, bis wann und was sonst gilt – mit einem Knopf **„Nachweis hochladen"** (PDF
oder Foto). Wer den nächsten Nachweis schon früher hat, lädt ihn über **„Neuen
Nachweis hochladen"** hoch; die laufende Ermäßigung gilt bis zu Ihrer Prüfung
weiter. Das setzt den Self-Service voraus (13.11). Mitglieder ohne diesen
Zugang bittet die Mail, den Nachweis an den Vorstand zu schicken; Sie laden ihn
dann in der Akte mit **„Nachweis hochladen"** für das Mitglied hoch.

**Gut zu wissen**

- Mitglieder **ohne E-Mail-Adresse** bekommen keine Mail, die Frist läuft trotzdem.
  Sprechen Sie sie selbst an; die Frist steht in der Akte.
- Wer freiwillig **mehr** zahlt als den normalen Beitrag, behält beim Wechsel seinen
  Betrag.
- Kommt der Nachweis erst **nach** dem Wechsel, beantragt das Mitglied die Ermäßigung
  neu. Oder Sie stellen es mit *Beitragsgruppe wechseln* zurück und laden den Nachweis in der Akte hoch.
  Rückwirkend ändert sich nichts.
- Während einer **Beitragspause** ruht das alles. Danach beginnt eine neue Frist.
- Ein falsches Datum korrigieren Sie mit **„Ende ändern"**.
- **Datenschutz:** Die Dokumente liegen in der App, nicht in Ihren Dateien. Ansehen
  können sie nur Verwalter und Buchhalter. Aufgehoben wird nur der geltende
  Nachweis: abgelehnte und abgelöste löscht die App sofort, die übrigen, sobald
  das Mitglied nicht mehr ermäßigt ist. Datenübersicht, Sicherung und
  Anonymisierung (13.13) umfassen die Nachweise.

#### Regelmäßige Spenden per Lastschrift

Unter **„Beiträge" → Spenden** legen Sie Spenden an, die wie ein Beitrag
wiederkehrend eingezogen werden, mit demselben Mandat. **„+ Spende"** fragt nach
der Person, dem **Betrag je Einzug**, dem Turnus (monatlich, vierteljährlich
oder jährlich), dem **ersten Einzug** und auf Wunsch dem letzten Tag. Eine Person
kann mehrere Spenden nebeneinander haben.

- **Zusammen mit dem Beitrag:** Der Turnus einer Spende zählt ab ihrem ersten
  Einzug, nicht nach dem Terminplan. Fällt er auf den Einzugstermin des
  Beitrags, kommen beide in denselben Lauf und in eine Vorabinfo. Der Knopf
  **„Mit dem Beitrag am …"** trägt diesen Tag ein. Verschieben Sie später den
  Termin des Beitrags, bleibt der Termin der Spende stehen.
- **Der Betrag** gilt je Einzug und wird nie anteilig berechnet. Eine
  Untergrenze gibt es nicht.
- **Ändern und beenden** können Sie eine Spende im Menü (⋯) der Zeile. Was schon
  angekündigt ist, bleibt wie angekündigt. Eine Spende, die noch nicht begonnen
  hat, wird zurückgenommen.
- **Das Konto** kommt von der Spendengruppe, sonst gilt das *Standard-Erlöskonto
  für Spenden* (13.1). Die Gruppe „Spende" entsteht mit der ersten Spende von
  selbst; weitere, etwa für einen Bauzweck mit eigenem Konto, legen Sie unter
  *Beitragsgruppen* mit der Art *Spende* an.
- **Spenden werden nicht angemahnt.** Kommt eine Lastschrift zurück, steht die
  Forderung als Störfall da. Das Mitglied bekommt weder eine Zahlungsaufforderung
  noch eine weiterbelastete Bankgebühr.

**Externe Spender** sind Menschen oder Organisationen, die spenden, ohne Mitglied
zu sein. **„+ Externer Spender"** nimmt sie mit Anschrift und Mandat auf. Sie
zählen nicht als Mitglied, bekommen keinen Beitrag und kein Nextcloud-Konto. In
der Mitgliederliste erscheinen sie erst mit dem Häkchen **„auch externe
Spender"**. Wird jemand später Mitglied, schalten Sie in der Akte *Kein Mitglied,
nur Spender* aus; umgekehrt geht es nach dem Ende des Beitrags.

Eine **einmalige Spende** legen Sie als Einzelforderung mit dem Typ *Spende* an
(13.8). Wie Spenden in die Zuwendungsbestätigung kommen, steht in 13.12.

### 13.5 Einzug: Termin, Freigabe und Einreichung

Im Reiter **„Beiträge" → Einzug** zeigt das Segment **„Zeitstrahl & Läufe"** das
Beitragsjahr mit allen **Einzugsterminen** und einer Marke für HEUTE. Die Termine
stammen aus dem **Terminplan** (Knopf *Terminplan* am Zeitstrahl, siehe unten)
und aus Einzelforderungen mit eigenem Termin. Ein Klick auf einen
Termin zeigt seine Meilensteine und – solange nichts freigegeben ist – eine
**Vorschau**: wie viele Forderungen mit welcher Summe eingezogen würden und
welche Störfälle (13.9) dazu anstehen. Vor der Freigabe gibt es keinen Lauf, die
Vorschau speichert nichts.

**Terminplan.** Der Knopf *Terminplan* am Zeitstrahl öffnet ihn als Dialog. Je Turnus
steht der Einzugstag als Satz: „Einzug **14** Tage **nach** Beginn jeder
Periode". Perioden beginnen am Monatsersten; wer jeweils am 15. einziehen will,
trägt also 14 ein, und die Ansicht nennt den Tag („am 15. des ersten
Periodenmonats"). „vor" zieht den Einzug vor den Periodenbeginn. Darunter stehen
die Perioden eines Beitragsjahrs („1. Quartal · Jan.–März") mit ihrem
Einzugstermin samt Wochentag; die Termine rechnen beim Tippen mit. Der Dialog
beginnt mit dem Jahr, das der Zeitstrahl zeigt, die Pfeile blättern weiter.
**Termin ändern** gibt einer einzelnen Periode einen abweichenden Termin,
gewählt als Datum. Er gilt in jedem Beitragsjahr für dieselbe Periode,
denn gespeichert wird der Abstand zum Periodenbeginn – liegt ein Februar-Ende
dazwischen, kann der Tag deshalb in Schaltjahren um einen wandern, die Ansicht
weist darauf hin. Zwei Regeln prüft die App schon vor dem Speichern und nennt die
betroffenen Perioden mit Datum: Kein Termin darf auf oder vor dem der vorherigen
Periode liegen, und jeder bleibt im Beitragsjahr seiner Periode. **Speichern** in der
Fußleiste des Dialogs speichert alle geänderten Turnusse und schließt ihn;
**Verwerfen** an einem Turnus holt dessen gespeicherten Stand zurück. Wer mit
ungespeicherten Änderungen schließt (Abbrechen, Kreuz, Esc), wird vorher
gefragt, ob gespeichert oder verworfen werden soll.
Turnusse, die kein Mitglied nutzt, sind eingeklappt. Tritt ein Mitglied mitten
in einer Periode ein, zählen die Tage für seine erste Forderung ab dem
Eintrittsdatum. Unten zeigt eine Fristen-Leiste, wann für den nächsten Einzug
die Forderungen entstehen, die Vorabinfo rausgeht und der Lauf freigegeben sein
sollte.

**Ein Lauf gehört zu genau einem Einzugstermin** und bündelt alle einzugsfähigen
Forderungen dieses Termins. Der Ablauf, mit den Standardwerten der einstellbaren
Abstände:

| Zeitpunkt | Was geschieht |
|---|---|
| 21 Tage vor dem Einzug (*Vorwarnfenster*) | Die Forderungen entstehen, die Aufgabenliste (13.9) kündigt den nächsten Lauf an: Anzahl, Summe, Störfälle |
| 14 Tage vor dem Einzug (*Vorabinfo-Vorlauf*) | Die App verschickt die **Vorabinfo** per E-Mail – gebündelt je Mitglied, mit Betrag, Termin, Mandatsreferenz, Gläubiger-ID und dem frühesten Einzugstag. Ab dann ist die Periode „zu": ihr Betrag ändert sich nicht mehr |
| 5 Tage vor dem Einzug (*Freigabe-Vorlauf*) | Sie **geben den Lauf frei und reichen ihn ein**; ab hier steht „Freigabe fällig" in der Aufgabenliste |
| Einzugstermin | Die Bank belastet, frühestens an diesem Tag; eine Verschiebung auf einen Geschäftstag rechnet die Bank |

Die Vorabinfo verschickt die App nur an Mitglieder **mit E-Mail-Adresse**; allen
anderen müssen Sie die Vorankündigung selbst geben, die Aufgabenliste führt sie.
Haben Sie das getan, vermerken Sie es an der Forderung mit **„Vom Verein
informiert"** (13.8); der Störfall verschwindet dann.
Überweiser bekommen Forderungen, aber nie Einzugsposten, Vorabinfo oder Störfall.
Die Abstände stellen Sie ein: *Vorwarnfenster*, *Vorabinfo-Vorlauf* und
*Freigabe-Vorlauf* stehen zusammen in den Nextcloud-Einstellungen (*Beiträge &
SEPA* → *Beitragsjahr und Einzugszyklus*). SEPA verlangt die Vorabinfo
mindestens 14 Tage vor dem Einzug, sofern im Mandat nichts Kürzeres vereinbart
ist.

**Den Text der Vorabinfo anpassen.** Unter *Nextcloud-Einstellungen →
Vereinsbuchhaltung → Vorabinfo zum Einzug* legen Verwalter Anrede, Betreff und
Text fest. Ohne eigenen Text gilt der Standardtext der App, förmlich oder
geduzt. Ein eigener Text geht so hinaus, wie Sie ihn schreiben. Diese Platzhalter
setzt die App ein:

| Platzhalter | Wird ersetzt durch |
|---|---|
| `{name}`, `{vorname}` | Name und Vorname des Mitglieds |
| `{verein}` | Vereinsname |
| `{positionen}` | die Liste der Beträge mit Bezeichnung und Termin; **Pflicht** |
| `{summe}` | Summe aller Beträge |
| `{faelligkeit}` | frühester Einzugstag |
| `{mandatsreferenz}`, `{glaeubiger_id}` | Mandatsreferenz und Gläubiger-ID; fehlen sie im Text, ergänzt die App sie unter der Liste |
| `{iban}` | die maskierte IBAN |
| `{aenderungsfrist}` | der Tag, bis zu dem Änderungen gemeldet werden sollen: Einzugstag minus *Änderungsfrist* (Standard 5 Tage) |

Eine **Beitragsgruppe** kann einen eigenen Text haben: *Beitragsgruppen →
Bearbeiten → Eigene Vorabinfo zum Einzug für diese Gruppe*. Stehen in einer Mail
Forderungen aus Gruppen mit verschiedenen eigenen Texten, gilt der allgemeine.

**Eine Mail für mehrere Mitglieder mit demselben Konto** ist ein Schalter im
selben Abschnitt, standardmäßig aus. Stimmen IBAN, Kontoinhaber und
E-Mail-Adresse überein, etwa bei einer Familie, geht eine gemeinsame Mail
hinaus. Sie nennt die Beträge je Mitglied mit der jeweiligen Mandatsreferenz. Der
Einzug selbst bleibt je Forderung getrennt.

Freigabe und Einreichung sind zwei Schritte beim gewählten Termin:

- **Schritt 1 von 2 – „Freigeben & Datei erzeugen":** Beträge, IBAN und
  Kontoinhaber der Posten werden eingefroren und die **pain.008-Datei**
  erzeugt. Jeder Posten bekommt eine eigene End-to-End-ID, die nie
  wiederverwendet wird. Störfälle blockieren die Freigabe nicht: Forderungen
  ohne einzugsfähiges Mandat bleiben offen und kommen nicht in den Lauf, alle
  anderen gehen trotz Störfall in die Datei. Auch ein Termin in der
  Vergangenheit blockiert nichts.
- **Schritt 2 von 2 – „Datei ist bei der Bank eingereicht":** Mit **„XML
  herunterladen"** holen Sie die Datei und laden sie im Online-Banking hoch,
  danach bestätigen Sie die Einreichung. Das ist endgültig: ab dann lässt sich
  der Lauf weder verwerfen noch verschieben, und die beteiligten Mandate
  vermerken den Einzug – davon hängen die 36-Monats-Frist und die Art des
  Einzugs (Erst- oder Folgeeinzug) ab.

> **Vor dem ersten echten Einzug** die Datei mit dem Prüftool Ihrer Hausbank
> gegentesten. Das genaue Format weicht je nach Institut leicht ab.

**Konten außerhalb des EWR:** Für eine Lastschrift von einem Konto in einem
SEPA-Land außerhalb des Europäischen Wirtschaftsraums (etwa Schweiz oder
Vereinigtes Königreich; maßgeblich ist das Länderkürzel der IBAN) verlangen die
Banken die **BIC** und die vollständige **Anschrift** des Zahlers. Die App
fragt die BIC deshalb beim Speichern des Mandats ab (auch im Self-Service und
beim Mitgliederimport) und schreibt die Anschrift in die Datei – Straße mit
Hausnummer, PLZ und Ort sowie das Land. Das Mandat kennt keine eigene Anschrift
des Kontoinhabers: in die Datei kommt die Anschrift aus der **Mitglieder-Akte**,
auch wenn das Konto jemand anderem gehört. Wie BIC und IBAN wird sie bei der
Freigabe eingefroren. Fehlt die BIC oder ein Teil der Anschrift (auch das
Land), meldet die Vorschau des Termins einen Störfall mit *Handlungsbedarf* –
im Freigabedialog stehen diese Störfälle zuoberst –, ein freigegebener Lauf
ebenso. Wie alle Störfälle blockiert er nichts – die Lastschrift steht trotzdem
in der Datei, die Bank weist sie aber voraussichtlich zurück; vor dem Bestätigen
der Einreichung nennt die Rückfrage deshalb noch einmal, wie viele Lastschriften
das betrifft. Ergänzen Sie die Angaben (die BIC im Mandat, die Anschrift in der
Mitglieder-Akte), dann verwerfen Sie den Lauf und geben den Termin neu frei:
erst die neue Datei enthält sie, die alte bleibt unverändert. Läufe, die vor
dieser Version freigegeben wurden, haben keine eingefrorene Anschrift; sie
melden den Störfall ebenso. Für Konten im EWR ändert sich nichts.

Solange die Datei **nicht eingereicht** ist, lässt sich der Lauf noch ändern:

- **„Lauf verwerfen"** (Begründung ist Pflicht) löst ihn auf: die Posten bleiben
  als Historie stehen, die Forderungen sind wieder frei und gehen in einen neuen
  Lauf, die End-to-End-IDs werden nie wieder verwendet. Haben sich Mandatsdaten
  seit der Freigabe geändert, weist der Lauf darauf hin – verwerfen Sie ihn dann
  und geben Sie den Termin neu frei, die neue Datei enthält die aktuellen Daten.
  Eigens nennt der Lauf Posten, deren Mandat seitdem widerrufen, gesperrt oder
  beendet wurde: Die Datei zöge auch dort ein. „Eingereicht" bestätigen Sie
  dann nur nach einer eigenen Rückfrage – etwa wenn die Datei schon bei der
  Bank liegt.
- **„Termin verschieben"** geht nur nach hinten (ein früherer Termin würde die
  Vorlauffristen unterschreiten); die Datei trägt dann den neuen Termin, Kennung
  und End-to-End-IDs bleiben. Laden Sie sie danach neu herunter.

Ist die Datei schon bei der Bank, verwerfen Sie **nicht**, sondern bestätigen die
Einreichung: das Verwerfen ändert bei der Bank nichts, und die freien
Forderungen könnten sonst ein zweites Mal eingezogen werden. Einen Einzug, der
schon eingereicht ist, rufen Sie bei der Bank zurück.

Auf Wunsch legt die App eine **Kopie der Datei** in einem Nextcloud-Ordner ab
(*XML-Ablage*, Nextcloud-Einstellungen → *Beiträge & SEPA*; standardmäßig aus,
weil die Datei alle IBANs im Klartext enthält). In der Lauf-Ansicht steht die
IBAN dagegen immer maskiert.

### 13.6 Wenn das Geld da ist

Sobald die Sammelgutschrift auf Ihrem Vereinskonto steht, importieren Sie den
Kontoauszug wie gewohnt (Kapitel 3.2). Die Gutschrift erscheint dann im Segment
**„Bankabgleich"** (13.10): die App schlägt vor, welche Posten des Laufs sie
deckt, Sie beurteilen die Zeilen und **verbuchen** den Umsatz in einem Schritt –
die enthaltenen Forderungen werden dabei als bezahlt erledigt, bei 80
Mitgliedern also ein Verbuchen (nach dem Prüfen) statt achtzig Klicks.
Zurückgebuchte Zeilen bleiben offen: dieses Geld ist nicht gekommen.

Eine Buchung zum Einzug entsteht nie von selbst: der Kontoauszug ist die
Wahrheit, und erst Ihr Verbuchen macht daraus die Buchung (Bank im Soll, die
Erlöskonten im Haben).

### 13.7 Rücklastschriften

Kommt ein Einzug zurück (Konto nicht gedeckt, Mandat widersprochen), erkennt die
App das beim nächsten **Kontoauszugs-Import**: die Rücklastschrift erscheint im
Segment **„Bankabgleich"** (13.10), zugeordnet zu dem Posten, zu dem sie gehört,
mit dem **Grund in Klartext**. Nach dem Import meldet der Import-Dialog, wie
viele mögliche Rücklastschriften erkannt wurden; ein Lauf des Wachordners
vermerkt es im Protokoll. **Importregeln buchen eine erkannte Rücklastschrift
nicht**, auch wenn ihr Text zu einer Regel passt: der Umsatz bleibt für den
Bankabgleich unzugeordnet, sonst gälte die zurückgegebene Forderung weiter als
bezahlt.

Erst Ihr **Urteil und Verbuchen** löst aus, was die Zeile und die Vorschau
ankündigen: die Forderung wird wieder offen, je nach Grund wird das Mandat
gesperrt, und das Mitglied bekommt eine Zahlungsaufforderung (Tabelle der Folgen
in 13.10, Mahnstufen in 13.8). Eine Forderung wird nach einer Rücklastschrift
**nicht erneut per Lastschrift eingezogen**.

Die Erkennung nutzt die strukturierten Angaben des Kontoauszugs (CAMT:
End-to-End-ID, Mandatsreferenz, Rückgabegrund); bei Formaten ohne diese Angaben
liest sie notfalls den Verwendungszweck und liegt damit gelegentlich daneben.
Deshalb ist nichts davon automatisch: Sie beurteilen jede Zeile (*Ablehnen* oder
*Nicht zuordenbar*, ein Urteil lässt sich bis zum Verbuchen ändern). Eine
Rückgabe trifft oft erst ein, **nachdem** die Sammelgutschrift schon verbucht ist
– auch dann wird sie erkannt, und die Forderung wird wieder offen.

### 13.8 Forderungen, Mahnstand und Störfälle

Im Reiter **„Beiträge" → Einzug** zeigt das Segment **„Forderungen"** (neben
*Zeitstrahl & Läufe*) alle Forderungen an Mitglieder: Bezeichnung, Art
(*Beitrag*, *Gebühr* oder *Spende*), Fälligkeit, Betrag, **Zustand**, **Mahnstand** und
mögliche **Störfälle**. Die allgemeinen offenen Posten ohne Mitglied (Rechnungen
und Ähnliches) stehen weiter unter *Buchungen → Offene Posten*; die Forderungen
sehen Sie dort ebenfalls, aber nur zur Ansicht – bearbeitet werden sie
ausschließlich hier (Kapitel 4.5). Lesen dürfen es alle ab Revisor; vermerken,
stunden, erlassen und stornieren dürfen Buchhalter und Verwalter.

**Der Zustand** ist abgeleitet und steht in Klartext: *offen*, *im Einzug*
(in einem freigegebenen oder eingereichten Lauf, der Termin liegt noch vor
uns), *eingezogen* (Termin vorbei, keine Rückgabe), *zurückgegeben*
(Rücklastschrift), *erledigt (bezahlt)* bzw. *erledigt (erlassen)* und
*storniert*. Eine **gestundete** Forderung trägt zusätzlich die Marke
*gestundet bis …*. Vorgabe der Liste sind die **nicht beglichenen** Forderungen
(offen, im Einzug, zurückgegeben); über die Filter *Zustand*, *Störfall*,
*Mitglied* (Namensteil) und *Fällig von/bis* grenzen Sie ein. **Details**
klappt eine Forderung auf. **„Je Mitglied"** fasst dieselbe Auswahl je
Mitglied zusammen – die Mahnstufen gehen gebündelt je Mitglied raus.

**Der Mahnstand** zeigt die erreichte Stufe – *Zahlungsaufforderung*,
*Zahlungserinnerung*, *Mahnung*, *An Vorstand eskaliert* –, wann sie versandt
wurde und wann die **nächste Stufe fällig** wird (Abstand: *Mahnabstand* der
Verwaltung, vorbelegt mit 14 Tagen). Eine **Stundung pausiert** Zahlungserinnerung,
Mahnung und Eskalation bis einschließlich zu ihrem letzten Tag; danach läuft die
Mahnuhr von der zuletzt erreichten Stufe weiter. Lastschrift-Forderungen
bekommen die Zahlungsaufforderung erst nach einer Rücklastschrift oder einem
Widerruf, Überweiser-Forderungen kurz vor der Fälligkeit.

**Die Mails** gehen gebündelt je Mitglied raus – eine Mail mit einer Zeile je
offener Forderung, nur an Mitglieder mit E-Mail-Adresse. Jede Position trägt
einen eigenen **GiroCode** als Bildanhang (EPC-QR): die Banking-App des
Mitglieds scannt ihn und füllt Empfänger, IBAN, Betrag und Verwendungszweck
vor, sodass jede Forderung einzeln überwiesen wird statt als Sammelbetrag.
Die Positionen sind nummeriert, der Anhang „GiroCode-Position-1.png" gehört zu
Position 1 und so weiter. Je Position stehen außerdem Empfänger, IBAN, Betrag
und Verwendungszweck als Text in der Mail, zum Abschreiben oder Kopieren, falls
die Banking-App den Code nicht liest. Die IBAN kommt aus dem *Einziehenden
Konto* (13.1) – ist dort keine IBAN hinterlegt, gibt es weder Codes noch
Zahlungsdaten. Der Verwendungszweck nennt Bezeichnung, Zeitraum und die
**Forderungsnummer** („F-304"); steht sie im Zahlungstext der Gutschrift, schlägt
der Bankabgleich genau diese Forderung zuerst vor. Fehlt dem Server
die PHP-Erweiterung gd, geht die Mail ohne GiroCode raus (der Mailtext sagt ihn
dann nicht zu), und der Fehler steht im Nextcloud-Log.

**Störfälle** haben zwei Schweregrade, *Handlungsbedarf* und *Hinweis*, und
nennen die Ursache in Klartext – etwa „Vorabinfo konnte nicht rechtzeitig
verschickt werden", „kein einzugsfähiges Mandat" oder eine Rücklastschrift.
Niemand quittiert sie; sie verschwinden, sobald die Ursache behoben ist.
**„Mitglieder-Akte öffnen"** springt in die Akte des Mitglieds. Bei einer
Rücklastschrift steht der **Grund in Klartext**; den Rückgabecode der Bank sehen
nur Buchhalter und Verwalter, ein Revisor nicht.

**Erlass und Storno sind verschieden** – die Dialoge sagen es dazu:

| | Erlass | Storno |
|---|---|---|
| Bedeutung | Die Forderung **war berechtigt**, wir verzichten darauf | Die Forderung **hätte nie existieren dürfen** (doppelt, irrtümlich) |
| Wann | **jederzeit**, auch nach der Einreichung | **nur vor der Einreichung** |
| Pflicht | Begründung | Begründung |

Steckt eine Forderung schon in einem **eingereichten** Lauf, gibt es nur den
Erlass (oder den Vermerk *bezahlt*); in einem **freigegebenen** Lauf verwerfen
Sie zuerst den Lauf (*Zeitstrahl & Läufe*), weil die erzeugte Datei die
Forderung sonst weiter enthielte. Beides weist die App an der Stelle selbst aus.

**Als bezahlt markieren** vermerkt Zeitpunkt, Ihren Namen und eine optionale
Notiz – eine Buchung entsteht dadurch nicht, die Zahlung ordnen Sie wie gewohnt
dem Bankumsatz zu. **Stunden** verlangt das Datum „bis" und eine Begründung; je
Forderung gibt es höchstens eine laufende Stundung, **„Stundung aufheben"** beendet
sie vorzeitig. Eine Stundung (und ein Vermerk) hält einen Einzug nicht auf, der
schon in einer Datei steht oder bei der Bank liegt – dann warnt die App.
**„+ Einzelforderung"** legt eine manuelle Forderung an (freier Betrag, eigener
Einzugstermin, auch ohne Mandat), dieselbe Eingabe wie im Reiter
*Beitragsgruppen*. Sie können **mehrere Mitglieder auf einmal** wählen: für
jedes entsteht eine eigene Forderung mit denselben Angaben. Mit dem Typ *Spende*
ziehen Sie eine einmalige Spende ein, auch von externen Spendern (13.4).

**„Vom Verein informiert"** vermerkt an einer offenen Lastschrift-Forderung, dass
der Verein das Mitglied selbst angekündigt hat, etwa per Brief oder Rundschreiben
mit Betrag, Termin, Mandatsreferenz und Gläubiger-ID. Die App schickt dann keine
Vorabinfo mehr, und der Störfall zur fehlenden Vorabinfo entfällt. Betrag und
Turnus sind ab da gesperrt wie nach einer verschickten Mail. Die Details nennen,
wer das wann vermerkt hat.

### 13.9 Aufgaben und Hinweise in der Kopfzeile

Der Knopf mit dem Klemmbrett in der Kopfzeile (ab Buchhalter, solange das
Beitragsmodul genutzt wird) sammelt alles, was bei den Mitgliedern, Mandaten und
Forderungen Aufmerksamkeit braucht. Die Zahl am Knopf zählt nur den
**Handlungsbedarf**; **Hinweise** stehen im Fenster, machen aber nicht auf sich
aufmerksam. Quittieren gibt es nicht: eine Aufgabe verschwindet von selbst,
sobald ihre Ursache behoben ist. **„Zur Akte"** bzw. **„Zum Einzug"** springt dorthin,
wo Sie sie beheben.

| Aufgabe | Schweregrad | So verschwindet sie |
|---|---|---|
| Lastschrift gewollt, aber noch **kein Mandat** angelegt | Handlungsbedarf | Mandat anlegen und aktivieren, oder die Zuweisung auf Überweisung umstellen (*Beitrag ändern* → Zahlungsart, 13.4) |
| **Papier-Mandat im Entwurf**, Unterschrift fehlt | Handlungsbedarf | Unterschriftsdatum eintragen und das Mandat aktivieren |
| Elektronisches Mandat: Link abgelaufen (Hinweis, solange er noch gilt) | Handlungsbedarf / Hinweis | Link erneut senden oder auf Papier wechseln |
| **Mandat gesperrt**, Klärung offen – bei einer Sperre nach Rücklastschrift mit dem Grund in Klartext | Handlungsbedarf | Fall klären, Mandat entsperren (Notiz Pflicht) |
| **Mandat erloschen**, die Zuweisung verlangt aber weiter Lastschrift | Handlungsbedarf | Neues Mandat einholen oder auf Überweisung umstellen (*Beitrag ändern* → Zahlungsart, 13.4) |
| Mandat **ohne Nachweis** (nur aktive Papier-Mandate; abschaltbar mit *Auf Mandate ohne Nachweis hinweisen* in der Verwaltung) | Hinweis | Unterschriebenes Dokument im Mandat hochladen |
| Mandat **verfällt in N Tagen** (N: *Ablauf-Vorwarnung (Tage vor Verfall)* in der Verwaltung, vorbelegt mit 180) | Hinweis | Ein eingereichter Einzug setzt die 36-Monats-Frist neu in Gang |
| **Ausgetreten**, aber noch offene Forderungen – das Mandat bleibt aktiv | Hinweis | Forderungen begleichen oder erlassen; danach endet das Mandat von selbst |
| Rücklastschrift **ohne Wiedereinzug** (eine Zeile mit Anzahl und Summe) | Hinweis; **Handlungsbedarf**, sobald eine Ursache dringend ist (Konto nicht nutzbar, Widerspruch, verstorben, technisch, unbekannt – nur *Deckung fehlt* bleibt ein Hinweis) | Forderung bezahlt oder erlassen |
| Forderungen **nach Widerruf** des Mandats offen (eine Zeile) | Hinweis | Forderung bezahlt oder erlassen; ein neues Mandat nimmt sie wieder in den Einzug |
| **Überweiser-Forderungen überfällig** (eine Zeile) | Hinweis | Zahlung zuordnen oder Forderung erledigen |
| **Nachweis für einen ermäßigten Beitrag** eingereicht oder Ermäßigung beantragt (13.4) | Handlungsbedarf | In der Akte bestätigen oder ablehnen |
| Ermäßigung abgelaufen, der Beitrag ließ sich aber **nicht automatisch umstellen** | Handlungsbedarf | Beitragsgruppe von Hand wechseln |
| Vorabinfo nicht rechtzeitig verschickt, Freigabe fällig, Einreichung überfällig, Mahnstufe an den Vorstand eskaliert, nächster Lauf, anonymisierungsreifes Mitglied | je nach Fall | siehe 13.5, 13.8 und 13.13 (anonymisierungsreifes Mitglied: Hinweis, nie von selbst) |

Für ein Mitglied, dessen Mandat entworfen, gesperrt oder erloschen ist, steht
statt des allgemeinen „kein einzugsfähiges Mandat" nur die genauere Aufgabe in
der Liste – dasselbe Problem erscheint nicht doppelt.

Zwei Hinweise entstehen aus einem **Ereignis** statt aus einem Zustand: „Name:
Nextcloud-Konto wurde gelöscht, die Mailadresse wurde übernommen – bitte
prüfen" und „N Mitglieder übernommen — Namen/Mailadressen prüfen" (nach der
Umstellung auf die Mitgliederverwaltung). Auch sie müssen nicht weggeklickt werden: sie
verschwinden nach **30 Tagen**, früher, sobald das Mitglied wieder ein
Nextcloud-Konto hat oder es nicht mehr gibt (gelöscht oder anonymisiert).

### 13.10 Bankabgleich: Vorschläge prüfen und verbuchen

**Der Bankauszug ist die Wahrheit.** Eine Buchung zu einem Einzug entsteht erst,
wenn die Bank das Geld gebucht hat – und auch dann nicht von selbst: Im Reiter
**„Beiträge" → Einzug** zeigt das Segment **„Bankabgleich"**, was aus dem
Kontoauszugs-Import an Vorschlägen entstanden ist und auf Ihr Urteil wartet.
Lesen dürfen es alle ab Revisor; urteilen und verbuchen dürfen Buchhalter und
Verwalter.

Zwei Ansichten, jeweils mit der Zahl der wartenden Umsätze:

- **Einzüge und Rückgaben:** die Sammelgutschrift eines eigenen Einzugs und
  Rücklastschriften.
- **Zahlungseingänge:** Gutschriften ohne SEPA-Bezug (eine gewöhnliche
  Überweisung), deren Betrag auf eine offene Forderung passt.

**Einzugsgutschrift und Rücklastschrift.** Jeder Umsatz trägt oben Betrag, Art
und Zustand (*wartet auf Urteil*, *bereit zum Verbuchen*, *ohne Zuordnung
beurteilt*) sowie den Fortschritt, bei einem Sammler etwa **„4 von 12
beurteilt"**. **„Zeilen prüfen"** klappt die Zeilen auf: je Zeile, was die Bank
meldet (Betrag, End-to-End-ID, Mandatsreferenz), und die **Vorschläge** – alle
passenden Posten mit Mitglied, Forderung, Betrag und Einzugstermin, dazu die
**Begründung in Klartext**:

| Begründung | Heißt |
|---|---|
| Gleiche End-to-End-ID | Die ID, die die App in die Datei geschrieben hat, kommt von der Bank zurück: der sicherste Treffer. |
| Gleiche Mandatsreferenz und gleicher Betrag | Kein Treffer über die ID, aber Mandat und Betrag passen. Gibt es mehrere Posten dieses Mandats mit gleichem Betrag, stehen alle zur Auswahl. |
| Gleicher Betrag und gleiche Zahler-IBAN | Nur bei einer Rücklastschrift, nur ohne Referenzen: der schwächste Treffer, die App sagt dazu, dass Sie genau prüfen sollen. |

Eine Zahl wie „92 % sicher" gibt es nicht. Wo mehrere Posten passen, ist
**keiner vorausgewählt** – Sie wählen. Je Zeile haben Sie drei Möglichkeiten:
**Zuordnen** bzw. **Bestätigen** (bei genau einem Vorschlag), **Ablehnen** (der
Vorschlag stimmt nicht) oder **Nicht zuordenbar** (es gibt keinen passenden
Posten). Ein Urteil lässt sich mit **„Urteil ändern"** wieder ändern, solange
der Umsatz nicht gebucht ist. Ein Posten gehört zu höchstens **einer** Zeile:
hat ihn eine Zeile, bieten die anderen ihn nicht mehr an.

Bei einem Sammler spart **„Eindeutige Vorschläge bestätigen"** die Klicks: Der
Knopf bestätigt alle Zeilen, die genau einen Treffer über End-to-End-ID oder
Mandatsreferenz haben. Mehrdeutiges und der schwächste Treffer bleiben Ihnen
überlassen, und gebucht wird dabei noch nichts.

**Verbuchen** geht erst, wenn **alle** Zeilen beurteilt sind und mindestens eine
einem Posten zugeordnet ist – der Hinweis neben dem Knopf sagt, wie viele noch
fehlen. **„Verbuchen…"** öffnet die **Vorschau der Buchung**:

- **Sammelgutschrift:** die Bank im Soll, die Erlöse im Haben, **gruppiert nach
  Erlöskonto** („4000 Mitgliedsbeiträge · 80 Posten"). Die enthaltenen
  Forderungen werden als bezahlt erledigt und mit der Buchung verknüpft. Das
  Erlöskonto kommt von der Forderung, sonst gilt das **Standard-Erlöskonto**,
  für Spenden das eigene *Standard-Erlöskonto für Spenden*
  (Nextcloud-Einstellungen → Vereinsbuchhaltung → Beiträge & SEPA).
- **Rücklastschrift:** zwei Gegenkonto-Zeilen im Soll – der **Erlös zurück** auf
  das Erlöskonto der Forderung und die **Bankgebühr** auf das *Konto für
  Rücklastschriftgebühren* (ebenda) –, die Bank im Haben.

**Buchungsdatum ist das Datum des Bankumsatzes**, nicht das des ursprünglichen
Einzugs. Liegt der Umsatz in einem **abgeschlossenen Geschäftsjahr**, sagt die
Vorschau das, bevor Sie klicken, und der Knopf bleibt aus; ein Verwalter kann das
Geschäftsjahr in den Nextcloud-Einstellungen (Vereinsbuchhaltung →
Geschäftsjahr) wiedereröffnen. Dasselbe gilt für eine Summe, die nicht aufgeht:
Haben Sie Zeilen abgelehnt, deckt der Rest den Umsatz nicht – die Vorschau nennt
die Differenz, und den Umsatz buchen Sie dann unter *Buchungen → Zuzuordnen* von
Hand. Ein bereits gebuchter Umsatz lässt sich nicht noch einmal verbuchen.

**Rücklastschrift: Grund und Folgen.** Der **Grund steht in Klartext** („Mangels
Kontodeckung zurückgegeben", „Konto nicht nutzbar", „Vom Zahlungspflichtigen
widersprochen oder ohne gültiges Mandat" …); den **ISO-Code der Bank** sehen nur
Buchhalter und Verwalter. Schon an der Zeile und noch einmal in der Vorschau
steht, was beim Verbuchen **automatisch** geschieht, damit Sie nicht
überrascht werden:

| Grund | Mandat | Zahlungsaufforderung | Gebühr |
|---|---|---|---|
| Deckung fehlt | bleibt | sofort per E-Mail | Gebühren-Forderung, wenn die Weiterbelastung eingeschaltet ist |
| Konto nicht nutzbar | wird gesperrt | sofort per E-Mail | Gebühren-Forderung, wenn die Weiterbelastung eingeschaltet ist |
| Widerspruch, kein Mandat | wird gesperrt | sofort per E-Mail | – |
| Zahlungspflichtiger verstorben | wird gesperrt | keine | – |
| Technischer Fehler, unbekannt | bleibt | keine | – |

Die Forderung wird in jedem Fall wieder offen und **nicht erneut per Lastschrift
eingezogen**. Ist das Mandat schon gesperrt oder erloschen, bleibt es, wie es
ist. Die Zahlungsaufforderung geht nur an Mitglieder mit E-Mail-Adresse.

**Zahlungseingänge.** Jeder Vorschlag lautet „diese Gutschrift passt auf
Forderung X" mit Begründung (Betrag passt; steht zusätzlich der Name im
Zahlungstext, sagt die App es) und der Buchung, die entstünde: **Bank an
Erlöskonto**. **„Bestätigen und verbuchen"** bucht den Umsatz auf das Erlöskonto
der Forderung und schließt sie als bezahlt ab. **„Ablehnen"** merkt sich, dass
diese Gutschrift nicht zu dieser Forderung gehört – der Vorschlag kommt nicht
wieder; den Umsatz buchen Sie dann unter *Buchungen → Zuzuordnen* von Hand.
Beides fragt vorher nach. Fehlt der Forderung ein Erlöskonto und ist kein
Standard-Erlöskonto eingestellt, lässt sich der Vorschlag erst bestätigen, wenn
ein Verwalter eines einstellt.

### 13.11 „Mein Beitrag": der Bereich für Mitglieder

Mitglieder müssen für ihre eigenen Angaben nicht den Vorstand bemühen:
Unter **„Mein Bereich"** (in älteren Versionen „Mein Beitrag") – ein eigener Reiter
in der App – pflegen sie ihre Kontaktdaten, ändern ihren Beitrag und führen ihr Lastschriftmandat selbst.
Dafür ist **keine Buchhaltungsrolle** nötig, es gibt keinen Antrag, und jede
Änderung gilt sofort; die einzige Bremse ist eine Vorschau vor dem Speichern.

**Freischalten.** Zwei Dinge müssen zusammenkommen:

1. Ein Verwalter schaltet unter *Nextcloud-Einstellungen → Vereinsbuchhaltung →
   Beiträge & SEPA → Beitragsmodul* den Schalter **„Self-Service „Mein
   Beitrag" freischalten"** ein. Ab Werk ist er
   aus.
2. Das Mitglied ist in der Akte mit seinem Nextcloud-Konto verknüpft (13.2) –
   nach Ihrer Bestätigung, nie von selbst – und hat die Verknüpfung über den
   Link in seiner Mail bestätigt.

Optional dazu, direkt darunter: **„Mitglieder dürfen ihre Zahlungsart unter
„Mein Beitrag" selbst auf Überweisung umstellen"** (ab Werk aus). Erst mit
diesem Zusatzschalter sehen Mitglieder unter *Mein Beitrag* den Schalter
*Künftig selbst überweisen statt Lastschrift*; ohne ihn bleibt die Zahlungsart
Sache des Vorstands (13.4).

Wer beides erfüllt, sieht „Mein Bereich" mit dem Unterreiter **Beitrag**, auch ohne jede Rolle in der App. Hat
dieselbe Person zusätzlich eine Rolle (etwa die Schatzmeisterin, die selbst
Mitglied ist), steht der Reiter neben den übrigen. Ein Mitglied sieht dort immer
nur **seine eigenen** Angaben, nie die anderer Mitglieder; die interne Notiz der
Akte bleibt für das Mitglied unsichtbar.

Sind auch die **Auslagen** (4.6) eingeschaltet, hat „Mein Bereich" einen zweiten
Unterreiter **Auslagen**. Wer Rechnungen zur Zahlung einreichen darf (4.7), findet
dort den Unterreiter **Rechnungen**. Ist nur eine der Funktionen an, zeigt der Reiter
ihren Inhalt ohne Unterreiter-Leiste.

| Bereich | Das Mitglied kann | Das Mitglied kann nicht |
|---|---|---|
| **Meine Stammdaten** | Name, E-Mail, Telefon und Adresse ändern (**„Bearbeiten"**; das Land wählt es aus der Länderliste). Ändert sich die E-Mail-Adresse, bekommt zur Sicherheit auch die bisherige Adresse eine Mail darüber | Mitgliedsnummer sowie Eintritts- und Austrittsdatum ändern – das bleibt beim Vorstand |
| **Mein Beitrag** | den Monatsbeitrag erhöhen oder bis zur Untergrenze senken, den Turnus wechseln (nur die erlaubten). Die **„Vorschau"** nennt „Wirkt ab … · erster Einzug am … · Betrag …"; erst danach lässt sich speichern. Ist der Zusatzschalter gesetzt (oben), außerdem: die **Zahlungsart von Lastschrift auf Überweisung** umstellen (*Künftig selbst überweisen statt Lastschrift*) – das Mandat bleibt bestehen und wird nur nicht mehr genutzt, offene und künftige Beiträge überweist das Mitglied selbst. Bei einem ermäßigten Beitrag: den **Nachweis hochladen**, sonst eine **Ermäßigung beantragen** (13.4) | die Beitragsgruppe wechseln, den Beitrag pausieren, den Austritt erklären, die eigene Untergrenze ändern oder deren Begründung sehen; die Zahlungsart zurück auf Lastschrift stellen – das macht der Vorstand über *Beitrag ändern* (13.4) |
| **Mein SEPA-Lastschriftmandat** | ein Mandat erfassen und elektronisch erteilen (**„Mandat jetzt erteilen"**), einen von Ihnen angelegten elektronischen Entwurf bestätigen (**„Jetzt bestätigen"**) oder verwerfen, die **Bankverbindung ändern**, den **Kontoinhaber wechseln**, das Mandat **widerrufen** | ein Mandat aktivieren oder sperren – das bleibt beim Vorstand |

Hat das Mitglied regelmäßige Spenden (13.4), zeigt der Bereich sie mit Betrag,
Turnus und Laufzeit an. Ändern kann sie nur der Verein.

Die IBAN erscheint dem Mitglied immer maskiert. Zur **Bankverbindung ändern**
gehört dieselbe Unterscheidung wie in der Akte (13.2): hat sich nur die IBAN
geändert (dasselbe Konto, dieselbe Person), bleibt das Mandat bestehen; wechselt
der Kontoinhaber, wird ein neues Mandat elektronisch erteilt und das alte
erlischt als „ersetzt".

**Das Sperrfenster.** Betrag und Turnus ändern sich nicht mehr, sobald für eine
Periode die Vorabinfo (13.5) verschickt ist – dem Mitglied wurde ein Betrag
angekündigt. Eine Änderung, die deshalb erst später wirken dürfte, weist die App
zurück und erklärt warum – die Meldung nennt das Datum, ab dem sie möglich wäre –,
statt sie stillschweigend zu verschieben; der Vorstand kann sie in der Akte
vornehmen (13.4) – für bereits angekündigte Perioden ändert sich dann trotzdem
nichts mehr. Maßgeblich ist die späteste verschickte Vorabinfo, auch wenn eine
frühere Forderung keine bekommen hat (weil sie schon bezahlt oder beitragsfrei
war). Eine Zuweisung, die erst künftig beginnt, ist nicht gesperrt: ihre
Änderung gilt ab ihrem Beginn.

**Turnuswechsel ohne Lücke.** Ein Wechsel des Turnus darf keine Zeit ohne
Beitrag hinterlassen. Ist der Beitrag schon für eine Periode berechnet, geht
der Wechsel nur, wenn die nächste Periode des neuen Turnus direkt daran
anschließt. Wer im Februar von monatlich auf jährlich wechseln will, bekommt
deshalb eine Ablehnung mit den beiden Daten: sonst blieben März bis Dezember
ohne Beitrag. Der Wechsel auf einen kürzeren Turnus geht immer, der auf einen
längeren spätestens zum Ende des Beitragsjahres. Das gilt für Mitglieder wie
für die Verwaltung. Die **IBAN** kennt kein Sperrfenster: die Vorabinfo nennt
sie nicht oder nur maskiert (Platzhalter `{iban}`), und der Lauf friert sie erst bei der Freigabe ein – sie lässt sich bis
dahin ändern. Auch die **Zahlungsart** kennt keines: wechselt ein Mitglied nach
der Vorabinfo auf Überweisung, entfällt der angekündigte Einzug, die Forderung
bleibt offen, und der nächste Tageslauf schickt die Zahlungsaufforderung mit
GiroCode (13.8). Steckt die Forderung schon in einem freigegebenen Lauf, wird
dieser Einzug noch ausgeführt.

**Widerruf.** Der Dialog zeigt dieselben Dinge wie in der Akte: der Widerruf ist
endgültig, die noch offene Summe wird genannt (dafür geht dem Mitglied eine
Zahlungsaufforderung zu), und als erste Wahl steht „Ich habe nur ein neues Konto
→ IBAN ändern". Bei einem **ausgesetzten** Mandat lässt sich die IBAN nicht
ändern; der Dialog verweist das Mitglied dann an den Verein. Auch nach dem
Widerruf eines ausgesetzten Mandats erteilt das Mitglied kein neues selbst –
die Sperre hebt nur der Verein auf. Einen **Entwurf**
kann das Mitglied verwerfen, aber nicht korrigieren (13.2).

**Quittung und Spur.** Jede Änderung bestätigt die App dem Mitglied per Mail:
was sich geändert hat, ab wann und welcher Einzug als erster betroffen ist – auch
dann, wenn der Vorstand den Beitrag ändert (13.4; die Mail nennt ihn dann als
Urheber). Speichert das Mitglied seine Kontaktdaten unverändert, geht keine
Mail hinaus; Kontaktdaten-Änderungen und Aktivierungslinks sind je Stunde
begrenzt (20 bzw. 5). Die
Mail ist die Kopie, eine eigene Ereignisliste gibt es im Bereich nicht. Zusätzlich
erscheint ein Eintrag in der Nextcloud-**Aktivität** des Mitglieds (eigene Mail
dazu verschickt Nextcloud nur beim Widerruf, sofern das Mitglied es nicht in
seinen persönlichen Einstellungen abgestellt hat). Im Verlauf eines Mandats (13.2)
steht der Weg jeder Änderung: *Mitglied* (über „Mein Beitrag"), *Verein* (über
die Akte, auch an der eigenen) oder *System* (automatisch) – bei einer Person mit
beiden Rollen entscheidet der Weg, nicht die Person.

Mitglieder ohne Nextcloud-Konto erreichen „Mein Beitrag" nicht; für sie führt der
Vorstand die Angaben in der Akte (13.2) und unter *Beitragsgruppen* (13.4).

### 13.12 Beitragsbestätigung

Eine **informelle Bestätigung** über die in einem Beitragsjahr bezahlten Beiträge –
etwa für die Unterlagen eines Mitglieds. Sie ist eine **druckfertige Seite**
(Strg+P bzw. ⌘P, auch zum Speichern als PDF), kein gespeichertes Dokument: bei
jedem Öffnen entsteht sie neu aus dem aktuellen Stand. **Sie ist keine amtliche
Zuwendungsbestätigung nach § 10b EStG** und hat keine steuerliche Wirkung – die
Seite sagt das ausdrücklich.

**Wo.** Das Mitglied öffnet sie selbst unter *Mein Beitrag → Meine
Beitragsbestätigung* (13.11): **Beitragsjahr** wählen, **„Öffnen"**. Der
Vorstand öffnet sie in der Akte (13.2) im Abschnitt **„Beitragsbestätigung"**
– der Weg für Mitglieder ohne Nextcloud-Konto. Neben **„Öffnen"** lädt
**„PDF"** dieselbe Bestätigung als PDF-Datei herunter, etwa zum Weiterleiten
per Mail. Einen Sammellauf für alle
Mitglieder, einen Versand aus der App oder einen Link ohne Anmeldung gibt es
nicht. Zur Wahl stehen die Jahre mit mindestens einem bezahlten Beitrag und das
laufende.

**Was drinsteht.** Name, Adresse und Mitgliedsnummer des Mitglieds, darunter je
**bezahlter Beitragsforderung** die Fälligkeitsperiode, die Beschreibung und der
Betrag, am Ende die **Summe**. Dabei gilt:

- **Beitragsjahr, nicht Geschäftsjahr.** Das Beitragsjahr beginnt in dem Monat,
  den ein Verwalter unter *Beitragsjahr und Einzugszyklus* einstellt (13.1) –
  unabhängig vom Geschäftsjahr der Buchhaltung.
- **Nach Fälligkeitsperiode, nicht nach Zahlungsdatum.** Ein Beitrag für eine
  Periode des alten Jahres, der erst im neuen Jahr bezahlt wird, zählt zum alten
  Jahr.
- **Nur bezahlte Beiträge.** Gebühren (etwa weiterbelastete
  Rücklastschriftgebühren), stornierte und erlassene Forderungen fließen nie ein.

Fehlt dem Mitglied die Adresse, weist ein Hinweis auf dem Bildschirm („Adresse
jetzt hinterlegen") darauf hin; im Ausdruck erscheint er nicht.

#### Zuwendungsbestätigungen über Beiträge und Spenden

Ist der Verein steuerbegünstigt, kann die App die **amtliche Bestätigung über
Geldzuwendungen/Mitgliedsbeiträge** nach § 10b EStG ausstellen – nach den
verbindlichen Mustern des BMF (Schreiben vom 07.11.2013): als
**Sammelbestätigung** je Zuwendendem und **Kalenderjahr** oder als
**Einzelbestätigung** über eine einzelne Geldspende. Bestätigt werden
Mitgliedsbeiträge und **Geldspenden** von Mitgliedern wie von externen Spendern
(etwa Sponsoren); Sachspenden nicht. *Keine Steuerberatung:*
Klären Sie im Zweifel mit Finanzamt oder Steuerberatung, ob Ihre
Mitgliedsbeiträge abziehbar sind und wer unterschreibt.

**Einschalten.** *Nextcloud-Einstellungen → Vereinsbuchhaltung → Zuwendungsbestätigungen*
(eigener Abschnitt unter den Modulen, nur Verwalter). Der Schalter
**„Zuwendungsbestätigungen ausstellen"** wirkt sofort; danach erscheinen die
übrigen Angaben, die „Speichern" übernimmt:

- die **Grundlage der Steuerbegünstigung**: *Freistellungsbescheid* (bzw. Anlage
  zum Körperschaftsteuerbescheid, mit dem **Veranlagungszeitraum**) oder
  *Feststellung nach § 60a AO*; dazu **Finanzamt**, **Steuernummer** (ohne
  Angabe die aus *Verein → Angaben des Vereins*) und **Datum des Bescheids**;
- die **begünstigten Zwecke**, so wie sie im Bescheid stehen (z. B. „der
  Bildung und Erziehung (§ 52 Abs. 2 Satz 1 Nr. 7 AO)");
- **Ort** und **wer unterschreibt** (Name und Funktion unter der
  Unterschriftslinie) – oder das **maschinelle Verfahren** ohne Unterschrift,
  wenn es dem Finanzamt angezeigt ist (R 10b.1 Abs. 4 EStR);
- die Bestätigung, dass der Verein **keine Zwecke fördert, bei denen
  Mitgliedsbeiträge nicht abziehbar sind** – Sport, kulturelle Betätigungen der
  Freizeitgestaltung, Heimatpflege, Freizeitzwecke (§ 10b Abs. 1 Satz 8 EStG).
  Mit diesem Haken enthalten die Sammelbestätigungen der Mitglieder auch ihre
  Beiträge. Ohne ihn bestätigt die App nur Spenden und druckt den Satz des
  Musters, dass es sich nicht um einen nicht abziehbaren Mitgliedsbeitrag
  handelt;
- die **Spendenkonten**: Ertragskonten, auf denen Geldspenden gebucht werden
  (etwa *4100 Spenden*);
- der **Ablageordner** (Standard *Vereinsbuchhaltung/Zuwendungsbestätigungen*,
  je Jahr ein Unterordner; ohne Belegablage-Nutzer app-intern).

Name und Anschrift des Vereins kommen aus *Verein → Angaben des Vereins* (2.5);
diese Karte ist auch bei ausgeschaltetem Rechnungsmodul sichtbar.
Fehlt etwas, nennt die Akte es, statt auszustellen. Ist der Bescheid älter als
**5 Jahre** (Freistellung) bzw. **3 Jahre** (§ 60a AO), stellt die App ebenfalls
nichts aus – solche Bestätigungen erkennt das Finanzamt nicht an (§ 63 Abs. 5 AO).

**Spender zuordnen.** Unter *Buchungen* → **„Spenden"** (nur sichtbar, solange
die Funktion an ist; Buchhalter und Verwalter) stehen je Jahr alle Buchungen mit
Haben auf einem Spendenkonto – maßgeblich ist der Anteil auf den Spendenkonten,
bei einer Splitbuchung also nur dieser. Je Spende wird der **Spender** gewählt:
ein Mitglied oder ein Empfänger aus den Rechnungen als **externer Spender**
(**„Neuer externer Spender"** legt ihn mit Anschrift an). Das Häkchen
**„Verzicht auf Erstattung von Aufwendungen"** kennzeichnet eine
Aufwandsspende. Betrag und Datum kommen immer aus der Buchung; ändert sie sich,
gilt der neue Stand. Ist eine Spende bereits bestätigt, lässt sich ihr Spender
erst nach dem Stornieren der Bestätigung ändern; einen Empfänger, der als
Spender eingetragen ist, kann man nicht löschen.

**Per Lastschrift eingezogene Spenden** (13.4, 13.8) erscheinen hier von selbst,
sobald der Einzug im Bankabgleich verbucht ist, je Spende eine Zeile. Der Spender
steht schon fest, ob Mitglied oder externer Spender. Maßgeblich ist der
Typ *Spende* der Forderung, nicht das Konto. Kommt die Lastschrift zurück, zählt die Spende
nicht mehr. Eine Spende, die Sie nur von Hand als bezahlt markieren, hat keine
Buchung und wird deshalb nicht bestätigt.

**Einzelbestätigung.** **„Einzeln bestätigen"** stellt für eine Spende sofort die
Bestätigung nach dem Einzelmuster aus (frühestens ab dem Tag der Gutschrift) –
ohne Anlage, mit Betrag, Tag der Zuwendung und der Angabe zum Verzicht. Diese
Spende fehlt dann in der Sammelbestätigung des Jahres.

**Ausstellen.** In der Akte (13.2) zeigt der Abschnitt
**„Zuwendungsbestätigung"** jedes abgeschlossene Kalenderjahr mit Zuwendungen
(Beiträge und zugeordnete Spenden) und deren Summe; unter *Buchungen → Spenden*
stehen für das gewählte abgeschlossene Jahr alle Spender, auch die externen.
**„Ausstellen"** erzeugt die Sammelbestätigung mit einer
fortlaufenden Nummer (*ZB-2026-0001*) und legt das PDF als **Doppel** ab
(§ 50 Abs. 7 EStDV, zehn Jahre aufzubewahren). Das laufende Jahr lässt sich erst
nach seinem Ende bestätigen. Seite 1 ist die Bestätigung mit dem Betrag in
Ziffern und Buchstaben, danach folgt die **Anlage** mit jeder einzelnen Zahlung
(Datum, Verzicht auf Erstattung von Aufwendungen, Art – *Geldzuwendung* oder
*Mitgliedsbeitrag* –, Betrag) und der Gesamtsumme. Je Zuwendendem und Jahr gibt
es eine gültige Sammelbestätigung; einzeln bestätigte Spenden fehlen darin. Das Mitglied lädt sie unter *Mein Beitrag* herunter (13.11);
Mitglieder ohne Nextcloud-Konto bekommen das PDF aus der Akte.

**Welche Zahlungen.** Anders als bei der informellen Bestätigung zählt der
**Tag der Zahlung**, nicht die Fälligkeitsperiode: das Datum der Buchung, die
den Beitrag beglichen hat, ohne Buchung der Tag, an dem er als bezahlt markiert
wurde. Gebühren, stornierte und erlassene Forderungen zählen nie.

**Korrigieren.** Eine ausgestellte Bestätigung ändert sich nicht mehr. Ist sie
falsch – oder hat sich eine bestätigte Zahlung später geändert (etwa durch eine
Rücklastschrift; die Akte markiert sie dann als *überholt*) –, wird sie mit
Grund **storniert**; das PDF bleibt als Doppel erhalten. Danach lässt sich für
das Jahr (bzw. die Spende) eine neue ausstellen. Als *überholt* gilt eine
Bestätigung auch, wenn sich Betrag oder Verzicht einer bestätigten Spende
geändert haben. Ausstellen und Stornieren stehen im
Änderungsprotokoll.

**Die informelle Beitragsbestätigung entfällt**, solange Zuwendungsbestätigungen
eingeschaltet sind und die Beiträge enthalten: Das amtliche Muster bestätigt,
dass über die Beiträge keine weiteren Bestätigungen oder Beitragsquittungen
ausgestellt werden. Sind Mitgliedsbeiträge nicht abziehbar, bleibt sie.

### 13.13 Datenschutz: Datenübersicht und Anonymisierung

Das Modul speichert Namen, Kontaktdaten und Bankverbindungen. Zwei Werkzeuge
helfen, die Pflichten der DSGVO zu erfüllen – beide in der Akte (13.2), beide für
Buchhalter und Verwalter.

**Datenübersicht (Auskunft nach Art. 15 DSGVO).** Eine druckfertige Seite mit
allem, was zu einem Mitglied gespeichert ist: Stammdaten samt Zusatzfeldern, SEPA-Lastschriftmandate
(die IBAN maskiert) samt Rücklastschriften, Forderungen, Beitragszuweisungen und eine Liste der abgelegten Dokumente.
In der Akte: Abschnitt **„Datenübersicht (Art. 15 DSGVO)"** →
**„Datenübersicht öffnen"**; das Mitglied selbst findet sie unter *Mein Beitrag →
Meine Daten* (13.11). Wie die Beitragsbestätigung entsteht sie bei jedem Öffnen
neu und wird nicht gespeichert. Einen **strukturierten Export** nach Art. 20
bietet das Modul nicht.

**Anonymisierung (Art. 17 DSGVO).** Was ein Buchungsbeleg ist, darf die
Buchhaltung nicht löschen – das verlangt das Handelsrecht. Statt zu löschen,
schwärzt die App deshalb die Person und lässt die Zahlen stehen:

- **Wann.** Ein Mitglied ist **anonymisierungsreif** zehn Jahre nach Ende des
  Kalenderjahres seiner letzten zugehörigen Buchung (bezahlte Forderung,
  ausgezahlte Auslage, gebuchte Rücklastschrift, Spende): eine Buchung im Jahr
  2026 macht es ab dem 1. Januar 2037 reif. Eine Zuwendungsbestätigung zählt mit
  dem Tag, an dem sie ausgestellt wurde. Spenden und Bestätigungen, die auf den
  aus dem Mitglied angelegten Rechnungsempfänger lauten, zählen mit. Die Frist ist fest und keine Einstellung. Zusätzlich muss
  das Mitglied **ausgetreten** sein und darf **kein lebendes Mandat** mehr haben
  (Entwurf, aktiv oder ausgesetzt). Ohne jede Buchung läuft keine Frist.
- **Wer entscheidet.** Die App schlägt vor: In der Aufgabenliste (13.9) erscheint
  „… anonymisierungsreif". Ein Buchhalter oder Verwalter bestätigt **je Mitglied
  einzeln** mit **„Jetzt anonymisieren"** – nach einer deutlichen Rückfrage, denn
  es lässt sich nicht rückgängig machen. Automatisch geschieht nichts. Der
  Abschnitt **„Anonymisierung (Art. 17 DSGVO)"** der Akte nennt, ob und ab wann
  das Mitglied reif ist.
- **Was geschwärzt wird.** Name, Geburtsdatum, Kontaktdaten, interne Notiz und Zusatzfelder des Mitglieds;
  IBAN, BIC und Kontoinhaber all seiner Mandate, auch in den eingefrorenen
  Einzugsposten der Läufe (dort samt der eingefrorenen Anschrift bei Konten
  außerhalb des EWR); IP-Adresse und Browser der elektronischen Zustimmung;
  die hochgeladene Nachweisdatei des Mandats, soweit sie sich entfernen lässt; die Dokumente der Akte (gelöscht);
  die Freitexte der Historie – Sperr-, Stundungs-, Erlass- und
  Storno-Begründungen, die Begründung einer individuellen Untergrenze,
  Vertretungsnotizen und der Freitext einer Rücklastschrift. Als Debitor der
  Forderungen steht danach „Anonymisiertes Mitglied". Ebenso geschwärzt wird
  ein aus dem Mitglied angelegter Rechnungsempfänger (Name, Anschrift,
  Mailadresse, Notiz); er verschwindet aus der Empfängerauswahl und lässt sich
  nicht mehr bearbeiten, Kundennummer und Rechnungen bleiben. Die
  Zuwendungsbestätigungen beider werden samt PDF gelöscht.
- **Was bleibt.** Beträge, Daten, Zustände, Rückgabecodes und Mandatsreferenzen –
  das, was die Buchhaltung belegt. Die Akte ist danach schreibgeschützt und
  trägt den Vermerk der Anonymisierung.

Ein gelöschtes Nextcloud-Konto löst die Anonymisierung nicht aus, und die
Anonymisierung löst die Kontoverknüpfung nicht: beides ist voneinander
unabhängig (bei einem gelöschten Konto bleibt das Mitglied, die Mailadresse wird
übernommen und eine Aufgabe bittet um Prüfung, 13.9). Ist das Mitglied schon
anonymisiert, bleibt die Akte leer: Das verknüpfte Konto hat **keinen
Self-Service** mehr, kann also auch keine Kontaktdaten zurückschreiben, und beim
Löschen des Kontos wird keine Mailadresse übernommen.

**Verschlüsselte Bankverbindungen.** Die IBANs der Mitglieder und Zahler – am
Mandat, in den Einzugsposten und in den Bankumsätzen – und die Suchwerte der
Zuordnungsregeln legt die App verschlüsselt in der Datenbank ab (AES-256-GCM). Ein Datenbank-Dump oder
-Backup, das ohne die Nextcloud-Konfiguration in falsche Hände gerät, verrät sie
nicht. In der App ändert sich nichts: Wer die IBAN sehen darf, sieht sie wie
bisher. Der Schlüssel wird aus dem `secret` in der `config.php` der Nextcloud
abgeleitet. Daraus folgt zweierlei: Wer den Server selbst unter Kontrolle hat,
liest die IBANs weiterhin – die Verschlüsselung ersetzt keine Absicherung des
Servers. Und ein Datenbank-Backup ist nur mit der zugehörigen `config.php` vollständig
(12.3) – die Sicherung der App (*Sicherung und Umzug*, 12.3) enthält die IBANs
dagegen unter ihrem eigenen Passwort und braucht die `config.php` nicht. Die IBANs des Vereins selbst (Geldkonten, Gläubiger-IBAN) bleiben
unverschlüsselt; sie stehen ohnehin auf jedem Mandatsformular.

---

## 14. Anhang: Rollen, Kontotypen, Tastenkürzel, Glossar

### 14.1 Rollen und Rechte

| Rolle | Lesen | Buchen/Belege | Mitglieder, Mandate, Beiträge, Einzug bedienen (13.2–13.10) | Einstellungen des Beitragsmoduls (13.1), Berechtigungen, Geschäftsjahr, Reset |
|---|:---:|:---:|:---:|:---:|
| Revisor | ✓ | – | – | – |
| Buchhalter | ✓ | ✓ | ✓ | – |
| Verwalter | ✓ | ✓ | ✓ | ✓ |
| NC-Admin | ✓ | ✓ | ✓ | ✓ (immer) |

Auch die **Schnittstelle für Buchungsvorschläge anderer Apps** (4.1,
`docs/api/proposals.md`) folgt diesen Rollen: Der Revisor liest Vorschläge,
Kontenliste und Kostenstellen, der Buchhalter liefert, zieht zurück, bucht und
verwirft sie.

Im **Beitragsmodul** sind die Grenzen feiner. Die Spalte „Lesen" gilt dort nur für
den **Einzug**; was darüber hinausgeht, steht hier:

| Im Beitragsmodul | Revisor | Buchhalter | Verwalter |
|---|:---:|:---:|:---:|
| Einzug ansehen: Zeitstrahl, Läufe, Forderungen, Bankabgleich (IBAN maskiert) | ✓ | ✓ | ✓ |
| Mitglieder, Mandate, Beitragsgruppen und Zuweisungen sehen und bearbeiten samt Dokumenten und Statistik (die Reiter „Mitglieder", „Beitragsgruppen" und „Statistik") | – | ✓ | ✓ |
| Freigeben, Einreichen, Verwerfen, Termin verschieben, Forderungen bearbeiten, Bankabgleich beurteilen und verbuchen, anonymisieren | – | ✓ | ✓ |
| Einzugstage im Terminplan ändern (Terminverschiebung) | – | ✓ | ✓ |
| Aufgaben in der Kopfzeile (13.9) | – | ✓ | ✓ |
| Vorwarnfenster und Vorabinfo-Vorlauf, alle Einstellungen (13.1), Zusatzfelder festlegen (13.2), Mandats-Rechtstext | – | – | ✓ |
| „Mein Beitrag" (13.11) | unabhängig von der Rolle: Kontoverknüpfung und der Schalter der Verwaltung entscheiden | | |

### 14.2 Kontotypen und ihre Bedeutung

| Typ | Bedeutung | Natur | kumulativ? |
|---|---|---|---|
| Einnahmen | Erträge (Mitgliedsbeiträge, Spenden) | Haben | nein (je Zeitraum) |
| Ausgaben | Aufwendungen (Miete, Versicherungen) | Soll | nein (je Zeitraum) |
| Anlage/Umlauf | Vermögen (außer Bank/Kasse) | Soll | nein |
| Verbindlichkeit | Schulden | Haben | nein |
| Eigenkapital | Eigenkapital / Rücklagen | Haben | – |
| Bankkonto (Flag) | Geldkonto (Giro, Tagesgeld, Kasse) | Soll | **ja** (Kontostand) |

„Kumulativ" heißt: Das Konto trägt seinen Bestand über die Grenze des
Geschäftsjahres und zeigt den echten Kontostand, nicht nur die Bewegung des
Zeitraums. Das betrifft nur Geldkonten (Bank-Flag).

### 14.3 Tastenkürzel (Desktop)

- **N** – neue Buchung anlegen
- **/** – Suche fokussieren (im Konten-Tab die Baumsuche, sonst die
  Buchungs-Suche)
- **Esc** – schließt den obersten offenen Dialog, auch aus einem Eingabefeld
  heraus

### 14.4 Glossar

- **Soll / Haben** – die zwei Seiten einer Buchung („wo hin" / „wo her").
- **Gegenkonto** – das Konto, dem eine Bankbuchung zugeordnet wird (die
  „andere Seite" neben dem Bankkonto).
- **Geschäftsjahr / Zeitraum** – der benannte Abrechnungszeitraum mit
  Von- und Bis-Datum, auf den sich alle Auswertungen beziehen. Vorgabe ist
  das Kalenderjahr; es geht aber auch Oktober–September, das Schuljahr oder
  ein Semester (Kapitel 8.1). In der Kopfzeile heißt das Auswahlfeld
  „Zeitraum".
- **Buchungsnummer** – fortlaufende Nummer je Buchung, beginnt in jedem
  Zeitraum neu bei 1. Wichtig für die Lückenprüfung. Solange ein Zeitraum
  noch offen ist, sind die Nummern vorläufig: wird eine Buchung gelöscht,
  rücken die nachfolgenden Nummern automatisch auf, damit keine Lücke
  entsteht. Mit dem Abschluss werden sie endgültig und ändern sich nicht
  mehr.
- **Eröffnungssaldo** – Anfangsbestand eines Kontos (z. B. Kontostand zu
  Beginn des ersten Geschäftsjahres).
- **Geldbestand** – die Kontostände aller Geldkonten zusammengezählt, die
  Zahl rechts oben in der Kopfzeile. Einzelne Konten lassen sich davon
  ausnehmen (Kapitel 2.2); auf Kassenbericht, Vermögensübersicht und
  Saldenliste hat das keine Auswirkung.
- **Auswertungsgruppe** – eine Gruppierung (Abteilung, Projekt), getrennt
  ausgewiesen.
- **Festschreibung** – ein abgeschlossener, unveränderlicher Zeitraum.
- **Rumpfgeschäftsjahr** – ein verkürztes Geschäftsjahr, das beim Umstieg
  von einem Geschäftsjahr auf ein anderes entsteht (Kapitel 8.1).
- **Snapshot (Plan-Stand)** – eingefrorener Stand des Finanzplans zu einem
  Zeitpunkt (z. B. „Beschluss MV").
- **Protokoll (Audit-Log)** – Chronik aller Änderungen; einzelne Einträge lassen sich nicht ändern oder löschen.
- **Offener Posten** – eine noch nicht bezahlte Forderung (z. B. Beitrag,
  Rechnung) mit Fälligkeit; keine Buchung, sondern eine Merkliste bis zur
  Zahlung.
- **Rücklage** – zurückgelegte Vereinsmittel (frei, zweckgebunden oder für
  Wiederbeschaffung), als gekennzeichnetes Eigenkapital-Konto geführt.
- **CSV-CAMT / CAMT.053 / MT940** – die drei Formate, in denen Banken einen
  Kontoauszug zum Herunterladen anbieten. CAMT.053 (eine XML-Datei) ist das
  eindeutigste und deshalb die beste Wahl; die CSV ist am verbreitetsten,
  ihre Spalten benennt aber jede Bank anders. Siehe Kapitel 3.2.
- **Wachordner** – ein Nextcloud-Ordner, aus dem die App abgelegte
  Kontoauszüge von allein einliest (Kapitel 3.3). Er holt nichts bei der Bank
  ab; das Herunterladen bleibt Handarbeit.
- **Vorgemerkter Umsatz** – eine von der Bank angezeigte, aber noch nicht
  endgültig gebuchte Zahlung. Die App überspringt solche Umsätze, weil sich
  Betrag oder Text bis zur endgültigen Buchung noch ändern können.
- **Splittbuchung** – eine Buchung, deren Betrag auf mehrere Gegenkonten
  verteilt ist: eine Überweisung über Beitrag *und* Spende, eine Rechnung auf
  zwei Projekte. Soll und Haben bleiben in der Summe gleich, nur eine Seite
  hat mehrere Zeilen (Kapitel 4.1 und 4.2).
- **Inaktives Konto** – ein Konto, das aus allen Auswahllisten genommen wurde,
  dessen gebuchte Beträge und Historie aber unverändert bleiben. Der Weg für
  Konten, die nicht mehr gebraucht werden, sich wegen vorhandener Buchungen
  aber nicht löschen lassen (Kapitel 2.2).
- **Mitglied** – eine Person oder Organisation in der Mitgliederliste des
  Beitragsmoduls, auch ohne Nextcloud-Konto (Kapitel 13.2).
- **Mandat** – die Einzugsermächtigung eines Mitglieds mit IBAN, Kontoinhaber
  und Unterschrift (Papier oder elektronisch); Zustände *Entwurf*, *aktiv*,
  *ausgesetzt*, *erloschen*. Wird widerrufen, nicht gelöscht (Kapitel 13.2).
- **Mandatsreferenz** – die Kennung eines Mandats (z. B. `M-17`), die auf dem
  Kontoauszug des Zahlers erscheint (Kapitel 13.2).
- **Beitragsgruppe / Zuweisung** – die Gruppe trägt das Regelwerk (Untergrenze,
  erlaubte Turnusse), die Zuweisung verbindet ein Mitglied mit ihr:
  Monatsbeitrag, Turnus, Zahlungsart, Gültigkeit (Kapitel 13.4).
- **Beitragsjahr** – der Rahmen der Beitragsperioden; beginnt in einem
  einstellbaren Monat und ist vom Geschäftsjahr unabhängig (Kapitel 13.1).
- **Turnus** – der Abstand zwischen zwei Einzügen in Monaten (1, 2, 3, 4, 6
  oder 12; Kapitel 13.4).
- **Forderung** – ein Beitrag oder eine Gebühr, die ein Mitglied schuldet;
  technisch ein offener Posten mit Mitglied. Ihren Zustand (offen, im Einzug,
  eingezogen, zurückgegeben, erledigt, storniert) leitet die App ab (Kapitel
  13.8).
- **Vorabinfo** – die Mail, mit der die App den Einzug ankündigt; ab ihrem
  Versand ist der Betrag der Periode gesperrt (Kapitel 13.5).
- **Lauf** – der Einzug zu einem Termin: bei der Freigabe eingefrorene Posten
  samt pain.008-Datei (Kapitel 13.5).
- **Rücklastschrift** – eine von der Bank zurückgegebene Lastschrift mit
  Rückgabegrund; die App erkennt sie im Kontoauszug und verbucht sie nach Ihrem
  Urteil (Kapitel 13.7, 13.10).
- **GiroCode** – ein QR-Code (EPC-QR) im Anhang der Mahnmails, den die
  Banking-App scannt und daraus die Überweisung vorbefüllt (Kapitel 13.8).
- **Anonymisierung** – das Schwärzen der personenbezogenen Angaben eines
  Mitglieds nach der Aufbewahrungsfrist; Beträge und Daten bleiben (Kapitel
  13.13).

---

## 15. Rechnungen schreiben (optional)

Mit dem Rechnungsmodul stellt der Verein Rechnungen in seinem eigenen Namen aus – etwa für Hallenmiete, Kursgebühren, Sponsoring oder eine Festschrift. Jede festgeschriebene Rechnung steht als **offener Posten** in der App und wird beim Import des Kontoauszugs automatisch ihrer Zahlung zugeordnet. Das Modul ist optional und erscheint als Reiter **Rechnungen**, sobald es eingeschaltet ist.

> **Was es nicht ist:** Mitgliedsbeiträge laufen weiter über das Beitragsmodul (Kapitel 13). Ein echter Mitgliedsbeitrag ist umsatzsteuerlich keine Leistung gegen Entgelt; eine „Rechnung" dafür ist meist nicht nötig.

### 15.1 Einschalten und Angaben des Vereins

*Nextcloud-Einstellungen → Vereinsbuchhaltung → Rechnungen* (nur Verwalter):

1. **Rechnungsmodul einschalten.** Der Schalter wirkt sofort; erst danach erscheinen die übrigen Karten des Abschnitts. Die selten geänderten Schalter **Strukturierte Zahlungsreferenz verwenden** und **E-Rechnung beim Festschreiben erzeugen** stehen in derselben Karte eingeklappt unter *Erweitert*; die Zeile daneben nennt, welche davon an sind.
2. **Angaben des Vereins** eintragen – sie stehen oben im Abschnitt *Verein* (Karte *Angaben des Vereins*), weil auch die Zuwendungsbestätigungen sie brauchen. Pflicht nach § 14 Abs. 4 UStG sind Name und Anschrift sowie die **Steuernummer** (vom Finanzamt) oder die USt-IdNr. Register, Vorstand, Telefon und E-Mail erscheinen zusätzlich im Fuß der Rechnung. Den Vereinsnamen pflegen Sie weiter oben unter „Verein". Ist er für Rechnungen zu lang oder soll er dort anders lauten, tragen Sie einen **Namen auf Rechnungen** ein; er steht dann im Briefkopf, in der Absenderzeile, im Fuß, in der E-Rechnung und in den Rechnungs-Mails. Der **Kontoinhaber** (höchstens 70 Zeichen, so viel fasst der GiroCode) steht im Zahlungsblock und im GiroCode; leer gilt der Name auf Rechnungen.
3. **Steuer und Zahlung:** Die meisten kleinen Vereine sind **Kleinunternehmer** (§ 19 UStG) und weisen keine Umsatzsteuer aus; auf der Rechnung steht dann der vorgeschriebene Hinweis. Ob das für Ihren Verein gilt, klärt das Finanzamt oder Ihre Steuerberatung. Das **Konto für Zahlungsangaben und GiroCode** wählt die App selbst: das Konto des SEPA-Einzugs, sonst das einzige Geldkonto mit IBAN. Selbst wählen müssen Sie es nur, wenn mehrere Geldkonten eine IBAN haben; fehlt die IBAN, führt der Hinweis in der Prüfliste direkt zum Konto. Hat Ihr Verein mehrere Geldkonten mit IBAN (etwa eines für die Aktiven und eines für die Jugend), wählen Sie das Konto bei Bedarf **je Rechnung**: im Rechnungseditor unter *Weitere Angaben* → **Bankkonto für die Zahlung**. Ohne Wahl gilt das hier festgelegte Standardkonto; die Auswahl erscheint erst ab zwei Geldkonten mit IBAN. Die **BIC** aus den Einstellungen gehört zum Standardkonto und steht deshalb nur dort auf der Rechnung – bei einem anderen Konto bleibt sie weg (für SEPA-Überweisungen genügt die IBAN). Rechnungen aus einer Sammelrechnung oder einem Plan für wiederkehrende Rechnungen entstehen immer mit dem Standardkonto. Wird ein Konto später deaktiviert, nennen bereits geschriebene Rechnungen es weiter; neu wählen lässt es sich nicht mehr. Legen Sie außerdem das **Zahlungsziel** in Tagen fest und ab wann es zählt: ab dem **Rechnungsdatum** oder ab dem **Leistungsdatum** (bei einem Leistungszeitraum ab dessen Ende). Ab dem Leistungsdatum sind auch negative Tage möglich, etwa −3 für „drei Tage vor dem Auftritt“; bei einem Zeitraum zählen sie ab dessen Beginn. Der Editor trägt das Ziel danach selbst ein und passt es an, wenn Sie Rechnungs- oder Leistungsdatum ändern – bis Sie es von Hand überschreiben. Vor dem Rechnungsdatum liegt es nie. Bei Bedarf legen Sie hier auch Standardtexte fest. Einen eigenen **Hinweistext zur Steuer** und die **BIC** finden Sie in dieser Karte unter *Erweitert*; ist dort etwas eingetragen, steht der Bereich offen.
4. **Rechnungsnummern:** Voreingestellt ist `RE-{JJJJ}-{NNNN}` (z. B. `RE-2026-0042`), jedes Jahr neu ab 1; Stornorechnungen zählen getrennt (`ST-…`). Mit `{MM}` kommt der Monat des Rechnungsdatums dazu, etwa `RE-{JJJJ}{MM}-{NNNN}` für `RE-202611-0001`; der Zähler kann dann auch jeden Monat neu ab 1 beginnen. Die Nummern sind fortlaufend und einmalig – ändern Sie das Muster nur, bevor Sie die erste Rechnung schreiben. Mit dem Schalter **Rechnungsnummer nach dem Leistungsdatum vergeben** folgen Jahr und Monat der Nummer dem Leistungsdatum statt dem Rechnungsdatum (bei einem Leistungszeitraum dessen Beginn): Ein Auftritt im Januar 2027, den Sie schon im November 2026 berechnen, bekommt dann `RE-2027-0001`, eine Rechnung für 2026 danach wieder die nächste Nummer aus 2026. Jedes Jahr (jeder Monat) führt dafür seinen eigenen Zähler weiter; das Rechnungsdatum bleibt der Tag, an dem Sie die Rechnung ausstellen. Stornorechnungen folgen immer ihrem eigenen Datum. Auch ohne den Schalter lässt sich nach dem Jahreswechsel noch eine Rechnung mit Datum im alten Jahr festschreiben – sie setzt dessen Nummern fort. Nur für Jahre, die vor dem Update auf diese Version abgeschlossen waren, ist kein Zählerstand mehr bekannt; ein Datum dort lehnt die App ab.

Solange Pflichtangaben fehlen, lässt sich keine Rechnung festschreiben; die App sagt, was fehlt.

### 15.2 Empfänger

Beim Schreiben wählen Sie den Empfänger aus den bereits angelegten Empfängern oder aus den **Mitgliedern** (die Adresse kommt aus der Mitgliederakte); mit **Neu** legen Sie einen Empfänger an, auch mit E-Mail-Adresse für den Versand und – für Behörden – der **Leitweg-ID**. Die Anschrift wird beim Festschreiben in die Rechnung übernommen: Spätere Änderungen am Empfänger ändern eine fertige Rechnung nie.

**Empfänger ändern oder ergänzen:** Der Filter **Empfänger** im Reiter *Rechnungen* zeigt alle angelegten Empfänger mit Anschrift, E-Mail-Adresse und Kundennummer. Dort suchen Sie, legen neue an, ändern sie mit dem Stift oder löschen sie. Wer noch in einem Entwurf oder einem Plan steht oder als Spender eingetragen ist, lässt sich nicht löschen. Im Rechnungseditor öffnet der Stift neben dem Feld *Empfänger* dieselben Angaben.

**Umgezogene Mitglieder:** Die Adresse aus der Mitgliederakte wird nur beim ersten Mal übernommen, damit eine abweichende Rechnungsanschrift erhalten bleibt. Steht in der Akte später eine andere, vollständige Adresse, weist der Rechnungseditor darauf hin; **Adresse übernehmen** trägt sie beim Empfänger ein.

### 15.3 Eine Rechnung schreiben

**Rechnungen → Neue Rechnung.** Der Entwurf speichert sich kurz nach jeder Änderung selbst. In der Rechnungsliste sortiert ein Klick auf eine Spaltenüberschrift die Tabelle, ein zweiter Klick dreht die Reihenfolge um.

- **Rechnungsdaten:** Rechnungsdatum, Zahlungsziel und der **Leistungszeitpunkt** – ein Datum oder ein Zeitraum, beides ist Pflichtangabe.
- **Positionen:** Bezeichnung, Menge, Einheit, Einzelpreis, optional Rabatt und eine Beschreibung. Jede Position braucht ein **Erlöskonto** (ein Einnahmenkonto); darauf wird später die Zahlung gebucht. Mit den Pfeilen sortieren Sie um. Die Summe rechnet mit.
- **Steuer und Texte:** Bei Kleinunternehmern steht der Hinweis nach § 19 UStG automatisch auf der Rechnung. Wer steuerbefreit ist, trägt den Befreiungshinweis ein (z. B. „Steuerfrei nach § 4 Nr. 22 UStG"). Einleitung, Schlusstext und Zahlungsbedingungen sind frei.
- **Vorschau** zeigt das PDF mit dem Wasserzeichen „ENTWURF".

Buchhalter dürfen Entwürfe anlegen; **Festschreiben, Versenden und Stornieren** sind Verwaltern vorbehalten.

### 15.4 Festschreiben

**Festschreiben …** prüft die Pflichtangaben (Anschrift und Steuernummer des Vereins, Empfänger, Leistungszeitpunkt, Positionen, Betrag). Unter **Zur Beachtung** nennt der Editor Hinweise, die das Festschreiben nicht verhindern: eine Position auf einem Konto des ideellen Bereichs (**Spenden und echte Mitgliedsbeiträge sind keine Rechnung** – dafür gibt es die Zuwendungsbestätigung bzw. das Beitragsmodul), ein eingetragener Verein ohne „e. V.“ im Namen und eine fehlende Bankverbindung. Optional druckt die Rechnung einen **Hinweis auf die Gemeinnützigkeit** (Einstellungen → Verein → Angaben des Vereins); er ersetzt keinen Steuerhinweis. Danach:

- bekommt die Rechnung ihre **Nummer** und ist **unveränderlich** – korrigieren lässt sie sich nur durch Stornieren;
- entsteht das **PDF** (PDF/A-3b, mit GiroCode zum Scannen in der Banking-App) und liegt als Datei im Home des Belegablage-Nutzers unter `Vereinsbuchhaltung/Rechnungen/<Jahr>/` (der Ordner lässt sich in den Rechnungs-Einstellungen ändern; der Pfad beginnt im Home dieses Nutzers, nicht im eigenen); die Prüfsumme (SHA-256) zeigt später, ob die Datei verändert wurde;
- entsteht der **offene Posten** mit der Rechnungsnummer als Referenz.

Es wird noch **nichts gebucht**: Die App arbeitet nach dem Ist-Prinzip, gebucht wird erst, wenn das Geld da ist.

### 15.5 Versenden

Im Detail der Rechnung: **Per E-Mail senden**. Empfänger-Adresse, Betreff und Text sind vorbelegt und vor dem Senden änderbar, das PDF hängt an. Die Vorlage und ihre Platzhalter (`{nummer}`, `{betrag}`, `{faellig}`, `{verein}`, `{empfaenger}`) pflegen Sie in den Einstellungen. Alternativ laden Sie das PDF herunter und verschicken oder drucken es selbst.

**Kopie an Vorstand:** Tragen Sie in den Einstellungen unter **Rechnungen → E-Mails und Vorlagen** die E-Mail-Adresse des Vorstands ein. Dann zeigt der Versanddialog den Schalter **Kopie an Vorstand**; ist er an, geht die Mail zusätzlich als Blindkopie an diese Adresse, der Empfänger sieht sie nicht. Ohne Adresse erscheint der Schalter nicht.

**Testversand:** **Test an mich senden** im Versand- und im Mahndialog schickt dieselbe Mail mit „[TEST]“ im Betreff an die E-Mail-Adresse Ihres Nextcloud-Kontos (persönliche Einstellungen). An der Rechnung ändert sich nichts: Sie gilt nicht als versendet, es entsteht keine Mahnung, kein Protokolleintrag und keine abgelegte Datei, der Vorstand bekommt keine Kopie. Für Entwürfe gibt es **Testversand …** mit dem Vorschau-PDF – so prüfen Sie Absender, Logo und Text, bevor die erste Rechnung hinausgeht.

### 15.6 Zahlungseingang zuordnen

- **Beim Import:** Steht die Rechnungsnummer im Verwendungszweck (auch als `RE 2026 0042` oder `RE20260042`) und stimmt der Betrag genau, bucht der Import die Zahlung **selbst**: Geldkonto an Erlöskonto, mit der Rechnungsnummer als Belegnummer. Das lässt sich in den Einstellungen abschalten.
- **In Buchungen → Zuzuordnen:** Für alles andere erscheint beim Zahlungseingang ein Chip **„✓ Rechnung RE-…"** – Nummer im Text, oder Betrag und Name passen, oder nur der Betrag bei genau einer offenen Rechnung. Ein Klick bucht. Ist der Betrag niedriger, heißt der Chip „Teilzahlung auf …" und die Rechnung bleibt offen; ist er höher, teilen Sie den Umsatz auf („Aufteilen…") und ordnen den Rest einem anderen Konto zu.
- **Von der Rechnung aus:** **Zahlung erfassen** ordnet einen Umsatz zu oder bucht eine **Barzahlung** (Geldkonto/Kasse an Erlöskonten).
- **Zahlung übernehmen:** Gibt es eine **stornierte Rechnung desselben Empfängers**, zu der schon Geld eingegangen ist, bietet **Zahlung erfassen** einen dritten Reiter an. Er gleicht die neue Rechnung mit diesem Geld aus – ganz oder zum Teil, höchstens bis zum offenen Rest. Die ursprüngliche Zahlungsbuchung bleibt stehen. Gebucht wird nur, was sich zwischen den Konten der beiden Rechnungen verschiebt (etwa von der Umsatzsteuer auf das Erlöskonto), als Umbuchung ohne Geldkonto am gewählten Tag; buchen beide Rechnungen auf dieselben Konten, entsteht keine Buchung. Beide Rechnungen zeigen, woher die Zahlung kam und wohin sie ging, und der zurückzuzahlende Betrag der Stornorechnung sinkt entsprechend. Solange die Übernahme besteht, lässt sich die ursprüngliche Zahlung nicht zurücknehmen – erst die Übernahme an der neuen Rechnung zurücknehmen.
- **Teilzahlungen** verteilen sich im Verhältnis auf die Erlöskonten der Positionen; mit der letzten Zahlung stimmen die Summen je Konto genau.
- **Rabattkonto:** Ohne weitere Einstellung mindert der Rabatt einer Position nur den Erlös – bei 100,00 € mit 20 % stehen 80,00 € auf dem Erlöskonto. Wählen Sie in den Einstellungen unter **Rechnungen → Steuer, Zahlung und Texte → Erweitert** ein **Rabattkonto** (ein Ertrags- oder Aufwandskonto, etwa „Gewährte Rabatte“), bucht die App bei jedem Zahlungseingang eine zweite Buchung dazu: **Rabattkonto an Erlöskonto** über den Rabatt, am Tag der Zahlung, mit „Rabatt zu Rechnung RE-…“ als Text. Das Erlöskonto zeigt dann den vollen Preis (100,00 €), das Rabattkonto den Nachlass (20,00 €). Eine Teilzahlung nimmt den Rabatt anteilig mit, die letzte den Rest; die Kostenstellen der Positionen gelten auch für die Rabattbuchung. Wird die Zahlung zurückgenommen, verschwindet die Rabattbuchung mit. Löschen Sie nur die Rabattbuchung, bleibt die Zahlung bestehen; solange die Rechnung noch nicht ganz bezahlt ist, holt die letzte Zahlung den fehlenden Rabatt nach. Das Konto gilt für Zahlungen ab dem Einschalten; schon bezahlte Rechnungen bleiben, wie sie gebucht sind.
- **Beleg:** Auf allen drei Wegen hängt die App das **PDF der Rechnung** als Beleg an die Zahlungsbuchung, bei Teilzahlungen an jede. Die Datei wird nur verknüpft, nicht kopiert: Sie bleibt im Rechnungsordner, und ihr Echtheitsnachweis (SHA-256) bleibt gültig. Das gilt auch, wenn der Rechnungsordner nicht im Wächter-Ordner liegt. Voraussetzung ist ein Nextcloud-Nutzer für die Belegablage (Kapitel 2.4); ohne ihn liegt das PDF app-intern, und die Zahlungsbuchung bleibt ohne Beleg.
- **Zurücknehmen:** Löst eine Zuordnung oder löscht die Buchung die Zahlung, öffnet sich die Rechnung wieder. Im Detail geht das auch mit dem Pfeil neben der Zahlung. Die Verknüpfung zum Rechnungs-PDF verschwindet mit der Buchung, die Datei selbst bleibt.

### 15.7 Stornieren und Duplizieren

**Stornieren …** (Verwalter) erzeugt eine **Stornorechnung** mit eigener Nummer, die alle Positionen umkehrt und auf die Rechnung verweist; die Rechnung gilt als storniert. Eine Begründung ist Pflicht. War schon gezahlt, bleibt die Buchung bestehen: Die Rückzahlung ordnen Sie wie jede Auszahlung dem Erlöskonto zu, der Betrag steht in der Stornorechnung. Schreiben Sie stattdessen eine berichtigte Rechnung an denselben Empfänger, übernehmen Sie die Zahlung dorthin (Kapitel 15.6, *Zahlung übernehmen*); zurückzuzahlen ist dann nur noch der Rest.

**Duplizieren** kopiert eine Rechnung als neuen Entwurf – praktisch für wiederkehrende Leistungen.

### 15.8 Aufbewahrung

Rechnungen müssen **acht Jahre** aufbewahrt werden. Die PDFs liegen als Dateien in Nextcloud; sie gehören mit in Ihr Backup. Eine festgeschriebene Rechnung lässt sich in der App nicht mehr ändern; die Prüfsumme in der Dokumentliste zeigt, falls die Datei außerhalb der App verändert wurde.

### 15.9 Regelbesteuerung (Umsatzsteuer ausweisen)

Wer nicht Kleinunternehmer ist (oder auf die Kleinunternehmerregelung verzichtet hat), stellt in den Einstellungen unter **Steuer** auf **Regelbesteuerung** um und legt fest:

- **Umsatzsteuerkonten** für 19 % und 7 % (Verbindlichkeitenkonten, etwa 1776 und 1771 im SKR 42). Ohne sie lässt sich keine Rechnung mit Steuer festschreiben.
- **Voreingestellte Sätze** nach Sphäre des Erlöskontos: Zweckbetrieb 7 % oder 0 %, wirtschaftlicher Geschäftsbetrieb 19 %. Der Satz ist nur ein Vorschlag.

Im Editor hat dann jede Position eine Steuerauswahl: **19 %**, **7 %**, **0 %** oder **steuerfrei** (mit Befreiungshinweis). Die Rechnung weist die Summen je Steuersatz aus; die Steuer wird je Satz einmal aus der Netto-Summe berechnet und kaufmännisch gerundet, so wie es auch die E-Rechnung verlangt. Bei der Zahlung verteilt sich der Betrag im Verhältnis auf die **Erlöskonten und die Umsatzsteuerkonten**; mit der letzten Zahlung stimmen alle Konten auf den Cent. Eine Stornorechnung kehrt Netto, Steuer und Brutto um.

Die Umstellung gilt nur für **neue** Rechnungen. Festgeschriebene Rechnungen behalten ihre Steuerart.

> **Hinweis:** Ob und mit welchem Satz ein Umsatz steuerpflichtig ist, hängt von der Sphäre und vom Einzelfall ab. Das klären das Finanzamt oder Ihre Steuerberatung; die App rechnet nur mit dem, was Sie festlegen.

### 15.10 E-Rechnung (ZUGFeRD und XRechnung)

Seit 2025 müssen Unternehmen E-Rechnungen **empfangen** können; das **Ausstellen** wird für Umsätze zwischen Unternehmen schrittweise Pflicht (ab 2027 bei mehr als 800.000 € Vorjahresumsatz, ab 2028 für alle). Kleinunternehmer und Rechnungen an Privatpersonen sind ausgenommen (§ 34a UStDV). Wenn Ihr Verein an Unternehmen oder Behörden Rechnungen stellt, kann die App die passende E-Rechnung gleich mit erzeugen. Eine festgeschriebene Rechnung bietet im Abschnitt **Dokumente** drei Formate an:

| Format | Datei | Für wen |
| --- | --- | --- |
| **ZUGFeRD-PDF (EN 16931)** | PDF mit eingebettetem XML; für Menschen ein gewöhnliches PDF | Unternehmen, die Rechnungen maschinell einlesen |
| **XRechnung (CII-XML)** | reine XML-Datei | Behörden und Kommunen |
| **XRechnung (UBL-XML)** | reine XML-Datei | Empfänger, die UBL verlangen (z. B. über Peppol) |

- **Vorschlag nach Empfänger:** Behörden → XRechnung, Unternehmen und Vereine → ZUGFeRD, Privatpersonen → keine. Ist in den Einstellungen *Beim Festschreiben zugleich die E-Rechnung erzeugen* gewählt (Standard), entsteht das vorgeschlagene Format beim Festschreiben von selbst, sofern alle Angaben da sind.
- **Pflichtangaben:** ZUGFeRD braucht eine vollständige Anschrift des Empfängers. **XRechnung** verlangt zusätzlich die **Leitweg-ID** (beim Empfänger) oder eine Käuferreferenz (an der Rechnung), Telefonnummer und E-Mail-Adresse des Vereins, die E-Mail-Adresse des Empfängers und das Konto mit IBAN. Was fehlt, zeigt die Auswahl *E-Rechnung erzeugen* als Liste, bevor Sie erzeugen.
- **Geprüft und unveränderlich:** Jedes XML wird vor dem Speichern gegen das Schema des Formats geprüft; ein ungültiges Dokument wird nicht abgelegt. Wie das PDF liegt es mit Prüfsumme in der Belegablage, je Rechnung und Format gibt es genau ein Dokument (das XML ist das Original, § 14 UStG). Die Beispielrechnungen der App prüft die Entwicklung in der CI zusätzlich mit dem offiziellen KoSIT-Validator gegen die Regeln von EN 16931 und XRechnung 3.0.
- **Versand:** Im Versanddialog lassen sich vorhandene E-Rechnungen mitsenden. Ein ZUGFeRD-PDF ersetzt dabei das einfache PDF, XRechnung-XML geht als zusätzlicher Anhang mit. Behörden nehmen XRechnungen meist über ein Portal entgegen; dafür laden Sie die XML-Datei herunter.
- **Stornorechnung:** Sie wird als Gutschrift (Typ 381) mit Verweis auf die Ursprungsrechnung erzeugt.

### 15.11 Positionsvorlagen

*Nextcloud-Einstellungen → Vereinsbuchhaltung → Rechnungen → Positionsvorlagen* (Verwalter): Wiederkehrende Leistungen wie „Hallenmiete" oder „Kursgebühr" legen Sie einmal an – mit Beschreibung, Einheit, Preis, Erlöskonto und Steuer. Im Rechnungseditor fügt **Aus Vorlage einfügen …** unter den Positionen die gewählte Vorlage als **Kopie** ein; Preis, Menge und Text bleiben danach änderbar, und spätere Änderungen an der Vorlage berühren bestehende Rechnungen nicht. Buchhalter dürfen die Vorlagen nutzen, aber nicht ändern.

### 15.12 Wiederkehrende Rechnungen

Für Leistungen im festen Takt (Hallenmiete, Sponsoring, Jahresgebühr) legt ein **Plan** die Rechnungen von selbst an. Ein Plan entsteht dort, wo Sie sonst eine Rechnung schreiben: **Rechnungen → Neue Rechnung**, oben bei **Art** die Option **Wiederkehrende Rechnung** wählen (nur Verwalter). Derselbe Editor zeigt statt der Rechnungsdaten die **Wiederholung**; Empfänger, Positionen (auch aus Vorlagen), Steuer und Texte tragen Sie wie bei einer Rechnung ein. Alternativ übernimmt **Wiederkehrend …** im Detail einer vorhandenen Rechnung Empfänger, Positionen und Texte als Vorlage für den Plan.

Bei der **Wiederholung** wählen Sie:

- **Takt:** monatlich, vierteljährlich, halbjährlich oder jährlich, mit **erster Rechnung am** und optionalem **Ende**. Die Termine rechnen immer vom Beginn aus; der 31. wird im Februar zum 28. oder 29., springt danach aber wieder auf den 31.
- **Leistungszeitraum:** der Zeitraum des Taktes, der mit der Rechnung beginnt (bei monatlicher Rechnung zum 1. Juni also 1. bis 30. Juni), oder Leistungsdatum gleich Rechnungsdatum.
- **Zahlungsziel** in Tagen (leer = Standard der Einstellungen).
- **Festschreiben und Versenden:** Ohne Haken legt der Plan **Entwürfe** an, die Sie prüfen und festschreiben. Mit **Rechnung gleich festschreiben** schreibt der Plan fest, erzeugt PDF und E-Rechnung und kann die Rechnung **per E-Mail** senden. Fehlen beim Festschreiben Angaben, bleibt der Entwurf liegen, und der Plan nennt in seiner Übersicht den Grund.

In Bezeichnungen und Texten ersetzt der Lauf `{monat}`, `{jahr}`, `{quartal}` und `{zeitraum}`: aus „Hallenmiete {monat} {jahr}" wird „Hallenmiete Juni 2027".

Alle Pläne stehen im Reiter **Wiederkehrend** der Rechnungsliste: Takt, nächster Termin, letzter Lauf mit Link zur Rechnung, Fehler. Ein Klick auf **Bearbeiten** öffnet den Plan im selben Editor – auch die Positionen lassen sich ändern. Pläne lassen sich außerdem **pausieren** und **löschen** (angelegte Rechnungen bleiben). Ein pausierter oder neu angelegter Plan **holt vergangene Termine nicht nach**; er beginnt mit dem nächsten Termin ab heute. Der Nextcloud-Hintergrundjob prüft stündlich; **Fällige jetzt ausführen** stößt ihn von Hand an.

### 15.13 Mahnwesen

Rechnungen, die nach dem Zahlungsziel unbezahlt sind, mahnt die App in **drei Stufen**: **Zahlungserinnerung**, **1. Mahnung** und **2. Mahnung** (letzte Mahnung). Jede Stufe ist ein **Mahnschreiben als PDF** mit der offenen Rechnung und einem **GiroCode über den Restbetrag**, das per E-Mail verschickt und wie die Rechnung unveränderlich abgelegt wird.

- **Fristen:** Die Erinnerung ist 7 Tage nach dem Zahlungsziel fällig, die 1. Mahnung 14 Tage nach der Erinnerung, die 2. Mahnung 14 Tage nach der 1. Mahnung. Alle Fristen und die Zahlungsfrist im Schreiben (7 Tage) stellen Sie in den Einstellungen unter **Mahnwesen** ein, Betreff und Text je Stufe unter **E-Mails und Vorlagen**. Solange ein Feld leer ist, gilt der grau angezeigte Standardtext; **Standardtext übernehmen** kopiert ihn ins Feld, damit Sie ihn anpassen können (dasselbe gilt für die E-Mail-Vorlage der Rechnung). Platzhalter: `{stufe}`, `{nummer}`, `{rechnungsdatum}`, `{betrag}`, `{rest}`, `{faellig}`, `{frist}`, `{verein}`, `{empfaenger}`.
- **In der Liste** zeigt eine Rechnung ihre **Mahnstufe** und **Mahnung fällig**; der Filter **Mahnung fällig** sammelt sie.
- **Mahnen** (Verwalter): im Detail **Mahnen …**. Der Dialog schlägt die nächste Stufe, Adresse, Betreff und Text vor; alles lässt sich vor dem Senden ändern. Eine Stufe lässt sich nicht wiederholen, aber überspringen. Der Verlauf steht im Abschnitt **Mahnungen**, die PDFs bei den Dokumenten.
- **Automatisch:** Mit **Fällige Mahnungen automatisch per E-Mail verschicken** (aus, solange Sie es nicht einschalten) versendet der tägliche Hintergrundjob fällige Stufen selbst. Rechnungen, deren Empfänger keine E-Mail-Adresse hat, übergeht er; sie bleiben als „Mahnung fällig" in der Liste.
- **Kopie an den Vorstand:** Mit **Mailkopie an Vorstand** (aus, solange Sie es nicht einschalten; braucht die Adresse des Vorstands direkt darüber, beides unter **E-Mails und Vorlagen**) geht jede Mahnmail zusätzlich als Blindkopie an den Vorstand, auch im automatischen Lauf. Beim Mahnen von Hand lässt sich der Schalter **Kopie an Vorstand** im Dialog je Mahnung ändern.
- **Sperren:** Bezahlte, stornierte und noch nicht fällige Rechnungen, Stornorechnungen und Entwürfe werden nie gemahnt. Teilzahlungen mindern den Betrag im Schreiben. Nach der 2. Mahnung mahnt die App nicht weiter; wie es weitergeht (Mahnbescheid, Verzicht), entscheidet der Verein.

Die App berechnet keine Mahngebühren oder Verzugszinsen und gibt keine Rechtsberatung: Texte und Fristen sollten zum Verein passen.

### 15.14 Zahlungsreferenz (RF) und Prüfung

- **RF-Referenz (ISO 11649):** Auf Wunsch (Einstellung, standardmäßig an) druckt die Rechnung neben dem Verwendungszweck eine **strukturierte Zahlungsreferenz** wie `RF18 RE20 2600 42`. Sie enthält die Rechnungsnummer und zwei Prüfziffern und steckt im **GiroCode**. Der Bankabgleich erkennt sie als sicherstes Merkmal: Steht die Referenz im Verwendungszweck und stimmt der Betrag, bucht der Import selbst, auch wenn der Zahler Leerzeichen eingefügt hat.
- **Schweizer QR-Rechnung (Zahlteil mit Empfangsschein):** Sitzt der Verein in der **Schweiz oder in Liechtenstein** (Land in den *Angaben des Vereins*), trägt das Geldkonto der Rechnung eine **IBAN mit CH oder LI** und lautet die Rechnung auf **CHF oder EUR**, steht am Fuß der letzten Seite der **Zahlteil mit Empfangsschein** samt Swiss QR Code – auf Rechnungen und auf Mahnschreiben (dort über den offenen Betrag). Einzustellen ist dafür nichts. Der Zahlungsblock nennt dann nur noch das Zahlungsziel und verweist auf den Zahlteil; einen GiroCode gibt es daneben nicht. Reicht der Platz unter den Positionen nicht, steht der Zahlteil auf einer eigenen Seite. Kontoinhaber ist der Name aus den Einstellungen, seine Anschrift die des Vereins; ohne Postleitzahl oder Ort des Vereins entsteht kein Zahlteil. Fehlt dem Empfänger die Anschrift, bleibt das Feld *Zahlbar durch* zum Ausfüllen frei. Neue Rechnungsempfänger sind mit dem Land des Vereins vorbelegt; bei älteren Empfängern mit dem Land „DE“ lohnt ein Blick, sonst steht „DE-“ vor der Postleitzahl. Auf dem schmalen Empfangsschein stehen sehr lange Namen gekürzt („...“); Zahlteil und Code tragen sie vollständig. Als **Referenz** dient bei einer gewöhnlichen IBAN die RF-Referenz von oben (ist sie ausgeschaltet, steht nur die Rechnungsnummer als Mitteilung im Code). Bei einer **QR-IBAN** bildet die App eine **QR-Referenz** aus den Ziffern der Rechnungsnummer (27 Stellen mit Prüfziffer; nur in CHF – in Euro lässt der Standard die QR-IBAN nicht zu, dann bleibt es beim einfachen Zahlungsblock). Verlangt Ihre Bank in der QR-Referenz eine eigene Kundennummer, verwenden Sie statt der QR-IBAN die gewöhnliche IBAN des Kontos. Der Bankabgleich erkennt beide Referenzen, wenn sie im Verwendungszweck des Auszugs stehen; liefert die Bank sie nur als strukturierte Referenz (camt.053), greift die Rechnungsnummer, die als Mitteilung im Code steht. Der Zahlteil folgt den Vorgaben von SIX (Implementation Guidelines QR-bill 2.4): strukturierte Adressen, Schrift Liberation Sans, Code 46 × 46 mm mit Schweizer Kreuz. Im PDF ersetzt die gestrichelte Linie mit dem Hinweis „Vor der Einzahlung abzutrennen“ die Perforation; wer am Schalter zahlt, schneidet den Zahlteil ab. Entwürfe zeigen den Zahlteil schon in der Vorschau – bei einer QR-IBAN erst nach dem Festschreiben, weil die Referenz die Rechnungsnummer braucht.
- **Kassenprüfung:** Das Beleg-ZIP (Button „Beleg-ZIP" in *Berichte → Auswertung*, Kapitel 9.2) enthält bei eingeschaltetem Rechnungsmodul den Ordner `rechnungen/`: je Rechnung ein Unterordner mit allen Dokumenten (PDF, ZUGFeRD-PDF, XRechnung-XML, Mahnschreiben), dazu `uebersicht.csv` (Nummer, Datum, Empfänger, Netto, Steuer, Brutto, bezahlt, offen, Status, Mahnstufe) und `pruefsummen.txt` mit dem SHA-256 jeder Datei und dem Befund `ok`, `changed` (verändert) oder `missing` (fehlt). Die Rechnungen eines Zeitraums werden nach dem Rechnungsdatum gewählt.

### 15.15 Rechnungen aus einer Tabelle (Sammelrechnungen)

Wenn viele Personen auf einmal eine Rechnung bekommen – etwa die Teilnehmenden eines Probenwochenendes, die nicht Mitglied sind –, legen Sie die Rechnungen aus einer Tabelle an statt einzeln. **Rechnungen → Aus Tabelle einlesen** (ab Buchhalter) liest eine **Excel-Datei (.xlsx)** oder eine **CSV-Datei**; **Vorlage herunterladen** liefert eine Beispieltabelle.

**Aufbau: eine Zeile pro Position.** Zeilen desselben Empfängers werden zu einer Rechnung:

- Steht in der Spalte **Rechnung** ein Kennzeichen (z. B. 1, 2, 3), bilden alle Zeilen mit diesem Kennzeichen eine Rechnung. Das ist nur nötig, wenn dieselbe Person mehrere Rechnungen bekommt.
- Sonst gehören Zeilen mit gleichem **Name**, gleicher **PLZ** und gleichem **Ort** zusammen, auch wenn sie nicht nebeneinander stehen.
- Eine Zeile **ohne Namen** gehört zur Rechnung der Zeile darüber – die Anschrift muss also nur in der ersten Zeile eines Empfängers stehen.

Erkannte Spalten (Reihenfolge und Schreibweise egal, auch englische Überschriften): **Name**, Name 2, Art (Person, Organisation, Behörde), Straße, PLZ, Ort, Land, E-Mail, Kundennummer für den Empfänger; **Position**, Beschreibung, Menge (leer = 1), Einheit (Stück, Stunde, Tag, Monat, pauschal, km …), **Einzelpreis**, Rabatt, Steuersatz, Erlöskonto (Kontonummer), Kostenstelle (Code oder Name), Leistungsdatum für die Position. Statt Bezeichnung und Preis kann die Spalte **Vorlage** den Namen einer Positionsvorlage (15.11) nennen; Werte in der Zeile gehen der Vorlage vor.

**Vorgaben für alle Rechnungen:** Leistungsdatum oder -zeitraum (sonst aus der Spalte „Leistungsdatum“: ein gemeinsames Datum oder der Zeitraum vom frühesten bis zum spätesten), ein **Erlöskonto** für Positionen ohne eigenes sowie Kopf- und Fußtext (vorbelegt aus den Einstellungen).

**Prüfen** zeigt vor dem Anlegen jede Rechnung mit Empfänger (**neu** oder **vorhanden**), E-Mail-Adresse, Positionen und Betrag. **Fehler** (z. B. ein unlesbarer Preis oder ein unbekanntes Konto) nennen die Zeile; solche Rechnungen werden übersprungen. **Hinweise** (fehlende Anschrift, kein Erlöskonto, kein Leistungsdatum) verhindern das Anlegen nicht, wohl aber später das Festschreiben.

**Vorhandene Empfänger** erkennt die App an der Kundennummer, sonst an Name mit E-Mail-Adresse oder Name mit PLZ. Sie werden nie überschrieben; nur leere Felder (etwa eine bisher fehlende E-Mail-Adresse) werden ergänzt. Alle anderen Empfänger legt die App neu an.

**Anlegen** erzeugt Entwürfe in einem **Projekt** mit dem eingegebenen Namen. In der Rechnungsliste wählt der Filter **Projekt** es aus; darüber stehen Anzahl, Summe, bezahlt und offen sowie die Sammelaktionen (nur Verwalter):

- **Alle Entwürfe festschreiben** schreibt nacheinander fest und zeigt den Fortschritt. Eine Rechnung, der Angaben fehlen, bleibt Entwurf und erscheint mit Grund in der Liste darunter; die übrigen laufen weiter.
- **Alle Rechnungen per E-Mail senden** verschickt die festgeschriebenen, noch nicht versendeten Rechnungen mit dem Text aus den Einstellungen (15.5), samt vorhandener E-Rechnung. Rechnungen ohne E-Mail-Adresse stehen mit Link zum PDF darunter, damit Sie sie drucken können.

Solange ein Projekt nur Entwürfe enthält, lässt es sich mit **Projekt löschen** samt Entwürfen entfernen (neu angelegte Empfänger bleiben) – praktisch, wenn die Tabelle noch nicht stimmte. **Umbenennen** geht jederzeit.

---

*Stand: App-Version 0.35.0. Bei Fragen an die verwaltende Person wenden.*
