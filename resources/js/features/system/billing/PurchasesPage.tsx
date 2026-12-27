import { useState } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { BadgePercent, ReceiptText, Wallet } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { SelectField } from '@/shared/ui/Field'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { Pager, type PageMeta } from '@/shared/ui/Pager'
import { SearchInput } from '@/shared/ui/SearchInput'
import { CardListSkeleton, TableSkeleton } from '@/shared/ui/Skeleton'
import { StatCard } from '@/shared/ui/StatCard'
import { useDocumentTitle } from '@/shared/hooks'
import { api } from '@/shared/lib/api'
import { formatNumber, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { AttentionList, type Attention } from './AttentionList'
import { MonthGrid, type MonthTotal } from './MonthGrid'

interface Purchase {
  id: string
  buyerName: string | null
  buyerPhone: string | null
  complexName: string | null
  complexTypeLabel: string | null
  kindLabel: string
  planLabel: string
  units: number | null
  months: number | null
  listAmountLabel: string
  discountPercent: number
  discountLabel: string
  amountLabel: string
  date: string
  time: string
  transactionId: string | null
  state: string
  stateLabel: string
  receiptUrl: string | null
}

interface PurchasesResponse {
  periodLabel: string
  summary: { count: number; totalLabel: string; discountLabel: string }
  data: Purchase[]
  meta: PageMeta
}

interface OverviewResponse {
  year: number
  years: number[]
  currentPeriod: string
  months: MonthTotal[]
  count: number
  totalLabel: string
  kinds: { value: string; label: string }[]
  states: { value: string; label: string }[]
  attention: Attention[]
}

const STATE_TONE: Record<string, string> = {
  paid: 'emerald',
  pending: 'amber',
  failed: 'rose',
  canceled: 'slate',
  refunded: 'sky',
}

/**
 * «خریدها» ِ سوپر ادمین (۱۶/۱۲؛ سندِ «ادمین»): هر ماه جمعِ خودش را دارد و سال جمعِ همه‌ی ماه‌ها را؛ با انتخابِ هر ماه یا کلِ
 * سال جزئیاتِ همان بازه می‌آید. خرید فقط با تأییدِ درگاه فعال می‌شود و از این‌جا نه تأیید می‌شود، نه پاک.
 */
export function PurchasesPage() {
  useDocumentTitle('خریدها')
  // خالی یعنی «امسال و همین ماه»؛ خودِ سرور می‌داند امروز کدام ماهِ تهران است
  const [year, setYear] = useState('')
  const [chosen, setChosen] = useState('')
  const overview = useQuery({
    queryKey: queryKeys.system.purchaseOverview(year),
    queryFn: ({ signal }) =>
      api<OverviewResponse>(`/system/purchases/overview?period=${year}`, { signal }),
    placeholderData: keepPreviousData,
  })
  const data = overview.data
  const period = chosen || data?.currentPeriod || ''

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="خریدها"
        text="خرید اولیه، تمدید، تغییر پلن و افزایش واحد. فقط خریدهای موفق جمع می‌شوند و هیچ سابقه‌ای پاک نمی‌شود."
      />
      {overview.isLoading && <CardListSkeleton items={2} />}
      {overview.error && (
        <ErrorState error={overview.error} onRetry={() => void overview.refetch()} />
      )}
      {data && (
        <>
          <AttentionList rows={data.attention} onDone={() => void overview.refetch()} />
          <Card
            title={`گزارش سال ${toPersianDigits(data.year)}`}
            subtitle={`${formatNumber(data.count)} خرید موفق · ${data.totalLabel} ریال`}
          >
            <div className="mb-4 max-w-48">
              <SelectField
                label="سال"
                value={data.year}
                options={data.years.map((value) => ({
                  value,
                  label: toPersianDigits(value),
                }))}
                onChange={(event) => {
                  setYear(event.target.value)
                  // سالِ تازه از «کلِ سال» شروع می‌شود؛ ماهِ سالِ قبلی دیگر در این جدول نیست
                  setChosen(event.target.value)
                }}
              />
            </div>
            <MonthGrid
              year={String(data.year)}
              yearTotal={data.totalLabel}
              months={data.months}
              selected={period}
              onSelect={setChosen}
            />
          </Card>
          {period && (
            <PurchaseList key={period} period={period} kinds={data.kinds} states={data.states} />
          )}
        </>
      )}
    </div>
  )
}

function PurchaseList({
  period,
  kinds,
  states,
}: {
  period: string
  kinds: OverviewResponse['kinds']
  states: OverviewResponse['states']
}) {
  const [filters, setFilters] = useState({ kind: '', state: '', search: '' })
  const [page, setPage] = useState(1)
  const change = (next: Partial<typeof filters>) => {
    setFilters((current) => ({ ...current, ...next }))
    setPage(1)
  }

  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.system.purchases({ period, page, ...filters }),
    queryFn: ({ signal }) =>
      api<PurchasesResponse>(
        `/system/purchases?period=${period}&page=${page}&kind=${filters.kind}&state=${filters.state}&search=${encodeURIComponent(filters.search)}`,
        { signal },
      ),
    placeholderData: keepPreviousData,
  })

  return (
    <>
      {data && (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <StatCard
            label={`جمع خرید ${data.periodLabel}`}
            value={data.summary.totalLabel}
            unit="ریال"
            icon={Wallet}
            tone="success"
          />
          <StatCard
            label="تعداد خرید موفق"
            value={formatNumber(data.summary.count)}
            icon={ReceiptText}
            tone="info"
          />
          <StatCard
            label="جمع تخفیف"
            value={data.summary.discountLabel}
            unit="ریال"
            icon={BadgePercent}
            tone="warning"
          />
        </div>
      )}
      <Card title={`جزئیات خریدها${data ? ` — ${data.periodLabel}` : ''}`}>
        <div className="sticky-tools mb-4 grid items-end gap-3 sm:grid-cols-[2fr_1fr_1fr]">
          <SearchInput
            placeholder="نام یا موبایل خریدار، مجتمع، شناسه تراکنش"
            onSearch={(search) => change({ search })}
          />
          <SelectField
            label="نوع خرید"
            placeholder="همه"
            options={kinds}
            value={filters.kind}
            onChange={(event) => change({ kind: event.target.value })}
          />
          <SelectField
            label="وضعیت پرداخت"
            placeholder="همه"
            options={states}
            value={filters.state}
            onChange={(event) => change({ state: event.target.value })}
          />
        </div>

        {isLoading && <TableSkeleton rows={4} columns={4} />}
        {error && <ErrorState error={error} onRetry={() => void refetch()} />}
        {data?.data.length === 0 && <EmptyState message="در این بازه خریدی با این مشخصات نیست." />}
        {data && data.data.length > 0 && (
          <>
            <ul className="flex flex-col gap-3">
              {data.data.map((row) => (
                <PurchaseRow key={row.id} row={row} />
              ))}
            </ul>
            <Pager meta={data.meta} onChange={setPage} noun="خرید" />
          </>
        )}
      </Card>
    </>
  )
}

function PurchaseRow({ row }: { row: Purchase }) {
  const fields: [string, string][] = [
    ['خریدار', [row.buyerName, row.buyerPhone].filter(Boolean).join(' · ') || '—'],
    ['نوع مجتمع', row.complexTypeLabel ?? '—'],
    ['پلن', row.planLabel],
    ['تعداد واحد', row.units === null ? '—' : formatNumber(row.units)],
    ['مدت', row.months === null ? '—' : `${formatNumber(row.months)} ماه`],
    ['مبلغ اصلی', `${row.listAmountLabel} ریال`],
    [
      'تخفیف',
      row.discountPercent > 0
        ? `${formatNumber(row.discountPercent)}٪ (${row.discountLabel} ریال)`
        : '—',
    ],
    ['تاریخ و ساعت', `${row.date} · ${row.time}`],
    ['شناسه تراکنش', row.transactionId ?? '—'],
  ]

  return (
    <li className="rounded-2xl border p-4" style={{ borderColor: 'var(--border-subtle)' }}>
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h3 className="text-body font-bold" style={{ color: 'var(--text-primary)' }}>
          {row.kindLabel} · {row.complexName ?? '—'}
        </h3>
        <div className="flex items-center gap-2">
          <ToneBadge label={row.stateLabel} color={STATE_TONE[row.state]} />
          <strong className="text-body tabular-nums" style={{ color: 'var(--text-primary)' }}>
            {row.amountLabel} ریال
          </strong>
        </div>
      </div>
      <dl className="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-small sm:grid-cols-3 lg:grid-cols-5">
        {fields.map(([label, value]) => (
          <div key={label} className="min-w-0">
            <dt style={{ color: 'var(--text-tertiary)' }}>{label}</dt>
            <dd className="break-words" style={{ color: 'var(--text-secondary)' }}>
              {value}
            </dd>
          </div>
        ))}
        {row.receiptUrl && (
          <div>
            <dt style={{ color: 'var(--text-tertiary)' }}>رسید</dt>
            <dd>
              <a
                href={row.receiptUrl}
                target="_blank"
                rel="noopener noreferrer"
                className="underline"
                style={{ color: 'var(--color-brand-600)' }}
              >
                دیدن
              </a>
            </dd>
          </div>
        )}
      </dl>
    </li>
  )
}
