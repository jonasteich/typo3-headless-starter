---
name: abnahme
description: Abnahme einer Funktion oder Änderung in diesem TYPO3-Projekt, bevor sie als fertig gilt. Verwenden vor jeder Meldung „fertig“, nach jeder Extension, vor einem Pull Request und wenn jemand fragt, ob etwas wirklich funktioniert.
---

# Abnahme

Grüne Prüfungen genügen nicht. Probiere jeden Zustand wirklich aus, im Browser und als die Person, die es betrifft. curl gegen TYPO3 zählt nicht als Beleg für die Website.

1. Lies die Änderung (`git diff`) und die ursprüngliche Aufgabe. Fehlt etwas oder ist etwas dazugekommen, das niemand wollte?
2. Kann der Core etwas davon doch (Reihenfolge in `CLAUDE.md`), ersetze den Code.
3. Starte `ddev exec build/deploy.sh`, `ddev check` und `ddev e2e`.
4. Geh die Zustände durch und füll das Protokoll aus, **während** du prüfst.
5. Behebe Funde, such dieselbe Ursache an allen anderen Stellen, schreib für jeden einen Test und wiederhole Schritt 3.

## Protokoll

Pflicht und Teil des Berichts, eine Zeile je Zustand. Beleg ist ein Befehl mit Ausgabe, der Name eines Tests oder ein Bildschirmfoto. Ohne Beleg heißt das Ergebnis „nicht geprüft“.

| Zustand | Ergebnis | Beleg |
|---|---|---|
| *Muster:* Vom Server abgelehnt | Meldung am Feld, Eingaben noch da | Test „rejected“ in `e2e/tests/<name>.spec.ts` |
| *Muster:* Zeit | trifft nicht zu: keine Daten mit Datum | |

## Zustände

**Redaktion**

- **Selbst angelegt:** nie nur Beispieldaten ansehen. Neuen Datensatz im Backend anlegen, übersetzen, mit dem Beispiel vergleichen: gleiche Felder im Formular, gleiches Ergebnis?
- **Falsch bedient:** ohne Auswahl speichern, Element auf ungeeigneter Seite, Zahl mit Komma, Ende vor Beginn, PDF im Bildfeld. Der Rest der Seite bleibt stehen.
- **Datensatz lebt weiter:** nach der ersten Nutzung geändert, versteckt, gelöscht, Frist abgelaufen, danach noch einmal versucht. Was geschieht mit Anmeldungen, Mails, alten Links, Webhooks, Suchindex?
- **Jede Rolle:** sieht und tut, was sie soll, und **nicht** mehr. Auch lesen und exportieren zählt.

**Besucher**

- **Vom Server abgelehnt:** Wert, den der Browser durchlässt. Meldung verständlich und am Feld, Eingaben noch da, Fokus auf der Meldung.
- **Langsames Netz:** sofort tippen und klicken, bevor JavaScript läuft.
- **Sitzung weg:** abgelaufen oder abgemeldet, für jede Seite, jedes Formular, jede Datei. Danach zurück im Browser.
- **Eingaben:** sehr langer Text, `<b>`, 0, Punkt und Komma in Zahlen, kürzestes erlaubtes Suchwort, falscher Dateityp
- **Abläufe:** Doppelklick, Neuladen nach dem Absenden, zwei gleichzeitige Anfragen, alter Link
- **Sprachen:** Sprachwechsel auf jeder Detailseite, auch ohne vorhandene Übersetzung

**Betrieb**

- **Ausfall:** Mailserver aus, TYPO3 stumm, Suche oder Webhook-Ziel langsam (10 s) oder weg. Der Besucher wartet nicht mit.
- **Zeit:** Wechsel bei gefülltem Cache, also Startzeit, Endzeit, letzter Tag
- **Adressen:** kein Link auf das CMS in Mails, Feeds und Kalenderdateien
- **Protokolle:** `cms/var/log` und `ddev logs` ohne neue Fehler
- **Frische Installation:** nur bei Änderungen an Setup, Konfiguration, Paketen oder Rechten: neuer Klon, leere Datenbank, einmal mit und einmal ohne `--example`, Production-Kontext

**Ansehen:** Bildschirmfoto jeder neuen Seite auf Telefon und Rechner. Leere Felder, tote Links, axe, Überbreite, Konsole und Fehler im Seitenaufbau prüfen die Tests schon für alle Seiten, gutes Aussehen nicht.

## Bericht

Zuerst, was offen oder nicht geprüft ist, dann das Protokoll. „Vollständig“ und „alles funktioniert“ stehen nie im Bericht. Entfernte oder gelockerte Zusicherungen einzeln nennen, mit Ursache.
