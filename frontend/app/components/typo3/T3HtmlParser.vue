<script setup lang="ts">
/** HTML from the rich text editor. TYPO3 has sanitized it. */
defineProps<{ content: string }>()

/** Links to pages use the router, everything else is left to the browser. */
function onClick(event: MouseEvent) {
  const link = (event.target as HTMLElement).closest('a')
  const href = link?.getAttribute('href')
  const modified = event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey
  if (!link || !href || modified || (link.target && link.target !== '_self') || !isPagePath(href)) return
  event.preventDefault()
  navigateTo(href)
}
</script>

<template>
  <!-- eslint-disable-next-line vue/no-v-html -->
  <div @click="onClick" v-html="content" />
</template>
