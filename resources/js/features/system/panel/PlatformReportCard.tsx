import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Download } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { api } from '@/shared/lib/api'
import { formatMoney, formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { Fact, RangePicker, rangeQuery, type RangeValue } from './panelParts'

interface Report {
  rangeLabel: string
  generatedAt: string
  users: { total: number; registered: number; active: number; inactive: number }
  complexes: {
    total: number
    created: number
    residential: number
    commercial: number
    suspended: number
  }
  sales: {
    orders: number
    success: number
    failed: number
    revenue: number
    average: number | null
    byPlan: { plan: string; purchases: number; revenue: number }[]
  }
  views: {
    blogViews: number
    pageViews: number | null
    sessions: number | null
    uniqueVisitors: number | null
  }
  operations: {
    tickets: number
    ticketsOpen: number
    errors: number
    failedJobs: number
    avgFirstResponse: number | null
  }
}

const count = (value: number | null) => (value === null ? 'اندازه‌گیری نشده' : formatNumber(value))

/** گزارشِ بازه‌دار و خروجی (۱۴/۹؛ سند ۳۸–۴۲): هر عدد از داده‌ی واقعی؛ آنچه سنجیده نمی‌شود صریحاً «اندازه‌گیری نشده» است. */
export function PlatformReportCard() {
  const [range, setRange] = useState<RangeValue>({ range: '30d', from: '', to: '' })
  const query = rangeQuery(range)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.platform.list(`report:${query ?? ''}`, 1),
    queryFn: ({ signal }) => api<Report>(`/system/stats/report?${query}`, { signal }),
    enabled: query !== null,
  })
  const maxPurchases = Math.max(1, ...(data?.sales.byPlan.map((row) => row.purchases) ?? []))

  return (
    <Card title="گزارش بازه">
      <div className="flex flex-col gap-4">
        <RangePicker value={range} onChange={setRange} />
        {isLoading && <TableSkeleton />}
        {error && <ErrorState error={error} onRetry={() => void refetch()} />}
        {data && query && (
          <>
            <div className="flex flex-wrap gap-2 text-small">
              {(['xlsx', 'pdf'] as const).map((format) => (
                <a
                  key={format}
                  href={`/api/v1/system/stats/export?${query}&format=${format}`}
                  className="flex items-center gap-1 rounded-lg border px-3 py-1.5 font-semibold"
                  style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
                >
                  <Download size={13} />
                  خروجی {format === 'xlsx' ? 'Excel' : 'PDF'}
                </a>
              ))}
              <span className="self-center text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                {data.rangeLabel} · {data.generatedAt}
              </span>
            </div>

            <div className="grid gap-3 sm:grid-cols-4">
              <Fact label="ثبت‌نام در بازه">{formatNumber(data.users.registered)}</Fact>
              <Fact label="کاربر فعال (۳۰ روز)">{formatNumber(data.users.active)}</Fact>
              <Fact label="مجتمع جدید">{formatNumber(data.complexes.created)}</Fact>
              <Fact label="مسکونی / تجاری">
                {`${formatNumber(data.complexes.residential)} / ${formatNumber(data.complexes.commercial)}`}
              </Fact>
              <Fact label="سفارش پلن">{formatNumber(data.sales.orders)}</Fact>
              <Fact label="خرید موفق">{formatNumber(data.sales.success)}</Fact>
              <Fact label="پرداخت ناموفق">{formatNumber(data.sales.failed)}</Fact>
              <Fact label="مبلغ خرید پلن">{`${formatMoney(data.sales.revenue)} ریال`}</Fact>
              <Fact label="متوسط مبلغ">
                {data.sales.average === null ? null : `${formatMoney(data.sales.average)} ریال`}
              </Fact>
              <Fact label="بازدید مقاله">{formatNumber(data.views.blogViews)}</Fact>
              <Fact label="بازدید صفحه">{count(data.views.pageViews)}</Fact>
              <Fact label="بازدیدکننده یکتا">{count(data.views.uniqueVisitors)}</Fact>
              <Fact label="تیکت در بازه">{formatNumber(data.operations.tickets)}</Fact>
              <Fact label="تیکت باز">{formatNumber(data.operations.ticketsOpen)}</Fact>
              <Fact label="خطا در بازه">{formatNumber(data.operations.errors)}</Fact>
              <Fact label="میانگین زمان پاسخ">{count(data.operations.avgFirstResponse)}</Fact>
            </div>

            {data.sales.byPlan.length > 0 && (
              <ul aria-label="فروش به تفکیک پلن" className="flex flex-col gap-2 text-small">
                {data.sales.byPlan.map((row) => (
                  <li key={row.plan} className="flex flex-col gap-1">
                    <span style={{ color: 'var(--text-secondary)' }}>
                      {row.plan}: {formatNumber(row.purchases)} خرید · {formatMoney(row.revenue)}{' '}
                      ریال
                    </span>
                    <span
                      className="h-2 rounded-full"
                      style={{
                        width: `${(row.purchases / maxPurchases) * 100}%`,
                        backgroundColor: 'var(--color-brand-500)',
                      }}
                    />
                  </li>
                ))}
              </ul>
            )}
          </>
        )}
      </div>
    </Card>
  )
}
