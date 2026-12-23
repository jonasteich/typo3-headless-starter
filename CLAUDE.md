**Claude Code muss in diesem Ordner gestartet sein.** Dann hat ein Hook am Anfang der Sitzung „Projektregeln aktiv“ gemeldet. Fehlt die Meldung, wirken Regeln, Skills, Dev Companion und Stop-Hook nicht: Sag das zuerst und empfiehl eine neue Sitzung hier. Sonst Skills und `.claude/rules/` als Datei lesen, `ddev companion` statt MCP nehmen und vor jedem „fertig“ `.claude/hooks/check.sh` starten.

# TYPO3 14 headless mit Nuxt

`cms/` ist TYPO3 mit EXT:headless und liefert JSON. `frontend/` ist die Website in Nuxt mit dem Modul `@t3headless/nuxt-typo3`. Der Browser spricht nur mit der Website, sie holt alles von TYPO3. Alles läuft in DDEV. `ddev exec` startet in `cms/`. `ddev composer …` verschluckt bei Fehlern die Ausgabe, deshalb `ddev exec composer …`.

## Befehle

- `ddev setup`: leere Datenbank einrichten, mit Beispielseiten und den Konten `admin` und `editor`
- `ddev check`: alles außer Browsertests, mit `cms` oder `frontend` nur eine Seite, mit `--quick` ohne Tests
- `ddev e2e`: Browsertests, mit Dateiname nur diese
- `ddev exec composer test -- --filter <Name>`: einzelne Tests von TYPO3
- `ddev exec composer fix`: Rector und Coding Standard anwenden
- `ddev exec build/deploy.sh`: nach Änderungen an Schema, Content Blocks oder Rechten
- `ddev typo3 cache:flush`: nach Änderungen an TypoScript
- `ddev build-frontend`: Website bauen und neu starten, `ddev dev-frontend`: mit Hot Reload

Muster in der Shell immer in Anführungszeichen (`--include='*.php'`), zsh bricht sonst den ganzen Befehl ab.

## So wird hier gebaut

Bevor du etwas baust, geh diese Reihenfolge durch und nimm die erste Stufe, die reicht:

1. Funktion des TYPO3-Core, von EXT:headless oder des Nuxt-Moduls
2. Konfiguration: Site Set, TypoScript, TSconfig, TCA, `nuxt.config.ts`
3. gepflegte Extension mit Unterstützung für TYPO3 14 oder gepflegtes Nuxt-Modul
4. eigener Code

Stufe 3 und 4 begründest du mit zwei Sätzen in `docs/decisions.md`: was es schon gibt und warum das nicht reicht.

- Schlage APIs für TYPO3 14 nach, auch vermeintlich bekannte: zuerst über den MCP-Server `typo3-dev-companion`, dann im Quelltext unter `cms/vendor` und `frontend/node_modules/@t3headless`.
- Skills: `typo3-*` für Inhaltselemente, Module, Tests und Sitepackage, aber sie kennen nur Fluid, die Ausgabe entsteht hier durch TypoScript und Vue. `formulare` vor allem, was Besucher absenden oder nur angemeldet sehen. `fallstricke` vor Code mit Headless, Cache, Zeit, Mails, Webhooks, Slugs oder personenbezogenen Daten.

## Eine Funktion nach der anderen

1. Kurzer Plan. Jede fachliche Funktion (Veranstaltungen, Portal) ist eine eigene Extension unter `cms/packages`.
2. Bauen, bis TYPO3, JSON, Vue und Browsertest zusammen laufen. Erst dann committen und die nächste beginnen, nie erst alles in TYPO3.
3. Skill `abnahme`. Der Abschlussbericht nennt nur, was einen Beleg hat, und zuerst, was offen ist.

- Lass jeden neuen Test einmal absichtlich scheitern, sonst beweist er nichts.
- Entferne oder lockere keine Zusicherung, ohne die Ursache zu kennen und Ersatz zu schaffen. Beides steht im Commit.

## Ein neues Inhaltselement

`starter/teaser` ist das Muster. In dieser Reihenfolge:

1. `ContentBlocks/ContentElements/<name>`: `config.yaml`, `labels.xlf`, `de.labels.xlf`, Icon, Backend-Vorschau
2. `TypoScript/Elements/<name>.typoscript`: Ausgabe als JSON
3. `Classes/Setup/ExamplePages.php`: einmal voll, einmal nur mit Pflichtfeldern
4. `ddev exec build/deploy.sh`, dann `ddev exec 'UPDATE_FIXTURES=1 composer test'` und den Unterschied in `frontend/tests/fixtures` lesen
5. `app/components/typo3/T3Ce<Name>.vue`. Beispiele im Fixture werden von selbst gerendert, gegen die Typen geprüft und im Backend gespeichert. Ein eigener Test in `frontend/tests/website.test.ts` lohnt sich nur für eigene Logik.

## Festlegungen

- Inhaltselemente sind Content Blocks. `project:setup` gibt sie der Gruppe `Editor` frei. Eigene Tabellen brauchen einen Eintrag in `Configuration/Editors.yaml`.
- Jedes Element, das die Redaktion wählen kann, hat eine Komponente. Andere sind in `PageTsConfig/content-types.tsconfig` gesperrt.
- Datensätze schreibst du über den DataHandler (`RecordWriter`), nicht direkt in die Datenbank.
- `cms/config/system/settings.php` enthält Produktionswerte ohne Geheimnisse. Alles je Umgebung steht als Variable in `additional.php` und in `docs/deployment.md`.
- Rollen, geplante Aufgaben und Webhooks gehören in `project:setup`. Das Kommando läuft bei jedem Deployment und muss wiederholbar sein.
- Code, Kommentare und Commits auf Englisch, Dokumentation auf Deutsch.
