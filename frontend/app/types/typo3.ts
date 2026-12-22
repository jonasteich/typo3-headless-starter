import type { T3InitialData, T3Page } from '@t3headless/nuxt-typo3'

/** Fields added in cms/packages/site-package/Configuration/Sets/SitePackage/TypoScript. */
export interface Page extends T3Page {
  title: string
  hidden: boolean
}

export interface InitialData extends T3InitialData {
  siteTitle: string
}

/** One entry of the content of a page. */
export interface Element {
  id: number
  type: string
  content: Record<string, unknown>
}

export interface Link {
  href: string
  target?: string | null
  title?: string | null
}

export interface Image {
  url: string
  urlSmall: string
  width: number
  height: number
  alternative: string | null
}
