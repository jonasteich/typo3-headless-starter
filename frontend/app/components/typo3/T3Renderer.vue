<script setup lang="ts">
import type { Element } from '~/types/typo3'

defineProps<{ content?: Element[] }>()
</script>

<template>
  <div>
    <div v-for="element in content" :id="`c${element.id}`" :key="element.id" class="element">
      <ContentElement :element="element" />
    </div>
  </div>
</template>
