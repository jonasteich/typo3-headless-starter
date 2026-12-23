# TYPO3-Headless-Starter mit Nuxt

Ausgangspunkt für Websites mit TYPO3 14.3 LTS als Redaktionssystem und Nuxt 4 als Website: sicher vorkonfiguriert, mit Vorschau, mit Tests und mit Regeln, nach denen Claude Code am Standard von TYPO3, EXT:headless und Nuxt entlang baut.

Für eine reine Website ohne weitere Kanäle ist der klassische Starter mit Fluid weniger Aufwand.

> **Claude Code immer in diesem Ordner starten**, nicht darüber und nicht in einem leeren Ordner, in den das Projekt erst geklont wird. Regeln, Skills, Dev Companion und Prüfungen lädt es nur beim Start. Woran du merkst, dass sie aktiv sind: [Mit Claude Code arbeiten](#mit-claude-code-arbeiten).

## Neues Projekt beginnen

Voraussetzung: [DDEV](https://ddev.com) und Node.js ab Version 22 für die Browsertests.

1. Auf GitHub aus dieser Vorlage ein eigenes Repository anlegen: **Use this template**. Fehlt der Knopf, ein leeres Repository anlegen und den Inhalt ohne `.git` hineinkopieren.
2. Klonen, benennen, einrichten:

   ```bash
   git clone git@github.com:acme/acme-website.git && cd acme-website
   ddev rename acme-website acme ACME Website   # Projektname, Kürzel für Code, Titel. Zeigt, was von Hand bleibt.
   ddev setup                                   # installiert alles und zeigt die Adressen
   # Lock-Datei, Importe und Testdaten sortieren sich mit dem neuen Namen anders:
   ddev exec 'composer update --lock && composer fix && UPDATE_FIXTURES=1 composer test'
   ddev check && ddev e2e                       # alles grün, bevor sich etwas anderes ändert
   git add -A && git commit -m "Name the project"
   ```

3. Festlegen, welche Sprachen, Seitentypen, Elemente und Rollen es geben soll.
4. Claude Code **in diesem Ordner** starten, dem Ordner vertrauen und den ersten Auftrag geben:

   > Lies `CLAUDE.md` und sag mir, ob die Projektregeln aktiv sind. Wir bauen eine Website für … mit den Sprachen …, den Seitentypen … und den Rollen …. Schreib zuerst nur einen Plan nach `docs/plan.md`: welche Funktionen, in welcher Reihenfolge, was davon TYPO3 schon kann, woran wir jeweils merken, dass sie fertig ist. Danach baust du die erste Funktion vollständig bis zum Browsertest und zeigst sie mir, bevor die nächste beginnt.

Das Kürzel steckt danach in Spaltennamen der Datenbank. `ddev rename` deshalb vor dem ersten `ddev setup` ausführen.

## Bestehendes Projekt einrichten

```bash
ddev setup            # installiert alles, aktiviert die Git-Hooks und zeigt die Adressen
ddev local-password   # Passwort der Konten admin und editor
ddev e2e              # Browsertests, lädt beim ersten Mal Chromium
```

| Adresse | Inhalt |
|---|---|
| `https://headless-starter.ddev.site` | Website |
| `https://cms.headless-starter.ddev.site/typo3/` | Backend |

Sperrt das Netz `*.ddev.site`, was viele Router tun, nutzt `ddev setup` auf diesem Rechner `*.localhost`.

Die Website läuft lokal als fertiger Build, so wie später im Betrieb. `ddev build-frontend` baut sie neu, `ddev dev-frontend` startet stattdessen den Entwicklungsmodus mit Hot Reload.

## Wie es zusammenspielt

```
Browser ──> Nuxt (Website) ──> TYPO3 (JSON, Dateien, Sitemap)
Redaktion ──────────────────> TYPO3 (Backend)
```

1. Die Redaktion pflegt Seiten wie gewohnt. EXT:headless gibt sie als JSON aus, TypoScript bestimmt die Felder.
2. Der Nuxt-Server holt das JSON und rendert HTML. Jedes Inhaltselement hat eine Vue-Komponente mit passendem Namen.
3. Tests in PHP schreiben echte Antworten nach `frontend/tests/fixtures`, Tests der Website rendern sie. So passen beide Seiten zusammen.

Fertig eingerichtet: zwei Sprachen, Navigation, Fehlerseiten, Weiterleitungen, Sitemap, Vorschau versteckter Seiten, Videos erst nach Klick, Content Security Policy. Fällt ein Element aus, fehlt nur dieses Element.

Nicht enthalten: Formulare, Login für Besucher, Suche. Der Weg für Formulare durch Nuxt ist vorbereitet, siehe Skill `formulare`.

## Mit Claude Code arbeiten

Erst `ddev setup`, dann `claude` in diesem Ordner. Beim ersten Start fragt Claude Code, ob du dem Ordner vertraust. Erst danach gelten Freigaben und Hooks aus `.claude/settings.json`. Aktiv ist alles, wenn

- Claude auf die Frage „Sind die Projektregeln aktiv?“ den Satz „Projektregeln aktiv“ in der Sitzung findet,
- `/mcp` den [TYPO3 Dev Companion](https://typo3.github.io/dev-companion/) als verbunden zeigt,
- `/abnahme` und `/fallstricke` als Befehle erscheinen.

Fehlt etwas, die Sitzung beenden und hier neu starten. Die Git-Hooks wirken unabhängig davon, auch bei Commits von Hand.

| Baustein | Aufgabe |
|---|---|
| `CLAUDE.md` | Reihenfolge Standard, Konfiguration, Extension, eigener Code; Befehle, Festlegungen, Ablauf für ein neues Element |
| `.claude/rules/` | Regeln, die nur bei passenden Dateien geladen werden |
| Skills `typo3-*` | Vorgehen des Dev Companion für Elemente, Module, Tests und Sitepackage |
| Skill `fallstricke` | Fehler, die in echten Projekten durchgerutscht sind |
| Skill `formulare` | Rezept für Formulare, Login und geschützte Dateien |
| Skill `abnahme` | Zustände, die vor „fertig“ geprüft und belegt werden |
| `.claude/hooks/` | Stop-Hook: Claude endet erst, wenn Prüfungen und Browsertests grün sind. Unveränderte Stände werden übersprungen. |
| `.githooks/` | vor dem Commit schnelle Prüfungen der geänderten Seite, vor dem Push alles samt Browsertests |
| `ddev companion` | fragt den Dev Companion ohne MCP: `echo '{"query":"SiteFinder"}' \| ddev companion typo3_changelog_lookup` |

So läuft eine Funktion am besten:

1. Eine Funktion je Sitzung und Branch beschreiben, mit dem Ergebnis für Besucher und Redaktion.
2. Plan zeigen lassen und prüfen, welche vorhandenen Funktionen er nutzt.
3. Umsetzen lassen, danach `/abnahme`.
4. In einer neuen Sitzung `/code-review` laufen lassen. Wer den Code nicht geschrieben hat, findet mehr.
5. Macht Claude einen Fehler zum zweiten Mal, wird daraus ein Test, eine Prüfung oder eine Regel.

## Aufbau

| Ordner | Inhalt |
|---|---|
| `cms/packages/site-package` | Site Set mit JSON-Ausgabe, Content Blocks, Tests |
| `cms/config`, `cms/build` | Site und Systemkonfiguration, Installation und Deployment |
| `frontend/app` | Komponenten, Layout, Texte |
| `frontend/server` | Weg zu TYPO3, Sicherheitsregeln |
| `e2e/` | Browsertests für Website und Redaktion |
| `docs/` | [Entscheidungen](docs/decisions.md) und [Betrieb](docs/deployment.md) |

## Aktualisieren

`ddev composer update` und in `frontend/` `ddev exec 'cd ../frontend && npm update'`, danach `ddev check && ddev e2e`. EXT:headless und `@t3headless/nuxt-typo3` gemeinsam aktualisieren. Der Dev Companion hat noch keine Versionen und ist in `cms/composer.json` auf einen Commit festgelegt. Nach dem Ändern des Commits die Schritte zum Dev Companion aus `.ddev/commands/host/setup` ausführen.
