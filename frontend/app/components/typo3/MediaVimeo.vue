<script setup lang="ts">
import type { T3File } from '@t3headless/nuxt-typo3'

defineProps<{ file: T3File }>()
</script>

<template>
  <ExternalVideo :file="file" />
</template>
