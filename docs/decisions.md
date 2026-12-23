# Entscheidungen

Neue Einträge oben. Jeder Eintrag sagt, was es schon gibt und warum das nicht reicht.

## Git-Hooks ohne Werkzeug wie Husky

Claude Code kennt eigene Hooks, sie wirken aber nur, wenn die Sitzung im Projektordner beginnt. Git führt `.githooks` immer aus, `ddev setup` aktiviert den Ordner mit `core.hooksPath`. Husky bräuchte Node.js auf dem Rechner und ein `package.json` im Wurzelverzeichnis.

## Tabellen brauchen eine Entscheidung für die Redaktion

Der Core vergibt Rechte je Gruppe, kennt aber keinen Unterschied zwischen Inhalten und Personendaten. Rechte nach Präfix gaben der Redaktion auch Kundendaten. Deshalb nennt `Configuration/Editors.yaml` jedes Pakets seine Tabellen, `project:setup` meldet fehlende.

## Ohne Formulare und Login

EXT:headless kann EXT:form und EXT:felogin als JSON ausgeben, das Nuxt-Modul hat dafür aber keine Komponenten. Vorbereitet ist nur der Weg durch Nuxt für POST, Cookies und Umleitungen. Der Rest kommt dazu, wenn ein Projekt es braucht, siehe Skill `formulare`.

## Eigener Weg zu TYPO3 im Nuxt-Server

Das Modul kann TYPO3 direkt aus dem Browser ansprechen. Dann wäre die API öffentlich, bräuchte CORS, und die Vorschau hinge an Cookies fremder Domains. Deshalb leitet `server/middleware` JSON, Dateien und Sitemaps weiter und lässt nur Lesezugriffe auf bekannte Pfade zu. Für viel Last kann ein Webserver Dateien direkt ausliefern.

## Eigene Komponenten statt derer des Moduls

Ersetzt sind nur Komponenten mit Lücken: `T3Renderer` (ein fehlerhaftes Element führt sonst zu Fehler 500), `T3HtmlParser`, `T3Link` und `T3CeUploads` (Links auf Dateien), `T3CeHeader` (zweites `h1`), `MediaYoutube` und `MediaVimeo` (laden ohne Einwilligung). Alles andere kommt aus dem Modul.

## Content Security Policy ohne `nuxt-security`

Das Modul setzt viele weitere Vorgaben, die erst wieder abgeschaltet werden müssten, und die Adresse des Backends steht erst zur Laufzeit fest. Die Regel in `server/plugins/security-headers.ts` ist kürzer als diese Konfiguration.

## Vertrag über gemeinsame Testdaten

EXT:headless liefert kein Schema. Deshalb schreibt `ContractTest.php` echte Antworten nach `frontend/tests/fixtures`, und die Tests der Website rendern genau diese. Eine Änderung auf einer Seite fällt sofort auf.

## Eigenes Kommando `project:setup`

`setup:begroups:default` legt die Gruppe `Editor` an, kennt aber die Content Blocks des Projekts nicht. `typo3 setup --create-site` würde die eigene Site-Konfiguration überschreiben. Deshalb ergänzt das Kommando Startseite und Rechte.

## Content Blocks statt handgeschriebener TCA

Der Core kann eigene Elemente über TCA und SQL. Content Blocks bündeln das je Element in einem Ordner. Für die JSON-Ausgabe bleibt je Element eine TypoScript-Datei nötig.

## Nuxt mit `@t3headless/nuxt-typo3`

Das Modul stammt aus dem Projekt von EXT:headless und wird mit ihm gepflegt. Für React gibt es nichts Vergleichbares. Es übernimmt Routing, Sprachen, Navigation und die Elemente des Core.

## Headless

Lohnt sich, wenn Inhalte auch in andere Kanäle gehen oder die Oberfläche eine Anwendung ist. Für eine reine Website ist TYPO3 mit Fluid weniger Aufwand: Vorschau, Formulare, Login und Suche funktionieren dort ohne zusätzlichen Code.
