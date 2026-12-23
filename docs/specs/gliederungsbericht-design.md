# Gliederungsbericht mit Vorlagen

**Stand:** umgesetzt seit v0.38.0, die Anforderungen sind hier eingearbeitet. Der Code verweist auf §3.2 und §4, die Nummern bleiben deshalb stehen. Spätere Ausbauten (Vorlagen verwalten, visuelle Ansicht, Ist aus einem Dimensionswert) stehen in [konzepte.md](../konzepte.md).

## 1. Ziel und Anforderungen

Dieselben Plan- und Ist-Zahlen in frei wählbarer Gliederung ausgeben, etwa für einen Zuwendungsgeber (Einnahmen und Ausgaben, darin ideell und Projekte) und für den Vorstand (Ergebnis je Bereich und Projekt). Statt fester Sonderberichte gibt es einen einstellbaren Bericht; beide Darstellungen sind nur Vorlagen.

- **Vollständig:** Kein Konto zählt doppelt oder gar nicht. Konten ohne Sphäre bekommen einen eigenen Abschnitt.
- **Gleiche Zahlen** wie Finanzplan, Saldenliste, Sphären- und Kostenstellenbericht.
- **Umgruppieren nur im Bericht:** Gruppen fassen Kostenstellen oder Konten zusammen, ohne Stammdaten zu ändern.
- **Kontenrahmen egal:** Vorlagen enthalten keine Kontonummern, außer bewusst gewählten Konten in Gruppen.
- **Bezeichnung = Kontoname.** Abweichende Namen löst der Verein durch Umbenennen.
- **Rücklagen** sind gewöhnliche Konten ohne Sonderbehandlung.
- **Verwendungsnachweis:** dieselbe Vorlage mit Plan, Ist und Differenz.
- Ohne Sphären oder Kostenstellen erscheint ein Hinweis statt eines leeren Berichts.

Nicht enthalten: eingefrorener Planstand als Spalte, XLSX-Export, eigene Zeilenbezeichnungen je Vorlage.

## 2. Begriffe

| Begriff | Bedeutung |
|---|---|
| **Vorlage** | Name + **Definition** (JSON). Alle Vorlagen liegen in der Datenbank; die mitgelieferten legt die App einmalig je Verein an (§5). |
| **Abschnitt** | Knoten der Definition mit Titel, Filter, Unterabschnitten **oder** Gliederungsebenen und optionaler Fußzeile. |
| **Filter** | Einschränkung auf Kontoart (`income`/`expense`), Sphäre (inkl. `none`) und/oder Berichtsgruppe. Er wird von oben nach unten geschnitten. |
| **Ebene** | Dynamische Gruppierung innerhalb eines Abschnitts nach `type`, `sphere`, `group` oder `account`. |
| **Berichtsgruppe** | Ergebnis von *Kostenstelle des Kontos* + *Umgruppierung der Vorlage*. |
| **Zeilenliste** | Ergebnis der Berechnung: flache Liste in Vorordnung mit `depth`. Bildschirm, Druck und CSV lesen dieselbe Liste (wie bei `BudgetOverviewService`). |
| **Zusammenfassung** | Abschnitt mit `summary: true`. Er zählt Konten erneut (z. B. nach Hauptgruppe) und ist von Doppelprüfung und Gesamtsumme ausgenommen. |

## 3. Datenmodell

### 3.1 Tabelle `vbh_report_templates` (Migration `Version000161Date20261017000000`)

Name, Position und `definition` (JSON nach §3.2, immer normalisiert gespeichert). Entity `Db/ReportTemplate`.

**Warum JSON statt Tabellen:** Die Definition ist ein kleiner Baum (unter 5 KB), wird immer als Ganzes gelesen und geschrieben und nie per SQL durchsucht. Normalisierte Tabellen für Abschnitte, Ebenen und Gruppen brächten nur Joins und Migrationsaufwand. Die Validierung übernimmt `ReportDefinition` (§3.3).

### 3.2 Definition (Schema-Version 1)

```jsonc
{
  "version": 1,
  "columns": [
    { "source": "plan",   "periodOffset": -1 },   // Plan Vorjahr
    { "source": "actual", "periodOffset": -1 },   // Ist Vorjahr
    { "source": "plan",   "periodOffset": 0 },    // Plan gewählte Periode
    { "source": "actual", "periodOffset": 0 },
    { "source": "diff",   "periodOffset": 0 }     // Ist − Plan, Färbung wie Finanzplan
  ],
  "showPlanNotes": false,                         // Notizen der Periode mit Offset 0
  "groups": [                                     // optional
    { "key": "wettbewerbe", "label": "Wettbewerbe", "costCenters": ["54"], "accounts": [] },
    { "key": "ersatz", "label": "Ersatzprojekte Chorfest 2020",
      "costCenters": [], "accounts": [311, 312, 313, 314, 315] }   // Konto-IDs inkl. Unterkonten
  ],
  "sections": [ /* Abschnitt, rekursiv */ ],
  "grandTotal": { "label": "Saldo" }              // null = keine Gesamtzeile
}
```

**Abschnitt**

```jsonc
{
  "title": "Ideeller Bereich",                    // leer = keine Überschrift
  "filter": { "types": ["income"], "spheres": ["ideell"], "groups": null },
  "summary": false,
  "hideEmpty": true,                              // alle Spalten 0 → ausblenden
  // genau eins von beiden:
  "sections": [ … ],
  "levels": [
    { "by": "group",   "footer": { "label": "Summe der Titelgruppe" }, "hideEmpty": true },
    { "by": "account", "depth": "plan", "ancestors": false }
  ],
  "footer": { "label": "Ergebnis ideeller Bereich" }   // null = keine Fußzeile
}
```

| Feld | Werte | Regel |
|---|---|---|
| `filter.types` | `income`, `expense` | null = beide |
| `filter.spheres` | `ideell`, `vermoegensverwaltung`, `zweckbetrieb`, `wirtschaftlich`, `none` | `none` = Konto ohne Sphäre |
| `filter.groups` | `t:<key>` (Gruppe der Vorlage) oder `cc:<Kostenstelle>` | selten gebraucht, z. B. ein Projekt einzeln herausstellen |
| `levels[].by` | `type`, `sphere`, `group`, `account` | `account` darf nur als **letzte** Ebene stehen. Jedes Merkmal höchstens einmal. |
| `levels[].depth` | `plan`, `0`–`9`, `all` | nur bei `account`. Gleiche Bedeutung wie im Finanzplan. |
| `levels[].ancestors` | bool | nur bei `account`: Oberkonten außerhalb des Filters als Zwischenüberschrift zeigen (§4.3) |
| `footer.label` | Text | Wert siehe §4.4 |

Ist die **letzte Ebene nicht** `account`, erscheint jede Gruppe dieser Ebene als **eine Wertzeile**. Ein Beispiel ist die Verbandsfassung: je Projekt die Zeilen „Einnahmen“ und „Ausgaben“, darunter die Fußzeile „Differenz“.

### 3.3 `lib/Service/Report/ReportDefinition.php` (rein, statisch)

- `normalize(array $raw): array`: setzt Standardwerte, entfernt unbekannte Felder und kürzt Texte (Titel ≤ 255 Zeichen).
- `validate(array $def): list<string>`: liefert Fehlermeldungen (übersetzt). Leer bedeutet gültig.
  - Schema-Version, erlaubte Enum-Werte, `account` nur als letzte Ebene, keine doppelten Merkmale in einer Kette
  - Gruppenschlüssel eindeutig, jede Kostenstelle höchstens in einer Gruppe, jedes Konto höchstens einmal in `groups[].accounts`
  - Tiefe der Abschnitte ≤ 4, höchstens 8 Spalten
- Gespeichert wird nur eine Definition, die `validate()` ohne Fehler übersteht. Sonst antwortet der Controller mit **422** und `{errors: [...]}`.

## 4. Rechenmaschine

### 4.1 Aufbau

```
                     ┌──────────────────────────────┐
 Vorlage ──────────► │  StructuredReportService     │  lädt Daten, löst Perioden auf
 (Datenbank)         │  ::build(userId, tpl, period)│
                     └──────────────┬───────────────┘
   accounts, groupOf, values[col][accountId], notes
                                    ▼
                     ┌──────────────────────────────┐
                     │ StructuredReportBuilder      │  rein, statisch, ohne DB
                     │ ::rows(def, input) → rows    │  (Muster BudgetTree)
                     └──────────────┬───────────────┘
            ┌───────────────────────┼─────────────────────────┐
            ▼                       ▼                         ▼
   ReportTemplateController  GliederungsberichtRenderer   CsvExportService
   ::evaluate (JSON)         (Druckseite)                 ::gliederungsbericht
            ▼
   StructuredReportView.vue
```

**`lib/Service/Report/CostCenterResolver.php`:** `resolve(Account): {key, code, name}` für alle drei Modi. Auch `costCenterReport()` nutzt ihn. Damit gibt es genau eine Stelle, die „Konto → Kostenstelle“ kennt.

**Berichtsgruppe eines Kontos** (`StructuredReportService::groupOf`):
1. Steht das Konto oder sein **nächster** Vorfahr in `groups[].accounts`, gilt diese Gruppe. Die tiefste Angabe gewinnt.
2. Sonst: Steht die Kostenstelle in `groups[].costCenters`, gilt diese Gruppe.
3. Sonst: Die Gruppe ist die Kostenstelle selbst (Schlüssel = Code, Name = Kostenstellenname).
4. Ohne Kostenstelle gilt die Gruppe `''` mit dem Namen „(ohne Auswertungsgruppe)“.

Jahreskonten wie `111 51 2021` landen schon über Regel 3 bei Kostenstelle 51, eine Umgruppierung ist dafür nicht nötig. Konto-IDs, die es nicht mehr gibt, werden ignoriert.

**Wertspalten:** Je verschiedener Periode einmal `findByPeriod` und `sumByAccount`. `periodOffset = -k` läuft k-mal über `PeriodService::previous()`. Fehlt die Periode, bleibt die Spalte im Kopf stehen („Plan –1: keine Periode“) und ihre Werte sind `null`. Beträge in Cent, `LedgerAggregator::net()` (Einnahmen und Ausgaben jeweils positiv).

### 4.2 Algorithmus `rows()`

1. **Blätter bestimmen:** alle budgetierbaren Konten (`isBudgetable()`) mit ihren eigenen Werten. Merkmale je Konto: `type`, `sphere ?? 'none'`, `group`.
2. **Abschnitte rekursiv:** Der wirksame Filter ist die Schnittmenge aller Vorfahren-Filter. Die Kontomenge eines Abschnitts sind die Blätter, die den Filter erfüllen.
3. **Ebenen:** Die Menge wird nach `by` partitioniert. Reihenfolge:
   - `type`: Einnahmen vor Ausgaben
   - `sphere`: Reihenfolge von `Account::SPHERES`, `none` zuletzt
   - `group`: zuerst die Reihenfolge in `groups`, dann nach Code, `''` zuletzt
   - `account`: siehe 4.3
4. **Leere Gruppen:** Zweige, deren Summen in allen Spalten 0 sind, entfallen bei `hideEmpty`.
5. **Abdeckung:** Jedes Blatt mit einem Wert ≠ 0 zählt in höchstens einem Nicht-Zusammenfassungs-Blattabschnitt.
   - Doppelt gezählte Konten bekommen das Flag `duplicate`, und die Antwort enthält eine Warnung.
   - Nicht erfasste Konten kommen in einen automatischen Abschnitt **„Nicht erfasste Konten“** am Ende, der in die Gesamtsumme eingeht. Die Antwort enthält eine Warnung.
   - So stimmt die Gesamtsumme **immer** mit Finanzplan und Saldenliste überein.

### 4.3 Kontoebene

Die Konten des Abschnitts werden mit `BudgetTree::build()` aufgebaut, und zwar auf einer **eingeschränkten Beschreibung**:
- `ancestors: false`: Elternteil ist der nächste Vorfahr **innerhalb** der Menge, sonst wird das Konto Wurzel. Fremde Oberkonten werden übersprungen. Beispiel Ministerium, Titelgruppe 51: `427 51`, `511 51`, `518 51` … stehen auf einer Ebene.
- `ancestors: true`: Vorfahren außerhalb der Menge kommen als **Strukturknoten** mit eigenen Werten 0 dazu. Ihre Summen umfassen nur die gefilterten Nachfahren. Beispiel Ministerium, ideell: `1 Verwaltungseinnahmen` → `111 01 Mitgliedsbeiträge`.

Danach folgen `BudgetTree::annotate()` (für `expanded`) und `BudgetOverviewService::visibleAtDepth($nodes, $depth)`. Planbezogene Tiefe (`plan`) richtet sich nach der ersten Plan-Spalte mit Offset 0. Gibt es keine solche Spalte, wird `plan` wie `all` behandelt.

### 4.4 Fußzeilen und Summen

Der Wert einer Fußzeile hängt von den **Kontoarten ab, die der Filter zulässt** (deterministisch, unabhängig von den Daten):
- nur eine Art erlaubt: **Summe** (Ministerium „Summe der Titelgruppe“, „Gesamteinnahmen“)
- beide Arten erlaubt: **Ergebnis = Einnahmen − Ausgaben** (Verband „Differenz“, „Ergebnis ideeller Bereich“)

`grandTotal` ist immer ein Ergebnis über alle Nicht-Zusammenfassungs-Abschnitte einschließlich „Nicht erfasste Konten“. Die Spalte `diff` ist in jeder Zeile `actual − plan` derselben Periode. In Fußzeilen mit Ergebnis gilt dieselbe Differenz der Ergebnisse.

### 4.5 Zeilenliste (API-Antwort)

```jsonc
{
  "template": { "id": 3, "name": "…" },
  "period": { "id": 7, "label": "2026" },
  "columns": [ { "source": "plan", "periodId": 6, "label": "Plan 2025" }, … ],
  "rows": [
    { "kind": "heading", "depth": 0, "label": "Einnahmen" },
    { "kind": "heading", "depth": 1, "label": "Ideeller Bereich" },
    { "kind": "account", "depth": 2, "accountId": 12, "number": "111 01",
      "label": "Mitgliedsbeiträge", "type": "income",
      "values": [0, 0, 1200000, 845000, -355000], "flags": [] },
    { "kind": "note",    "depth": 3, "label": "7.300 Mitglieder …" },
    { "kind": "line",    "depth": 2, "label": "Einnahmen", "values": [ … ] },  // Wertzeile einer Nicht-Konto-Ebene
    { "kind": "footer",  "depth": 1, "label": "Summe der Titelgruppe", "values": [ … ] },
    { "kind": "total",   "depth": 0, "label": "Saldo", "values": [ … ] }
  ],
  "warnings": [ { "code": "uncovered", "accounts": ["999"] } ]
}
```

`values` sind Cent-Ganzzahlen oder `null` (Spalte ohne Periode). Flags: `duplicate`, `inactive` (wie im Finanzplan) und `structural` (Strukturknoten aus 4.3).

## 5. Mitgelieferte Vorlagen

`BuiltinReportTemplates` liefert die Definitionen in der Sprache der auslösenden Person. `ReportTemplateService` legt sie beim ersten Öffnen als gewöhnliche, änder- und löschbare Vorlagen an; „Standardvorlagen hinzufügen“ holt sie später erneut.

**„Haushaltsplan nach Titelgruppen (Zuwendungsgeber)“**: Spalten Plan −1, Plan 0, `showPlanNotes: true`

```
Einnahmen                         filter types=[income]
  Ideeller Bereich                filter spheres=[ideell]        levels: account(plan, ancestors)
  Titelgruppen / Projekte         filter spheres=[zweckbetrieb]  levels: group(footer „Summe der Titelgruppe“), account(plan)
  Vermögensverwaltung             filter …                       levels: account(plan, ancestors)   hideEmpty
  Wirtschaftlicher Geschäftsbetr. filter …                       …                                  hideEmpty
  Ohne Sphäre                     filter spheres=[none]          …                                  hideEmpty
  footer „Gesamteinnahmen“
Ausgaben                          (gleich, footer „Gesamtausgaben“)
grandTotal „Differenz“
Zusammenfassung (summary)         levels: type(footer „Gesamt…“), account(depth 0)  → Hauptgruppen
```

**„Ergebnis je Bereich und Projekt“**: Spalten Plan −1, Ist −1, Plan 0, Ist 0, `showPlanNotes: false`

```
Ideeller Bereich        filter spheres=[ideell]        levels: type(footer „Einnahmen/Ausgaben ideeller Bereich“), account(0)
                        footer „Ergebnis ideeller Bereich“
Zweckbetrieb            filter spheres=[zweckbetrieb]  levels: group(footer „Differenz“), type
                        footer „Ergebnis Zweckbetrieb“
(übrige Sphären / ohne Sphäre wie oben, hideEmpty)
grandTotal „Saldo“
```

## 6. API

`/api/report-templates` (Liste samt Auswertungsgruppen, anlegen, ändern, löschen; `/standard` fügt die Standardvorlagen hinzu) und `/api/report/structured` (Zeilenliste §4.5). Druck, PDF und CSV liegen unter `/api/export/gliederungsbericht…`. Lesen ab Revisor, Ändern ab Buchhalter. Unbekannte Vorlage → 404, ungültige Definition → 422.

## 7. Ausgabe

Bildschirm, Druck und CSV lesen dieselbe Zeilenliste. Warnungen stehen auch im Druck. Im CSV ist `Ebene` = `depth + 1`, für die Gliederung in Excel.

## 8. Oberfläche

- *Berichte → Gliederung* (`StructuredReportView.vue`). Ohne Klappzustand: Die Tiefe legt die Vorlage fest, der Bildschirm zeigt dasselbe wie der Druck.
- `ReportTemplateDialog.vue` bearbeitet eine tiefe Kopie. Die Prüfregeln sind in `src/lib/reportDefinition.js` gespiegelt; maßgeblich bleibt der Server.
- Der Struktur-Editor verschiebt mit Knöpfen statt Ziehen, damit Tastatur und Mobilgeräte ohne Sonderfall auskommen. Neben der Fußzeile steht, ob daraus eine Summe oder ein Ergebnis wird (§4.4).
- Die Vorschau zeigt nur das Gerüst ohne Zahlen: Ein Aufruf nur für die Vorschau würde jedes Mal eine Revision erzeugen.

## 9. Entscheidungen

- **Kontobezug über die Konto-ID:** übersteht eine Umnummerierung. Vorlagen sind dafür an die Instanz gebunden.
- **Gruppenschlüssel mit Präfix** (`t:` Vorlage, `cc:` Kostenstelle), damit sich beide nie überschneiden.
- **„Alle Daten löschen“** entfernt auch die Vorlagen, weil sie auf Konten und Kostenstellen verweisen.
