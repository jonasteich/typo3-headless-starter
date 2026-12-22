---
name: fallstricke
description: Bekannte Fehlerquellen in TYPO3 14 und Headless mit Nuxt, die in echten Projekten aufgetreten sind. Vor Code lesen, der mit JSON-Ausgabe, Nuxt-Server, Vorschau, Cache, Zeitsteuerung, Übersetzungen, Slugs, Extbase-Formularen, Bestätigungslinks, Mails, Warteschlangen, Webhooks, Reactions, Backend-Rechten oder personenbezogenen Daten zu tun hat, und bei der Suche nach Fehlern in diesen Bereichen.
---

# TYPO3-Fallstricke

Jede Regel stammt aus einem Fehler, der trotz grüner Tests durchgerutscht ist. Prüfe die betroffenen Punkte vor dem Schreiben und decke sie danach mit einem Test ab. Bei Widerspruch gilt der Quelltext in `cms/vendor`, dann passe die Regel an.

## Headless: Ausgabe von TYPO3

- EXT:headless 5 kürzt die Standardausgabe. Titel, eigene Felder und Kategorien fehlen, bis TypoScript sie ergänzt.
- Meta-Angaben kommen für HTML maskiert an, Nuxt maskiert noch einmal. `app/plugins/cms.ts` hebt das auf. Mit „&“ und Anführungszeichen testen.
- `page.config.sendCacheHeaders` steht in EXT:headless auf 1, der Browser würde das JSON ein Jahr behalten. Der Starter schaltet es ab. Bei neuen Seitentypen auf Basis von `lib.headlessPage` ebenfalls abschalten.
- Unbekannte Parameter ohne `cHash` beantwortet TYPO3 mit 404. `server/utils/cms.ts` lässt nur bekannte durch. Parameter der Website, etwa für Filter, dort nicht eintragen.
- Jede neue Ausgabe nach der Adresse des CMS durchsuchen: Menü, Suche, Feed, Sitemap, Mail, Canonical. Mails und Weiterleitungen aus eigenen Endpunkten brauchen `frontendBase`.
- Bilder über `headless-files` ausgeben. Kleinere Varianten unter `autogenerate` verlieren sonst das Format, `fileExtension` dort noch einmal angeben.

## Headless: Website

- Eine Nitro-Route `[...path]` passt nicht auf den leeren Pfad. Die Anfrage landet dann beim Rendern der Seite, die wieder dieselbe Anfrage stellt, bis der Speicher voll ist.
- `<NuxtErrorBoundary>` und `onErrorCaptured` fangen Fehler in Templates auf dem Server nicht ab. `ContentElement.ts` tut es, deshalb Elemente immer mit `T3Renderer` ausgeben.
- Antworten von TYPO3 hängen an der Anmeldung. Nie mit `routeRules`, `defineCachedEventHandler` oder in einem CDN zwischenspeichern, ohne Anfragen mit Cookie auszunehmen.
- Pfade erst mit `new URL()` auflösen, dann prüfen. Eine Prüfung des Textes übersieht kodierte Punkte und Backslashes. Backend und Install-Tool dürfen über die Website nicht erreichbar sein.
- Die Vorschau versteckter Seiten braucht das Cookie des Backends: `TYPO3_BACKEND_COOKIE_DOMAIN` gesetzt, beide Adressen unter derselben Domain. Prüfen mit dem Konto `editor`, nicht nur mit einem API-Aufruf.
- Jeder Test gegen die API kann grün sein, während die Seite im Browser kaputt ist. Abläufe über Klicks prüfen: Navigation, zurück, Sprache wechseln, Datei öffnen, Fehlerseite verlassen.
- Neue fremde Quellen (Karten, Schriften, Videos) sperrt die Content Security Policy in `server/plugins/security-headers.ts`. Erst nach Einwilligung laden, dann gezielt freigeben.

## Headless: Formulare und Login

EXT:form und EXT:felogin sind nicht installiert. Vor dem Einbau:

- POST braucht einen eigenen Weg im Nuxt-Server: Herkunft prüfen, Cookies in beide Richtungen, Limit für die Größe, Adresse des Besuchers weitergeben.
- `status: success` heißt bei EXT:headless nur, dass der Schritt angenommen wurde. Mehrere Seiten, „Zurück“, Fieldsets, Fehler je Feld und der Redirect-Finisher müssen einzeln funktionieren.
- Alle Feldtypen, die der Formular-Editor anbietet, brauchen eine Darstellung, oder sie werden dort gesperrt.
- Beim Passwortformular liefert EXT:headless 5.0.0 das Feld `hash` ohne Namensraum. Fehler beim Passwort anzeigen, nicht nur zurück zum Formular.

## Cache und Zeit

- Zeitabhängige Ausgabe braucht eine Cache-Laufzeit bis zum nächsten Wechsel. Das gilt auch für Listen, Feeds und Teaser auf anderen Seiten.
- Eigene Cache-Tags müssen beim Speichern im Backend geleert werden. Test: im Backend ändern, dann ohne Leeren des Caches die Ausgabe prüfen.
- `config.sendCacheHeaders = 1` nicht verwenden. TYPO3 kann den Cache der Browser nicht leeren. Für Proxys gibt es `sendCacheHeadersForSharedCaches`.
- „Anzeigen bis“ ist das Core-Feld `endtime`. Es begrenzt auch den Seitencache, ein eigenes Datumsfeld tut das nicht. Ein Datum ohne Uhrzeit speichert der Core als 0 Uhr, der letzte Tag würde also fehlen. Er muss ganz mitzählen.

## Datenbank und Extbase

- `Connection::select()` wendet die Standardrestriktionen an und findet versteckte Datensätze nicht.
- `QueryBuilder::forUpdate()` verlor die Sperre ohne Fehlermeldung. Zeilensperren mit zwei gleichzeitigen Anfragen testen.
- Der DataHandler ignoriert unbekannte Felder stillschweigend und schreibt Fehler nur in `errorLog`. `RecordWriter` macht aus beidem eine Ausnahme.
- Wer eine Seite per DataHandler anlegt und danach den Slug ändert, erzeugt eine Weiterleitung in EXT:redirects. Den Slug gleich beim Anlegen setzen.
- Mit einer Seiten-UID als `pid` landet ein neues Element ganz oben. Für „darunter“ die negative UID des Vorgängers verwenden.
- Abweichende Tabellennamen sofort in `Configuration/Extbase/Persistence/Classes.php` zuordnen.
- DTOs für Extbase-Formulare mit Constructor Promotion und Vorgabewerten anlegen.
- Vor der Nutzung eines Validators `$supportedOptions` lesen. `NumberRange` kennt `notInRangeMessage`, nicht `message`.

## Übersetzungen und Slugs

- In `limitToPages` auch `page["l10n_parent"]` prüfen, sonst liefern übersetzte Detailseiten 404.
- `uniqueInSite` und `uniqueInPid` prüfen nichts, wenn der Ordner außerhalb jeder Site liegt. Dort `unique` nehmen und mit zwei gleichen Titeln testen.
- Sprachpakete kommen aus `LANG.availableLocales`.

## Formulare, Bestätigungslinks und Mails

- Nach jedem erfolgreichen POST weiterleiten, sonst sendet Neuladen doppelt.
- Bestätigungslinks brauchen ein Ablaufdatum, prüfen die Fachregeln beim Einlösen erneut und ändern erst per POST etwas. Mailprogramme rufen Links vorab auf.
- Eingaben erst normalisieren, dann prüfen und genau das geprüfte Ergebnis verwenden.
- Erst nach erfolgreichem Versand als „benachrichtigt“ markieren.
- Zu jedem Rate-Limit gehört `reverseProxyIP`. Ohne die Angabe teilen sich hinter einem Proxy alle Besucher eine Adresse.
- `redirectPageLogin` in EXT:felogin wirkt nur mit `redirectMode`.

## Webhooks, Reactions und Warteschlangen

- Klassen mit `#[WebhookMessage]` nie in `Services.yaml` ausschließen, sonst wird die Nachricht nicht registriert.
- Reactions nicht als `final` deklarieren, der Container braucht einen Proxy.
- `additional_headers` als leeres Array speichern, nicht als `NULL`.
- „Handled successfully“ beweist nichts. Webhooks bis zum echten Empfänger testen.
- Der Core richtet für den Doctrine-Transport weder Wiederholung noch Fehlerablage ein. Beides selbst konfigurieren und mit einem nicht erreichbaren Ziel testen.

## Backend und Rechte

- Zum Zugriff gehören Modul, `tables_select`, `tables_modify`, Felder, Seitenrechte und Sprache. Immer mit dem Konto `editor` prüfen, nie nur als Administrator.
- Pfade und Namen von Modulen aus `Configuration/Backend/Modules.php` lesen, sie haben sich in Version 14 geändert.
- `Resources/Public` jeder Extension braucht mindestens eine Datei in Git. Sonst fehlen nach `composer install` die Asset-Links und das Seitenmodul bricht ab.

## Personenbezogene Daten

- Alle Ablagen auflisten: Fachtabelle, `sys_history`, `sys_log`, Warteschlange, Logdateien, Mails. Löschfristen gelten für jede davon.
- `extbase.enableHistoryTracking` bleibt aus. Sonst landen Formulardaten zusätzlich in `sys_history`.
- Zusagen wie „wird nach 30 Tagen gelöscht“ immer als Test schreiben.
