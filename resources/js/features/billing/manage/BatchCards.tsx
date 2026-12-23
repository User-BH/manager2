import type { ReactNode } from 'react'
import { Link } from 'react-router-dom'
import { motion } from 'framer-motion'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { ListEnd } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { api } from '@/shared/lib/api'
import { formatMoney, formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { PaidMeter, type BatchCard, type BatchList } from '../billParts'

/**
 * قبض‌های صادرشده‌ی یک ماه به شکلِ کارت (۱۶/۸؛ سندِ «مدیر»، مالی ۲): نام، شمارِ پرداخت‌کنندگان، تاریخِ صدور. خودِ کارت
 * به پیگیریِ پرداخت می‌رود؛ `actions` دکمه‌های صفحه‌ی «قبوض و شارژ» است.
 */
export function BatchCards({
  period,
  actions,
}: {
  period: string
  actions?: (batch: BatchCard) => ReactNode
}) {
  const list = useInfiniteList<BatchCard, BatchList>(
    queryKeys.bills.batches(period),
    (page, signal) => api<BatchList>(`/bill-batches?period=${period}&page=${page}`, { signal }),
    (batch) => batch.id,
  )

  if (list.isLoading) return <TableSkeleton rows={3} columns={3} />
  if (list.error) return <ErrorState error={list.error} onRetry={() => void list.refetch()} />
  if (list.rows.length === 0)
    return (
      <EmptyState
        message={`برای ${list.first?.periodLabel ?? 'این ماه'} قبضی صادر نشده است.`}
        hint="قبض‌ها را از «قبوض و شارژ» صادر کنید."
      />
    )

  return (
    <>
      <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        {list.rows.map((batch, index) => (
          <motion.li
            key={batch.id}
            initial={{ opacity: 0, y: 14 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.35, delay: Math.min(index * 0.05, 0.3) }}
            className="flex flex-col rounded-3xl border"
            style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
          >
            <Link
              to={`/payments/${batch.id}`}
              className="flex flex-1 flex-col gap-3 p-5"
              style={{ color: 'var(--text-secondary)' }}
            >
              <span className="flex items-start justify-between gap-2">
                <span className="text-body font-bold" style={{ color: 'var(--text-primary)' }}>
                  {batch.name}
                </span>
                {batch.waitingCount > 0 ? (
                  <ToneBadge
                    label={`${formatNumber(batch.waitingCount)} رسید در انتظار`}
                    color="sky"
                  />
                ) : batch.isOverdue ? (
                  <ToneBadge label="مهلت گذشته" color="rose" />
                ) : batch.unpaidCount === 0 ? (
                  <ToneBadge label="همه پرداخت کردند" color="emerald" />
                ) : null}
              </span>
              <span className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                صدور {batch.issuedAt} · مهلت {batch.dueDate} · پرداخت با {batch.payerLabel}
              </span>
              <span
                className="text-reading font-extrabold tabular-nums"
                style={{ color: 'var(--text-primary)' }}
              >
                {formatMoney(batch.totalAmount)}{' '}
                <span className="text-tiny font-normal">{list.first?.currency}</span>
              </span>
              <PaidMeter
                paid={batch.collected}
                total={batch.totalAmount}
                label={`${formatMoney(batch.collected)} از ${formatMoney(batch.totalAmount)} پرداخت شده`}
              />
              <span className="text-small">
                {formatNumber(batch.paidCount)} نفر از {formatNumber(batch.unitsCount)} پرداخت
                کرده‌اند
              </span>
            </Link>
            {actions && (
              <div
                className="flex flex-wrap items-center gap-2 border-t px-5 py-3"
                style={{ borderColor: 'var(--border-subtle)' }}
              >
                {actions(batch)}
              </div>
            )}
          </motion.li>
        ))}
      </ul>
      <ListEnd sentinel={list.sentinel} loading={list.isLoadingMore} />
    </>
  )
}
