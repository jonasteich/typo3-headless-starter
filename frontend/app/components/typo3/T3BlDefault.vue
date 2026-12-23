<script setup lang="ts">
import type { Element } from '~/types/typo3'

/** Backend layout "default". Another one gets its own component: T3Bl and its name. */
defineProps<{ content: Record<string, Element[]> }>()
const page = useCurrentPage()
</script>

<template>
  <div>
    <h1 tabindex="-1">{{ page.title }}</h1>
    <T3Renderer :content="content.colPos0" />
  </div>
</template>
