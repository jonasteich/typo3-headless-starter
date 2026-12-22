---
name: abnahme
description: Abnahme einer Funktion oder Änderung in diesem TYPO3-Projekt, bevor sie als fertig gilt. Verwenden vor jeder Meldung „fertig“, vor einem Pull Request und wenn jemand fragt, ob etwas wirklich funktioniert.
---

# Abnahme

Grüne Prüfungen genügen nicht. Probiere jeden zutreffenden Zustand wirklich aus und notiere, was du gesehen hast.

1. Lies die Änderung (`git diff`) und die ursprüngliche Aufgabe. Fehlt etwas oder ist etwas dazugekommen, das niemand wollte?
2. Prüfe jeden eigenen Code gegen die Reihenfolge in `CLAUDE.md`. Kann der Core das doch, ersetze den Code.
3. Starte `ddev exec build/deploy.sh`, `ddev check`, `ddev build-frontend` und die Browsertests.
4. Geh die Zustände durch. Schreib zu jedem „geprüft: Ergebnis“ oder „trifft nicht zu: Grund“.
5. Behebe Funde, schreib für jeden einen Test und wiederhole Schritt 3.

## Zustände

- **Leer:** jedes optionale Feld ohne Inhalt, auch kein Bild, Zahl 0, kein Enddatum
- **Sichtbarkeit:** versteckt, gelöscht, geplant, abgelaufen; als Redaktion in der Vorschau, als Besucher nicht sichtbar
- **Beide Wege:** direkt aufgerufen (Server) und über einen Link erreicht (Browser), danach zurück
- **Cache:** im Backend ändern, dann die Ausgabe ohne Leeren des Caches ansehen
- **Zeit:** Wechsel bei gefülltem Cache, also Startzeit, Endzeit, letzter Tag
- **Eingaben:** sehr langer Text, Sonderzeichen, gleicher Titel zweimal, falscher Dateityp
- **Abläufe:** Neuladen nach dem Absenden, zurück im Browser, zwei gleichzeitige Anfragen, alter Link
- **Ausfall:** TYPO3 antwortet nicht oder mit Fehler, Mailserver, Suche oder Webhook-Ziel nicht erreichbar
- **Sprachen:** jede Sprache, auch ohne vorhandene Übersetzung
- **Redaktion:** als `editor` im Browser anlegen, ändern, übersetzen; die Vorschau im Seitenmodul ansehen
- **Adressen:** kein Link auf die Adresse des CMS in HTML, JSON, Sitemap oder Mail
- **Darstellung:** schmaler Bildschirm, Tastatur, axe ohne Funde
- **Protokolle:** `cms/var/log`, `ddev logs` und Browserkonsole ohne neue Fehler, auch keine Hydration-Warnung
- **Frische Installation:** nur bei Änderungen an Setup, Konfiguration, Paketen oder Rechten: neuer Klon, leere Datenbank, Production-Kontext

## Bericht

Nenne zuerst offene Punkte, danach die geprüften Zustände mit Ergebnis. Was du nicht ausprobiert hast, steht als „nicht geprüft“ im Bericht.
