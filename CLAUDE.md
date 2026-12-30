## Anforderungen

Alle geltenden Anforderungen stehen in `docs/anforderungen.md`. Vor Änderungen am
Verhalten die passenden Abschnitte dort lesen und mit der Änderung aktualisieren;
bei Widerspruch gilt diese Datei. `docs/konzepte.md` (Begründungen) und
`docs/specs/` (Einzelheiten) nur bei Bedarf nachschlagen.

## Agent skills

### Issue tracker

Issues leben als GitHub Issues in `AndiMb/nc_vereinsbuchhaltung`. Siehe `docs/agents/issue-tracker.md`.

### Triage labels

Standard-Triage-Labels (`needs-triage`, `needs-info`, `ready-for-agent`, `ready-for-human`, `wontfix`). Siehe `docs/agents/triage-labels.md`.

### Domain docs

Single-Context: `CONTEXT.md` + `docs/adr/` im Repo-Root. Siehe `docs/agents/domain.md`.

Umgesetzte Konzepte nicht als Einzeldateien liegen lassen: Regeln nach
`docs/anforderungen.md`, Begründungen und verworfene Alternativen nach
`docs/konzepte.md`.

## Frontend-Konventionen

### `@nextcloud/vue` je Komponente importieren

Nie `import { NcButton } from '@nextcloud/vue'`, immer
`import NcButton from '@nextcloud/vue/components/NcButton'` (analog
`composables/*`, `directives/*`, `functions/*`). Der Sammelimport zieht die
ganze Bibliothek ins Bundle; ESLint verbietet ihn. Begründung und Messung:
`docs/adr/0001-nextcloud-vue-einzelimporte.md`.
