import withNuxt from './.nuxt/eslint.config.mjs'

export default withNuxt({
  rules: {
    // TypeScript already marks these as optional.
    'vue/require-default-prop': 'off',
  },
})
