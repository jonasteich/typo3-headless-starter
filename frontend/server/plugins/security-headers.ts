import { randomBytes } from 'node:crypto'

/** A script with its content, or any other tag. Whole tags, because "<script" may also be a text in an attribute, such as a description. */
const TAGS = /<(script)(?=[\s>])(?:"[^"]*"|[^">])*>.*?<\/script>|<\w(?:"[^"]*"|[^">])*>/gis

/** Content Security Policy with a new nonce for every page. */
export default defineNitroPlugin((nitro) => {
  // Browsers keep a 301 without this header for good, even after editors have changed it.
  nitro.hooks.hook('beforeResponse', (event) => {
    const status = getResponseStatus(event)
    if (status >= 300 && status < 400 && status !== 304) setResponseHeader(event, 'cache-control', getCacheControl(event))
  })
  nitro.hooks.hook('render:html', (html, { event }) => {
    setResponseHeaders(event, {
      'cache-control': getCacheControl(event),
      'permissions-policy': 'camera=(), geolocation=(), microphone=()',
      'referrer-policy': 'strict-origin-when-cross-origin',
      'x-content-type-options': 'nosniff',
    })
    // The development server loads styles and scripts in ways this policy forbids.
    if (import.meta.dev) return

    const nonce = randomBytes(16).toString('base64')
    const withNonce = (parts: string[]) => parts.map(part => part.replace(TAGS, (tag, script) => script ? `<script nonce="${nonce}"${tag.slice('<script'.length)}` : tag))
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
