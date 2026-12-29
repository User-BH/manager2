import { useCallback, useEffect, useLayoutEffect, useRef } from 'react'
import { createPortal } from 'react-dom'
import { Copy, Download, Eye, EyeOff, Pencil, Pin, PinOff, Reply, Trash2 } from 'lucide-react'
import { useClickOutside } from '@/shared/hooks'

import { REACTIONS, type ChatMessage } from './types'

export interface MessageMenuActions {
  onReply: () => void
  onReact: (emoji: string) => void
  onEdit: () => void
  onDelete: () => void
  onPin: () => void

  onHide: () => void
  // ۱۰/۱۰ (بندِ ۵۰): کپی، هدایت، دانلود
  onCopy: () => void
  onForward: () => void
  onDownload: () => void
}

/** نقطه‌ای که منو کنارش باز می‌شود (نشانگر، انگشت یا دکمه‌ی «⋯») و قابِ پیام‌ها که از آن بیرون نمی‌زند */
export interface MenuAnchor {
  x: number
  y: number
  frame: { top: number; bottom: number }
}

/** فاصله‌ی منو تا لبه‌ی قاب و صفحه */
const MARGIN = 8

/** جای منو: کنارِ نقطه، ولی همیشه کامل درونِ قابِ پیام‌ها — و اگر قاب کوتاه‌تر از منوست، درونِ صفحه */
export function placeMenu(
  anchor: MenuAnchor,
  size: { width: number; height: number },
  screen: { width: number; height: number },
): { left: number; top: number } {
  const roomy = anchor.frame.bottom - anchor.frame.top >= size.height + 2 * MARGIN
  const top = roomy ? anchor.frame.top : 0
  const bottom = roomy ? anchor.frame.bottom : screen.height
  const clamp = (value: number, min: number, max: number) => Math.max(min, Math.min(value, max))

  return {
    left: clamp(anchor.x - size.width, MARGIN, screen.width - size.width - MARGIN),
    top: clamp(anchor.y, top + MARGIN, bottom - size.height - MARGIN),
  }
}

/**
 * منوی پیام (مرحلهٔ ۶ · فاز ۱۴) — با دکمه‌ی «⋯»، کلیکِ راست، یا کیبورد.
 *
 * 🔴 بیرون از ردیفِ پیام، روی خودِ صفحه («جزئیات ۵»، بندِ ۱۲): درونِ قابِ اسکرول بالای منوی پیامِ تصویری زیرِ سربرگ می‌ماند.
 *
 * ─── دسترس‌پذیری ─────────────────────────────────────────────────────────
 * `role="menu"`، فوکوس با باز شدن روی اولین گزینه، ↑/↓ برای جابه‌جایی و
 * Escape برای بستن که فوکوس را به دکمه‌ی بازکننده برمی‌گرداند.
 *
 * ⚠️ گزینه‌ها همان‌هایی‌اند که سرور اجازه داده (`canEdit`، `canDelete`)؛ منو
 * قاعده نمی‌سازد، فقط نشان می‌دهد. سرور به‌هرحال خودش دوباره می‌سنجد.
 */
export function MessageMenu({
  message,
  isAdmin,
  isPinned,
  anchor,
  onClose,
  onEscape,
  actions,
}: {
  message: ChatMessage
  isAdmin: boolean
  isPinned: boolean
  anchor: MenuAnchor
  onClose: () => void
  /** بستن با Escape — فوکوس به دکمه‌ی بازکننده برمی‌گردد. */
  onEscape: () => void
  actions: MessageMenuActions
}) {
  const menuRef = useRef<HTMLDivElement>(null)
  const close = useCallback(() => onClose(), [onClose])
  useClickOutside(menuRef, close)

  useLayoutEffect(() => {
    const menu = menuRef.current
    if (!menu) return
    const { left, top } = placeMenu(
      anchor,
      { width: menu.offsetWidth, height: menu.offsetHeight },
      { width: window.innerWidth, height: window.innerHeight },
    )
    menu.style.left = `${left}px`
    menu.style.top = `${top}px`
    menu.querySelector<HTMLElement>('[role="menuitem"]')?.focus({ preventScroll: true })
  }, [anchor])

  // پیمودنِ گفت‌وگو یا چرخاندنِ گوشی منو را از پیامش جدا می‌کند؛ پس بسته می‌شود
  useEffect(() => {
    const away = (event: Event) => {
      if (!menuRef.current?.contains(event.target as Node)) close()
    }
    window.addEventListener('wheel', away, { passive: true })
    window.addEventListener('touchmove', away, { passive: true })
    window.addEventListener('resize', close)
    return () => {
      window.removeEventListener('wheel', away)
      window.removeEventListener('touchmove', away)
      window.removeEventListener('resize', close)
    }
  }, [close])

  const live = !message.isDeleted && !(message.isHidden && !isAdmin)
  const canReact = live && !message.isHidden

  function onKeyDown(event: React.KeyboardEvent) {
    const items = Array.from(
      menuRef.current?.querySelectorAll<HTMLElement>('[role="menuitem"]') ?? [],
    )
    const index = items.indexOf(document.activeElement as HTMLElement)

    if (event.key === 'Escape') {
      event.preventDefault()
      onEscape()
    } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault()
      const step = event.key === 'ArrowDown' ? 1 : -1
      items[(index + step + items.length) % items.length]?.focus()
    }
  }

  const run = (action: () => void) => () => {
    close()
    action()
  }

  return createPortal(
    <div
      ref={menuRef}
      role="menu"
      tabIndex={-1}
      aria-label="کارهای پیام"
      onKeyDown={onKeyDown}
      // رویدادهای این منو از راهِ درختِ React به حباب می‌رسند؛ لمسِ آن «لمسِ طولانیِ پیام» نیست
      onTouchStart={(event) => event.stopPropagation()}
      onContextMenu={(event) => {
        event.preventDefault()
        event.stopPropagation()
      }}
      className="msg-menu scrollbar-thin fixed z-40 w-52 overflow-y-auto rounded-xl border p-1 text-small shadow-lg"
      style={{
        backgroundColor: 'var(--surface-raised)',
        borderColor: 'var(--border-subtle)',
        color: 'var(--text-primary)',
      }}
    >
      {canReact && (
        <div className="flex justify-between px-1 pb-1" aria-label="واکنش">
          {REACTIONS.map((emoji) => (
            <button
              key={emoji}
              type="button"
              role="menuitem"
              aria-label={`واکنش ${emoji}`}
              onClick={run(() => actions.onReact(emoji))}
              className="flex h-8 w-8 items-center justify-center rounded-lg text-base hover:bg-[var(--surface-sunken)]"
            >
              {emoji}
            </button>
          ))}
        </div>
      )}

      {live && <Item icon={Reply} label="پاسخ" onClick={run(actions.onReply)} />}
      {live && message.body && <Item icon={Copy} label="کپی" onClick={run(actions.onCopy)} />}
      {message.canForward && message.id > 0 && (
        <Item icon={ForwardIcon} label="هدایت" onClick={run(actions.onForward)} />
      )}
      {live && message.attachment && (
        <Item icon={Download} label="دانلود" onClick={run(actions.onDownload)} />
      )}
      {message.canEdit && <Item icon={Pencil} label="ویرایش" onClick={run(actions.onEdit)} />}
      {message.canPin && live && (!message.isHidden || isAdmin) && (
        <Item
          icon={isPinned ? PinOff : Pin}
          label={isPinned ? 'برداشتن سنجاق' : 'سنجاق'}
          onClick={run(actions.onPin)}
        />
      )}

      {isAdmin && !message.isDeleted && (
        <Item
          icon={message.isHidden ? Eye : EyeOff}
          label={message.isHidden ? 'نمایش برای اعضا' : 'پنهان کردن'}
          onClick={run(actions.onHide)}
        />
      )}
      {message.canDelete && (
        <Item icon={Trash2} label="حذف" danger onClick={run(actions.onDelete)} />
      )}
    </div>,
    document.body,
  )
}

/** پیکانِ «هدایت»، قرینه‌ی «پاسخ» مثلِ تلگرام؛ درون‌خطی به همان دلیلِ `CameraIcon` در `HoldRecorder` */
function ForwardIcon({ size = 14 }: { size?: number | string }) {
  return (
    <svg
      width={size}
      height={size}
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="2"
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden="true"
    >
      <path d="m15 17 5-5-5-5" />
      <path d="M4 18v-2a4 4 0 0 1 4-4h12" />
    </svg>
  )
}

function Item({
  icon: Icon,
  label,
  onClick,
  danger = false,
}: {
  icon: typeof Reply | typeof ForwardIcon
  label: string
  onClick: () => void
  danger?: boolean
}) {
  return (
    <button
      type="button"
      role="menuitem"
      onClick={onClick}
      className="flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-right hover:bg-[var(--surface-sunken)] focus:bg-[var(--surface-sunken)] focus:outline-none"
      style={danger ? { color: 'var(--color-danger)' } : undefined}
    >
      <Icon size={14} aria-hidden="true" />
      {label}
    </button>
  )
}
