<script setup lang="ts">
import type { Link } from '~/types/typo3'

const { link } = defineProps<{ link: Link | string }>()
const target = computed(() => typeof link === 'string' ? { href: link } as Link : link)
</script>

<template>
  <NuxtLink
    :to="target.href"
    :external="!isPagePath(target.href)"
    :target="target.target || undefined"
    :title="target.title || undefined"
  ><slot /></NuxtLink>
</template>
