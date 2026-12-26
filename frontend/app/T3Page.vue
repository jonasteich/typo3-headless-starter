<script setup lang="ts">
/**
 * Replaces the page of the module, which loads the page again for every parameter of the address, also for a filter of
 * the website. When visitors leave the page during that request, its empty result replaces the next page. Parameters
 * TYPO3 knows create a new page anyway, see getPageKey() in app.vue.
 */
const { headData, pageData, backendLayout } = await useT3Page()
useHead(headData)
</script>

<template>
  <T3BackendLayout v-if="pageData?.content" :name="backendLayout" :content="pageData.content" />
</template>
