import { defineConfig } from 'vitest/config'

export default defineConfig({
  test: {
    include: ['tests/**/*.test.ts'],
    // Both start servers, on ports of their own.
    testTimeout: 15_000,
  },
})
