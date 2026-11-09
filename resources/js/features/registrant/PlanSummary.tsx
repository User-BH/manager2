import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { ArrowLeft, Check, Clock } from 'lucide-react'
import { api } from '@/shared/lib/api'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { ErrorState } from '@/shared/ui/PageState'
import type { AccountSettingsResponse, PlanCard, PlanComplexType } from '@/shared/ui/plans/types'

const TYPE_LABELS: Record<PlanComplexType, string> = { residential: 'مسکونی', commercial: 'تجاری' }

/**
 * کارت‌های پلن در داشبوردِ اولیه (۱۴/۱۰؛ سندِ اولیه ۷). همه‌چیز از کاتالوگِ سرور است و رابط نه قیمتی می‌سازد نه
 * قابلیتی. خرید همان جادوگرِ «حساب و اشتراک» است، با پرداختِ آنلاین و اعتبارسنجیِ سرور؛ این‌جا فقط پیوندِ آن با
 * پلنِ انتخاب‌شده است و آن شناسه هیچ اختیاری نمی‌دهد. فقط قابلیت‌های canonical ِ کاتالوگ فهرست می‌شوند؛ متنِ آزادِ
 * قدیمیِ `features` در این خلاصه تکراری می‌ساخت.
 */
export function PlanSummary() {
  const { data, isLoading, error, refetch } = useQuery({
    queryKey: queryKeys.subscription.all(),
    queryFn: ({ signal }) => api<AccountSettingsResponse>('/subscription', { signal }),
  })
  const [picked, setPicked] = useState<PlanComplexType | null>(null)

  if (isLoading) return <CardListSkeleton items={1} />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />

  const catalog = data?.catalog ?? {}
  const cardsOf = (type: PlanComplexType) =>
    (catalog[type] ?? []).filter((plan) => plan.prices.length > 0)
  const types = (['residential', 'commercial'] as const).filter((t) => cardsOf(t).length > 0)
  if (types.length === 0) return null
  const type = picked && types.includes(picked) ? picked : types[0]

  return (
    <section aria-labelledby="plan-summary" className="flex flex-col gap-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2
          id="plan-summary"
          className="text-sm font-bold"
          style={{ color: 'var(--text-primary)' }}
        >
          پلن‌های ساختِ مجتمع
        </h2>
        {types.length > 1 && (
          <div className="flex gap-1.5" role="group" aria-label="نوعِ مجتمعِ پلن‌ها">
            {types.map((option) => (
              <button
                key={option}
                type="button"
                aria-pressed={option === type}
                onClick={() => setPicked(option)}
                className="rounded-xl border px-3 py-1.5 text-small font-semibold"
                style={{
                  borderColor: option === type ? 'var(--color-brand-500)' : 'var(--border-default)',
                  color: option === type ? 'var(--color-brand-600)' : 'var(--text-secondary)',
                }}
              >
                {TYPE_LABELS[option]}
              </button>
            ))}
          </div>
        )}
      </div>
      <div className="grid gap-4 lg:grid-cols-3">
        {cardsOf(type).map((plan) => (
          <PlanSummaryCard key={plan.slug} plan={plan} type={type} />
        ))}
      </div>
    </section>
  )
}

function PlanSummaryCard({ plan, type }: { plan: PlanCard; type: PlanComplexType }) {
  const cheapest = plan.prices[0]

  return (
    <article
      className="relative flex flex-col gap-3 rounded-2xl border p-4"
      style={{ borderColor: 'var(--border-default)', backgroundColor: 'var(--surface-base)' }}
    >
      {plan.badge && (
        <span
          className="absolute -top-3 start-5 rounded-full px-3 py-0.5 text-tiny font-bold text-white"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {plan.badge}
        </span>
      )}
      <div>
        <h3 className="text-sm font-bold" style={{ color: 'var(--text-primary)' }}>
          {plan.tagline ? `${plan.tierLabel} — ${plan.tagline}` : plan.tierLabel}
        </h3>
        <p className="mt-0.5 text-small" style={{ color: 'var(--text-tertiary)' }}>
          {plan.name}
        </p>
        {plan.description && (
          <p className="mt-1.5 text-body leading-6" style={{ color: 'var(--text-secondary)' }}>
            {plan.description}
          </p>
        )}
      </div>

      <ul
        className="flex flex-col gap-1.5 text-small"
        aria-label={`امکاناتِ پلنِ ${plan.tierLabel}`}
      >
        {plan.capabilities.map((line) => (
          <li
            key={line}
            className="flex items-start gap-2"
            style={{ color: 'var(--text-primary)' }}
          >
            <Check
              size={14}
              className="mt-0.5 shrink-0"
              style={{ color: 'var(--state-success)' }}
            />
            {line}
          </li>
        ))}
      </ul>

      {/* قابلیتِ ساخته‌نشده هرگز فعال نشان داده نمی‌شود (سندِ اولیه ۷.۱) */}
      {(plan.upcoming ?? []).length > 0 && (
        <ul
          className="flex flex-col gap-1.5 text-small"
          aria-label="به‌زودی در همین پلن"
          style={{ color: 'var(--text-tertiary)' }}
        >
          {(plan.upcoming ?? []).map((line) => (
            <li key={line} className="flex items-start gap-2">
              <Clock size={14} className="mt-0.5 shrink-0" />
              {line} (به‌زودی)
            </li>
          ))}
        </ul>
      )}

      <p className="mt-auto text-small" style={{ color: 'var(--text-tertiary)' }}>
        از{' '}
        <strong className="text-sm" style={{ color: 'var(--text-primary)' }}>
          {cheapest.priceLabel}
        </strong>{' '}
        تومان برای {formatNumber(cheapest.months)} ماه
      </p>
      <Link
        to={`/create-complex?type=${type}&plan=${encodeURIComponent(plan.slug)}`}
        className="inline-flex items-center gap-1.5 text-small font-bold"
        style={{ color: 'var(--color-brand-500)' }}
        aria-label={`خریدِ پلنِ ${plan.tierLabel}`}
      >
        ادامه‌ی خرید
        <ArrowLeft size={14} />
      </Link>
    </article>
  )
}
