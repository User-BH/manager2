import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { CircleCheck, Clock3, FileText, History, Trash2 } from 'lucide-react'
import { Card, ListEnd, PageHeader, SectionCards } from '@/shared/ui/Card'
import { HistoryCard } from '@/shared/ui/DocumentUi'
import { SelectField } from '@/shared/ui/Field'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { useApiAction } from '@/shared/hooks/useAction'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { useDocumentTitle } from '@/shared/hooks'
import { api } from '@/shared/lib/api'
import { promptText } from '@/shared/lib/alert'
import { formatMoney, formatNumber } from '@/shared/lib/format'
import { faDigits, jalaliMonthLength } from '@/shared/lib/jalali'
import { queryKeys } from '@/shared/lib/queryKeys'
import { Fact, MonthField, StatusBadge, currentPeriod, type BatchCard } from '../billParts'
import { BatchCards } from './BatchCards'
import { PaymentCard, ReviewButtons, type PaymentDetail } from './PaymentCard'
import { RefundsCard } from './RefundsCard'

interface WaitingPayment {
  id: number
  amount: number
  unitLabel: string
  payerName: string
  billId: number | null
  batchId: number | null
  billName: string | null
  billPeriod: string | null
  method: string | null
  receiptUrl: string | null
  createdAt: string
}

/**
 * «بررسی پرداخت‌ها» (۱۶/۸؛ سندِ «مدیر»، مالی ۲): قبض‌های همین ماه به شکلِ کارت و «تاریخچه» در بالا وسط. رسیدهای
 * منتظر — از هر ماهی — بالای صفحه‌اند تا رسیدِ قبضِ ماهِ پیش گم نشود.
 */
export function PaymentsPage() {
  useDocumentTitle('بررسی پرداخت‌ها')
  const waiting = useQuery({
    queryKey: queryKeys.payments.waiting(),
    queryFn: ({ signal }) => api<{ pending: WaitingPayment[] }>('/payments', { signal }),
  })
  const receipts = (waiting.data?.pending ?? []).filter((payment) => payment.method === 'receipt')

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="بررسی پرداخت‌ها"
        text="هر کارت یک قبض این ماه است؛ آن را باز کنید تا پرداخت‌کرده‌ها و نکرده‌ها را ببینید."
      />
      <Link
        to="/payments/history"
        className="flex items-center gap-2 self-center rounded-full border px-6 py-2.5 text-small font-bold"
        style={{ borderColor: 'var(--color-brand-500)', color: 'var(--color-brand-600)' }}
      >
        <History size={16} />
        تاریخچه
      </Link>

      {waiting.error && <ErrorState error={waiting.error} onRetry={() => void waiting.refetch()} />}
      {receipts.length > 0 && (
        <Card title={`رسیدهای در انتظار تایید (${formatNumber(receipts.length)})`}>
          <ul className="flex flex-col gap-2">
            {receipts.map((payment) => (
              <li
                key={payment.id}
                className="flex flex-wrap items-center justify-between gap-3 rounded-xl px-4 py-3"
                style={{ backgroundColor: 'var(--surface-sunken)' }}
              >
                <Link
                  to={
                    payment.batchId && payment.billId
                      ? `/payments/${payment.batchId}/bills/${payment.billId}`
                      : '/payments'
                  }
                  className="min-w-0"
                >
                  <p className="text-small font-semibold" style={{ color: 'var(--text-primary)' }}>
                    {payment.unitLabel} · {payment.payerName}
                  </p>
                  <p className="mt-0.5 text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                    {[payment.billName, payment.billPeriod, payment.createdAt]
                      .filter(Boolean)
                      .join(' · ')}
                  </p>
                </Link>
                <div className="flex flex-wrap items-center gap-3">
                  <span
                    className="text-small font-bold tabular-nums"
                    style={{ color: 'var(--text-primary)' }}
                  >
                    {formatMoney(payment.amount)}
                  </span>
                  {payment.receiptUrl && (
                    <a
                      href={payment.receiptUrl}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="flex items-center gap-1 text-small underline"
                      style={{ color: 'var(--color-brand-600)' }}
                    >
                      <FileText size={13} />
                      رسید
                    </a>
                  )}
                  <ReviewButtons
                    id={payment.id}
                    amount={payment.amount}
                    who={`${payment.unitLabel}، ${payment.payerName}`}
                  />
                </div>
              </li>
            ))}
          </ul>
        </Card>
      )}

      <BatchCards period={currentPeriod()} />
      <RefundsCard />
    </div>
  )
}

interface HistoryRow {
  id: number
  amount: number
  methodLabel: string | null
  unitLabel: string
  payerName: string
  billNames: string[]
  paidAt: string | null
  trackingCode: string | null
  pdfUrl: string
}

interface HistoryPage {
  periodLabel: string
  currency: string
  totalAmount: number
  items: HistoryRow[]
  meta: { currentPage: number; lastPage: number; total: number }
}

/** «تاریخچه» (سند: فرمِ ماه و سال، سپس همان کارت‌ها؛ و دیدنِ همه‌ی پرداخت‌های هر روز یا هر ماه، بی امکانِ پاک‌کردن) */
export function PaymentHistoryPage() {
  useDocumentTitle('تاریخچه‌ی پرداخت‌ها')
  const [period, setPeriod] = useState(currentPeriod)
  const [day, setDay] = useState('')
  const [year, month] = period.split('-').map(Number)
  const list = useInfiniteList<HistoryRow, HistoryPage>(
    queryKeys.payments.history(period, day),
    (page, signal) =>
      api<HistoryPage>(`/payments/history?period=${period}&day=${day}&page=${page}`, { signal }),
    (row) => row.id,
  )

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="تاریخچه‌ی پرداخت‌ها"
        text="ماه و سال را انتخاب کنید. این سوابق پاک‌شدنی نیستند."
        back="/payments"
      />
      <Card>
        <div className="grid gap-3 sm:grid-cols-[2fr_1fr] sm:items-end">
          <MonthField
            value={period}
            onChange={(next) => {
              setPeriod(next)
              setDay('')
            }}
          />
          <SelectField
            label="روز پرداخت"
            placeholder="همه‌ی روزهای ماه"
            options={Array.from({ length: jalaliMonthLength(year, month) }, (_, i) => ({
              value: i + 1,
              label: faDigits(i + 1),
            }))}
            value={day}
            onChange={(e) => setDay(e.target.value)}
          />
        </div>
      </Card>

      <section className="flex flex-col gap-3">
        <h2 className="text-body font-bold" style={{ color: 'var(--text-primary)' }}>
          قبض‌های این ماه
        </h2>
        <BatchCards period={period} />
      </section>

      <Card
        title="پرداخت‌ها"
        subtitle={
          list.first
            ? `${list.first.periodLabel}: ${formatNumber(list.total)} پرداخت، جمعاً ${formatMoney(list.first.totalAmount)} ${list.first.currency}`
            : undefined
        }
      >
        {list.error ? (
          <ErrorState error={list.error} onRetry={() => void list.refetch()} />
        ) : list.isLoading ? (
          <TableSkeleton rows={4} columns={5} />
        ) : list.rows.length === 0 ? (
          <EmptyState message="در این بازه پرداختی ثبت نشده است." />
        ) : (
          <>
            <div className="overflow-x-auto">
              <table
                className="w-full min-w-[680px] text-small"
                style={{ color: 'var(--text-secondary)' }}
              >
                <thead style={{ color: 'var(--text-tertiary)' }}>
                  <tr>
                    {[
                      'زمان',
                      'واحد',
                      'پرداخت‌کننده',
                      'قبض',
                      'مبلغ',
                      'نوع',
                      'شناسه پرداخت',
                      'رسید',
                    ].map((head) => (
                      <th key={head} className="px-2 pb-3 text-start font-medium">
                        {head}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {list.rows.map((row) => (
                    <tr
                      key={row.id}
                      className="border-t"
                      style={{ borderColor: 'var(--border-subtle)' }}
                    >
                      <td className="px-2 py-2.5 tabular-nums">{row.paidAt}</td>
                      <td className="px-2 py-2.5">{row.unitLabel}</td>
                      <td className="px-2 py-2.5">{row.payerName}</td>
                      <td className="px-2 py-2.5">{row.billNames.join('، ') || '—'}</td>
                      <td
                        className="px-2 py-2.5 font-bold tabular-nums"
                        style={{ color: 'var(--text-primary)' }}
                      >
                        {formatMoney(row.amount)}
                      </td>
                      <td className="px-2 py-2.5">{row.methodLabel ?? '—'}</td>
                      <td className="px-2 py-2.5">
                        <bdi dir="ltr">{row.trackingCode ?? '—'}</bdi>
                      </td>
                      <td className="px-2 py-2.5">
                        <a
                          href={row.pdfUrl}
                          className="underline"
                          style={{ color: 'var(--color-brand-600)' }}
                        >
                          PDF
                        </a>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <ListEnd sentinel={list.sentinel} loading={list.isLoadingMore} />
          </>
        )}
      </Card>
    </div>
  )
}

function useBatch(batchId: string) {
  return useQuery({
    queryKey: queryKeys.bills.batch(batchId),
    queryFn: ({ signal }) => api<{ batch: BatchCard }>(`/bill-batches/${batchId}`, { signal }),
  })
}

/** یک قبض: دو کارتِ «پرداخت‌شده» و «پرداخت‌نشده» */
export function BatchPage() {
  const { batchId = '' } = useParams()
  const { data, error, refetch } = useBatch(batchId)
  useDocumentTitle(data?.batch.name ?? 'پیگیری قبض')

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title={data ? `${data.batch.name} ${data.batch.periodLabel}` : 'پیگیری قبض'}
        text={data && `صدور ${data.batch.issuedAt} · مهلت ${data.batch.dueDate}`}
        back="/payments"
      />
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {!data && !error && <TableSkeleton rows={2} columns={2} />}
      {data && (
        <SectionCards
          cards={[
            {
              to: `/payments/${batchId}/paid`,
              icon: CircleCheck,
              title: 'پرداخت‌شده',
              text: `${formatNumber(data.batch.paidCount)} نفر، با جزئیات و رسید هر پرداخت`,
            },
            {
              to: `/payments/${batchId}/unpaid`,
              icon: Clock3,
              title: 'پرداخت‌نشده',
              text: `${formatNumber(data.batch.unpaidCount)} نفر هنوز پرداخت نکرده‌اند`,
              badge:
                data.batch.waitingCount > 0
                  ? `${formatNumber(data.batch.waitingCount)} رسید`
                  : undefined,
            },
          ]}
        />
      )}
    </div>
  )
}

interface PersonRow {
  id: number
  unitLabel: string
  payerName: string | null
  payerPhone: string | null
  payerLabel: string | null
  totalAmount: number
  penaltyAmount: number
  remaining: number
  status: string
  statusLabel: string
  receiptWaiting: boolean
  paidAt: string | null
}

interface PeoplePage {
  currency: string
  items: PersonRow[]
  meta: { currentPage: number; lastPage: number; total: number }
}

/** جدولِ افرادِ یک قبض، پرداخت‌کرده یا نکرده؛ هر ردیف به محتوای پرداختِ همان شخص می‌رود */
export function BatchPeoplePage() {
  const { batchId = '', state } = useParams()
  const paid = state === 'paid'
  const batch = useBatch(batchId)
  const navigate = useNavigate()
  const title = paid ? 'پرداخت‌شده' : 'پرداخت‌نشده'
  useDocumentTitle(title)
  const list = useInfiniteList<PersonRow, PeoplePage>(
    queryKeys.bills.people(batchId, paid),
    (page, signal) =>
      api<PeoplePage>(
        `/bill-batches/${batchId}/bills?state=${paid ? 'paid' : 'unpaid'}&page=${page}`,
        { signal },
      ),
    (row) => row.id,
  )

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title={title} text={batch.data?.batch.name} back={`/payments/${batchId}`} />
      <Card>
        {list.error ? (
          <ErrorState error={list.error} onRetry={() => void list.refetch()} />
        ) : list.isLoading ? (
          <TableSkeleton rows={6} columns={5} />
        ) : list.rows.length === 0 ? (
          <EmptyState message={paid ? 'هنوز کسی پرداخت نکرده است.' : 'همه پرداخت کرده‌اند.'} />
        ) : (
          <>
            <div className="overflow-x-auto">
              <table
                aria-label={title}
                className="w-full min-w-[620px] text-small"
                style={{ color: 'var(--text-secondary)' }}
              >
                <thead style={{ color: 'var(--text-tertiary)' }}>
                  <tr>
                    {[
                      'واحد',
                      'نام',
                      'شماره تلفن',
                      'مبلغ',
                      paid ? 'تاریخ پرداخت' : 'مانده',
                      'وضعیت',
                    ].map((head) => (
                      <th key={head} className="px-2 pb-3 text-start font-medium">
                        {head}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {list.rows.map((row) => {
                    const to = `/payments/${batchId}/bills/${row.id}`
                    return (
                      <tr
                        key={row.id}
                        onClick={() => void navigate(to)}
                        className="cursor-pointer border-t"
                        style={{ borderColor: 'var(--border-subtle)' }}
                      >
                        <td className="px-2 py-3 font-semibold">
                          <Link
                            to={to}
                            onClick={(event) => event.stopPropagation()}
                            style={{ color: 'var(--color-brand-600)' }}
                          >
                            {row.unitLabel}
                          </Link>
                        </td>
                        <td className="px-2 py-3" style={{ color: 'var(--text-primary)' }}>
                          {row.payerName ?? 'ثبت نشده'}
                          {row.payerLabel && (
                            <span
                              className="ms-1 text-tiny"
                              style={{ color: 'var(--text-tertiary)' }}
                            >
                              ({row.payerLabel})
                            </span>
                          )}
                        </td>
                        <td className="px-2 py-3 tabular-nums">
                          <bdi dir="ltr">{row.payerPhone ?? '—'}</bdi>
                        </td>
                        <td className="px-2 py-3 tabular-nums">{formatMoney(row.totalAmount)}</td>
                        <td className="px-2 py-3 tabular-nums">
                          {paid ? row.paidAt : formatMoney(row.remaining)}
                        </td>
                        <td className="px-2 py-3">
                          {row.receiptWaiting ? (
                            <StatusBadge status="pending" label="رسید در انتظار تایید" />
                          ) : (
                            <StatusBadge status={row.status} label={row.statusLabel} />
                          )}
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>
            <ListEnd sentinel={list.sentinel} loading={list.isLoadingMore} />
          </>
        )}
      </Card>
    </div>
  )
}

interface BillDetail {
  currency: string
  bill: {
    id: number
    name: string
    unitLabel: string
    periodLabel: string
    status: string
    statusLabel: string
    basis: string | null
    baseAmount: number
    penaltyAmount: number
    totalAmount: number
    paidAmount: number
    remaining: number
    dueDate: string | null
    payerName: string | null
    payerPhone: string | null
    payerLabel: string | null
    void: { at: string | null; by: string | null; reason: string | null; total: number } | null
  }
  payments: PaymentDetail[]
  events: {
    label: string
    oldTotal: number | null
    newTotal: number | null
    by: string | null
    note: string | null
    at: string | null
  }[]
}

/** پرداختِ یک شخص از یک قبض: رسید یا تراکنش، تأیید یا رد، و تاریخچه‌ی همان سهم */
export function BatchBillPage() {
  const { batchId = '', billId = '' } = useParams()
  const navigate = useNavigate()
  const { call, isBusy } = useApiAction()
  const { data, error, refetch } = useQuery({
    queryKey: queryKeys.bills.detail(billId),
    queryFn: ({ signal }) => api<BillDetail>(`/bills/${billId}`, { signal }),
  })
  const bill = data?.bill
  useDocumentTitle(bill ? `${bill.name}، ${bill.unitLabel}` : 'پرداخت قبض')
  const list = `/payments/${batchId}/${bill?.status === 'paid' ? 'paid' : 'unpaid'}`

  async function remove() {
    const reason = await promptText({
      title: `حذف این قبض برای ${bill?.unitLabel}`,
      text:
        (bill?.paidAmount ?? 0) > 0
          ? 'مبلغ پرداخت‌شده در «بازپرداخت‌های معوق» ثبت می‌شود. دلیلش را بنویسید.'
          : 'فقط سهم همین واحد حذف می‌شود. دلیل را بنویسید.',
      placeholder: 'دلیل حذف',
      confirmLabel: 'حذف',
      required: true,
    })
    if (reason === null) return
    await call(
      `/bills/${billId}/void`,
      { method: 'POST', body: { reason } },
      {
        success: 'قبض این واحد حذف شد.',
        errorFallback: 'حذف ممکن نشد.',
        invalidate: [queryKeys.bills.all(), queryKeys.payments.all(), queryKeys.dashboard.all()],
        onDone: () => void navigate('/payments'),
      },
    )
  }

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title={bill ? `${bill.name} · ${bill.unitLabel}` : 'پرداخت قبض'}
        text={bill?.periodLabel}
        back={list}
      />
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {!data && !error && <TableSkeleton rows={4} columns={2} />}
      {data && bill && (
        <>
          <Card
            title="سهم این واحد"
            actions={<StatusBadge status={bill.status} label={bill.statusLabel} />}
          >
            <dl className="flex flex-col gap-2">
              <Fact
                label="مبلغ"
                value={`${formatMoney(bill.totalAmount)} ${data.currency}`}
                strong
              />
              <Fact label="مبنای محاسبه" value={bill.basis} />
              <Fact
                label="جریمه‌ی دیرکرد"
                value={bill.penaltyAmount > 0 ? formatMoney(bill.penaltyAmount) : null}
              />
              <Fact label="پرداخت‌شده" value={formatMoney(bill.paidAmount)} />
              <Fact label="مانده" value={formatMoney(bill.remaining)} />
              <Fact label="مهلت پرداخت" value={bill.dueDate} />
              <Fact label="پرداخت‌کننده" value={bill.payerName ?? 'ثبت نشده'} />
              <Fact label="شماره تلفن" value={bill.payerPhone} />
              <Fact label="دلیل حذف" value={bill.void?.reason} />
            </dl>
            {!bill.void && (
              <button
                type="button"
                disabled={isBusy}
                onClick={() => void remove()}
                className="mt-4 flex items-center gap-1.5 text-small font-semibold disabled:opacity-60"
                style={{ color: 'var(--color-danger)' }}
              >
                <Trash2 size={14} />
                حذف قبض این واحد
              </button>
            )}
          </Card>

          <Card title="پرداخت‌ها">
            {data.payments.length === 0 ? (
              <EmptyState message="هنوز پرداختی برای این قبض ثبت نشده است." />
            ) : (
              <div className="grid gap-4 lg:grid-cols-2">
                {data.payments.map((payment) => (
                  <PaymentCard key={payment.id} payment={payment} currency={data.currency} />
                ))}
              </div>
            )}
          </Card>

          <HistoryCard
            rows={data.events.map((event) => ({
              at: event.at,
              summary: event.label,
              actor: event.by,
              note:
                [
                  event.oldTotal !== null && event.newTotal !== null
                    ? `${formatMoney(event.oldTotal)} ← ${formatMoney(event.newTotal)}`
                    : null,
                  event.note,
                ]
                  .filter(Boolean)
                  .join(' · ') || null,
            }))}
          />
        </>
      )}
    </div>
  )
}
