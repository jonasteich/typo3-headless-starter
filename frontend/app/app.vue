<script setup lang="ts">
const nuxtApp = useNuxtApp()

// A new page starts at its heading, for the keyboard and for screen readers.
if (import.meta.client) {
  let first = true
  nuxtApp.hook('page:finish', () => {
    if (!first && !useRoute().hash) document.querySelector<HTMLElement>('h1')?.focus({ preventScroll: true })
    first = false
  })
}
</script>

<template>
  <div>
    <NuxtRouteAnnouncer />
    <NuxtLoadingIndicator color="var(--accent)" />
    <NuxtLayout>
      <NuxtPage />
    </NuxtLayout>
  </div>
</template>
