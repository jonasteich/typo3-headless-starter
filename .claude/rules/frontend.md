---
paths:
  - "frontend/**"
---

- Komponenten für TYPO3 liegen in `app/components/typo3` und heißen nach dem Typ: `starter_teaser` wird `T3CeStarterTeaser`, ein Backend-Layout `default` wird `T3BlDefault`. Eine gleichnamige Datei ersetzt die des Moduls `@t3headless/nuxt-typo3`.
- Deklariere jedes Feld aus dem JSON als Prop. Was fehlt, landet als Attribut im HTML.
- Nur `server/utils/cms.ts` spricht mit TYPO3. Browser und Server-Rendering nutzen `/api/typo3`. Keine Adresse von TYPO3 in `runtimeConfig.public`.
- In Layouts und Komponenten der Seite `useCurrentPage()` nehmen. Der Zustand des Moduls enthält schon die nächste Seite, während die alte noch zu sehen ist.
- Alles, was Besucher absenden: Skill `formulare`.
- Leere Felder kommen als `""` oder `null` an und erzeugen kein Markup.
- Links immer mit `T3Link`, Rich Text immer mit `T3HtmlParser`. Beide unterscheiden Seiten von Dateien.
- Texte der Oberfläche stehen in `app/composables/useLabels.ts`, in jeder Sprache, auch `aria-label`.
- `tests/fixtures` nie von Hand ändern. Die Dateien schreibt der PHP-Test: `ddev exec 'UPDATE_FIXTURES=1 composer test'`.
- Die Website läuft in DDEV als Build. Nach einer Änderung `ddev build-frontend`, erst dann im Browser prüfen.
