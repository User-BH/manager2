import { Check } from 'lucide-react'
import { formatMoney, formatNumber } from '@/shared/lib/format'
import {
  PLAN_FEATURES,
  PLAN_TAGLINE,
  RIALS,
  planPrice,
  type ComplexTypeKey,
  type PlanTierKey,
} from './planCopy'

/**
 * کارت‌های پلن و مدتِ تعرفه‌ی واحدمحور — مشترکِ جادوی خریدِ اولیه (۱۶/۲) و «تنظیماتِ اشتراک» ِ مدیر (۱۶/۳). سند می‌گوید
 * کارت‌های تمدید و خریدِ پلنِ جدید «دقیقاً مثلِ کارت‌های داشبوردِ اولیه»‌اند؛ پس یک نسخه، نه دو. مبلغ‌ها فقط نمایش‌اند
 * و از سرور (`UnitPricing`) می‌آیند.
 */

export interface Quote {
  months: number
  listAmount: number
  discountPercent: number
  amount: number
}

export interface PlanQuotes {
  slug: string
  tier: PlanTierKey
  name: string
  unitPrice: number
  quotes: Quote[]
}

export function monthsLabel(months: number): string {
  return `${formatNumber(months)} ماهه`
}

export function csrfToken(): string {
  return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
}

interface PlanCardGridProps {
  plans: PlanQuotes[]
  type: ComplexTypeKey
  selectedSlug: string | null
  onPick: (plan: PlanQuotes) => void
}

export function PlanCardGrid({ plans, type, selectedSlug, onPick }: PlanCardGridProps) {
  return (
    <div className="grid gap-4 lg:grid-cols-3">
      {plans.map((option) => (
        <article
          key={option.slug}
          aria-label={`پلن ${option.name}`}
          className="flex flex-col gap-3 rounded-2xl border p-5"
          style={{
            borderColor:
              selectedSlug === option.slug ? 'var(--color-brand-500)' : 'var(--border-default)',
            backgroundColor: 'var(--surface-base)',
          }}
        >
          <div>
            <h3 className="text-base font-extrabold" style={{ color: 'var(--text-primary)' }}>
              {option.name}
            </h3>
            <p className="mt-1 text-[12.5px] leading-6" style={{ color: 'var(--text-secondary)' }}>
              {PLAN_TAGLINE[option.tier]}
            </p>
          </div>
          <p className="text-[13px]" style={{ color: 'var(--text-secondary)' }}>
            <span
              className="text-xl font-extrabold tabular-nums"
              style={{ color: 'var(--text-primary)' }}
            >
              {formatMoney(option.unitPrice * RIALS)}
            </span>{' '}
            ریال، به ازای هر واحد برای هر ماه
          </p>
          <ul
            className="flex flex-1 flex-col gap-1.5 text-[13px] leading-6"
            style={{ color: 'var(--text-primary)' }}
          >
            {PLAN_FEATURES[type][option.tier].map((feature) => (
              <li key={feature} className="flex items-start gap-2">
                <Check
                  size={15}
                  className="mt-1 shrink-0"
                  style={{ color: 'var(--color-brand-600)' }}
                />
                {feature}
              </li>
            ))}
          </ul>
          <button
            type="button"
            onClick={() => onPick(option)}
            className="rounded-xl px-4 py-2.5 text-sm font-bold text-white"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            انتخاب پلن {option.name}
          </button>
        </article>
      ))}
    </div>
  )
}

interface DurationGridProps {
  quotes: Quote[]
  selectedMonths: number | null
  onPick: (quote: Quote) => void
}

export function DurationGrid({ quotes, selectedMonths, onPick }: DurationGridProps) {
  return (
    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
      {quotes.map((option) => (
        <button
          key={option.months}
          type="button"
          aria-pressed={selectedMonths === option.months}
          aria-label={`اشتراک ${monthsLabel(option.months)}: ${planPrice(option.amount)}`}
          onClick={() => onPick(option)}
          className="flex flex-col items-start gap-1.5 rounded-2xl border p-5 text-start hover:border-(--color-brand-500)"
          style={{ borderColor: 'var(--border-default)', backgroundColor: 'var(--surface-base)' }}
        >
          <span className="flex w-full items-center justify-between gap-2">
            <span className="text-base font-extrabold" style={{ color: 'var(--text-primary)' }}>
              {monthsLabel(option.months)}
            </span>
            {option.discountPercent > 0 ? (
              <span
                className="rounded-full px-2.5 py-0.5 text-[11.5px] font-bold"
                style={{
                  backgroundColor: 'color-mix(in srgb, var(--color-brand-500) 14%, transparent)',
                  color: 'var(--color-brand-700)',
                }}
              >
                {formatNumber(option.discountPercent)}٪ تخفیف
              </span>
            ) : (
              <span className="text-[11.5px]" style={{ color: 'var(--text-tertiary)' }}>
                بدون تخفیف
              </span>
            )}
          </span>
          {option.discountPercent > 0 && (
            <span
              className="text-[12.5px] tabular-nums line-through"
              style={{ color: 'var(--text-tertiary)' }}
            >
              {planPrice(option.listAmount)}
            </span>
          )}
          <span
            className="text-lg font-extrabold tabular-nums"
            style={{ color: 'var(--text-primary)' }}
          >
            {planPrice(option.amount)}
          </span>
        </button>
      ))}
    </div>
  )
}
