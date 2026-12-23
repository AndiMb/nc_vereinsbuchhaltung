# Rechnungsmodul: Design

**Stand:** umgesetzt seit v0.43.0 (Epic #168). Offen ist nur der Abschnitt „Später“.

## Ziel

Der Verein stellt jederzeit Rechnungen in seinem Namen aus. Jede Rechnung landet als offene Forderung im System und wird beim Bankimport automatisch zugeordnet. Die Rechnungen erfüllen die Pflichtangaben nach § 14 Abs. 4 UStG und lassen sich als ZUGFeRD und XRechnung ausgeben.

## Entscheidungen

| Thema | Entscheidung |
| --- | --- |
| Buchungslogik | Ist-Prinzip. Rechnung = Dokument + offener Posten. Gebucht wird erst beim zugeordneten Bankumsatz. Kein Forderungskonto. |
| Platzierung | Eigener, optional aktivierbarer Reiter „Rechnungen“. |
| Bankabgleich | In „Buchungen → Zuzuordnen“ als stärkste Vorschlagsart, nicht im Einzug-Bankabgleich. |
| PDF | Serverseitig mit TCPDF 6.x (LGPL-3.0-or-later, eigenständige Fassung mit Schriften; die 7er-Linie ist nur noch eine Hülle über `tc-lib-pdf`), PDF/A-3b, GiroCode als Vektorgrafik. Der Renderer steht hinter einer eigenen Klasse und lässt sich austauschen. |
| E-Rechnung | `horstoeko/invoicesuite` (CII und UBL, XRechnung, Peppol). Hinter einem eigenen Interface `EInvoiceWriter` gekapselt. |
| Teilzahlungen | Von Anfang an über `settled_cents`. |
| Nummernkreise | `RE-{JJJJ}-{NNNN}` für Rechnungen, `ST-{JJJJ}-{NNNN}` für Stornorechnungen. |
| Mindestversion | Nextcloud 33 und PHP 8.2 (NC 31/32 sind EOL, TCPDF und invoicesuite verlangen PHP 8.2). |
| Umsatzsteuer | Kleinunternehmer, Befreiungstext oder Regelbesteuerung mit Steuersatz je Position. |

## Lizenz von mPDF

`invoicesuite` verlangt `mpdf/mpdf` (GPL-2.0-only), das mit der AGPL-3.0-or-later der App nicht kombinierbar ist. Die App hält es per `composer replace` aus dem Paket und lädt den Visualizer nie. Begründung und Pflege: [ADR-0002](../adr/0002-invoicesuite-fuer-die-e-rechnung.md).

## Rechtliche Leitplanken

- Pflichtangaben nach § 14 Abs. 4 UStG: Name und Anschrift von Verein und Empfänger, Steuernummer oder USt-IdNr., Ausstellungsdatum, fortlaufende Rechnungsnummer, Leistungsbeschreibung, Leistungszeitpunkt oder -zeitraum, Entgelt, Steuersatz und Steuerbetrag oder Befreiungshinweis.
- Kleinunternehmer (§ 19 UStG): kein USt-Ausweis, Pflichthinweis. Grenzen 25.000 € Vorjahr und 100.000 € laufend.
- E-Rechnung: Empfang seit 1.1.2025 Pflicht. Ausstellen B2B ab 2027 (Vorjahresumsatz über 800.000 €) und ab 2028 für alle. Kleinunternehmer und B2C sind ausgenommen (§ 34a UStDV).
- Storno ist eine Stornorechnung (EN16931 Typ 381), nie „Gutschrift“. Verweis auf die Ursprungsrechnung in BT-25.
- Aufbewahrung 8 Jahre. Festgeschriebene Rechnungen sind unveränderlich (GoBD). Bei E-Rechnungen ist das XML das Original.
- Ein echter Mitgliedsbeitrag ist keine Rechnung im Sinne des UStG (nicht steuerbar, UStAE 1.4). Er bleibt im Beitragsmodul.

## Datenmodell

Spalten stehen in den Migrationen und Entities (`lib/Db/Invoice*.php`, `Debtor.php`, `NumberRange.php`). Was man wissen muss:

- **Nur Ganzzahlen:** Mengen in Zehntausendsteln (`quantity_e4`), Rabatte und Steuersätze in Basispunkten (`discount_bp`, `tax_rate_bp`), Beträge in Cent. So kommen keine Rundungsfehler in die Summen.
- **Empfänger als Kopie:** `debtor_snapshot` friert die Anschrift beim Festschreiben ein.
- **Zahlungsbuch:** `vbh_invoice_payments` hält jede Zahlung mit Buchungssatz und Aufteilung auf die Erlöskonten fest, damit Teilzahlungen exakt rücknehmbar sind.
- **Dokumente:** `vbh_invoice_documents` mit Prüfsumme; Dateien liegen in Nextcloud unter `Vereinsbuchhaltung/Rechnungen/<Jahr>/`.
- **Nummern** werden beim Festschreiben in einer Transaktion mit Sperre vergeben.
- **Offener Posten:** `vbh_open_items` trägt zusätzlich `invoice_id`, `reference` und `settled_cents`.

Nach `issued_at` ist der Inhalt unveränderlich. Statuswechsel gehen über `AuditService`.

## Bankabgleich

Vorschlagsstufen für einen eingehenden Bankumsatz, stärkste zuerst:

1. Rechnungsnummer im Verwendungszweck (Regex aus dem Nummernkreis, normalisiert).
2. RF-Referenz (ISO 11649).
3. Betrag plus Name des Zahlers passt zu genau einer offenen Rechnung.
4. Betrag passt zu genau einer offenen Rechnung.

Importregeln buchen heute schon beim Import. Die Rechnungsprüfung läuft deshalb davor, die Regel greift nur ohne Rechnungstreffer. Der Import bucht selbst, wenn die Rechnungsnummer im Verwendungszweck steht, genau eine Rechnung passt und der Betrag dem offenen Rest entspricht (abschaltbar mit `invoice_auto_assign`). Alles andere liefert `/api/invoices/suggestions` für „Zuzuordnen".

Eine Teilzahlung erhöht `settled_cents` und verteilt sich im Verhältnis des noch offenen Anteils auf die Erlöskonten der Positionen (größte Reste, kein Cent geht verloren); mit der letzten Zahlung stimmen die Summen je Konto exakt. Das Zahlungsbuch (`InvoicePaymentLedger`) nimmt eine Zahlung zurück, wenn ihr Buchungssatz verschwindet.

**Storno:** Die Stornorechnung trägt negative Mengen und Beträge, die Anschrift des Originals und einen eigenen Nummernkreis. Sie hat keinen offenen Posten. War die Rechnung schon bezahlt, bleibt die Zahlung gebucht; die Rückzahlung wird wie jede Auszahlung dem Erlöskonto zugeordnet, der Betrag steht als `refundDueCents` in der Stornorechnung. Für XRechnung kehrt der Writer die Vorzeichen für den Typ 381 wieder um.

## Rollen

- Revisor: lesen.
- Buchhalter: Entwürfe anlegen und bearbeiten.
- Verwalter: festschreiben, versenden, stornieren.

## Entscheidungen aus der Umsetzung

- **Mahnwesen** ist ein eigener `InvoiceDunningService` und kein verallgemeinerter `DunningLadderService`. Die Mahntreppe der Beiträge hängt an Mitgliedern, Forderungen, Lastschrift-Stufen und Mitglieder-Sprache; Rechnungen haben Empfänger mit E-Mail, Teilzahlungen und ein PDF. Beide teilen nur den GiroCode-Erzeuger. Stufen: Erinnerung, 1. und 2. Mahnung, Fristen und Texte in den Einstellungen. Der Hintergrundjob mahnt nur auf ausdrücklichen Wunsch. Mahngebühren und Verzugszinsen gibt es nicht.
- **Wiederkehrende Rechnungen:** Ein Plan speichert die Positionen als JSON in der Form des Editors. Angelegt und bearbeitet wird er im Rechnungseditor selbst (Art „wiederkehrend“ statt Rechnungsdaten und Festschreiben, kein Autosave); ein Reiter „Wiederkehrend“ in der Rechnungsliste zeigt die Pläne, das Rechnungsdetail bietet eine Abkürzung mit Vorbelegung. Termine rechnen vom Beginn aus, ein neuer oder fortgesetzter Plan holt nichts nach. Der Stundenjob legt Entwürfe an, auf Wunsch schreibt er fest, erzeugt PDF und E-Rechnung und versendet.
- **RF-Referenz:** aus der Rechnungsnummer abgeleitet (nur ASCII, höchstens 21 Zeichen), im PDF als zweite Zeile unter dem Verwendungszweck und im GiroCode als strukturierte Referenz (ersetzt dort den freien Text). Der Bankabgleich erkennt sie unabhängig von der Einstellung als stärkste Stufe.
- **Kassenprüfung:** Der Ordner `rechnungen/` im Beleg-ZIP, nach Rechnungsdatum gewählt, mit Übersicht (CSV) und Prüfsummenliste samt Befund (ok, changed, missing).
- **Reset:** Vorlagen, Pläne und Mahnungen fallen mit den Konten weg, Empfänger und Nummernkreise bleiben.

## Später
Beitragsrechnung als Dokumenttyp, Soll-Buchung mit Forderungskonto, Angebot und Auftragsbestätigung, Eingangsrechnungen lesen.
