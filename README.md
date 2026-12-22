# TYPO3-Headless-Starter mit Nuxt

Ausgangspunkt für Websites mit TYPO3 14.3 LTS als Redaktionssystem und Nuxt 4 als Website: sicher vorkonfiguriert, mit Vorschau, mit Tests und mit Regeln, nach denen Claude Code am Standard von TYPO3, EXT:headless und Nuxt entlang baut.

Für eine reine Website ohne weitere Kanäle ist der klassische Starter mit Fluid weniger Aufwand.

## Loslegen

Voraussetzung: [DDEV](https://ddev.com) und Node.js ab Version 22 für die Browsertests.

```bash
ddev setup            # installiert alles und zeigt die Adressen
ddev local-password   # Passwort der Konten admin und editor
cd e2e && npm ci && npx playwright install chromium
LOCAL_PASSWORD="$(ddev local-password)" npm test
```

| Adresse | Inhalt |
|---|---|
| `https://headless-starter.ddev.site` | Website |
| `https://cms.headless-starter.ddev.site/typo3/` | Backend |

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

Nicht enthalten: Formulare, Login für Besucher, Suche. Was dabei zu beachten ist, steht im Skill `fallstricke`.

## Neues Projekt daraus machen

1. Auf GitHub ein neues Repository anlegen und den Inhalt ohne `.git` hineinkopieren.
2. `headless-starter` überall durch den neuen Namen ersetzen: `grep -rl headless-starter . --exclude-dir={node_modules,vendor,.git}`. Dazu `sitename` in `cms/config/system/settings.php` sowie `websiteTitle` und Adressen in `cms/config/sites/main/config.yaml`.
3. `ddev setup` ausführen und die Tests laufen lassen, bevor sich etwas anderes ändert.
4. Festlegen, welche Sprachen, Seitentypen, Elemente und Rollen es geben soll. Erst danach Code schreiben lassen.

Das Präfix `starter` in Content Blocks, Namespace und Site Set kann bleiben. Wer es ersetzt, ersetzt es überall und vor dem ersten echten Inhalt, denn es steckt in Spaltennamen.

## Mit Claude Code arbeiten

`ddev setup` vor dem Start von Claude Code ausführen. Dann ist der [TYPO3 Dev Companion](https://typo3.github.io/dev-companion/) installiert, der Claude TYPO3-Wissen zur richtigen Version nachschlagen lässt. Beim ersten Start fragt Claude Code, ob du dem Ordner vertraust. Erst danach gelten die Freigaben aus `.claude/settings.json`.

| Baustein | Aufgabe |
|---|---|
| `CLAUDE.md` | Reihenfolge Standard, Konfiguration, Extension, eigener Code; Befehle, Festlegungen, Ablauf für ein neues Element |
| `.claude/rules/` | Regeln, die nur bei passenden Dateien geladen werden |
| Skills `typo3-*` | Vorgehen des Dev Companion für Elemente, Module, Tests und Sitepackage |
| Skill `fallstricke` | Fehler, die in echten Projekten durchgerutscht sind |
| Skill `abnahme` | Zustände, die vor „fertig“ geprüft werden |
| `.claude/hooks/check.sh` | lässt Claude erst enden, wenn die Prüfungen der geänderten Seite grün sind |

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

`ddev composer update` und in `frontend/` `ddev exec 'cd ../frontend && npm update'`, danach alle Tests. EXT:headless und `@t3headless/nuxt-typo3` gemeinsam aktualisieren. Der Dev Companion hat noch keine Versionen und ist in `cms/composer.json` auf einen Commit festgelegt. Nach dem Ändern des Commits die Schritte zum Dev Companion aus `.ddev/commands/host/setup` ausführen.
