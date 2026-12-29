import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { CircleCheck, Clock3, KeyRound, Receipt, TrendingDown, TrendingUp } from 'lucide-react'
import {
  Card,
  ExportBar,
  PageHeader,
  SectionCards,
  TableRegion,
  type SectionCard,
} from '@/shared/ui/Card'
import { SelectField } from '@/shared/ui/Field'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { DashboardSkeleton } from '@/shared/ui/Skeleton'
import { StatCard } from '@/shared/ui/StatCard'
import { useDocumentTitle } from '@/shared/hooks'
import { UpgradeNotice, useEntitlement } from '@/shared/layout/DashboardGuards'
import { api } from '@/shared/lib/api'
import { formatMoney, formatNumber, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useAuth } from '@/shared/stores/authStore'
import { MonthField, currentPeriod } from '../billParts'
import { InvoiceBundles } from './InvoiceBundles'

interface Bar {
  label: string
  total: number
  paid: number
}

interface ReportRow {
  id: number
  name: string
  period: string
  unit: string
  payer: string | null
  base: number
  penalty: number
  total: number
  paid: number
  remaining: number
  status: string
  paidAt: string | null
  method: string | null
}

interface Report {
  title: string
  rangeLabel: string
  currency: string
  totals: { count: number; billed: number; paid: number; remaining: number; penalty: number }
  statuses: { key: string; label: string; count: number; amount: number }[]
  units: Bar[]
  months: Bar[]
  bills: Bar[]
  rows: ReportRow[]
  truncated: boolean
}

type Kind = 'bill' | 'rent'

/** مسکونی فقط قبوض دارد و همان را باز می‌کند؛ تجاری برای هر دفتر یک کارت (سندهای مدیر و واحد، «گزارشات») */
function useCommercial(): boolean {
  return (useAuth().user?.complex?.type ?? 'residential') === 'commercial'
}

export function ManagerReportsPage() {
  const commercial = useCommercial()
  return commercial ? (
    <ReportCards
      cards={[
        {
          to: '/reports/rent',
          icon: KeyRound,
          title: 'اجاره‌بها',
          text: 'اجاره‌ی هر واحد و پرداخت آن',
        },
        {
          to: '/reports/bills',
          icon: Receipt,
          title: 'قبوض و شارژ',
          text: 'سهم هر واحد، وضعیت و زمان پرداخت',
        },
        {
          to: '/reports/expenses',
          icon: TrendingDown,
          title: 'هزینه‌ها',
          text: 'به تفکیک دسته و ماه',
        },
        { to: '/reports/incomes', icon: TrendingUp, title: 'درآمدها', text: 'به تفکیک دسته و ماه' },
      ]}
    />
  ) : (
    <BillReport />
  )
}

export function MyReportsPage() {
  const commercial = useCommercial()
  return commercial ? (
    <ReportCards
      cards={[
        {
          to: '/my-reports/bills',
          icon: Receipt,
          title: 'صورت‌حساب',
          text: 'قبوض و اجاره‌بهای واحد شما',
        },
        {
          to: '/my-reports/expenses',
          icon: TrendingDown,
          title: 'هزینه‌ها',
          text: 'هزینه‌هایی که خودتان ثبت کرده‌اید',
        },
        {
          to: '/my-reports/incomes',
          icon: TrendingUp,
          title: 'درآمدها',
          text: 'درآمدهایی که خودتان ثبت کرده‌اید',
        },
      ]}
    />
  ) : (
    <BillReport mine />
  )
}

function ReportCards({ cards }: { cards: SectionCard[] }) {
  useDocumentTitle('گزارشات')
  return (
    <div className="flex flex-col gap-5">
      <PageHeader title="گزارشات" />
      <SectionCards cards={cards} />
    </div>
  )
}

export const BillReportPage = () => <BillReport kind="bill" back="/reports" />
export const RentReportPage = () => <BillReport kind="rent" back="/reports" />
/** گزارشِ صورت‌حساب‌های خودِ واحد (سندِ «واحد»، مالی ۲)؛ قبض و اجاره با هم */
export const MyBillReportPage = () => <BillReport mine back="/my-reports" />

/**
 * گزارشِ قبوض (۱۶/۸؛ سندِ «مدیر»، مالی ۳): جزئیاتِ هر ماه با نمودار، PDF، Excel و چاپ. هر سه همین فیلتر و همین اعدادند
 * (`BillReport` ِ سرور).
 */
function BillReport({ mine = false, kind, back }: { mine?: boolean; kind?: Kind; back?: string }) {
  const title = kind === 'rent' ? 'گزارش اجاره‌بها' : mine ? 'گزارش صورت‌حساب' : 'گزارش قبوض و شارژ'
  useDocumentTitle(title)
  const files = useEntitlement('reports')
  const [from, setFrom] = useState(currentPeriod)
  const [to, setTo] = useState(currentPeriod)
  const [state, setState] = useState('')
  const params = `from=${from}&to=${to}${state && `&state=${state}`}${kind ? `&kind=${kind}` : ''}`
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.reports.bills(mine, params),
    queryFn: ({ signal }) =>
      mine
        ? api<Report>(`/my-reports/bills?${params}`, { signal })
        : api<Report>(`/reports/bills?${params}`, { signal }),
  })
  const file = mine ? '/my-reports/bills' : '/reports/bills'

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title={title} text={data?.rangeLabel} back={back}>
        <ExportBar
          links={
            files
              ? [
                  { label: 'PDF', href: `${file}.pdf?${params}` },
                  { label: 'Excel', href: `${file}.xlsx?${params}` },
                ]
              : []
          }
        />
      </PageHeader>
      {!files && (
        <UpgradeNotice feature="reports" label="گزارش‌گیری با خروجی فایل" canUpgrade={!mine} />
      )}

      <Card className="no-print">
        <div className="grid gap-3 lg:grid-cols-[2fr_2fr_1fr] lg:items-end">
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
          <SelectField
            label="وضعیت پرداخت"
            placeholder="همه"
            options={[
              { value: 'paid', label: 'پرداخت‌شده' },
              { value: 'unpaid', label: 'پرداخت‌نشده' },
            ]}
            value={state}
            onChange={(e) => setState(e.target.value)}
          />
        </div>
      </Card>

      {isLoading && <DashboardSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data &&
        (data.rows.length === 0 ? (
          <Card>
            <EmptyState
              message={`در ${data.rangeLabel} ${kind === 'rent' ? 'اجاره‌بهایی' : 'قبضی'} نیست.`}
            />
          </Card>
        ) : (
          <div className="print-area flex flex-col gap-5">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
              <StatCard
                label="صادرشده"
                value={formatMoney(data.totals.billed)}
                unit={data.currency}
                icon={Receipt}
                tone="info"
              />
              <StatCard
                label="پرداخت‌شده"
                value={formatMoney(data.totals.paid)}
                unit={data.currency}
                icon={CircleCheck}
                tone="success"
              />
              <StatCard
                label="مانده"
                value={formatMoney(data.totals.remaining)}
                unit={data.currency}
                icon={Clock3}
                tone={data.totals.remaining > 0 ? 'danger' : 'success'}
              />
            </div>

            <StatusChart rows={data.statuses} total={data.totals.count} />
            <div className="grid gap-5 lg:grid-cols-2">
              {!mine && <BarChart title="سهم هر واحد" bars={data.units} currency={data.currency} />}
              <BarChart
                title={kind === 'rent' ? 'اجاره‌ها' : 'قبض‌ها'}
                bars={data.bills}
                currency={data.currency}
              />
              {data.months.length > 1 && (
                <BarChart title="ماه به ماه" bars={data.months} currency={data.currency} />
              )}
            </div>
            <DetailTable rows={data.rows} mine={mine} truncated={data.truncated} />
            {!mine && (
              <InvoiceBundles
                filters={Object.fromEntries(new URLSearchParams(params))}
                rangeLabel={data.rangeLabel}
              />
            )}
          </div>
        ))}
    </div>
  )
}

// خنثی: «مانده» وضعیت نیست، بخشِ پرنشده‌ی همان میله است
const REMAINING = 'color-mix(in srgb, var(--text-tertiary) 45%, transparent)'

const STATUS_FILL: Record<string, string> = {
  paid: 'var(--state-success)',
  partial: 'var(--state-warning)',
  pending: 'var(--state-info)',
  unpaid: 'var(--color-danger)',
}

/** سهمِ هر وضعیت از کلِ قبض‌ها در یک نوار، با برچسب و عدد کنارش — رنگ به‌تنهایی معنا نمی‌رساند */
function StatusChart({ rows, total }: { rows: Report['statuses']; total: number }) {
  const percent = (count: number) => Math.round((count / Math.max(1, total)) * 100)
  return (
    <Card title="وضعیت پرداخت">
      <div className="flex h-4 gap-0.5" role="img" aria-label="سهم هر وضعیت از قبض‌ها">
        {rows.map((row) => (
          <div
            key={row.key}
            data-tip={`${row.label}: ${formatNumber(row.count)} قبض (${formatNumber(percent(row.count))}٪)`}
            className="rounded-[4px]"
            style={{ flexGrow: row.count, backgroundColor: STATUS_FILL[row.key] }}
          />
        ))}
      </div>
      <ul className="mt-3 flex flex-wrap gap-x-6 gap-y-2 text-small">
        {rows.map((row) => (
          <li
            key={row.key}
            className="flex items-center gap-2"
            style={{ color: 'var(--text-secondary)' }}
          >
            <span
              aria-hidden
              className="h-2.5 w-2.5 rounded-full"
              style={{ backgroundColor: STATUS_FILL[row.key] }}
            />
            {row.label}: {formatNumber(row.count)} قبض ({formatNumber(percent(row.count))}٪)
          </li>
        ))}
      </ul>
    </Card>
  )
}

/** میله‌ها روی یک مقیاس‌اند: طولِ کل مبلغِ قبض، بخشِ پُررنگ پرداخت‌شده */
function BarChart({ title, bars, currency }: { title: string; bars: Bar[]; currency: string }) {
  const max = Math.max(1, ...bars.map((bar) => bar.total))
  return (
    <Card title={title}>
      <ul className="flex flex-col gap-3">
        {bars.map((bar) => (
          <li
            key={bar.label}
            data-tip={`${bar.label}: ${formatMoney(bar.paid)} پرداخت‌شده از ${formatMoney(bar.total)} ${currency}`}
          >
            <p className="flex justify-between gap-3 text-small">
              <span className="truncate" style={{ color: 'var(--text-secondary)' }}>
                {bar.label}
              </span>
              <span className="shrink-0 tabular-nums" style={{ color: 'var(--text-primary)' }}>
                {formatMoney(bar.paid)} از {formatMoney(bar.total)}
              </span>
            </p>
            <div className="mt-1.5 flex h-2.5 gap-0.5" aria-hidden>
              {bar.paid > 0 && (
                <div
                  className="rounded-[4px]"
                  style={{
                    width: `${(bar.paid / max) * 100}%`,
                    backgroundColor: 'var(--color-brand-500)',
                  }}
                />
              )}
              {bar.total > bar.paid && (
                <div
                  className="rounded-[4px]"
                  style={{
                    width: `${((bar.total - bar.paid) / max) * 100}%`,
                    backgroundColor: REMAINING,
                  }}
                />
              )}
            </div>
          </li>
        ))}
      </ul>
      <p className="mt-4 flex gap-4 text-tiny" style={{ color: 'var(--text-tertiary)' }}>
        {[
          ['پرداخت‌شده', 'var(--color-brand-500)'],
          ['مانده', REMAINING],
        ].map(([label, color]) => (
          <span key={label} className="flex items-center gap-1.5">
            <span aria-hidden className="h-2 w-3 rounded-sm" style={{ backgroundColor: color }} />
            {label}
          </span>
        ))}
      </p>
    </Card>
  )
}

function DetailTable({
  rows,
  mine,
  truncated,
}: {
  rows: ReportRow[]
  mine: boolean
  truncated: boolean
}) {
  return (
    <Card title="جزئیات">
      <TableRegion label="جزئیات">
        <table
          className="w-full min-w-[820px] text-small"
          style={{ color: 'var(--text-secondary)' }}
        >
          <thead style={{ color: 'var(--text-tertiary)' }}>
            <tr>
              {[
                'قبض',
                'ماه',
                'واحد',
                ...(mine ? [] : ['پرداخت‌کننده']),
                'سهم',
                'جریمه',
                'پرداخت‌شده',
                'مانده',
                'وضعیت',
                'زمان پرداخت',
                'نوع پرداخت',
              ].map((head) => (
                <th key={head} className="px-2 pb-3 text-start font-medium">
                  {head}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {rows.map((row) => (
              <tr key={row.id} className="border-t" style={{ borderColor: 'var(--border-subtle)' }}>
                <td className="px-2 py-2.5 font-semibold" style={{ color: 'var(--text-primary)' }}>
                  {row.name}
                </td>
                <td className="px-2 py-2.5">{row.period}</td>
                <td className="px-2 py-2.5">{toPersianDigits(row.unit)}</td>
                {!mine && <td className="px-2 py-2.5">{row.payer ?? '—'}</td>}
                <td className="px-2 py-2.5 tabular-nums">{formatMoney(row.base)}</td>
                <td className="px-2 py-2.5 tabular-nums">{formatMoney(row.penalty)}</td>
                <td className="px-2 py-2.5 tabular-nums">{formatMoney(row.paid)}</td>
                <td className="px-2 py-2.5 tabular-nums">{formatMoney(row.remaining)}</td>
                <td className="px-2 py-2.5">{row.status}</td>
                <td className="px-2 py-2.5 tabular-nums">{row.paidAt ?? '—'}</td>
                <td className="px-2 py-2.5">{row.method ?? '—'}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </TableRegion>
      {truncated && (
        <p className="mt-2 text-small" style={{ color: 'var(--color-danger)' }}>
          ردیف‌ها به سقف گزارش رسید؛ بازه را کوتاه‌تر کنید.
        </p>
      )}
    </Card>
  )
}
