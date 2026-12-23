import type { T3File, T3InitialData, T3Page } from '@t3headless/nuxt-typo3'

/** Fields added in cms/packages/site-package/Configuration/Sets/SitePackage/TypoScript. */
export interface Page extends Omit<T3Page, 'categories' | 'content' | 'redirectUrl' | 'statusCode'> {
  content: Record<string, Element[]>
  title: string
  hidden: boolean
}

export interface InitialData extends T3InitialData {
  siteTitle: string
}

/** Instead of a page, see server/utils/cms.ts. */
export interface Redirect {
  redirectUrl: string
  statusCode: number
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

/** From a field for media of the Core */
export interface MediaFile extends Omit<T3File, 'properties'> {
  properties: Omit<T3File['properties'], 'linkData'> & { linkData: Link | null }
}

/** From "headless-files" with a selection of its fields */
export interface Image {
  url: string
  urlSmall: string
  width: number
  height: number
  alternative: string | null
}
