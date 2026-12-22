const ENTITIES: Record<string, string> = { '&amp;': '&', '&lt;': '<', '&gt;': '>', '&quot;': '"', '&#039;': "'", '&apos;': "'" }

/** Reverses htmlspecialchars() of PHP. */
export function decodeEntities(value: string): string {
  return value.replace(/&(?:amp|lt|gt|quot|#039|apos);/g, entity => ENTITIES[entity]!)
}
