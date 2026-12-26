<script setup lang="ts">
import type { MediaFile } from '~/types/typo3'

/** Nothing is requested from the provider before the visitor agrees. */
const { file } = defineProps<{ file: MediaFile }>()
const labels = useLabels()
const loaded = ref(false)
const player = useTemplateRef('player')
const src = computed(() => decodeEntities(file.publicUrl).replace('//www.youtube.com/', '//www.youtube-nocookie.com/'))

async function load() {
  loaded.value = true
  // The button is gone, and the focus would start at the top of the page.
  await nextTick()
  player.value?.focus()
}
</script>

<template>
  <div class="video">
    <iframe v-if="loaded" ref="player" :src="src" :title="file.properties.title || labels.video" allow="fullscreen" />
    <div v-else>
      <p v-if="file.properties.title">{{ file.properties.title }}</p>
      <button type="button" @click="load">{{ labels.video }}</button>
      <p>{{ labels.videoText }}</p>
    </div>
  </div>
</template>
