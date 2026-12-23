<script setup lang="ts">
import type { MediaFile } from '~/types/typo3'

/** Nothing is requested from the provider before the visitor agrees. */
const { file } = defineProps<{ file: MediaFile }>()
const labels = useLabels()
const loaded = ref(false)
const src = computed(() => decodeEntities(file.publicUrl).replace('//www.youtube.com/', '//www.youtube-nocookie.com/'))
</script>

<template>
  <div class="video">
    <iframe v-if="loaded" :src="src" :title="file.properties.title || labels.video" allow="fullscreen" />
    <div v-else>
      <p v-if="file.properties.title">{{ file.properties.title }}</p>
      <button type="button" @click="loaded = true">{{ labels.video }}</button>
      <p>{{ labels.videoText }}</p>
    </div>
  </div>
</template>
