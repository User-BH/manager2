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
    units: number
  }
  sales: {
    orders: number
    success: number
    failed: number
    revenue: number
    average: number
    byPlan: { plan: string; purchases: number; revenue: number }[]
  }
  views: { blogViews: number; pageViews: number; uniqueVisitors: number }
  operations: {
    tickets: number
    ticketsOpen: number
    errors: number
    failedJobs: number
    avgFirstResponseLabel: string
  }
}

const rials = (value: number) => `${formatMoney(value)} ریال`

/** هر فیلدِ گزارش، دسته‌بندی‌شده؛ «در بازه» فقط روی آن‌هایی که به بازه وابسته‌اند */
function sections(data: Report): { title: string; facts: [string, string][] }[] {
  const { users, complexes, sales, views, operations } = data
  const n = formatNumber
  return [
    {
      title: 'کاربران',
      facts: [
        ['کل کاربران', n(users.total)],
        ['ثبت‌نام در بازه', n(users.registered)],
        ['فعال در ۳۰ روز اخیر', n(users.active)],
        ['تعلیق‌شده', n(users.inactive)],
      ],
    },
    {
      title: 'مجتمع‌ها',
      facts: [
        ['کل مجتمع‌ها', n(complexes.total)],
        ['مجتمع جدید در بازه', n(complexes.created)],
        ['مسکونی', n(complexes.residential)],
        ['تجاری', n(complexes.commercial)],
        ['تعلیق‌شده', n(complexes.suspended)],
        ['کل واحدها', n(complexes.units)],
      ],
    },
    {
      title: 'فروش پلن در بازه',
      facts: [
        ['سفارش پلن', n(sales.orders)],
        ['خرید موفق', n(sales.success)],
        ['پرداخت ناموفق', n(sales.failed)],
        ['مبلغ خرید پلن', rials(sales.revenue)],
        ['متوسط هر خرید', rials(sales.average)],
      ],
    },
    {
      title: 'بازدید در بازه',
      facts: [
        ['بازدید صفحه', n(views.pageViews)],
        ['بازدیدکننده یکتا', n(views.uniqueVisitors)],
        ['بازدید مقاله', n(views.blogViews)],
      ],
    },
    {
      title: 'پشتیبانی و سلامت',
      facts: [
        ['تیکت در بازه', n(operations.tickets)],
        ['تیکت باز', n(operations.ticketsOpen)],
        ['میانگین اولین پاسخ', operations.avgFirstResponseLabel],
        ['خطا در بازه', n(operations.errors)],
        ['کار ناموفق صف', n(operations.failedJobs)],
      ],
    },
  ]
}

/** «گزارش بازه» و خروجیِ آن (۱۴/۹؛ «جزئیات ۷»، بندِ ۶): هر عدد از داده‌ی واقعیِ سمتِ همین ادمین است */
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

            {sections(data).map(({ title, facts }) => (
              <section key={title} aria-label={title}>
                <h3 className="mb-2 text-small font-bold" style={{ color: 'var(--text-primary)' }}>
                  {title}
                </h3>
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                  {facts.map(([label, value]) => (
                    <Fact key={label} label={label}>
                      {value}
                    </Fact>
                  ))}
                </div>
              </section>
            ))}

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
