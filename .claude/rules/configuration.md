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
