import type { ReactNode } from 'react'
import { Link } from 'react-router-dom'
import { motion } from 'framer-motion'
import { Pencil, Trash2 } from 'lucide-react'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { ListEnd } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { useApiAction } from '@/shared/hooks/useAction'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { promptText } from '@/shared/lib/alert'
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
  kind = '',
  history = false,
  actions,
}: {
  period: string
  /** `bill` یا `rent`؛ خالی یعنی هر دو («بررسی پرداخت‌ها») */
  kind?: 'bill' | 'rent' | ''
  /** تاریخچه: قبض‌های حذف‌شده هم می‌آیند، با نشانِ خودشان */
  history?: boolean
  actions?: (batch: BatchCard) => ReactNode
}) {
  const list = useInfiniteList<BatchCard, BatchList>(
    queryKeys.bills.batches(period, kind, history),
    (page, signal) =>
      api<BatchList>(
        `/bill-batches?period=${period}&kind=${kind}&page=${page}${history ? '&with_removed=1' : ''}`,
        { signal },
      ),
    (batch) => batch.id,
  )

  if (list.isLoading) return <TableSkeleton rows={3} columns={3} />
  if (list.error) return <ErrorState error={list.error} onRetry={() => void list.refetch()} />
  if (list.rows.length === 0)
    return (
      <EmptyState
        message={`برای ${list.first?.periodLabel ?? 'این ماه'} ${kind === 'rent' ? 'اجاره‌بهایی' : 'قبضی'} صادر نشده است.`}
        hint={
          kind === 'rent'
            ? 'با «صدور اجاره‌ی ماه» یا «صدور خودکار» شروع کنید.'
            : 'قبض‌ها را از «قبوض و شارژ» صادر کنید.'
        }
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
            className={`flex flex-col rounded-3xl border ${batch.isVoid ? 'border-dashed' : ''}`}
            style={{
              borderColor: batch.isVoid ? 'var(--color-danger)' : 'var(--border-subtle)',
              backgroundColor: 'var(--surface-base)',
            }}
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
                {batch.isVoid ? (
                  <ToneBadge label="حذف شده" color="rose" />
                ) : batch.waitingCount > 0 ? (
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
              {batch.removed ? (
                <span className="text-small leading-6">
                  برای {formatNumber(batch.removed.unitsCount)} واحد صادر شده بود ·{' '}
                  {[batch.removed.at && `حذف ${batch.removed.at}`, batch.removed.by]
                    .filter(Boolean)
                    .join(' · ')}
                  {batch.removed.reason && (
                    <span className="block" style={{ color: 'var(--text-primary)' }}>
                      دلیل حذف: {batch.removed.reason}
                    </span>
                  )}
                </span>
              ) : (
                <>
                  <PaidMeter
                    paid={batch.collected}
                    total={batch.totalAmount}
                    label={`${formatMoney(batch.collected)} از ${formatMoney(batch.totalAmount)} پرداخت شده`}
                  />
                  <span className="text-small">
                    {formatNumber(batch.paidCount)} نفر از {formatNumber(batch.unitsCount)} پرداخت
                    کرده‌اند
                  </span>
                </>
              )}
            </Link>
            {actions && !batch.isVoid && (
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

/** ویرایش و حذفِ قبض یا اجاره‌ی صادرشده */
export function BatchActions({
  batch,
  edit,
  noun,
}: {
  batch: BatchCard
  edit: string
  noun: 'قبض' | 'اجاره‌بها'
}) {
  const { call, isBusy } = useApiAction()

  async function remove() {
    const reason = await promptText({
      title: `حذف ${noun} «${batch.name}»`,
      text:
        batch.collected > 0
          ? `این ${noun} از صورت‌حساب همه‌ی واحدها حذف می‌شود و مبلغ‌های پرداخت‌شده در «بازپرداخت‌های معوق» ثبت می‌شود. در تاریخچه‌ی همین ماه با نشان «حذف شده» می‌ماند.`
          : `این ${noun} از صورت‌حساب همه‌ی واحدها حذف می‌شود و در تاریخچه‌ی همین ماه با نشان «حذف شده» می‌ماند.`,
      placeholder: 'دلیل حذف (اختیاری)',
      confirmLabel: `حذف ${noun}`,
    })
    if (reason === null) return

    await call(
      `/bill-batches/${batch.id}`,
      { method: 'DELETE', body: { reason: reason.trim() || null } },
      {
        success: `${noun} حذف شد.`,
        errorFallback: `حذف ${noun} ممکن نشد.`,
        invalidate: [queryKeys.bills.all(), queryKeys.payments.all(), queryKeys.dashboard.all()],
      },
    )
  }

  return (
    <>
      <Link
        to={edit}
        aria-label={`ویرایش ${batch.name}`}
        className="flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-small font-semibold"
        style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
      >
        <Pencil size={13} />
        ویرایش
      </Link>
      <button
        type="button"
        disabled={isBusy}
        onClick={() => void remove()}
        aria-label={`حذف ${batch.name}`}
        className="flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-small font-semibold disabled:opacity-60"
        style={{ color: 'var(--color-danger)' }}
      >
        <Trash2 size={13} />
        حذف
      </button>
    </>
  )
}
