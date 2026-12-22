<script setup lang="ts">
import type { T3File } from '@t3headless/nuxt-typo3'

defineOptions({ inheritAttrs: false })
defineProps<{
  media: T3File[]
  target?: string
  displayDescription?: string
  displayFileSizeInformation?: string
}>()
</script>

<template>
  <div>
    <T3CeHeader v-bind="$attrs" />
    <ul>
      <li v-for="(file, index) in media" :key="index">
        <T3Link :link="{ href: file.publicUrl, target }">{{ file.properties.title || file.properties.filename }}</T3Link>
        <template v-if="displayFileSizeInformation === '1'"> ({{ file.properties.size }})</template>
        <p v-if="displayDescription === '1' && file.properties.description">{{ file.properties.description }}</p>
      </li>
    </ul>
  </div>
</template>
