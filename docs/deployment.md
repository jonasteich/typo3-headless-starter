# Operations

## What the servers need

- TYPO3: PHP 8.4 with the extensions `composer check-platform-reqs` names, ImageMagick or GraphicsMagick, MariaDB 10.11 (the version CI tests) or another database TYPO3 14 supports. The web server delivers `cms/public` only, never `cms`. Apache uses `public/.htaccess`, for nginx start with the [example of TYPO3](https://docs.typo3.org/m/typo3/reference-coreapi/14.3/en-us/Security/GuidelinesAdministrators/RestrictAccessToFiles.html): it denies more files than the one of DDEV in `.ddev/nginx_full` and protects uploaded SVG files.
- Website: Node.js 24 as a service, behind a proxy with TLS.
- File permissions as [TYPO3 recommends](https://docs.typo3.org/permalink/t3coreapi:file-permissions-composer@14.3): the web server only writes to `cms/public/fileadmin`, `cms/public/typo3temp` and `cms/var`. Everything else is read-only for it, including `cms/config`. That takes two users: one deploys and owns the files, the web server runs as another. Both write to the three folders, so give them a common group there.
- `cms/public/fileadmin` and `cms/var` belong to the installation, not to a release: keep them if every release has a folder of its own. Everything else comes from Git and `composer install`.

## Environment variables

### TYPO3 (`cms/`)

The variables have to be set for web server, console and cron jobs, already during `composer install`.

| Variable | Meaning |
|---|---|
| `TYPO3_CONTEXT` | `Production`, on a staging server `Production/Staging` |
| `TYPO3_ENCRYPTION_KEY` | Required, at least 64 characters: `openssl rand -hex 48`. TYPO3 does not start without the key. |
| `TYPO3_BASE_URL`, `TYPO3_FRONTEND_URL` | Addresses of TYPO3 and website without a trailing slash, always both. Without them the values from `config/sites/main/config.yaml` apply. |
| `TYPO3_BACKEND_COOKIE_DOMAIN` | common domain of both addresses, such as `example.com`. Without it the preview shows no hidden pages. Every subdomain then receives the backend cookie. |
| `TYPO3_TRUSTED_HOSTS` | regular expression for allowed host names, such as `cms\.example\.com` |
| `TYPO3_REVERSE_PROXY_IP` | address of the Nuxt server, plus that of a proxy in front of TYPO3, separated by commas. Without it TYPO3 sees all visitors under one address. |
| `TYPO3_DB_HOST`, `TYPO3_DB_PORT`, `TYPO3_DB_NAME`, `TYPO3_DB_USER`, `TYPO3_DB_PASSWORD` | Database |
| `TYPO3_MAIL_TRANSPORT` | `smtp` or `sendmail` |
| `TYPO3_MAIL_SMTP_SERVER`, `TYPO3_MAIL_SMTP_USERNAME`, `TYPO3_MAIL_SMTP_PASSWORD` | Mail server as `host:port` and credentials |
| `TYPO3_MAIL_FROM_ADDRESS`, `TYPO3_MAIL_FROM_NAME` | Sender |
| `TYPO3_WARNING_EMAIL` | receives a mail when several logins to the backend fail within an hour, or someone logs in to the Install Tool. Without it nobody is told. |
| `TYPO3_INSTALL_TOOL_PASSWORD_HASH` | only if needed. Put it in single quotes in shell files, the hash contains `$`. |

### Website (`frontend/`)

Nuxt reads the variables at startup, not during the build. The same build runs in every environment.

| Variable | Meaning |
|---|---|
| `NUXT_CMS_URL` | Required: public address of TYPO3, the same as `TYPO3_BASE_URL` |
| `NUXT_CMS_INTERNAL_URL` | only if the server reaches TYPO3 under another address, such as in an internal network |
| `PORT`, `HOST` | address Nuxt listens on. The default is port 3000. |

A proxy with TLS sits in front of the Nuxt server. It sets `X-Forwarded-For`, `X-Forwarded-Host` and `X-Forwarded-Proto` itself and takes no values from the visitor. TYPO3 takes the last address in `X-Forwarded-For` as the visitor. With a CDN in front of the proxy that would be the CDN: let the proxy replace the header by the address of the visitor. All limits per visitor depend on it.

Both addresses only work over HTTPS: the proxy redirects HTTP and sends `Strict-Transport-Security: max-age=31536000` for the website. TYPO3 sends the header for the backend itself, but it cannot redirect behind a proxy in `TYPO3_REVERSE_PROXY_IP`, because it takes every request from there for HTTPS. If the backend redirects forever, the proxy with TLS is missing in that variable.

Visitors do not need TYPO3. Access to the address of the CMS can be restricted to editors and the Nuxt server.

## First installation

```bash
cd cms
composer install --no-dev
ADMIN_PASSWORD='…' build/setup.sh
```

The script expects an empty database and creates the root page, the group `Editor` and the administrator account, no example content. `ADMIN_USERNAME` and `ADMIN_EMAIL` set name and address of the account.

[TYPO3 recommends](https://docs.typo3.org/m/typo3/reference-coreapi/14.3/en-us/Administration/PermissionsManagement/GeneralRecommendations/Index.html) an account for every person, with their name instead of `admin` or `editor`, permissions only through groups, an expiry date for temporary accounts, and a second factor (multi-factor authentication), which users set up in their profile.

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

The script also runs the upgrade wizards of TYPO3. If one fails, it stops: read the message, the website is not updated yet. After an update of TYPO3 run `ddev typo3 upgrade:run` locally first. It may change `cms/config/system/settings.php`: remove the `encryptionKey` it adds, put back the comments and commit the rest.

Whatever administrators have removed from or additionally given to the group `Editor` stays that way on every deployment.

## Site configuration

As TYPO3 recommends, `cms/config/sites` is in Git. It is the same on every server, only the addresses come from `TYPO3_BASE_URL` and `TYPO3_FRONTEND_URL`.

Change it in DDEV, in the backend or in the file, then commit `cms/config/sites` and deploy. The backend writes the file again, without its comments, so read the diff before the commit.

On servers `cms/config` is read-only for the web server (see “What the servers need”), so the backend cannot save the site configuration there and reports an error. If the web server may write to it, a change in the backend is not in Git: it blocks the next `git pull` or is lost with the next release.

## Staging

A second installation to try a version before it goes live, as [TYPO3 recommends](https://docs.typo3.org/m/typo3/reference-coreapi/14.3/en-us/Administration/Deployment/EnvironmentStages/Index.html). Same setup and same commands as in production, but its own database, files and variables:

- `TYPO3_CONTEXT=Production/Staging`, its own `TYPO3_ENCRYPTION_KEY`, addresses and `NUXT_CMS_URL`
- Mails to a mail catcher (`TYPO3_MAIL_SMTP_SERVER`), never to real recipients
- Password for website and backend in the proxy. Search engines would index the website otherwise, its `robots.txt` allows it on every server. The Nuxt server has to reach TYPO3 without the password, for example by its address.

Content only goes from production to staging, code only the other way. Leave personal data out of the copy of the database: `fe_users`, `be_users`, `be_sessions`, `fe_sessions`, `sys_log`, `sys_history` and the tables of your own packages with such data. Staging then keeps its own accounts. Files: `cms/public/fileadmin` without `_processed_`, then empty the table `sys_file_processedfile`. Run `build/deploy.sh` afterwards.

## Logs

`cms/var/log` gets a new file every day and keeps the last seven. Logs contain IP addresses, so a longer period needs a reason.

## Backups

What belongs in them: the database, `cms/public/fileadmin` without `_processed_`, every other file storage, and the environment variables, above all `TYPO3_ENCRYPTION_KEY`. Everything else is in Git. [TYPO3 recommends](https://docs.typo3.org/m/typo3/reference-coreapi/14.3/en-us/Administration/Production/Backups/Index.html):

- once a day, and before every deployment
- keep 7 daily, 4 weekly and 6 monthly ones, because an attack is often noticed late
- encrypted on another system that fetches them itself, never below `cms/public`
- restore one regularly in another place, otherwise nobody knows whether they work

## Back to the previous version

Deploy the previous commit the same way. `build/deploy.sh` adds and changes tables and columns but never removes any, so the older version still finds its own. What a newer version has changed in the content does not come back: for that, restore the backup of the database made before the deployment.

## Cron job

```
*/5 * * * * cd /path/to/project/cms && vendor/bin/typo3 scheduler:run
```

Before going live: adjust the addresses in `cms/config/sites/main/config.yaml`, set up the backups and restore one, set `TYPO3_WARNING_EMAIL`, and open the preview of a hidden page as an editor.
