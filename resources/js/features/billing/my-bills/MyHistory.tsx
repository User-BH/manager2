import { useState } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { Card, ListEnd } from '@/shared/ui/Card'
import { CheckField } from '@/shared/ui/Field'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { Pager } from '@/shared/ui/Pager'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { api } from '@/shared/lib/api'
import { formatMoney } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { MonthField, StatusBadge, currentPeriod } from '../billParts'
import type { MyBillsResponse } from './myBill'

interface MyPayment {
  id: number
  amount: number
  billNames: string[]
  unitLabel: string | null
  methodLabel: string | null
  status: string
  statusLabel: string
  at: string
  trackingCode: string | null
  reviewNote: string | null
  receiptUrl: string | null
  pdfUrl: string | null
}

interface PaymentsPage {
  items: MyPayment[]
  meta: { currentPage: number; lastPage: number; total: number }
}

/** تاریخچه‌ی قبض‌ها و پرداخت‌های خودِ واحد؛ همه‌ی ماه‌ها یا یک ماه. هیچ‌کدام پاک‌شدنی نیست. */
export function MyHistory({ onDetail }: { onDetail: (id: number) => void }) {
  const [oneMonth, setOneMonth] = useState(false)
  const [month, setMonth] = useState(currentPeriod)
  const period = oneMonth ? month : ''

  return (
    <div className="flex flex-col gap-5">
      <Card>
        <div className="flex flex-col gap-4 sm:max-w-md">
          <CheckField
            label="فقط یک ماه"
            checked={oneMonth}
            onChange={(e) => setOneMonth(e.target.checked)}
          />
          {oneMonth && <MonthField value={month} onChange={setMonth} />}
        </div>
      </Card>
      {/* با عوض‌شدنِ ماه، صفحه‌بندیِ قبلی بی‌معناست */}
      <BillsHistory key={period} period={period} onDetail={onDetail} />
      <PaymentsHistory period={period} />
    </div>
  )
}

function BillsHistory({ period, onDetail }: { period: string; onDetail: (id: number) => void }) {
  const [page, setPage] = useState(1)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.bills.mine(page, period),
    queryFn: ({ signal }) =>
      api<MyBillsResponse>(`/my-bills?page=${page}&period=${period}`, { signal }),
    placeholderData: keepPreviousData,
  })

  return (
    <Card title="قبض‌ها">
      {error ? (
        <ErrorState error={error} onRetry={() => void refetch()} />
      ) : isLoading || !data ? (
        <TableSkeleton rows={4} columns={4} />
      ) : data.data.length === 0 ? (
        <EmptyState message="در این بازه قبضی ندارید." />
      ) : (
        <>
          <ul>
            {data.data.map((bill) => (
              <li
                key={bill.id}
                className="flex flex-wrap items-center justify-between gap-3 border-t py-3 first:border-t-0"
                style={{ borderColor: 'var(--border-subtle)' }}
              >
                <div className="min-w-0">
                  <p className="text-body font-semibold" style={{ color: 'var(--text-primary)' }}>
                    {bill.name}
                  </p>
                  <p className="mt-0.5 text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                    {[bill.periodLabel, bill.unitLabel, bill.issuedAt && `صدور ${bill.issuedAt}`]
                      .filter(Boolean)
                      .join(' · ')}
                  </p>
                </div>
                <div className="flex flex-wrap items-center gap-3 text-small">
                  <b className="tabular-nums" style={{ color: 'var(--text-primary)' }}>
                    {formatMoney(bill.totalAmount)}
                  </b>
                  <StatusBadge status={bill.status} label={bill.statusLabel} />
                  <button
                    type="button"
                    onClick={() => onDetail(bill.id)}
                    className="underline"
                    style={{ color: 'var(--color-brand-600)' }}
                  >
                    جزئیات
                  </button>
                  <a
                    href={bill.pdfUrl}
                    className="underline"
                    style={{ color: 'var(--color-brand-600)' }}
                  >
                    PDF
                  </a>
                </div>
              </li>
            ))}
          </ul>
          <Pager meta={data.meta} onChange={setPage} noun="قبض" />
        </>
      )}
    </Card>
  )
}

function PaymentsHistory({ period }: { period: string }) {
  const list = useInfiniteList<MyPayment, PaymentsPage>(
    queryKeys.payments.mine(period),
    (page, signal) => api<PaymentsPage>(`/my-payments?period=${period}&page=${page}`, { signal }),
    (payment) => payment.id,
  )

  return (
    <Card title="پرداخت‌ها">
      {list.error ? (
        <ErrorState error={list.error} onRetry={() => void list.refetch()} />
      ) : list.isLoading ? (
        <TableSkeleton rows={4} columns={4} />
      ) : list.rows.length === 0 ? (
        <EmptyState message="در این بازه پرداختی ندارید." />
      ) : (
        <ul>
          {list.rows.map((payment) => (
            <li
              key={payment.id}
              className="flex flex-wrap items-center justify-between gap-3 border-t py-3 first:border-t-0"
              style={{ borderColor: 'var(--border-subtle)' }}
            >
              <div className="min-w-0">
                <p className="text-body font-semibold" style={{ color: 'var(--text-primary)' }}>
                  {payment.billNames.join('، ') || 'پرداخت'}
                </p>
                <p className="mt-0.5 text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                  {[payment.at, payment.methodLabel, payment.trackingCode]
                    .filter(Boolean)
                    .join(' · ')}
                </p>
                {payment.reviewNote && (
                  <p className="mt-1 text-small" style={{ color: 'var(--color-danger)' }}>
                    {payment.reviewNote}
                  </p>
                )}
              </div>
              <div className="flex flex-wrap items-center gap-3 text-small">
                <b className="tabular-nums" style={{ color: 'var(--text-primary)' }}>
                  {formatMoney(payment.amount)}
                </b>
                <StatusBadge status={payment.status} label={payment.statusLabel} />
                {payment.receiptUrl && (
                  <a
                    href={payment.receiptUrl}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="underline"
                    style={{ color: 'var(--color-brand-600)' }}
                  >
                    رسید من
                  </a>
                )}
                {payment.pdfUrl && (
                  <a
                    href={payment.pdfUrl}
                    className="underline"
                    style={{ color: 'var(--color-brand-600)' }}
                  >
                    PDF
                  </a>
                )}
              </div>
            </li>
          ))}
        </ul>
      )}
      <ListEnd sentinel={list.sentinel} loading={list.isLoadingMore} />
    </Card>
  )
}
