# TYPO3 14 headless mit Nuxt

`cms/` ist TYPO3 mit EXT:headless und liefert JSON. `frontend/` ist die Website in Nuxt mit dem Modul `@t3headless/nuxt-typo3`. Der Browser spricht nur mit der Website, sie holt alles von TYPO3. Alles läuft in DDEV. `ddev exec` startet in `cms/`. Prüfungen über `ddev exec composer …` starten, denn `ddev composer …` verschluckt bei Fehlern die Ausgabe.

## Befehle

- `ddev setup`: leere Datenbank einrichten, mit Beispielseiten und den Konten `admin` und `editor`
- `ddev check`: alle Prüfungen und Tests ohne Browser, mit `cms` oder `frontend` nur eine Seite
- `ddev exec composer fix`: Rector und Coding Standard anwenden
- `ddev exec build/deploy.sh`: nach Änderungen an Schema, Content Blocks oder Rechten
- `ddev typo3 cache:flush`: nach Änderungen an TypoScript
- `ddev build-frontend`: Website bauen und neu starten, `ddev dev-frontend`: mit Hot Reload
- `cd e2e && LOCAL_PASSWORD="$(ddev local-password)" npm test`: Browsertests

## So wird hier gebaut

Bevor du etwas baust, geh diese Reihenfolge durch und nimm die erste Stufe, die reicht:

1. Funktion des TYPO3-Core, von EXT:headless oder des Nuxt-Moduls
2. Konfiguration: Site Set, TypoScript, TSconfig, TCA, `nuxt.config.ts`
3. gepflegte Extension mit Unterstützung für TYPO3 14 oder gepflegtes Nuxt-Modul
4. eigener Code

Stufe 3 und 4 begründest du mit zwei Sätzen in `docs/decisions.md`: was es schon gibt und warum das nicht reicht.

- Schlage APIs für TYPO3 14 nach, auch vermeintlich bekannte: zuerst über den MCP-Server `typo3-dev-companion`, dann im Quelltext unter `cms/vendor`. EXT:headless 5 unterscheidet sich von Version 4, das Nuxt-Modul steht in `frontend/node_modules/@t3headless`. Dein Wissen stammt oft aus älteren Versionen.
- Nimm für Inhaltselemente, Module, Tests und Sitepackage die Skills `typo3-*`. Sie kennen nur Fluid: Die Ausgabe im Frontend entsteht hier durch TypoScript und eine Vue-Komponente. Lies `fallstricke` vor Code mit Headless, Cache, Zeit, Formularen, Mails, Webhooks, Slugs oder personenbezogenen Daten.
- Neue Funktionen: erst kurzer Plan, dann Umsetzung in kleinen Schritten, am Ende der Skill `abnahme`.

## Ein neues Inhaltselement

`starter/teaser` ist das Muster. In dieser Reihenfolge:

1. `ContentBlocks/ContentElements/<name>`: `config.yaml`, `labels.xlf`, `de.labels.xlf`, Icon, Backend-Vorschau
2. `TypoScript/Elements/<name>.typoscript`: Ausgabe als JSON
3. `Classes/Setup/ExamplePages.php`: einmal voll, einmal nur mit Pflichtfeldern
4. `ddev exec build/deploy.sh`, dann `ddev exec 'UPDATE_FIXTURES=1 composer test:functional'` und den Unterschied in `frontend/tests/fixtures` lesen
5. `app/components/typo3/T3Ce<Name>.vue` und ein Test in `frontend/tests/website.test.ts`

## Festlegungen

- Inhaltselemente sind Content Blocks. Ihr Name beginnt mit `starter/`, daraus leitet `project:setup` die Rechte der Gruppe `Editor` ab.
- Jedes Element, das die Redaktion wählen kann, hat eine Komponente. Andere sind in `PageTsConfig/content-types.tsconfig` gesperrt.
- Datensätze schreibst du über den DataHandler (`RecordWriter`), nicht direkt in die Datenbank.
- `cms/config/system/settings.php` enthält Produktionswerte ohne Geheimnisse. Alles je Umgebung steht als Variable in `additional.php` und in `docs/deployment.md`.
- Rollen, geplante Aufgaben und Webhooks gehören in `project:setup`. Das Kommando läuft bei jedem Deployment und muss wiederholbar sein.
- Code, Kommentare und Commits auf Englisch, Dokumentation auf Deutsch.
