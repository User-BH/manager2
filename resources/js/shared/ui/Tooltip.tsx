import { useEffect, useId, useLayoutEffect, useRef, useState, type ReactNode } from 'react'
import { createPortal } from 'react-dom'
import { AnimatePresence, motion } from 'framer-motion'

/**
 * تولتیپِ سفارشی به‌جای `title` پیش‌فرض مرورگر.
 *
 * تولتیپ بومیِ مرورگر با تأخیر می‌آید، استایل‌پذیر نیست و در تم تاریک بد
 * دیده می‌شود. این نسخه با پالت پروژه هماهنگ است، با هاور و فوکوس (برای
 * دسترس‌پذیری) ظاهر می‌شود و انیمیشن نرم دارد.
 *
 * چون این کامپوننت فقط یک لفافه است، `title` را از فرزندش باید برداشت تا
 * تولتیپ بومی و این هم‌زمان نشان داده نشوند.
 *
 * روی `body` رسم می‌شود تا فهرستِ اسکرول‌دار یا لبه‌ی صفحه آن را نبُرد («جزئیات ۴»، بندِ ۱۱).
 */
export function Tooltip({
  label,
  children,
  side = 'bottom',
}: {
  label: string
  children: ReactNode
  side?: 'top' | 'bottom'
}) {
  const [open, setOpen] = useState(false)
  const id = useId()
  const anchor = useRef<HTMLDivElement>(null)
  const box = useRef<HTMLSpanElement>(null)

  const isBottom = side === 'bottom'

  // پیش از رنگ‌آمیزی سرِ جایش می‌نشیند: وسطِ دکمه، ولی همیشه کامل درونِ صفحه
  useLayoutEffect(() => {
    if (!open || !anchor.current || !box.current) return
    const target = anchor.current.getBoundingClientRect()
    const width = box.current.offsetWidth
    const middle = target.left + target.width / 2
    const left = Math.min(Math.max(8, middle - width / 2), window.innerWidth - width - 8)
    box.current.style.left = `${left}px`
    box.current.style.top = isBottom
      ? `${target.bottom + 8}px`
      : `${target.top - box.current.offsetHeight - 8}px`
    box.current.style.setProperty('--arrow', `${middle - left - 4}px`)
  }, [open, isBottom, label])

  useEffect(() => {
    if (!open) return
    const close = () => setOpen(false)
    window.addEventListener('scroll', close, true)
    return () => window.removeEventListener('scroll', close, true)
  }, [open])

  return (
    <div
      ref={anchor}
      className="relative flex"
      onMouseEnter={() => setOpen(true)}
      onMouseLeave={() => setOpen(false)}
      onFocusCapture={() => setOpen(true)}
      onBlurCapture={() => setOpen(false)}
    >
      <div aria-describedby={open ? id : undefined} className="flex">
        {children}
      </div>

      {createPortal(
        <AnimatePresence>
          {open && (
            <motion.span
              ref={box}
              id={id}
              role="tooltip"
              initial={{ opacity: 0, y: isBottom ? -4 : 4, scale: 0.94 }}
              animate={{ opacity: 1, y: 0, scale: 1 }}
              exit={{ opacity: 0, y: isBottom ? -4 : 4, scale: 0.94 }}
              transition={{ duration: 0.15, ease: [0.22, 1, 0.36, 1] }}
              className="pointer-events-none fixed z-50 whitespace-nowrap rounded-lg px-2.5 py-1 text-[11px] font-semibold shadow-lg"
              style={{
                backgroundColor: 'var(--surface-overlay)',
                color: 'var(--text-primary)',
                border: '1px solid var(--border-subtle)',
                boxShadow: 'var(--shadow-ambient)',
              }}
            >
              {label}

              {/* فلشِ کوچک که تولتیپ را به آیکون وصل می‌کند */}
              <span
                className="absolute h-2 w-2"
                style={{
                  left: 'var(--arrow, 50%)',
                  backgroundColor: 'var(--surface-overlay)',
                  borderInlineStart: '1px solid var(--border-subtle)',
                  borderBlockStart: '1px solid var(--border-subtle)',
                  ...(isBottom
                    ? { top: '-4.5px', transform: 'rotate(45deg)' }
                    : { bottom: '-4.5px', transform: 'rotate(225deg)' }),
                }}
              />
            </motion.span>
          )}
        </AnimatePresence>,
        document.body,
      )}
    </div>
  )
}
