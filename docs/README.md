# Dokumentation für die Entwicklung

Das Handbuch für Anwender steht im Repo-Root (`HANDBUCH.md`, `HANDBUCH.en.md`).
Dieser Ordner enthält, was man zum Weiterentwickeln braucht.

| Pfad | Inhalt |
|---|---|
| **[`anforderungen.md`](anforderungen.md)** | **Maßgeblich:** alle geltenden Anforderungen, offene Punkte und bewusst Ausgeschlossenes. Für die Arbeit an der App genügt diese Datei; alles Folgende ist zum Nachschlagen. |
| [`konzepte.md`](konzepte.md) | Begründungen und verworfene Alternativen: das „Warum". |
| [`adr/`](adr/) | Architekturentscheidungen mit Dauerwirkung. |
| [`specs/`](specs/) | Einzelheiten je Modul (Beiträge/SEPA, Auslagen, Rechnungen, Gliederungsbericht, Navigation) und ein Entwurf für noch nicht Gebautes (Belegerkennung mit KI). Code und Tests verweisen auf die Abschnittsnummern, deshalb dort nicht verschieben. |
| [`api/`](api/) | Schnittstellen für andere Apps (Buchungsvorschläge). |
| [`mitglieder-import/`](mitglieder-import/) | Anleitung und CSV-Vorlage für den Mitgliederimport; die Vorlage wird von einem Unit-Test gelesen. |
| [`l10n/`](l10n/) | Glossar für die niederländische Übersetzung. |
| [`agents/`](agents/) | Arbeitsregeln für KI-Agenten (Issue-Tracker, Labels, Domänendoku). |
| [`video-v3/`](video-v3/) | Pipeline für das Werbevideo: Skripte, Szenen, Filmvorlage und Bedienung. |

Neue Konzepte entstehen als Datei unter `specs/`. Ist das Thema umgesetzt,
kommen seine Regeln nach `anforderungen.md` und die Begründung nach
`konzepte.md`. Verweist kein Code auf Abschnittsnummern, wird die Datei gelöscht.
