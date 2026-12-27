<script setup lang="ts">
import type { FormField } from '~/types/typo3'

/** One field of a form, or a group of them. Every type the form editor of TYPO3 offers is tested here. */
const { field, idPrefix, errors } = defineProps<{ field: FormField, idPrefix: string, errors: { name: string, text: string }[] }>()
/** By the name of the field. Stays the same when TYPO3 rejects the form. */
const values = defineModel<Record<string, string | string[]>>({ required: true })

const INPUTS: Record<string, string> = { Text: 'text', Email: 'email', Telephone: 'tel', Url: 'url', Number: 'number', Date: 'date' }

const labels = useLabels()
const id = computed(() => `${idPrefix}-${field.name}`)
const error = computed(() => errors.find(({ name }) => name === field.name)?.text)
const single = computed({ get: () => values.value[field.name] as string, set: value => values.value[field.name] = value })
const several = computed({ get: () => values.value[field.name] as string[], set: value => values.value[field.name] = value })
const isGroup = computed(() => ['RadioButton', 'MultiCheckbox'].includes(field.type))
const described = computed(() => ({
  // Not allowed on a group. Its message is in the description.
  'aria-invalid': error.value && !isGroup.value ? true : undefined,
  'aria-describedby': [error.value && `${id.value}-error`, field.description && `${id.value}-description`].filter(Boolean).join(' ') || undefined,
}))
</script>

<template>
  <div v-if="field.type === 'StaticText'">
    <p v-if="field.label" class="form__heading">{{ field.label }}</p>
    <T3HtmlParser v-if="field.html" :content="field.html" />
  </div>
  <fieldset v-else-if="field.type === 'Fieldset'" class="form__group">
    <legend v-if="field.label">{{ field.label }}</legend>
    <FormField v-for="(child, index) in field.fields" :key="index" v-model="values" :field="child" :id-prefix="idPrefix" :errors="errors" />
  </fieldset>

  <component :is="isGroup ? 'fieldset' : 'div'" v-else class="form__field" v-bind="isGroup ? described : {}">
    <label v-if="field.type === 'Checkbox'" class="form__choice">
      <!-- One value in a list: Vue sends nothing if it is not ticked. -->
      <input :id="id" v-model="several" type="checkbox" :value="field.options[0]!.value" :name="field.name" :required="field.required" v-bind="described">
      <!-- eslint-disable-next-line vue/no-v-html -->
      <span v-if="field.html" v-html="field.html" />
      <span v-else>{{ field.label }}</span>
    </label>
    <component :is="isGroup ? 'legend' : 'label'" v-else :for="isGroup ? undefined : id">
      {{ field.label }} <span v-if="!field.required" class="form__optional">({{ labels.optional }})</span>
    </component>
    <p v-if="field.description" :id="`${id}-description`" class="form__description">{{ field.description }}</p>

    <template v-if="isGroup">
      <!-- The error list links to the first choice. -->
      <label v-for="(option, index) in field.options" :key="option.value" class="form__choice">
        <input v-if="field.type === 'RadioButton'" :id="index ? undefined : id" v-model="single" type="radio" :name="field.name" :value="option.value">
        <input v-else :id="index ? undefined : id" v-model="several" type="checkbox" :name="`${field.name}[]`" :value="option.value">
        <span>{{ option.label }}</span>
      </label>
    </template>
    <textarea v-else-if="field.type === 'Textarea'" :id="id" v-model="single" rows="6" :name="field.name" :required="field.required" v-bind="{ ...field.attributes, ...described }" />
    <select v-else-if="field.type === 'SingleSelect'" :id="id" v-model="single" :name="field.name" :required="field.required" v-bind="described">
      <option v-for="option in field.options" :key="option.value" :value="option.value">{{ option.label }}</option>
    </select>
    <select v-else-if="field.type === 'MultiSelect'" :id="id" v-model="several" multiple :name="`${field.name}[]`" :required="field.required" v-bind="described">
      <option v-for="option in field.options" :key="option.value" :value="option.value">{{ option.label }}</option>
    </select>
    <input v-else-if="INPUTS[field.type]" :id="id" v-model="single" :type="INPUTS[field.type]" :name="field.name" :required="field.required" v-bind="{ ...field.attributes, ...described }">

    <p v-if="error" :id="`${id}-error`" class="form__error">{{ error }}</p>
  </component>
</template>
