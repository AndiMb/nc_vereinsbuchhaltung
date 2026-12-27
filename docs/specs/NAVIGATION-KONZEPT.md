# Navigation: Ordnungsprinzip

**Stand:** umgesetzt seit August 2026, im Dezember 2026 auf die geltenden Regeln verdichtet. Bestandsaufnahme und Umsetzungsplan stehen in der Git-Historie dieser Datei.

Maßstab dafür, wohin eine neue Funktion gehört. Code-Kommentare verweisen auf die Abschnitte 4 und 5; die Nummern bleiben deshalb stehen.

## 1. Anlass

Das Zahnrad enthielt 16 Abschnitte und mischte einmalige Einrichtung mit laufender Arbeit. Ein guter Test: Muss die Hilfe einen Weg erklären, stimmt die Struktur nicht.

## 2. Das Ordnungsprinzip

Drei Fragen an jede Funktion: Wie oft? Woran arbeitet man dabei? Wer darf es?

> **Was regelmäßig getan wird, gehört in die Hauptnavigation.
> Was zu einem Gegenstand gehört, gehört dorthin, wo dieser Gegenstand zu sehen ist.
> In den Einstellungen bleibt nur, was den Verein als Ganzes einstellt.**

## 3. Struktur

| Reiter | Sichtbar |
|---|---|
| Übersicht, Buchungen, Konten, Berichte | immer |
| Rechnungen | wenn das Rechnungsmodul eingeschaltet ist |
| Beiträge | wenn das Beitragsmodul genutzt wird (§4) |
| Mein Bereich | für verknüpfte Mitglieder |

## 4. Pflege am Ort der Nutzung

- **Beiträge** ist ein eigener Reiter, weil Mitgliederliste und Einzug laufende Arbeit sind. Aufnahme und Listenimport sind Knöpfe in der Kopfzeile, damit die Liste oben beginnt. Die Seite eines Mitglieds (und die Aufnahme) tritt an die Stelle der Liste, mit eigener Adresse.
- **Regeln** stehen unter *Buchungen*, denn sie entstehen beim Zuordnen.
- **Sphären und Kostenstellen** werden unter *Berichte* gepflegt, denn dort fällt die fehlende Zuordnung auf. Die Pflege öffnet als Dialog, damit der Bericht den Platz behält.
- **Optionale Module** bekommen nur dann einen Reiter, wenn sie genutzt werden. Bei den Beiträgen berechnet das Backend `membership_active`: Schalter an **oder** Daten vorhanden. So braucht es bei bestehenden Installationen keine Migration.
- **Laden** gehört in `App.vue` (`loadTab()`, `refreshAfterRemoteChange()`), nicht in das `mounted()` der Panels. Sonst lädt jeder Reiterwechsel neu.

## 5. Einstellungen

- Sie liegen auf einer eigenen Seite unter *Nextcloud-Einstellungen → Vereinsbuchhaltung* (`SettingsApp.vue`), mit Inhaltsverzeichnis und einem Anker `settings-section_<id>` je Abschnitt. Die App verlinkt direkt auf den passenden Abschnitt.
- Ein Thema je Komponente (`SettingsClub`, `SettingsAttachments`, `SettingsStatementWatch` …) statt eines Sammelformulars.

## 6. Was bewusst nicht geändert wurde

- Offene Posten bleiben unter *Buchungen*; sie betreffen auch Vereine ohne SEPA.
- Ein Umbau der Navigation ändert keine Rechte.

## 7. Entscheidungen

| | Frage | Ergebnis |
|---|---|---|
| **D1** | Name des Reiters | „Beiträge“. Die damalige Begründung „keine Mitgliederverwaltung“ gilt seit v0.35.0 nicht mehr |
| **D2** | Reiter immer zeigen? | nur bei genutztem Modul |
| **D3** | Nur für Verwalter? | zunächst ja; seit v0.22.2 volle Rechte für Buchhalter (siehe [konzepte.md](../konzepte.md), Abschnitt „Reviews“) |
| **D4** | Sphären und Kostenstellen bei Berichten oder Konten? | bei den Berichten, als Dialog |

## Reiter „Rechnungen“

Routen `/invoices` (Liste) und `/invoices/<id>` (Detail). Der Editor ersetzt die Liste, Detail und Dialoge liegen darüber. Zahlungseingänge werden unter *Buchungen → Zuzuordnen* zugeordnet; „Zahlung erfassen“ in der Rechnung ist für Barzahlungen und die gezielte Zuordnung.
