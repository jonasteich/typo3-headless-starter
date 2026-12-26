/** "starter_teaser" becomes "T3CeStarterTeaser". */
export function toComponentName(type: string): string {
  return `T3Ce${type.replace(/(?:^|[_-])(\w)/g, (_, letter: string) => letter.toUpperCase())}`
}
