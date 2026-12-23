<script setup lang="ts">
import type { MediaFile } from '~/types/typo3'

/** Unlike the one of the module: decorative images get an empty alt, and images load when they are needed. */
defineProps<{ file: MediaFile }>()
const T3Link = resolveComponent('T3Link')
</script>

<template>
  <figure>
    <component :is="file.properties.linkData ? T3Link : 'div'" :link="file.properties.linkData ?? undefined">
      <img
        :src="file.publicUrl"
        :width="file.properties.dimensions.width"
        :height="file.properties.dimensions.height"
        :alt="file.properties.alternative ?? ''"
        loading="lazy"
      >
    </component>
    <figcaption v-if="file.properties.description">{{ file.properties.description }}</figcaption>
  </figure>
</template>
