# Content Blocks and TypoScript

- TypoScript and PHP use the column name with its prefix (`starter_teaser_field`), the backend preview in Fluid uses the name from the YAML (`{data.field}`). With `useExistingField` both are the same.
- A single image needs `relationship: oneToOne`. With `maxitems: 1` a list still arrives.
- In Fluid an empty link field is an object and therefore true. Check `{data.link.url}`.
- In TypoScript, output only what the component needs. `parseFunc` needs `if.isTrue.field`, otherwise there is a deprecation for empty text.
- Output numbers and boolean values with `INT`, `FLOAT` and `BOOL`. `TEXT` turns them into strings, and `"0"` is true in JavaScript.
- After every change to the YAML: `ddev exec composer check:blocks`, then `ddev exec build/deploy.sh`.
- The backend evaluates TypoScript conditions too, without language and request. A method call such as `siteLanguage("locale").getLanguageCode()` breaks the page module. `tree` is an object: `tree.rootLineIds`, not `traverse(tree, …)`.
- Add to lists such as `config.cache.all` with `:= addToList(…)`. With `=`, the last package silently wins.
- Settings of a site (`config/sites/main/settings.yaml`): new keys at the first level. A block added at the end of the file with the wrong indentation silently belongs to the key above it.
- Text with a comma or a colon in YAML in one line (`{ header: … }`) needs quotes.
- If an element is missing on the website, the reason is in `cms/var/log`.
- Fields that `PageTsConfig/content-types.tsconfig` disables (such as `date`) are also missing in your own elements with `useExistingField`. Delete the line there in that case.
- Editors only see your own records (`RecordTypes`, `Configuration/TCA`) after an entry in the package's `Configuration/Editors.yaml`: `tables`, or `restrictedTables` for personal data or another role.

## Page types

- The form only shows `media` and `categories` if both are in the YAML. Example data fills them without it, editors cannot: `- { identifier: media, useExistingField: true }`.
- Does the type belong in the menu? If not (articles): `TCAdefaults.pages.nav_hide.types.1700000001 = 1` in `PageTsConfig/`, not only in the example data.
- EXT:headless already outputs `media`. Your own fields and topics need TypoScript:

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
