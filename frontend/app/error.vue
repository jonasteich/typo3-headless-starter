<script setup lang="ts">
import type { NuxtError } from '#app'

const { error } = defineProps<{ error: NuxtError }>()
const labels = useLabels()
const { getPathWithLocale } = useT3i18n()
const notFound = computed(() => error.statusCode === 404)
const title = computed(() => notFound.value ? labels.value.notFound : labels.value.error)

useHead({ title, meta: [{ name: 'robots', content: 'noindex' }] })
</script>

<template>
  <NuxtLayout>
    <h1 tabindex="-1">{{ title }}</h1>
    <p>{{ notFound ? labels.notFoundText : labels.errorText }}</p>
    <p><NuxtLink :to="getPathWithLocale() || '/'">{{ labels.home }}</NuxtLink></p>
  </NuxtLayout>
</template>
