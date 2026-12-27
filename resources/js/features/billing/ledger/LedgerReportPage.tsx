import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Banknote, CalendarDays, Hash } from 'lucide-react'
import { Card, ExportBar, PageHeader, TableRegion } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { DashboardSkeleton } from '@/shared/ui/Skeleton'
import { StatCard } from '@/shared/ui/StatCard'
import { useDocumentTitle } from '@/shared/hooks'
import { UpgradeNotice, useEntitlement } from '@/shared/layout/DashboardGuards'
import { api } from '@/shared/lib/api'
import { formatMoney, formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { MonthField, currentPeriod } from '../billParts'
import { MonthBars, TypeDonut } from '@/shared/ui/MoneyCharts'
import { LEDGER_TEXT, type LedgerKind, type LedgerReport } from './ledgerData'

export const ExpensesReportPage = () => <Gate kind="expenses" />
export const IncomesReportPage = () => <Gate kind="incomes" />
export const MyExpensesReportPage = () => <Gate kind="expenses" mine />
export const MyIncomesReportPage = () => <Gate kind="incomes" mine />

function Gate({ kind, mine = false }: { kind: LedgerKind; mine?: boolean }) {
  const text = LEDGER_TEXT[kind]
  useDocumentTitle(text.report)
  if (!useEntitlement(kind))
    return <UpgradeNotice feature={kind} label={text.report} canUpgrade={!mine} />
  return <Report kind={kind} mine={mine} />
}

/** گزارشِ هزینه‌ها یا درآمدها (۱۶/۹؛ سندهای تجاری): نمودار، جزئیاتِ کامل، PDF، Excel و چاپ از همان اعداد. */
function Report({ kind, mine }: { kind: LedgerKind; mine: boolean }) {
  const text = LEDGER_TEXT[kind]
  const [from, setFrom] = useState(currentPeriod)
  const [to, setTo] = useState(currentPeriod)
  const params = `from=${from}&to=${to}`
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.ledger.report(kind, mine, params),
    queryFn: ({ signal }) =>
      mine
        ? api<LedgerReport>(`/my-ledger/${kind}/report?${params}`, { signal })
        : api<LedgerReport>(`/ledger/${kind}/report?${params}`, { signal }),
  })
  const back = mine ? '/my-reports' : '/reports'

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title={text.report} text={data?.rangeLabel} back={back}>
        <ExportBar
          links={[
            { label: 'PDF', href: `${back}/${kind}.pdf?${params}` },
            { label: 'Excel', href: `${back}/${kind}.xlsx?${params}` },
          ]}
        />
      </PageHeader>

      <Card className="no-print">
        <div className="grid gap-3 lg:grid-cols-2">
          <MonthField
            prefix="از "
            value={from}
            onChange={(next) => {
              setFrom(next)
              if (next > to) setTo(next)
            }}
          />
          <MonthField
            prefix="تا "
            value={to}
            onChange={(next) => {
              setTo(next)
              if (next < from) setFrom(next)
            }}
          />
        </div>
      </Card>

      {isLoading && <DashboardSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data &&
        (data.rows.length === 0 ? (
          <Card>
            <EmptyState message={`در ${data.rangeLabel} ${text.any} ثبت نشده است.`} />
          </Card>
        ) : (
          <div className="print-area flex flex-col gap-5">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
              <StatCard
                label="جمع"
                value={formatMoney(data.total)}
                unit={data.currency}
                icon={Banknote}
              />
              <StatCard
                label="میانگین هر ماه"
                value={formatMoney(data.average)}
                unit={data.currency}
                icon={CalendarDays}
                tone="info"
              />
              <StatCard label="تعداد" value={formatNumber(data.count)} icon={Hash} tone="info" />
            </div>
            <div className="grid gap-5 lg:grid-cols-2">
              <TypeDonut rows={data.types} currency={data.currency} />
              {data.months.length > 1 && (
                <MonthBars months={data.months} currency={data.currency} />
              )}
            </div>
            <Card title="جزئیات">
              <TableRegion label="جزئیات">
                <table
                  className="w-full min-w-[620px] text-small"
                  style={{ color: 'var(--text-secondary)' }}
                >
                  <thead style={{ color: 'var(--text-tertiary)' }}>
                    <tr>
                      {['تاریخ', 'نام', 'دسته', 'مبلغ', 'توضیحات'].map((head) => (
                        <th key={head} className="px-2 pb-3 text-start font-medium">
                          {head}
                        </th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {data.rows.map((row) => (
                      <tr
                        key={row.id}
                        className="border-t"
                        style={{ borderColor: 'var(--border-subtle)' }}
                      >
                        <td className="px-2 py-2.5 tabular-nums">{row.date ?? '—'}</td>
                        <td
                          className="px-2 py-2.5 font-semibold"
                          style={{ color: 'var(--text-primary)' }}
                        >
                          {row.title}
                        </td>
                        <td className="px-2 py-2.5">{row.typeLabel}</td>
                        <td className="px-2 py-2.5 tabular-nums">{formatMoney(row.amount)}</td>
                        <td className="px-2 py-2.5">{row.description ?? '—'}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </TableRegion>
              {data.truncated && (
                <p className="mt-2 text-small" style={{ color: 'var(--color-danger)' }}>
                  ردیف‌ها به سقف گزارش رسید؛ بازه را کوتاه‌تر کنید.
                </p>
              )}
            </Card>
          </div>
        ))}
    </div>
  )
}
