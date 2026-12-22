---
paths:
  - "cms/packages/*/ContentBlocks/**"
  - "cms/packages/*/Configuration/Sets/**/*.typoscript"
---

- TypoScript und PHP nehmen den Spaltennamen mit Präfix (`starter_teaser_feld`), die Backend-Vorschau in Fluid den Namen aus der YAML (`{data.feld}`). Bei `useExistingField` sind beide gleich.
- Ein einzelnes Bild braucht `relationship: oneToOne`. Mit `maxitems: 1` kommt trotzdem eine Liste an.
- Ein leeres Link-Feld ist in Fluid ein Objekt und damit wahr. Prüfe `{data.link.url}`.
- Gib in TypoScript nur aus, was die Komponente braucht. `parseFunc` braucht `if.isTrue.field`, sonst gibt es bei leerem Text eine Deprecation.
- Zahlen und Wahrheitswerte mit `INT`, `FLOAT` und `BOOL` ausgeben. `TEXT` macht daraus Zeichenketten, und `"0"` ist in JavaScript wahr.
- Nach jeder Änderung an der YAML: `ddev exec composer check:blocks`, dann `ddev exec build/deploy.sh`.
