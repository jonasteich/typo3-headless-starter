<script setup lang="ts">
import type { MediaFile } from '~/types/typo3'

defineOptions({ inheritAttrs: false })
defineProps<{
  media: MediaFile[]
  target?: string
  displayDescription?: string
  displayFileSizeInformation?: string
}>()
</script>

<template>
  <div>
    <T3CeHeader v-bind="$attrs" />
    <ul class="files">
      <li v-for="(file, index) in media" :key="index">
        <T3Link :link="{ href: file.publicUrl, target }">{{ file.properties.title || file.properties.filename }}</T3Link>
        <span class="files__info">{{ file.properties.extension.toUpperCase() }}<template v-if="displayFileSizeInformation === '1'">, {{ file.properties.size }}</template></span>
        <p v-if="displayDescription === '1' && file.properties.description">{{ file.properties.description }}</p>
      </li>
    </ul>
  </div>
</template>
