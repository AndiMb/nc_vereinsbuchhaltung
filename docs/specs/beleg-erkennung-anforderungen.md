# Anforderungen: Belegerkennung mit lokaler KI

Stand: 24.10.2026 · Status: abgestimmt (Brainstorming), Design in `docs/specs/beleg-erkennung-design.md`

## Ziel

Wer bucht, soll Belege nicht mehr abtippen. Die App liest die wichtigsten Angaben aus dem Beleg und füllt die Buchung vor. Ein Mensch prüft und bestätigt immer.

## Entscheidungen aus dem Brainstorming

| Frage | Entscheidung |
|---|---|
| Belegarten | gemischt: PDF-Rechnungen mit Textebene **und** Fotos/Scans |
| Auslöser | beides: Knopf „Beleg auslesen“ **und** abschaltbare Automatik für neue Belege |
| Felder | Betrag, Datum, Firma, Rechnungsnummer, MwSt.-Satz/-Betrag, IBAN, Konto (Kostenstelle folgt dem Konto) |
| Anbieter | nur lokal; durchgesetzt über eine Freigabe in den Einstellungen mit ausdrücklicher Bestätigung |
| E-Rechnung | ZUGFeRD/Factur-X wird ohne KI gelesen und hat Vorrang |
| Kontierung | zuerst Historie (gleiche Firma, Bankregeln), sonst wählt die KI aus dem Kontenplan |
| Rechte | wer buchen darf (Buchhalter+); kein Self-Service |

## Funktionale Anforderungen

- **F1** Die Erkennung nutzt ausschließlich die Nextcloud-TaskProcessing-API, ohne eigene LLM-Anbindung, API-Keys oder Modellwahl in der App.
- **F2** E-Rechnungen (ZUGFeRD/Factur-X-PDF mit eingebettetem XML) werden deterministisch ausgelesen, ohne KI-Aufruf.
- **F3** PDFs mit Textebene: Text in PHP extrahieren, dann ein Textmodell (`core:text2text`).
- **F4** Fotos (JPEG/PNG/WebP/GIF): ein Bildmodell (`core:analyze-images`), sofern die Instanz es anbietet.
- **F5** Erkannte Felder: Gesamtbetrag (brutto), Währung, Belegdatum, Firma, Rechnungsnummer, MwSt.-Zeilen (Satz, Betrag), IBAN des Rechnungsstellers.
- **F6** Kontovorschlag in dieser Reihenfolge:
  1. Konto früherer Buchungen mit Belegen derselben Firma,
  2. Bankregel, deren Suchwert zur Firma passt,
  3. Auswahl der KI aus den bebuchbaren Konten.
  Die Herkunft wird angezeigt.
- **F7** Knopf „Beleg auslesen“ an jedem Beleg im Eingangskorb und an Belegen einer Buchung.
- **F8** Optionale Automatik: Neue Belege im Wächter-Ordner und neue Uploads werden im Hintergrund ausgelesen, gedrosselt.
- **F9** Ergebnisse sind nur Vorschläge. Sie füllen den Buchungsdialog vor und sind als „vom Assistenten erkannt“ markiert. Es wird nie automatisch gebucht.
- **F10** Ändert sich eine Belegdatei, verfällt ihr Ergebnis.

## Nicht-funktionale Anforderungen

- **N1 Datenschutz:** Die Funktion ist zunächst aus. Freischalten darf nur ein Verwalter, mit der Bestätigung „Der KI-Anbieter dieser Nextcloud läuft lokal“. Wer und wann bestätigt hat, steht im Protokoll.
- **N2 Ohne KI-Anbieter funktionsfähig:** Ist kein passender Aufgabentyp verfügbar, verschwinden Knopf und Automatik. E-Rechnungen funktionieren trotzdem (F2).
- **N3 Robustheit:** Jedes Feld wird einzeln geprüft (Betrag > 0, Datum plausibel, IBAN-Prüfsumme, Konto existiert und ist bebuchbar). Ungültige Felder bleiben leer.
- **N4 Asynchron:** Die Oberfläche blockiert nicht. Ein Status „wird ausgelesen…“ läuft, bis das Ergebnis da ist oder die Erkennung fehlschlägt.
- **N5 Kompatibilität:** NC 31–35. Fehlende Aufgabentypen älterer Versionen werden zur Laufzeit erkannt und nicht vorausgesetzt.
- **N6 Zweisprachig:** Oberfläche, Hilfe und Handbuch auf Deutsch und Englisch.

## Akzeptanzkriterien

- [ ] Eine ZUGFeRD-Rechnung füllt Betrag, Datum, Firma, Rechnungsnummer, MwSt. und IBAN exakt, ohne Aufgabe in TaskProcessing.
- [ ] Ein PDF mit Textebene und ein Kassenbon-Foto liefern Vorschläge, wenn ein lokaler Anbieter eingerichtet ist.
- [ ] Bei einer Firma mit früheren Buchungen wird deren Konto vorgeschlagen, Herkunft „frühere Buchung“.
- [ ] Ohne Freigabe oder ohne Anbieter: kein Knopf, kein Hintergrundlauf (E-Rechnungen ausgenommen).
- [ ] Ein unbrauchbares KI-Ergebnis führt zu leeren Feldern und einem Hinweis, nie zu erfundenen Werten in geprüften Feldern.
- [ ] Bei jedem Vorschlag ist erkennbar, dass er vom Assistenten stammt.

## Nicht im Umfang (v1)

- Reine Bild-PDFs (Scan ohne Textebene): Die Erkennung meldet „nicht lesbar“, siehe Design §9.
- Reine XRechnung-XML-Dateien: Der Eingangskorb nimmt heute kein XML an.
- Automatisches Zuordnen eines Belegs zu einem Bankumsatz: naheliegende Ausbaustufe, siehe Design §11.
- MwSt. **buchen**: Die App kennt keine Umsatzsteuer; erkannte MwSt. ist nur Information.
