import { useState } from 'react'
import { Card } from '@/shared/ui/Card'
import { formatMoney, formatNumber } from '@/shared/lib/format'

export interface Share {
  label: string
  total: number
}

export interface MonthTotal {
  period: string
  label: string
  total: number
}

const SLOTS = 6
const REST = 'color-mix(in srgb, var(--text-tertiary) 70%, transparent)'

/** شش دسته‌ی بزرگ رنگِ خودشان را دارند و بقیه با هم خاکستری‌اند؛ رنگِ ساختگیِ هفتم خواندنی نیست */
function sliced(rows: Share[]) {
  const sum = Math.max(
    1,
    rows.reduce((total, row) => total + row.total, 0),
  )
  const rest = rows.slice(SLOTS)
  const shown = rows
    .slice(0, SLOTS)
    .map((row, i) => ({ label: row.label, total: row.total, color: `var(--chart-${i + 1})` }))
  if (rest.length > 0)
    shown.push({
      label: 'بقیه‌ی دسته‌ها',
      total: rest.reduce((total, row) => total + row.total, 0),
      color: REST,
    })

  let start = 0
  return shown.map((slice) => {
    const percent = (slice.total / sum) * 100
    const piece = { ...slice, percent, start }
    start += percent
    return piece
  })
}

/** نمودارِ دایره‌ایِ دسته‌ها (سند: «نمودار دایره‌ای و میله‌ای»)؛ نام و مبلغِ هر رنگ کنارش نوشته شده */
export function TypeDonut({
  rows,
  currency,
  title = 'به تفکیک دسته',
}: {
  rows: Share[]
  currency: string
  title?: string
}) {
  const slices = sliced(rows)
  return (
    <Card title={title}>
      <div className="flex flex-col items-center gap-6 sm:flex-row">
        <svg
          viewBox="0 0 120 120"
          role="img"
          aria-label={`سهم هر دسته: ${slices.map((s) => `${s.label} ${formatNumber(Math.round(s.percent))}٪`).join('، ')}`}
          className="h-40 w-40 shrink-0 -rotate-90"
        >
          {slices.map((slice) => (
            <circle
              key={slice.label}
              cx={60}
              cy={60}
              r={46}
              fill="none"
              strokeWidth={24}
              pathLength={100}
              strokeDasharray={`${Math.max(0.4, slice.percent - (slices.length > 1 ? 0.7 : 0))} 100`}
              strokeDashoffset={-slice.start}
              style={{ stroke: slice.color }}
              data-tip={`${slice.label}: ${formatMoney(slice.total)} ${currency} (${formatNumber(Math.round(slice.percent))}٪)`}
            />
          ))}
        </svg>
        <ul className="flex w-full min-w-0 flex-col gap-2 text-small">
          {slices.map((slice) => (
            <li
              key={slice.label}
              className="flex items-center gap-2"
              data-tip={`${slice.label}: ${formatMoney(slice.total)} ${currency}`}
            >
              <span
                aria-hidden
                className="h-2.5 w-2.5 shrink-0 rounded-full"
                style={{ backgroundColor: slice.color }}
              />
              <span className="min-w-0 flex-1 truncate" style={{ color: 'var(--text-secondary)' }}>
                {slice.label} ({formatNumber(Math.round(slice.percent))}٪)
              </span>
              <span
                className="shrink-0 font-semibold tabular-nums"
                style={{ color: 'var(--text-primary)' }}
              >
                {formatMoney(slice.total)}
              </span>
            </li>
          ))}
        </ul>
      </div>
    </Card>
  )
}

/** جمعِ هر ماه؛ مبلغِ ماهی که رویش باشید (یا بزنید) بالای نمودار نوشته می‌شود */
export function MonthBars({ months, currency }: { months: MonthTotal[]; currency: string }) {
  const [active, setActive] = useState<string | null>(null)
  const max = Math.max(1, ...months.map((month) => month.total))
  const current = months.find((month) => month.period === active) ?? months[months.length - 1]

  return (
    <Card title="ماه به ماه">
      <p role="status" className="text-small" style={{ color: 'var(--text-secondary)' }}>
        {current.label}:{' '}
        <strong className="tabular-nums" style={{ color: 'var(--text-primary)' }}>
          {formatMoney(current.total)}
        </strong>{' '}
        {currency}
      </p>
      <ol className="mt-4 flex h-40 items-stretch gap-1 sm:gap-2">
        {months.map((month) => (
          <li key={month.period} className="flex min-w-0 flex-1">
            <button
              type="button"
              aria-label={`${month.label}: ${formatMoney(month.total)} ${currency}`}
              data-tip={`${month.label}: ${formatMoney(month.total)} ${currency}`}
              onClick={() => setActive(month.period)}
              onMouseEnter={() => setActive(month.period)}
              onFocus={() => setActive(month.period)}
              className="flex w-full min-w-0 flex-col items-center gap-1.5"
            >
              <span
                className="flex w-full flex-1 items-end justify-center border-b"
                style={{ borderColor: 'var(--border-default)' }}
              >
                <span
                  className="w-full max-w-6 rounded-t-[4px] transition-opacity"
                  style={{
                    height: `${(month.total / max) * 100}%`,
                    backgroundColor: 'var(--color-brand-500)',
                    opacity: month.period === current.period ? 1 : 0.55,
                  }}
                />
              </span>
              <span
                className="w-full truncate text-center text-micro"
                style={{ color: 'var(--text-tertiary)' }}
              >
                {month.label.split(' ')[0]}
              </span>
            </button>
          </li>
        ))}
      </ol>
    </Card>
  )
}
