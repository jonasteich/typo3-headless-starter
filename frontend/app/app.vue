<script setup lang="ts">
import type { RouteLocationNormalizedLoaded } from 'vue-router'

const nuxtApp = useNuxtApp()

/** Parameters of plugins, such as the page of a list, change the page. Those of the website do not. */
function getPageKey({ path, query }: RouteLocationNormalizedLoaded): string {
  return path + JSON.stringify(Object.entries(query).filter(([name]) => name.startsWith('tx_')))
}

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
      <NuxtPage :page-key="getPageKey" />
    </NuxtLayout>
  </div>
</template>
