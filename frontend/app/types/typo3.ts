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

/** Field of a form in EXT:form, see WebsiteForm.php */
export interface FormField {
  /** Empty for a text or a group */
  name: string
  type: string
  label: string
  /** The label of a checkbox or a text between the fields, if it is formatted */
  html: string
  description: string
  required: boolean
  /** Several with "MultiCheckbox" and "MultiSelect", none if it is empty */
  value: string[]
  /** With "Checkbox" one without a label: what the browser sends if it is ticked */
  options: { value: string, label: string }[]
  attributes: Record<string, string> | null
  /** Only in a "Fieldset" */
  fields: FormField[]
}
