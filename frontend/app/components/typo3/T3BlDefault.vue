<script setup lang="ts">
import type { Element, Page } from '~/types/typo3'

/** Backend layout "default". Another one gets its own component: T3Bl and its name. */
defineProps<{ content: Record<string, Element[]> }>()
const { pageData } = useT3Api()
</script>

<template>
  <div>
    <h1 tabindex="-1">{{ (pageData as Page | null)?.title }}</h1>
    <T3Renderer :content="content.colPos0" />
  </div>
</template>
