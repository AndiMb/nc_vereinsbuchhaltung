# Changelog

**Deutsch** · [English (ab 0.27.0)](CHANGELOG.en.md)

Alle nennenswerten Änderungen an dieser App werden hier dokumentiert.

Das Format orientiert sich an [Keep a Changelog](https://keepachangelog.com/de/1.1.0/),
die Versionierung folgt [Semantic Versioning](https://semver.org/lang/de/).

Der App Store zeigt zu jedem Release den hier passenden Abschnitt an – zu jeder
veröffentlichten Version muss es daher eine Überschrift `## [x.y.z]` geben.

Innerhalb eines Versionsabschnitts **keine** `###`-Zwischenüberschriften
verwenden (auch nicht `## `) – Nextclouds eigenes „Was ist neu"-Popup
(`apps/updatenotification`) rendert Markdown-Überschriften seit `marked` v18
als „[object Object]" (falsche Renderer-Callback-Signatur, Nextcloud-
Core-Bug, reproduziert 23.08.2026). Stattdessen **Fettdruck als Zeilenanfang**
verwenden, z. B. `**Neu:**`.

Dieses Popup liest nicht diese Datei, sondern `CHANGELOG.<sprache>.md` und
sonst `CHANGELOG.en.md`. Für deutschsprachige Konten (`de`, `de_DE`) erzeugt
`npm run build` daraus `CHANGELOG.de.md` und `CHANGELOG.de_DE.md`
(scripts/changelog-de.mjs); beide sind nicht versioniert.

## [Unreleased]

## [0.66.1] – 2027-01-02

**Geändert:**
- **Dokument neben den Angaben:** Beim Ergänzen einer eingereichten Rechnung (*Angaben bearbeiten*) steht das Dokument am Desktop direkt neben den Feldern, wie die Belegvorschau bei Buchungen. Mehrere Dokumente lassen sich dort umschalten (Handbuch, Kapitel 4.7).

## [0.66.0] – 2027-01-02

**Neu:**
- **Rechnungen einreichen (#498):** Projektverantwortliche reichen Rechnungen, die der Verein bezahlen soll, samt Vertrag und Projektvermerk unter *Mein Bereich → Rechnungen* ein. Dokument und Projekt genügen. Sie sehen dort, was offen und was bezahlt ist. Wer einreichen darf, legen Verwalter in den Einstellungen fest; eine Rolle oder ein Mitgliedseintrag ist nicht nötig (Handbuch, Kapitel 4.7).
- **Überweisungsliste (#498):** *Buchungen → Auslagen* hat die Filter „Zu überweisen“ (nach Fälligkeit, mit Summe und Überfälligen) und „Wartet auf Kontoumsatz“. Die Übersicht nennt den offenen Betrag.
- **Pflichtfelder (#320):** Zusatzfelder für Mitglieder lassen sich als Pflichtfeld festlegen. Fehlt die Angabe, lässt sich ein Mitglied nicht aufnehmen und seine Stammdaten nicht speichern; Beitrag, Mandat und Austritt gehen weiter. Beim CSV-Import werden solche Zeilen übernommen und in der Mitgliederliste mit „Angabe fehlt“ markiert.
- **Statistik (#320):** *Mitglieder → Statistik* zeigt für ausgewählte Zusatzfelder (Ja/Nein und Auswahl), wie viele Mitglieder welche Angabe haben. Ein Klick öffnet die passenden Mitglieder, „CSV“ lädt die Summen herunter (Handbuch, Kapitel 13.2).
- **Dokumente in der Akte (#320):** Zu jedem Mitglied lassen sich PDF und Bilder ablegen, zum Beispiel der Aufnahmeantrag. Sichtbar sind sie nur für Buchhalter und Verwalter.
- **Mitgliederliste:** Der Filter „auch Ausgetretene“ blendet ausgetretene Mitglieder aus.
- **Neubeginn ohne altes Protokoll (#497):** „Bestand vollständig leeren“ kann auf Wunsch auch das Änderungsprotokoll leeren. Ein Eintrag, wer das wann getan hat, bleibt immer stehen (Handbuch, Kapitel 12.3).

**Geändert:**
- **„Mitglieder“ ist ein eigener Hauptreiter (#484)** mit Mitgliederliste, Geburtstagen und Jubiläen sowie Statistik. Unter *Beiträge* bleiben Einzug, Beitragsgruppen und Spenden. Alte Lesezeichen führen weiter ans Ziel.
- **Austritt neben dem Eintritt (#485):** In der Akte steht das Austrittsdatum im Abschnitt *Mitgliedschaft*. Die Felder heißen jetzt einheitlich „Eintrittsdatum“ und „Austrittsdatum“.

**Behoben:**
- **PayPal-Import (#491):** Der Import bricht nicht mehr ab, wenn eine abgelehnte Abbuchung und ihre Rückbuchung denselben Transaktionscode haben. Beide Umsätze werden übernommen und heben sich auf.

## [0.65.0] – 2026-12-28

**Neu:**
- **Beitrag pausieren:** In der Akte setzen Sie den Beitrag eines Mitglieds für ganze Monate aus, mit oder ohne festes Ende. Das Mitglied wird per Mail informiert.
- **Ermäßigte Beiträge mit Nachweis** (freiwillig): Mitglieder beantragen eine Ermäßigung in „Mein Bereich“ und laden den Nachweis hoch, der Verein prüft ihn und legt das Ende fest. Kommt danach kein neuer, gilt automatisch wieder der normale Beitrag (Handbuch, Kapitel 13.4).
- **Zusatzfelder für Mitglieder** (#320): Der Verwalter legt in den Einstellungen eigene Felder an, etwa Funktion oder Lizenz. Sie stehen in der Akte, in der Mitgliederliste (Spalte und Filter) und im Listenimport.
- **Geburtstage und Jubiläen** (#320): Ein neuer Unterreiter unter *Beiträge* zeigt, wer demnächst Geburtstag oder Vereinsjubiläum hat.
- **Spalten der Mitgliederliste** lassen sich über *Spalten* ein- und ausblenden.

**Geändert:**
- **Mitglieder haben eine eigene Seite** statt eines Popups. Dort stehen auch Beitrag und offene Forderungen; mit den Pfeilen oben rechts blättern Sie durch die Liste.
- **„Mandat unterschrieben am“ ist nicht mehr mit heute vorbelegt.** Ohne Datum bleibt ein neues Mandat ein Entwurf.
- **Inaktive Beitragsgruppen** lassen sich nicht mehr neu zuweisen, außer über den Listenimport. Wer schon darin ist, zahlt normal weiter.

## [0.64.0] – 2026-12-27

**Neu:**
- **KI-Vorschläge für offene Bankumsätze (#5, experimentell):** Unter *Buchungen → Zuzuordnen* fragt ein Knopf die KI Ihrer Nextcloud nach Konten für Umsätze, zu denen weder eine Regel noch eine frühere Zuordnung passt. Gebucht wird erst, wenn Sie einen Vorschlag übernehmen; danach bietet die App eine Regel an. Die Funktion ist ab Werk aus. Verwalter schalten sie nach einem Datenschutzhinweis unter *Nextcloud-Einstellungen → Vereinsbuchhaltung → KI-Vorschläge* ein (Handbuch Kapitel 4.1). Wie gut die Vorschläge passen, hängt vom KI-Modell ab: Prüfen Sie jeden, bevor Sie ihn übernehmen.

**Geändert:**
- **Import fragt nach dem Geldkonto:** Gibt es mehrere Geldkonten, aber noch an keinem eine IBAN, fragt die Vorschau einmal, zu welchem Konto der Auszug gehört, und trägt die IBAN dort ein.
- **Jahresabschluss nennt, was noch offen ist:** Vor dem Abschließen eines Zeitraums zeigt der Dialog Bankumsätze ohne Zuordnung, Buchungen ohne Beleg und ob der Zeitraum noch läuft. Abschließen bleibt möglich.

**Behoben:**
- **Bankumsätze landeten in der Kasse:** Ohne IBAN an den Geldkonten buchte die App importierte Umsätze auf das Geldkonto mit der kleinsten Nummer, im Standard-Kontenrahmen also auf *1000 Kasse* statt auf *1200 Bankkonto*. Kassen kommen dafür jetzt nur noch zum Zug, wenn es kein anderes Geldkonto gibt. Bereits gebuchte Umsätze bleiben, wo sie sind: Steht unter *Konten → Kasse* ein Bankumsatz, buchen Sie ihn dort auf das Bankkonto um.
- **Beispielverein:** „Blumen für die Dirigentin“ war als Einnahme statt als Ausgabe gebucht.

## [0.63.0] – 2026-12-23

**Neu:**
- **Rechnungseingang per E-Mail (#402):** Die App holt Rechnungen auf Wunsch selbst aus einem Postfach (IMAP). Angehängte PDFs und Bilder landen alle 15 Minuten im Wächter-Ordner und stehen dort im Eingangskorb, mit Vorbelegung und Belegvorschlägen wie jede andere Datei; gebucht wird erst durch einen Menschen. Buchhalter und Verwalter bekommen eine Push-Nachricht oder E-Mail, je nach persönlicher Einstellung. Auf Wunsch zählen nur bestimmte Absender. Am Tag kommen höchstens rund 200 Belege oder 500 MB an, der Rest wartet im Postfach. Einzurichten unter *Nextcloud-Einstellungen → Vereinsbuchhaltung → Belege* (Handbuch Kapitel 2.4).

**Geändert:**
- **Belegvorschläge: aufwendige PDFs bremsen die App nicht mehr:** Braucht ein PDF zum Lesen zu viel Zeit oder Speicher, bricht die App das Lesen ab. Der Beleg bleibt nutzbar und wird nur über seinen Dateinamen vorgeschlagen.

## [0.62.0] – 2026-12-23

**Neu:**
- **Rechnungen: Liste der Empfänger (#458):** Der Filter *Empfänger* im Reiter *Rechnungen* zeigt alle Rechnungsempfänger. Sie lassen sich dort suchen, anlegen, ändern und löschen; bisher ging das Ändern nur über den Stift im Rechnungseditor.
- **Rechnungen: Hinweis auf eine geänderte Mitgliederadresse (#458):** Weicht die Adresse in der Mitglieder-Akte von der des Rechnungsempfängers ab, etwa nach einem Umzug, sagt es der Rechnungseditor und bietet *Adresse übernehmen* an.
- **Beiträge: eigener Text für die Vorabinfo (#405):** Anrede, Betreff und Text der Einzugsankündigung lassen sich unter *Nextcloud-Einstellungen → Vereinsbuchhaltung → Vorabinfo zum Einzug* anpassen, mit Platzhaltern etwa für Summe, Einzugstag, Mandatsreferenz und den Tag, bis zu dem Änderungen gemeldet werden sollen. Einzelne Beitragsgruppen können einen eigenen Text bekommen.
- **Beiträge: eine Vorabinfo für mehrere Mitglieder mit demselben Konto (#405):** Auf Wunsch geht an Familien mit gemeinsamer IBAN, gleichem Kontoinhaber und gleicher E-Mail-Adresse nur eine Mail, mit den Beträgen je Mitglied. Voreingestellt bleibt eine Mail je Mitglied.
- **Beiträge: „Vom Verein informiert" (#405):** Wer ein Mitglied selbst über den Einzug informiert hat, vermerkt das an der Forderung. Die App schickt dann keine Vorabinfo mehr und meldet auch keinen Störfall.
- **Beiträge: regelmäßige Spenden per Lastschrift (#406):** Der Unterreiter *Beiträge → Spenden* legt Spenden mit festem Betrag und Turnus an. Sie werden mit demselben Mandat wie der Beitrag eingezogen, auf Wunsch am selben Tag und in derselben Vorabinfo, und auf ein eigenes Erlöskonto gebucht. Einmalige Spenden gibt es als Einzelforderung.
- **Beiträge: Spender, die kein Mitglied sind (#406):** Externe Spender bekommen eine Akte mit Mandat, zählen aber nicht als Mitglied.
- **Zuwendungsbestätigungen: eingezogene Spenden sind schon zugeordnet (#406):** Eine per Lastschrift eingezogene und verbuchte Spende steht unter *Buchungen → Spenden* gleich mit ihrem Spender und kommt ohne weiteres Zutun in die Bestätigung.

**Behoben:**
- **Rechnungen: Empfängerfeld bei mehr als 200 Empfängern:** Beim Öffnen eines Entwurfs oder Plans konnte das Feld *Empfänger* leer bleiben, obwohl ein Empfänger gespeichert war. Es zeigt ihn jetzt immer.

## [0.61.1] – 2026-12-22

**Sicherheit:**
- **Passwort-Link nur an die Adresse des Kontos:** Willkommens-Mail und Mandats-Anfrage schickten den Link zum Festlegen des Passworts eines neu angelegten Nextcloud-Kontos an die Mailadresse der Akte, auch wenn im Konto eine andere stand oder die Verknüpfung noch nicht bestätigt war. Wer diese Adresse las, konnte das Konto übernehmen. Der Link geht jetzt nur noch mit, wenn die Verknüpfung gilt und beide Adressen übereinstimmen; sonst sagt die App nach dem Versand, warum er fehlt.
- **Eröffnungssaldo in abgeschlossenen Geschäftsjahren:** Über die Schnittstelle ließ sich mit einer abweichenden Schreibweise des Datums ein Eröffnungssaldo in ein abgeschlossenes Geschäftsjahr buchen. Es gilt jetzt nur noch JJJJ-MM-TT.
- **Kontenliste lässt sich nicht mehr lahmlegen:** Bestimmte Sonderzeichen in der Beschreibung eines Kontos ließen die Kontenliste für alle mit einem Fehler abbrechen. Ein betroffenes Konto wird mit diesem Update wieder lesbar.
- **Einspielen einer Sicherung ersetzt das Änderungsprotokoll nicht mehr:** Die vorhandenen Einträge bleiben stehen, die der Sicherung kommen gekennzeichnet hinzu, und das Einspielen selbst gelingt nur zusammen mit seinem Protokolleintrag. Lässt sich ein Eintrag des Änderungsprotokolls nicht schreiben, steht das jetzt im Nextcloud-Log.
- **Lastschriftlauf: Einreichen und Verwerfen zugleich:** Zwei gleichzeitige Anfragen konnten beide durchgehen; die Forderungen eines eingereichten Laufs wurden dann wieder frei und ließen sich ein zweites Mal einziehen. Es gewinnt jetzt genau eine Anfrage.
- **Ordner im Home anderer Nutzer (#307):** Die Prüfung für die Ordner der Mandats-Nachweise, Rechnungen und Kassenberichte ließ sich mit einer besonderen Anfrage umgehen.
- **Auslagen: keine zweite Freigabe durch dieselbe Person:** Bestand die Benutzerkennung nur aus Ziffern, zählte eine wiederholte Freigabe als weitere.
- **Mitglieder: Drosselung beim Ändern von Beitrag und Mandat:** Jede Änderung verschickt eine Mail; je Vorgang sind jetzt höchstens 20 je Stunde möglich.
- **Bestätigungslink nach Adressänderung ungültig:** Ändert sich die Mailadresse eines Mitglieds, gilt ein noch offener Link zur Bestätigung der Kontoverknüpfung nicht mehr. Schicken Sie dem Mitglied einen neuen.
- **Kurzbericht:** Die Bezeichnung des Geschäftsjahres wird in der Überschrift des Finanzplans jetzt maskiert.

**Behoben:**
- **Anonymisierung erfasst alle Zuwendungsbestätigungen:** Bestätigungen, die auf den aus dem Mitglied angelegten Rechnungsempfänger lauten, blieben mit Name und Anschrift stehen. Sie werden jetzt mit gelöscht. Dafür zählen Spenden und Bestätigungen bei der Zehnjahresfrist mit; ein Mitglied kann dadurch später anonymisierungsreif werden als bisher angezeigt.

## [0.61.0] – 2026-12-21

**Neu:**
- **Aufteilen: negative Teilbeträge (#442):** Im Fenster *Umsatz aufteilen* darf ein Teilbetrag jetzt negativ sein – etwa für Pfand oder eine Gutschrift, die der Umsatz schon verrechnet (100,00 € Ausgang = 120,00 € Einkauf und −20,00 € Pfand). Die negative Zeile wird auf der Gegenseite gebucht. Kostenstellen einer solchen Zeile nehmen ebenfalls negative Beträge an; bisher meldete das Feld „Jede Kostenstelle braucht einen Betrag größer als 0“.

**Behoben:**
- **Forderung bleibt nicht „bezahlt“, wenn ihre Buchung verschwindet:** Wer die Zuordnung eines Bankumsatzes entfernte oder änderte oder die Buchung im Journal löschte, mit der eine Beitragsforderung bezahlt worden war (Zahlungseingang, SEPA-Sammelgutschrift), ließ die Forderung bisher als bezahlt zurück – ohne Buchung dahinter. Sie ist jetzt wieder offen, mit Eintrag im Änderungsprotokoll.
- **Ein Bankumsatz wird nicht doppelt gebucht:** Ordneten zwei Anfragen denselben Umsatz gleichzeitig zu (Doppelklick bei langsamer Verbindung, zwei Buchhalter), konnten zwei Buchungssätze für eine Geldbewegung entstehen. Die zweite Anfrage wird jetzt mit dem Hinweis abgewiesen, die Ansicht neu zu laden.
- **Kontoauszug-Import schreibt keine halbe Zuordnung fest:** Scheiterte eine automatische Zuordnung (Rechnungszahlung, Regel) mittendrin, konnte der Umsatz als zugeordnet stehen bleiben, während die Rechnung offen blieb. Jeder Versuch wird jetzt als Ganzes zurückgenommen; der Umsatz bleibt dann unter „Zuzuordnen“.
- **Übernahme alter Beiträge: Jahresbeiträge (#447):** Jährliche Beiträge des früheren Beitragsmoduls, die sich nicht in gleiche Monatsbeträge teilen lassen (etwa 50,00 € im Jahr), blieben beim Update liegen; für diese Mitglieder entstand keine Forderung mehr. Das Update übernimmt sie jetzt als Jahresbetrag in eine Gruppe „Beitrag 50,00 € im Jahr (übernommen)“, mit Notiz in der Akte und einer Aufgabe zum Prüfen. Wer inzwischen von Hand eine Zuweisung bekommen hat, bleibt unberührt. Vierteljährliche und halbjährliche Beiträge ohne ganzzahligen Monatsbetrag passen weiterhin in keine Gruppe und bleiben wie bisher notiert.
- **Übernahme alter Beiträge: kein doppelter Monat (#448):** Bei einem Update von einer Version vor 0.35 begann die übernommene Zuweisung im Monat der nächsten Fälligkeit. Lag diese nicht auf dem Ersten, stand der Monat doppelt in Rechnung, denn das frühere Modul hatte bis zum Vortag abgerechnet. Die Zuweisung beginnt jetzt im Folgemonat.
- **Mahnung und Vorabinformation gehen nicht doppelt raus (#449):** Beide Hintergrundläufe verschickten die Mail und hielten den Versand erst danach fest. Brach ein Lauf dazwischen ab oder liefen zwei gleichzeitig, ging dieselbe Mail ein zweites Mal raus. Der Versand wird jetzt zuerst vermerkt; scheitert er, wird der Vermerk zurückgenommen, und der nächste Lauf versucht es erneut.
- **Zurücksetzen und Anonymisieren erfassen das frühere Beitragsmodul (#450):** Die Tabellen des früheren Beitragsmoduls bleiben nach dem Update stehen, wo sie Daten hatten. Zurücksetzen und Anonymisierung liefen an ihnen vorbei, Name und IBAN überlebten beides. Das Zurücksetzen löscht jetzt auch die alten Sammeleinzüge, die Anonymisierung eines Mitglieds seine nicht übernommenen alten Mandate und Beiträge.
- **Mandatsreferenz wird geprüft (#451):** Eine von Hand eingegebene Mandatsreferenz muss jetzt den SEPA-Regeln folgen (höchstens 35 Zeichen, SEPA-Zeichensatz ohne Leerzeichen, kein „/“ am Anfang, am Ende oder doppelt) und darf noch nicht vergeben sein. Dasselbe gilt für das Präfix der erzeugten Referenzen und für die Mandatsreferenz im Mitglieder-CSV-Import, dort schon in der Vorschau.
- **Datumsfilter der Buchungsliste (#453):** Wer im Datumsfeld das Jahr tippte, verlor nach der ersten Ziffer die ganze Eingabe samt Tag und Monat. Halb getippte Jahre lässt der Filter jetzt stehen.

**Verbessert:**
- **Beiträge & SEPA laden schneller:** Die Liste der Lastschriftläufe, der Zeitstrahl, die Forderungsübersicht und die Mandatsliste fragten die Datenbank und die Dateiablage bisher je Posten, je Forderung und je Mandat einzeln ab. Sie holen ihre Zahlen jetzt gesammelt; bei mehreren Jahren Einzugsgeschichte waren das Zehntausende Abfragen je Aufruf.
- **„Zuzuordnen“ mit vielen Umsätzen:** Die Liste zeigt zunächst 200 Umsätze und den Rest über „Weitere Buchungen anzeigen“ – nach einem großen ersten Import bleibt die Seite bedienbar.

## [0.60.0] – 2026-12-13

**Neu:**
- **Kontenrahmen-Vorlagen je Vereinsart (#4):** Wer im Start-Assistenten „Ich fange neu an" wählt, sucht jetzt eine Vorlage aus: *Allgemein (schlank)* – der bisherige Standard-Kontenrahmen, vorgewählt –, *Chor*, *Orchester / Musikverein* oder *Sportverein*. Jede Vorlage ist der Standard-Kontenrahmen mit unveränderten Nummern und Namen plus Konten für die Vereinsart, etwa Konzerteinnahmen, Chorleitung, Noten und GEMA, Instrumente oder Übungsleiter, Sportstätten und Sponsoring; der Assistent zeigt beim Auswählen, welche. Die Zusatzkonten bringen eine Sphäre als Vorschlag mit, die der Verein mit seiner Steuerberatung prüft. Die Wahl gibt es nur bei der allerersten Einrichtung, bestehende Kontenrahmen bleiben unberührt (Handbuch Kapitel 2.2).
- **Buchungsvorschläge anderer Apps (#321):** Andere Nextcloud-Apps können über eine versionierte OCS-Schnittstelle (`/ocs/v2.php/apps/vereinsbuchhaltung/api/v1`, Beschreibung in `docs/api/proposals.md`) Buchungsvorschläge liefern, etwa einen Beitragseinzug in mehreren Teilen oder eine Rücklastschrift. Die Vorschläge stehen in einem eigenen Abschnitt unter *Zuzuordnen* (nur für Buchhalter): Der Buchhalter legt daraus eine Buchung an, verwirft sie oder übernimmt bei einer eindeutig passenden Bankzeile den Chip „Aufteilung laut …“ und bestätigt die Zuordnung selbst. Ein Vorschlag ändert nie Geldbestand, „offen“-Summen oder Kontoabstimmung und wird nie automatisch gebucht; hebt man die Zuordnung auf oder löscht die Buchung, ist er wieder offen (Kapitel 4.1 des Handbuchs).
- **Zahlung einer stornierten Rechnung übernehmen** (#398). War eine Rechnung schon bezahlt und wird storniert, um sie berichtigt neu zu schreiben, lässt sich das eingegangene Geld jetzt auf die neue Rechnung übernehmen: **Zahlung erfassen** zeigt dafür den Reiter *Zahlung übernehmen*, sobald es eine stornierte Rechnung desselben Empfängers mit eingegangener Zahlung gibt. Die ursprüngliche Zahlungsbuchung bleibt stehen; gebucht wird nur, was sich zwischen den Konten der beiden Rechnungen verschiebt. Der zurückzuzahlende Betrag der Stornorechnung sinkt entsprechend, und beide Rechnungen verweisen aufeinander.
- **Rabattkonto für Rechnungen (#403):** Ist in den Einstellungen unter *Rechnungen → Steuer, Zahlung und Texte → Erweitert* ein Rabattkonto gewählt, bucht die App bei jedem Zahlungseingang den Rabatt der Positionen in einer zweiten Buchung um: Rabattkonto an Erlöskonto. Das Erlöskonto zeigt dann den vollen Preis, das Rabattkonto den gewährten Nachlass; die bisherige Gegenbuchung von Hand entfällt. Teilzahlungen nehmen den Rabatt anteilig mit, Kostenstellen der Positionen gelten auch für die Rabattbuchung, und beim Zurücknehmen der Zahlung verschwindet sie mit. Ohne Rabattkonto bleibt alles wie bisher (Handbuch Kapitel 15.6).
- **Rechnungsnummer nach dem Leistungsjahr (#392):** Mit dem neuen Schalter *Rechnungsnummer nach dem Leistungsdatum vergeben* (Verwaltungseinstellungen → Rechnungen → Rechnungsnummern) folgen Jahr und Monat der Nummer dem Leistungsdatum statt dem Rechnungsdatum, bei einem Leistungszeitraum dessen Beginn. Ein Auftritt im Januar 2027, der schon 2026 berechnet wird, bekommt so `RE-2027-0001`. Die Zähler der Jahre laufen nebeneinander weiter: Eine Rechnung für 2026 bekommt danach die nächste Nummer aus 2026. Davon profitiert auch, wer beim Rechnungsdatum bleibt – nach dem Jahreswechsel lässt sich noch eine Rechnung mit Datum im alten Jahr festschreiben (Handbuch Kapitel 15.1).
- **Schweizer QR-Rechnung** (#425). Vereine in der Schweiz und in Liechtenstein bekommen auf Rechnungen und Mahnschreiben den **Zahlteil mit Empfangsschein** samt Swiss QR Code – automatisch, sobald das Land des Vereins CH oder LI ist, das Geldkonto eine IBAN von dort trägt und die Rechnung auf CHF oder EUR lautet. Mit gewöhnlicher IBAN steht die RF-Referenz im Code, mit QR-IBAN eine QR-Referenz aus der Rechnungsnummer; der Bankabgleich erkennt beide im Verwendungszweck. Neue Rechnungsempfänger sind mit dem Land des Vereins vorbelegt statt mit Deutschland. Der Zahlteil folgt den SIX-Vorgaben (Implementation Guidelines 2.4, Schrift Liberation Sans, die die App mitliefert) und bleibt PDF/A-3b (Handbuch Kapitel 15.14).
- Rechnungen können je Rechnung ein eigenes **Bankkonto** nennen (#428). Hat der Verein mehrere Geldkonten mit IBAN – etwa für Aktive und Jugend –, steht im Rechnungseditor unter *Weitere Angaben* die Auswahl **Bankkonto für die Zahlung**; IBAN, GiroCode und E-Rechnung nennen dann dieses Konto. Ohne Wahl gilt wie bisher das Konto aus den Einstellungen. Die BIC aus den Einstellungen wird nur beim Standardkonto genannt. Rechnungen aus Sammelrechnungen und wiederkehrenden Plänen entstehen weiter mit dem Standardkonto (Handbuch Kapitel 15.1).
- **Kostenstelle und Kostenträger gleich beim Zuordnen (#429):** Verlangt
  das gewählte Gegenkonto eine Angabe („… verpflichtend“), öffnet sich unter
  *Zuzuordnen* das Fenster „Umsatz zuordnen“ mit den Feldern dafür – der
  Umweg über das erneute Öffnen der Buchung entfällt. Das gilt für die
  Auswahl in der Liste, die mobile Kontowahl, „Vorschlag übernehmen“ und
  das Rückgängigmachen einer aufgehobenen Zuordnung; deckt eine Regel die
  Angabe schon ab, wird wie bisher direkt gebucht (Kapitel 4.1 des
  Handbuchs).
- **Einstellung „Pflichtangaben erzwingen“ (#429):** Standardmäßig aus – die
  Pflicht am Konto bleibt dann eine Erinnerung. Eingeschaltet
  (Verwaltungseinstellungen → Kostenstellen) speichern Buchungsdialog,
  Zuordnen, Aufteilen und die Zuordnung einer Auslage nur, wenn jede
  verlangte Angabe den ganzen Betrag abdeckt; auch der Server lehnt solche
  Buchungen ab. Automatische Buchungen (Import-Regeln, Einzüge,
  Rechnungszahlungen, Importe) bleiben ausgenommen und stehen weiter im
  Bericht „Pflichtkonten mit offenem Betrag“ (Kapitel 5.8).
- **Journal: Saldo der gefilterten Buchungen (#427):** Sobald im Tab
  Buchungen die Suche oder ein Filter greift (Konto, Von/Bis, „nur ohne
  Beleg“), steht rechts in der Filterzeile der Saldo aller Treffer – mobil
  in der Zählzeile über den Karten. Ohne Kontofilter sind das Einnahmen minus
  Ausgaben über die Geldkonten (Umbuchungen und die Eröffnungsbuchung zählen
  nicht), mit Filter auf ein Konto „Soll − Haben“ auf diesem Konto, mit
  „inkl. Unterkonten“ samt seinen Unterkonten (Kapitel 9.1 des Handbuchs).
- **Buchung aus dem Beleg vorbelegen:** „Buchung anlegen“ im Eingangskorb
  des Wächter-Ordners liest die Datei und öffnet die neue Ausgabe vorbelegt
  mit Betrag, Belegdatum, Buchungstext („Firma – Rechnungsnummer“),
  Beleg-Nr. und Kategorie – ohne KI. E-Rechnungen (ZUGFeRD/Factur-X) werden
  vollständig gelesen, PDFs mit Textebene nur dort, wo ein Schlüsselwort wie
  „Gesamtbetrag“ oder „Rechnungsnummer“ den Wert eindeutig macht; was
  mehrdeutig ist, bleibt leer; ein Betrag in fremder Währung wird nicht
  vorbelegt, sondern zum Umrechnen genannt, einer in unbekannter Währung
  gar nicht. Die Kategorie kommt aus
  früheren Buchungen mit E-Rechnung derselben Firma, aus Bankumsätzen an
  diese Firma oder aus einer
  Auto-Zuordnungsregel auf den Zahlungspartner, mit Angabe der Herkunft.
  Jedes vorbelegte Feld trägt die Marke „erkannt“, bis es geändert wird;
  eine Infozeile nennt dazu Mehrwertsteuer je Satz und IBAN des
  Rechnungsstellers. Fotos, Scans und PDFs ohne Textebene öffnen den Dialog
  wie bisher leer. Gebucht wird nie automatisch (Kapitel 4.3 des Handbuchs).
- **Aufteilen: dasselbe Konto in mehreren Zeilen (#442):** Im Fenster
  „Umsatz aufteilen“ lässt sich ein Konto jetzt in mehr als einer Zeile
  wählen, etwa um 100 € Einkauf als 50 € mit Kostenstelle *Jugend* und 50 €
  mit *Senioren* auf dasselbe Aufwandskonto zu legen. Gespeichert wird eine
  Buchungszeile je Konto mit den Kostenstellen-Anteilen nebeneinander; ein
  Hinweis im Fenster kündigt das an. Bleibt nur ein Konto übrig, wird der
  Umsatz ihm gewöhnlich zugeordnet. Die Aufteilung im Buchungsdialog und
  Aufteilungsregeln nehmen jedes Konto weiter nur einmal (Kapitel 4.1 des
  Handbuchs).
- **Lastschrift von Konten außerhalb des EWR (#407):** Für ein Konto in einem
  SEPA-Land außerhalb des EWR (etwa Schweiz oder Vereinigtes Königreich)
  verlangt das Mandat jetzt die BIC – beim Anlegen und Ändern, im
  Self-Service und schon in der Vorschau des Mitgliederimports. Die
  Einzugsdatei trägt für solche Konten die Anschrift des Zahlers aus der
  Mitglieder-Akte (Straße, PLZ und Ort, Land), bei der Freigabe eingefroren
  wie IBAN und BIC. Fehlen BIC oder ein Teil der Anschrift, meldet der
  Einzug einen Störfall mit Handlungsbedarf – in der Vorschau des Termins
  zuoberst und im freigegebenen Lauf –, und die Rückfrage vor dem Bestätigen
  der Einreichung nennt die Zahl solcher Lastschriften. Blockiert wird
  nichts. Unter dem BIC-Feld des Mandats steht, wann die BIC Pflicht ist.
  Für Konten im EWR bleibt die Datei unverändert (Kapitel 13.5 des
  Handbuchs).

## [0.59.0] – 2026-12-08

**Neu:**
- **Finanzplan: „Ist aus“ einem Dimensionswert (#381):** Im Finanzplan lässt
  sich das Ist aus einem Wert einer Dimension (z. B. „Budgetjahr 2028“) über
  alle Buchungszeiträume nehmen, unabhängig vom Buchungsdatum; der Plan bleibt
  der des gewählten Zeitraums, der Vergleich ist in diesem Modus aus. Der
  Block „Nicht zugeordnet“ zeigt Buchungen des Zeitraums, die keinem Wert der
  Dimension zugeordnet sind, mit CSV-Download (Kapitel 6 des Handbuchs).
  Auch der **Gliederungsbericht** (Tabellenansicht) kennt „Ist aus“: Spalten
  früherer Zeiträume entfallen mit Hinweis, Druck, PDF und CSV nennen die
  Quelle, der Block „Nicht zugeordnet“ steht unter der Tabelle (Kapitel 7.4);
  die visuelle Ansicht bleibt beim Buchungs-Ist.

## [0.58.0] – 2026-12-07

**Neu:**
- **Weitere Dimensionen neben den Kostenstellen (#354):** Neben den
  Kostenstellen lassen sich frei benannte Dimensionen anlegen, etwa
  **Kostenträger** für das Sommerfest 2026. Jeder Betrag einer Buchungszeile
  wird je Dimension unabhängig zugeordnet; der Bericht wertet mit dem Feld
  „Auswertung nach“ je Dimension aus, und der Journal-Export bekommt je
  Dimension eine eigene Spalte (Kapitel 5.8 des Handbuchs).
- **Vorgaben je Dimension (#354):** Regeln, Rechnungspositionen,
  Beitragsgruppen und Sammelimport geben je Dimension einen Wert vor;
  „… verpflichtend“ lässt sich am Konto je Dimension setzen (Kapitel 5.8 des
  Handbuchs).
- **Hinweise auf neue Versionen abschaltbar:** Der Schalter unter
  *Einstellungen → Darstellung* (ab Werk an) schaltet für alle das Fenster
  „Was ist neu?“ der App und Nextclouds Benachrichtigung „Vereinsbuchhaltung
  wurde aktualisiert“ ab, die bisher auch Mitglieder ohne Rolle bekamen
  (Kapitel 12.0 des Handbuchs).

**Behoben:**
- **Nextclouds „Was ist neu“ auf Deutsch:** Der Dialog, den Nextcloud nach
  einem Update der App anbietet, zeigte deutschsprachigen Konten den
  englischen Änderungsverlauf. Das Paket bringt jetzt `CHANGELOG.de.md` und
  `CHANGELOG.de_DE.md` mit.
- **Anfangsbestand zählt nicht mehr als Einnahme (#393):** Trug ein Konto
  ohne Geldkonto-Kennzeichen einen Eröffnungssaldo – etwa eine
  Verbindlichkeit aus erhaltenen Kautionen –, stand er als Einnahme bzw.
  Ausgabe des Jahres im Ergebnis, obwohl kein Geld geflossen war. Die
  Eröffnungsbuchung bleibt am Konto sichtbar, zählt aber nicht mehr in
  Übersicht, Auswertung, Kassen- und Kurzbericht, Sphären, Kostenstellen,
  Finanzplan, Gliederungsbericht, Mehrjahresübersicht und deren Exporte.
- **Einzug: Vorschau nach dem Verwerfen eines Laufs:** Wurde ein Lauf
  verworfen, während auf dem Zeitstrahl ein anderer Termin gewählt war – etwa
  nach einer Verschiebung ins nächste Beitragsjahr –, zeigte die Vorschau des
  ursprünglichen Termins die wieder freien Forderungen erst nach erneutem
  Laden der Seite.

## [0.57.0] – 2026-11-25

**Neu:**
- **Zahlungsziel ab Leistungsdatum (#391):** In den Einstellungen der
  Rechnungen legen Sie fest, ob das Zahlungsziel ab dem **Rechnungsdatum**
  oder ab dem **Leistungsdatum** zählt. Ab dem Leistungsdatum sind auch
  negative Tage möglich, etwa −3 für „drei Tage vor dem Auftritt“. Der Editor
  trägt das Ziel selbst ein und passt es an, wenn Sie Rechnungs- oder
  Leistungsdatum ändern – bis Sie es von Hand überschreiben.
- **Eine Mail bei der Aufnahme:** Legen Sie beim Aufnehmen ein Nextcloud-Konto
  ohne Passwort an und schicken eine Willkommens-Mail, steht der Link zum
  Festlegen des Passworts in der Willkommens-Mail; Nextcloud schickt keine
  eigene Einladung mehr. Zahlt das Mitglied per Lastschrift und hat noch kein
  Mandat, bittet die Mail es außerdem, unter „Mein Bereich“ IBAN und Mandat zu
  hinterlegen. Wo diese nächsten Schritte im Text stehen, bestimmt der neue
  Platzhalter `{naechste_schritte}`; ohne ihn stehen sie am Ende. Die Mail geht
  jetzt auch dann raus, wenn Mandat oder Beitrag beim Aufnehmen scheitern.
  Beschrieben in Kapitel 13.2 des Handbuchs.
- **Mandat per Mail anfragen:** Im Abschnitt *Mandat* der Mitgliederakte
  bittet **Per Mail anfragen** ein Mitglied mit verknüpftem Konto, aber ohne
  Mandat, IBAN und Mandat selbst in „Mein Bereich“ zu hinterlegen – die
  Verwaltung muss dafür keine IBAN erfassen. Ist die Verknüpfung noch nicht
  bestätigt, enthält dieselbe Mail den Bestätigungsschritt.

**Geändert:**
- **Selbst angelegte Konten gelten sofort als verknüpft:** Ein Konto, das sich
  noch nie angemeldet hat und das Sie in Nextcloud verwalten dürfen
  (Administration, delegierte Administration, Gruppen-Administration), ist
  sofort mit dem Mitglied verknüpft – ohne „Bestätigung ausstehend“.
  Bestehende Konten brauchen weiter die Bestätigung per Mail-Link.
- **Passwort-Bestätigung vor dem Versand:** Willkommens-Mail und
  Mandats-Anfrage können einen Passwort-Link tragen. Wie in Nextclouds
  Benutzerverwaltung fragt Nextcloud deshalb vorher nach Ihrem Passwort, wenn
  Sie es nicht gerade erst bestätigt haben.

**Behoben:**
- **Erste Forderung neuer Mitglieder:** Der Tageslauf legte die erste
  Forderung erst am Beitrittstag an. Dann reichte die Zeit für die Vorabinfo
  meist nicht mehr, und der Einzug rutschte auf den nächsten Termin des Turnus
  – bei Beitritt am 1.12. und Einzug am 15. etwa in den Januar statt auf den
  15.12., obwohl die Vorschau beim Anlegen den 15.12. nannte. Jetzt entsteht
  die erste Forderung im Vorwarnfenster wie jede andere, also auch schon vor
  dem Beitritt. Wird ein Mitglied so spät erfasst, dass die Vorabinfo nicht
  mehr reicht, sagt das schon die Vorschau. Zurücknehmen der Zuweisung oder
  Austritt vor dem Beitritt storniert solche Forderungen wieder. Beschrieben
  in Kapitel 13.4 des Handbuchs.
- **Änderungen an der Zuweisung:** Eine Forderung, die der Tageslauf schon
  angelegt, aber noch nicht angekündigt hatte (keine Vorabinfo, keine
  Zahlungsaufforderung), behielt nach einer Änderung von Betrag, Gruppe oder
  Untergrenze den alten Betrag, obwohl die Vorschau den neuen nannte. Jetzt
  folgen Betrag und Bezeichnung der Änderung; Zeitraum und Einzugstermin
  bleiben.
- **Aufgaben zu Mandaten:** Die Aufgaben zu einem fehlenden oder erloschenen
  Mandat bei gewollter Lastschrift melden ein neues Mitglied jetzt schon vor
  dem Beitritt. Ein Mitglied mit erloschenem Mandat und künftiger Zuweisung
  fehlte bisher ganz.
- **Kommentar-Symbol in der Übersicht (#395):** Die Liste **Letzte
  Buchungen** zeigt das Kommentar-Symbol jetzt wie der Reiter *Buchungen*.
- **Rechnungsposten unter „Offene Posten“ (#396):** Bei Posten, die zu einer
  Rechnung gehören, standen dort **Bezahlt** und **Stornieren**, obwohl beides
  nur im Reiter *Rechnungen* geht – ein Klick endete in einer Fehlermeldung.
  Jetzt führt **Zur Rechnung** direkt zur Rechnung.

## [0.56.1] – 2026-11-24

**Behoben:**
- **CSV-Export der gefilterten Buchungsliste:** Ist die Buchungsliste
  gefiltert – nach Konto, Zeitraum, Suchbegriff oder mit **nur ohne Beleg** –,
  enthält der CSV-Export jetzt genau die angezeigten Buchungen. Bisher kam
  unabhängig vom Filter immer das ganze Journal des Geschäftsjahres.

**Sicherheit:**
- **Zustimmungslinks für SEPA-Mandate:** Ändert sich die Mailadresse eines
  Mitglieds, werden die offenen Zustimmungslinks seiner Mandate ungültig.
  Stimmt das Mitglied angemeldet in der App zu, gilt der Link aus der Mail
  ebenfalls nicht mehr. Ein bereits verbrauchter Link zeigt die IBAN nur noch
  maskiert.
- **Warnung an die alte Mailadresse:** Auch das Entfernen der eigenen
  Mailadresse benachrichtigt jetzt die bisherige Adresse. Bisher ließ sich die
  Warnung umgehen, indem man die Adresse erst löschte und dann neu eintrug.
- **IBAN des Zahlungspartners:** In der Liste der Bankumsätze verlässt die
  IBAN des Zahlungspartners den Server nur noch maskiert – die Liste sehen
  auch Kassenprüfer.
- **Rücklastschriften im Bankimport:** Eine erkannte SEPA-Rücklastschrift wird
  von keiner Importregel und keinem Rechnungsabgleich mehr automatisch
  gebucht; sie bleibt für den Bankabgleich unzugeordnet.
- **Protokoll:** Austritt eines Mitglieds und dessen Rücknahme stehen mit dem
  handelnden Nutzer im Änderungsprotokoll.

## [0.56.0] – 2026-11-22

**Neu:**
- **Visueller Gliederungsbericht als PDF:** Der Knopf **PDF** gibt es jetzt
  auch in der visuellen Ansicht. Er lädt Kennzahlen, Ampel, größte
  Abweichungen, Verlauf und Aufriss mit Balken als fertige PDF-Datei herunter –
  für den gewählten Stand und Vergleich, mit Seitenzahlen und auf jeder Seite
  wiederholtem Tabellenkopf. *Drucken / PDF* bleibt daneben erhalten.
  Beschrieben in Kapitel 7.5 des Handbuchs.

**Geändert:**
- **Turnuswechsel ohne Lücke:** Ein Wechsel des Turnus, der Zeit ohne Beitrag
  ließe, wird mit Erklärung und den beiden Daten abgelehnt – für Mitglieder wie
  für die Verwaltung. Bisher blieb etwa beim Wechsel von monatlich auf jährlich
  im Februar die Zeit von März bis Dezember ohne Forderung. Auf einen kürzeren
  Turnus geht es immer, auf einen längeren spätestens zum Ende des
  Beitragsjahres. Beschrieben in Kapitel 13.11 des Handbuchs.
- **BIC eines Mandats:** Eine BIC, die nicht dem SEPA-Format entspricht, wird
  bei jeder Eingabe abgelehnt – im Self-Service, in der Verwaltung und beim
  CSV-Import.
- **Höchstbetrag für Beiträge:** Ein Monatsbeitrag darf höchstens 1 Mio., ein
  Jahresbeitrag höchstens 12 Mio. betragen und nie negativ sein. Das gilt auch
  für individuelle Untergrenzen und die Beträge einer Beitragsgruppe.

**Sicherheit:**
- **Datenübersicht eines Mitglieds:** Beginn und Ende einer Zuweisung müssen
  ein Kalenderdatum sein. Die druckbare Datenübersicht gab beide Felder bisher
  ungefiltert aus, sodass sich darüber HTML einschleusen ließ.

**Behoben:**
- **SEPA-Datei:** Eine einzige schon gespeicherte ungültige BIC machte die
  Lastschriftdatei für alle Zahler ungültig. Sie fällt beim Schreiben jetzt weg
  wie eine fehlende BIC.
- **Forderungslauf:** Scheiterte der Tageslauf an einer Zuweisung, bekam auch
  keine der übrigen ihre Forderung. Jetzt läuft jede Zuweisung für sich; die
  gescheiterte erscheint bis zum nächsten sauberen Lauf als Aufgabe („Für …
  konnte der Tageslauf keine Forderung erzeugen“).
- **Sperrfenster nach der Vorabinfo:** Maßgeblich ist jetzt die späteste
  verschickte Vorabinfo. Eine frühere Forderung ohne Vorabinfo (bezahlt,
  beitragsfrei oder aus der Zeit als Überweiser) hob die Sperre bisher auf.
- **Self-Service:** Eine Zuweisung, die erst künftig beginnt, lässt sich jetzt
  ändern. Bisher lehnte der Self-Service das mit dem Hinweis auf eine Vorabinfo
  ab, die es nicht gab.
- Sehr große Beträge konnten bei der Umrechnung in Cent überlaufen.

## [0.55.0] – 2026-11-22

**Neu:**
- **Gliederungsbericht als PDF:** In der Tabellenansicht lädt der neue Knopf
  **PDF** neben *Drucken / PDF* und *CSV* den Bericht als fertige PDF-Datei
  herunter – mit Seitenzahlen, wiederholtem Tabellenkopf und ab fünf
  Wertspalten im Querformat. Die visuelle Ansicht bleibt Druckseite. Beschrieben
  in Kapitel 7.4 des Handbuchs.
- **PayPal-Import** (#375): Der deutsche PayPal-Aktivitätsdownload (CSV) wird
  im normalen Kontoauszugs-Import und im Wachordner am Inhalt erkannt und auf
  das PayPal-Geldkonto gebucht. Gebühren werden zu eigenen Bankbuchungen
  („PayPal-Gebühr zu …"), die sich mit einer Regel automatisch buchen lassen;
  Dubletten erkennt die App am PayPal-Transaktionscode. Die Zuordnung läuft
  über das neue Feld **PayPal-Adresse (optional)** am Bankkonto. Auch die
  Kontoabstimmung nimmt PayPal-Dateien an. Beschrieben in Kapitel 3.2 des
  Handbuchs.
- **Zuwendungsbestätigung über Mitgliedsbeiträge** (#10, Teil A): Ein
  steuerbegünstigter Verein stellt je Mitglied und Kalenderjahr die amtliche
  **Sammelbestätigung über Geldzuwendungen/Mitgliedsbeiträge** nach § 10b EStG
  aus – nach dem verbindlichen BMF-Muster, mit Betrag in Ziffern und Buchstaben
  und der Anlage mit jeder einzelnen Zahlung. Maßgeblich ist der Tag der
  Zahlung. Das PDF wird mit fortlaufender Nummer (*ZB-2026-0001*) als Doppel
  abgelegt, eine fehlerhafte Bestätigung wird mit Grund storniert. Mitglieder
  laden ihre Bestätigungen unter *Mein Beitrag* herunter. Eingerichtet wird es
  im Einstellungsabschnitt *Zuwendungsbestätigungen* (Freistellungsbescheid oder
  Feststellung nach § 60a AO, Finanzamt, Zwecke, Unterschrift). Beiträge
  bestätigt die App nur, wenn bestätigt ist, dass sie abziehbar sind (keine
  Sport-, Kultur-, Freizeit- oder Heimatpflegezwecke); bei zu altem Bescheid
  (§ 63 Abs. 5 AO) stellt sie nichts aus. Dann entfällt die informelle
  Beitragsbestätigung.
- **Zuwendungsbestätigung über Geldspenden** (#10, Teil B): Unter *Buchungen →
  Spenden* stehen alle Buchungen auf den in den Einstellungen gewählten
  **Spendenkonten**; je Spende wird der Spender zugeordnet – ein Mitglied oder
  ein **externer Spender** (Empfänger aus den Rechnungen, etwa ein Sponsor) –,
  auf Wunsch mit **Verzicht auf Erstattung von Aufwendungen**. Eine Spende lässt
  sich sofort **einzeln bestätigen** (BMF-Muster für Einzelbestätigungen); nach
  Jahresende erhält jeder Spender eine **Sammelbestätigung**, bei Mitgliedern
  zusammen mit den Beiträgen. Sind Mitgliedsbeiträge nicht abziehbar (etwa bei
  Sportvereinen), bestätigt die App nur Spenden, und die informelle
  Beitragsbestätigung bleibt. Sachspenden sind nicht enthalten.

**Geändert:**
- Der Dateiname des Kassenberichts als PDF schreibt Umlaute jetzt um
  (ä → ae, ö → oe, ü → ue, ß → ss), damit er auf jedem System ohne
  Sonderzeichen gespeichert wird.
- **Einstellungsseite neu geordnet:** Die Abschnitte folgen jetzt der Aufgabe
  statt der Entstehungsgeschichte – *Grundlagen* (Verein, Berechtigungen,
  Belege, Kontoauszüge automatisch einlesen, Geschäftsjahr), *Listen und
  Berichte* (Darstellung, Ampel), *Module* (Beiträge & SEPA mit
  Mandats-Rechtstext und Willkommens-Mail direkt darunter,
  Zuwendungsbestätigungen als eigener Abschnitt, Rechnungen, Auslagen,
  Kostenstellen) und *Daten und Sicherung* (Datenübernahme, Sicherung und
  Umzug, Zurücksetzen). Ganz oben steht ein Inhaltsverzeichnis mit
  Sprunglinks, neben jeder Abschnittsüberschrift ein Fragezeichen zum
  passenden Handbuch-Kapitel. „Alle Daten löschen" steht jetzt im eigenen
  Abschnitt *Zurücksetzen* direkt unter „Bestand vollständig leeren", mit
  einem Hinweis, worin sich die beiden Löschwege unterscheiden. „Bankdaten"
  heißt jetzt „Kontoauszüge automatisch einlesen", „Daten" heißt
  „Datenübernahme". Alle bisherigen Sprungadressen
  (`#settings-section_…`) gelten weiter.
- **Handbuch:** Kapitel 2 erklärt, wo die Einstellungen stehen (Persönlich
  bzw. Verwaltung) und in welcher Reihenfolge; die veralteten Wege über das
  „Zahnrad" und die nie vorhandene Karte „Grundeinstellungen" sind durch die
  echten Abschnitts- und Kartennamen ersetzt.
- **Ausgeschaltete Module ohne ihre Karten:** Ist ein Modul aus, zeigt die
  Einstellungsseite nur seinen Schalter und einen Hinweis – bei Beiträge &
  SEPA (samt Mandats-Rechtstext und Willkommens-Mail), Rechnungen,
  Zuwendungsbestätigungen und den Auslagennummern. Das Inhaltsverzeichnis
  vermerkt „ausgeschaltet". Gespeichertes bleibt erhalten.
- **Angaben des Vereins unter „Verein“:** Anschrift, Steuernummer, Register
  und Vorstand stehen jetzt in der Karte *Angaben des Vereins* im Abschnitt
  *Verein* (bisher „Angaben des Vereins auf der Rechnung“ unter
  *Rechnungen*) und sind immer sichtbar – auch die Zuwendungsbestätigungen
  brauchen sie, ein Verein ohne Rechnungsmodul kommt so weiter an sie heran.
  Die Sprungadresse `#settings-section_rechnungen-angaben` gilt weiter.
- **Einheitliches Speichern:** Modulschalter wirken jetzt überall sofort
  (Rechnungsmodul, Kostenstellen, Auslagenerstattung, Zuwendungsbestätigungen –
  wie zuvor schon das Beitragsmodul); scheitert das Speichern, springt der
  Schalter zurück. Alle übrigen Angaben speichert der Knopf ihrer Karte, und
  zwar nur deren Felder: Bisher nahm „Speichern" unter Verein, Darstellung,
  Belege, Kontoauszüge oder Gläubiger-ID auch ungespeicherte Eingaben aller
  anderen dieser Karten mit, und in den Rechnungskarten verwarf das Speichern
  einer Karte die Eingaben der übrigen.
- **Beitragsmodul in den Einstellungen:** Die Schalter (Reiter „Beiträge“,
  Self-Service, Umstellung auf Überweisung) speichern jetzt nur sich selbst;
  bisher nahmen sie eine ungespeicherte Gläubiger-ID samt Konto mit, und ein
  Fehler darin ließ den Schalter scheitern. Die Karte *Lastschrift:
  Gläubiger-ID und Konto* erscheint nur noch bei eingeschaltetem Modul.
- **„Erweitert“ in den Rechnungseinstellungen:** Strukturierte
  Zahlungsreferenz und E-Rechnung beim Festschreiben sowie eigener
  Hinweistext zur Steuer und BIC stehen eingeklappt unter *Erweitert*. Die
  Zusammenfassung nennt, welche Schalter an sind; ist ein Feld gefüllt, steht
  der Bereich offen.
- **Beträge in Importen** liest jetzt ein gemeinsamer Leser mit festen Regeln
  (Kontoauszug als CSV, CAMT.053, MT940, PayPal, XBUC, Mitglieder-CSV). Was
  sich dadurch ändert:
  - „1.234" ist im Kontoauszug als CSV, in XBUC und in der Mitglieder-CSV
    jetzt 1.234,00 € (bisher 1,23 €). Stehen Punkt und Komma, ist das letzte
    der Dezimaltrenner.
  - Ein nachgestelltes Minus („12,50-"), das typografische Minus und der
    Halbgeviertstrich („–12,50") zählen jetzt als negativ; bisher wurde der
    Betrag dort teils als positiv gelesen.
  - Ganze Euro ohne Nachkommastellen („60," wie in MT940, „12,-") bleiben
    lesbar.
  - Werte mit fremdem Text („ca. 12,50", „12,50 S") gelten nicht mehr als
    Betrag. Im Kontoauszug als CSV und in XBUC bricht der Import dann ab und
    nennt die Zeile bzw. die Buchung; bisher wurde der Text still entfernt.
    Eine leere Betragszelle (etwa eine Summenzeile) wird weiter übersprungen.
  - CAMT.053 mit Komma als Dezimaltrenner („<Amt>12,50</Amt>"), das der
    Standard nicht erlaubt, das manche Programme aber erzeugen, bricht jetzt
    ab und nennt die Buchung, statt eingelesen zu werden.
  - In MT940 und im SEPA-Verwendungszweck ist „12.50" jetzt 12,50 € (bisher
    1.250,00 €); Banken schreiben dort aber ohnehin das Komma.

**Sicherheit:**
- **GiroCode einer Auslage:** Ein Zeilenumbruch im Kontoinhaber konnte im
  GiroCode eine fremde IBAN und einen höheren Betrag vortäuschen. Der
  Kontoinhaber darf keine Zeilenumbrüche oder Steuerzeichen mehr enthalten,
  und jeder GiroCode entfernt sie aus allen Freitextfeldern.
- **Sicherung von einer anderen Nextcloud:** Sicherungen merken sich jetzt,
  auf welcher Nextcloud sie entstanden sind. Stammt eine Sicherung von einer
  anderen Nextcloud – dazu zählt auch eine nach einem Ausfall neu
  installierte –, gelten bestätigte Verknüpfungen von Mitgliedern mit Konten
  nach dem Einspielen nicht mehr und werden neu bestätigt. Fehlt die Angabe
  zur Herkunft, bleiben die Verknüpfungen, aber Prüfung und Bericht warnen
  deutlich. In beiden Fällen nennt der Bericht jedes vorhandene Konto und jede
  Gruppe, die eine Rolle bekommen hat. Eine Sicherung derselben Nextcloud
  spielt sich unverändert ein (Handbuch 12.3).

**Behoben:**
- **CAMT-Import (u. a. CAMT.052 der VR-Banken):** Steht der Name des
  Zahlungspartners eine Ebene tiefer (`<Cdtr><Pty><Nm>`, ab Version .08),
  zeigte der Import statt des Namens den Buchungstext, etwa
  „Basislastschrift“. Jetzt wird der Name in beiden Formen erkannt (#384).
- **Vereinslogo:** Hochladen oder Entfernen des Logos lud alle Einstellungen
  neu und verwarf dabei ungespeicherte Eingaben auf der Seite.
- **CAMT.053 und MT940:** Eine Buchung mit fehlendem oder unlesbarem Betrag
  fiel still weg; der Import bricht jetzt ab und nennt die Buchung.
- **Auslagen:** Der Kontoinhaber darf schon im Entwurf keine Zeilenumbrüche
  oder Steuerzeichen enthalten.
- **Zuordnung eines Bankumsatzes:** Ein Datenbankfehler beim Laden der alten
  Buchung konnte beim Aufheben die Buchung stehen lassen oder beim erneuten
  Zuordnen doppelt buchen; der Vorgang bricht jetzt vollständig ab.
- **Untergrenze einer Beitragsgruppe anheben** und Änderungen an Zuweisungen
  laufen in einer Transaktion: Ein Fehler mittendrin hinterlässt keine halb
  angehobene Gruppe und keine Änderung ohne Eintrag in der Historie.

## [0.54.0] – 2026-11-17

**Neu:**
- **Kassenbericht und Beitragsbestätigung als PDF** (#364): Neben der
  Druckansicht gibt es beide jetzt als fertige PDF-Datei (PDF/A) mit
  Seitenzahlen, wiederholten Tabellenköpfen und – beim Kassenbericht –
  Unterschriftsfeldern, die nicht vom Rest getrennt werden. Die
  Beitragsbestätigung lässt sich so in der Mitgliederakte und unter *Mein
  Beitrag* herunterladen. Auf Wunsch legt die App den Kassenbericht beim
  Abschluss eines Geschäftsjahres als PDF im Berichtsordner der Belegablage
  ab (*Zahnrad → Geschäftsjahr → Kassenbericht ablegen*); scheitert das, bleibt
  das Jahr trotzdem abgeschlossen. Die gemeinsame PDF-Grundlage dient später
  auch den Zuwendungsbestätigungen.
- **Sicherung und Umzug** (#111): Verwalter sichern unter *Zahnrad →
  Sicherung und Umzug* den gesamten Bestand – Buchhaltung, Mitglieder,
  Mandate, Beiträge, Rechnungen, Auslagen, Rollen, Änderungsprotokoll und
  Einstellungen, auf Wunsch samt Belegen und Dokumenten – in eine einzige
  Datei und spielen sie auf derselben oder einer anderen Nextcloud wieder
  ein. Die Datei ist mit einem selbst vergebenen Passwort verschlüsselt
  (AES-256); ohne das Passwort lässt sie sich nicht öffnen. Einspielen geht
  nur in einen leeren Bestand und nur mit derselben App-Version; dafür gibt
  es *Bestand vollständig leeren*, das anders als *Alle Daten löschen* auch
  Mitglieder, Mandate und Einstellungen entfernt. Große Sicherungen lassen
  sich aus den eigenen Nextcloud-Dateien wählen statt hochzuladen. Nach dem
  Einspielen nennt ein Bericht fehlende Dateien und Benutzer oder Gruppen,
  die es im Ziel nicht gibt; Belegablage, Wächter-Ordner und die übrigen
  Ordner sind im Ziel neu einzustellen (Handbuch 12.3).
- **Jahresbeiträge** (#270): Eine Beitragsgruppe kann ihre Beträge jetzt *pro
  Jahr* statt *pro Monat* angeben (*Beiträge → Beitragsgruppen → Beträge
  gelten*). Ein volles Beitragsjahr kostet dann genau den Jahresbeitrag –
  50 € im Jahr bleiben 50,00 € statt 12 × 4,17 € = 50,04 €. Je Gruppe ist
  einstellbar, ob ein angebrochenes Jahr anteilig berechnet wird
  (Jahresbeitrag × Monate ÷ 12, auf den Cent gerundet) oder der volle
  Jahresbeitrag fällig ist. Dialoge, Listen, „Mein Beitrag", Quittungsmails
  und der Mitgliederimport zeigen und erwarten bei diesen Gruppen den
  Jahresbeitrag; eingezogen wird nur jährlich. Bestehende Gruppen bleiben
  unverändert bei Beträgen pro Monat.
- **Kontoabstimmung** (#159): Am Geldkonto (Reiter „Konten") lässt sich ein
  Kontoauszug der Bank hochladen und Zeile für Zeile mit dem Konto
  vergleichen. Die App zeigt, was in der App zu viel ist (etwa doppelte
  Buchungen), was fehlt und was zeitlich verschoben gebucht wurde, und
  erklärt bei Auszügen mit Salden die Differenz zum Kontostand. Es wird
  nur verglichen – nichts wird importiert oder gespeichert. Für alle ab
  Revisor; Handbuch Kapitel 5.9.
- **Vorherigen Zeitraum anlegen** (#349): Unter *Einstellungen →
  Geschäftsjahr* lässt sich jetzt auch ein Zeitraum *vor* dem bisher ersten
  anlegen. Die Liste beginnt mit dem Geschäftsjahr, in dem die App zum
  ersten Mal geöffnet wurde; wer ein früheres Jahr nachbuchen will, musste
  bisher wissen, dass es mit der ersten Buchung darin von allein entsteht.
- **Importregeln teilen Umsätze auf** (#163): Eine Regel kann neben dem
  Gegenkonto beliebig viele **feste Anteile** tragen (Konto, Betrag,
  wahlweise Kostenstelle). Beim Import gehen diese Beträge auf ihre Konten,
  der Rest auf das Gegenkonto, das dann *Restkonto* heißt – etwa 10 € eines
  Mitgliedsbeitrags an die Jugendabteilung, 5 € an die Tennisabteilung, der
  Rest an den Hauptverein. Ist ein Umsatz kleiner als die Anteile zusammen,
  bleibt er unzugeordnet und wird gemeldet, statt falsch gebucht zu werden.
  Der Vorschlag in *Zuzuordnen* öffnet bei solchen Regeln den Dialog
  *Umsatz aufteilen* fertig vorbelegt. Handbuch Kapitel 4.1.
- **CAMT.052 und ZIP-Archive beim Kontoauszug-Import** (#359): Neben CAMT.053
  liest der Import jetzt auch CAMT.052-Reports, wie sie manche Institute statt
  CAMT.053 anbieten. Kontoauszüge als ZIP-Archiv, etwa eine Datei je Tag,
  lassen sich direkt importieren oder in den Wachordner legen; die App liest
  jede Datei darin. Handbuch Kapitel 3.2.
- **Auslagen als Entwurf speichern** (#356): Unter *Mein Bereich → Auslagen*
  speichert **Als Entwurf speichern** einen unvollständigen Antrag, auch ohne
  Betrag, Beleg oder Erklärung, damit er sich später ergänzen und einreichen
  lässt. Entwürfe sieht nur das Mitglied; die Verwalter erfahren erst beim
  Einreichen davon. Handbuch Kapitel 4.6.
- **Auslagen bei der Prüfung korrigieren** (#353): Verwalter können den
  Betrag eines Antrags vor der vollständigen Freigabe mit Begründung
  korrigieren. Ursprünglicher und neuer Betrag bleiben im Verlauf
  nachvollziehbar, das Mitglied wird per Mail benachrichtigt, und bereits
  erteilte Freigaben verfallen. Handbuch Kapitel 4.6.
- **Reisekosten abrechnen** (#353, Stufe 1): Unter *Mein Bereich → Auslagen*
  rechnen Mitglieder mit **Reisekosten abrechnen** eine Reise ab: Ziel,
  Beginn und Ende sowie die Positionen Fahrtkosten (Verkehrsmittel, Strecke,
  wahlweise Kilometer, Betrag) und Parkgebühren. Erstattet werden die
  tatsächlichen Kosten; die Summe rechnet die App aus den Positionen. Belege
  sind freiwillig. Die Abrechnung läuft wie eine Auslage durch Freigabe und
  Auszahlung, lässt sich als Entwurf speichern, und eine Korrektur des
  Betrags lässt die eingereichten Positionen stehen. Tagespauschalen,
  Kilometersätze und Übernachtungen folgen später. Handbuch Kapitel 4.6.
- **Rechnungs-PDF als Beleg der Zahlung** (#366): Wird ein Zahlungseingang
  einer Rechnung zugeordnet – beim Import, über den Chip in *Zuzuordnen* oder
  mit *Zahlung erfassen* –, hängt die App das PDF der Rechnung als Beleg an
  die Zahlungsbuchung, bei Teilzahlungen an jede. Die Datei wird nur
  verknüpft und bleibt im Rechnungsordner; der muss dafür nicht im
  Wächter-Ordner liegen. Handbuch Kapitel 15.6.

**Behoben:**
- Nach dem Import eines Kontoauszugs zeigt *Buchungen → Alle Buchungen*
  die von Importregeln angelegten Buchungen sofort an, samt Aufteilungen und
  Kostenstellen; vorher erschienen sie erst nach einem Reiterwechsel (#358).
- Kassenbericht: Die Unterschriftszeilen stehen nicht mehr allein auf einer
  neuen Seite, sondern rutschen zusammen mit dem Abschnitt *Vollständigkeit*
  um (#361).

**Geändert:**
- Kassenbericht: Jede gedruckte Seite trägt unten „Seite n von m“ (#362).
  Das setzen Chrome und Edge um; Firefox und Safari drucken den Bericht
  weiterhin ohne Seitenzahl.

## [0.53.0] – 2026-11-12

**Neu:**
- **Kostenstellen an der Buchungszeile** (#7, optional, ab Werk
  ausgeschaltet): Ein Betrag auf einem Einnahmen- oder Ausgabenkonto lässt
  sich einer oder mehreren Kostenstellen zuordnen – 1.000 € Ausrüstung, davon
  600 € Senioren und 400 € A-Junioren, in einer Buchung auf einem Konto.
  Einschalten unter *Einstellungen → Kostenstellen*; Kostenstellen anlegen
  unter *Berichte → Kostenstellen → Kostenstellen verwalten*. Das Feld
  „Kostenstelle" steht im Buchungsdialog und bei „Aufteilen…" eines
  Bankumsatzes; die Angabe ist immer freiwillig. Der neue Bericht
  *Berichte → Kostenstellen* zeigt Einnahmen, Ausgaben und Ergebnis je
  Kostenstelle nach Konten, dazu „Ohne Kostenstelle" und die Abstimmung mit
  den Kontensalden, auch als Druckseite und CSV. Der Journal-Export bekommt
  bei eingeschalteter Funktion eine letzte Spalte „Kostenstellen".
  Auswertungsgruppen und Sphären bleiben
  unverändert. Handbuch Kapitel 5.8.
- **Kostenstelle an Importregeln** (#331): Eine Regel kann neben dem
  Gegenkonto eine Kostenstelle vorgeben. Greift sie beim Import oder wird
  ihr Vorschlag übernommen, gehört der ganze Betrag dieser Kostenstelle.
  Ist die Vorgabe nicht anwendbar (Kostenstelle inaktiv, Gegenkonto trägt
  keine), wird der Umsatz wie bisher ohne Kostenstelle zugeordnet.
- **Kostenstelle verpflichtend** (#334): neuer Schalter am Einnahmen- oder
  Ausgabenkonto. Buchungs- und Aufteilen-Dialog erinnern dann mit dem noch
  nicht zugeordneten Betrag an die Kostenstelle – speichern bleibt möglich –,
  und der Bericht *Kostenstellen* listet „Pflichtkonten mit offenem Betrag“,
  auch auf der Druckseite und im CSV.
- **Kostenstellen an Rechnungen** (#332): Jede Rechnungsposition kann eine
  Kostenstelle tragen. Beim Buchen einer Zahlung – per Bankumsatz oder bar –
  wird der Erlös je Erlöskonto anteilig auf die Kostenstellen der
  Positionen verteilt. Kopie, Storno und wiederkehrende Rechnungen
  übernehmen sie; im Sammelimport meint die Spalte „Kostenstelle“ bei
  eingeschalteter Funktion die echte Kostenstelle.
- **Kostenstellen bei Auslagen und im SEPA-Einzug** (#333): Der Dialog
  „Umsatz einer Auslage zuordnen“ fragt nach der Kostenstelle. Jede
  Beitragsgruppe kann eine Vorgabe-Kostenstelle tragen; Sammelgutschrift,
  Rücklastschrift und einzelner Zahlungseingang werden damit verbucht.
- **Budget je Kostenstelle** (#335): Je Kostenstelle und Geschäftsjahr
  lassen sich Planwerte für Einnahmen und Ausgaben hinterlegen (Knopf
  „Budget planen“ im Kostenstellen-Bericht). Bericht, Druckseite und CSV
  zeigen Plan, Ist und Abweichung.
- Für bestehende Installationen ändert sich ohne Einschalten nichts: keine
  neue Spalte im Journal-Export, kein neues Feld, kein neuer Bericht. Wird
  die Funktion wieder ausgeschaltet, bleiben die Zuordnungen gespeichert.
- **Vereinswährung** (#202): unter *Einstellungen → Verein* wählbar – Euro,
  CHF, GBP, DKK, SEK, NOK, PLN oder CZK. Das Zeichen steht hinter jedem
  Betrag in Oberfläche, Berichten, Exporten, Rechnungen und E-Mails; das
  Zahlenformat bleibt deutsch (`1.234,50 CHF`). Kontoauszüge ohne
  Währungsangabe übernehmen die Vereinswährung.
- SEPA-Lastschrift und GiroCode gibt es nur in Euro: In anderen Währungen
  sind Mandate, Lastschriftlauf und SEPA-Einstellungen ausgeblendet und
  gesperrt. Die Umstellung weg vom Euro ist gesperrt, solange Mandate gelten,
  ein freigegebener Sammeleinzug auf die Einreichung wartet oder Zuweisungen
  per Lastschrift laufen.
- **Gliederungsbericht visuell:** Neben der Vorlage steht der Schalter
  „Tabelle | Visuell“. Die Ansicht zeigt dieselbe Vorlage als Kennzahlen,
  Ampeln und Balken: Plan und Ist für Einnahmen, Ausgaben und Ergebnis mit
  zeitanteiligem Plan und linearer Hochrechnung, die Ampel der Konten,
  die größten Überschreitungen und Lücken, einen **Verlauf** (kumuliertes Ist
  je Monat mit Plan-Linie) und den „Aufriss nach Vorlage“. „Stand“ (ein Monat
  oder alle Buchungen) und „Vergleich gegen“ (Jahresplan oder zeitanteilig)
  sind wählbar. Die Wahl zwischen Tabelle und Visuell bleibt im Browser
  erhalten und steckt im Link (`view=visual`); die Vergleichsbasis merkt sich
  der Browser. Die Ampel-Schwellen stellen Verwalter unter
  *Einstellungen → Ampel im Gliederungsbericht* vereinsweit ein.
  „Drucken / PDF“ öffnet in der visuellen Ansicht eine druckfertige Seite,
  auch in Schwarzweiß lesbar. Ein Klick auf ein Konto ohne Unterkonten im
  Aufriss oder in den Abweichungslisten springt in die Buchungsliste,
  gefiltert auf dieses Konto; der Kontofilter der Liste steht jetzt im Link
  (`account=`). Tabelle, Druck und CSV der Tabelle bleiben unverändert.
- **Datumsfilter in der Buchungsliste** (#328): Die Felder „Von“ und
  „Bis“ grenzen das Journal auf eine Spanne des Buchungsdatums ein, beide
  Tage eingeschlossen; jedes Feld gilt für sich, das Kreuz daneben hebt den
  Filter auf. Die Spanne steht wie der Kontofilter im Link (`from=`,
  `to=`). Der Sprung aus der visuellen Ansicht des Gliederungsberichts setzt
  „Bis“ auf den letzten Tag des gewählten Stands – die Liste summiert
  sich damit zum angeklickten Ist. Mit „Aktuell“ bleibt sie ungefiltert.
- **Kontofilter „inkl. Unterkonten“ in der Buchungsliste** (#326): Ist das
  Journal auf ein Konto mit Unterkonten gefiltert, zeigt ein Häkchen daneben
  auch die Buchungen aller Unterkonten in jeder Tiefe; im Link steht das als
  `sub=1`. In der visuellen Ansicht des Gliederungsberichts sind damit auch
  Oberkonten Links – im Aufriss und in den Abweichungslisten –, und die
  Liste summiert sich zur angeklickten Zahl. Zählt eine Zeile die
  Unterkonten nicht mit, weil sie in einem anderen Abschnitt der Vorlage
  stehen, filtert der Sprung nur das Konto selbst.

**Behoben:**
- **Beitragsfreie Zuweisung hielt den täglichen Forderungslauf an:** Gab es
  eine Zuweisung mit Monatsbeitrag 0 € (etwa eine Gruppe „Ruhend“), brach der
  Lauf an ihr ab – alle Zuweisungen danach bekamen an diesem und jedem
  folgenden Tag keine Forderung mehr. Der Lauf hält die beitragsfreie Periode
  jetzt wie vorgesehen fest und arbeitet weiter; ausgebliebene Forderungen
  holt der nächste Lauf von selbst nach.
- **Doppelte Kontonummer endete in einem Serverfehler** (#327): Wer ein
  Konto mit einer bereits vergebenen Nummer anlegte oder ein Konto auf eine
  solche Nummer änderte, bekam „Interner Serverfehler“. Jetzt sagt die
  App, dass die Kontonummer bereits vergeben ist, und der Dialog bleibt
  mit den Eingaben offen.
- **Druckseite des visuellen Gliederungsberichts** (#329): Eine Überschrift
  oder ein Konto mit Unterzeilen steht im Aufriss nicht mehr als letzte Zeile
  einer Seite, während die zugehörigen Zeilen erst auf der nächsten beginnen.
  Die Kopfzeile der Tabelle bleibt einzeilig („Ist zu Plan“ brach bei
  großen Beträgen um).

## [0.52.0] – 2026-11-09

**Neu:**
- **Testversand** von Rechnungen und Mahnungen ([#216](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/216)): „Test an mich senden“
  schickt die Mail mit „[TEST]“ im Betreff an die eigene Adresse. An der
  Rechnung ändert sich nichts. Entwürfe: „Testversand …“ mit Vorschau-PDF.
- **Konten:** Kurzname und Beschreibung ([#201](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/201)). Der Kurzname steht in
  Auswahllisten, Journal und Kontenbaum; die Berichte zeigen den vollen Namen.
- **Lange Vereinsnamen auf Rechnungen** ([#238](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/238)): freiwillig „Name auf
  Rechnungen“ und „Kontoinhaber“; das PDF bricht lange Namen sauber um.
- **Mobil:** kompakter Kopf, der beim Scrollen wegklappt; die Buchungsliste
  bekommt deutlich mehr Platz.

**Geändert:**
- **Kontoverknüpfung eines Mitglieds** gilt erst nach Bestätigung per Mail-Link
  durch das Mitglied; bestehende Verknüpfungen bleiben bestätigt ([#295](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/295)).
- **Lastschriftlauf:** Posten mit widerrufenem oder gesperrtem Mandat erscheinen
  als Abweichung; Einreichen verlangt dann eine Bestätigung ([#302](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/302)).

**Sicherheit:**
- Mehrere kleinere Absicherungen ([#295](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/295)–[#307](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/307)): Rollen gelöschter Nutzer und
  Gruppen verfallen, abgeschlossene Jahre bleiben gesperrt, die Anonymisierung
  greift vollständig, ein Lastschriftlauf lässt sich nicht doppelt freigeben,
  Uploads und Importe sind gegen manipulierte Dateien begrenzt.

**Behoben:**
- **Integritätsprüfung** der Nextcloud meldete nach der ersten E-Rechnung eine
  Zusatzdatei in `vendor/horstoeko/invoicesuite`; das Paket enthält sie jetzt.

**Hinweis zum Update:** Migrationen laufen automatisch (neue Spalten für Konten
und Kontoverknüpfung, ein Index im Lastschriftlauf).

## [0.51.0] – 2026-11-06

**Neu:**
- **Auslagennummer** (`AUSL-2026-0012`): wird beim Einreichen vergeben, steht
  im Verwendungszweck der Überweisung, in „Mein Bereich“ und in der Suche.
  Das Muster ist unter *Einstellungen → Auslagenerstattung* einstellbar;
  bestehende Anträge werden nachnummeriert.
- **Überweisung vorbereiten:** Girocode und kopierbare Angaben.
  „Überweisung abgeschlossen“ merkt nur vor und lässt sich zurücknehmen.
- **Kontoumsatz einer Auslage zuordnen:** Unter *Zuzuordnen* erkennt der Chip
  „✓ Auslage …“ Nummer (oder IBAN und Betrag); sonst „Einer Auslage
  zuordnen…“. Bucht gegen das Aufwandskonto und zahlt aus, ohne
  Doppelbuchung.
- **Zahlung zurücknehmen:** stellt Antrag, offenen Posten und Belege wieder
  her; gilt auch, wenn die Buchung gelöscht wird.
- **Kachel „Offene Auslagen“** auf der Übersicht.
- **Niederländisch** ([#279](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/279)): ganze Oberfläche und Mails an Mitglieder.
- **Belegvorschau:** „Beleg übernehmen“ steht neben dem Dateinamen
  ([#281](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/281)). Speichern ohne Beleg fragt nach, wenn noch eine Datei in der
  Vorschau steht: *Übernehmen und speichern* · *Ohne Beleg speichern* · *Zurück*.
- **Nextcloud 35** wird unterstützt (Nextcloud 33 bis 35).

**Geändert:**
- „Auszahlung buchen“ heißt „Ohne Kontoumsatz buchen“ (Barzahlung).
- Mails an Konten in einer Sprache ohne Übersetzung (z. B. Französisch):
  Englisch statt Deutsch. `de_AT` und `de_CH` bleiben Deutsch (Sie).
- Handbuch und Prüfleitfaden: wer nicht Deutsch eingestellt hat, bekommt die
  englische Fassung.
- Die sechs täglichen Hintergrundjobs dürfen ins Wartungsfenster rutschen.
- „Neu“-Menü, Farben und Zustimmungsseite folgen den Nextcloud-Standards
  ([#265](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/265)); Einstellungen laufen über `IAppConfig`/`IUserConfig` ([#262](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/262)).

**Sicherheit:**
- **Passwort nötig** für „Alle Daten löschen“, Rollen vergeben oder entziehen
  und den xbuc-Import mit „vorher alles löschen“ ([#260](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/260)).
- **Fremdes Home:** Belegablage, Wächter-Ordner und Ordnerwahl im Home eines
  anderen Nutzers wählt nur noch ein Nextcloud-Administrator. Bereits
  gespeicherte Ordner bleiben gültig; Änderungen stehen im Änderungsprotokoll.
- **Fehlermeldungen:** Dateipfade, SQL- und Mailserver-Texte landen nur im Log;
  der Browser zeigt eine allgemeine Meldung ([#261](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/261)).
- **Mandats-Zustimmungsseite:** ungültige und abgelaufene Links werden jetzt
  tatsächlich gedrosselt ([#259](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/259)).

**Behoben:**
- **Paket 0.50.0 unvollständig** ([#269](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/269)): GiroCode, E-Rechnung und das Lesen
  von Beleg-PDFs liefen ins Leere, weil Bibliothekscode im Tarball fehlte.
  Das Release prüft jetzt alle Autoloader-Verweise.
- **`occ`-Absturz auf Nextcloud 34** ([#268](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/268)): die mitgelieferte
  `symfony/console` 7.4 verdrängte die des Servers (Fehler bei Befehlen
  anderer Apps, z. B. Collabora).
- **„Heute“ in Vereinszeit statt UTC** ([#263](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/263)): Zwischen 0 und 2 Uhr
  deutscher Zeit war „heute“ noch gestern – in Fälligkeit, Überfälligkeit,
  Stichtagen, Vorgabedaten, Mandats-Unterschriftsdatum und „Erstellt am“.
  Mahnfristen zählen ab dem Vereinstag des Versands; der Zustimmungsvermerk
  nennt Datum, Uhrzeit und Zeitzone.
- **Kontoformular:** Nextcloud-Einstellungen für neue Konten (Pflicht-E-Mail,
  ID erzeugen, Einladung) führten nach dem Umschalten zu einem Fehler 500
  ([#262](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/262)).
- **Schneller Zeitraumwechsel:** eine verspätete Antwort überschrieb Belegzähler
  und Umsätze des neuen Zeitraums ([#255](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/255), [#256](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/256)).
- **Belegvorschläge** blieben nach Rechnungszahlung oder Umbuchen im Kontoauszug
  veraltet.
- **Vorschauen** (Importe, Sammelrechnungen, Zuweisung, Fälligkeitsplan) lösten
  bei anderen offenen Browsern „geändert von einer anderen Person“ aus
  ([#250](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/250)). Die eigene Änderung wurde nach dem Speichern ein zweites Mal geladen
  ([#251](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/251)).

**Verbessert:**
- **Start:** Hauptdatei 3,5 → 1,9 MB (−46 %); seltene Reiter, Dialoge und
  Diagramme laden erst beim Öffnen. Startwerte und Übersetzungen kommen mit der
  Seite ([#257](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/257), [#264](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/264)).
- **Buchungsliste:** 200 Zeilen je Schritt („Weitere Buchungen anzeigen“),
  unveränderte Zeilen werden nicht neu gezeichnet ([#254](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/254)).
- **Nach dem Speichern:** Journal, Salden und Zeiträume laden gleichzeitig statt
  nacheinander ([#251](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/251)).
- **Offene Posten:** nur der gewählte Status wird geladen, Zähler kommen aus der
  Datenbank. **Zuzuordnen:** nur offene Umsätze. **Kontoauszug und Belegzähler:**
  nur der gewählte Zeitraum ([#255](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/255)).
- **Aufgabenliste:** 11 statt 70 Datenbankabfragen je Aufruf (Testinstanz); beim Fensterfokus
  höchstens einmal pro Minute ([#252](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/252)).
- **Wächter-Ordner:** Ordnerscan bis zu 5 Minuten zwischengespeichert,
  weniger PDF-Zugriffe je Abruf ([#256](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/256)).

**Hinweis zum Update:** Migrationen laufen automatisch (Nummern für bestehende
Auslagen, neue Datenbank-Indizes).

## [0.50.0] – 2026-11-01

**Neu:**
- **Sammelrechnungen:** *Rechnungen → Aus Tabelle einlesen* legt aus einer
  XLSX- oder CSV-Datei je Empfänger einen Rechnungsentwurf an. Die Vorschau
  zeigt Fehler je Zeile. Danach alle festschreiben, per E-Mail senden oder
  als Druckliste ausgeben. Siehe Handbuch 15.15.
- **Rechnungsnummern mit Monat:** Neuer Platzhalter `{MM}`; der Zähler kann
  jeden Monat bei 1 beginnen.
- **Auslagen wie auf dem Papierformular:** Rechnungsnummer, Lieferant,
  Kontoinhaber und eine Pflicht-Erklärung. Mehrere Rechnungen mit
  „Einreichen und weitere erfassen“.

**Geändert:**
- Belegvorschau: E-Rechnungen öffnen ohne Anhänge-Leiste.
- „Letzte Buchungen“ zeigt Belegvorschläge und Büroklammer wie die Buchungsliste.

## [0.49.0] – 2026-11-01

**Neu:**
- **Auslagenerstattung:** Mitglieder reichen unter *Mein Bereich → Auslagen*
  eine privat verauslagte Ausgabe mit Beleg ein. Mindestens N verschiedene
  Verwalter geben sie unter *Buchungen → Auslagen* frei (N und Schalter in den
  Einstellungen, ab Werk 2; den eigenen Antrag kann niemand freigeben). Die
  letzte Freigabe legt den offenen Posten „Auslage – zu überweisen“ an;
  „Auszahlung buchen“ öffnet den Buchungsdialog und hängt die Belege an.
  Ablehnung gilt sofort und endgültig, Historie mit Hash-Kette, Mails an
  Verwalter und Mitglied. Siehe Handbuch 4.6.
- **Mandatstext erneut bestätigen lassen:** Unter *Einstellungen →
  Mandats-Rechtstext* zeigt eine Karte, wer die aktuelle Fassung bestätigt
  hat. „Zur erneuten Bestätigung anschreiben …“ schickt allen anderen einen
  Link; ein Klick bestätigt, das Mandat bleibt unverändert. Einzeln aus der
  Mitglieder-Akte; im Self-Service erscheint „Mandatstext aktualisiert“.
  Auch Papier-Mandate lassen sich so elektronisch bestätigen.

**Geändert:**
- „Mein Beitrag“ heißt jetzt **„Mein Bereich“** (Unterreiter „Beitrag“ und
  „Auslagen“).
- Ein Papier-Mandat mit elektronischer Bestätigung gilt als mit Nachweis.

## [0.48.0] – 2026-10-31

**Neu:**
- **Belegvorschläge aus dem Wächter-Ordner** ([#222](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/222),
  [#229](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/229)): Die App
  liest die Dateien im Wächter-Ordner im Hintergrund – Dateiname, Textebene
  von PDFs und ZUGFeRD/XRechnung-Daten, Fotos nur über den Dateinamen – und
  schlägt passende Belege vor. „Sicher“ heißt: Rechnungsnummer und Betrag
  stimmen, und zwar eindeutig; „möglich“: nur die Rechnungsnummer oder Betrag
  und Datum. Im Buchungsdialog steht oben in der Seitenleiste „Aus Ordner
  wählen“ ein Abschnitt „Vorschläge“ mit Begründung, ein Klick übernimmt den
  Beleg. In der Buchungsliste zeigt ein Symbol bei Buchungen ohne Beleg, dass
  es einen Vorschlag gibt; „n Belege zuordnen“ verknüpft alle sicheren
  Vorschläge nach Bestätigung auf einmal. Ohne Bestätigung wird nie etwas
  verknüpft.
- Die Seitenleiste „Aus Ordner wählen“ im Buchungsdialog merkt sich am
  Desktop, ob sie zuletzt offen war ([#230](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/230)).

**Behoben:**
- Wurde eine neue Buchung geöffnet, bevor die Konten geladen waren, fragte
  „Abbrechen“ fälschlich „Änderungen verwerfen?“.

**Dokumentation:**
- Das Handbuch erklärt, dass ein Überordner als Wächter-Ordner genügt –
  Unterordner werden mit durchsucht ([#223](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/223)).

## [0.47.0] – 2026-10-31

**Neu:**
- **Belegvorschau neben der Belegauswahl** ([#231](https://github.com/AndiMb/nc_vereinsbuchhaltung/issues/231)):
  Am Desktop zeigt ein Klick auf eine Datei im Wächter-Ordner sie direkt
  neben der Liste statt in einem neuen Tab – PDFs im Viewer des Browsers,
  Bilder als Bild. Im Buchungsdialog stehen Formular, Liste und Vorschau
  nebeneinander, Rechnung und Buchung lassen sich so vergleichen. Die
  Belegauswahl zu einem Bankumsatz oder zu mehreren Buchungen zeigt oben,
  wofür der Beleg gesucht wird. Die angesehene Datei ist in der Liste
  markiert, ↑/↓ blättern weiter. Bei schmalem Fenster steht die Vorschau
  anstelle der Liste; mobil bleibt es beim neuen Tab.

**Geändert:**
- Im Dialog „Belege im Wächter-Ordner“ und bei der Belegauswahl zu einem
  Bankumsatz oder zu markierten Buchungen stehen „Schließen“ bzw.
  „Abbrechen“ und „Übernehmen“ am Desktop rechts unten im Dialog, wie in
  den übrigen Dialogen, statt unter der Dateiliste.

**Behoben:**
- Buchungsdialog am Handy: „Aus Ordner…“ steht auf einer Linie mit
  „Fotografieren“ und „Datei…“ statt etwas tiefer.

## [0.46.0] – 2026-10-30

**Neu:**
- **Belegordner aufräumen**: Im Eingangskorb des Wächter-Ordners haben offene
  Belege und Ordner mit offenen Belegen ein Auswahlkästchen, dazu „Alle offenen
  wählen“ (beachtet die Suche) und Umschalt-Klick für Bereiche. „Verschieben
  nach…“ legt die Auswahl in einen Unterordner des Wächter-Ordners, z. B.
  `_Klären`, auf Wunsch neu angelegt. Gleichnamige Dateien bekommen eine Nummer
  statt überschrieben zu werden, zugeordnete Belege bleiben liegen, jede
  Verschiebung steht im Änderungsprotokoll.
- **Dubletten finden**: Die neue Ansicht „Dubletten“ gruppiert Dateien mit
  gleichem Inhalt und kennzeichnet jede Kopie als *zugeordnet*, *behalten* oder
  *kann weg*. Hängen Kopien an verschiedenen Buchungen, warnt die App „evtl.
  doppelt gebucht“. „Alle ‚kann weg‘ wählen“ und „Verschieben nach… `_Dubletten`“
  sammeln die überflüssigen Kopien; gelöscht wird in der Dateien-App – die App
  selbst löscht nichts.

**Geändert:**
- **Ablageordner der Rechnungen** (#212): Das Feld hat jetzt die Ordnerwahl wie
  bei Belegen und SEPA-Mandaten. Darunter stehen der Ablage-Nutzer und der
  vollständige Pfad bis zum Jahresordner – der Pfad beginnt im Home dieses
  Nutzers, nicht im eigenen. Bisher entstand bei einem Pfad ohne den
  gemeinsamen Ordner davor unbemerkt ein zweiter, gleichnamiger Ordner.
- Hinweis-Meldungen (Toasts) nutzen die neue, barrierearme Darstellung von
  Nextcloud und stehen weiterhin oben rechts.

**Behoben:**
- Der **Kontoauszugs-Wachordner** verschiebt keine Belege mehr nach `fehler/`
  (#220). PDFs und Bilder lässt der Auszugsimport liegen; außerdem erkennen die
  Einstellungen jetzt auch, wenn Auszugs- und Beleg-Wächter-Ordner derselbe
  oder ineinander verschachtelte Ordner sind, obwohl sie für zwei verschiedene
  Nutzer (über eine Freigabe) eingetragen sind.
- **Escape** schließt bei übereinanderliegenden Dialogen nur noch den obersten –
  auch während der Öffnen-Animation. Bisher konnte etwa Escape im
  Widerrufsdialog die Mitgliederakte darunter gleich mit schließen.

## [0.45.1] – 2026-10-29

**Geändert:**
- **Bankverbindung auf Rechnungen ohne Umweg über die Einstellungen** (#215).
  Ist kein Konto für Zahlungsangaben und GiroCode gewählt, nimmt die App das
  Konto des SEPA-Einzugs, sonst das einzige Geldkonto mit IBAN. Ein Verein mit
  einem Girokonto braucht nur noch die IBAN am Konto im Kontenplan – das darf
  auch ein Buchhalter. Fehlt die IBAN, führt der Punkt „Bankverbindung“ der
  Prüfliste direkt zum Bearbeiten des Kontos; in die Einstellungen (Karte
  „Steuer, Zahlung und Texte“) nur, wenn mehrere Konten eine IBAN haben. Die
  Prüfliste meldet die Bankverbindung erst als erfüllt, wenn das Konto eine
  IBAN hat.
- **Rechnungsliste sortierbar** (#213): Ein Klick auf eine Spaltenüberschrift
  sortiert die Tabelle, ein zweiter Klick dreht die Reihenfolge um.

**Behoben:**
- Der Dialog **Rechnung festschreiben** zeigte erfüllte Empfehlungen mit grünem
  Haken, aber mit dem Text des Problems – etwa „Der Vereinsname trägt nicht den
  Zusatz „e. V.““, obwohl er richtig eingetragen war. Empfehlungen erscheinen
  jetzt nur noch, solange sie offen sind (#214).

## [0.45.0] – 2026-10-28

**Neu:**
- **E-Mails im Namen des Vereins** (#205). Alle E-Mails der App (Rechnungen,
  Mahnungen, Vorabankündigungen, Mandatsbestätigungen, Quittungen,
  Willkommens-Mails) tragen den Vereinsnamen als Absender und in der Fußzeile
  statt des Namens der Nextcloud; im Kopf steht das Vereinslogo (eingebettet,
  ohne nachgeladene Bilder). Ist eine E-Mail des Vereins hinterlegt, gehen
  Antworten dorthin. Die Absenderadresse bleibt die aus den Mail-Einstellungen
  der Nextcloud. Ohne Vereinsangaben bleibt alles wie bisher.
- **Prüfliste im Rechnungseditor mit Links** (#204). Offene Punkte führen zur
  Stelle, an der sie sich beheben lassen: Vereinsangaben, Steuernummer,
  Umsatzsteuerkonten und Bankverbindung in die Einstellungen (nur für
  Verwalter), Empfänger, Leistungsdatum, Positionen und Steuerhinweis zum Feld
  im Editor.

**Behoben:**
- Ein per E-Mail-Link bestätigtes **SEPA-Mandat** zeigte „Nachweis: fehlt“ mit
  Warnmarke. Die protokollierte Zustimmung ist der Nachweis; die Zeile nennt
  jetzt „elektronische Zustimmung“ (#153).
- **Rechnungs-PDF:** „TCPDF ERROR: Could not include font definition file:
  dejavusans“, wenn eine andere App ihre eigene TCPDF-Kopie zuerst geladen
  hatte. Die Schriften kommen jetzt immer aus der App selbst (#206).

## [0.44.0] – 2026-10-28

**Neu:**
- **Kopie an den Vorstand.** Unter Einstellungen → Rechnungen → *Mahnwesen* trägt
  der Verwalter die E-Mail-Adresse des Vorstands ein. Der Schalter **Mailkopie an
  Vorstand** schickt jede Mahnmail zusätzlich als Blindkopie dorthin, auch im
  automatischen Mahnlauf. Die Dialoge „Rechnung per E-Mail senden“ und „Mahnung
  senden“ zeigen bei hinterlegter Adresse den Schalter **Kopie an Vorstand**
  (bei Mahnungen aus der Einstellung vorbelegt). Der Empfänger sieht die Adresse
  nicht.
- Ein **Entwurf** trägt im PDF „ENTWURF“ in der Überschrift, bei der Rechnungsnummer
  und beim Verwendungszweck.

**Geändert:**
- **Rechnungs-PDF:** gleichmäßigere Abstände (Betreff folgt dem
  Informationsblock statt fest bei 98 mm, Luft zwischen Einleitung, Tabelle,
  Summe und Hinweisen), die Rabattspalte erscheint nur bei einem Rabatt, die
  Fußzeile ist entzerrt (Spalten, fette Überschriften, Seitenzahl mittig) und die
  Absenderzeile liegt nicht mehr auf ihrer Linie.
- **Datum und Uhrzeit nach Gebietsschema.** Zeitstempel (Verlauf der Rechnung,
  Prüfprotokoll, Plan-Stände) erscheinen im Gebietsschema und in der Zeitzone der
  Person statt als UTC-Rohwert; reine Datumsangaben folgen dem Gebietsschema
  (31.01.2026, 31/01/2026 für en_GB).
- **Einstellungen → Rechnungen neu geordnet:** Rechnungsnummern stehen unter
  „Steuer, Zahlung und Texte“, danach Positionsvorlagen und Mahnwesen (nur
  Fristen). Alle E-Mail-Texte (Rechnung und Mahnstufen) und die
  Vorstands-Kopie stehen gebündelt in der neuen Karte „E-Mails und Vorlagen“.
- **Rechnungs-Editor und -Detail:** Abstände geglättet (Kopfzeile, Summe,
  Daten, Dokumentenliste), Positionsfelder am Handy beschriftet, leere
  Rabatt-Zeilen in der Kartenansicht ausgeblendet, der Betrag läuft nicht mehr
  unter den Schließen-Knopf.

## [0.43.0] – 2026-10-27

**Neu:**
- **Hinweise beim Rechnungschreiben:** Der Editor warnt unter „Zur Beachtung“,
  wenn eine Position auf einem Konto des ideellen Bereichs liegt (Spenden und
  echte Mitgliedsbeiträge sind keine Rechnung) oder ein eingetragener Verein
  kein „e. V.“ im Namen trägt. Beides hindert das Festschreiben nicht. Dazu ein
  freiwilliger **Hinweis auf die Gemeinnützigkeit** im Rechnungsfuß
  (Einstellungen → Rechnungen).
- „Alle Daten löschen“ nennt jetzt ausdrücklich, dass auch alle Rechnungen
  samt PDF und E-Rechnung gelöscht werden, und erinnert an die
  Aufbewahrungsfrist von acht Jahren (Beleg-ZIP vorher sichern).
- **Rechnungsmodul (optional).** Der Verein stellt Rechnungen in seinem Namen
  aus: Reiter *Rechnungen*, einzuschalten unter Nextcloud-Einstellungen →
  Vereinsbuchhaltung → Rechnungen. Empfänger kommen aus eigenen Stammdaten
  oder den Mitgliedern; eine Rechnung hat mehrere Positionen mit Menge,
  Einheit, Preis, Rabatt und Erlöskonto, dazu Leistungsdatum oder -zeitraum
  und den Hinweis für Kleinunternehmer (§ 19 UStG) oder Steuerbefreiung.
  Der Entwurf speichert sich selbst; **Festschreiben** (nur Verwalter) prüft
  die Pflichtangaben nach § 14 Abs. 4 UStG, vergibt eine fortlaufende Nummer
  (`RE-2026-0042`, Muster und Zähler einstellbar), legt den offenen Posten an
  und erzeugt das PDF (PDF/A-3b mit GiroCode, als Datei mit SHA-256 abgelegt).
  Korrigiert wird durch eine **Stornorechnung** mit eigenem Nummernkreis.
- **Zahlungsabgleich für Rechnungen.** Der Kontoauszug-Import bucht eine
  Zahlung, deren Verwendungszweck die Rechnungsnummer enthält (auch `RE 2026
  0042`) und deren Betrag genau stimmt, selbst (Geldkonto an Erlöskonto, mit
  der Rechnungsnummer als Belegnummer; abschaltbar). Alles andere schlägt
  *Buchungen → Zuzuordnen* als Chip „✓ Rechnung …" vor – nach Nummer, nach
  Betrag und Name oder nach dem Betrag allein. **Teilzahlungen** verteilen
  sich cent-genau auf die Erlöskonten, **Barzahlungen** lassen sich direkt
  buchen, jede Zahlung lässt sich zurücknehmen.
- **Rechnung per E-Mail** mit dem PDF im Anhang, Vorlage mit Platzhaltern.
  **Duplizieren** kopiert eine Rechnung als neuen Entwurf.
- **Regelbesteuerung für Rechnungen.** Neben Kleinunternehmern können Vereine
  Umsatzsteuer ausweisen: Steuersatz je Position (19 %, 7 %, 0 %, steuerfrei),
  Summen je Satz, Voreinstellung nach Sphäre des Erlöskontos. Zahlungen
  verteilen sich cent-genau auf Erlös- und Umsatzsteuerkonten.
- **E-Rechnung.** Zu jeder festgeschriebenen Rechnung entsteht auf Wunsch
  **ZUGFeRD** (EN 16931, PDF mit eingebettetem XML) oder **XRechnung** (CII
  oder UBL, Gutschrift für Stornorechnungen). Die App schlägt das Format nach
  Art des Empfängers vor, nennt fehlende Pflichtangaben (Leitweg-ID, Kontakt,
  Bankverbindung), prüft jedes XML gegen das Schema, legt es unveränderlich mit
  Prüfsumme ab und hängt es auf Wunsch an die Mail. Grundlage ist die
  Bibliothek `horstoeko/invoicesuite`; in der CI prüft der offizielle
  KoSIT-Validator die Beispielrechnungen gegen XRechnung 3.0.
- **Positionsvorlagen.** Wiederkehrende Leistungen einmal anlegen (Einheit,
  Preis, Erlöskonto, Steuer); der Editor fügt sie als Kopie ein.
- **Wiederkehrende Rechnungen.** Ein Plan legt im Takt (monatlich bis jährlich)
  Entwürfe an, auf Wunsch schreibt er sie fest und verschickt sie. Platzhalter
  `{monat}`, `{jahr}`, `{quartal}`, `{zeitraum}`; Pausieren und Übersicht mit
  letztem Lauf und Fehlern.
- **Mahnwesen für Rechnungen.** Zahlungserinnerung, 1. und 2. Mahnung als
  PDF mit GiroCode über den Restbetrag, per E-Mail, mit Fristen und Texten in
  den Einstellungen. Mahnstufe und „Mahnung fällig" in der Liste; auf Wunsch
  mahnt der tägliche Hintergrundjob selbst (standardmäßig aus).
- **RF-Referenz (ISO 11649)** auf der Rechnung und im GiroCode; der
  Bankabgleich erkennt sie als sicherstes Merkmal.
- **Kassenprüfung:** Das Beleg-ZIP enthält die Rechnungen samt Dokumenten,
  Übersicht (CSV) und Prüfsummen.

**Geändert:**
- **Mindestversion: Nextcloud 33 und PHP 8.2.** Nextcloud 31 und 32 sind am
  Ende ihrer Wartung; die PDF-Bibliothek des Rechnungsmoduls verlangt PHP 8.2.
  Das Release-Paket enthält neu TCPDF (LGPL-3.0, auf die benötigten Schriften
  gekürzt) und `horstoeko/invoicesuite` (MIT) für die E-Rechnung.
- Offene Posten, die zu einer Rechnung gehören, lassen sich im Reiter
  *Buchungen → Offene Posten* nicht mehr von Hand bezahlen oder löschen; das
  geschieht über die Rechnung.
- **Tabellen am Handy:** Listen mit vielen Spalten (Rechnungen, Finanzplan,
  Beitragsgruppen, Kostenstellen, Regeln, Zeiträume, Berechtigungen, Sphären,
  Gliederung, Rechnungspositionen, Rechnungsvorlagen) zeigen sich unter
  640 px als Karten mit Spaltenbeschriftung statt seitlich zu scrollen. Auf
  größeren Bildschirmen sind Tabellen nie schmaler als lesbar; die
  Mitgliederliste scrollt seitlich, statt die Namensspalte zusammenzudrücken.

**Behoben:**
- **Einstellungen vereinheitlicht.** Alle Ein/Aus-Einstellungen (Reiter Beiträge,
  Self-Service, Rechnungsmodul, automatische Zuordnung, E-Rechnung, Mahnungen,
  Rücklastschrift-Gebühren, Mandats-Hinweis, Einzugsdatei-Ablage,
  Kontoauszug-Ordner) sind jetzt gleich aussehende Schalter mit kurzem Namen und
  einer Erklärung darunter; vorher mischten sich Schalter und Häkchen. Die
  Beitrags-Schalter stehen in einer eigenen Karte „Beitragsmodul“ und wirken
  sofort. Der Kontoauszug-Ordner hat einen echten Schalter statt „Nutzer leer
  lassen“.
- **Mahn- und Mailtexte:** Neben Betreff und Text steht ein Knopf **Standardtext
  übernehmen**, der den (bisher nur grauen) Standardtext zum Anpassen ins Feld
  kopiert.
- **Der Schalter „Reiter Beiträge in der Hauptnavigation zeigen" wirkt wieder.**
  Der Reiter blieb sichtbar, sobald Mitglieder existierten, auch bei
  ausgeschaltetem Schalter. Jetzt gewinnt die ausdrückliche Einstellung; nur
  solange der Schalter nie gesetzt wurde, erscheint der Reiter mit dem ersten
  Mitglied. Die Mitgliederdaten bleiben beim Ausblenden erhalten.

## [0.42.0] – 2026-10-25

**Neu:**
- **IBANs verschlüsselt in der Datenbank.** Die Bankverbindungen von
  Mitgliedern und Zahlern – an Mandaten, Amendments und Einzugsposten und die
  Gegenkonten der Bankumsätze – sowie die Suchwerte der Zuordnungsregeln liegen
  jetzt verschlüsselt in der Datenbank (AES-256-GCM, Schlüssel aus dem `secret` der
  `config.php`). Ein Datenbank-Dump oder -Backup verrät sie damit nicht mehr.
  Das Update verschlüsselt den Bestand einmalig; in der App ändert sich nichts.
  **Wichtig für Backups:** Ohne die zugehörige `config.php` sind die IBANs nach
  einer Wiederherstellung nicht mehr lesbar (Handbuch 12.3 und 13.13).
- **Einen Beleg an mehrere Buchungen auf einmal** – mit eingerichtetem
  Wächter-Ordner. Unter *Alle Buchungen* hat das Journal am Desktop vorne eine
  Auswahlspalte; mit Umschalt-Klick lässt sich ein Bereich markieren, das
  Kästchen im Kopf nimmt alle angezeigten Buchungen. „Beleg zuordnen…" in der
  Leiste unter der Liste öffnet den Ordner, die gewählte Datei hängt danach an
  jeder markierten Buchung – etwa eine Sammelrechnung oder ein Jahresvertrag.
  Was schon an einer Buchung hängt, wird übergangen; Buchungen abgeschlossener
  Geschäftsjahre lassen sich nicht markieren. Zusammen mit „nur ohne Beleg"
  und der Suche findet man so schnell alle Buchungen, denen ein Beleg fehlt.

**Geändert:**
- **Terminplan ohne „Versatz" und „Periodenindex".** Der Einzugstag steht
  jetzt als Satz da – „Einzug 14 Tage nach Beginn jeder Periode" –, und
  darunter die Perioden des Beitragsjahrs mit ihrem Einzugstermin samt
  Wochentag, die beim Tippen mitrechnen. Ein abweichender Termin für eine
  einzelne Periode wird als Datum gewählt statt als Periodenindex mit Versatz.
  Termine, die die vorherige Periode überholen oder aus dem Beitragsjahr
  fallen, meldet die Ansicht schon vor dem Speichern mit beiden Daten.
  Turnusse ohne Mitglieder sind eingeklappt. Der Terminplan öffnet sich als
  eigener Dialog statt unter dem Zeitstrahl und blättert durch die
  Beitragsjahre.
- **Fristen vor dem Einzug als Zeitstrahl.** Terminplan und Einstellungen
  zeigen an einem echten Termin, wann die Forderungen entstehen, die
  Vorabinfo rausgeht und der Lauf freigegeben sein sollte. Die Felder in den
  Einstellungen heißen nach dem, was passiert („Forderungen entstehen",
  „Vorabinfo an Mitglieder", „Lauf freigeben bis").
- **App lädt schneller.** Das JavaScript-Paket der App ist etwa halb so groß
  wie bisher (Hauptseite 5,4 → 2,8 MiB, Einstellungen 4,0 → 1,4 MiB), weil nur
  noch die tatsächlich genutzten Nextcloud-Bausteine mitgeliefert werden. Spürbar
  beim ersten Öffnen nach dem Update und auf langsamen Verbindungen.

**Behoben:**
- **Terminplan prüft auch Jahre ohne 29. Februar.** Ein Termin, der nur in
  Nicht-Schaltjahren die nächste Periode einholt (etwa Februar 28 Tage nach
  Periodenbeginn, März am Monatsersten), wurde bisher angenommen.

## [0.41.2] – 2026-10-24

**Behoben:**
- **Sonderzeichen aus dem xbuc-Import** (Issue #112). Mehrfach kodierte
  Umlaute wie `M&amp;#252;ller` liest der Import jetzt als „Müller" statt
  `M&üller`. Bereits gespeicherte Buchungstexte, Belegnummern und Kontonamen
  mit solchen Codes repariert das Update einmalig – auch in abgeschlossenen
  Geschäftsjahren, denn geändert wird nur die Schreibweise, nie Betrag, Konto
  oder Datum. Jede Änderung steht mit altem und neuem Text im Protokoll
  („Sonderzeichen repariert"). Ein erneuter Import einer schon übernommenen
  Datei legt dadurch keine Dubletten an.

## [0.41.1] – 2026-10-24

**Behoben:**
- **Nextcloud-Konto anlegen scheiterte mit „Password confirmation is
  required"** (Issue #150). Nextcloud verlangt dafür wie in der
  Benutzerverwaltung ein kürzlich bestätigtes Passwort; die App fragt es jetzt
  bei Bedarf ab. Wer den Dialog abbricht, behält Akte bzw. Aufnahme-Dialog
  unverändert offen.
- **Kontoauszüge mit Kontonummer statt IBAN auf dem richtigen Geldkonto**
  (Issue #154). MT940-Auszüge mit „BLZ/Kontonummer" (in beiden Reihenfolgen)
  und CSV-Dateien mit bloßer Kontonummer ordnet die App über die IBAN am
  Geldkonto zu. Steht an einem Geldkonto eine IBAN und passt ein Umsatz bei
  mehreren Bankkonten zu keinem oder zu mehreren, bucht die App nicht mehr
  still auf das erste Bankkonto, sondern erklärt, was fehlt; die
  Import-Vorschau weist vorab darauf hin. Ohne hinterlegte IBAN ändert sich
  nichts.

**Geändert:**
- **Terminplan zeigt den Einzugstag als Datum** (Issue #149): neben jedem
  Versatz steht, was er ergibt, z. B. „am 15. jedes Monats" bei Versatz 14.

## [0.41.0] – 2026-10-23

**Neu:**
- **Zahlungsart nachträglich umstellen.** „Beitrag ändern" bietet jetzt auch
  die Zahlungsart an. Einzelne Mitglieder lassen sich von Lastschrift auf
  Überweisung umstellen und wieder zurück, ohne die Zuweisung zu beenden und
  neu anzulegen. Die Umstellung wirkt sofort, ein Sperrfenster gibt es nicht:
  Ein schon angekündigter Einzug entfällt, die Forderung bleibt offen, und der
  nächste Tageslauf schickt die Zahlungsaufforderung mit GiroCode. Nur ein
  bereits freigegebener Lauf wird noch ausgeführt. Ein bestehendes Mandat
  bleibt gültig und wird nur nicht mehr genutzt. Das Mitglied bekommt die
  Änderung per E-Mail bestätigt, der Verlauf der Zuweisung hält sie fest.
- **Self-Service: Mitglieder stellen selbst auf Überweisung um.** Ein neuer
  Schalter in den Grundeinstellungen (ab Werk aus, setzt den Self-Service
  „Mein Beitrag" voraus) erlaubt Mitgliedern, ihre Zahlungsart dort von
  Lastschrift auf Überweisung umzustellen – nur in diese Richtung. Zurück auf
  Lastschrift stellt der Vorstand über „Beitrag ändern". Quittungsmail und
  Aktivitätseintrag wie bei Betrags- und Turnusänderungen.

**Geändert:**
- **„Beitrag ändern" bei Überweisern.** Vorschau und Quittungsmail nennen die
  nächste Fälligkeit („fällig am …") statt eines ersten Einzugs.

**Behoben:**
- **Mitgliederliste: Beitragsaufkommen für den gewählten Zeitraum.** Die
  Summenzeile rechnete nur die heute laufenden Beiträge auf zwölf Monate hoch
  und ignorierte den Zeitraum-Wähler – Zuweisungen, die erst künftig beginnen,
  fehlten selbst im gewählten künftigen Jahr. Jetzt zählt der Beitrag aller
  Zuweisungen in dem oben gewählten Zeitraum, und die Zeile nennt ihn
  („… in 2027"); ohne gewähltes Geschäftsjahr gelten die nächsten zwölf Monate
  ab heute.

## [0.40.0] – 2026-10-19

**Geändert:**
- **Buchungsdialog: Belegauswahl neben dem Formular.** „Aus Ordner wählen"
  öffnet keinen zweiten Dialog mehr, sondern verbreitert den Buchungsdialog
  und zeigt den Wächter-Ordner als Seitenleiste – Datum, Betrag und
  Buchungstext bleiben beim Aussuchen sichtbar (mobil ersetzt die Auswahl das
  Formular, bis sie geschlossen wird).
- **Buchungsdialog: Speichern und Abbrechen immer sichtbar.** Die Knopfleiste
  bleibt am unteren Rand stehen; ein Schatten zeigt, dass darunter noch
  Inhalt liegt.
- **Belege erst beim Speichern.** Auch bei einer bestehenden Buchung werden
  angehängte und aus dem Ordner gewählte Belege erst mit „Speichern"
  hochgeladen bzw. verknüpft; bis dahin stehen sie unter „Wird beim Speichern
  angehängt" und Schließen fragt nach. Ebenso wirken „Verknüpfung lösen" und
  „Beleg löschen" erst beim Speichern – bis dahin steht der Beleg
  durchgestrichen da und lässt sich mit „Rückgängig" zurückholen.
- **Kommentar als Popover.** Das Kommentar-Symbol in Buchungsliste und
  Kontoauszug zeigt den Kommentar beim Überfahren (oder per Tastatur) in einem
  Popover statt in einem Tooltip.

**Neu:**
- **Warnung vor ungespeicherten Änderungen.** Wer den Buchungsdialog mit
  geänderten Feldern oder noch nicht hochgeladenen Belegen schließt, wird
  gefragt, ob die Änderungen verworfen werden sollen.

**Behoben:**
- Das Icon im Knopf „Aus Ordner wählen" saß weiterhin verschoben.

## [0.39.0] – 2026-10-18

**Geändert:**
- **Gliederungsbericht: Vorlagen frei verwalten.** Die beiden bisher
  mitgelieferten Vorlagen legt die App beim ersten Öffnen als gewöhnliche
  Vorlagen an – sie lassen sich jetzt direkt bearbeiten und löschen. Über
  „Weitere Aktionen → Standardvorlagen hinzufügen" kommen sie in der aktuellen
  Fassung zurück. Neu ist „Neue Vorlage" für den Start bei null (alle Konten
  mit Plan, Ist und Saldo). Gespeicherte Druck- oder CSV-Links auf die
  früheren mitgelieferten Vorlagen (`template=builtin:…`) funktionieren nicht
  mehr; die Oberfläche wählt dann die erste vorhandene Vorlage.

## [0.38.0] – 2026-10-17

**Neu:**
- **Gliederungsbericht nach Vorlage** (Berichte → Gliederung): derselbe Plan
  und dieselben Buchungen, gegliedert nach einer Vorlage – mit Druckseite und
  CSV-Export. Mitgeliefert sind „Haushaltsplan nach Titelgruppen
  (Zuwendungsgeber)" (Einnahmen und Ausgaben, darin ideeller Bereich und
  Projekte je Titelgruppe) und „Ergebnis je Bereich und Projekt" (ideeller
  Bereich, dann Einnahmen, Ausgaben und Differenz je Projekt). Eigene
  Vorlagen entstehen als Kopie: Abschnitte, Gliederungsebenen, Spalten (Plan,
  Ist, Ist − Plan, auch für Vorperioden) und Gruppen lassen sich frei
  einstellen, ohne Konten oder Auswertungsgruppen zu ändern. Konten, die
  keine Vorlage erfasst, erscheinen unter „Nicht erfasste Konten", damit die
  Gesamtsumme immer zum Finanzplan passt.
- **Finanzplan mit Vergleichsperiode** (#114): Der Finanzplan zeigt je
  Konto den Wert eines anderen Zeitraums – vorbelegt das Ist des Vorjahres,
  umschaltbar auf dessen Plan – samt Veränderung in Euro und Prozent. Die
  Summenkacheln, die Druckansicht (dann im Querformat) und der CSV-Export
  (drei Spalten am Ende) übernehmen den Vergleich.
- Inaktive Konten tragen im Finanzplan den Hinweis „nicht mehr aktiv" und
  bekommen kein Planfeld mehr, solange sie keinen Plan haben.

## [0.37.0] – 2026-10-17

**Neu:**
- **Finanzplan als Baum:** Plan und Ist werden über die Kontenhierarchie
  summiert. Steht der Plan auf einem Sammelkonto und wird auf dessen
  Unterkonten gebucht, zählen diese Buchungen beim Sammelkonto mit – eine
  Überschreitung ist so auf einen Blick zu sehen. Der Finanzplan öffnet bis
  zur Planungsebene aufgeklappt, lässt sich ganz auf- und zuklappen und auf
  „Nur Auffälligkeiten" filtern (Ausgaben über Plan, Buchungen ohne Plan,
  Plankonflikte). Plan-Stände erscheinen ebenfalls als Baum.
- **Eine Planungsebene je Zweig:** Hat ein Konto einen Plan, sind seine Ober-
  und Unterkonten für weitere Planwerte gesperrt („Plan liegt auf …").
  Ältere Doppelplanungen werden als Plankonflikt markiert und lassen sich
  bereinigen, indem einer der Werte auf 0 gesetzt wird.
- **Soll-Ist-Vergleich als Druckseite** für den Vorstand, wahlweise bis zur
  Planungsebene, bis zu einer festen Ebene oder vollständig; Auffälligkeiten
  stehen als Zeichen in der Zeile und bleiben auch schwarzweiß erkennbar.

**Geändert:**
- **CSV-Export des Finanzplans:** neue Spalten Ebene, Plan Σ, Ist Σ,
  Differenz Σ und Status – **die Spaltenfolge hat sich geändert**. Wer die
  Datei in einer eigenen Tabelle weiterverarbeitet, muss die Zuordnung der
  Spalten anpassen.
- **Kassenbericht: Soll-Ist-Vergleich bis zur Planungsebene.** Steht der Plan
  auf einem Sammelkonto und wird auf dessen Unterkonten gebucht, zeigt der
  Kassenbericht jetzt eine Zeile mit Plan und Ist samt Unterkonten – statt
  Plan gegen 0 € und Ist gegen 0 € Plan auf getrennten Zeilen. Einnahmen und
  Ausgaben stehen getrennt, Auffälligkeiten tragen dieselben Zeichen wie im
  Finanzplan-Druck. Die Summen und das Ergebnis bleiben unverändert (#139).

## [0.36.2] – 2026-10-13

**Neu:**
- **Kommentar an Buchungen:** Im Buchungsdialog lässt sich ein Hinweis zur
  Buchung hinterlegen, etwa für eine spätere Prüfung oder die Kassenprüfung.
  Er gehört nicht zum Buchungssatz und bleibt deshalb auch im abgeschlossenen
  Geschäftsjahr änderbar; jede Änderung steht im Änderungsprotokoll. In den
  Listen zeigt ein Symbol den Kommentar als Tooltip, mobil steht er auf der
  Karte.
- **Kontenblatt als CSV und Druckansicht:** Der Kontoauszug im Reiter Konten
  lässt sich für den gewählten Zeitraum exportieren – mit Saldovortrag,
  laufendem Saldo und Summenzeile, auf Wunsch inklusive Unterkonten.
- **Kontoauszug sortierbar:** Ein Klick auf eine Spaltenüberschrift sortiert
  die Tabelle; der laufende Saldo jeder Zeile bleibt erhalten.

**Verbessert:**
- Lange Kontonamen in der Kontenliste zeigen beim Daraufzeigen den
  vollständigen Namen.

**Behoben:**
- „Aus Ordner wählen" im Buchungsdialog: Beim ersten Öffnen nach dem Laden
  der Seite zog der Buchungsdialog den Fokus immer wieder aus dem Suchfeld
  des Popups zurück; Tippen lief ins Leere. Buchungs-, Konto-, Import-,
  Aufteilen-, Hilfe-, Einrichtungs- und „Was ist neu"-Dialog holen sich den
  Fokus jetzt ebenfalls bei jedem Öffnen zuverlässig.

## [0.36.1] – 2026-10-11

**Neu:**
- **Spalte „Nextcloud-Konto?“ in der Mitgliederliste:** „Ja“ bei verknüpftem
  Konto, „Vorschlag … verknüpfen“, wenn genau ein Konto die Mailadresse des
  Mitglieds trägt, sonst „Nein“.
- **Nextcloud-Konto beim Aufnehmen anlegen:** „Mitglied aufnehmen“ fragt auf
  Wunsch die Angaben der Benutzerverwaltung ab (Kontoname, Passwort oder
  Einladung per Mail, Gruppen, Speicherplatz, Sprache); nachholen geht in der
  Akte. Nur Administratoren und Gruppen-Administratoren sehen den Abschnitt.
- **Willkommens-Mail:** Eine Vorlage in den Einstellungen („Willkommens-Mail“)
  lässt sich beim Aufnehmen und aus der Akte an die Mailadresse des Mitglieds
  schicken – unabhängig vom Nextcloud-Konto, für den Einzelfall anpassbar.

**Geändert:**
- **Bankverbindung ändern (Mein Beitrag):** Die erste Auswahl heißt „Gleicher
  Kontoinhaber, nur die IBAN hat sich geändert“.
- **Standard-Beitrag entfernt:** Die Einstellung entfällt, Betrag und Turnus
  kommen von der Beitragsgruppe. Im CSV-Import nutzt eine Zeile mit
  Startdatum, aber ohne Betrag den üblichen Betrag ihrer Beitragsgruppe.

## [0.36.0] – 2026-10-11

**Neu:**
- **Suche nach Betrag:** Eine Zahl im Suchfeld wie `12,50` oder `1.250`
  findet unter *Alle Buchungen* und *Zuzuordnen* auch Buchungen und Umsätze
  über genau diesen Betrag – bei Splittbuchungen auch einen einzelnen
  Teilbetrag. Text und Buchungsnummer passen wie bisher.
- **Belege direkt beim Zuordnen:** Unter *Zuzuordnen* trägt jede Zeile eine
  Büroklammer. Damit lassen sich ein oder mehrere Belege aus dem
  Wächter-Ordner vormerken; beim Zuordnen hängen sie an der neuen Buchung –
  auch über einen Vorschlag oder „Aufteilen…".
- **Ordnerbaum im Wächter-Ordner:** Der Dialog zeigt die Unterordner mit
  Zählern für offene und zugeordnete Belege, je Datei den Status und die
  Buchungsnummer zum Anklicken. Aufgeklappt sind nur Ordner mit offenen
  Belegen; die Suche kennt auch Buchungsnummern. Wer die einfache Liste
  bevorzugt, nimmt den Haken „Ordner anzeigen" heraus.

**Geändert:**
- **Flüssigere Suche bei vielen Buchungen:** Unter *Alle Buchungen* reagiert
  das Suchfeld auch bei mehreren hundert Buchungen ohne Verzögerung beim
  Tippen.

## [0.35.0] – 2026-10-10

**Neu:**
- **Mitglieder als eigene Stammdaten:** Person oder Organisation mit Akte,
  Mitgliedsnummer, Eintritt und Austritt, auch ohne Nextcloud-Konto; ein Konto
  wird nur nach Ihrer Bestätigung verknüpft. Die Zahler des bisherigen Moduls
  werden beim Update zu Mitgliedern, eine Aufgabe bittet um Prüfung von Namen
  und Mailadressen (Issue #65).
- **Mandate mit Lebenszyklus:** Entwurf, aktiv, ausgesetzt, erloschen – auf
  Papier (das Unterschriftsdatum schaltet das Mandat frei) oder elektronisch.
  Bankverbindung ändern ohne neue Unterschrift, Nachweis als Datei in
  Nextcloud, Verlauf zu jeder Änderung und automatischer Verfall nach 36
  Monaten ohne Einzug mit Vorwarnung (Issue #66, #100).
- **Elektronisches Mandat:** Das Mitglied erteilt es per Einmal-Link aus einer
  Mail, die Zustimmung aktiviert das Mandat sofort. Der Mandatstext ist
  versioniert (Pflichtblock plus eigener Rahmen) und in den Einstellungen
  pflegbar (Issue #67, #101).
- **Entwurf korrigieren oder verwerfen:** Ein Mandat im Entwurf lässt sich
  berichtigen oder mit Begründung verwerfen, ohne es vorher zu aktivieren
  (Issue #118).
- **Beitragsgruppen, Zuweisungen und Forderungen:** Monatsbeitrag mit
  Untergrenze, Turnus und Zahlungsart (Lastschrift oder Überweisung),
  angebrochene Monate zählen voll. Forderungen entstehen von selbst, dazu gibt
  es manuelle Einzelforderungen (Issue #68).
- **Beitragsjahr unabhängig vom Geschäftsjahr:** Es beginnt in einem frei
  wählbaren Monat und bestimmt die Beitragsperioden (Issue #68, #101).
- **Aufnahme-Assistent und CSV-Import:** Stammdaten, Mandat und Beitrag in drei
  Schritten, die letzten beiden lassen sich überspringen. Der CSV-Import legt
  Mitglieder samt Mandat und Beitrag an und zeigt vorab per Prüflauf, was
  entstünde (Issue #69).
- **Einzugszyklus:** Terminplan je Turnus; der tägliche Lauf legt Forderungen
  an, kündigt den nächsten Einzug an und verschickt die Vorabinfo per Mail
  (Standard 14 Tage vorher). Eine versäumte Frist blockiert nichts, sie
  erscheint als Aufgabe (Issue #70).
- **Freigabe und Einreichung:** „Freigeben & Datei erzeugen" friert Beträge und
  Bankdaten ein und erzeugt die pain.008-Datei, „Datei ist bei der Bank
  eingereicht" ist ein eigener Schritt. Bis dahin lässt sich der Lauf
  verwerfen oder nach hinten verschieben; eine Kopie der Datei in einem
  Nextcloud-Ordner ist optional (Issue #71, #103).
- **Reiter „Einzug":** Zeitstrahl mit Vorschau des nächsten Laufs, Läufe,
  Forderungen mit Mahnstand, Störfällen, Stundung, Erlass und Storno sowie der
  Bankabgleich. Revisoren sehen den Einzug lesend, die IBAN maskiert
  (Issue #102–#105).
- **Bankabgleich:** Der Kontoauszugs-Import erkennt End-to-End-ID,
  Mandatsreferenz und Rückgabegrund (CAMT, MT940, CSV) und schlägt mit
  Begründung vor, welche Posten ein Umsatz deckt. Gebucht wird erst nach Ihrem
  Urteil: Sammelgutschriften nach Erlöskonto gruppiert, Rücklastschriften mit
  Gebührenkonto, Zahlungseingänge als Vorschlag (Issue #72, #105).
- **Rücklastschriften und Mahnwesen:** Der Rückgabegrund steht in Klartext, je
  nach Grund wird das Mandat gesperrt. Zahlungsaufforderung,
  Zahlungserinnerung und Mahnung gehen gebündelt je Mitglied raus (Abstand
  einstellbar, eine Stundung pausiert), danach erscheint eine Aufgabe für den
  Vorstand; die Bankgebühr lässt sich optional weiterbelasten
  (Issue #72, #73).
- **Mahnmails tragen erstmals den GiroCode:** Jede Position hängt mit eigenem
  GiroCode (EPC-QR) an der Mail und lässt sich so einzeln per Banking-App
  überweisen. Je Position stehen Empfänger, IBAN, Betrag und Verwendungszweck
  (mit Forderungsnummer) zusätzlich im Text; der Bankabgleich schlägt die
  Forderung mit genannter Nummer zuerst vor. Die Mails nennen den Zeitraum in
  Monatsnamen („Vollmitglied, November 2026"). Fehlt PHP die Erweiterung gd, geht
  die Mail ohne GiroCode raus und der Fehler steht im Log (Issue #73, #120).
- **„Mein Beitrag" für Mitglieder:** Mitglieder mit verknüpftem
  Nextcloud-Konto pflegen dort Kontaktdaten, Monatsbeitrag (nicht unter die
  Untergrenze) und Turnus und erteilen, ändern oder widerrufen ihr Mandat –
  sofort wirksam, mit Vorschau und Quittungsmail; Rücklastschriften stehen dort
  im Klartext, nie als Bankcode. Der Bereich ist ab Werk aus und wird unter
  Einstellungen → Beiträge & SEPA eingeschaltet (Issue #74–#76, #122).
- **Beitragsbestätigung:** Eine druckfertige, informelle Bestätigung der
  bezahlten Beiträge je Beitragsjahr, für Mitglieder unter „Mein Beitrag", für
  den Vorstand in der Akte. Sie ersetzt keine Zuwendungsbestätigung nach
  § 10b EStG (Issue #77).
- **Datenschutz:** Die Datenübersicht liefert die Auskunft nach Art. 15 DSGVO;
  die Anonymisierung schwärzt Name, Kontaktdaten, Bankverbindungen und
  Freitexte eines ausgetretenen Mitglieds, zehn Jahre nach Ende des Jahres der
  letzten Buchung und nur auf Ihre Bestätigung (Issue #78).
- **Oberfläche und Mails auf Englisch, Du-Form für Mitglieder:** Alle Texte des
  Moduls sind übersetzt, die Quelltexte stehen in Sie-Form. Mitglieder mit einem
  auf informelles Deutsch eingestellten Nextcloud-Konto werden in Mails und in
  „Mein Beitrag" geduzt, ohne Konto gilt Sie; der Mandatstext bleibt Deutsch
  (Issue #106).
- **Aufgaben in der Kopfzeile:** Das Klemmbrett (ab Buchhalter) sammelt, was
  Aufmerksamkeit braucht – vom fehlenden Mandat bis zur fälligen Freigabe; die
  Zahl zählt nur Handlungsbedarf. Eine Aufgabe verschwindet von selbst, sobald
  ihre Ursache behoben ist (Issue #99, #117).
- **Einstellungen im Überblick:** Unter Nextcloud-Einstellungen →
  Vereinsbuchhaltung → Beiträge & SEPA lässt sich das ganze Modul bedienen:
  Mandatsreferenz-Präfix, Ablauf-Vorwarnung, Nachweis-Ordner, Beitragsjahr,
  Freigabe-Vorlauf, Konten für Erlöse und Rücklastschriftgebühren,
  Weiterbelastung, Mahnabstand, XML-Ablage und Self-Service (Issue #101).

**Geändert:**
- **App-Store-Beschreibung:** Eigener Abschnitt zu Mitgliederverwaltung und SEPA-Lastschrift,
  dazu zwei Screenshots (Zeitstrahl, Mitgliederliste).
- **E-Mail-Adressen kopieren:** Ein Knopf über der Mitgliederliste kopiert die
  Adressen der gezeigten Mitglieder (ohne Ausgetretene, jede einmal) für
  Sammelmails; im CSV-Import steht die Mandats-Bestätigung jetzt direkt über
  „Übernehmen“.
- **Turnus mit Namen:** Beitragsgruppe, Zuweisung und „Mein Beitrag“ nennen
  „monatlich“, „vierteljährlich“ oder „alle 2 Monate“ statt Monatszahlen; die
  erlaubten Turnusse einer Gruppe sind kleine Häkchen in einer Reihe.
- **Handbuch lesbar dargestellt:** Die Seite „Vollständiges Handbuch öffnen" in der Hilfe zeigt
  Tabellen, nummerierte Listen, Code-Stellen und ein klickbares
  Inhaltsverzeichnis, statt rohe Markdown-Zeilen auszugeben. Neu ist der
  Überblick „Der Ablauf im Überblick" (13.0) am Anfang des Beitragskapitels.
- **Altes Beitrags- und SEPA-Modul abgelöst:** Mandate und Beiträge des
  bisherigen flachen Moduls werden beim Update übernommen (Issue #107): jedes
  Mandat mit alter Referenz und altem Unterschriftsdatum, jeder Beitrag als
  Zuweisung in einer Gruppe „Beitrag … im Monat (übernommen)". Ein Betrag, der
  sich nicht in gleiche Monatsbeträge teilen lässt (etwa 100,00 € jährlich),
  wird nicht übernommen: der alte Betrag steht in der Notiz der Mitgliederakte,
  eine Aufgabe weist darauf hin. Übernommene Zeilen verlassen die alten
  Tabellen; die alten Sammeleinzüge haben im neuen Modell keine Entsprechung und
  bleiben unverändert in der Datenbank.
- **Forderungen in der Offene-Posten-Sicht nur lesbar:** Beitrags- und
  Gebührenforderungen lassen sich unter Buchungen → Offene Posten nicht mehr
  bezahlen, stornieren, wieder öffnen oder löschen; „Im Einzug bearbeiten"
  springt in den Reiter „Einzug". Freie Posten ohne Mitglied verhalten sich
  wie bisher (Issue #121).
- **Fristen vor dem Einzug an einem Ort:** Vorwarnfenster, Vorabinfo-Vorlauf und
  Freigabe-Vorlauf stehen zusammen in den Nextcloud-Einstellungen (Beiträge &
  SEPA); eine Beispielzeile rechnet sie auf einen Einzugstermin um. Der
  Terminplan im Einzug zeigt sie nur noch an.
- **Beitrag ändern für den Vorstand:** Betrag und Turnus einer Zuweisung
  lassen sich jetzt in der Verwaltung ändern (beliebig über der Untergrenze), die
  Beitragsgruppe lässt sich wechseln, beides mit Vorschau „Wirkt ab …“ und direkt
  im ⋯-Menü der Mitgliederzeile; vorher konnte nur das Mitglied selbst ändern.
  Auch eine erst künftig beginnende Zuweisung lässt sich ändern oder zurücknehmen,
  die Zuweisungstabelle zeigt den Status. Das Mitglied bekommt die Änderung per
  E-Mail bestätigt (in der Sprache seines Kontos); die Meldung sagt, ob sie rausging.
- **Beitragsfrei und Pausen:** Ein Monatsbeitrag von 0 € ist möglich (Untergrenze
  der Gruppe 0): Es entstehen keine Forderungen, nichts wird eingezogen, kein
  Mandat nötig; die Mitgliederliste zeigt „beitragsfrei“. Eine Gruppe „Ruhend“
  taugt als Pause oder Passivmitgliedschaft. Auch der CSV-Import kennt Betrag 0:
  ohne IBAN, Startdatum und Frequenz; die Vorschau prüft Untergrenze und Turnus
  der Gruppe vorab.
- **Land als Auswahl:** In der Akte, im Aufnahme-Dialog und in „Mein Beitrag“ wird
  das Land aus allen Ländern der Welt gewählt (in Ihrer Sprache benannt), neue
  Mitglieder beginnen in Ihrem Land. Die Dialoge zur Bankverbindung und zum
  Mandat nutzen die Standardkomponenten von Nextcloud.
- **Offene Posten mit Zählern:** Die Filter nennen ihre Anzahl, ein neuer Filter
  „Überfällig" zeigt genau die Posten, die der rote Badge am Reiter zählt; die
  Tabelle schneidet Fälligkeit und Aktionen nicht mehr ab.
- **Löschsperre für Mitglieder:** Ein Mitglied lässt sich nur löschen, solange
  nichts an ihm hängt – kein Mandat (auch kein Entwurf oder beendetes), keine
  Zuweisung, keine Forderung. Sonst nennt die Akte den Grund; für
  Datenschutzfälle gibt es die Anonymisierung (Issue #65, #68).
- **Rollen-Härtung:** Jede Schnittstelle des Beitragsmoduls verlangt
  ausdrücklich eine Rolle. Vorwarnfenster und Vorabinfo-Vorlauf ändern nur
  Verwalter, Zuweisungen sind erst ab Buchhalter lesbar, eine alte IBAN sehen
  Revisoren nur maskiert; ein Tippfehler im Rollennamen sperrt zu, statt zu
  öffnen (Issue #119).
- **Zurücksetzen räumt den Einzug mit:** „Alle Daten löschen" entfernt jetzt auch
  Lastschrift-Läufe, Einzugsposten, Rücklastschriften und Mahnstufen, die sonst
  auf Gelöschtes zeigten; Mitglieder, Mandate, Beitragsgruppen und Zuweisungen
  bleiben (Issue #123).
- **GiroCode-Bibliothek im Paket:** Die App bringt `chillerlan/php-qrcode`
  (Version 5, PHP 8.1 genügt) im Verzeichnis `vendor/` mit; für den
  GiroCode-Anhang sollte PHP die Erweiterung gd haben (Issue #73, #120).

## [0.34.6] – 2026-10-09

**Geändert:**
- **Vorzeichen und Farbe bei Beträgen sind jetzt eine Einstellung:** Die
  Tabellen in Übersicht, „Alle Buchungen" und „Zuzuordnen" zeigen den Betrag
  ab Werk wieder neutral wie vor 0.34.5; Vorzeichen und Farbe lassen sich in
  den Nextcloud-Einstellungen unter „Darstellung" einschalten. Die
  Buchungskarten am Handy bleiben unverändert.

## [0.34.5] – 2026-10-09

**Neu:**
- **Einnahme oder Ausgabe auf einen Blick:** Beträge in Übersicht, „Alle
  Buchungen" und „Zuzuordnen" tragen jetzt Vorzeichen und Farbe – Einnahmen
  grün, Ausgaben rot, Umbuchungen neutral.
- **Kontofilter nach Kategorie:** Im Journal lassen sich „Einnahmen", „Ausgaben"
  und die anderen Kategorien direkt im Kontofilter wählen.

**Geändert:**
- **Kassenbericht blendet Sphären ohne Bewegung aus:** Die Sphärenübersicht
  zeigt nur noch Sphären mit Einnahmen oder Ausgaben.

**Behoben:**
- **Kontofilter übersah Splitbuchungen:** Jetzt zählt jede Buchungszeile, nicht
  nur die erste Soll- und Haben-Zeile.
- **Gruppen-Überschriften in Kontofeldern waren anklickbar:** Die
  Kategorie-Überschriften in allen Kontoauswahlfeldern sind jetzt gesperrt.
- **„&" im Kontonamen stand im Finanzplan als `&amp;`:** Übersetzte Texte mit
  Platzhaltern werden nicht mehr doppelt kodiert.

## [0.34.4] – 2026-09-29

**Behoben:**
- **Kontoauszugs-Import legte bereits gebuchte Umsätze doppelt an:** Überschnitt
  sich ein Bank-Export mit Buchungen aus dem xbuc-Import, erkannte der
  Dublettenabgleich zwei Fälle nicht und übernahm den Umsatz ein zweites Mal
  nach „Zuzuordnen" (Issue #112). Betroffen waren Buchungstexte mit kodierten
  Umlauten („M&amp;#252;ller" statt „Müller") und bankinterne Umsätze ohne
  Zahlungsbeteiligten wie der Kontoabschluss. Beide werden jetzt als
  vorhandene Buchung erkannt; bereits importierte Umsätze sind nicht betroffen.
- **Tab-Wechsel direkt nach dem Öffnen der App ging verloren:** Wer während des
  ersten Ladens schon einen anderen Tab anklickte, landete wieder auf dem Tab
  der Start-Adresse.
- **Betragsfeld sprang auf einen veralteten Wert zurück:** Nach schnellem
  Fokussieren, Tippen und Verlassen stellte eine ungültige Eingabe den
  vorletzten statt den letzten gültigen Betrag wieder her.

## [0.34.3] – 2026-09-15

**Behoben:**
- **„Erste Schritte" vergaß Buchungen aus anderen Geschäftsjahren:** Wechselte
  man auf ein Geschäftsjahr ohne Buchungen, standen „Erste Buchung erfassen"
  und „Geldkonto mit Anfangsbestand eintragen" wieder als offen da, obwohl in
  einem anderen Zeitraum längst gebucht war (Issue #60). Die Karte zählt jetzt
  alle Zeiträume – sie beschreibt den Stand des Vereins, nicht den des
  gewählten Jahres.

## [0.34.2] – 2026-09-14

**Behoben:**
- **Kategorie eines Kontos ließ sich nicht leeren:** Löschte man im
  Konto-Dialog den Text im Feld „Kategorie", blieb die bisherige Kategorie
  stehen; nur ein Leerzeichen im Feld wirkte (Issue #59). Ein geleertes Feld
  löscht die Kategorie jetzt wie erwartet.

## [0.34.1] – 2026-09-13

**Behoben:**
- **Doppelte Konten in der Autocomplete:** Häufig verwendete Konten wurden
  zusätzlich in ihrer Kategorie-Gruppe gelistet und erschienen bei der Suche
  mehrfach hintereinander. Jetzt nur noch einmal.
- **Suchfeld im Popup „Beleg aus Ordner wählen" reagierte manchmal nicht:**
  Bei schnellem Klick blieb der Fokus auf der Modal-Maske hängen, Klicks und
  Tastatur liefen ins Leere. Behoben – ebenso in den Dialogen für Konto,
  Bankkonto und Mitglied.
- **Icon im Button „Aus Ordner wählen" verrutschte:** Der Button war für
  Icon und Text zu schmal.
- **Erste-Schritte-Karte blitzte beim Laden kurz auf:** Sie erschien kurz,
  auch wenn schon alles erledigt war.
- **Zeitraum-Auswahl blieb nach einem Ladefehler leer:** Schlug die Anfrage
  einmal fehl, blieb sie leer – ohne Fehlermeldung, ohne Nachladen. Jetzt
  bis zu drei Versuche, danach eine Fehlermeldung.

## [0.34.0] – 2026-09-12

**Neu:**
- **Wächter-Ordner für Belege.** Neben der app-internen Ablage und dem von
  der App verwalteten Nutzerordner gibt es eine dritte Art der Belegablage
  (Zahnrad → *Belege* → „Art der Ablage"): ein Ordner in der Dateien-App,
  dessen Dateien samt aller Unterordner beim Buchen zur Auswahl stehen
  („Aus Ordner wählen", mit Suche und Vorschau). Die Dateien bleiben, wo sie
  sind – Umbenennen und Umsortieren innerhalb des Wächter-Ordners brechen
  die Verknüpfung nicht, die App merkt sich die Nextcloud-Datei-ID. Aus der App
  hochgeladene oder fotografierte Belege landen unter `<Ordner>/<Jahr>/` und
  dürfen danach beliebig umsortiert werden. Der Ordner muss vorher in der
  Dateien-App angelegt sein und darf sich nicht mit dem Wachordner für
  Kontoauszüge überschneiden. Gewählt wird er per Klick im Ordnerbaum des
  Nutzer-Homes („Ordner wählen…" neben dem Pfadfeld) – ein Tippfehler im
  Pfad ist damit ausgeschlossen. Denselben Baum gibt es jetzt auch für den
  Wachordner der Kontoauszüge.
- **Die Übersicht meldet Dokumente ohne Buchung.** Liegt im Wächter-Ordner
  eine Datei, die noch an keiner Buchung hängt, zeigt die Übersicht „x
  Dokumente noch keiner Buchung zugewiesen" – etwa eine Rechnung, die noch zu
  überweisen ist. „Ansehen" öffnet den Eingangskorb mit „Buchung anlegen" je
  Datei. Eine zweite Kachel warnt vor Belegen, deren Datei in der
  Dateien-App gelöscht oder aus dem Wächter-Ordner hinausgeschoben wurde;
  der Prüf-ZIP listet solche Belege weiterhin in `fehlende_dateien.txt` auf.
- **Im Wächter-Ordner löscht die App nie eine Datei.** „Beleg löschen" heißt
  dort „Verknüpfung lösen" – auch beim Löschen der Buchung und bei „Alle
  Daten löschen" bleiben die Dateien stehen. Dieselbe Datei darf an mehreren
  Buchungen hängen, etwa bei einer aufgeteilten Sammelrechnung.
- **Beim Einschalten** bekommen Belege, die die App bisher unter
  `<Ordner>/<BuchungsID>/` abgelegt hat, ihre Datei-ID nachgetragen – der
  bisherige Belegordner kann so direkt zum Wächter-Ordner werden. Wird ein
  anderer Ordner gewählt, gelten die alten Belege als fehlend, bis sie dort
  hineingeschoben sind.

**Geändert:**
- Der Nextcloud-Viewer öffnet einen Beleg nur noch, wenn die Datei im Home
  des angemeldeten Nutzers liegt; alle anderen bekommen die Ansicht der App.
  Bisher lief der Viewer für jeden ins Leere, dem der Ablageordner nicht
  gehörte.
- Beim Öffnen eines Belegs legt die App keine Ordner mehr an, und Belege aus
  der app-internen Ablage bleiben nach einem Wechsel der Ablage lesbar.

## [0.33.0] – 2026-09-10

**Neu:**
- **Das Geschäftsjahr muss nicht mehr dem Kalenderjahr entsprechen.** Unter
  Zahnrad → *Geschäftsjahr* lässt sich wählen, wann es beginnt: als Vorlage
  stehen das Kalenderjahr, Oktober–September, das Schuljahr August–Juli und
  halbjährliche Zeiträume (Semester) bereit, dazu eine eigene Regel mit
  beliebigem Starttag und einer Periodenlänge von 1 bis 12 Monaten (Teiler von 12). Vereine mit
  abweichendem Geschäftsjahr mussten ihre Zahlen bisher außerhalb der App
  zusammenrechnen (Issue #8).
- **Aus dem „Jahr" in der Kopfzeile ist ein „Zeitraum" geworden.** Jeder Zeitraum
  hat eine frei änderbare Bezeichnung – vorgeschlagen wird „2026" beim
  Kalenderjahr, „2025/26" bei einem abweichenden und „2025/26-1" beim
  Wintersemester. Buchungsnummern, Berichte, Finanzplan, Belege-ZIP und die
  Festschreibung beziehen sich auf den Zeitraum, nicht mehr auf eine Jahreszahl.
- **Zeiträume lassen sich einzeln pflegen.** Die Grenze zwischen zwei offenen
  Zeiträumen ist verschiebbar – der Weg zu einem Rumpfgeschäftsjahr beim
  Umstieg. Ein leerer Zeitraum am Anfang oder Ende der Kette lässt sich
  entfernen, der nächste per Knopfdruck anlegen.
- **Die Umstellung zeigt vorher, was sie tut.** Bevor eine geänderte Regel
  greift, nennt eine Vorschau die künftigen Zeiträume, die Zahl der Buchungen,
  die den Zeitraum wechseln, und die Planwerte, die dabei verlorengingen – denn
  verschmelzen zwei Zeiträume, kann ein Konto nur einen der beiden Planwerte
  behalten. Festgeschriebene Zeiträume blockieren die Umstellung: was die
  Mitgliederversammlung entlastet hat, verschiebt sich nicht nachträglich.
- **Der Kassenbericht nennt die echten Stichtage.** Die Vermögensübersicht
  überschrieb ihre Spalten fest mit „Bestand 01.01." und „Bestand 31.12."; jetzt
  steht dort der erste und letzte Tag des gewählten Geschäftsjahres.
- **Das Monatsdiagramm auf der Übersicht folgt dem Geschäftsjahr.** Es lief
  immer von Januar bis Dezember; bei Oktober–September beginnt es jetzt im
  Oktober, bei einem Semester zeigt es sechs Monate.

**Geändert:**
- Der Einstellungsabschnitt *Jahresabschluss* heißt jetzt *Geschäftsjahr* und
  enthält neben der Festschreibung auch die Regel und die Liste der Zeiträume.
- Der xbuc-Import erkennt das Geschäftsjahr einer Datei jetzt über deren
  Datumsbereich statt über das Kalenderjahr. Eine Datei für ein abweichendes
  Geschäftsjahr ließ sich vorher gar nicht zuordnen. Buchungen außerhalb werden
  auf den ersten bzw. letzten Tag des Zeitraums datiert, nicht mehr auf den
  01.01./31.12.
- Bestehende Installationen ändern sich nicht: die Migration legt für jedes
  bisherige Kalenderjahr einen Zeitraum vom 01.01. bis 31.12. mit der Jahreszahl
  als Bezeichnung an. Buchungsnummern und Abschlüsse bleiben unangetastet. Wer
  nichts umstellt, merkt nichts.

**Behoben:**
- Wer den Buchungsdialog öffnete, bevor die Kontenliste geladen war, bekam ein
  leeres Geldkonto – und beim Buchen nur die Meldung, dass es ein Pflichtfeld
  sei. Die Vorbelegung wird jetzt nachgetragen, sobald die Konten da sind.
- Wer den Zeitraum direkt nach dem Laden wechselte, sah gelegentlich Journal
  und Auswertung des vorigen Zeitraums: von mehreren gleichzeitigen Abfragen
  gewann die zuletzt eingetroffene, nicht die zuletzt gestellte. Eine
  Auswahl, die vor dem Laden der Zeiträume fiel, blieb außerdem nicht stehen.

## [0.32.0] – 2026-09-07

**Neu:**
- **Buchungen lassen sich direkt im Kontoauszug bearbeiten.** Wer im Reiter
  *Konten* beim Durchsehen eines Kontos einen Fehler entdeckt, korrigiert ihn
  an Ort und Stelle: der Stift am Zeilenende öffnet denselben Buchungsdialog
  wie im Reiter *Buchungen* – für Buchungstext, beide Konten und die
  Umwandlung in eine Splittbuchung. Bisher musste man sich die Buchungsnummer
  notieren, die Ansicht wechseln und dort danach suchen (Issue #39).
- **Belege sind im Kontoauszug einsehbar.** Hängt ein Beleg an der Buchung,
  zeigt die Zeile die Büroklammer – ein Klick öffnet ihn. Das gilt auch für
  die Kassenprüfung, die sonst nichts ändern darf.
- **Aufgeräumte Zeile:** *Umbuchen* und *Löschen* liegen jetzt im Menü hinter
  den drei Punkten, genau wie im Reiter *Buchungen*. Sonst wäre die Zeile auf
  schmalen Fenstern zweizeilig geworden.

**Behoben:**
- **Der Kontoauszug aktualisiert sich nach dem Bearbeiten einer Buchung.**
  Beschreibung, Gegenkonto und laufender Saldo standen dort bis zum nächsten
  Kontowechsel veraltet da, wenn die Buchung anderswo geändert wurde.

## [0.31.2] – 2026-09-07

**Behoben:**
- **In Firefox ist die Jahreszahl in Datumsfeldern wieder vollständig zu
  sehen.** Firefox zeichnet seit Version 109 einen Kalenderknopf innerhalb des
  Eingabefeldes, rechnet ihn aber nicht gegen die Breite auf, die Nextcloud
  allen Eingabefeldern vorgibt – er legte sich dadurch über die letzten Stellen
  des Jahres, aus „09.07.2026" wurde sichtbar „09.07.202" (Issue #43). Alle
  Datumsfelder der App sind jetzt breit genug: Buchungsdatum, nächste und erste
  Fälligkeit, Mandatsdatum, Eröffnungssaldo, offene Posten, SEPA-Fälligkeit und
  der Zeitraum des Kurzberichts.
- **Auf dem Handy sind die Schaltflächen in Dialogen wieder daumengroß.** Die
  Mindesthöhe von 44px für Tippziele galt bisher nur außerhalb von Dialogen –
  Nextcloud hängt Dialoginhalte an eine andere Stelle der Seite, wodurch die
  Regel dort ins Leere lief. Im Buchungsdialog waren *Abbrechen* und *Buchen*
  nur 34px hoch und die Umschalter *Einnahme*/*Ausgabe* 40px; das gilt jetzt in
  allen Dialogen. Der runde Hilfe-Knopf neben den Sphären ist außerdem wieder
  wirklich rund – er war zu einem Oval verzogen, am Handy wie am Schreibtisch –
  und wächst unter dem Finger auf volle Tippzielgröße mit.
- **Der ZIP-Export der Belege enthält wieder alle Belege.** Steht die
  Belegablage auf *App-intern*, kam das Archiv leer heraus und führte in
  `fehlende_dateien.txt` sämtliche Belege als nicht gefunden auf – obwohl sie
  sich einzeln einwandfrei öffnen und herunterladen ließen (Issue #40). Die
  Dateien waren nie weg: die App las sie beim Archivieren mit einem Verfahren,
  das es nur für die Ablage im Nextcloud-Dateibaum gibt, nicht aber für die
  app-interne. Betroffen war ausschließlich der ZIP-Export, und nur bei
  app-interner Ablage. Außerdem nennt `fehlende_dateien.txt` jetzt zu jedem
  Eintrag den Grund, statt jeden Fehler als „nicht gefunden“ auszuweisen.

## [0.31.1] – 2026-09-06

**Behoben:**
- **Auf schmalen Bildschirmen sind die Unterreiter der Berichte wieder
  vollständig erreichbar.** Die Leiste mit *Auswertung*, *Auswertungsgruppen*,
  *Sphären*, *Rücklagen*, *Finanzplan* und *Protokoll* lief aus dem Bild und
  ließ sich nicht wischen – hinter *Sphären* war Schluss, und auch der Knopf
  *Weitere Exporte* war nicht mehr zu erreichen (Issue #38). Die Leiste lässt
  sich jetzt seitlich wischen und zeigt an den Rändern an, dass es dort
  weitergeht; springt man aus der Hilfe oder der unteren Leiste direkt auf
  einen hinteren Reiter, rückt dieser von selbst ins Bild. Das gilt genauso
  für die Unterreiter unter *Buchungen* und *Beiträge* und – bei geöffneter
  Nextcloud-Seitenleiste oder längeren Beschriftungen – auch am Desktop.
- **Betragsfelder zeigen den Betrag jetzt so, wie er daneben steht:
  „20.000,00 €" statt „20000".** Im Finanzplan stand die Spalte *Plan (Soll)*
  als nackte Zahl neben den formatierten Spalten *Ist* und *Differenz* – bei
  vier- und fünfstelligen Planwerten war schwer zu sehen, ob da 5.000 oder
  50.000 steht (Issue #34). Das gilt genauso für alle anderen Betragsfelder:
  Buchungsbetrag und Aufteilung, Eröffnungssaldo, offene Posten,
  Mitgliedsbeiträge und den Standard-Beitrag. Zum Bearbeiten zeigt das Feld
  weiterhin den nackten Wert, damit man nicht gegen eine mitlaufende
  Formatierung antippt; eingeben lässt sich beides – „20000", „20.000,00" oder
  „20000.5". Was sich nicht lesen lässt, setzt den alten Wert zurück, statt
  ihn stillschweigend auf 0 zu setzen.
- **Kassenbericht und Kurzbericht sind auf dem Handy in das Menü *Weitere
  Exporte* gewandert.** Als eigene Schaltflächen passten sie dort nicht mehr
  in die Zeile und schoben das Menü aus dem Bild. Das Datumsfeld des
  Kurzberichts steht jetzt mit im Menü; am Desktop bleibt alles wie bisher.

## [0.31.0] – 2026-09-04

**Neu:**
- **Die Kopfzeile zeigt jetzt den Geldbestand aller Geldkonten, nicht mehr
  nur den des ersten.** Rechts oben stand bisher ausschließlich das erste
  Geldkonto nach Kontonummer – wer Kasse (1000) und Bankkonto (1200) führt,
  sah dort also ausgerechnet die Barkasse, während das Bankkonto unsichtbar
  blieb (Issue #31). Die Zahl heißt jetzt *Geldbestand* und summiert alle
  Geldkonten; der Tooltip schlüsselt sie nach Konten auf und nennt die noch
  nicht zugeordneten Umsätze. Führt der Verein nur ein Geldkonto, steht dort
  weiterhin dessen Name – für diese Vereine ändert sich nichts.
- **Einzelne Geldkonten lassen sich aus dieser Zahl herausnehmen.** Im
  Konto-Dialog gibt es bei Geldkonten das neue Kennzeichen *Zählt in den
  Geldbestand oben in der Kopfzeile* (Vorgabe: an). Damit bleibt z. B. ein
  Festgeldkonto aus der Alltagszahl heraus, ohne dass es aus der Buchhaltung
  verschwindet: **Kassenbericht, Vermögensübersicht und Saldenliste rechnen
  unverändert mit allen Geldkonten.** Das Kennzeichen ist reine Anzeige und
  wird deshalb auch nicht von der Festschreibung eines Geschäftsjahres
  gesperrt.
- **Die Geldkonten-Tabelle in Dashboard und Auswertung hat eine
  Summenzeile** – sobald der Verein mehr als ein Geldkonto führt; bei einem
  einzigen wiederholte sie nur die Zeile darüber. Ist mindestens ein Konto
  vom Geldbestand abgewählt, steht darunter zusätzlich *davon Geldbestand
  (Kopfzeile)*, und die betroffenen Konten sind in der Liste als solche
  gekennzeichnet – so bleibt nachvollziehbar, wie die Zahl oben zustande
  kommt.

**Geändert:**
- **Ein Konto mit Unterkonten anzuklicken klappt sie jetzt mit auf.** Bisher
  ging das nur über den kleinen Pfeil davor, was leicht zu übersehen war.
  Zugeklappt wird weiterhin über den Pfeil – ein zweiter Klick auf die Zeile
  klappt bewusst nicht wieder zu, sonst ließe sich ein Sammelkonto nicht
  auswählen, ohne es zuzuklappen.
- **Der Buchungstext wächst jetzt mit seinem Inhalt.** Längere Texte brechen
  um und werden vollständig angezeigt, statt seitlich aus dem Feld zu laufen –
  beim Anlegen wie beim Bearbeiten einer Buchung. Der Text bleibt dabei
  einzeilig gespeichert, an Journal, Export und Schnittstelle ändert sich
  nichts.
- **Dialoge haben etwas mehr Luft zum Rand.** Inhalt und Schaltflächen klebten
  bisher recht dicht an der Kante.

**Behoben:**
- **Die Diagramme ignorierten das dunkle Design.** Achsenbeschriftungen und
  Gitterlinien waren dauerhaft schwarz und lagen im dunklen Design fast
  unsichtbar auf dunklem Grund – in der Übersicht wie in den Berichten.
  Ursache war eine Abfrage auf die Klasse `theme--dark`, die Nextcloud
  nirgends setzt; die Bedingung war damit immer unwahr. Die Diagramme lesen
  ihre Farben jetzt direkt aus Nextclouds Design-Variablen und folgen so jedem
  Design – hell, dunkel, hoher Kontrast und über die Theming-App gesetzte
  Vereinsfarben. Wird das Design bei geöffneter App umgestellt, zeichnen sie
  sich neu.
- **Erfolgs- und Fehlermeldungen (Toasts) erschienen unten links.** Nextcloud
  selbst zeigt seine Meldungen weiterhin oben rechts, sodass auf einem
  Bildschirm zwei Sorten in zwei Ecken standen. `@nextcloud/dialogs` 7.5.0 hat
  die Meldungen nach unten links verschoben und die Positionsoption ersatzlos
  entfernt; die App rückt sie jetzt selbst wieder an ihren gewohnten Platz.
- **Der aktive Knopf trug einen weißen Rand.** Sichtbar am Umschalter
  *Einnahme/Ausgabe* im Buchungsdialog, außerdem an aktiven Filter-Chips, am
  Unterstrich der aktiven Unterreiter und an der Seitenwahl beim Umbuchen.
  Nextcloud beansprucht `button.active` für seinen eigenen Gedrückt-Zustand
  und überschrieb dabei die Rahmenfarbe der App.
- **Der Fokusrahmen war im Buchungsdialog angeschnitten.** Wer sich mit der
  Tabulatortaste durch den Dialog bewegte, sah den Rahmen um *Einnahme* und
  *Ausgabe* nur als Splitter – der Umschalter schnitt ihn ab.
- **Der Buchungsdialog ließ sich waagerecht verschieben.** Das versteckte
  Feld zur Belegauswahl beanspruchte seine volle Eigenbreite und schob den
  Dialog über seinen Rand hinaus, was einen Rollbalken erzeugte.
- **Im Kontenbaum brachen Konten mit Unterkonten aus der Liste aus.** Sie
  standen fett und deutlich höher da als ihre Geschwister, und ihre Spalten
  saßen ein paar Pixel weiter rechts. Ursache war der Aufklapp-Pfeil: bei
  Elternkonten ist er ein Knopf, und Nextcloud gibt jedem Knopf eine
  Mindesthöhe von 34px und einen Außenabstand mit – die Zeile wuchs dadurch
  auf 46px, während Blattzeilen 29px hoch blieben. Alle Zeilen sind jetzt
  gleich hoch und gleich gesetzt; dass ein Konto Unterkonten hat, zeigt der
  Pfeil. Der blasse Platzhalterpunkt vor Konten ohne Unterkonten ist dabei
  entfallen – er sah aus wie ein Aufzählungszeichen; die Spalte hält der
  Platzhalter weiterhin frei.
- **Im Dialog „Was ist neu?" klebte der Text am Rand.** Er nutzt jetzt
  denselben Innenabstand wie alle anderen Dialoge.

## [0.30.0] – 2026-08-31

**Neu:**
- **Belege lassen sich jetzt auch am Desktop schon beim Anlegen anhängen.**
  Der Dialog *Neue Buchung* zeigt am Desktop denselben Bereich *Belege* wie
  der Bearbeiten-Dialog: ausgewählte Dateien stehen dort in einer Liste (mit
  Entfernen-Knopf) und werden hochgeladen, sobald die Buchung gespeichert
  ist. Bisher gab es das nur in der mobilen Ansicht (Fenster bis 640 px) – am
  Desktop musste man die Buchung erst speichern und dann noch einmal öffnen
  (Issue #29).
  Dateityp und Größe prüft die App dabei **schon bei der Auswahl**: Was der
  Server nicht annimmt (alles außer PDF, JPG, PNG, GIF, WebP; höchstens 20 MB),
  wird sofort mit Namen gemeldet, statt erst nach dem Speichern der Buchung.
  Scheitert ein Upload trotzdem – etwa weil die Verbindung abbricht –, bleiben
  die betroffenen Dateien im Dialog stehen und lassen sich über *Erneut
  hochladen* an die inzwischen angelegte Buchung schicken; die übrigen Belege
  hängen dann schon dran. Während gespeichert und hochgeladen wird, ist der
  Knopf gesperrt, damit aus einem zweiten Klick keine zweite Buchung wird.

**Behoben:**
- **Der Knopf *Anhängen* war nur mit der Maus erreichbar.** Das Dateifeld
  dahinter war per `hidden` ausgeblendet und fiel damit aus der
  Tab-Reihenfolge – wer die App mit der Tastatur bedient, kam an die
  Belegablage nicht heran. Das Feld ist jetzt fokussierbar und zeigt den
  Fokus am Knopf, mobil ebenso wie am Desktop.

## [0.29.1] – 2026-08-30

**Behoben:**
- **Erfolgs- und Fehlermeldungen (Toasts) erschienen als nackter Text oben
  links.** Seit 0.29.0 klebten Bestätigungen wie „Einstellungen gespeichert."
  unformatiert über der Kopfleiste, statt als Kasten unten links zu
  erscheinen. Ursache war die Aktualisierung von `@nextcloud/dialogs` auf
  7.5.0: Die Toasts der Bibliothek tragen seither gehashte CSS-Klassen, deren
  Gestaltung allein ihr mitgeliefertes Stylesheet kennt – bis 7.4.1 hatte
  Nextclouds Server-CSS die damals globalen Toastify-Klassen unbemerkt
  mitgestylt, sodass der fehlende Stylesheet-Import der App nie auffiel.
  Beide Skript-Einstiege laden das Stylesheet jetzt selbst; ein statischer
  Test und ein geschärfter E2E-Test wachen darüber (der bisherige prüfte
  nur, dass der Meldungstext erscheint, nicht dass er gestaltet ist).

## [0.29.0] – 2026-08-30

**Geändert:**
- **Aus „Kostenstelle" wird „Auswertungsgruppe".** Der Bericht, der Knopf
  *Auswertungsgruppen verwalten*, das Feld im Konto-Dialog, alle Meldungen,
  die Hilfe und das Handbuch heißen jetzt so; englisch *reporting group*.
  Anlass war die Rückfrage eines Buchhalters (Issue #7): Eine Kostenstelle ist
  in der Kosten- und Leistungsrechnung eine **zweite Dimension je
  Buchungszeile** – ein Betrag wird darauf verteilt, unabhängig davon, auf
  welches Konto gebucht wird. Diese App macht etwas anderes: Sie fasst
  **Konten** zu Gruppen zusammen, und ein Konto gehört zu höchstens einer
  Gruppe. Der alte Name versprach damit eine Funktion, die es nicht gibt –
  und ein Ergebnis je Kostenstelle gibt es fachlich ohnehin nicht, weil eine
  Kostenstelle nur Kosten trägt, keine Einnahmen.
  **An der Funktion selbst ändert sich nichts**: dieselben drei Gruppierungen,
  dieselben Zuordnungen, dieselben Zahlen. Angelegte Gruppen, ihre Kürzel und
  Namen bleiben unverändert erhalten, eine Umstellung ist nicht nötig. Wer
  einen Betrag auf zwei Gruppen aufteilen möchte, legt dafür weiterhin zwei
  Konten an (gern als Unterkonten eines gemeinsamen Kontos) und teilt die
  Buchung über *Aufteilen…* darauf auf; Handbuch-Kapitel 5.4 erklärt das jetzt
  ausdrücklich.
  Intern bleibt alles beim Alten – Tabelle `vbh_costcenters`, Spalte
  `cost_center_id`, Einstellung `cost_center_mode` und die Route
  `/api/costcenters` sind unverändert, es gibt keine Migration. Ältere
  Einträge im Änderungsprotokoll tragen weiterhin den alten Wortlaut.

**Behoben:**
- **Ein gelöschtes einziehendes Konto blockierte die gesamte
  Einstellungsseite.** Wurde unter „Beiträge & SEPA" ein einziehendes Konto
  gewählt und danach über „Alle Daten löschen" (oder einen Import mit
  Zurücksetzen) der Bestand geleert, zeigte die Einstellung auf ein Konto, das
  es nicht mehr gab. Ab da scheiterte **jedes** Speichern auf der
  Einstellungsseite mit „Das gewählte einziehende Konto wurde nicht gefunden."
  – auch das des Vereinsnamens oder der Belegablage, weil die Seite immer den
  vollständigen Feldsatz sendet. Das Zurücksetzen und das Löschen eines
  einzelnen Kontos räumen die Einstellung jetzt mit ab; geprüft wird sie
  außerdem nur noch, wenn sie tatsächlich geändert wird, damit ein
  nachträglich ungültig gewordenes Konto (etwa nach dem Entfernen seiner IBAN)
  nicht die übrigen Abschnitte lahmlegt.

- **Ein gelöschter Nextcloud-Nutzer blockierte die gesamte
  Einstellungsseite.** War unter „Belege" (Belegablage) oder „Bankdaten"
  (überwachter Ordner) ein Nextcloud-Nutzer eingetragen und wurde dieser Nutzer
  danach in Nextcloud gelöscht, scheiterte **jedes** Speichern auf der
  Einstellungsseite mit „Der angegebene Nextcloud-Nutzer für die … existiert
  nicht." – auch das des Vereinsnamens, weil die Seite immer den vollständigen
  Feldsatz sendet. Das Löschen eines Nextcloud-Nutzers räumt die beiden
  Einstellungen jetzt mit ab: die Belegablage fällt auf die app-interne Ablage
  zurück, der überwachte Ordner wird abgeschaltet. Geprüft wird der Nutzer
  außerdem nur noch, wenn er tatsächlich geändert wird – für die Löschungen,
  die die App nicht mitbekommt (fremdes Nutzer-Backend, eingespielter
  Datenbank-Dump, Löschung bei abgeschalteter App).

- **In den Einstellungen ließ sich kein Nextcloud-Nutzer mehr auswählen.**
  Betroffen waren „Belege" (Belegablage) und „Bankdaten" (überwachter Ordner):
  beide Auswahlfelder boten nur noch „— intern (AppData) —" bzw. „— aus —" an,
  die Liste der Nextcloud-Nutzer blieb leer. Beim Umzug der Einstellungen in
  die Nextcloud-Einstellungen (0.25.0) verlor die Seite die Anbindung an die
  Nutzerliste – sie wurde zwar weiterhin geladen, aber nicht mehr an die
  beiden Abschnitte durchgereicht. Belege konnten dadurch nicht mehr im Ordner
  eines Nutzers abgelegt und der Wachordner nicht mehr eingerichtet werden.

- **Unlesbare Beschriftungen und falsch eingefärbte Knöpfe.** Die App
  verwendete Nextclouds helle Status-Flächentöne als Schrift- und Akzentfarbe:
  „Ausgabe" im Buchungsdialog stand weiß auf Blassrosa, die Restanzeige beim
  Aufteilen war kaum lesbar, Randmarker und Warnstreifen verblassten zu
  Pastelltönen. Das dunkle Design hing außerdem an der
  Betriebssystem-Einstellung statt an der Wahl im Nextcloud-Profil – wer dort
  „Dunkles Design" wählte, während das System hell stand, bekam helle Farben
  auf dunklem Grund. Und mehrere Knöpfe der App (der
  Einnahme/Ausgabe-Umschalter, die Checklisten-Verweise, „Überspringen", die
  Vorschlags-Chips) wurden von Nextclouds allgemeiner Knopf-Regel blau
  eingefärbt. Ein automatisierter Kontrastdurchlauf über zwölf Ansichten in
  hellem und dunklem Design fand vorher neun Verstöße gegen WCAG AA, danach
  keinen; auch Nextclouds Kontrast-Designs werden jetzt korrekt übernommen.
  Zwei überflüssige Trennlinien im Kopfbereich sind nebenbei entfallen.

## [0.28.0] – 2026-08-24

**Behoben:**
- **Die Oberfläche blieb auf Deutsch, obwohl Nextcloud auf Englisch stand.**
  Die App lud ihr Übersetzungsbündel bisher direkt als Datei
  (`l10n/<sprache>.json`) aus dem App-Verzeichnis. Nextclouds mitgeliefertes
  `.htaccess` liefert von dort aber nur Dateien mit bestimmten Endungen aus –
  `.json` gehört nicht dazu, die Anfrage landet in `index.php` und kommt als
  404 zurück. Der Ladeversuch scheiterte deshalb in **jeder** normalen
  Installation still, und die App zeigte weiter die deutschen Quelltexte
  (übliche nginx-Konfigurationen verhalten sich genauso). Die Übersetzungen
  kommen jetzt über einen eigenen Endpunkt (`/api/l10n/<sprache>`), der von
  dieser Einschränkung nicht betroffen ist. Serverseitige Texte – Handbuch,
  Prüfleitfaden, Fehlermeldungen – waren nie betroffen.

- **Rückfrage beim Verbuchen eines SEPA-Einzugs zeigte einen roten Knopf
  „Löschen".** Betroffen waren die beiden Rückfragen „Einzug als ausgeführt
  verbuchen" und „Rückbuchung zurücknehmen": beide ließen die Beschriftung
  offen, und die Vorgabe des Rückfrage-Dialogs ist auf löschende Aktionen
  ausgelegt. Jetzt heißen die Knöpfe „Verbuchen" bzw. „Zurücknehmen" und sind
  nicht mehr rot. Die Vorgabe-Beschriftung ist außerdem übersetzbar – bisher
  stand dort auch in der englischen Oberfläche „Löschen".

- **Die Knöpfe in der Liste der Sammeleinzüge waren angeschnitten.** Die
  Aktionsspalte ist auf 160 Pixel festgelegt – eine Breite, die für drei
  Symbolknöpfe gedacht ist. Die vier Textknöpfe („Zeilen anzeigen“, „XML
  herunterladen“, „Als ausgeführt verbuchen“, „Verwerfen“) brachen dort
  untereinander um, der breiteste ragte aus der Spalte heraus, und die Tabelle
  wurde dadurch breiter als ihr Rahmen: rechts standen die Knöpfe halb
  außerhalb, links war die Spalte „Erzeugt“ angeschnitten. Ab 900 Pixel
  Fensterbreite stehen sie jetzt nebeneinander, darunter weiterhin
  untereinander – dann aber innerhalb der Spalte. Dasselbe galt für
  „Rückbuchung zurücknehmen“ in der aufgeklappten Einzugsliste.

- **„Die Buchhaltung wurde von einer anderen Person geändert“ – obwohl man
  selbst gebucht hatte.** Die App gleicht ihren Stand alle 20 Sekunden mit dem
  Server ab; eine dabei erkannte Änderung galt aber nur 15 Sekunden lang als
  eigene. Da der Abgleich seltener läuft als diese Frist – und während eines
  laufenden Imports zusätzlich aufgeschoben wird – meldete die App größere
  eigene Aktionen regelmäßig als fremde Änderung. Maßstab ist jetzt nicht mehr
  eine feste Frist, sondern der Zeitpunkt, zu dem der eigene Stand zuletzt
  nachweislich mit dem Server übereinstimmte: alles danach selbst Geschriebene
  erklärt die Abweichung. Echte Fremdänderungen werden weiterhin gemeldet.

- **Sphären-, Rücklagen- und Kostenstellennamen blieben auf Deutsch.** Sie
  kamen als feste Zeichenketten aus `ReportService` und liefen nie durch die
  Übersetzung – in der englischen Oberfläche stand deshalb „Ideeller Bereich"
  statt „Non-profit purpose". Betroffen waren die Sphärenübersicht, die
  Rücklagenübersicht und die eingebauten Kostenstellennamen.

- **22 fehlende englische Übersetzungen ergänzt.** Betroffen waren unter
  anderem der Hinweis zum Standard-Beitrag im Mitglieder-Import, die
  Beschriftungen der SEPA-Einzugskarten („Summe", „Fälligkeit", „erzeugt"),
  der „Was ist neu"-Dialog und die Ersteinrichtungs-Hinweise in der Hilfe –
  sie standen in der englischen Oberfläche auf Deutsch. Ein Abgleich der
  850 Textbausteine im Code gegen `l10n/en.json` zeigt jetzt keine Lücke
  mehr.

**Neu:**
- **Mitgliederlisten mit englischen Spaltenüberschriften einlesen.** Der
  CSV-Import erkennt jetzt neben den deutschen auch englische Spaltennamen
  (`Name`, `Email`, `IBAN`, `BIC`, `Mandate`, `Amount`, `Frequency`,
  `Start date` samt gängiger Varianten) sowie englische Frequenzangaben
  (`monthly`, `quarterly`, `semiannual`, `yearly`, `annually`). Das englische
  Handbuch hat diese Spaltennamen bereits beschrieben – jetzt funktionieren
  sie auch. Bestehende deutsche Listen bleiben unverändert lesbar.

## [0.27.2] – 2026-08-23

**Behoben:**
- **„Was ist neu"-Popup von Nextcloud zeigte „[object Object]" statt Text.**
  In 0.27.1 stand dafür noch eine `### Behoben`-Zwischenüberschrift im
  Changelog-Eintrag; Nextclouds Popup-Renderer (`marked` v18) kann
  Markdown-Überschriften nicht mehr korrekt verarbeiten (siehe Hinweis oben)
  und zeigt an deren Stelle „[object Object]", der Rest des Textes
  erscheint aber korrekt. Ab dieser Version verzichten Changelog-Einträge
  auf `###`-Überschriften.

## [0.27.1] – 2026-08-23

**Behoben:**
- **Kaputte „Was ist neu"-Meldung von Nextcloud selbst.** Nach dem Update auf
  0.27.0 zeigte Nextclouds eigenes (von unserer App unabhängiges) Popup zu
  App-Updates statt eines Textes „Neuigkeiten in {app} 0.27.0" gefolgt von
  „[object Object]". Ursache: `info.xml` trug den App-Namen seit 0.27.0 in
  zwei `<name>`-Elementen (Deutsch/Englisch) für einen lokalisierten
  App-Store-Titel – Nextclouds Update-Benachrichtigung liest den Namen aber
  an dieser Stelle ohne Sprachangabe aus und kann mit mehreren `<name>`-
  Elementen nicht umgehen (Nextcloud-Core-Bug). `<name>` ist deshalb wieder
  einsprachig; `<summary>`/`<description>` bleiben weiterhin zweisprachig.

## [0.27.0] – 2026-08-22

### Neu
- **README, Handbuch und Prüfleitfaden jetzt auch auf Englisch.** README.md,
  CHANGELOG.md (ab dieser Version) und HANDBUCH.md liegen zusätzlich als
  `*.en.md` vor, mit Sprach-Umschalter am Dateianfang. `info.xml` trägt
  `<name>`/`<summary>`/`<description>` jetzt in beiden Sprachen, sodass der
  App Store automatisch die passende zeigt. Das in der App ausgelieferte
  Handbuch (`/api/help/handbuch`) und der Prüfleitfaden für Kassenprüfer/innen
  (`/api/help/pruefleitfaden`) erkennen die Nextcloud-Spracheinstellung der
  Nutzerin oder des Nutzers und liefern Englisch statt Deutsch aus, sobald sie
  auf Englisch steht. Die Kapitel-Deep-Links aus der In-App-Hilfe (HelpModal)
  verlinken dafür jetzt auf sprachunabhängige Anker (`section-<Kapitel>`)
  statt auf die aus der (dann übersetzten) Überschrift abgeleiteten Slugs.

## [0.26.0] – 2026-08-22

### Neu
- **„Was ist neu"-Hinweis nach Updates.** Nach einem Update zeigt die App
  jeder Person einmalig einen kurzen, auf ihre Rolle zugeschnittenen Hinweis,
  was sich geändert hat – statt dass Neuerungen nur zufällig auffallen oder
  gar nicht bemerkt werden. Der zuletzt gesehene Stand wird pro
  Nextcloud-Konto serverseitig gemerkt (nicht nur im Browser), damit er auf
  allen Geräten derselben Person konsistent erscheint. Über Hilfe → „Was ist
  neu in Version …" lässt er sich jederzeit erneut aufrufen. Nicht jede
  Version bekommt einen Eintrag – reine Fehlerbehebungen bleiben unerwähnt.

## [0.25.0] – 2026-08-22

### Geändert
- **Einstellungen umgezogen in die Nextcloud-Einstellungen.** Das Zahnrad im
  App-Kopf und sein `NcModal` sind entfallen; die sieben Abschnitte (Verein,
  Belege, Bankdaten, Beiträge & SEPA, Berechtigungen, Jahresabschluss, Daten)
  stehen jetzt unter Einstellungen → Vereinsbuchhaltung – für
  Nextcloud-Administratoren unter „Verwaltung", für App-Verwalter ohne
  Nextcloud-Adminrechte unter „Persönlich". Erste-Schritte-Checkliste und
  Einrichtungsassistent verlinken direkt auf den passenden Abschnitt.
  `SettingsController::update()` schreibt seither nur noch die im Request
  enthaltenen Felder, damit die neue Einstellungsseite und der
  Kostenstellen-Modus (weiterhin in Berichte → Kostenstellen) sich beim
  Speichern nicht mehr gegenseitig überschreiben können.

## [0.24.3] – 2026-08-15

### Geändert
- **Beiträge → Mitglieder: Bearbeiten-Button zeigt jetzt das Stift-Symbol**
  statt des Texts „Bearbeiten“ – konsistent mit den übrigen
  Bearbeiten-Buttons in Tabellenzeilen (Buchungen → Regeln, Journal).

## [0.24.2] – 2026-08-15

### Behoben
- **Mehrere Tabellenzeilen mit zwei oder mehr Buttons wurden mehrzeilig**
  (Buchungen → Regeln, Beiträge → Mitglieder, Offene Posten, SEPA-Einzüge,
  Plan-Stände): NcButton rendert intern `display:flex` und damit blockartig –
  als einfache Geschwister in einer Zelle landete jeder Button in einer
  eigenen Zeile. Betroffene Aktionsspalten wrappen die Buttons jetzt in
  `<div class="vbh-actions">` (bestehendes Muster aus dem Buchungsjournal).
- **Buchungen → Zuzuordnen: Auswahlfeld, „Aufteilen…" und Löschen-Button
  standen dreizeilig untereinander** statt Aufteilen und Löschen in einer
  Zeile zu teilen – neue Klasse `.vbh-assign-btns` (flex-wrap) haelt beide
  Buttons zusammen.
- **Berichte → Protokoll: Zeitpunkt-Spalte schnitt die Uhrzeit ab** – reine
  Datumsspalten sind 96px breit, Datum+Uhrzeit („2026-08-15 14:23") braucht
  mehr Platz (neue Klasse `.vbh-col-datetime`, 140px), betrifft auch die
  Spalte „Gespeichert" bei den Finanzplan-Plan-Ständen.
- **Kostenstellen verwalten: Kürzel-Eingabefeld ragte rechts aus seiner
  Spalte heraus** – `.vbh-short` ist ausserhalb von Tabellen bewusst 110px
  breit, in der 96px schmalen Kürzel-Spalte überstand es die Zellengrenze.
- **Kostenstellen verwalten / Sphären zuordnen: Tabelle auf mobilen Geräten
  rechts abgeschnitten** – die leere Kopfzelle der Checkbox-Spalte erbte die
  für bis zu 3 Icon-Buttons gedachte 160px-Breite (`th:empty`) und quetschte
  Konto- und Zuordnungsspalte auf schmalen Bildschirmen bis zur
  Unlesbarkeit zusammen. Neue schmale Klasse `.vbh-col-check` (40px) für
  reine Checkbox-Kopfzellen; die Konten-Anzahl in der Kostenstellen-Liste
  blendet auf dem Handy zusätzlich aus (wie andere Nebenspalten).

## [0.24.1] – 2026-08-15

### Behoben
- **Modal-Überschriften schwebten am Browserfensterrand statt im Popup**:
  NcModals `:name`-Titel hängt CSS-seitig als Geschwister von
  `.modal-container`, nicht darin – bei zentrierten Dialogen (Einstellungen,
  Neue Buchung, neues Konto, Kostenstellen verwalten, Sphären zuordnen,
  Mitglied aufnehmen, Importe, Hilfe, Bankverbindung wechseln, Plan-Stand,
  Willkommens-Assistent) klaffte dadurch eine Lücke zwischen Titel und Box.
  Betroffene Dialoge rendern die Überschrift jetzt selbst im Inhalt; auf dem
  Handy (size="full") bleibt der eingebaute Titel-Balken, der dort korrekt
  über der Box sitzt.

## [0.24.0] – 2026-08-15

### Geändert
- **Berichte → Kostenstellen/Sphären: Bericht bekommt die volle Höhe, Pflege
  wandert ins Modal**: Seit 0.22.3 hing die Pflege (Kostenstellen anlegen/
  zuordnen, Sphären zuweisen) als zweiter, oft sehr hoher Block unter der
  Split-Ansicht (Baum + Detail) im selben Scrollcontainer – der eigentliche
  Bericht war dadurch auf `min-height: 360px` gedeckelt, während die Pflege
  den Großteil der Seite einnahm. Die Pflege öffnet jetzt als `NcModal` über
  die Buttons „Kostenstellen verwalten" bzw. „Sphären zuordnen" oben rechts
  im Bericht (gleiches Muster wie „＋ Mitglied"/„Liste einlesen" im Reiter
  Beiträge) sowie zusätzlich über „Konten zuordnen" direkt bei der
  Baumzeile „– nicht zugeordnet". Der Kostenstellen-Modus (Gruppierung)
  bleibt sichtbar, da er den Bericht selbst steuert – er ist jetzt ein
  Auswahlfeld in der Kopfzeile statt einer Karte im Pflege-Modal. Damit
  entfallen auch die CSS-Sonderfälle aus 0.23.0/0.23.1
  (`.vbh-sectionbody.is-split` hatte nur wegen des zweiten Blocks
  `flex-direction: column` und ein eigenes `.vbh-section-divider`-Padding
  gebraucht).

## [0.23.1] – 2026-08-15

### Behoben
- **Berichte → Kostenstellen/Sphären: kein Rand, weder oben in der
  Split-Ansicht noch im Pflegepanel darunter**: Nachbesserung zum
  0.23.0-Fix, der die Split-Ansicht (`.vbh-splitinner`) wieder auf volle
  Breite brachte. Zwei getrennte Stellen hatten trotzdem noch keinen Rand,
  weil beide bislang nur implizit vom umgebenden `.vbh-sectionbody`
  profitierten, das für Kostenstellen/Sphären aber bewusst auf `padding: 0`
  gesetzt ist (die Split-Ansicht managt Innenabstände sonst selbst) – bei
  der vorherigen ~1px-Quetschung war das nie sichtbar:
  - `.vbh-splitinner` selbst (Baum + Detail: kein oberer/linker Rand) –
    jetzt eigenes `padding-top`/`padding-left`.
  - das darunterliegende Pflegepanel (`CostCenterPanel`/`SphereAssignPanel`,
    umschlossen von `.vbh-section-divider`, das sonst nur als `<h3>`-Trenn-
    linie in schon gepolsterten Containern vorkommt) – jetzt eigenes
    horizontales Padding auf `.vbh-sectionbody.is-split > .vbh-section-divider`.

## [0.23.0] – 2026-08-15

### Geändert
- **Frontend auf Vue 3 migriert**: Vue 2.7 → 3.5, `@nextcloud/vue` 8 → 9,
  `@nextcloud/dialogs` 5 → 7, `vue-loader` 15 → 17. Build bleibt Webpack
  (`@nextcloud/webpack-vue-config` 6 → 7, unterstützt Vue 3 nativ); Options
  API und die bestehenden Composables (`reactive()`-Singletons) bleiben
  unverändert. Vue 2 ist seit 31.12.2023 End-of-Life, `@nextcloud/vue` 8.x
  bekommt zwar noch Patches, aber keine neuen Funktionen mehr.
- **Nextcloud-Mindestversion auf 31 angehoben** (vorher 28), passend zum
  harten Boden von `@nextcloud/vue` 9. Kostet real nichts – NC 28–31 sind
  sämtlich End-of-Life, gewartet sind nur noch 32–34. `max-version` auf 35
  angehoben, PHP-Obergrenze auf 8.5 (von NC 33/34 unterstützt).
- **ESLint 8 → 10** mit Flat Config (`eslint.config.mjs` statt
  `.eslintrc.cjs`), `@nextcloud/eslint-config` 8 → 9.
- Tote Frontend-Abhängigkeiten entfernt: `vue-router` und `vue-chartjs`
  standen in `package.json`, wurden aber nirgends importiert.

### Behoben
- **Button-Beschriftungen nicht mehr zentriert**: ein `:deep()`-Override aus
  der `@nextcloud/vue`-8-Zeit erzwang `.button-vue__icon { display: flex
  !important }` und verhinderte damit, dass `NcButton` v9 das Icon-Element
  bei textonly-Buttons per `:empty { display: none }` korrekt kollabiert –
  die leere Icon-Box schob den Text sichtbar nach rechts. Override ersatzlos
  entfernt (`App.vue`, `RulesPanel.vue`), v9 zentriert von sich aus richtig.
- **Berichte → Kostenstellen/Sphären nicht scrollbar, ohne Rand**: die
  Split-Ansicht (`.vbh-splitinner`) und das darunterliegende Pflegepanel
  (`CostCenterPanel`/`SphereAssignPanel`) lagen als Flex-Geschwister in
  einer Reihe statt untereinander und quetschten die Split-Ansicht auf
  ~1px Breite. `.vbh-sectionbody.is-split` bekommt `flex-direction: column`
  und `.vbh-splitinner` eine Mindesthöhe, damit beides untereinander steht
  und die Sektion als Ganzes scrollt (wie im Mobile-Breakpoint, der aus
  demselben Grund längst auf `display: block` umschaltet).
- Die beiden Notlösungen, die durch die Vue-2.7-Toolchain nötig waren, sind
  mit Vue 3 hinfällig geworden: `<teleport>` wird jetzt korrekt kompiliert
  (betraf `AccountPickerSheet.vue`, lief bisher über ein manuelles
  `mounted()`/`beforeUnmount()`-Portal-Pattern, siehe 0.22.3), und
  `NcAppSettingsDialog` könnte nun grundsätzlich wieder verwendet werden
  (bisher `NcModal` als Ersatz, siehe Kommentar in `App.vue`) – beides nicht
  in diesem Release umgesetzt, nur die Blockade entfernt.

## [0.22.4] – 2026-08-15

### Geändert
- **App-Store-Beschreibung aktualisiert**: Das seit 0.20.0 bestehende
  Beiträge-&-SEPA-Modul (Mitgliederverwaltung, Lastschriftmandate,
  Sammeleinzug, eigener Reiter) fehlte dort drei Releases lang komplett.
  Ergänzt, außerdem CAMT.053/MT940 und der Wachordner beim
  Kontoauszug-Import – bisher war dort nur CSV-CAMT genannt.

## [0.22.3] – 2026-08-15

### Behoben
- **Konto-/Kategorie-Auswahl auf dem Handy war unbedienbar**: Das
  Bottom-Sheet zur Kontoauswahl (`AccountPickerSheet.vue`) rendete zwar in
  den DOM, blieb aber unsichtbar und unklickbar hinter dem Buchungsdialog –
  Nextclouds eigenes Core-CSS (`#content { position: fixed }`) erzeugt einen
  Stacking-Context, in dem das Sheet trotz hohem `z-index` gefangen war,
  während `NcModal` (der Buchungsdialog) dem entkommt, weil `@nextcloud/vue`
  seine Modals an `document.body` teleportiert. Das Sheet tut das jetzt auch
  – per manuellem Portal-Pattern (`mounted()`/`beforeDestroy()` hängen das
  Element an `document.body`), da `<teleport>` von der hier verwendeten
  `vue-loader@15`-Toolchain nicht kompiliert wird. Gefunden im
  Gesamt-App-Review, siehe APP-REVIEW.md.

## [0.22.2] – 2026-08-15

> In `appinfo/info.xml` direkt von 0.21.0 auf 0.22.1 gesprungen und dann auf
> 0.22.2 weitergezählt, ohne dass 0.22.0/0.22.1 je getaggt oder veröffentlicht
> wurden – dieser Abschnitt fasst beide Zwischenstände zu einem einzigen,
> tatsächlich veröffentlichten Release zusammen.

### Neu
- **Standard-Beitrag** (Zahnrad → Beiträge & SEPA): ein einmal hinterlegter
  Betrag/Frequenz füllt „Mitglied aufnehmen" vor und greift auch im
  CSV-Import, wenn eine Zeile ein Start-Datum, aber keinen eigenen Betrag hat
  – bei 80–100 Mitgliedern mit demselben Satz sonst 80–100 Mal derselbe Wert
  von Hand.

### Geändert
- **Navigation aufgeräumt.** Das Zahnrad-Menü „Einstellungen & Import" hatte
  über die Entwicklungszeit 16 Abschnitte angesammelt – Einrichtung und
  laufende Arbeit ungetrennt nebeneinander. Neu:
  - **Reiter „Beiträge"** (Hauptnavigation, erscheint automatisch sobald das
    Modul genutzt wird): Mitgliederliste und SEPA-Sammeleinzug, vorher zwei
    Abschnitte im Einstellungen-Modal. Kennzahl im Reiter zeigt Beiträge im
    Rückstand.
  - **Unterreiter „Regeln"** (Tab Buchungen): Auto-Zuordnungsregeln, dort wo
    sie auch entstehen (Blitz-Button beim Zuordnen).
  - **Kostenstellen- und Sphären-Pflege** jetzt direkt in den gleichnamigen
    Berichten statt im Zahnrad – inklusive des Kostenstellen-Modus.
  - Das Zahnrad selbst fasst jetzt nur noch sieben statt 16 Abschnitte
    (Verein, Belege, Bankdaten, Beiträge & SEPA, Berechtigungen,
    Jahresabschluss, Daten). Der Wegweiser-Hinweis „Kontoumsätze
    importieren" darin entfällt ersatzlos – der Import steht seit 0.19 im
    Tab „Buchungen".
  - Keine Datenbank-Migration nötig; bestehende Installationen mit
    Mandaten/Beiträgen sehen den neuen Reiter sofort.
- **Import-Verlauf konsolidiert.** Die Liste „Bisherige CSV-Importe" unter
  Einstellungen → Daten zeigte dieselben Angaben (Dateiname, neu, Dubletten)
  wie das Änderungsprotokoll ein zweites Mal – beide wurden bei jedem Import
  parallel beschrieben. Die Liste entfällt; im Protokoll (Berichte →
  Protokoll) blendet der neue Schnellfilter „nur Importe" alles andere aus.
  Die dafür genutzte Tabelle `vbh_imports` wird per Migration entfernt.
- **Buchhalter darf Mitglieder, SEPA-Mandate und den Einzug jetzt vollständig
  verwalten** (vorher Verwalter-only) – die naheliegende Rollenzuweisung für
  eine Kassiererin ohne Rechtevergabe-Befugnis war sonst vom ganzen Reiter
  „Beiträge" ausgesperrt.
- **Mitgliederliste und Einzug zeigen auf dem Handy Karten statt einer
  siebenspaltigen Tabelle**, die dort zeilenweise Buchstabe für Buchstabe
  umbrach.
- **Aktionsspalte der Mitgliederliste verdichtet.** Seltene Aktionen
  (Bankverbindung wechseln, Mandat widerrufen, Löschen) stecken jetzt in
  einem Menü, „Bearbeiten" bleibt sichtbar – auch am Desktop ragte die Spalte
  vorher über den sichtbaren Bereich hinaus.

### Behoben
- **E-Mail-Adressen mit Umlaut im lokalen Teil** („m.müller@gmx.de") galten
  beim Anlegen eines Mandats und beim CSV-Import als ungültig – betraf reale,
  bei gmx.de/web.de/t-online.de zustellbare Adressen.
- **Bestätigungsdialoge für „Mitglieder übernehmen" und „Rückstand
  nachholen"** zeigten einen roten „Löschen"-Button statt einer zum Anlegen
  passenden Beschriftung.
- Der Reiter „Beiträge" blitzte beim Laden der App kurz auf, bevor er
  endgültig erschien.

Details und die zugrundeliegenden Personas/Testfälle siehe
`BEITRAEGE-REVIEW.md`.

## [0.21.0] – 2026-08-13

### Neu
- **Mitglieder und Beiträge in einer Ansicht** (Einstellungen → Mitglieder und
  Beiträge). Bankverbindung und Beitrag werden in einem Schritt angelegt statt
  wie bisher in zwei getrennten Formularen mit doppelter Auswahl des Zahlers.
  Dazu Suchfeld, Filter „nur Auffälligkeiten", Anzeige des Beitragsaufkommens
  im Jahr – gedacht für Vereine und Chöre mit dreistelliger Mitgliederzahl.
- **Mitgliederliste als CSV einlesen.** Erst ein Prüflauf, der je Zeile zeigt,
  was entstehen würde und was nicht stimmt, dann das Anlegen. Spaltennamen
  dürfen deutsch oder englisch sein, in beliebiger Reihenfolge; unbekannte
  Spalten werden übergangen. Eine Vorlage lässt sich herunterladen.
- **Einzug als ausgeführt verbuchen.** Ist das Geld eingegangen, werden alle
  zugehörigen offenen Posten in einem Schritt als bezahlt geschlossen. Bisher
  endete der Ablauf bei der heruntergeladenen XML-Datei, und jeder Posten
  musste einzeln von Hand geschlossen werden.
- **E-Mail-Adresse am Mandat.** Die gesetzlich vorgeschriebene Vorankündigung
  ging bisher nur an Zahler mit Nextcloud-Konto und dort hinterlegter Adresse –
  in den meisten Vereinen also an fast niemanden. Die Ankündigung nennt jetzt
  außerdem die Gläubiger-Identifikationsnummer.
- **Beitragsrückstand sichtbar**, mit Knopf zum Nachholen. Ein rückwirkend
  angelegter Monatsbeitrag brauchte bisher einen Tageslauf je Periode, ohne
  dass irgendwo stand, dass noch etwas aussteht.

### Behoben
- Nach einer **Rücklastschrift** galt das Mandat weiterhin als eingelöst: ein
  zurückgegebener Ersteinzug wurde beim nächsten Mal als Folgeeinzug (RCUR)
  eingereicht statt erneut als FRST. Manche Institute weisen das zurück.
- Eine **Rücklastschrift zu einem bereits abgeschlossenen Einzug** wird jetzt
  ebenfalls erkannt; die Rückgabe trifft regelmäßig erst nach dem Geldeingang
  ein. Der betroffene offene Posten wird dabei wieder geöffnet.
- Der **Mitglieder-Import** lehnt negative Beträge ab, statt sie stillschweigend
  als Forderung zu übernehmen.

### Intern
- Der Erzeuger der pain.008-Datei arbeitet nicht mehr auf der Datenbank-Entität,
  sondern auf einem Wertobjekt. Dadurch prüfen Unit-Tests die erzeugte Datei
  jetzt gegen das amtliche Schema der Deutschen Kreditwirtschaft – die bislang
  ungetestete, aber formatkritischste Stelle des Moduls.

## [0.20.0] – 2026-08-12

### Neu
- **SEPA-Lastschrift und Mitgliedsbeiträge** – ein optionales Zusatzmodul für
  Vereine, die Beiträge einziehen. Wer es nicht braucht, merkt nichts davon:
  ohne angelegtes Mandat bleibt alles wie bisher.
  - **Lastschriftmandate** (Einstellungen → SEPA-Lastschriftmandate): je Mandat
    ein Zahler, eine IBAN und ein Unterschriftsdatum. Zahler ist entweder ein
    Nextcloud-Konto oder ein frei eingetragener Name – letzteres für Verbände,
    die Beitragsanteile von Untergliederungen einziehen. Mandate werden
    widerrufen, nicht gelöscht, damit erzeugte Einreichungen nachvollziehbar
    bleiben.
  - **Mitgliedsbeiträge mit Zahlungsfrequenz** (monatlich bis jährlich): bei
    Fälligkeit legt die App automatisch einen offenen Posten an – mit oder ohne
    Mandat. Ohne Mandat ist der Posten schlicht eine Erinnerung an eine
    erwartete Überweisung.
  - **SEPA-Sammeleinzug** als pain.008-Datei zum Einreichen bei der Hausbank,
    mit Vorschau der fälligen Posten und der Möglichkeit, einen falsch
    erzeugten Einzug wieder zu verwerfen.
  - **Vorankündigung per E-Mail** an Mitglieder mit hinterlegter Adresse, wie
    vom SEPA-Regelwerk verlangt. Zahler ohne Adresse werden vermerkt, damit der
    Verein sie selbst informieren kann.
  - **Rücklastschriften** werden beim Kontoauszugs-Import erkannt und öffnen den
    zugehörigen offenen Posten wieder. Eine Fehlzuordnung lässt sich zurücknehmen.

  Vor dem ersten echten Einzug die erzeugte Datei mit dem Prüftool der Hausbank
  gegentesten – das genaue Format weicht je nach Bank leicht ab.

## [0.19.3] – 2026-08-06

### Geändert
- **Berichte-Seite: Reiter und Buttons wirkten überladen.** Im Auswertung-Tab
  brachen bis zu 7 Export-Buttons (Kassenbericht, Kurzbericht, Beleg-ZIP,
  Prüfleitfaden, Saldenliste, E/A-Übersicht, Mehrjahresübersicht) neben den 6
  Reitern mehrzeilig um und nahmen viel Platz ein. Kassenbericht und
  Kurzbericht – laut Handbuch die beiden meistgenutzten Berichte – bleiben
  direkt anklickbar, die übrigen fünf stecken jetzt in einem Menü „Weitere
  Exporte".

## [0.19.2] – 2026-08-06

### Behoben
- **Kassenbericht und Kurzbericht erschienen auf Englisch, obwohl die
  Nextcloud-Oberfläche auf Deutsch stand.** Nextclouds `L10NFactory` hält eine
  Sprache nur dann für „verfügbar", wenn im `l10n/`-Ordner der App eine Datei
  dazu liegt – für Deutsch gab es bisher keine, weil es ja die Quellsprache
  des Codes ist und `l10n/de.json` daher als überflüssig galt. Ohne diese
  Datei überspringt `findLanguage()` die deutsche Spracheinstellung des
  Nutzers und landet beim harten Fallback Englisch. Betroffen waren nur die
  serverseitig gerenderten Berichte (`IL10N::t()` direkt im PHP); die
  Vue-Oberfläche hat ihr eigenes, clientseitiges Übersetzungssystem und war
  nicht betroffen. Eine leere `l10n/de.json` reicht als Fix: sie macht
  Deutsch für Nextcloud „bekannt", ohne dass echte Übersetzungen nötig wären.

## [0.19.1] – 2026-08-05

### Geändert
- **Buchungsjournal: Zeilen brachen durch bis zu 4 Aktions-Icons zweizeilig
  um.** „Regel anlegen" und „Löschen" stecken jetzt in einem Menü-Button;
  Beleg (falls vorhanden) und „Bearbeiten" bleiben direkt anklickbar. Damit
  passt jede Zeile wieder auf eine Zeile.

## [0.19.0] – 2026-08-05

### Behoben
- **Vorgemerkte Umsätze im CSV-Import konnten zu Dubletten führen.** Die
  CSV-CAMT-Kontoauszüge führen anders als CAMT.053 keinen eigenen
  Statuscode, sondern schreiben den Buchungsstand als Klartext in die Spalte
  „Info" – „Umsatz vorgemerkt" wurde bislang nicht ausgewertet. Ändert sich
  ein solcher Umsatz beim endgültigen Buchen (typischerweise das Datum),
  erkannte ihn ein späterer, sich überschneidender Import nicht mehr als
  bereits vorhanden. `CamtCsvParser` überspringt vorgemerkte Zeilen jetzt wie
  schon `Camt053Parser` es für „PDNG" tut.

### Hinzugefügt
- **Nicht zugeordnete Bankumsätze lassen sich jetzt löschen.** Bisher gab es
  dafür keinen Weg – ein Umsatz, den die Dublettenerkennung bei einem sich
  überschneidenden Kontoauszugs-Import nicht als bereits vorhanden erkannt
  hat, ließ sich weder zuordnen (dann läge er doppelt im Journal) noch wieder
  loswerden. Der Papierkorb-Knopf in „Zuzuordnen" löscht einen einzelnen,
  noch nicht verbuchten Umsatz; bereits zugeordnete bleiben wie gehabt nur
  über den zugehörigen Buchungssatz löschbar.

## [0.18.0] – 2026-08-02

### Hinzugefügt
- **Weitere Mehrsprachigkeit im Backend.** Kassenbericht und Kurzbericht
  (beide als druckfertige HTML-Seite) sowie das Änderungsprotokoll
  (Berichte → Protokoll) erscheinen jetzt in der Sprache des
  Nextcloud-Profils statt fest auf Deutsch.
- Alle bisher noch deutschen Fehler- und Bestätigungsmeldungen der
  Controller sind übersetzt, ebenso die Prüfmeldungen beim Anlegen und
  Ändern von Buchungen (Soll-Haben-Kontrolle) und die Fehlermeldungen der
  CAMT-/MT940-/CSV-Kontoauszugs-Parser.

### Technisch
- Statische Prüfmethoden (`JournalService::validateLines()`,
  `JournalService::reassignPlan()`, `BookingService::validateParts()`), die
  auch direkt aus PHPUnit-Tests ohne laufende Nextcloud-Instanz aufgerufen
  werden, liefern jetzt stabile Fehlercodes statt fertigem Text; die
  Übersetzung passiert in einer begleitenden Instanzmethode mit Zugriff auf
  `IL10N`. Die Parser (`CamtCsvParser`, `Camt053Parser`, `Mt940Parser`,
  `XbucParser`) erhalten `IL10N` als optionalen, in Tests weglassbaren
  Konstruktorparameter mit deutschem Fallback-Text.

### Bekannte Lücken
- Der CSV-Export der Auswertungen ist noch vollständig Deutsch.

## [0.17.0] – 2026-08-02

Der erste sichtbare Schritt zur Mehrsprachigkeit: wer Nextcloud auf Englisch
eingestellt hat, sieht jetzt eine englische Oberfläche statt einer deutschen
mit englischen Brocken drumherum.

### Hinzugefügt
- **Englische Übersetzung.** Alle Vue-Komponenten der Oberfläche – jeder Tab,
  jeder Dialog, jede Fehler- und Bestätigungsmeldung – sowie die häufigsten
  Fehlermeldungen des Backends sind jetzt ins Englische übersetzt
  (`l10n/en.json`). Einen eigenen Sprachschalter braucht die App dafür nicht:
  wer sein Nextcloud-Profil auf Englisch stellt, bekommt automatisch die
  englische Fassung. Die Quelltexte im Code bleiben bewusst Deutsch – der
  Herkunftssprache der App –, Deutsch ist also unverändert die Fallback-Sprache.
- **Video in der App-Store-Beschreibung verlinkt.**

### Technisch
- Eigener Lademechanismus für Übersetzungen im Frontend (`src/lib/l10n.js`):
  die Bibliothek `@nextcloud/l10n` geht davon aus, dass Englisch die
  Quellsprache ist, und lädt dafür gar kein Übersetzungsbundle – bei einer
  deutschen Quellsprache wäre das genau die falsche Sprache.
- `IL10N` ist jetzt per Konstruktor in die Controller und Services injiziert,
  die nutzerseitige Fehlermeldungen werfen.

### Bekannte Lücken
- Kassenbericht, Kurzbericht, Prüfleitfaden und die CSV-Exporte sind noch
  vollständig Deutsch.
- Ein paar Backend-Prüfungen (u. a. die Soll-Haben-Kontrolle beim Buchen, die
  CAMT-/MT940-Parser) bleiben vorerst Deutsch – sie sind bewusst ohne
  Nextcloud-Abhängigkeit gehalten, damit sie sich ohne laufende Instanz testen
  lassen.
- Das Änderungsprotokoll (Berichte → Protokoll) zeigt seine Einträge
  weiterhin auf Deutsch.

## [0.16.0] – 2026-08-01

Diese Version bringt kaum sichtbare Neuerungen: sie räumt den Programmcode auf
und sichert ihn gegen Fehler ab, die bisher niemand bemerkt hätte. Ein solcher
Fehler kam dabei ans Licht – und er betraf ausgerechnet die Kassenprüfung.

### Behoben
- **Der Beleg-Export als ZIP brach ab, sobald ein Beleg im Zeitraum lag.** Die
  Funktion rief eine Methode auf, die es in PHP gar nicht gibt
  (`ZipArchive::addStream`); der Download endete mit einem Serverfehler statt
  mit einem Archiv. Betroffen war genau die Funktion, die eine Kassenprüfung
  braucht, um alle Belege eines Jahres auf einmal zu bekommen. Die Belege
  werden jetzt blockweise ins Archiv geschrieben – der Speicherbedarf bleibt
  wie vorgesehen niedrig, auch bei einem Jahr voller PDFs.
- **Der Kassenbericht ignorierte die dunkle Darstellung.** Wer ihn bei dunklem
  Systemdesign öffnete, bekam schwarze Schrift auf weißem Grund in einem sonst
  dunklen Fenster – der Kurzbericht konnte es längst. Beide Berichte teilen
  sich jetzt dieselbe Gestaltung. Am Ausdruck ändert sich nichts.
- **Beispieldaten konnten halb angelegt liegenbleiben.** Fehlte ein Konto des
  Standard-Kontenrahmens, brach das Anlegen mitten in den Buchungen ab. Jetzt
  meldet die App vorher, welches Konto fehlt.

### Geändert
- **Die Rechenregeln aller Auswertungen liegen jetzt an einer Stelle.** Die
  Frage, welches Konto mit welchem Vorzeichen ins Ergebnis eingeht, war an acht
  Stellen einzeln ausgeschrieben – in den Exporten, in der Saldenliste und in
  den Berichten. Eine Änderung daran musste bisher überall nachgezogen werden.
  An den Zahlen ändert sich nichts; sie sind jetzt nur an einer Stelle
  festgelegt und erstmals automatisiert geprüft.
- **Der Sortier-Vergleich der Tabellen war dreifach vorhanden** und ist es nun
  einmal. Sortierung und Sicherheitsabfragen sind damit in allen Ansichten
  garantiert gleich.

### Technisch
- Statische Analyse (PHPStan, Stufe 5) läuft jetzt bei jeder Änderung mit und
  fand die drei oben genannten Fehler.
- Der 1149 Zeilen lange `ExportController` ist in Dienste aufgeteilt: CSV,
  Beleg-Archiv und die druckfertigen Berichte je für sich, der Controller
  behält nur die Auslieferung (158 Zeilen).
- Frontend-Unit-Tests (Vitest) für die Rechen- und Anzeigehelfer; der
  Testbestand wächst von 118 auf 210 Tests.

## [0.15.0] – 2026-07-31

### Behoben
- **Gelöschte Buchung gab ihren Bankumsatz nicht wieder frei.** Wurde ein
  Buchungssatz gelöscht, der durch das Zuordnen eines Bankumsatzes entstanden
  war, blieb der Umsatz auf „zugeordnet" stehen – mit einem Verweis auf einen
  Buchungssatz, den es nicht mehr gab. Er tauchte danach nirgends mehr auf:
  nicht unter *Zuzuordnen* (dort stehen nur offene Umsätze) und nicht in den
  Salden (die kennen nur Buchungen). Auch die Bank-Abstimmung führte ihn weder
  als gebucht noch als offen, sodass der Kontostand still vom Bankauszug abwich.
  Der Umsatz steht jetzt nach dem Löschen wieder unter *Zuzuordnen* und lässt
  sich neu zuordnen – derselbe Stand wie beim Aufheben einer Zuordnung.
- **Belege eines Jahres konnten beim xbuc-Import verloren gehen.** Die
  Dublettenprüfung des Zusammenführ-Imports beschrieb eine Splittbuchung nur
  über eine ihrer Zeilen. Eine eingehende Buchung, die zufällig auf diesen
  Teilbetrag passte, galt dadurch als bereits vorhanden und wurde
  stillschweigend übersprungen. Der Vergleich betrachtet jetzt die ganze
  Buchung, und beide Seiten des Vergleichs bilden ihren Schlüssel an derselben
  Stelle.
- **Beleg löschen konnte einen Datensatz ohne Datei hinterlassen.** Die Datei
  wurde vor dem Datensatz entfernt; schlug das Löschen des Datensatzes fehl,
  blieb ein Beleg zurück, der sich nicht mehr öffnen ließ. Jetzt gilt auch hier
  die Reihenfolge, die beim Löschen einer ganzen Buchung längst galt: erst der
  Datensatz, dann – nach erfolgreichem Abschluss – die Datei.

### Geändert
- **Der Jahresabschluss schützt jetzt auch die Konten-Stammdaten.** Bisher war
  ein festgeschriebenes Geschäftsjahr nur gegen Änderungen an den Buchungen
  gesichert. Über das Konto ließ sich sein Bericht trotzdem nachträglich
  verschieben: Ein Wechsel der Kontoart dreht das Vorzeichen, ein Wechsel des
  Geldkonto-Kennzeichens verschiebt das Konto zwischen Vermögensübersicht und
  Einnahmen-/Ausgaben-Rechnung – das archivierte Jahresergebnis änderte sich,
  ohne dass eine einzige Buchung angefasst wurde. Kontoart, Geldkonto-
  Kennzeichen, Sphäre, Rücklagen-Art und Kostenstelle lassen sich deshalb nicht
  mehr ändern, solange das Konto in einem abgeschlossenen Jahr bebucht ist; wer
  die Änderung braucht, eröffnet das Jahr wieder und schließt es danach erneut
  ab. Nummer, Name, Kategorie, Aktiv-Schalter und Überkonto bleiben frei
  änderbar – sie ändern nur Beschriftungen, keine Beträge.
- **Konten stehen jetzt im Änderungsprotokoll.** Anlegen, Ändern und Löschen
  eines Kontos wurden bisher nicht protokolliert – ausgerechnet die Stammdaten,
  aus denen jede Auswertung gerechnet wird, waren für die Kassenprüfung
  unsichtbar. Bei einer Änderung vermerkt das Protokoll zusätzlich, ob ein
  auswertungsrelevantes Feld betroffen war.

## [0.14.0] – 2026-07-31

### Hinzugefügt
- **Splittbuchungen.** Ein Betrag lässt sich jetzt auf mehrere Gegenkonten
  verteilen – für die Überweisung, die mehreres zugleich enthält: der
  Jahresbeitrag zusammen mit einer Spende, eine Rechnung, die auf zwei
  Kostenstellen gehört. Bisher blieb dafür nur, den Umsatz einem einzigen Konto
  zuzuschlagen oder ihn von Hand zerlegt nachzubuchen.
  Zwei Wege führen dorthin: im **Buchungsdialog** über den Schalter *Betrag
  aufteilen*, und – der häufigere Fall – direkt beim **Zuordnen eines
  Bankumsatzes** über *Aufteilen…*. In beiden Fällen bleibt das Geldkonto eine
  Zeile über den vollen Betrag; aufgeteilt wird die Gegenseite. Eine laufende
  Restanzeige zeigt, was noch fehlt, gespeichert wird erst, wenn die Aufteilung
  aufgeht. Im Experten-Modus lässt sich wählen, welche Seite aufgeteilt wird.
  Bestehende Splittbuchungen lassen sich genauso bearbeiten wie andere
  Buchungen. Alle Auswertungen – Kassenbericht, Kostenstellen, Sphären,
  Saldenliste – rechnen zeilenweise und weisen die Teilbeträge damit
  getrennt aus.
- **Konten auf inaktiv setzen.** Ein Konto, das wegen vorhandener Buchungen
  nicht gelöscht werden kann, lässt sich im Konto-Dialog auf *inaktiv* stellen:
  es verschwindet aus allen Auswahllisten, Beträge und Historie bleiben
  unverändert. Genau dazu riet die App bisher beim Löschversuch, ohne dass es
  dafür ein Bedienelement gab. Im Kontenbaum sind inaktive Konten
  gekennzeichnet und lassen sich jederzeit wieder aktivieren.

### Behoben
- Der **Journal-Export als CSV** wies bei einer Buchung über mehr als zwei
  Konten einen falschen Betrag aus – er behielt nur je ein Soll- und Habenkonto.
  Jetzt belegt eine solche Buchung mehrere Zeilen mit derselben Buchungsnummer,
  wie in einem Journal üblich. Zweizeilige Buchungen exportiert die App
  unverändert.

### Sonstiges
- Eine Buchung ist intern nun eine Liste von Zeilen; „Soll an Haben" ist der
  zweizeilige Sonderfall davon. Die Prüfung (`JournalService::validateLines()`)
  ist wie das Umbuchen eine reine Funktion ohne Datenbank und damit prüfbar –
  neu sind 26 Unit-Tests dafür.
- Ein aufgeteilt zugeordneter Umsatz trägt kein einzelnes Gegenkonto mehr und
  geht deshalb nicht in die Vorschläge für künftige Zuordnungen ein.

## [0.13.0] – 2026-07-31

### Hinzugefügt
- **Frei definierbare Kostenstellen.** Bisher leitete die App die Kostenstelle
  aus dem Kontenrahmen ab – entweder aus der zweiten Zahlengruppe der
  Kontonummer oder „ein Konto = eine Kostenstelle". Beides setzt einen
  bestimmten Kontenaufbau voraus. Jetzt lassen sich Kostenstellen unter
  *Einstellungen → Kostenstellen* frei anlegen und Konten ihnen ausdrücklich
  zuordnen; beliebige Konten können so zu einem Projekt zusammengefasst werden.
  Der neue Modus heißt *„Frei definierte Kostenstellen"* (Einstellungen →
  Kostenstellen-Modus, nur Verwalter). Die beiden bisherigen Modi bleiben
  unverändert Standard – bestehende Auswertungen ändern sich nicht.
  Die Zuordnung geht einzeln im Konto-Dialog oder für viele Konten auf einmal.
  Angelegte Kostenstellen erscheinen im Bericht auch ohne zugeordnetes Konto,
  damit eine fehlende Zuordnung sichtbar ist.
- **Umbuchen direkt im Kontoauszug.** Wer beim Durchblättern eines Kontos
  (Tab *Konten*) eine falsch zugeordnete Buchung findet, bucht sie an Ort und
  Stelle auf ein anderes Konto um – der Umweg über das Journal entfällt.
  Umbuchen lässt sich jede Seite der Buchung, also auch das Gegenkonto.
  Geändert wird ausschließlich die Kontozuordnung; Betrag, Datum, Beschreibung
  und die Gegenseite bleiben, sodass Soll und Haben nicht auseinanderlaufen
  können. Abgeschlossene Geschäftsjahre bleiben gesperrt, jede Umbuchung steht
  im Änderungsprotokoll, und eine zwischenzeitliche Änderung durch jemand
  anderen wird erkannt.

## [0.12.0] – 2026-07-30

### Hinzugefügt
- **Kontoauszüge in zwei weiteren Formaten:** neben der bisherigen CSV liest
  die App jetzt auch **CAMT.053 (XML)** und **MT940**. Welches Format
  vorliegt, erkennt sie am Inhalt der Datei – die Endung spielt keine Rolle.
  CAMT.053 ist die bessere Wahl, wo die Bank es anbietet: Vorzeichen, Datum
  und Zahlungsbeteiligte stehen dort eindeutig drin, statt aus
  Spaltenüberschriften erraten zu werden.
- **Wachordner:** Auf Wunsch liest die App Kontoauszüge selbstständig aus
  einem Nextcloud-Ordner ein (Einstellungen → *Kontoauszüge automatisch
  einlesen*). Den heruntergeladenen Auszug dort ablegen genügt; stündlich
  sieht ein Hintergrundjob nach. Verarbeitete Dateien wandern nach
  `verarbeitet/`, nicht lesbare mit Begründung nach `fehler/` – gelöscht wird
  nichts. Setzt System-Cron voraus. Das ersetzt das Hochladen von Hand, nicht
  das Herunterladen bei der Bank.
- Vorgemerkte Umsätze aus CAMT.053 werden übersprungen. Sie ändern sich beim
  endgültigen Buchen häufig noch und kämen sonst ein zweites Mal herein.
- **Mehrere Bankkonten werden unterschieden.** Am Geldkonto lässt sich die
  **IBAN** hinterlegen (Tab Konten → Konto bearbeiten, nur bei Geldkonten);
  beim Zuordnen einer Bankbuchung wählt die App daraufhin das Geldkonto, auf
  dem der Umsatz tatsächlich gebucht wurde. Bisher landete alles auf dem
  ersten Bankkonto des Kontenrahmens. Ohne hinterlegte IBAN – oder wenn der
  Auszug keine mitbringt – bleibt es beim bisherigen Verhalten. Wer mehrere
  Konten führt, sollte CAMT.053 oder MT940 exportieren: dort steht die IBAN
  verlässlich, in der CSV mancher Bank nur eine Kontonummer.

### Behoben
- **Derselbe Umsatz landet nicht mehr doppelt, wenn das Exportformat wechselt.**
  Die Dublettenerkennung hing am eigenen Konto, und das schreiben die Formate
  verschieden: die CSV mancher Bank führt dort nur eine Kontonummer, CAMT.053
  immer die volle IBAN. Zusätzlich zum bisherigen Vergleich prüft die App
  Umsätze jetzt über Datum, Betrag und Text gegen die bereits vorhandenen
  Bankbuchungen.

### Sonstiges
- Die Umsatzquellen liegen hinter einer gemeinsamen Schnittstelle
  (`lib/Service/Statement/`); Dublettenerkennung, Regeln und Import-Protokoll
  sind für alle Formate dieselben. Der MT940-Parser ist zugleich die
  Vorarbeit für einen späteren FinTS-Abruf, der genau dieses Format liefert.
- Das Import-Protokoll hält fest, aus welchem Format ein Import stammt;
  Geldkonten können ihre IBAN tragen (Migration 122).
- Unit-Tests für beide neuen Parser sowie ein Kreuztest, der denselben
  Kontoauszug in allen drei Formaten vergleicht (61 Tests).

## [0.11.2] – 2026-07-29

### Behoben
- **Beträge werden nicht mehr abgeschnitten.** In Tabellen hatte die
  Betragsspalte eine feste Breite von 100 px; längere Werte wie
  „28.798,68 €" wurden mit „…" gekürzt und ließen sich falsch lesen. Die
  Spalte wächst jetzt mit.
- **Mobil: „Buchungen" in der unteren Leiste war gekürzt** („Buchun…"). Die
  Einträge teilen sich die Breite jetzt nach Inhalt statt zu gleichen Teilen.
- **Mobil: zu kleine Tippziele.** Schaltflächen, Auswahlfelder und
  Eingabefelder waren teils nur 24–36 px hoch. Sie sind jetzt mindestens
  44 px – auch auf Tablets, die per Finger bedient werden, aber das
  Desktop-Layout bekommen.
- **Mobil: lange Kontonamen** im Kontenbaum wurden gekürzt und waren damit
  nicht mehr unterscheidbar; sie brechen jetzt um.
- **Mobil: das Ende langer Listen** lag unter dem schwebenden
  Buchungs-Knopf und war nicht lesbar.

### Sonstiges
- Ausführliche Beschreibung und Screenshots für den Nextcloud App Store.

## [0.11.1] – 2026-07-29

Erste im Nextcloud App Store veröffentlichte Fassung. Am Programm selbst
ändert sich gegenüber 0.11.0 nichts.

### Sonstiges
- Die App wird jetzt mit dem von Nextcloud ausgestellten Zertifikat signiert
  (`appinfo/signature.json`) und im App Store veröffentlicht. Das Paket zu
  0.11.0 war noch unsigniert und ist deshalb nur über ein direktes
  Deployment aus dem GitHub-Release installierbar.

## [0.11.0] – 2026-07-28

Ergebnis eines Code-Reviews. Schwerpunkt: Datenintegrität der Buchführung.

### Behoben
- **Buchungsnummern bleiben lückenlos.** Bisher hinterließ jede gelöschte
  Buchung eine dauerhafte Lücke in der Nummerierung, die Journal und
  Kassenbericht anschließend als „fehlende Nummern" bemängelten. Solange ein
  Geschäftsjahr offen ist, rücken die nachfolgenden Nummern jetzt automatisch
  auf; mit dem Jahresabschluss werden sie endgültig festgeschrieben. Beim
  Update werden vorhandene Lücken einmalig geschlossen – bereits
  abgeschlossene Jahre bleiben dabei bewusst unangetastet (ihre Nummern
  stehen womöglich schon auf einem archivierten Kassenbericht).
- **Buchungsnummern können nicht mehr doppelt vergeben werden.** Zwei
  gleichzeitig gespeicherte Buchungen ermittelten dieselbe freie Nummer. Ein
  Unique-Index verhindert das jetzt; die zweite Buchung wird automatisch mit
  der nächsten Nummer wiederholt.
- **Buchungen entstehen und verschwinden nur noch vollständig.** Alle
  mehrstufigen Schreibvorgänge (Buchen, Ändern, Löschen, Bankzuordnung,
  Eröffnungssaldo, CSV- und xbuc-Import, Beispieldaten, Zurücksetzen) laufen
  in einer Datenbank-Transaktion. Ein Abbruch mittendrin – Zeitüberschreitung,
  Verbindungsabriss – konnte vorher eine einseitige, unausgeglichene Buchung
  hinterlassen.
- **Konten mit Buchungen lassen sich nicht mehr löschen.** Das Löschen
  hinterließ Buchungszeilen ohne Konto: deren Beträge verschwanden aus
  Saldenliste und Kassenbericht, blieben in der Datenbank aber stehen. Konten
  mit Buchungen oder Unterkonten werden jetzt mit einem erklärenden Hinweis
  abgelehnt (stattdessen: auf „inaktiv" setzen).
- **Buchungen prüfen ihre Eingaben.** Soll- und Habenkonto müssen existieren,
  das Datum muss ein gültiger Kalendertag zwischen 2000 und 2099 sein. Auch
  der CSV-Import verwirft nicht existierende Daten wie den 31. Februar.
- Beleg-Dateien werden erst gelöscht, wenn der zugehörige Datensatz
  tatsächlich verschwunden ist – ein Rollback hätte sonst die Buchung
  zurückgeholt, den Beleg aber nicht.
- **CSV-Exporte können keine Tabellenkalkulations-Formeln mehr einschleusen.**
  Ein Verwendungszweck stammt aus einer fremden Überweisung; beginnt er mit
  `=`, `+`, `-` oder `@`, führte Excel ihn beim Öffnen des Exports als Formel
  aus. Solche Felder werden jetzt als Text markiert – Beträge bleiben
  ausgenommen und damit rechenbar.
- **Mehrzeilige Verwendungszwecke im CSV-Import.** Ein Verwendungszweck darf
  Zeilenumbrüche enthalten, solange er in Anführungszeichen steht; solche
  Zeilen wurden bisher zerrissen und gingen verloren oder bekamen verschobene
  Spalten.
- Beim Markieren eines offenen Postens als bezahlt muss die verknüpfte Buchung
  existieren; bei der Rechtevergabe müssen Nutzer bzw. Gruppe existieren.
  Tippfehler erzeugten vorher stille Verweise ins Leere.

### Geändert
- **Das Änderungsprotokoll wird erst nach dem Commit geschrieben.** Ein
  abgebrochener Vorgang hinterlässt dadurch keinen Protokolleintrag mehr:
  festgehalten wird, was tatsächlich passiert ist.
- **SVG als Vereinslogo wird nicht mehr angenommen** (PNG, JPG und WebP
  bleiben). Ein SVG ist ein aktives Dokument und wäre unter der eigenen
  Nextcloud-Adresse ausgeliefert worden. Bereits hochgeladene SVG-Logos
  bleiben funktionsfähig, sollten aber ersetzt werden.
- **Belegablage:** der eingestellte Nextcloud-Nutzer muss existieren, der
  Ordnerpfad wird geprüft. Beim Zurücksetzen entfernt die App nur noch die
  ihr bekannten Beleg-Dateien statt des gesamten Ablageordners.
- Journal, Kontoauszug und die Exporte laden ihre Daten gebündelt statt je
  Buchung einzeln – bei größeren Beständen deutlich weniger Datenbankabfragen.
- **Der Beleg-Export als ZIP läuft nicht mehr über den Arbeitsspeicher.** Bei
  einem Jahr voller PDF-Belege konnte er vorher am `memory_limit` scheitern –
  ausgerechnet die Funktion, die für die Kassenprüfung gebraucht wird.

### Sonstiges
- CI-Workflow (`.github/workflows/ci.yml`): ESLint, Produktions-Build,
  PHP-Syntaxprüfung auf 8.1 und 8.4, PHPUnit und die info.xml-Schemaprüfung
  laufen jetzt bei jedem Push und Pull Request – nicht erst beim Release.
- `@mdi/js` als direkte Abhängigkeit eingetragen (war nur zufällig über
  `@nextcloud/vue` verfügbar).
- Unit-Tests für Nachnummerierung, Datumsprüfung und CSV-Formatierung ergänzt
  (33 Tests). Sie bringen einen eigenen Autoloader mit und laufen ohne
  `composer install`.
- Dialoge schreiben nicht mehr direkt in die Formularobjekte der Elternansicht,
  sondern melden Änderungen als Ereignis zurück – Voraussetzung für eine
  spätere Vue-3-Migration. Damit läuft ESLint jetzt vollständig ohne Ausnahmen.
- Rechteprüfungen können per Attribut an der Methode festgelegt werden, statt
  sie allein aus dem HTTP-Verb abzuleiten. Die besonders heiklen Endpunkte
  (Zurücksetzen, Jahresabschluss, Einstellungen, Logo, Beispieldaten) sind so
  gekennzeichnet.
- Der überflüssig gewordene Index `vbh_jrn_user_entry` entfällt (Migration 121).
- `composer.phar` ist nicht mehr Teil des Repositorys.

## [0.10.69] – 2026-07-28

### Behoben
- Drei Installations- und Anzeigefehler behoben

### Sonstiges
- Einführungsvideo in die README aufgenommen

## [0.10.68] – 2026-07-14

### Hinzugefügt
- **Mehrjahres-Trend** als Diagramm im Dashboard
- **Rücklagenverwaltung** nach § 62 AO: freie, zweckgebundene und
  Wiederbeschaffungsrücklage als kennzeichenbare Eigenkapital-Konten mit
  eigenem Bericht je Rücklagenart
- **Kurzbericht für Vorstandssitzungen** inklusive Corporate Design
- **Offene-Posten-Verwaltung**: Ad-hoc-Liste unbezahlter Forderungen mit
  Debitor, Betrag, Fälligkeit und Status (offen/bezahlt/storniert), inklusive
  Dashboard-Hinweis bei überfälligen Posten

### Behoben
- Race Condition beim Upsert von Berechtigungen
- Zusätzliche Diagnoseausgaben bei fehlgeschlagenen PATCH-Requests

### Dokumentation
- HANDBUCH.md um die vier neuen Präsidiums-Features ergänzt

## [0.10.63] – 2026-07-13

### Geändert
- Frontend modularisiert: die monolithische `App.vue` wurde in Composables
  (`useAuth`, `useYears`, `useAccounts`, `useBalances`, `useJournal`,
  `usePermissions`, `useSync`), Tab-Komponenten (Dashboard, Konten, Buchungen,
  Auswertungen), Dialoge (Konto, Buchung, Import) und Einstellungs-Panels
  zerlegt

### Behoben
- `toRefs`-Snapshot und Locale-Behandlung in `applySort` nach der
  Modularisierung korrigiert

## [0.10.0] – 2026-06-21

### Hinzugefügt
- Erste Veröffentlichung: CSV-CAMT-Import mit Dublettenerkennung,
  frei definierbarer Kontenrahmen, doppelte Buchführung (Soll/Haben, Journal),
  Zuordnung von Bankbuchungen und optionale Auto-Zuordnungsregeln

[Unreleased]: https://github.com/AndiMb/nc_vereinsbuchhaltung/compare/v0.16.0...HEAD
[0.16.0]: https://github.com/AndiMb/nc_vereinsbuchhaltung/compare/v0.15.0...v0.16.0
[0.15.0]: https://github.com/AndiMb/nc_vereinsbuchhaltung/compare/87e535b...v0.15.0
[0.14.0]: https://github.com/AndiMb/nc_vereinsbuchhaltung/compare/v0.13.0...87e535b
[0.13.0]: https://github.com/AndiMb/nc_vereinsbuchhaltung/compare/v0.12.0...v0.13.0
[0.12.0]: https://github.com/AndiMb/nc_vereinsbuchhaltung/compare/v0.11.2...v0.12.0
[0.11.2]: https://github.com/AndiMb/nc_vereinsbuchhaltung/compare/v0.11.1...v0.11.2
[0.11.1]: https://github.com/AndiMb/nc_vereinsbuchhaltung/compare/v0.11.0...v0.11.1
[0.11.0]: https://github.com/AndiMb/nc_vereinsbuchhaltung/compare/v0.10.69...v0.11.0
[0.10.69]: https://github.com/AndiMb/nc_vereinsbuchhaltung/compare/v0.10.68...v0.10.69
[0.10.68]: https://github.com/AndiMb/nc_vereinsbuchhaltung/compare/v0.10.63...v0.10.68
[0.10.63]: https://github.com/AndiMb/nc_vereinsbuchhaltung/compare/v0.10.46...v0.10.63
[0.10.0]: https://github.com/AndiMb/nc_vereinsbuchhaltung/releases/tag/v0.10.17
