import withNuxt from './.nuxt/eslint.config.mjs'

export default withNuxt({
  rules: {
    // TypeScript already marks these as optional.
    'vue/require-default-prop': 'off',
  },
}, {
  files: ['app/**'],
  rules: {
    '@typescript-eslint/no-restricted-imports': ['error', {
      name: 'h3',
      allowTypeImports: true,
      message: 'In development this loads another version of h3 than the server uses, and the page answers 500. Use event.node.res or the composables of Nuxt.',
    }],
  },
})
