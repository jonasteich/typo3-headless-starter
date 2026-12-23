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
- Fehlt ein Element auf der Website, steht der Grund in `cms/var/log`.
- Felder, die `PageTsConfig/content-types.tsconfig` abschaltet (etwa `date`), fehlen auch in eigenen Elementen mit `useExistingField`. Dann die Zeile dort löschen.
- Eigene Datensätze (`RecordTypes`, `Configuration/TCA`) sieht die Redaktion erst nach einem Eintrag in `Configuration/Editors.yaml` des Pakets: `tables`, oder `restrictedTables` bei Personendaten oder einer anderen Rolle.

## Seitentypen

- Das Formular zeigt `media` und `categories` nur, wenn beide in der YAML stehen. Beispieldaten füllen sie auch ohne, die Redaktion kann es nicht: `- { identifier: media, useExistingField: true }`.
- Gehört der Typ ins Menü? Wenn nicht (Artikel): `TCAdefaults.pages.nav_hide.types.1700000001 = 1` in `PageTsConfig/`, nicht nur in den Beispieldaten.
- `media` gibt EXT:headless schon aus. Eigene Felder und Themen brauchen TypoScript:

```typoscript
[traverse(page, "doktype") == 1700000001]
page.10.fields {
  teaser = TEXT
  teaser.field = starter_article_teaser_text
  categories = TEXT
  categories.dataProcessing {
    10 = headless-categories
    10 {
      relation.fieldName = categories
      as = categories
      # Only if the categories are in a folder: pidInList = <uid>
    }
  }
}
[global]
```
