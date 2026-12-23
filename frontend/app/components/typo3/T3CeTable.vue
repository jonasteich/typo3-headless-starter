<script setup lang="ts">
/** Like the one of the module, but wide tables scroll inside of the page, and headings know what they belong to. */
defineOptions({ inheritAttrs: false })
const { bodytext = [], tableHeaderPosition, tableTfoot } = defineProps<{
  bodytext?: string[][]
  tableCaption?: string
  /** 1 = first row, 2 = first column */
  tableHeaderPosition?: number
  tableTfoot?: string
}>()
const head = computed(() => tableHeaderPosition === 1 ? bodytext[0] : undefined)
const foot = computed(() => tableTfoot === '1' && bodytext.length > 1 ? bodytext.at(-1) : undefined)
const body = computed(() => bodytext.slice(head.value ? 1 : 0, foot.value ? -1 : undefined))
const id = useId()
</script>

<template>
  <div>
    <T3CeHeader v-bind="$attrs" />
    <!-- With the keyboard, only something with a focus can scroll. -->
    <div class="table" tabindex="0" role="group" :aria-labelledby="tableCaption ? id : undefined" :aria-label="tableCaption ? undefined : String($attrs.header ?? '') || undefined">
      <table>
        <caption v-if="tableCaption" :id="id">{{ tableCaption }}</caption>
        <thead v-if="head">
          <tr><th v-for="(cell, column) in head" :key="column" scope="col">{{ cell }}</th></tr>
        </thead>
        <tbody>
          <tr v-for="(row, index) in body" :key="index">
            <template v-for="(cell, column) in row" :key="column">
              <th v-if="tableHeaderPosition === 2 && column === 0" scope="row">{{ cell }}</th>
              <td v-else>{{ cell }}</td>
            </template>
          </tr>
        </tbody>
        <tfoot v-if="foot">
          <tr><td v-for="(cell, column) in foot" :key="column">{{ cell }}</td></tr>
        </tfoot>
      </table>
    </div>
  </div>
</template>
