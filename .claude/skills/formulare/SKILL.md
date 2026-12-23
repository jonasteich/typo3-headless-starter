---
name: formulare
description: Rezept für alles, was Besucher der Website absenden oder nur angemeldet sehen. Vor dem Bau lesen bei EXT:form, felogin, Login, Kundenbereich, „Passwort vergessen“, Extbase-Formularen (POST), Uploads, geschützten oder privaten Dateien, Bestätigungslinks und Mails mit Links, und bei der Suche nach Fehlern wie „Login geht nur mit curl“ oder verlorenen Eingaben.
---

# Formulare, Login und geschützte Dateien

Der Weg durch Nuxt ist fertig, TYPO3-Seite und Komponente baust du:

- `server/middleware/cms-form.ts` nimmt `POST /api/form/<Adresse der Seite>` an: Herkunft, Format, 16 MB, Dateien, Cookies in beide Richtungen.
- Cookies von TYPO3 kommen auch beim GET der Seite beim Browser an. Das Request-Token eines Logins gilt nur zusammen mit dem Cookie `typo3nonce_*`.
- `useCmsForm(props)` sendet, ersetzt den Inhalt des Elements durch die Antwort, folgt Umleitungen und setzt den Fokus auf `ref="message"`.

## Reihenfolge

1. Extension installieren, JSON für **drei** Fälle ansehen und als Fixture im `ContractTest` festhalten: leer, vom Server abgelehnt, erfolgreich.
2. Typen aus diesem JSON schreiben. Fehler sind meist Listen je Feld, nicht ein Text. `npm run typecheck` vergleicht sie mit den Fixtures.
3. Komponente nach dem Muster unten. Feldnamen und verschlüsselte Felder immer aus dem JSON nehmen, nie selbst schreiben.
4. Browsertest: falsche Eingabe, dann richtige Eingabe, Abmelden, Zurück. **Nie nur mit curl prüfen**: curl gegen TYPO3 hat die Cookies, die der Browser vielleicht nie bekommt. „Falsches Passwort“ sieht außerdem genauso aus wie ein kaputter Login, erst der erfolgreiche beweist etwas.

## Muster

```vue
<script setup lang="ts">
interface Field { name: string, label: string, type: string, value?: string, autocomplete?: string }
const props = defineProps<{
  header: string
  form: { action: string, submit: string, fields: Field[], errors: { name: string, text: string }[] }
}>()
const { content, failure, ready, send, sending } = useCmsForm(props)
const current = computed(() => content.value.form)
// v-model and not :value, which would empty the fields with the next error message.
const values = reactive(Object.fromEntries(props.form.fields.map(({ name, value }) => [name, value ?? ''])))
const errors = computed(() => current.value.fields.flatMap(({ name, label }) =>
  current.value.errors.filter(error => error.name === name).map(({ text }) => ({ name, label, text }))))
const id = useId()
</script>

<template>
  <section>
    <h2>{{ header }}</h2>
    <form novalidate @submit.prevent="send(current.action, $event)">
      <div v-if="failure || errors.length" ref="message" tabindex="-1" role="alert">
        <p v-if="failure">{{ failure }}</p>
        <ul v-else>
          <li v-for="{ name, label, text } in errors" :key="name"><a :href="`#${id}-${name}`">{{ label }}: {{ text }}</a></li>
        </ul>
      </div>
      <!-- Locked until JavaScript runs: text typed before that would be lost. -->
      <fieldset :disabled="!ready">
        <template v-for="{ name, label, type, value, autocomplete } in current.fields" :key="name">
          <!-- Tokens are new in every answer. -->
          <input v-if="type === 'hidden'" type="hidden" :name="name" :value="value">
          <p v-else>
            <label :for="`${id}-${name}`">{{ label }}</label>
            <input
              :id="`${id}-${name}`"
              v-model="values[name]"
              :type="type"
              :name="name"
              :autocomplete="autocomplete"
              :aria-invalid="errors.some(error => error.name === name) || undefined"
              :aria-describedby="errors.some(error => error.name === name) ? `${id}-${name}-error` : undefined"
            >
            <span v-for="error in errors.filter(error => error.name === name)" :id="`${id}-${name}-error`" :key="error.text">{{ error.text }}</span>
          </p>
        </template>
        <button type="submit" :aria-disabled="sending">{{ current.submit }}</button>
      </fieldset>
    </form>
  </section>
</template>
```

## Komponente: was schon schiefging

- **Tippen vor der Hydration geht verloren.** Vue überschreibt die Felder. Deshalb `<fieldset :disabled="!ready">`.
- **Eingaben verschwinden nach einer Fehlermeldung.** `:value` setzt Vue bei jedem Rendern zurück. Sichtbare Felder mit `v-model`, nur versteckte mit `:value`.
- **Mehrere Schritte (EXT:form):** neue Felder in `values` aufnehmen, sobald der nächste Schritt kommt, und je Schritt ein `:key`. „Zurück“ ist ein eigener Absenden-Knopf mit `name`, `value` und `formnovalidate`; `useCmsForm` schickt ihn mit.
- **Fehlerliste** nennt Feldname und Meldung und springt zum Feld. „Das ist ein Pflichtfeld.“ dreimal untereinander hilft niemandem. Auch Meldungen ohne Feld anzeigen.
- **`aria-disabled` statt `disabled`** beim Senden, sonst verliert der Knopf den Fokus. Doppelte Klicks fängt `useCmsForm` ab.
- **Fokus** nach jeder Antwort auf die Meldung, auch auf die Erfolgsmeldung. `document.activeElement` darf nie `body` sein.
- Ohne JavaScript geht kein Formular. Einen Satz in `<noscript>` anbieten.

## TYPO3: was schon schiefging

- **Umleitungen** schreibt EXT:headless als JSON `{redirectUrl, statusCode: 303}` mit Status 200, bei felogin auch im Inhalt des Elements. Eigene Header gehen dabei verloren. `useCmsForm` und `cms-files.ts` kennen beide Formen. Leitet schon das Laden der Seite im Inhalt um, muss die Komponente es selbst tun.
- **felogin liefert HTML statt JSON:** Das Set `typo3/felogin` wird nach `friendsoftypo3/headless` geladen und überschreibt dessen Vorlagen. Die Reihenfolge unter `dependencies` ändert daran nichts, TYPO3 sortiert unabhängige Sets nach Namen. Deshalb nach beiden Sets im `setup.typoscript`:

  ```typoscript
  plugin.tx_felogin_login.view {
    templateRootPaths.20 = EXT:headless/Resources/Private/FeLogin/Templates/
    partialRootPaths.20 = EXT:headless/Resources/Private/FeLogin/Partials/
  }
  ```

  Die Felder stehen dann unter `data.form.elements`, aber ohne Beschriftung. Texte aus `useLabels()` nehmen oder eigene Vorlagen schreiben.
- **felogin, keine Weiterleitung nach dem Login:** `showLogoutFormAfterLogin` hat Vorrang vor `redirectMode`.
- **„Passwort vergessen“** zeigt danach wieder das Login-Formular. Neutral bestätigen: „Falls es ein Konto gibt, haben wir eine E-Mail geschickt.“
- **EXT:form ohne gewähltes Formular** legte die ganze Seite lahm. Die Auswahl ist ein Pflichtfeld.
- **Alle Feldtypen**, die der Formular-Editor anbietet, darstellen oder dort sperren.
- **Mails ohne Anfrage** (Warteschlange, Scheduler, Kommando) verlinken auf das CMS. Links mit `frontendBase` bauen und jede Mail im Test nach der Adresse des CMS durchsuchen.

## Geschützte Dateien

- **Auch der Weg hinein zählt.** Der Knopf „Dateien auswählen und hochladen“ legt Dateien in `fileadmin/user_upload` ab, also öffentlich. Das Feld braucht einen Upload-Ordner im privaten Speicher, und Dateien aus öffentlichen Speichern müssen beim Speichern abgelehnt werden. Ein Hinweistext schützt nicht.
- Test: als Redaktion über den Knopf hochladen, dann die Adresse ohne Anmeldung abrufen: 403, 404 oder Umleitung, nie 200.
- Auslieferung unter einer eigenen Adresse, etwa `/portal/rechnung-5.pdf`: das Muster in `server/middleware/cms-files.ts` ergänzen. Umleitung zum Login, `no-store` und Cookies sind dort gelöst.
- Zugriff je Datei prüfen, nicht nur je Seite: fremde Datei ergibt 404.

## Vor „fertig“

Im Browser: langsames Netz und sofort tippen; vom Server abgelehnter Wert, den der Browser erlaubt (`a@example.`); Doppelklick; Sitzung weg beim Senden und beim Klick auf jede Datei; nach dem Abmelden zweimal zurück.
