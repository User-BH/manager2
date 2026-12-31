import { useEffect, useState } from 'react'
import { ArrowLeft, ArrowRight } from 'lucide-react'
import { panelTourItems } from '@/shared/constants/panelTour'
import { formatNumber } from '@/shared/lib/format'

const NEXT_MS = 6000

/**
 * تورِ تصویریِ صفحه‌ی دمو («جزئیات ۷»، بندِ ۹): تا وقتی ویدیو نیست، همان عکس‌های واقعیِ داشبورد یکی‌یکی با توضیحشان. با نشانگر، فوکوس یا
 * «کاهشِ حرکت» خودش جلو نمی‌رود.
 */
export function DemoTour() {
  const [index, setIndex] = useState(0)
  const [paused, setPaused] = useState(
    () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false,
  )
  const count = panelTourItems.length
  const move = (step: number) => setIndex((i) => (i + step + count) % count)

  useEffect(() => {
    if (paused) return
    const timer = setInterval(() => setIndex((i) => (i + 1) % count), NEXT_MS)
    return () => clearInterval(timer)
  }, [paused, count])

  const slide = panelTourItems[index]

  return (
    <section
      aria-label="تور تصویری داشبورد"
      onMouseEnter={() => setPaused(true)}
      onFocus={() => setPaused(true)}
      className="grid items-center gap-6 overflow-hidden rounded-3xl border p-5 sm:p-8 md:grid-cols-[minmax(0,1fr)_auto]"
      style={{
        borderColor: 'var(--border-subtle)',
        background:
          'linear-gradient(130deg, color-mix(in srgb, var(--color-brand-500) 14%, transparent), transparent 70%)',
        backgroundColor: 'var(--surface-base)',
      }}
    >
      <div className="order-2 md:order-1 md:min-h-[15rem]">
        <p className="flex flex-wrap gap-2">
          {slide.tags.map((tag) => (
            <span
              key={tag}
              className="rounded-full px-2.5 py-1 text-tiny font-semibold"
              style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
            >
              {tag}
            </span>
          ))}
        </p>
        <h2
          className="mt-3 text-xl font-extrabold sm:text-2xl"
          style={{ color: 'var(--text-primary)' }}
        >
          {slide.title}
        </h2>
        <p
          className="mt-3 min-h-[7rem] max-w-xl text-body leading-8"
          style={{ color: 'var(--text-secondary)' }}
        >
          {slide.description}
        </p>
        <div className="mt-4 flex items-center gap-3">
          {[
            { label: 'بخش قبلی', step: -1, Icon: ArrowRight },
            { label: 'بخش بعدی', step: 1, Icon: ArrowLeft },
          ].map(({ label, step, Icon }) => (
            <button
              key={label}
              type="button"
              aria-label={label}
              onClick={() => move(step)}
              className="flex h-11 w-11 items-center justify-center rounded-xl border"
              style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
            >
              <Icon size={18} />
            </button>
          ))}
          <span className="text-small tabular-nums" style={{ color: 'var(--text-tertiary)' }}>
            {formatNumber(index + 1)} از {formatNumber(count)}
          </span>
        </div>
      </div>
      <img
        key={slide.src}
        src={slide.src}
        alt={`${slide.title} در داشبورد ساکنا`}
        width={800}
        height={1000}
        fetchPriority="high"
        className="order-1 mx-auto aspect-[4/5] w-full max-w-[21rem] rounded-2xl border object-cover shadow-xl md:order-2"
        style={{ borderColor: 'var(--border-subtle)' }}
      />
    </section>
  )
}
