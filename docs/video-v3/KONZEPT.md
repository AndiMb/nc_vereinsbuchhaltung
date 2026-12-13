# Werbevideo v3 — Konzept

> **Neuer Stand (15.11.2026): Vorstandsfassung.** Das Video wurde für Vorstände
> neu gebaut – Botschaft „Eure Daten, eure Cloud“, acht Blöcke statt neun
> Szenen, Montage in HyperFrames statt ffmpeg, Stimme über ElevenLabs. Maßgeblich
> ist jetzt die Spec
> [`docs/konzepte.md`](../konzepte.md) (Abschnitt „Werbevideo");
> Bedienung und Messwerte stehen in der [README](README.md). Dieses Dokument
> bleibt als Grundlage der Aufnahmetechnik (Kapitel 4, 7, 8, 10) stehen,
> Szenenplan und Längen (Kapitel 1–3, 9, 11) sind überholt.

Stand: 23.08.2026 · App-Version 0.27.2 · Nachfolger von
[youtu.be/eaF-tAQ_OOM](https://youtu.be/eaF-tAQ_OOM) (v2, 2:13, nur Deutsch)

Dieses Dokument ist die Freigabe- und Umsetzungsgrundlage: Was gezeigt wird
(Kapitel 1–4), wie es aussieht (5), womit es gebaut wird (6–8), in welcher
Reihenfolge (9) und was noch zu entscheiden ist (11).

---

## 1. Ziel und Rahmen

*Überholt durch die Vorstandsfassung vom 15.11.2026 (siehe Kopf dieses Dokuments). Der frühere Inhalt steht in der Git-Historie.*

## 2. Zielgruppe und Kernbotschaften

*Überholt durch die Vorstandsfassung vom 15.11.2026 (siehe Kopf dieses Dokuments). Der frühere Inhalt steht in der Git-Historie.*

## 3. Szenenplan

*Überholt durch die Vorstandsfassung vom 15.11.2026 (siehe Kopf dieses Dokuments). Der frühere Inhalt steht in der Git-Historie.*

## 4. Mehrsprachigkeit — wie sie technisch entsteht

Grundsatz: **In der Pipeline steht kein einziger deutscher oder englischer
Satz.** Alles Sprachliche liegt in `content/<lang>.json` bzw.
`content/seed.<lang>.json`. Ein Lauf ist `node build.mjs --lang de`, der andere
`--lang en`; die Szenenskripte sind identisch.

Fünf Ebenen müssen umschalten:

| Ebene | Mechanismus |
|---|---|
| **App-Oberfläche** | `occ user:setting <demo-user> core lang <de\|en>` vor dem Lauf (macht `lib/instance.mjs`). Die Übersetzung ist vollständig (1150 Schlüssel in `l10n/en.json`) und greift seit **App-Version 0.28.0** auch wirklich: bis dahin lieferte Nextcloud `l10n/en.json` gar nicht aus, die Oberfläche blieb in jeder Sprache deutsch (Diagnose und Fix: [README.md](README.md)). Nachgemessen im englischen Lauf: „Overview / Entries / Accounts / Reports / Contributions". |
| **Demodaten** | Eigener Datensatz je Sprache. Nötig, weil Kontenrahmen und Buchungstexte **Nutzerdaten** sind: `AccountService::DEFAULTS` legt „Mitgliedsbeiträge", „Raum- / Mietkosten" usw. fest in Deutsch an. Für den englischen Lauf legt das Seed-Skript den Kontenrahmen selbst mit englischen Namen an, statt den Standardrahmen zu übernehmen. |
| **Sprecherstimme** | edge-tts, eigene Stimme je Sprache (Vorschlag: `de-DE-SeraphinaMultilingualNeural` und `en-US-AvaMultilingualNeural` — ähnlicher Stimmcharakter in beiden Sprachen), Tempo −8 %. |
| **Bildschirmtexte** | Titelkarten, Lower Thirds und Callouts sind HTML-Overlays im aufgenommenen Browser, gespeist aus `content/<lang>.json` — kein ffmpeg-`drawtext`, dadurch keine Font- oder Umlautprobleme und freie Typografie. |
| **Untertitel** | SRT und VTT je Sprache aus den WordBoundary-Zeiten des TTS-Laufs — fällt praktisch kostenlos ab und macht das Video auch stumm verständlich. |

**Nicht umgeschaltet wird die Währung.** SEPA-Lastschrift ist ein
Euroraum-Verfahren; das englische Video zeigt einen englischsprachigen Verein
mit Euro-Beträgen. Das passt zur Zielgruppe der englischen Fassung
(internationale Vereine in der EU, Nutzer mit englischer Oberfläche).

**Veröffentlichung:** zwei getrennte YouTube-Videos (eigener Titel, eigene
Beschreibung, eigene Untertitel, bessere Auffindbarkeit) statt einer Datei mit
zwei Tonspuren. README.md/README.en.md und die beiden `<description>`-Blöcke in
`info.xml` verlinken je die passende Fassung — die Struktur dafür steht schon
(„App in zwei Minuten"-Link).

---

## 5. Look & Feel

- **Bildaufbau:** echte Oberfläche, keine Mockups. 1920×1080 CSS-Pixel, ohne
  Geräteemulation und ohne Skalierungsfaktor: der Screencast liefert Bilder in
  *Fenster*-, nicht in Viewportgröße, deshalb wird das Fenster so lange
  nachjustiert, bis `innerWidth/innerHeight` genau 1920×1080 ergeben
  (`fitViewport()`). Die eingeblendeten Texte sind entsprechend groß gesetzt
  (Lower Third 42 px, Callout 34 px, Titelkarten 105 px), damit sie auch auf
  einem Handy-Display lesbar bleiben.
- **Kamera:** ruhig. Sanftes Scrollen, gelegentlich ein CSS-Zoom auf eine Zahl
  oder Meldung (nie ffmpeg-`zoompan`, siehe 10).
- **Cursor:** synthetischer Cursor als SVG-Overlay im DOM (headless Chromium
  zeichnet keinen echten), Bewegung als CSS-Transition mit Ease-out, Klicks mit
  kurzem Ring-Puls.
- **Tippen:** zeichenweise mit ~55 ms Verzögerung, nicht `fill()`.
- **Farben/Typo:** Nextcloud-Blau #0082c9 als Akzent, dunkles Deckblatt #0a1626,
  Overlay-Schrift in derselben Schriftfamilie wie die Nextcloud-Oberfläche.
- **Lower Third:** unten links, Akzentbalken plus Szenentitel, 0,3 s
  eingeblendet, bleibt 4 s stehen.
- **Blenden:** 0,4 s Kreuzblende zwischen Szenen (setzt neueres ffmpeg voraus,
  siehe 6.2) — sonst Blende über Schwarz.
- **Ton:** Sprache auf −16 LUFS normalisiert, Musikbett bei −22 LUFS mit Ducking
  unter der Sprache, Gesamtmix −14 LUFS (YouTube-Norm).
- **Musik:** derselbe Track wie beim letzten Video —
  `lvymusic-calm-background-for-video-121519.mp3` im Repo-Wurzelverzeichnis
  (2:40,9). Er ist ~27 s kürzer als das Video; die Montage loopt ihn deshalb
  mit 4 s Kreuzblende an der Nahtstelle und blendet zum Schluss aus. Die Datei
  liegt wegen der `*.mp3`-Regel in `.gitignore` **nicht** im Repository — bei
  einem Rechnerwechsel muss sie mitgenommen werden.
- **Keine echten Daten:** erfundener Verein, erfundene Namen, IBANs
  ausschließlich aus dokumentierten Testbereichen.

---

## 6. Werkzeuge

### 6.1 Vorhanden (heute auf dieser Maschine geprüft)

| Zweck | Werkzeug | Stand |
|---|---|---|
| Aufnahme-Instanz | Docker-Container `nextcloud-test`, Nextcloud 34.0.0.12, PHP 8.4, App 0.27.2, http://localhost:8080 | läuft |
| Browsersteuerung + Aufnahme | Playwright 1.56.0 (über `npx`, kein lokales Paket nötig) mit dem vorhandenen Chromium-Build 1228 unter `%LOCALAPPDATA%\ms-playwright` | verfügbar |
| Aufnahme-Fallback / CDP-Zugriff | abhängigkeitsfreier CDP-Client aus dem vorhandenen Browser-Testing-Werkzeug (Ende-zu-Ende getestet, liegt jetzt als `lib/cdp.cjs` im Repo) | vorhanden |
| Sprachausgabe | Python 3.14.3 + `edge-tts` 7.2.8 (neuronale Stimmen, WordBoundary-Zeiten) | vorhanden |
| Schnitt/Montage | ffmpeg 4.2.3 (das mit ImageMagick mitgelieferte) | vorhanden, **mit Einschränkung**, siehe 6.2 |
| Standbilder, Thumbnails, Geräterahmen | ImageMagick 7.1.1-47 | vorhanden |
| Orchestrierung | Node 22.23.0 / npm 10.9.8 | vorhanden |
| Demodaten-Zugriff | App-eigene REST-API inkl. `POST /api/reset` und `POST /api/demo/seed` | vorhanden |

### 6.2 Zu beschaffen (Stand nach den Entscheidungen vom 23.08.2026)

| Punkt | Warum | Vorgehen |
|---|---|---|
| **ffmpeg ≥ 6** *(freigegeben)* | Das gebündelte 4.2.3 (2020) kennt `xfade` nicht (ab 4.3) — weiche Kreuzblenden wären damit nicht möglich, nur Blenden über Schwarz; auch `loudnorm` ist dort älter. | Aktuelles Static-Build parallel installieren (`winget install Gyan.FFmpeg`, sonst BtbN-Zip entpacken); der Pfad bleibt in der Pipeline konfigurierbar, das alte Binary wird nicht angefasst. |
| **Musikbett** *(entschieden)* | — | `lvymusic-calm-background-for-video-121519.mp3` aus dem Repo-Wurzelverzeichnis, derselbe Track wie beim letzten Video. 2:40,9 lang, also ~27 s kürzer als das Video → Loop mit 4 s Kreuzblende, siehe Kapitel 5. |
| **Demo-Container** *(entschieden)* | Die App hat **einen gemeinsamen Datenbestand je Instanz** (`Application::BOOK`) — das Seeding würde die Testdaten in `nextcloud-test` überschreiben. | Zweiter Container `vbh-demo` auf Port 8081, gleicher Bind-Mount auf dieses Repo, eigener Demo-Nutzer. `nextcloud-test` bleibt unberührt. |
| **YouTube-Upload** | Kanalzugang liegt bei dir. | Ich liefere Videodateien, Untertitel, Thumbnails sowie Titel- und Beschreibungstexte je Sprache; du lädst hoch. |
| **Vereinslogo für die Demo** | Der Kassenbericht kann ein Logo tragen; ein echtes gibt es nicht. | Erfundenes Chor-Logo als SVG in `assets/`, je eine Fassung für „Liederkranz Waldbach" und „Riverside Community Choir". |

---

## 7. Pipeline-Architektur

**Aufnahmeverfahren:** Playwright startet Chromium und steuert die App; die
Bilder kommen aber nicht aus Playwrights `recordVideo`, sondern über
`context.newCDPSession(page)` und `Page.startScreencast` (JPEG, Qualität 90).
Jedes Bild trägt einen Zeitstempel; daraus baut ffmpeg über den concat-Demuxer
eine Spur mit konstanten 30 fps. Vorteil gegenüber der letzten Produktion: **die
Startzeit der Aufnahme ist exakt bekannt** — der Filmklappen-Trick
(magentafarbenes Bild im Rohvideo suchen, siehe 10) entfällt ersatzlos, und es
gibt keinen WebM→H.264-Zwischenschritt.

**Ton zuerst:** Das TTS läuft vor der Aufnahme. Die WordBoundary-Zeiten landen
in `words.json`; die Szenenskripte takten Bildaktionen an gesprochene Wörter
(`await cue.at('pain-Punkt-null-null-acht')`), nicht an geschätzte Sekunden.

```
docs/video-v3/
  KONZEPT.md              # dieses Dokument
  content/
    de.json               # Sprechtext + Bildschirmtexte je Szene
    en.json
    seed.de.json          # Verein, Kontenrahmen, Buchungen, Mitglieder
    seed.en.json
    kontoauszug.de.csv    # Demo-Kontoauszug für den Import in Szene 03
    kontoauszug.en.csv
  assets/                 # Logo, Titelhintergrund, Geräterahmen, Musik
  overlay/                # HTML/CSS: Titelkarte, Lower Third, Callouts, Cursor
  lib/
    seed.mjs              # Datenbestand über die App-API aufbauen (reset + anlegen)
    tts.py                # edge-tts → mp3 + words.json je Szene
    cue.mjs               # at('wort') / after('wort') aus words.json
    harness.mjs           # Cursor, Tippen, Scrollen, CSS-Zoom, Overlays, Screencast
    record.mjs            # Szenen-Runner (eine oder alle Szenen)
    subtitles.mjs         # SRT/VTT aus words.json
    assemble.mjs          # ffmpeg: Schnitt, Blenden, Musik-Ducking, Loudness
    build.mjs             # alle Schritte nacheinander, ein Sprachlauf
  scenes/
    00-intro.mjs … 08-outro.mjs
  build/                  # Rohbilder, mp3, Szenen-mp4, Endvideo  → .gitignore
```

Ein kompletter Lauf:

```bash
node lib/build.mjs --lang de --music assets/musik.mp3
node lib/build.mjs --lang en --music assets/musik.mp3

# oder Einzelschritte:
node lib/seed.mjs --lang de && python lib/tts.py --lang de \
  && node lib/record.mjs --lang de --scene 04 && node lib/assemble.mjs --lang de
```

**Versionierung:** `docs/video-v3/` kommt vollständig ins Repo, nur `build/`
wird ignoriert. Genau das war der Fehler der letzten Produktion — die Skripte
lagen im Session-Scratchpad und sind verloren.

---

## 8. Demodatenbestand

Ein Datensatz je Sprache, aufgebaut über die App-API (`POST /api/reset`, dann
Konten, Buchungen, Regeln, Mitglieder, Mandate). Alle Datumsangaben relativ zum
Aufnahmetag, damit das Video in einem Jahr nicht veraltet wirkt.

**Der Demo-Verein ist ein Chor** — die App ist mit dieser Erstintention
entstanden, und der mitgelieferte Beispielverein in `DemoDataService` ist
ebenfalls ein Chor. Das Video zeigt damit denselben Vereinstyp, den ein neuer
Nutzer beim Ausprobieren vor sich hat.

| | Deutsch | Englisch |
|---|---|---|
| Verein | Liederkranz Waldbach e. V. | Riverside Community Choir |
| Geschäftsjahre | drei (Vorjahr −2 bis laufend) | ebenso |
| Konten | 23: Standardrahmen + chorspezifische (Chorleitung, Notenmaterial und Lizenzen, Probenraummiete, Konzerteinnahmen je Konzert, Chorfahrt) | englische Entsprechungen, eigens angelegt (der Standardrahmen ist fest deutsch, siehe Kapitel 4) |
| Kostenstellen | Frühjahrskonzert, Weihnachtskonzert, Jugendchor, Chorfahrt | ebenso |
| Buchungen | 161 über drei Jahre, plausible Beträge | ebenso |
| Mitglieder | 75 vorab (68 mit SEPA-Mandat), dazu die 12, die Szene 04 per CSV einliest → 87 | ebenso |
| Beitragssätze | 60 € jährlich (Standard), 30 € Jugend, 90 € Familie, 25 € Fördermitglied | ebenso |
| Kontoauszug für Szene 03 | 17 Umsätze (Beiträge, GEMA, Notenverlag, Probenraum, Konzertkasse, Zuschuss des Chorverbands, Bankgebühren), davon 3 bereits gebucht → Import meldet „14 neu, 3 Dubletten" | ebenso |
| Offene Posten | 6 fällige Beiträge (390 €), 1 überfällige Rechnung des Notenverlags | ebenso |
| Rollen | `andrea` Verwalterin (Aufnahme-Nutzerin), `jens` Buchhalter, `karla` Revisorin | ebenso, mit englischen Anzeigenamen |

Zwei Abweichungen vom ersten Entwurf, die sich beim Bauen ergeben haben:
Der Reiter „Einzug" startet **ohne Einzugshistorie** — die App lässt kein
Fälligkeitsdatum in der Vergangenheit zu, ein rückdatierter Januar-Einzug ist
also nicht anlegbar. Szene 04 erzeugt damit den ersten Einzug überhaupt, was
die Szene eher klarer macht. Und die Mitgliederliste ist bewusst schon gefüllt:
Szene 04 liest **12 Neuzugänge** ein, nicht die ganze Liste — sonst wären alle
vorherigen Szenen ohne Beitragsdaten.

IBANs ausschließlich aus dokumentierten Testbereichen, Namen erfunden;
zusätzlich vor der Veröffentlichung prüfen, dass im Bild keine vollständige
IBAN groß im Zoom steht.

---

## 9. Produktionsablauf

*Überholt durch die Vorstandsfassung vom 15.11.2026 (siehe Kopf dieses Dokuments). Der frühere Inhalt steht in der Git-Historie.*

## 10. Übernommene Lehren aus der letzten Produktion

Aus der (verlorenen) Pipeline des YouTube-Videos, hier bereits eingeplant:

- **Ton zuerst, Bild danach** — Bildaktionen an Wortzeiten binden, nicht an
  geschätzte Sekunden.
- **Eindeutige Wortanker wählen** — `after('ist')` traf seinerzeit im Satz „Soll
  und Ist gegenüber" statt am Zielort; mehrdeutige Wörter brauchen Kontext oder
  einen Index.
- **Zoom im Browser per CSS-`transform`**, nicht per ffmpeg-`zoompan` (das
  ruckelt bei langsamen Fahrten, weil es auf Pixel rundet).
- **Nach dem Zoom die CSS-Transition explizit beenden**, sonst hält Playwright
  Elemente für „instabil" und verzögert Klicks.
- **`locator.filter({ visible: true })` immer vor `.first()`** — verlassene
  Reiter bleiben per `v-show` im DOM (mehrfach vorhandene Chart-Karten,
  Dateiknöpfe, versteckte `<option>`-Einträge).
- **Aufnahmestart nicht schätzen** — hier gelöst durch Screencast-Zeitstempel
  statt Filmklappe.
- **Skripte ins Repo**, nicht ins Scratchpad.

---

## 11. Entscheidungen

*Überholt durch die Vorstandsfassung vom 15.11.2026 (siehe Kopf dieses Dokuments). Der frühere Inhalt steht in der Git-Historie.*

