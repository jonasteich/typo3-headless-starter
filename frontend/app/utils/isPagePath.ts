/** Whether the router can open a link. Files and other websites need a normal request. */
export function isPagePath(href: string): boolean {
  return /^\/(?!\/)/.test(href) && !/^\/(fileadmin|_assets|typo3temp)\//.test(href)
}
