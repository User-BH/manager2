import type { ReactNode } from 'react'
import { motion } from 'framer-motion'
import { Link } from 'react-router-dom'
import { ArrowLeft, Loader2, type LucideIcon } from 'lucide-react'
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
      className={cn('rounded-2xl border p-5', className)}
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
          <Link
            to={card.to}
            className="group flex h-full items-start gap-4 rounded-3xl border p-5 transition-[transform,border-color] duration-200 hover:-translate-y-0.5 hover:border-[var(--color-brand-500)]"
            style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
          >
            <span
              className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl text-white"
              style={{ backgroundColor: 'var(--color-brand-500)' }}
            >
              <card.icon size={22} />
            </span>
            <span className="min-w-0 flex-1">
              <span
                className="flex items-center justify-between gap-2 text-body font-bold"
                style={{ color: 'var(--text-primary)' }}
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
                {card.text}
              </span>
            </span>
          </Link>
        </motion.li>
      ))}
    </ul>
  )
}

/** انتهای جدولِ «infinite scroll» (`useInfiniteList`): نشانه‌ای که دیده‌شدنش صفحه‌ی بعد را می‌آورد */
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
        <p role="status" className="flex justify-center py-4">
          <Loader2
            size={18}
            className="animate-spin"
            aria-label="در حال بارگذاری"
            style={{ color: 'var(--color-brand-500)' }}
          />
        </p>
      )}
    </>
  )
}
