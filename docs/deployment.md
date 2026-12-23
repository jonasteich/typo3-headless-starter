# Betrieb

## Umgebungsvariablen

### TYPO3 (`cms/`)

Die Variablen müssen für Webserver, Konsole und Cronjobs gesetzt sein, auch schon bei `composer install`.

| Variable | Bedeutung |
|---|---|
| `TYPO3_CONTEXT` | `Production` |
| `TYPO3_ENCRYPTION_KEY` | Pflicht, mindestens 64 Zeichen: `openssl rand -hex 48`. Ohne den Schlüssel startet TYPO3 nicht. |
| `TYPO3_BASE_URL`, `TYPO3_FRONTEND_URL` | Adressen von TYPO3 und Website ohne Schrägstrich am Ende, immer beide. Ohne sie gelten die Werte aus `config/sites/main/config.yaml`. |
| `TYPO3_BACKEND_COOKIE_DOMAIN` | gemeinsame Domain beider Adressen, etwa `example.com`. Ohne sie zeigt die Vorschau keine versteckten Seiten. Jede Subdomain erhält damit das Cookie des Backends. |
| `TYPO3_TRUSTED_HOSTS` | regulärer Ausdruck für erlaubte Hostnamen, etwa `cms\.example\.com` |
| `TYPO3_REVERSE_PROXY_IP` | Adresse des Nuxt-Servers, dazu die eines Proxys vor TYPO3, mit Komma getrennt. Ohne sie sieht TYPO3 alle Besucher unter einer Adresse. |
| `TYPO3_DB_HOST`, `TYPO3_DB_PORT`, `TYPO3_DB_NAME`, `TYPO3_DB_USER`, `TYPO3_DB_PASSWORD` | Datenbank |
| `TYPO3_MAIL_TRANSPORT` | `smtp` oder `sendmail` |
| `TYPO3_MAIL_SMTP_SERVER`, `TYPO3_MAIL_SMTP_USERNAME`, `TYPO3_MAIL_SMTP_PASSWORD` | Mailserver als `host:port` und Zugangsdaten |
| `TYPO3_MAIL_FROM_ADDRESS`, `TYPO3_MAIL_FROM_NAME` | Absender |
| `TYPO3_INSTALL_TOOL_PASSWORD_HASH` | nur bei Bedarf. In Shell-Dateien in einfache Anführungszeichen setzen, der Hash enthält `$`. |

### Website (`frontend/`)

Nuxt liest die Variablen beim Start, nicht beim Bauen. Derselbe Build läuft in jeder Umgebung.

| Variable | Bedeutung |
|---|---|
| `NUXT_CMS_URL` | Pflicht: öffentliche Adresse von TYPO3, dieselbe wie `TYPO3_BASE_URL` |
| `NUXT_CMS_INTERNAL_URL` | nur falls der Server TYPO3 über eine andere Adresse erreicht, etwa im internen Netz |
| `PORT`, `HOST` | Adresse, unter der Nuxt lauscht. Vorgabe ist Port 3000. |

Vor dem Nuxt-Server steht ein Proxy mit TLS. Er setzt `X-Forwarded-For`, `X-Forwarded-Host` und `X-Forwarded-Proto` selbst und übernimmt keine Werte vom Besucher.

Besucher brauchen TYPO3 nicht. Die Adresse des CMS lässt sich auf Redaktion und Nuxt-Server beschränken.

## Erste Installation

```bash
cd cms
composer install --no-dev
ADMIN_PASSWORD='…' build/setup.sh
```

Das Skript erwartet eine leere Datenbank und legt Startseite, Gruppe `Editor` und das Administratorkonto an, keine Beispielinhalte.

```bash
cd frontend
npm ci && npm run build
node .output/server/index.mjs     # als Dienst, der bei Fehlern neu startet
```

Auf den Server muss nur `.output`, es enthält alle Abhängigkeiten.

## Jedes weitere Deployment

Zuerst TYPO3, dann die Website. Entfernt eine Änderung ein Feld aus dem JSON, geht zuerst die Website online, die es nicht mehr braucht.

```bash
cd cms && composer install --no-dev && build/deploy.sh
cd frontend && npm ci && npm run build      # danach den Dienst neu starten
```

Beide Kommandos geben am Ende `TODO` aus, wenn Rechte zu entscheiden sind. Neue Tabellen sieht die Redaktion erst, wenn `Configuration/Editors.yaml` ihres Pakets sie unter `tables` nennt. Personendaten gehören unter `restrictedTables`.

Was Administratoren der Gruppe `Editor` entzogen oder zusätzlich gegeben haben, bleibt bei jedem Deployment so.

## Cronjob

```
*/5 * * * * cd /pfad/zum/projekt/cms && vendor/bin/typo3 scheduler:run
```

Vor dem Livegang: Adressen in `cms/config/sites/main/config.yaml` anpassen, Datensicherung für Datenbank und `cms/public/fileadmin` einrichten, als Redaktion die Vorschau einer versteckten Seite öffnen.
