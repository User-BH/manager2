/**
 * پس از «باز کردن» ِ یک صفحه از پاسخِ دستیار، دکمه یا فیلدی را که پاسخ از آن حرف زده پیدا می‌کند و چند لحظه نشان می‌دهد («جزئیات ۵»،
 * بندِ ۱۵). صفحه تنبل بار می‌شود و داده‌اش بعد می‌آید، پس تا چند ثانیه دنبالش می‌گردد؛ پیدا نشدن خطا نیست.
 */
const PLACES =
  'main button, main a, main label, main legend, main th, main summary, main h1, main h2, main h3, main h4, main [role="tab"], main [role="button"]'
const TRIES = 24
const EVERY = 250
const SHOWN = 3200

const plain = (text: string) =>
  text
    .replace(/[\u200c\u200f\u200e]/g, ' ')
    .replace(/[*()]/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()

export function findMark(mark: string, root: ParentNode = document): HTMLElement | null {
  const wanted = plain(mark)
  if (!wanted) return null
  const places = [...root.querySelectorAll<HTMLElement>(PLACES)]
  const said = (element: HTMLElement) =>
    plain(element.getAttribute('aria-label') ?? element.textContent ?? '')

  return (
    places.find((element) => plain(element.textContent ?? '') === wanted) ??
    places.find((element) => said(element) === wanted) ??
    places.find((element) => said(element).startsWith(wanted)) ??
    null
  )
}

export function revealMark(mark: string, tries = TRIES): void {
  const element = findMark(mark)
  if (!element) {
    if (tries > 0) window.setTimeout(() => revealMark(mark, tries - 1), EVERY)
    return
  }
  const calm = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
  element.scrollIntoView?.({ block: 'center', behavior: calm ? 'auto' : 'smooth' })
  element.setAttribute('data-assistant-mark', '')
  window.setTimeout(() => element.removeAttribute('data-assistant-mark'), SHOWN)
}
