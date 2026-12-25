# Configuration (`cms/config`, `cms/build`, `.ddev`, `nuxt.config.ts`)

- No secrets in files under Git. Every new variable is also listed in `docs/deployment.md`.
- Relaxations (debug, `trustedHostsPattern`) belong only in the branch for the Development context.
- Languages are defined in two places: `cms/config/sites/main/config.yaml` and `frontend/nuxt.config.ts`. In addition there are `useLabels.ts` and the sitemap in `robots.txt.get.ts`.
- Check changes to setup or configuration with a fresh clone and an empty database, in the Development and in the Production context. Also open the backend and the preview of a hidden page.
- A second website needs its own host for the CMS, no path in `base`: EXT:headless leaves the path in all links. Add `server_name` in `.ddev/nginx_full/website.conf`, `additional_hostnames` and `TYPO3_TRUSTED_HOSTS`. So far the Nuxt server only knows one CMS. The group `Editor` only gets the page tree of page 1: add the new root page to `db_mountpoints` in `EditorAccess.php`.
- Build addresses in `.ddev/config.yaml` from `${DDEV_SITENAME}` and `${DDEV_TLD}`, never hard-code them.
