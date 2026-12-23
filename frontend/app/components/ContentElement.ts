import { type Component, type ComponentInternalInstance, createCommentVNode, type PropType, resolveDynamicComponent, type VNode } from 'vue'
import { ssrRenderComponent } from 'vue/server-renderer'
import type { Element } from '~/types/typo3'

type SSRBuffer = Awaited<ReturnType<typeof ssrRenderComponent>>

/**
 * Renders "starter_teaser" with the component T3CeStarterTeaser. If that is missing or fails, only this
 * element is missing on the page. onErrorCaptured() does this in the browser, but not for templates on
 * the server, so the server part catches errors itself.
 */
export default defineComponent({
  props: { element: { type: Object as PropType<Element>, required: true } },

  setup(props) {
    const { id, type } = props.element
    provide(ELEMENT, props.element)
    const name = `T3Ce${type.replace(/(?:^|[_-])(\w)/g, (_, letter: string) => letter.toUpperCase())}`
    const component = resolveDynamicComponent(name) as Component | string
    const failed = ref(false)

    const report = (reason: unknown) => {
      failed.value = true
      console.error(`[element] ${type} (uid ${id}) is not displayed:`, reason)
    }
    if (typeof component === 'string') report(`${name} does not exist`)
    onErrorCaptured((error) => {
      report(error)
      return false
    })
    return { component, failed, report }
  },

  render(): VNode {
    if (!this.failed) return h(this.component as Component, this.element.content)
    return import.meta.dev ? h('p', { class: 'element-error' }, `${this.element.type}: siehe Konsole`) : createCommentVNode()
  },

  ssrRender(context: { component: Component, element: Element, failed: boolean, report: (reason: unknown) => void }, push: (item: SSRBuffer[number] | string) => void, parent: ComponentInternalInstance) {
    if (context.failed) return push('<!---->')
    const skip = (error: unknown) => {
      context.report(error)
      return ['<!---->']
    }
    try {
      const { component, element } = context
      push(settle(ssrRenderComponent(component, element.content, null, parent)).catch(skip) as SSRBuffer[number])
    } catch (error) {
      push(skip(error) as unknown as SSRBuffer[number])
    }
  },
})

/** Waits for nested asynchronous components, so that their errors arrive here as well. */
async function settle(buffer: unknown): Promise<unknown> {
  const items = await buffer
  return Array.isArray(items) ? Promise.all(items.map(settle)) : items
}
