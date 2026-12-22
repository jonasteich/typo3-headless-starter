import { randomBytes } from 'node:crypto'

/** Content Security Policy with a new nonce for every page. */
export default defineNitroPlugin((nitro) => {
  nitro.hooks.hook('render:html', (html, { event }) => {
    setResponseHeaders(event, {
      // Pages differ for editors. TYPO3 caches, the browser asks.
      'cache-control': 'private, no-cache',
      'permissions-policy': 'camera=(), geolocation=(), microphone=()',
      'referrer-policy': 'strict-origin-when-cross-origin',
      'x-content-type-options': 'nosniff',
    })
    // The development server loads styles and scripts in ways this policy forbids.
    if (import.meta.dev) return

    const nonce = randomBytes(16).toString('base64')
    const withNonce = (parts: string[]) => parts.map(part => part.replace(/<script(?=[\s>])/g, `<script nonce="${nonce}"`))
    html.head = withNonce(html.head)
    html.bodyPrepend = withNonce(html.bodyPrepend)
    html.bodyAppend = withNonce(html.bodyAppend)
    const cms = URL.parse(useRuntimeConfig(event).cmsUrl)?.origin ?? ''
    setResponseHeader(event, 'content-security-policy', [
      "default-src 'self'",
      `script-src 'nonce-${nonce}' 'strict-dynamic'`,
      "style-src 'self' 'unsafe-inline'",
      "img-src 'self' data:",
      // Only after a click, see ExternalVideo.vue.
      'frame-src https://www.youtube-nocookie.com https://player.vimeo.com',
      // The module "View" of the TYPO3 backend shows the website in a frame.
      `frame-ancestors 'self' ${cms}`,
      "form-action 'self'",
      "base-uri 'none'",
      "object-src 'none'",
    ].join('; '))
  })
})
