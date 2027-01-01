import { useState } from 'react'
import { createPortal } from 'react-dom'
import type { GalleryItem } from '@/shared/constants/images'

/** نیمِ پهنای بیشترین تولتیپ؛ نزدیکِ لبه‌ی صفحه از آن بیرون نمی‌زند */
const LABEL_HALF_PX = 110

interface Label {
  title: string
  x: number
  y: number
}

/**
 * بندانگشتی‌های پایینِ پنجره‌ی «تور پنل» («جزئیات ۸»، بندِ ۴). تصویرها زمینه‌ی سفید دارند و به هم می‌چسبیدند: هر کدام بوردر و فاصله‌ی
 * خودش را دارد و عنوانش با هاور یا فوکوس همان لحظه بالای آن می‌آید.
 *
 * تولتیپ در `body` است، نه کنارِ تصویر: پنلِ متن اسکرول دارد و هر چیزِ بیرون‌زده را می‌برید.
 */
export function TourThumbs({
  items,
  index,
  onPick,
}: {
  items: GalleryItem[]
  index: number
  onPick: (index: number) => void
}) {
  const [label, setLabel] = useState<Label | null>(null)

  function show(title: string, target: HTMLElement) {
    const rect = target.getBoundingClientRect()
    const center = rect.left + rect.width / 2
    setLabel({
      title,
      x: Math.min(Math.max(center, LABEL_HALF_PX), window.innerWidth - LABEL_HALF_PX),
      y: rect.top - 8,
    })
  }

  return (
    <div
      data-tour-thumbs=""
      className="mt-auto grid grid-cols-[repeat(auto-fill,minmax(3rem,1fr))] gap-3 pt-7"
    >
      {items.map((thumb, thumbIndex) => {
        const active = thumbIndex === index
        return (
          <button
            key={thumb.src}
            type="button"
            onClick={() => onPick(thumbIndex)}
            onMouseEnter={(event) => show(thumb.title, event.currentTarget)}
            onMouseLeave={() => setLabel(null)}
            onFocus={(event) => show(thumb.title, event.currentTarget)}
            onBlur={() => setLabel(null)}
            aria-label={thumb.title}
            aria-current={active ? 'true' : undefined}
            className="aspect-[4/5] overflow-hidden rounded-lg border-2 shadow-sm transition-transform duration-200 hover:scale-110"
            style={{
              borderColor: active
                ? 'var(--color-brand-500)'
                : 'color-mix(in srgb, var(--text-primary) 32%, transparent)',
              boxShadow: active
                ? '0 0 0 3px color-mix(in srgb, var(--color-brand-500) 30%, transparent)'
                : undefined,
            }}
          >
            <img
              src={thumb.src}
              alt=""
              width={800}
              height={1000}
              loading="lazy"
              decoding="async"
              className="h-full w-full object-cover"
            />
          </button>
        )
      })}

      {label &&
        createPortal(
          <span
            role="tooltip"
            dir="rtl"
            className="pointer-events-none fixed z-[110] max-w-[13.5rem] -translate-x-1/2 -translate-y-full rounded-lg px-2.5 py-1 text-center text-xs font-semibold shadow-lg"
            style={{
              left: label.x,
              top: label.y,
              backgroundColor: 'var(--text-primary)',
              color: 'var(--surface-base)',
            }}
          >
            {label.title}
          </span>,
          document.body,
        )}
    </div>
  )
}
