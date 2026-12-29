/**
 * تولتیپِ خودِ ساکنا به‌جای تولتیپِ مرورگر، برای **همه**‌ی `title` ‌ها («جزئیات ۵»، بندِ ۱).
 *
 * هر جا عنصری `title` یا (در نمودارِ SVG که `title` ندارد) `data-tip` داشته باشد همین یک شنونده آن را نشان می‌دهد؛ پس بخشِ تازه
 * هم بی کارِ اضافه همین ظاهر را دارد. تا نشانگر روی عنصر است `title` از آن برداشته می‌شود — تنها راهِ خاموش‌کردنِ تولتیپِ
 * بومی — و با رفتنش سرِ جایش برمی‌گردد. نامِ عنصری که فقط از `title` نام می‌گرفت با `aria-label` می‌ماند.
 */
const SELECTOR = '[title]:not(iframe):not([title=""]), [data-tip]'
const TOUCH_MS = 2500

let active: { target: Element; title: string | null; named: boolean } | null = null
let box: HTMLDivElement | null = null
let timer = 0

function tooltip(): HTMLDivElement {
  if (box?.isConnected) return box
  box = document.createElement('div')
  box.className = 'hover-title'
  box.setAttribute('role', 'tooltip')
  document.body.append(box)
  return box
}

function hide(): void {
  window.clearTimeout(timer)
  if (active) {
    const { target, title, named } = active
    // اگر رابط در همین فاصله `title` ِ تازه نوشته، همان می‌ماند
    if (title !== null && !target.hasAttribute('title')) target.setAttribute('title', title)
    if (named) target.removeAttribute('aria-label')
    active = null
  }
  if (box) box.dataset.open = 'false'
}

/** بالای نشانگر یا عنصر، همیشه کامل درونِ صفحه */
function place(x: number, top: number, bottom: number): void {
  const tip = tooltip()
  const left = Math.min(
    Math.max(8, x - tip.offsetWidth / 2),
    Math.max(8, document.documentElement.clientWidth - tip.offsetWidth - 8),
  )
  const above = top - tip.offsetHeight - 10
  tip.style.left = `${left}px`
  tip.style.top = `${above >= 8 ? above : bottom + 12}px`
}

function show(target: Element, x?: number, y?: number): void {
  if (active?.target === target) return
  hide()
  const title = target.getAttribute('title')
  const text = (target.getAttribute('data-tip') ?? title ?? '').trim()
  if (!text) return

  const named =
    title !== null &&
    !target.textContent?.trim() &&
    !target.hasAttribute('aria-label') &&
    !target.hasAttribute('aria-labelledby')
  if (named) target.setAttribute('aria-label', title)
  if (title !== null) target.removeAttribute('title')
  active = { target, title, named }

  const tip = tooltip()
  tip.textContent = text
  tip.dataset.open = 'true'
  const rect = target.getBoundingClientRect()
  // تکه‌ی نمودار شکلِ نامنظم دارد: کنارِ نشانگر، نه وسطِ کادرش
  if (x !== undefined && y !== undefined && target.hasAttribute('data-tip')) place(x, y, y)
  else place(rect.left + rect.width / 2, rect.top, rect.bottom)
}

const owner = (event: Event) =>
  event.target instanceof Element ? event.target.closest(SELECTOR) : null

export function installHoverTitles(): () => void {
  const over = (event: PointerEvent) => {
    if (event.pointerType === 'touch') return
    const target = owner(event)
    if (target) show(target, event.clientX, event.clientY)
    else if (active && event.target instanceof Node && !active.target.contains(event.target)) hide()
  }
  const move = (event: PointerEvent) => {
    if (active?.target.hasAttribute('data-tip') && event.pointerType !== 'touch')
      place(event.clientX, event.clientY, event.clientY)
  }
  // لمسی هاور ندارد: ضربه روی تکه‌ی نمودار همان نوشته را کوتاه نشان می‌دهد
  const press = (event: PointerEvent) => {
    const target = event.pointerType === 'touch' ? owner(event) : null
    hide()
    if (!target?.hasAttribute('data-tip')) return
    show(target, event.clientX, event.clientY)
    timer = window.setTimeout(hide, TOUCH_MS)
  }
  const focus = (event: FocusEvent) => {
    const target = owner(event)
    if (target && target === event.target && target.matches(':focus-visible')) show(target)
  }
  const key = (event: KeyboardEvent) => {
    if (event.key === 'Escape') hide()
  }
  const left = (event: PointerEvent) => {
    if (event.relatedTarget === null) hide()
  }

  const options = { capture: true, passive: true } as const
  const listeners: [string, EventListener][] = [
    ['pointerover', over as EventListener],
    ['pointermove', move as EventListener],
    ['pointerdown', press as EventListener],
    ['pointerout', left as EventListener],
    ['focusin', focus as EventListener],
    ['focusout', hide],
    ['scroll', hide],
    ['keydown', key as EventListener],
  ]
  for (const [name, handler] of listeners) window.addEventListener(name, handler, options)
  return () => {
    hide()
    box?.remove()
    box = null
    for (const [name, handler] of listeners) window.removeEventListener(name, handler, options)
  }
}
