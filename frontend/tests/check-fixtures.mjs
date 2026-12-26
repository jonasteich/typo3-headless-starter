/**
 * Compares the answers of TYPO3 in tests/fixtures with the types of the website: every page, and every element
 * with the props of its component. TypeScript itself only believes what defineProps() claims about the JSON.
 */
import { spawnSync } from 'node:child_process'
import { existsSync, readdirSync, readFileSync, writeFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { toComponentName } from '../app/utils/toComponentName.ts'

const root = fileURLToPath(new URL('..', import.meta.url))
const checks = []

for (const file of readdirSync(`${root}/tests/fixtures`)) {
  const json = JSON.parse(readFileSync(`${root}/tests/fixtures/${file}`, 'utf8'))
  if (json.navigation) add(`${file}, type InitialData`, 'InitialData', json)
  if (!json.slug) continue
  add(`${file}, type Page`, 'Page', json)
  addElements(file, json.content)
}

function add(title, type, value) {
  checks.push({ title, code: `{ const value = ${JSON.stringify(value)} as const; check<${type}>(value) }` })
}

function addElements(file, value) {
  if (!value || typeof value !== 'object') return
  if (typeof value.type === 'string' && value.content && 'id' in value) {
    const component = toComponentName(value.type)
    // Those of the module are not ours to change.
    if (existsSync(`${root}/app/components/typo3/${component}.vue`)) {
      add(`${file}, element ${value.id}, props of ${component}.vue`, `Props<typeof import('~/components/typo3/${component}.vue')['default']>`, value.content)
    }
  }
  for (const child of Object.values(value)) addElements(file, child)
}

const head = `import type { InitialData, Page } from '~/types/typo3'
type DeepReadonly<T> = T extends object ? { readonly [K in keyof T]: DeepReadonly<T[K]> } : T
type Props<T extends abstract new (...args: never) => unknown> = InstanceType<T> extends { $props: infer P } ? P : never
declare function check<T>(value: DeepReadonly<T>): void;`.split('\n')

writeFileSync(`${root}/.nuxt/fixtures.ts`, [...head, ...checks.map(({ code }) => code)].join('\n'))
writeFileSync(`${root}/.nuxt/tsconfig.fixtures.json`, JSON.stringify({ extends: './tsconfig.app.json', include: ['./nuxt.d.ts', './fixtures.ts'] }))
const { status, stdout, stderr } = spawnSync('npx', ['vue-tsc', '--noEmit', '--pretty', 'false', '-p', '.nuxt/tsconfig.fixtures.json'], { cwd: root, encoding: 'utf8' })
if (status !== 0) {
  console.error((stdout + stderr).replace(/^\S*fixtures\.ts\((\d+),\d+\): /gm, (_, line) => `\ntests/fixtures/${checks[line - head.length - 1]?.title}:\n`))
  console.error('The JSON of TYPO3 is right, unless the fixture is outdated. Correct the type or defineProps(), and what the template does with the value.')
  process.exit(1)
}
console.log(`${checks.length} answers of TYPO3 match their types`)
