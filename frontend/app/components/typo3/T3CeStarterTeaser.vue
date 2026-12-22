<script setup lang="ts">
import type { Image, Link } from '~/types/typo3'

/** Template for a content block. The props are the keys in TypoScript/Elements/teaser.typoscript. */
defineProps<{
  header: string
  bodytext: string
  image: Image | null
  link: Link | ''
  linkText: string
}>()
</script>

<template>
  <section class="teaser" :class="{ 'teaser--image': image }">
    <img
      v-if="image"
      :src="image.url"
      :srcset="`${image.urlSmall} ${Math.round(image.width / 2)}w, ${image.url} ${image.width}w`"
      sizes="(min-width: 48rem) 32rem, 100vw"
      :width="image.width"
      :height="image.height"
      :alt="image.alternative ?? ''"
      loading="lazy"
    >
    <div>
      <h2>{{ header }}</h2>
      <T3HtmlParser v-if="bodytext" :content="bodytext" />
      <p v-if="link"><T3Link :link="link">{{ linkText || header }}</T3Link></p>
    </div>
  </section>
</template>
