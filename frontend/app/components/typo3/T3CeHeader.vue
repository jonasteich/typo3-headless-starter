<script setup lang="ts">
import type { Link } from '~/types/typo3'

/** Heading of the elements of the Core. The page title is the only h1, so "default" is h2. */
defineOptions({ inheritAttrs: false })
const { headerLayout = 0 } = defineProps<{
  header?: string
  subheader?: string
  headerLayout?: number
  headerPosition?: string
  headerLink?: Link | ''
}>()
const HIDDEN = 100
const level = computed(() => Math.min(Math.max(headerLayout, 2), 6))
</script>

<template>
  <div v-if="header && headerLayout !== HIDDEN" :style="headerPosition ? { textAlign: headerPosition as 'center' } : undefined">
    <component :is="`h${level}`">
      <T3Link v-if="headerLink" :link="headerLink">{{ header }}</T3Link>
      <template v-else>{{ header }}</template>
    </component>
    <p v-if="subheader" class="subheader">{{ subheader }}</p>
  </div>
</template>
