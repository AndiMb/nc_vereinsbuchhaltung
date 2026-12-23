# Belegerkennung mit lokaler KI (Entwurf)

**Stand:** Entwurf vom 24.10.2026, Anforderungen eingearbeitet. **Der KI-Teil ist nicht umgesetzt.** Ohne KI gibt es seit v0.60.0 das Vorbelegen aus E-Rechnungen und Text-PDFs samt Kontovorschlag aus der Historie (siehe [konzepte.md](../konzepte.md), „Buchung aus Beleg vorbelegen“). Vor einer Umsetzung ist zu prüfen, was dieser Entwurf davon übernehmen kann, vor allem Tabelle (§4.2), API (§7) und `EInvoiceReader`.

## Anforderungen

Die App liest Angaben aus dem Beleg und füllt die Buchung vor. Ein Mensch prüft und bestätigt immer.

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

- **N1 Datenschutz:** Die Funktion ist zunächst aus. Freischalten darf nur ein Verwalter, mit der Bestätigung „Der KI-Anbieter dieser Nextcloud läuft lokal“. Wer und wann bestätigt hat, steht im Protokoll.
- **N2 Ohne KI-Anbieter funktionsfähig:** Ist kein passender Aufgabentyp verfügbar, verschwinden Knopf und Automatik. E-Rechnungen funktionieren trotzdem (F2).
- **N3 Robustheit:** Jedes Feld wird einzeln geprüft (Betrag > 0, Datum plausibel, IBAN-Prüfsumme, Konto existiert und ist bebuchbar). Ungültige Felder bleiben leer.
- **N4 Asynchron:** Die Oberfläche blockiert nicht. Ein Status „wird ausgelesen…“ läuft, bis das Ergebnis da ist oder die Erkennung fehlschlägt.
- **N5 Kompatibilität:** alle unterstützten Nextcloud-Versionen. Fehlende Aufgabentypen älterer Versionen werden zur Laufzeit erkannt und nicht vorausgesetzt.
- **N6 Zweisprachig:** Oberfläche, Hilfe und Handbuch auf Deutsch und Englisch.

**Nicht im Umfang:** Bild-PDFs ohne Textebene (§9), XRechnung als XML-Datei, automatische Zuordnung zum Bankumsatz (§11), MwSt. buchen (bleibt reine Information), Self-Service.

## 1. Ausgangslage

| Baustein | Heute | Nutzen für die Erkennung |
|---|---|---|
| Belegablage | `AttachmentStorageService`, Modi `appdata` / `user` / `watch`. Verknüpfte Belege tragen `fileId` + `fileOwner`. | Woher die Datei kommt und **wem** sie gehört (§4.3) |
| Eingangskorb | `AttachmentWatchFolderService::inbox()`: Dateien im Wächter-Ordner ohne Buchung (`fileId`, `mime`, `mtime`) | Haupteinstieg für „Beleg auslesen“ |
| Konten | `Account` mit `costCenterId`. Die Kostenstelle („Auswertungsgruppe“) hängt **am Konto**. | F6: Ein Kontovorschlag genügt, die Kostenstelle folgt. |
| Bankregeln | `Rule` (`matchField`, `matchValue`, `contraAccountId`) | Zweite Quelle des Kontovorschlags (F6.2) |
| IBAN-Prüfung | `IbanValidator` | N3 |
| Protokoll | `AuditService` | N1: Freigabe protokollieren |
| Rechte | `PermissionMiddleware`: GET = lesen (Revisor+), sonst schreiben (Buchhalter+) | Anforderung „wer buchen darf“ ohne Sonderregeln |
| Umsatzsteuer | **nicht vorhanden** | Erkannte MwSt. ist reine Information. |

### 1.1 TaskProcessing in NC 31–35 (geprüft am Server-Quelltext)

| Aufgabentyp | ID | ab NC | Eingabe |
|---|---|---|---|
| `TextToText` | `core:text2text` | 30 | `input: Text` |
| `AnalyzeImages` | `core:analyze-images` | **32** | `images: ListOfImages` (Datei-IDs), `input: Text` |
| `ImageToTextOpticalCharacterRecognition` | `core:image2text:ocr` | **33** | Bilder |

`integration_openai` bietet Anbieter für alle drei an. Gegen ein lokales Ollama (OpenAI-kompatibler Endpunkt) muss das im Prototyp (§10, P1) noch bestätigt werden.

**Zwei harte Randbedingungen aus `OC\TaskProcessing\Manager`:**
1. **Datei-Eingaben** prüft `validateUserAccessToFile()`. Die Datei-ID muss in einem Mount **des Aufgaben-Nutzers** liegen, und Aufgaben ohne Nutzer dürfen gar keine Dateien übergeben. Belege in AppData lassen sich deshalb **nicht** an ein Bildmodell übergeben.
2. Die OCP-Stubs der App stehen auf `^30.0`, die Klassen ab NC 32 fehlen dort. Die App verwendet deshalb **nur ID-Strings** und erkennt die Verfügbarkeit zur Laufzeit über `getAvailableTaskTypes()` (N5).

## 2. Begriffe

| Begriff | Bedeutung |
|---|---|
| **Erkennung** | Ein Datensatz je Belegdatei: Status, Weg, Ergebnis. |
| **Weg** | `einvoice` (XML aus dem PDF), `text` (PDF-Text → Textmodell), `image` (Bild → Bildmodell) |
| **Vorschlag** | Das geprüfte, normalisierte Ergebnis (§5). Es gibt nur Felder, die die Prüfung bestanden haben. |
| **Freigabe** | Die Einstellung, die KI-Wege erlaubt, samt Bestätigung „Anbieter läuft lokal“ (N1) |

## 3. Ablauf

```
 Knopf / Automatik
        │
        ▼
 ReceiptRecognitionService::start(Quelle)
        │  Quelle = Eingangskorb-Datei (fileId) oder Beleg (attachmentId)
        │  vorhandene, aktuelle Erkennung? → zurückgeben
        ▼
 ┌─ E-Rechnung im PDF? ──ja──► EInvoiceReader ──► Vorschlag (sofort, status=done)
 │        nein
 │  Freigabe + Aufgabentyp verfügbar? ──nein──► status=unsupported
 │        ja
 ├─ PDF: Text extrahieren ── Text zu kurz? ──► status=unreadable
 │        └─► Task core:text2text (Prompt + Text + Kontenliste)
 └─ Bild: Task core:analyze-images (Datei-ID, Nutzer = Dateibesitzer)
        │  customId = "receipt:<erkennungsId>", status=pending
        ▼
 TaskProcessing-Worker (Cron / occ background-job:worker)
        │
        ▼
 TaskSuccessfulEvent / TaskFailedEvent  →  ReceiptTaskListener (filtert appId)
        │
        ▼
 ReceiptResultParser (JSON → geprüfte Felder) → AccountSuggester → status=done
        │
        ▼
 Oberfläche fragt GET …/recognition ab (alle 3 s, solange pending)
```

## 4. Backend-Bausteine

### 4.1 Neue Klassen

| Klasse | Aufgabe |
|---|---|
| `Service/ReceiptRecognition/ReceiptRecognitionService` | Fassade: `capabilities()`, `start()`, `get()`, Invalidierung. Wählt den Weg, legt Aufgaben an. |
| `Service/ReceiptRecognition/EInvoiceReader` | Findet die eingebettete `factur-x.xml` / `zugferd-invoice.xml` im PDF, entpackt sie (FlateDecode) und liest die CII-Felder per XPath. Ohne Fremdbibliothek, nur die benötigten Felder. |
| `Service/ReceiptRecognition/PdfTextExtractor` | Liest die Textebene, über `smalot/pdfparser` (LGPL-3.0, PHP ≥ 7.1, wie php-qrcode in `vendor/`) |
| `Service/ReceiptRecognition/PromptBuilder` | Baut einen festen englischen Prompt mit JSON-Schema und Kontenliste (§6) |
| `Service/ReceiptRecognition/ReceiptResultParser` | Holt das JSON aus der Antwort (Codezäune, erstes `{…}`) und prüft jedes Feld einzeln (N3) |
| `Service/ReceiptRecognition/AccountSuggester` | F6: Historie → Bankregel → KI-Wahl |
| `Listener/ReceiptTaskListener` | Reagiert auf `TaskSuccessfulEvent` / `TaskFailedEvent` mit `appId = vereinsbuchhaltung` |
| `BackgroundJob/ReceiptRecognitionJob` | Automatik (F8), alle 15 min, höchstens 10 neue Aufgaben je Lauf |
| `Controller/ReceiptRecognitionController` | REST (§7) |
| `Db/ReceiptRecognition` + `Mapper` | Tabelle (§4.2) |

### 4.2 Tabelle `vbh_receipt_recognitions`

| Spalte | Typ | Inhalt |
|---|---|---|
| `id` | bigint, PK | |
| `user_id` | string(64) | `Application::BOOK` wie überall |
| `source_key` | string(64), **unique** mit `user_id` | `file:<fileId>` oder `att:<attachmentId>`. Ein verknüpfter Beleg nutzt `file:`, damit Eingangskorb und Buchung dasselbe Ergebnis sehen. |
| `file_etag` | string(64), null | ETag beim Start. Weicht er ab, verfällt das Ergebnis (F10). |
| `status` | string(16) | `pending` · `done` · `failed` · `unsupported` · `unreadable` |
| `method` | string(16), null | `einvoice` · `text` · `image` |
| `task_id` | bigint, null | TaskProcessing-ID, nur zur Fehlersuche und zum Abbrechen |
| `result` | text (JSON), null | Vorschlag (§5) |
| `vendor_key` | string(255), null, Index | normalisierter Firmenname (klein, ohne Rechtsform, ohne Satzzeichen). Schlüssel für die Historie (F6.1). |
| `error` | string(255), null | kurzer Grund, übersetzbar über einen Code |
| `created_by` / `created_at` / `updated_at` | | |

Die Kontohistorie entsteht ohne eigene Tabelle: Erkennung (`vendor_key`) → `source_key` → `Attachment` (`file_id`) → `Journal` → Gegenzeile → Konto. Häufigstes Konto der letzten 24 Monate.

### 4.3 Wer ist Aufgaben-Nutzer?

| Belegablage | Text-Weg | Bild-Weg |
|---|---|---|
| `watch` / `user` (Datei im Home von `storage_user`) | Nutzer = angemeldeter Nutzer | Nutzer = **`fileOwner` bzw. `storage_user`** (nur dort besteht Zugriff) |
| `appdata` | Nutzer = angemeldeter Nutzer (der Text wird inline übergeben) | **nicht möglich** → `unsupported`, Hinweis „Fotos werden nur bei Ablage in Nextcloud-Dateien ausgelesen“ |

Folge: Bild-Aufgaben erscheinen unter dem Ablage-Nutzer. Im Prototyp ist zu prüfen, ob sie in dessen Assistant-Verlauf sichtbar werden (§10, P3).

### 4.4 Einstellungen (`IConfig`, App-Werte)

| Schlüssel | Werte | Wer |
|---|---|---|
| `receipt_ai_enabled` | `0` / `1` | Verwalter. Beim Einschalten ist die Bestätigung Pflicht, `AuditService` schreibt Nutzer und Zeitpunkt mit. |
| `receipt_ai_auto` | `0` / `1` | Verwalter, nur wirksam bei `enabled=1` |

E-Rechnungen werden **unabhängig** von der Freigabe gelesen (N2): Es verlässt nichts den Server.

## 5. Vorschlag (Feld `result`)

```json
{
  "amountCents": 11900,
  "currency": "EUR",
  "date": "2026-10-20",
  "vendor": "Muster Sport GmbH",
  "invoiceNo": "R-2026-4711",
  "vat": [{ "ratePercent": 19, "cents": 1900 }],
  "iban": "DE02120300000000202051",
  "account": { "id": 42, "source": "history" },
  "method": "text"
}
```

Prüfregeln (`ReceiptResultParser`, N3). Ein ungültiges Feld wird `null`, der Rest bleibt erhalten:

- `amountCents`: Ganzzahl > 0 und < 10 Mio. €. Die KI liefert den Betrag als Dezimalzahl, er wird in PHP in Cent gerechnet.
- `date`: ISO-Datum, nicht in der Zukunft, nicht älter als 10 Jahre
- `iban`: `IbanValidator`
- `vat`: Summe ≤ Betrag, Satz zwischen 0 und 30
- `account.id`: existiert, ist bebuchbar und nicht gesperrt. Andernfalls wird `account` `null`.
- `vendor` / `invoiceNo`: getrimmt, auf 120 bzw. 60 Zeichen gekürzt, Steuerzeichen entfernt

## 6. Prompt (Text- und Bild-Weg gleich)

- Englisch, weil lokale Modelle Formatvorgaben auf Englisch am zuverlässigsten befolgen. Die Belegsprache spielt keine Rolle.
- Inhalt:
  1. Rolle und Aufgabe in einem Satz.
  2. Ein JSON-Schema mit genau den Feldern aus §5 (ohne `account.source`).
  3. „Use null if unsure, never guess.“
  4. Die Liste der bebuchbaren **Aufwandskonten** als `id: Nummer Name`. Nur Aufwand, denn Belege im Eingangskorb sind fast immer Rechnungen. Ertragskonten folgen erst, wenn Bedarf besteht.
  5. Beim Text-Weg: der PDF-Text, auf etwa 12.000 Zeichen gekürzt.
- Die KI-Kontowahl wird nur verwendet, wenn Historie und Bankregeln nichts liefern (F6).
- Prompts liegen versioniert im Code (`PromptBuilder::VERSION`). Die Version steht im Ergebnis, damit spätere Prompt-Änderungen nachvollziehbar bleiben.

## 7. REST-API

| Methode | Pfad | Antwort / Zweck | Recht |
|---|---|---|---|
| GET | `/api/receipt-recognition/capabilities` | `{einvoice: true, text: bool, image: bool, enabled, auto}` | lesen |
| POST | `/api/attachments/inbox/{fileId}/recognition` | startet bzw. liefert die Erkennung einer Eingangskorb-Datei | schreiben |
| GET | `/api/attachments/inbox/{fileId}/recognition` | Status + Vorschlag | lesen |
| POST | `/api/attachments/{id}/recognition` | dasselbe für einen Beleg einer Buchung | schreiben |
| GET | `/api/attachments/{id}/recognition` | | lesen |
| PUT | `/api/settings/receipt-recognition` | `{enabled, auto, confirmLocal}` | Verwalter |

`text` und `image` sind nur `true`, wenn die Freigabe besteht **und** der Aufgabentyp verfügbar ist. Der Bild-Weg verlangt zusätzlich eine Ablage außerhalb von AppData.

## 8. Oberfläche

| Ort | Änderung |
|---|---|
| `SettingsAttachments.vue` | Abschnitt „Belegerkennung“: Status der Aufgabentypen (Text / Bild verfügbar?), Schalter mit Bestätigungsdialog (NcModal), Schalter „Automatisch auslesen“, Hinweis auf `occ background-job:worker` |
| Eingangskorb in `BookingsTab.vue` | je Datei ein Knopf „Auslesen“ bzw. Status-Chip. Ist das Ergebnis da: Kurzzeile „119,00 € · 20.10.2026 · Muster Sport GmbH“ und Aktion „Buchung anlegen“. |
| `BookingDialog.vue` | nimmt optional einen Vorschlag entgegen und füllt Datum, Betrag, Text (`Firma – Rechnungsnummer`), Belegnummer (`documentRef` = Rechnungsnummer) und Gegenkonto vor. Jedes vorbelegte Feld trägt die Marke „erkannt“; sie verschwindet, sobald das Feld bearbeitet wird. IBAN und MwSt. stehen als Information unter dem Formular. |
| neues Composable `useReceiptRecognition.js` | Modul-Singleton wie `useAttachmentInbox`, pollt nur Einträge mit `pending` |

## 9. Fehler und Grenzen

| Fall | Verhalten |
|---|---|
| Bild-PDF ohne Textebene | `unreadable`, Hinweis „Bitte als Foto oder Text-PDF ablegen“. Rasterisieren über `IPreview` hängt an Imagick und Ghostscript und ist deshalb erst eine spätere Ausbaustufe. |
| Kein Worker / AJAX-Cron | Aufgaben bleiben `pending`. Nach 30 min zeigt die Oberfläche einen Hinweis mit Verweis auf das Handbuch. |
| `TaskFailedEvent` | `failed` mit Code. Der Knopf heißt dann „Erneut versuchen“ (neue Aufgabe). |
| Datei geändert / gelöscht | Abweichender ETag: Die Erkennung gilt als veraltet und wird beim nächsten Abruf neu gestartet. Gelöschte Datei: Die Zeile wird beim Scan entfernt. |
| Freigabe zurückgenommen | laufende Aufgaben über `cancelTask()` abbrechen, vorhandene Ergebnisse bleiben (sie sind schon lokal) |

## 10. Prototyp vor der Umsetzung

- **P1** `nextcloud-test` (NC 34) mit `integration_openai` und Ollama: Funktionieren `core:text2text` und `core:analyze-images` gegen den OpenAI-kompatiblen Endpunkt von Ollama? Welches Vision-Modell liest Kassenbons brauchbar (z. B. Qwen-VL, Llama-Vision, Gemma 3)?
- **P2** Treffsicherheit an 20 echten Vereinsbelegen (10 PDF, 10 Fotos) messen: Anteil korrekter Felder je Weg.
- **P3** Erscheinen App-Aufgaben im Assistant-Verlauf des Ablage-Nutzers?
- **P4** Laufzeit pro Beleg auf typischer Vereinshardware (CPU ohne GPU). Davon hängt die Drosselung der Automatik ab.

## 11. Spätere Ausbaustufen

1. Abgleich mit Bankumsätzen: Betrag gleich, Datum ±14 Tage, Firma ähnlich zum Zahlungsempfänger. Treffer bekommen den Vorschlag „Beleg vormerken“. Das ist vermutlich der größte Nutzen, weil die meisten Buchungen in der App aus Bankumsätzen entstehen.
2. XRechnung-XML im Eingangskorb zulassen (`application/xml`)
3. Bild-PDFs über `IPreview` oder `core:image2text:ocr` (NC 33+)
4. Offener Posten „Zu zahlen“ aus erkannter IBAN und Betrag

## 12. Umsetzungsreihenfolge

1. Tabelle, Entity, Mapper, `EInvoiceReader` mit Tests (eigenständig nützlich, ohne KI)
2. `PdfTextExtractor`, `PromptBuilder`, `ReceiptResultParser`, `AccountSuggester` mit Tests (feste Antworten, kein LLM)
3. Service, Listener, Controller, Einstellungen, Protokoll
4. Oberfläche: Einstellungen, Eingangskorb, Vorbelegung im Buchungsdialog
5. Automatik-Job
6. Handbuch, Hilfe, CHANGELOG (DE/EN)
