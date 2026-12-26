import { useEffect, useRef } from 'react'
import { createPortal } from 'react-dom'
import { AnimatePresence, motion } from 'framer-motion'
import { CalendarDays, Paperclip, X, type LucideIcon } from 'lucide-react'
import { useFocusTrap } from '@/shared/hooks/useFocusTrap'
import { formatNumber } from '@/shared/lib/format'
import { FileGallery } from '../communityParts'
import type { RuleEntry } from './rulesData'

export interface Reading {
  entry: RuleEntry
  /** زمینه‌ی همان کارتی که کلیک شد (`scene-board-*`) */
  tone: number
  icon: LucideIcon
  kind: 'قانون' | 'پست'
}

/**
 * یک قانون یا پست، تمام‌صفحه («جزئیات ۲»، بندِ ۶): متن و همه‌ی فایل‌ها با اسکرولِ عمودی. دکمه‌ی بستن در گوشه‌ی بالا راست ثابت
 * است و Escape هم می‌بندد؛ فوکوس به همان کارت برمی‌گردد. مثلِ `Modal` بیرون از کارت رسم می‌شود تا `transform` ِ کارت `fixed` را
 * به خودش نبندد.
 */
export function EntryReader({
  reading,
  onClose,
}: {
  reading: Reading | null
  onClose: () => void
}) {
  const panel = useRef<HTMLDivElement>(null)
  const open = reading !== null
  useFocusTrap(panel, open)

  useEffect(() => {
    if (!open) return
    const onKey = (event: KeyboardEvent) => event.key === 'Escape' && onClose()
    document.addEventListener('keydown', onKey)
    const overflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    return () => {
      document.removeEventListener('keydown', onKey)
      document.body.style.overflow = overflow
    }
  }, [open, onClose])

  return createPortal(
    <AnimatePresence>
      {reading && (
        <motion.div
          key="reader"
          ref={panel}
          role="dialog"
          aria-modal="true"
          aria-label={reading.entry.title}
          initial={{ opacity: 0, y: 32 }}
          animate={{ opacity: 1, y: 0 }}
          exit={{ opacity: 0, y: 32 }}
          transition={{ duration: 0.35, ease: [0.22, 1, 0.36, 1] }}
          className="fixed inset-0 z-50 flex flex-col"
          style={{ backgroundColor: 'var(--surface-base)' }}
        >
          <button
            type="button"
            onClick={onClose}
            aria-label="بستن"
            className="absolute right-4 z-20 flex h-11 w-11 items-center justify-center rounded-full bg-black/40 text-white shadow-lg backdrop-blur transition-colors"
            style={{ top: 'max(1rem, env(safe-area-inset-top))' }}
          >
            <X size={21} />
          </button>
          <Content {...reading} />
        </motion.div>
      )}
    </AnimatePresence>,
    document.getElementById('main-content') ?? document.body,
  )
}

function Content({ entry, tone, icon: Icon, kind }: Reading) {
  return (
    <article
      className="scrollbar-thin min-h-0 flex-1 overflow-y-auto"
      style={{ overscrollBehavior: 'contain' }}
    >
      <header
        className={`scene scene-board-${tone} relative overflow-hidden px-5 py-20 text-white sm:px-10`}
      >
        <span
          aria-hidden="true"
          className="absolute -left-10 -top-14 h-64 w-64 rounded-full bg-white/10"
        />
        <Icon
          aria-hidden="true"
          size={150}
          strokeWidth={1}
          className="absolute -bottom-1 left-4 text-white/10"
        />
        <div className="relative mx-auto flex w-full max-w-3xl flex-col gap-3">
          <span className="w-fit rounded-full bg-white/20 px-3 py-1 text-tiny font-bold">
            {kind}
          </span>
          <h2 className="text-2xl font-black leading-relaxed break-words sm:text-4xl">
            {entry.title}
          </h2>
          <p className="flex flex-wrap items-center gap-x-4 gap-y-1 text-small text-white/85">
            {entry.publishedAt && (
              <span className="flex items-center gap-1.5">
                <CalendarDays size={14} />
                {entry.publishedAt}
              </span>
            )}
            {entry.files.length > 0 && (
              <span className="flex items-center gap-1.5">
                <Paperclip size={14} />
                {`${formatNumber(entry.files.length)} فایل`}
              </span>
            )}
          </p>
        </div>
      </header>

      <div
        className="mx-auto flex w-full max-w-3xl flex-col gap-8 px-5 py-8 sm:px-10"
        style={{ paddingBottom: 'max(3rem, env(safe-area-inset-bottom))' }}
      >
        <p
          className="whitespace-pre-line text-reading leading-8 break-words"
          style={{ color: 'var(--text-primary)' }}
        >
          {entry.body}
        </p>
        {entry.files.length > 0 && <FileGallery files={entry.files} />}
      </div>
    </article>
  )
}
