import type { Page } from '~/types/typo3'

/**
 * The page a component belongs to. pageData of the module already holds the next page while the old one is
 * still visible, so its heading would change too early.
 */
export function useCurrentPage(): Page {
  return useT3Api().pageData.value as unknown as Page
}
