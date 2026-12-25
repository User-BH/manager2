import { useEffect, useRef, useState, type ReactNode } from 'react'
import { flushSync } from 'react-dom'
import { GripHorizontal } from 'lucide-react'
import { formatNumber } from '@/shared/lib/format'

export interface SortableItem {
  key: string
  /** نامی که صفحه‌خوان هنگامِ جابه‌جایی می‌گوید */
  label: string
  node: ReactNode
  /** کلاسِ عرض، مثلاً `col-span-full` */
  span?: string
}

interface SortableGridProps {
  items: SortableItem[]
  label: string
  className: string
  /** null یعنی چینش بسته است (مثلاً سوپر ادمین در داشبوردِ یک مجتمع) */
  onReorder: ((keys: string[]) => void) | null
}

interface Drag {
  key: string
  tile: HTMLElement
  grabX: number
  grabY: number
  x: number
  y: number
  active: boolean
  touch: boolean
  timer: number
  frame: number
  /** کارتی که همین حالا جایش گرفته شد؛ تا نشانگر از رویش نرفته دوباره جابه‌جا نمی‌شود */
  settled: string | null
  initial: string[]
}

const MOVE_THRESHOLD = 6
const LONG_PRESS_MS = 320
const TOUCH_SLOP = 10
const EDGE = 72
const EASE = 'cubic-bezier(0.22, 1, 0.36, 1)'

const moved = (keys: string[], key: string, to: number) => {
  const next = keys.filter((k) => k !== key)
  next.splice(to, 0, key)
  return next
}

function scrollParent(node: HTMLElement): HTMLElement {
  for (let el = node.parentElement; el; el = el.parentElement)
    if (/(auto|scroll)/.test(getComputedStyle(el).overflowY)) return el
  return document.documentElement
}

/**
 * شبکه‌ای که کارت‌هایش با موس جابه‌جا می‌شوند و روی گوشی با نگه‌داشتنِ انگشت («جزئیات ۱»، بندِ ۱).
 *
 * کارتِ برداشته زیرِ نشانگر می‌آید و بقیه با نرمی جا باز می‌کنند؛ جای خالیِ مقصد همان لحظه دیده می‌شود. اندازه‌ها از خودِ شبکه
 * خوانده می‌شوند (`offset*`، که انیمیشن بر آن اثر ندارد)، پس کارتِ تمام‌عرض و کارتِ کوچک یک قاعده دارند. هر `item` یک واحد است:
 * سه کارتِ «خلاصه مالی» با هم می‌روند.
 *
 * دستگیره‌ی بالای کارت همان کار را با کلیدهای جهت می‌کند.
 */
export function SortableGrid({ items, label, className, onReorder }: SortableGridProps) {
  const grid = useRef<HTMLDivElement>(null)
  const drag = useRef<Drag | null>(null)
  const suppressClick = useRef(false)
  const [order, setOrder] = useState(() => items.map((item) => item.key))
  const [dragging, setDragging] = useState<string | null>(null)
  const [spoken, setSpoken] = useState('')

  const incoming = items.map((item) => item.key)
  const [known, setKnown] = useState(incoming.join())
  if (known !== incoming.join() && dragging === null) {
    setKnown(incoming.join())
    setOrder(incoming)
  }
  const byKey = new Map(items.map((item) => [item.key, item]))
  const shown = [
    ...order.filter((key) => byKey.has(key)),
    ...incoming.filter((key) => !order.includes(key)),
  ]
  const live = useRef({ shown, onReorder })
  useEffect(() => {
    live.current = { shown, onReorder }
  })

  const tiles = () =>
    Array.from(grid.current?.children ?? []).filter(
      (el): el is HTMLElement => el instanceof HTMLElement && el.dataset.tile !== undefined,
    )

  /** ترتیبِ تازه، و هر کارت از جایی که **دیده می‌شد** به جای تازه‌اش می‌لغزد */
  function rearrange(next: string[]) {
    const before = new Map(tiles().map((el) => [el, el.getBoundingClientRect()]))
    flushSync(() => setOrder(next))
    live.current.shown = next
    const still = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
    for (const el of tiles()) {
      if (el === drag.current?.tile) continue
      el.getAnimations?.().forEach((animation) => animation.cancel())
      const from = before.get(el)
      const to = el.getBoundingClientRect()
      if (!from || still || (from.left === to.left && from.top === to.top)) continue
      el.animate?.(
        [
          { transform: `translate(${from.left - to.left}px, ${from.top - to.top}px)` },
          { transform: 'none' },
        ],
        { duration: 320, easing: EASE },
      )
    }
  }

  /** کارتِ برداشته را زیرِ نشانگر نگه می‌دارد و اگر روی کارتِ دیگری است جایش را می‌گیرد */
  function follow() {
    const d = drag.current
    const box = grid.current?.getBoundingClientRect()
    if (!d?.active || !box) return
    const [px, py] = [d.x - box.left, d.y - box.top]
    const inside = (el: HTMLElement) =>
      px >= el.offsetLeft &&
      px <= el.offsetLeft + el.offsetWidth &&
      py >= el.offsetTop &&
      py <= el.offsetTop + el.offsetHeight

    const over = tiles().find((el) => el !== d.tile && inside(el))
    if (d.settled !== null && over?.dataset.tile !== d.settled) d.settled = null
    if (over && d.settled === null) {
      d.settled = over.dataset.tile ?? null
      const { shown: keys } = live.current
      rearrange(moved(keys, d.key, keys.indexOf(d.settled ?? '')))
    }
    d.tile.style.transform = `translate(${px - d.grabX - d.tile.offsetLeft}px, ${py - d.grabY - d.tile.offsetTop}px)`
  }

  function activate() {
    const d = drag.current
    if (!d || d.active) return
    d.active = true
    window.getSelection?.()?.removeAllRanges()
    document.documentElement.dataset.sorting = ''
    if (d.touch) navigator.vibrate?.(12)
    setDragging(d.key)
    const scroller = scrollParent(d.tile)
    const tick = () => {
      const box = scroller.getBoundingClientRect()
      const top = Math.max(0, box.top)
      const bottom = Math.min(window.innerHeight, box.bottom)
      const pull =
        d.y < top + EDGE
          ? (d.y - top - EDGE) / EDGE
          : d.y > bottom - EDGE
            ? (d.y - bottom + EDGE) / EDGE
            : 0
      if (pull !== 0) {
        scroller.scrollTop += Math.max(-1, Math.min(1, pull)) * 14
        follow()
      }
      d.frame = requestAnimationFrame(tick)
    }
    d.frame = requestAnimationFrame(tick)
    follow()
  }

  function finish(cancelled: boolean) {
    const d = drag.current
    if (!d) return
    clearTimeout(d.timer)
    cancelAnimationFrame(d.frame)
    if (d.active) {
      if (cancelled) rearrange(d.initial)
      const from = d.tile.style.transform
      d.tile.style.transform = ''
      d.tile.animate?.([{ transform: from }, { transform: 'none' }], {
        duration: 260,
        easing: EASE,
      })
      delete document.documentElement.dataset.sorting
      setDragging(null)
      // کلیکی که مرورگر پس از رها کردن می‌سازد پیوندِ کارت را باز نکند
      suppressClick.current = true
      setTimeout(() => (suppressClick.current = false), 0)
      const { shown: keys, onReorder: save } = live.current
      if (!cancelled && keys.join() !== d.initial.join()) save?.(keys)
    }
    drag.current = null
  }

  const handlers = useRef({ follow, activate, finish })
  useEffect(() => {
    handlers.current = { follow, activate, finish }
  })

  useEffect(() => {
    const move = (event: PointerEvent) => {
      const d = drag.current
      if (!d) return
      const far = Math.hypot(event.clientX - d.x, event.clientY - d.y)
      if (!d.active) {
        if (d.touch) {
          // انگشتی که پیش از «نگه‌داشتن» راه افتاده، اسکرول است
          if (far > TOUCH_SLOP) handlers.current.finish(true)
          return
        }
        if (far < MOVE_THRESHOLD) return
      }
      d.x = event.clientX
      d.y = event.clientY
      if (d.active) handlers.current.follow()
      else handlers.current.activate()
    }
    const up = () => handlers.current.finish(false)
    const cancel = () => handlers.current.finish(true)
    const key = (event: KeyboardEvent) => {
      if (event.key === 'Escape' && drag.current?.active) cancel()
    }
    // بی این، مرورگرِ گوشی پس از نگه‌داشتن هم صفحه را اسکرول و جابه‌جایی را قطع می‌کند
    const hold = (event: TouchEvent) => {
      if (drag.current?.active && event.cancelable) event.preventDefault()
    }
    const menu = (event: Event) => {
      if (drag.current?.touch) event.preventDefault()
    }
    window.addEventListener('pointermove', move)
    window.addEventListener('pointerup', up)
    window.addEventListener('pointercancel', cancel)
    window.addEventListener('keydown', key)
    window.addEventListener('contextmenu', menu)
    window.addEventListener('touchmove', hold, { passive: false })
    return () => {
      window.removeEventListener('pointermove', move)
      window.removeEventListener('pointerup', up)
      window.removeEventListener('pointercancel', cancel)
      window.removeEventListener('keydown', key)
      window.removeEventListener('contextmenu', menu)
      window.removeEventListener('touchmove', hold)
      cancel()
    }
  }, [])

  function press(event: React.PointerEvent<HTMLElement>, key: string, grip: boolean) {
    if (!onReorder || event.button !== 0 || !event.isPrimary || drag.current) return
    if (!grip && (event.target as HTMLElement).closest('button, input, select, textarea, video'))
      return
    const tile = event.currentTarget.closest<HTMLElement>('[data-tile]')
    if (!tile) return
    const box = tile.getBoundingClientRect()
    const touch = event.pointerType !== 'mouse' && !grip
    drag.current = {
      key,
      tile,
      grabX: event.clientX - box.left,
      grabY: event.clientY - box.top,
      x: event.clientX,
      y: event.clientY,
      active: false,
      touch,
      timer: touch ? window.setTimeout(() => handlers.current.activate(), LONG_PRESS_MS) : 0,
      frame: 0,
      settled: null,
      initial: shown,
    }
  }

  function step(event: React.KeyboardEvent<HTMLButtonElement>, item: SortableItem) {
    const by = { ArrowLeft: 1, ArrowDown: 1, ArrowRight: -1, ArrowUp: -1 }[event.key]
    if (!by || !onReorder) return
    event.preventDefault()
    const to = shown.indexOf(item.key) + by
    if (to < 0 || to >= shown.length) return
    const next = moved(shown, item.key, to)
    const button = event.currentTarget
    rearrange(next)
    // جابه‌جاییِ گره فوکوس را می‌اندازد
    button.focus()
    setSpoken(`${item.label} به جای ${formatNumber(to + 1)} رفت.`)
    onReorder(next)
  }

  return (
    <>
      <div ref={grid} role="list" aria-label={label} className={`relative ${className}`}>
        {shown.map((key) => {
          const item = byKey.get(key)
          if (!item) return null
          return (
            <div
              key={key}
              role="listitem"
              data-tile={key}
              data-lifted={dragging === key || undefined}
              className={`sortable-tile group/tile relative ${item.span ?? ''}`}
              onPointerDown={(event) => press(event, key, false)}
              onDragStart={(event) => onReorder && event.preventDefault()}
              onClickCapture={(event) => {
                if (!suppressClick.current) return
                event.preventDefault()
                event.stopPropagation()
              }}
            >
              {item.node}
              {onReorder && shown.length > 1 && (
                <button
                  type="button"
                  aria-label={`جابه‌جا کردن ${item.label}`}
                  title="برای جابه‌جا کردن بکشید یا کلیدهای جهت را بزنید"
                  onPointerDown={(event) => {
                    event.stopPropagation()
                    press(event, key, true)
                  }}
                  onKeyDown={(event) => step(event, item)}
                  className="sortable-grip"
                >
                  <GripHorizontal size={15} />
                </button>
              )}
            </div>
          )
        })}
      </div>
      <p aria-live="polite" className="sr-only">
        {spoken}
      </p>
    </>
  )
}
