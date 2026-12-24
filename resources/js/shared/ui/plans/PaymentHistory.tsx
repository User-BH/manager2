import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'
import { formatNumber } from '@/shared/lib/format'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { Pager } from '@/shared/ui/Pager'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import type { PaymentHistoryResponse } from './types'

/*
 * «تاریخچه‌ی پرداخت‌ها» (۱۳/۶) — مشترکِ مدیر و حسابِ اولیه. جادوگرِ خریدِ قدیمِ همین پوشه (`PlanWizard`) در ۱۶/۳ برداشته
 * شد: خریدِ اولیه `NewComplexWizard` است و تمدید، ویرایشِ واحد و پلنِ جدید «تنظیماتِ اشتراک» (`SubscriptionSettings`).
 */

export const PAYMENT_HISTORY_PATH = '/account/history'

/* ─── تاریخچه‌ی پرداخت‌ها (بندهای ۲۶ تا ۲۸) ─────────────────────────────── */

const STATUS_COLOR: Record<string, string> = {
  active: 'var(--state-success)',
  completed: 'var(--state-success)',
  pending: 'var(--state-info)',
  paid: 'var(--state-info)',
  failed: 'var(--color-danger)',
  // افزایشِ تعدادِ واحد (۱۶/۳) پرداخت و اعمال شد
  applied: 'var(--state-success)',
}

/**
 * «تاریخچه‌ی پرداخت‌ها»: مدیر — همه‌ی خریدهای همین مجتمع؛ حسابِ اولیه — خریدهای خودش. صفحه‌بندیِ سرور (۱۵ در هر صفحه).
 */
export function PaymentHistory() {
  const [page, setPage] = useState(1)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.subscription.history(page),
    queryFn: ({ signal }) =>
      api<PaymentHistoryResponse>(`/subscription/history?page=${page}`, { signal }),
  })

  if (isLoading) return <CardListSkeleton items={4} />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data) return null
  if (data.data.length === 0) {
    return (
      <EmptyState
        message="هنوز خریدی ثبت نشده"
        hint="بعد از اولین خرید، سابقه‌ی خریدها را همین‌جا می‌بینید."
      />
    )
  }

  return (
    <div className="flex flex-col gap-3">
      <ul className="flex flex-col gap-3">
        {data.data.map((row) => (
          <li
            key={row.id}
            className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border p-4 shadow-sm"
            style={{
              borderColor: 'var(--border-default)',
              backgroundColor: 'var(--surface-raised)',
            }}
          >
            <div className="flex flex-col gap-1">
              <p className="text-sm font-extrabold" style={{ color: 'var(--text-primary)' }}>
                {row.kindLabel ? `${row.kindLabel} · ` : ''}
                {row.tierLabel ?? row.planLabel}
                {row.months > 0 ? ` — ${formatNumber(row.months)} ماهه` : ''}
                {row.units ? ` — ${formatNumber(row.units)} واحد` : ''}
              </p>
              <p className="text-small" style={{ color: 'var(--text-tertiary)' }}>
                {row.complexTypeLabel}
                {row.complexName ? ` · ${row.complexName}` : ''} · {row.date} ساعت {row.time}
              </p>
            </div>
            <div className="flex items-center gap-3">
              <span className="text-sm font-bold" style={{ color: 'var(--text-primary)' }}>
                {row.amountLabel} تومان
              </span>
              <span
                className="rounded-full px-2.5 py-1 text-tiny font-bold"
                style={{
                  color: STATUS_COLOR[row.status] ?? 'var(--text-tertiary)',
                  backgroundColor: `color-mix(in srgb, ${STATUS_COLOR[row.status] ?? 'var(--text-tertiary)'} 12%, transparent)`,
                }}
              >
                {row.statusLabel}
              </span>
            </div>
          </li>
        ))}
      </ul>
      <Pager meta={data.meta} onChange={setPage} noun="پرداخت" />
    </div>
  )
}
