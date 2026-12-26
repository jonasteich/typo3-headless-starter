import type { FetchError } from 'ofetch'
import type { Element, Page, Redirect } from '~/types/typo3'

/** Set by ContentElement.ts */
export const ELEMENT: InjectionKey<Element> = Symbol('element')

/**
 * Sends the form of a content element to TYPO3, which answers with the whole page. The content of this element
 * then replaces the current one. The focus moves to the element with ref="message".
 *
 * @param props of the component, which are the content of the element when the page was loaded
 */
export function useCmsForm<T extends object>(props: T) {
  const labels = useLabels()
  const { id } = inject(ELEMENT)!
  const message = useTemplateRef<HTMLElement>('message')
  const content = shallowRef<T>({ ...props })
  const sending = ref(false)
  /** Why the form did not reach TYPO3. What TYPO3 says about the values is part of the content. */
  const failure = ref('')
  /** Until then nothing handles the form, and Vue would overwrite what somebody has typed. */
  const ready = ref(false)
  // With the back button, the browser may show the page as it was left: while sending.
  const unlock = ({ persisted }: PageTransitionEvent) => { if (persisted) sending.value = false }
  onMounted(() => {
    ready.value = true
    window.addEventListener('pageshow', unlock)
  })
  onBeforeUnmount(() => window.removeEventListener('pageshow', unlock))

  async function send(action: string, event: Event): Promise<void> {
    if (sending.value) return
    // With the button, such as "Back" in a form with several steps.
    const body = new FormData(event.currentTarget as HTMLFormElement, (event as SubmitEvent).submitter)
    const { pathname, search } = new URL(action, location.href)
    sending.value = true
    failure.value = ''
    try {
      const answer = await $fetch<Page | Redirect>(`/api/form${pathname}${search}`, { method: 'POST', body, headers: { accept: 'application/json' }, retry: false })
      const element = 'content' in answer ? findElement(answer.content, id) : undefined
      const redirect = [answer, ...Object.values(element?.content ?? {})].find(isRedirect)
      if (redirect) {
        // Not with the router: after a login or logout the navigation is a different one as well.
        // An anchor on this page does not load anything, so nothing else would unlock the form.
        const { pathname, search, hash } = new URL(redirect.redirectUrl, location.href)
        if (hash && pathname + search === location.pathname + location.search) sending.value = false
        location.assign(redirect.redirectUrl)
        return
      }
      if (!element) throw new Error(`The answer does not contain the element ${id}`)
      content.value = element.content as T
    } catch (error) {
      console.error('[form]', error)
      failure.value = (error as FetchError).statusCode === 413 ? labels.value.formTooLarge : labels.value.formFailed
    }
    sending.value = false
    await nextTick()
    message.value?.focus()
  }

  return { content, failure: readonly(failure), ready: readonly(ready), send, sending: readonly(sending) }
}

function isRedirect(value: unknown): value is Redirect {
  return typeof (value as Redirect | null)?.redirectUrl === 'string'
}

/** Elements may contain others, for example those of containers. */
function findElement(value: unknown, id: number): Element | undefined {
  if (!value || typeof value !== 'object') return
  if ('id' in value && value.id === id && 'type' in value && 'content' in value) return value as Element
  for (const child of Object.values(value)) {
    const found = findElement(child, id)
    if (found) return found
  }
}
