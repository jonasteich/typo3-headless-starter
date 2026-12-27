---
name: forms
description: Recipe for everything that visitors of the website submit or only see when logged in. Read before building with EXT:form, felogin, login, customer area, “forgot password”, Extbase forms (POST), uploads, protected or private files, confirmation links and mails with links, and when looking for bugs such as “login only works with curl” or lost input.
---

# Forms, login and protected files

The path through Nuxt is finished, you build the TYPO3 side and the component:

- `server/middleware/cms-form.ts` accepts `POST /api/form/<address of the page>`: origin, format, 16 MB, files, cookies in both directions.
- Cookies from TYPO3 also reach the browser on the GET of the page. The request token of a login is only valid together with the cookie `typo3nonce_*`.
- `useCmsForm(props)` sends, replaces the content of the element with the answer, follows redirects and sets the focus to `ref="message"`.

## With EXT:form

The package `cms/packages/forms` is finished. Another form needs no PHP and no Vue: copy `contact.form.yaml` and its texts in both `.xlf`, or build it in the module "Forms".

- Formatted texts of a finisher (`message`) start with `<p>` in the YAML, as the editor in the backend writes them. TYPO3 stops translating a text as soon as the saved one differs, so visitors would read English after the first save. `editor-forms.spec.ts` checks the contact form only.
- A new field type: remove its line in `Configuration/Form/Website/config.yaml`, add it to `ExampleForms.php` and `FormField.vue`. Steps, uploads and a summary also need `WebsiteForm.php`.
- Every finisher answers with one line of JSON (`message`, `element` or `failure`), also if there are several. Editors may put the confirmation before the mail, and choose a content element for it.
- The snapshot of the testing framework encodes JSON columns twice, `FormsTest` repairs the forms from the database.

## Order, for everything else

1. Install the extension, look at the JSON for **three** cases and record it as a fixture with `assertMatchesFixture()` in a test of your package: empty, rejected by the server, successful. Replace tokens and random names first, they are new in every answer.
2. Write types from this JSON. Errors are usually lists per field, not one text. `npm run typecheck` compares them with the fixtures.
3. Component following the pattern below. Always take field names and encrypted fields from the JSON, never write them yourself.
4. Browser test: wrong input, then correct input, log out, back. **Never check with curl only**: curl against TYPO3 has the cookies that the browser may never get. Also, “wrong password” looks exactly like a broken login, only a successful one proves something.

## Pattern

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

## Component: what has gone wrong before

- **Typing before hydration gets lost.** Vue overwrites the fields. Hence `<fieldset :disabled="!ready">`.
- **Input disappears after an error message.** Vue resets `:value` on every render. Visible fields with `v-model`, only hidden ones with `:value`.
- **Several steps (EXT:form):** add new fields to `values` as soon as the next step arrives, and one `:key` per step. “Back” is a submit button of its own with `name`, `value` and `formnovalidate`; `useCmsForm` sends it along.
- **Error list** names field and message and jumps to the field. “This field is required.” three times in a row helps nobody. Show messages without a field as well.
- **`aria-disabled` instead of `disabled`** while sending, otherwise the button loses focus. `useCmsForm` catches double clicks.
- **Focus** goes to the message after every answer, including the success message. `document.activeElement` must never be `body`.
- No form works without JavaScript. Offer a sentence in `<noscript>`.

## TYPO3: what has gone wrong before

- **Redirects** are written by EXT:headless as JSON `{redirectUrl, statusCode: 303}` with status 200, with felogin also inside the content of the element. Your own headers are lost in the process. `useCmsForm` and `cms-files.ts` know both forms. If merely loading the page already redirects in the content, the component has to do it itself.
- **felogin delivers HTML instead of JSON:** the set `typo3/felogin` is loaded after `friendsoftypo3/headless` and overrides its templates. The order under `dependencies` does not change that, TYPO3 sorts independent sets by name. So after both sets, in `setup.typoscript`:

  ```typoscript
  plugin.tx_felogin_login.view {
    templateRootPaths.20 = EXT:headless/Resources/Private/FeLogin/Templates/
    partialRootPaths.20 = EXT:headless/Resources/Private/FeLogin/Partials/
  }
  ```

  The fields are then under `data.form.elements`, but without labels. Take texts from `useLabels()` or write your own templates.
- **felogin, no redirect after login:** `showLogoutFormAfterLogin` takes precedence over `redirectMode`.
- **“Forgot password”** shows the login form again afterwards. Confirm neutrally: “If there is an account, we have sent an email.”
- **`NotEmpty` of EXT:form accepts spaces.** Trim before the validation (`BeforeRenderableIsValidatedEvent`).
- **A failed finisher** still has the status `success` in EXT:headless, with an error text as HTML. Give it a template of its own that says so.
- **Uploads end up in public:** `saveToFileMount` with a folder that does not exist silently falls back to `fileadmin/user_upload`. Create a private storage in a `SetupStep`, delete the files after sending, and those of rejected attempts with the scheduled command `form:cleanup:uploads`.
- **A silent mail server:** PHP waits 60 seconds, `server/utils/cms.ts` 20. Visitors read that sending failed, and the mail leaves afterwards. Set `default_socket_timeout` to less than 20.
- **Confirmations repeat nothing visitors have typed.** Otherwise anybody can send spam to other people with your address as sender.
- **EXT:form without a selected form** took down the whole page. The selection is a required field.
- **EXT:form accepts any text** for a selection, a radio button or a checkbox, and it ends up in mails. Add a validator with the offered values to every such field.
- **The JSON of EXT:headless for EXT:form is the bare form definition:** errors without the order of the fields, skipped steps, no summary. Expect a decorator of your own, and plan for it.
- **Labels in the form editor** are plain keys that are looked up in the `translationFiles` of the prototype. `LLL:EXT:…` is shown literally.
- **All field types** that the form editor offers: render them or block them there.
- **Mails without a request** (queue, scheduler, command) link to the CMS. Build links with `frontendBase` and search every mail in the test for the address of the CMS.

## Accounts of visitors

- A new email address or password needs the current password. Somebody at an open computer could otherwise take over the account through “Forgot password”. Tell the old address about the change.
- A new address only counts after the click in the mail. The hash in the link contains the address, so a second request ends the first.
- Every query contains the visitor. What belongs to somebody else answers exactly like what does not exist.
- Whoever registers twice sees the same answer as the first time, otherwise anybody can find out who is registered.
- Limit wrong passwords per account, not only at the login.

## Protected files

- **The way in counts too.** The button “Select & upload files” puts files into `fileadmin/user_upload`, that is publicly. The field needs an upload folder in private storage, and files from public storages have to be rejected on save. A hint text does not protect.
- Test: upload through the button as an editor, then request the address without a login: 403, 404 or redirect, never 200.
- Delivery under its own address, such as `/portal/invoice-5.pdf`: extend the pattern in `server/middleware/cms-files.ts`. Redirect to the login, `no-store` and cookies are solved there.
- Check access per file, not only per page: someone else's file gives 404.

## Before “done”

In the browser: slow network and typing right away; a value rejected by the server that the browser allows (`a@example.`); double click; session gone while sending and when clicking every file; go back twice after logging out.
