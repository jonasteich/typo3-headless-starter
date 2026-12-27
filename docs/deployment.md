# Operations

## What the servers need

- TYPO3: PHP 8.4 with the extensions `composer check-platform-reqs` names, ImageMagick or GraphicsMagick, MariaDB 10.11 (the version CI tests) or another database TYPO3 14 supports. The web server delivers `cms/public` only, never `cms`. Apache uses `public/.htaccess`, for nginx start with the [example of TYPO3](https://docs.typo3.org/m/typo3/reference-coreapi/14.3/en-us/Security/GuidelinesAdministrators/RestrictAccessToFiles.html): it denies more files than the one of DDEV in `.ddev/nginx_full` and protects uploaded SVG files.
- Website: Node.js 24 as a service, behind a proxy with TLS.
- File permissions as [TYPO3 recommends](https://docs.typo3.org/permalink/t3coreapi:file-permissions-composer@14.3): the web server only writes to `cms/public/fileadmin`, `cms/public/typo3temp` and `cms/var`. Everything else is read-only for it, including `cms/config`. That takes two users: one deploys and owns the files, the web server runs as another. Both write to the three folders: Deployer gives them the permissions with `setfacl`, without it use a common group.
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
| `TYPO3_MAIL_FROM_ADDRESS`, `TYPO3_MAIL_FROM_NAME` | Sender, also of the forms. The mail server has to be allowed to send for this address. |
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

## Deployment over SSH

[Deployer](https://deployer.org) with its TYPO3 recipe, which the [TYPO3 documentation](https://docs.typo3.org/m/typo3/reference-coreapi/14.3/en-us/Administration/Deployment/Tools/Deployer/Index.html) names. The servers are at the top of `cms/deploy.php`. Every version gets a folder of its own in `releases` with TYPO3 and the finished website, and the symlink `current` switches both at once. If a step fails, the old version stays online. If the website does not answer after the switch, the old one comes back.

```bash
ddev auth ssh                                       # makes your SSH key known to DDEV
ddev exec vendor/bin/dep deploy staging             # the last commit, never uncommitted changes
ddev exec vendor/bin/dep rollback staging           # back to the version before
```

### Preparing a server

Once for staging and once for production, here with `staging`. Both can be on the same computer, with different ports for the website (`website_url` in `cms/deploy.php`).

1. Install what is listed at the top, and `rsync`, `acl`, `unzip`, `curl` and Composer.
2. Create an empty database, the user `deploy` with your SSH key, and the folder: `install -d -o deploy /var/www/staging/shared`.
3. Write the variables of TYPO3 to `/var/www/staging/shared/.env` and those of the website to `/var/www/staging/shared/website.env`, one `NAME=value` per line, values with special characters in single quotes. TYPO3 reads its file itself, in the web server, on the console and in cron jobs. Only the web server may read them as well: `chown deploy:www-data`, `chmod 640`.
4. Website as a service, `/etc/systemd/system/website-staging.service`, then `systemctl enable website-staging`. It only starts with the first deployment:

   ```ini
   [Unit]
   After=network.target

   [Service]
   User=www-data
   EnvironmentFile=/var/www/staging/shared/website.env
   ExecStart=/usr/bin/node /var/www/staging/current/website/server/index.mjs
   Restart=always

   [Install]
   WantedBy=multi-user.target
   ```

5. Allow `deploy` to restart it, and nothing else, with `visudo -f /etc/sudoers.d/deploy`:

   ```
   deploy ALL=(root) NOPASSWD: /usr/bin/systemctl restart website-staging
   ```

6. Web server for TYPO3 with the document root `/var/www/staging/current/public`. In nginx, PHP has to get the real path instead of the symlink, otherwise it keeps running the old version:

   ```nginx
   fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
   fastcgi_param DOCUMENT_ROOT $realpath_root;
   ```

7. Deploy for the first time from your computer. Deployer asks for the password of the administrator account and creates homepage, the group `Editor` and the account, no example content. `ADMIN_USERNAME` and `ADMIN_EMAIL` in `.env` set its name and address.

If the first deployment stops while it sets up TYPO3, empty the database before the next attempt.

[TYPO3 recommends](https://docs.typo3.org/m/typo3/reference-coreapi/14.3/en-us/Administration/PermissionsManagement/GeneralRecommendations/Index.html) an account for every person, with their name instead of `admin` or `editor`, permissions only through groups, an expiry date for temporary accounts, and a second factor (multi-factor authentication), which users set up in their profile.

### Automatically with GitHub

`.github/workflows/deploy.yaml` deploys every commit on `main` to staging once CI has passed. Production is started by hand under Actions > Deployment, also to go back to the version before. It only takes commits that CI has passed.

1. Settings > Environments: create `staging` and `production`. For production add “Required reviewers”, if your GitHub plan has them.
2. In both, the secrets `SSH_PRIVATE_KEY` (a key of its own without a password, its public part in `~deploy/.ssh/authorized_keys`) and `SSH_KNOWN_HOSTS` (output of `ssh-keyscan <server>`, compared with the fingerprint your host names).
3. Do the first deployment to each server from your computer.
4. Settings > Secrets and variables > Actions > Variables: `DEPLOYMENT` = `true`. Nothing is deployed before that.

### Without Deployer

TYPO3 first, then the website. If a change removes a field from the JSON, the website that no longer needs it goes online first. Only `.output` has to go to the server, it contains all dependencies.

```bash
cd cms && composer install --no-dev
ADMIN_PASSWORD='…' build/setup.sh           # only the first time, with an empty database
build/deploy.sh                             # every further time
cd ../frontend && npm ci && npm run build   # then restart the service
```

### What the scripts report

They print `TODO` at the end if permissions have to be decided. Editors only see new tables once `Configuration/Editors.yaml` of their package names them under `tables`. Personal data belongs under `restrictedTables`.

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

`dep rollback staging`, or deploy the previous commit. Versions whose deployment failed are skipped. `build/deploy.sh` adds and changes tables and columns but never removes any, so the older version still finds its own. What a newer version has changed in the content does not come back: for that, restore the backup of the database made before the deployment.

## Cron job

```
*/5 * * * * cd /var/www/staging/current && vendor/bin/typo3 scheduler:run
```

Before going live: adjust the addresses in `cms/config/sites/main/config.yaml`, set up the backups and restore one, set `TYPO3_WARNING_EMAIL`, open the preview of a hidden page as an editor, and send the contact form once: its recipient is set in the content element, without one nothing can be sent.
