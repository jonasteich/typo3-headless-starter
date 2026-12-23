---
paths:
  - "cms/config/**"
  - "cms/build/**"
  - ".ddev/**"
  - "frontend/nuxt.config.ts"
---

- Keine Geheimnisse in Dateien unter Git. Jede neue Variable steht auch in `docs/deployment.md`.
- Lockerungen (Debug, `trustedHostsPattern`) stehen nur im Zweig für den Development-Kontext.
- Sprachen stehen an zwei Stellen: `cms/config/sites/main/config.yaml` und `frontend/nuxt.config.ts`. Dazu kommen `useLabels.ts` und die Sitemap in `robots.txt.get.ts`.
- Prüfe Änderungen an Setup oder Konfiguration mit einem frischen Klon und leerer Datenbank, im Development- und im Production-Kontext. Öffne dabei auch das Backend und die Vorschau einer versteckten Seite.
- Eine zweite Website braucht einen eigenen Host für das CMS, kein Pfad in `base`: EXT:headless lässt den Pfad in allen Links stehen. Dazu `server_name` in `.ddev/nginx_full/website.conf`, `additional_hostnames` und `TYPO3_TRUSTED_HOSTS`. Der Nuxt-Server kennt bisher nur ein CMS.
- Adressen in `.ddev/config.yaml` aus `${DDEV_SITENAME}` und `${DDEV_TLD}` bilden, nie fest eintragen.
