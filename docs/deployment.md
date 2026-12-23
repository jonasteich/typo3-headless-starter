# Operations

## Environment variables

### TYPO3 (`cms/`)

The variables have to be set for web server, console and cron jobs, already during `composer install`.

| Variable | Meaning |
|---|---|
| `TYPO3_CONTEXT` | `Production` |
| `TYPO3_ENCRYPTION_KEY` | Required, at least 64 characters: `openssl rand -hex 48`. TYPO3 does not start without the key. |
| `TYPO3_BASE_URL`, `TYPO3_FRONTEND_URL` | Addresses of TYPO3 and website without a trailing slash, always both. Without them the values from `config/sites/main/config.yaml` apply. |
| `TYPO3_BACKEND_COOKIE_DOMAIN` | common domain of both addresses, such as `example.com`. Without it the preview shows no hidden pages. Every subdomain then receives the backend cookie. |
| `TYPO3_TRUSTED_HOSTS` | regular expression for allowed host names, such as `cms\.example\.com` |
| `TYPO3_REVERSE_PROXY_IP` | address of the Nuxt server, plus that of a proxy in front of TYPO3, separated by commas. Without it TYPO3 sees all visitors under one address. |
| `TYPO3_DB_HOST`, `TYPO3_DB_PORT`, `TYPO3_DB_NAME`, `TYPO3_DB_USER`, `TYPO3_DB_PASSWORD` | Database |
| `TYPO3_MAIL_TRANSPORT` | `smtp` or `sendmail` |
| `TYPO3_MAIL_SMTP_SERVER`, `TYPO3_MAIL_SMTP_USERNAME`, `TYPO3_MAIL_SMTP_PASSWORD` | Mail server as `host:port` and credentials |
| `TYPO3_MAIL_FROM_ADDRESS`, `TYPO3_MAIL_FROM_NAME` | Sender |
| `TYPO3_INSTALL_TOOL_PASSWORD_HASH` | only if needed. Put it in single quotes in shell files, the hash contains `$`. |

### Website (`frontend/`)

Nuxt reads the variables at startup, not during the build. The same build runs in every environment.

| Variable | Meaning |
|---|---|
| `NUXT_CMS_URL` | Required: public address of TYPO3, the same as `TYPO3_BASE_URL` |
| `NUXT_CMS_INTERNAL_URL` | only if the server reaches TYPO3 under another address, such as in an internal network |
| `PORT`, `HOST` | address Nuxt listens on. The default is port 3000. |

A proxy with TLS sits in front of the Nuxt server. It sets `X-Forwarded-For`, `X-Forwarded-Host` and `X-Forwarded-Proto` itself and takes no values from the visitor.

Visitors do not need TYPO3. Access to the address of the CMS can be restricted to editors and the Nuxt server.

## First installation

```bash
cd cms
composer install --no-dev
ADMIN_PASSWORD='…' build/setup.sh
```

The script expects an empty database and creates the root page, the group `Editor` and the administrator account, no example content.

```bash
cd frontend
npm ci && npm run build
node .output/server/index.mjs     # as a service that restarts on errors
```

Only `.output` has to go to the server, it contains all dependencies.

## Every further deployment

TYPO3 first, then the website. If a change removes a field from the JSON, the website that no longer needs it goes online first.

```bash
cd cms && composer install --no-dev && build/deploy.sh
cd frontend && npm ci && npm run build      # then restart the service
```

Both commands print `TODO` at the end if permissions have to be decided. Editors only see new tables once `Configuration/Editors.yaml` of their package names them under `tables`. Personal data belongs under `restrictedTables`.

Whatever administrators have removed from or additionally given to the group `Editor` stays that way on every deployment.

## Cron job

```
*/5 * * * * cd /path/to/project/cms && vendor/bin/typo3 scheduler:run
```

Before going live: adjust the addresses in `cms/config/sites/main/config.yaml`, set up backups for the database and `cms/public/fileadmin`, and open the preview of a hidden page as an editor.
