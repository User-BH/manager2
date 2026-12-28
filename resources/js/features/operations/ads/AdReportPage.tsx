import { useState } from 'react'
import { Link } from 'react-router-dom'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { Banknote, FileText, Percent, TrendingDown, Wallet } from 'lucide-react'
import { MonthBars, TypeDonut } from '@/shared/ui/MoneyCharts'
import { Card, PageHeader, TableRegion } from '@/shared/ui/Card'
import { SelectField } from '@/shared/ui/Field'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { StatCard } from '@/shared/ui/StatCard'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { api } from '@/shared/lib/api'
import { formatMoney, formatNumber } from '@/shared/lib/format'
import { faDigits, todayInTehran } from '@/shared/lib/jalali'
import { queryKeys } from '@/shared/lib/queryKeys'
import { FeatureGate } from '../communityParts'
import { Chips } from './adParts'

interface SpaceReport {
  id: number
  name: string
  kindLabel: string
  removed: boolean
  contracts: number
  occupancy: number | null
  contractedRial: number
  receivedRial: number
  missedRial: number
}

interface Report {
  year: number
  totals: {
    contractedRial: number
    receivedRial: number
    owedRial: number
    contracts: number
    occupancy: number | null
    missedRial: number
  }
  months: { period: string; label: string; contractedRial: number; receivedRial: number }[]
  spaces: SpaceReport[]
  kinds: { label: string; total: number }[]
  brands: { brand: string; contracts: number; contractedRial: number }[]
}

/** گزارشِ درآمد و عملکردِ هر فضا در یک سالِ شمسی («جزئیات ۳»، بندِ ۱۹) */
export function AdReportPage() {
  useDocumentTitle('گزارش فضاهای تبلیغاتی')
  const now = todayInTehran().jy
  const [year, setYear] = useState(now)
  const [measure, setMeasure] = useState('contractedRial')
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.adSpaces.report(year),
    queryFn: ({ signal }) => api<Report>(`/ad-spaces/report?year=${year}`, { signal }),
    placeholderData: keepPreviousData,
  })

  return (
    <FeatureGate feature="ad_spaces" label="فضاهای تبلیغاتی">
      <div className="flex flex-col gap-5">
        <PageHeader
          title="گزارش درآمد و عملکرد"
          text="مبلغ هر قرارداد به نسبت روزهایش بین ماه‌ها تقسیم می‌شود."
          back="/ad-spaces/list"
        />
        <div className="max-w-40">
          <SelectField
            label="سال"
            value={year}
            onChange={(event) => setYear(Number(event.target.value))}
            options={Array.from({ length: 6 }, (_, i) => ({
              value: now + 1 - i,
              label: faDigits(now + 1 - i),
            }))}
          />
        </div>
        {isLoading && <TableSkeleton />}
        {error && <ErrorState error={error} onRetry={() => void refetch()} />}
        {data && (
          <>
            <Totals totals={data.totals} />
            {data.totals.contracts === 0 && data.totals.receivedRial === 0 ? (
              <Card>
                <EmptyState message={`در سال ${faDigits(data.year)} قراردادی نداشتید.`} />
              </Card>
            ) : (
              <>
                <Chips
                  label="مبنای نمودار"
                  options={[
                    { value: 'contractedRial', label: 'درآمد قراردادها' },
                    { value: 'receivedRial', label: 'پول دریافت‌شده' },
                  ]}
                  value={measure}
                  onChange={setMeasure}
                />
                <div className="grid gap-5 xl:grid-cols-2">
                  <MonthBars
                    key={`${data.year}-${measure}`}
                    currency="ریال"
                    months={data.months.map((month) => ({
                      period: month.period,
                      label: month.label,
                      total: measure === 'receivedRial' ? month.receivedRial : month.contractedRial,
                    }))}
                  />
                  {data.kinds.length > 0 && (
                    <TypeDonut rows={data.kinds} currency="ریال" title="به تفکیک نوع فضا" />
                  )}
                </div>
              </>
            )}
            {data.spaces.length > 0 && <Spaces rows={data.spaces} />}
            {data.brands.length > 0 && <Brands rows={data.brands} />}
          </>
        )}
      </div>
    </FeatureGate>
  )
}

function Totals({ totals }: { totals: Report['totals'] }) {
  return (
    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5">
      <StatCard
        label="درآمد قراردادها"
        value={formatMoney(totals.contractedRial)}
        unit="ریال"
        icon={FileText}
      />
      <StatCard
        label="دریافت‌شده در این سال"
        value={formatMoney(totals.receivedRial)}
        unit="ریال"
        icon={Wallet}
        tone="success"
        delay={0.05}
      />
      <StatCard
        label="مانده‌ی همه‌ی قراردادها"
        value={formatMoney(totals.owedRial)}
        unit="ریال"
        icon={Banknote}
        tone={totals.owedRial > 0 ? 'danger' : 'success'}
        delay={0.1}
      />
      <StatCard
        label="اشغال تا امروز"
        value={totals.occupancy === null ? '—' : `${formatNumber(totals.occupancy)}٪`}
        icon={Percent}
        tone="info"
        delay={0.15}
      />
      <StatCard
        label="ارزش روزهای خالی"
        value={formatMoney(totals.missedRial)}
        unit="ریال"
        icon={TrendingDown}
        tone="warning"
        delay={0.2}
      />
    </div>
  )
}

function Spaces({ rows }: { rows: SpaceReport[] }) {
  return (
    <Card
      title="عملکرد هر فضا"
      subtitle="اشغال، سهم روزهای فروخته از روزهای گذشته‌ی سال است. ارزش روزهای خالی از تعرفه‌ی همان فضا حساب می‌شود."
    >
      <TableRegion label="عملکرد هر فضا">
        <table className="w-full min-w-[760px] text-small">
          <thead>
            <tr style={{ color: 'var(--text-tertiary)' }}>
              {[
                'فضا',
                'قرارداد',
                'اشغال',
                'درآمد (ریال)',
                'دریافت‌شده (ریال)',
                'روزهای خالی (ریال)',
              ].map((title) => (
                <th key={title} scope="col" className="px-3 py-3 text-right font-semibold">
                  {title}
                </th>
              ))}
            </tr>
          </thead>
          <tbody style={{ color: 'var(--text-secondary)' }}>
            {rows.map((row) => (
              <tr key={row.id} className="border-t" style={{ borderColor: 'var(--border-subtle)' }}>
                <td className="px-3 py-3">
                  {row.removed ? (
                    <span>{row.name} (حذف شده)</span>
                  ) : (
                    <Link to={`/ad-spaces/${row.id}`} className="name-link font-bold">
                      {row.name}
                    </Link>
                  )}
                  <span className="block" style={{ color: 'var(--text-tertiary)' }}>
                    {row.kindLabel}
                  </span>
                </td>
                <td className="px-3 py-3 tabular-nums">{formatNumber(row.contracts)}</td>
                <td className="px-3 py-3">
                  {row.occupancy === null ? '—' : <Meter percent={row.occupancy} />}
                </td>
                {[row.contractedRial, row.receivedRial, row.missedRial].map((amount, index) => (
                  <td key={index} className="px-3 py-3 tabular-nums">
                    {amount > 0 ? formatMoney(amount) : '—'}
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
      </TableRegion>
    </Card>
  )
}

function Meter({ percent }: { percent: number }) {
  return (
    <span className="flex items-center gap-2 tabular-nums">
      <span
        aria-hidden
        className="h-1.5 w-20 overflow-hidden rounded-full"
        style={{ backgroundColor: 'var(--surface-sunken)' }}
      >
        <span
          className="block h-full rounded-full"
          style={{ width: `${percent}%`, backgroundColor: 'var(--color-brand-500)' }}
        />
      </span>
      {formatNumber(percent)}٪
    </span>
  )
}

function Brands({ rows }: { rows: Report['brands'] }) {
  return (
    <Card title="بهترین مشتری‌ها">
      <ol className="flex flex-col gap-2 text-small" style={{ color: 'var(--text-secondary)' }}>
        {rows.map((row) => (
          <li key={row.brand} className="flex flex-wrap items-center justify-between gap-2">
            <span>
              <b style={{ color: 'var(--text-primary)' }}>{row.brand}</b>
              {' · '}
              {formatNumber(row.contracts)} قرارداد
            </span>
            <span className="tabular-nums">{formatMoney(row.contractedRial)} ریال</span>
          </li>
        ))}
      </ol>
    </Card>
  )
}
