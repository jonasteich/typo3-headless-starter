<script setup lang="ts">
import type { Element, FormField, Link } from '~/types/typo3'

/** Forms of EXT:form. The JSON comes from WebsiteForm.php in the package "forms". */
const props = defineProps<{
  header: string
  headerLayout: number
  headerPosition: string
  headerLink: Link | ''
  subheader: string
  link: Link
  /** Empty if editors have not chosen a form. */
  form: '' | {
    id: string
    submit: string
    fields: FormField[]
    hidden: { name: string, value: string }[]
    honeypot: string
    errors: { name: string, text: string }[]
    failure: string
    message: string
    /** What editors have chosen instead of a message */
    element: Element | null
  }
}>()

const labels = useLabels()
const id = useId()
const { content, failure, ready, send, sending } = useCmsForm(props)
const current = computed(() => content.value.form || undefined)

const SEVERAL = ['Checkbox', 'MultiCheckbox', 'MultiSelect']
const flatten = (fields: FormField[]): FormField[] => fields.flatMap(field => [field, ...flatten(field.fields)])
const fields = computed(() => flatten(current.value?.fields ?? []))
// The answers of TYPO3 do not contain what somebody has typed, and must not empty the fields.
const values = ref(Object.fromEntries(fields.value.filter(({ name }) => name).map(({ name, type, value, options }) =>
  // Without a default the browser shows the first option, so it has to be the value as well.
  [name, SEVERAL.includes(type) ? value : value[0] ?? (type === 'SingleSelect' ? options[0]?.value ?? '' : '')])))

const errors = computed(() => (current.value?.errors ?? []).map(error => ({ ...error, label: fields.value.find(({ name }) => name === error.name)?.label })))
const problem = computed(() => failure.value || current.value?.failure)
</script>

<template>
  <section>
    <T3CeHeader v-bind="{ header, headerLayout, headerPosition, headerLink, subheader }" />
    <div v-if="current?.message || current?.element" ref="message" class="form__message" tabindex="-1" role="status">
      <T3HtmlParser v-if="current.message" :content="current.message" />
      <T3Renderer v-if="current.element" :content="[current.element]" />
    </div>
    <form v-else-if="current" class="form" novalidate @submit.prevent="send(link.href, $event)">
      <div v-if="problem || errors.length" ref="message" class="form__message form__message--error" tabindex="-1" role="alert">
        <p v-if="problem">{{ problem }}</p>
        <ul v-else>
          <li v-for="{ name, label, text } in errors" :key="name">
            <a v-if="name" :href="`#${id}-${name}`">{{ label }}: {{ text }}</a>
            <template v-else>{{ text }}</template>
          </li>
        </ul>
      </div>
      <!-- Vue would overwrite what somebody types before it is ready. -->
      <fieldset class="form__fields" :disabled="!ready">
        <FormField v-for="(field, index) in current.fields" :key="index" v-model="values" :field="field" :id-prefix="id" :errors="errors" />
        <input v-for="{ name, value } in current.hidden" :key="name" type="hidden" :name="name" :value="value">
        <div v-if="current.honeypot" class="form__trap" aria-hidden="true">
          <input type="text" :name="current.honeypot" tabindex="-1" autocomplete="off">
        </div>
        <button type="submit" :aria-disabled="sending">{{ current.submit }}</button>
      </fieldset>
      <noscript>{{ labels.formNeedsJavaScript }}</noscript>
    </form>
  </section>
</template>
