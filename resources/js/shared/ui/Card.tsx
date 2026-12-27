import type { ReactNode } from 'react'
import { motion } from 'framer-motion'
import { Link } from 'react-router-dom'
import { ArrowLeft, FileText, Loader2, Lock, Printer, type LucideIcon } from 'lucide-react'
import { cn } from '@/shared/lib/cn'

interface CardProps {
  title?: string
  subtitle?: string
  actions?: ReactNode
  children: ReactNode
  className?: string
  /** تاخیر ورود انیمیشن، برای اینکه کارت‌ها پشت سر هم ظاهر شوند */
  delay?: number
}

/** کارت پایه‌ی داشبورد — همان سطوح و مرزهای پالت صفحه‌ی اصلی. */
export function Card({ title, subtitle, actions, children, className, delay = 0 }: CardProps) {
  return (
    <motion.section
      initial={{ opacity: 0, y: 12 }}
      animate={{ opacity: 1, y: 0 }}
      transition={{ duration: 0.35, delay, ease: [0.22, 1, 0.36, 1] }}
      className={cn('card-glow rounded-2xl border p-5', className)}
      style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
    >
      {(title || actions) && (
        <header className="mb-4 flex items-start justify-between gap-3">
          <div>
            {title && (
              <h2 className="text-[15px] font-bold" style={{ color: 'var(--text-primary)' }}>
                {title}
              </h2>
            )}
            {subtitle && (
              <p className="mt-0.5 text-xs" style={{ color: 'var(--text-tertiary)' }}>
                {subtitle}
              </p>
            )}
          </div>
          {actions && <div className="shrink-0">{actions}</div>}
        </header>
      )}

      {children}
    </motion.section>
  )
}

/** سربرگِ صفحه: عنوان در راست، «بازگشت» و دکمه‌های صفحه در گوشه‌ی چپِ بالا (سندهای مرحلهٔ ۱۶) */
export function PageHeader({
  title,
  text,
  back,
  children,
}: {
  title: string
  text?: ReactNode
  /** نشانیِ گامِ قبلی */
  back?: string
  children?: ReactNode
}) {
  return (
    <header className="no-print flex flex-wrap items-start justify-between gap-3">
      <div className="min-w-0">
        <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
          {title}
        </h1>
        {text && (
          <p className="mt-1 text-small leading-6" style={{ color: 'var(--text-tertiary)' }}>
            {text}
          </p>
        )}
      </div>
      {(back || children) && (
        <div className="flex flex-wrap items-center gap-2">
          {children}
          {back && (
            <Link
              to={back}
              className="flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-small font-semibold"
              style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
            >
              بازگشت
              <ArrowLeft size={15} />
            </Link>
          )}
        </div>
      )}
    </header>
  )
}

export interface SectionCard {
  to: string
  icon: LucideIcon
  title: string
  text: string
  /** نشانِ گوشه، مثلاً شمارِ درخواست‌های در انتظار */
  badge?: string
  /** دلیلِ بسته‌بودن: کارت دیده می‌شود ولی باز نمی‌شود (واحدی که مدیر این کار را به او نسپرده) */
  disabled?: string
}

/** کارت‌هایی که یک آیتمِ منو را به چند صفحه باز می‌کنند (سندها: «این آیتم شامل دو کارت می‌باشد») */
export function SectionCards({ cards }: { cards: SectionCard[] }) {
  return (
    <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
      {cards.map((card, index) => (
        <motion.li
          key={card.to}
          initial={{ opacity: 0, y: 14 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.35, delay: index * 0.06, ease: [0.22, 1, 0.36, 1] }}
        >
          {card.disabled ? (
            <div
              aria-disabled="true"
              className="flex h-full items-start gap-4 rounded-3xl border border-dashed p-5"
              style={{
                borderColor: 'var(--border-default)',
                backgroundColor: 'var(--surface-sunken)',
              }}
            >
              <CardFace card={card} />
            </div>
          ) : (
            <Link
              to={card.to}
              className="group flex h-full items-start gap-4 rounded-3xl border p-5 card-lift"
              style={{
                borderColor: 'var(--border-subtle)',
                backgroundColor: 'var(--surface-base)',
              }}
            >
              <CardFace card={card} />
            </Link>
          )}
        </motion.li>
      ))}
    </ul>
  )
}

function CardFace({ card }: { card: SectionCard }) {
  const Icon = card.disabled ? Lock : card.icon
  return (
    <>
      <span
        className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl text-white"
        style={{
          backgroundColor: card.disabled ? 'var(--text-tertiary)' : 'var(--color-brand-500)',
        }}
      >
        <Icon size={22} />
      </span>
      <span className="min-w-0 flex-1">
        <span
          className="flex items-center justify-between gap-2 text-body font-bold"
          style={{ color: card.disabled ? 'var(--text-secondary)' : 'var(--text-primary)' }}
        >
          {card.title}
          {card.badge && (
            <span
              className="rounded-full px-2 py-0.5 text-tiny text-white"
              style={{ backgroundColor: 'var(--color-danger)' }}
            >
              {card.badge}
            </span>
          )}
        </span>
        <span
          className="mt-1.5 block text-small leading-6"
          style={{ color: 'var(--text-tertiary)' }}
        >
          {card.disabled ?? card.text}
        </span>
      </span>
    </>
  )
}

/**
 * قابِ جدولِ بلند («جزئیات ۳»، بندِ ۱۳): فقط ردیف‌ها اسکرول می‌خورند؛ سرستون‌ها می‌چسبند و جست‌وجو و دکمه‌های بالای جدول سرِ
 * جایشان می‌مانند. با کیبورد هم اسکرول می‌شود.
 */
export function TableRegion({
  label,
  list,
  children,
}: {
  label: string
  /** جدولِ «infinite scroll»: نتیجه‌ی `useInfiniteList` */
  list?: { sentinel: (element: HTMLElement | null) => void; isLoadingMore: boolean }
  children: ReactNode
}) {
  return (
    // Safari ناحیه‌ی اسکرول را خودش با کیبورد دسترس‌پذیر نمی‌کند
    // eslint-disable-next-line jsx-a11y/no-noninteractive-tabindex
    <div role="region" aria-label={label} tabIndex={0} className="table-region scrollbar-thin">
      {children}
      {list && <ListEnd sentinel={list.sentinel} loading={list.isLoadingMore} />}
    </div>
  )
}

/** انتهای فهرستِ «infinite scroll» (`useInfiniteList`): نشانه‌ای که دیده‌شدنش صفحه‌ی بعد را می‌آورد */
export function ListEnd({
  sentinel,
  loading,
}: {
  sentinel: (element: HTMLElement | null) => void
  loading: boolean
}) {
  return (
    <>
      <div ref={sentinel} aria-hidden className="h-px" />
      {loading && (
        <div role="status" aria-label="در حال بارگذاری" className="flex flex-col gap-2.5 py-3">
          {[92, 100, 84].map((width) => (
            <span
              key={width}
              aria-hidden
              className="shimmer block h-9 rounded-xl"
              style={{ width: `${width}%` }}
            />
          ))}
          <span
            className="flex items-center justify-center gap-2 text-small"
            style={{ color: 'var(--text-tertiary)' }}
          >
            <Loader2
              size={15}
              className="animate-spin"
              style={{ color: 'var(--color-brand-500)' }}
            />
            ردیف‌های بیشتر می‌آید…
          </span>
        </div>
      )}
    </>
  )
}

export interface ExportLink {
  label: string
  href: string
}

/**
 * نوارِ خروجی و چاپ (R28).
 *
 * ─── چرا لینکِ ساده و نه fetch ─────────────────────────────────────────────
 * مسیرهای PDF روی گروهِ `web` هستند و نشستِ کوکی احراز هویت‌شان می‌کند، پس
 * یک `<a>` معمولی کافی است. با `fetch` باید blob و object URL می‌ساختیم و
 * بعد آزادش می‌کردیم — کدِ بیشتر برای همان نتیجه، به‌علاوه‌ی نگه‌داشتنِ کلِ
 * فایل در حافظه.
 *
 * ─── چرا `window.print` و نه یک صفحه‌ی چاپیِ جدا ───────────────────────────
 * قواعدِ `@media print` در `app.css` همین صفحه را برای کاغذ آماده می‌کنند؛
 * صفحه‌ی دومی یعنی دو جا باید هم‌زمان به‌روز بماند.
 */
export function ExportBar({
  links = [],
  children,
  onPrint,
}: {
  links?: ExportLink[]
  children?: ReactNode
  /** اگر داده شود جای `window.print` می‌نشیند؛ برای صفحه‌هایی که پیش از چاپ کاری دارند. */
  onPrint?: () => void
}) {
  return (
    // خودِ نوار هرگز چاپ نمی‌شود — دکمه‌ی «چاپ» روی کاغذ بی‌معناست
    <div className="no-print flex flex-wrap items-center gap-2">
      {links.map((link) => (
        <a
          key={link.href}
          href={link.href}
          className="flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-[12.5px] transition-colors"
          style={{ borderColor: 'var(--border-subtle)', color: 'var(--text-secondary)' }}
        >
          <FileText size={13} />
          {link.label}
        </a>
      ))}

      {children}

      <button
        type="button"
        onClick={() => (onPrint ? onPrint() : window.print())}
        className="flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-[12.5px] transition-colors"
        style={{ borderColor: 'var(--border-subtle)', color: 'var(--text-secondary)' }}
      >
        <Printer size={13} />
        چاپ
      </button>
    </div>
  )
}
