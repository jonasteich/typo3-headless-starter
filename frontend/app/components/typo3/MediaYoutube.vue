<script setup lang="ts">
import type { MediaFile } from '~/types/typo3'

defineProps<{ file: MediaFile }>()
</script>

<template>
  <ExternalVideo :file="file" />
</template>
