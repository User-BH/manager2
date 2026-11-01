import { useQuery } from '@tanstack/react-query'
import { Landmark } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { StatCard } from '@/shared/ui/StatCard'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { DashboardSkeleton } from '@/shared/ui/Skeleton'
import { queryKeys } from '@/shared/lib/queryKeys'
import { api } from '@/shared/lib/api'
import { formatMoney } from '@/shared/lib/format'
import { useDocumentTitle } from '@/shared/hooks'

interface Row {
  title: string
  typeLabel: string | null
  amount: number
  date: string | null
}

interface CommunityFinance {
  periodLabel: string
  currency: string
  expenses: Row[] | null
  expenseTotal: number | null
  incomes: Row[] | null
  incomeTotal: number | null
  fund: { balance: number } | null
  shared: boolean
}

/**
 * مالیِ مجتمع برای ساکن (۱۴/۳؛ سندِ واحد ۳۶–۵۳): فقط بخش‌هایی که مدیر برای نقشِ همین ساکن باز کرده — بخشِ بسته اصلاً از
 * سرور نمی‌آید (null)، نه این‌که این‌جا پنهان شود.
 */
export function CommunityFinancePage() {
  useDocumentTitle('مالی مجتمع')
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.communityFinance.show(),
    queryFn: ({ signal }) => api<CommunityFinance>('/community-finance', { signal }),
  })

  return (
    <div className="flex flex-col gap-5">
      <header>
        <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
          مالی مجتمع
        </h1>
        {data && (
          <p className="mt-1 text-body" style={{ color: 'var(--text-tertiary)' }}>
            {data.periodLabel}
          </p>
        )}
      </header>

      {isLoading && <DashboardSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {data && !data.shared && (
        <EmptyState message="مدیرِ مجتمع گزارشِ مالی را برای نمایش به ساکنان باز نکرده است." />
      )}

      {data?.fund && (
        <StatCard
          label="موجودیِ صندوقِ ساختمان"
          value={formatMoney(data.fund.balance)}
          unit={data.currency}
          icon={Landmark}
          tone="brand"
        />
      )}

      {data?.expenses && (
        <RowsCard
          title="هزینه‌های این دوره"
          rows={data.expenses}
          total={data.expenseTotal ?? 0}
          currency={data.currency}
        />
      )}
      {data?.incomes && (
        <RowsCard
          title="درآمدهای این دوره"
          rows={data.incomes}
          total={data.incomeTotal ?? 0}
          currency={data.currency}
        />
      )}
    </div>
  )
}

function RowsCard({
  title,
  rows,
  total,
  currency,
}: {
  title: string
  rows: Row[]
  total: number
  currency: string
}) {
  return (
    <Card title={title}>
      {rows.length === 0 ? (
        <EmptyState message="ردیفی در این دوره نیست." />
      ) : (
        <ul className="flex flex-col gap-2">
          {rows.map((row, i) => (
            <li
              key={i}
              className="flex items-center justify-between gap-3 rounded-xl px-3.5 py-3 text-body"
              style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-primary)' }}
            >
              <div className="min-w-0">
                <p className="truncate font-semibold">{row.title}</p>
                <p className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                  {[row.typeLabel, row.date].filter(Boolean).join(' · ')}
                </p>
              </div>
              <span className="tabular-nums font-bold">{formatMoney(row.amount)}</span>
            </li>
          ))}
        </ul>
      )}
      <p className="mt-3 text-small font-bold" style={{ color: 'var(--text-secondary)' }}>
        جمع: {formatMoney(total)} {currency}
      </p>
    </Card>
  )
}
