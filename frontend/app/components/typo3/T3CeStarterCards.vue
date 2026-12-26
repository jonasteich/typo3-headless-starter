<script setup lang="ts">
import type { Image, Link } from '~/types/typo3'

/** Template for a content block with a collection. The props are the keys in TypoScript/Elements/cards.typoscript. */
defineProps<{
  header: string
  items: {
    title: string
    text: string
    image: Image | null
    link: Link | ''
  }[]
}>()
</script>

<template>
  <section>
    <h2>{{ header }}</h2>
    <!-- Empty if editors hide every card. -->
    <ul v-if="items.length" class="cards">
      <li v-for="(item, index) in items" :key="index" class="cards__item">
        <ContentImage v-if="item.image" :image="item.image" sizes="(min-width: 48rem) 22rem, 100vw" />
        <div class="cards__text">
          <h3><T3Link v-if="item.link" :link="item.link">{{ item.title }}</T3Link><template v-else>{{ item.title }}</template></h3>
          <p v-if="item.text" class="cards__lines">{{ item.text }}</p>
        </div>
      </li>
    </ul>
  </section>
</template>
