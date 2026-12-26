<script setup lang="ts">
import type { Image } from '~/types/typo3'

/** An image with its smaller variant, from "lib.contentImage". "sizes" says how wide it is shown. */
defineProps<{ image: Image, sizes: string }>()
</script>

<template>
  <img
    :src="image.url"
    :srcset="`${image.urlSmall} ${Math.round(image.width / 2)}w, ${image.url} ${image.width}w`"
    :sizes="sizes"
    :width="image.width"
    :height="image.height"
    :alt="image.alternative ?? ''"
    loading="lazy"
  >
</template>
