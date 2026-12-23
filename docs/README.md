# Dokumentation für die Entwicklung

Das Handbuch für Anwender steht im Repo-Root (`HANDBUCH.md`, `HANDBUCH.en.md`).
Dieser Ordner enthält, was man zum Weiterentwickeln braucht.

| Pfad | Inhalt |
|---|---|
| [`konzepte.md`](konzepte.md) | Verdichtete Übersicht aller früheren Konzepte, Anforderungen und Reviews: Stand, Entscheidungen, verworfene Alternativen, offene Punkte. Erster Anlaufpunkt für das „Warum". |
| [`adr/`](adr/) | Architekturentscheidungen mit Dauerwirkung. |
| [`specs/`](specs/) | Verdichtete Fachregeln je Modul (Beiträge/SEPA, Auslagen, Rechnungen, Gliederungsbericht, Navigation) und ein Entwurf für noch nicht Gebautes (Belegerkennung mit KI). Code und Tests verweisen auf die Abschnittsnummern, deshalb dort nicht verschieben. |
| [`api/`](api/) | Schnittstellen für andere Apps (Buchungsvorschläge). |
| [`mitglieder-import/`](mitglieder-import/) | Anleitung und CSV-Vorlage für den Mitgliederimport; die Vorlage wird von einem Unit-Test gelesen. |
| [`l10n/`](l10n/) | Glossar für die niederländische Übersetzung. |
| [`agents/`](agents/) | Arbeitsregeln für KI-Agenten (Issue-Tracker, Labels, Domänendoku). |
| [`video-v3/`](video-v3/) | Pipeline für das Werbevideo: Skripte, Szenen, Filmvorlage und Bedienung. |

Neue Konzepte entstehen als Datei unter `specs/`. Ist das Thema umgesetzt und
verweist kein Code auf Abschnittsnummern, wandert der Kern nach `konzepte.md`
und die Datei wird gelöscht.
