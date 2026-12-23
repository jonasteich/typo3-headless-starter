<script setup lang="ts">
import type { InitialData, Page } from '~/types/typo3'

const { pageData, initialData } = useT3Api()
const labels = useLabels()
const error = useError()
const { currentLocale, getPathWithLocale } = useT3i18n()

const page = computed(() => error.value ? null : pageData.value as Page | null)
// Missing if TYPO3 does not answer.
const site = computed(() => initialData.value as InitialData | null)
const languages = computed(() => (page.value?.i18n ?? site.value?.i18n ?? []).filter(language => language.available))

useHead({
  htmlAttrs: { lang: currentLocale },
  titleTemplate: title => [title, site.value?.siteTitle].filter(Boolean).join(' – '),
  link: [{ rel: 'icon', type: 'image/svg+xml', href: '/icon.svg' }],
})
</script>

<template>
  <div>
    <a class="skip-link" href="#main">{{ labels.skip }}</a>
    <p v-if="page?.hidden" class="preview" role="status">{{ labels.preview }}</p>
    <header class="header">
      <NuxtLink class="header__brand" :to="getPathWithLocale() || '/'">{{ site?.siteTitle ?? labels.home }}</NuxtLink>
      <nav v-if="site?.navigation.length" :aria-label="labels.mainMenu">
        <ul class="menu">
          <li v-for="item in site.navigation" :key="item.link">
            <T3Link :link="{ href: item.link, target: item.target }">{{ item.title }}</T3Link>
          </li>
        </ul>
      </nav>
      <nav v-if="languages.length > 1" :aria-label="labels.language">
        <ul class="menu">
          <li v-for="language in languages" :key="language.languageId">
            <NuxtLink
              :to="language.link"
              :hreflang="language.hreflang"
              :lang="language.hreflang"
              :aria-current="language.active ? 'true' : undefined"
            >{{ language.navigationTitle }}</NuxtLink>
          </li>
        </ul>
      </nav>
    </header>
    <main id="main" class="main" tabindex="-1">
      <slot />
    </main>
    <footer class="footer">
      <p>{{ site?.siteTitle }}</p>
    </footer>
  </div>
</template>
