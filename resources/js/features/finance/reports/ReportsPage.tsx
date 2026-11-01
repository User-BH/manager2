import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Card } from '@/shared/ui/Card'
import { SelectField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { DashboardSkeleton } from '@/shared/ui/Skeleton'
import { ExportBar } from '@/shared/ui/ExportBar'
import { queryKeys } from '@/shared/lib/queryKeys'
import { api } from '@/shared/lib/api'
import { formatMoney, formatNumber } from '@/shared/lib/format'
import { useDocumentTitle } from '@/shared/hooks'
import { useEntitlement, UpgradeNotice } from '@/shared/layout/DashboardGuards'
import type { Option } from '../financeFormParts'

type Cell = string | number | null

interface ReportResponse {
  title: string
  columns: string[]
  rows: Cell[][]
  totals: Record<string, number>
  truncated: boolean
  currency: string
  types: Option[]
  kinds: { expenses: Option[]; incomes: Option[] }
}

const TOTAL_LABELS: Record<string, string> = {
  total: 'جمع',
  count: 'تعداد',
  opening: 'مانده‌ی آغاز',
  in: 'جمعِ ورودی',
  out: 'جمعِ خروجی',
  closing: 'مانده‌ی پایان',
}

const iso = (d: Date) => d.toISOString().slice(0, 10)

/**
 * مرکزِ گزارش (۱۴/۳؛ سندِ مدیر ۱۷): پیش‌نمایش برای همه‌ی پلن‌ها؛ خروجیِ PDF با پلنِ حرفه‌ای و Excel با پیشرفته —
 * سرور هر دو را جدا می‌سنجد. خروجی دقیقاً همین فیلتر و همین ردیف‌هاست.
 */
export function ReportsPage() {
  useDocumentTitle('گزارش‌ها')
  const pdf = useEntitlement('pdf_reports')
  const excel = useEntitlement('excel_reports')
  const [filters, setFilters] = useState(() => {
    const to = new Date()
    const from = new Date(to.getTime() - 30 * 86_400_000)
    return { type: 'expenses', from: iso(from), to: iso(to), kind: '' }
  })

  const params = new URLSearchParams(Object.entries(filters).filter(([, v]) => v !== '')).toString()

  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.reports.view(filters),
    queryFn: ({ signal }) => api<ReportResponse>(`/reports?${params}`, { signal }),
    enabled: filters.from !== '' && filters.to !== '',
  })

  const kinds =
    filters.type === 'expenses'
      ? data?.kinds.expenses
      : filters.type === 'incomes'
        ? data?.kinds.incomes
        : undefined

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
          گزارش‌ها
        </h1>
        {data && (
          <ExportBar
            links={[
              ...(pdf ? [{ label: 'خروجی PDF', href: `/reports/export.pdf?${params}` }] : []),
              ...(excel ? [{ label: 'خروجی Excel', href: `/reports/export.xlsx?${params}` }] : []),
            ]}
          />
        )}
      </header>

      {!pdf && <UpgradeNotice feature="pdf_reports" label="گزارش‌گیری در قالبِ PDF" canUpgrade />}
      {pdf && !excel && (
        <UpgradeNotice feature="excel_reports" label="گزارش‌گیری در قالبِ Excel" canUpgrade />
      )}

      <Card title="فیلتر">
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-4">
          <SelectField
            label="نوع گزارش"
            options={data?.types ?? [{ value: filters.type, label: '…' }]}
            value={filters.type}
            onChange={(e) => setFilters({ ...filters, type: e.target.value, kind: '' })}
          />
          <JalaliDatePicker
            label="از تاریخ"
            value={filters.from}
            onChange={(from) => setFilters({ ...filters, from })}
            maxToday
          />
          <JalaliDatePicker
            label="تا تاریخ"
            value={filters.to}
            onChange={(to) => setFilters({ ...filters, to })}
            maxToday
          />
          {kinds && (
            <SelectField
              label="نوع"
              placeholder="همه"
              options={kinds}
              value={filters.kind}
              onChange={(e) => setFilters({ ...filters, kind: e.target.value })}
            />
          )}
        </div>
      </Card>

      {isLoading && <DashboardSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {data && (
        <Card title={data.title}>
          {data.rows.length === 0 ? (
            <EmptyState message="در این بازه ردیفی نیست." />
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-small" style={{ color: 'var(--text-primary)' }}>
                <thead>
                  <tr style={{ color: 'var(--text-tertiary)' }}>
                    {data.columns.map((c) => (
                      <th key={c} className="px-2 py-2 text-start">
                        {c}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {data.rows.map((row, i) => (
                    <tr
                      key={i}
                      className="border-t"
                      style={{ borderColor: 'var(--border-subtle)' }}
                    >
                      {row.map((cell, j) => (
                        <td key={j} className="px-2 py-2 tabular-nums">
                          {typeof cell === 'number' ? formatMoney(cell) : (cell ?? '—')}
                        </td>
                      ))}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
          <div
            className="mt-3 flex flex-wrap gap-4 text-small"
            style={{ color: 'var(--text-secondary)' }}
          >
            {Object.entries(data.totals).map(([key, value]) => (
              <span key={key}>
                <strong>{TOTAL_LABELS[key] ?? key}:</strong>{' '}
                {key === 'count' ? formatNumber(value) : `${formatMoney(value)} ${data.currency}`}
              </span>
            ))}
          </div>
          {data.truncated && (
            <p className="mt-2 text-small" style={{ color: 'var(--color-danger)' }}>
              ردیف‌ها به سقفِ گزارش رسید؛ بازه را کوتاه‌تر کنید.
            </p>
          )}
        </Card>
      )}
    </div>
  )
}
