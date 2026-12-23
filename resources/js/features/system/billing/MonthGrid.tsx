import { formatNumber } from '@/shared/lib/format'

export interface MonthTotal {
  period: string
  label: string
  count: number
  total: number
  totalLabel: string
}

/** دوازده ماهِ سال و «کل سال»؛ هر خانه جمعِ خودش را دارد و جزئیاتِ همان بازه را باز می‌کند */
export function MonthGrid({
  year,
  yearTotal,
  months,
  selected,
  onSelect,
}: {
  year: string
  yearTotal: string
  months: MonthTotal[]
  selected: string
  onSelect: (period: string) => void
}) {
  const cells = [
    { period: year, label: 'کل سال', note: '', totalLabel: yearTotal },
    ...months.map((month) => ({
      ...month,
      note: month.count > 0 ? `${formatNumber(month.count)} خرید` : 'بدون خرید',
    })),
  ]

  return (
    <div
      role="group"
      aria-label="انتخاب ماه"
      className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5"
    >
      {cells.map((cell) => {
        const active = cell.period === selected
        return (
          <button
            key={cell.period}
            type="button"
            aria-pressed={active}
            onClick={() => onSelect(cell.period)}
            className="rounded-xl border p-3 text-start"
            style={{
              borderColor: active ? 'var(--color-brand-500)' : 'var(--border-subtle)',
              backgroundColor: active ? 'var(--surface-sunken)' : 'transparent',
              color: 'var(--text-primary)',
            }}
          >
            <span className="flex items-baseline justify-between gap-2 text-small font-semibold">
              {cell.label}
              <span className="text-micro font-normal" style={{ color: 'var(--text-tertiary)' }}>
                {cell.note}
              </span>
            </span>
            <span className="mt-1 block text-body font-bold tabular-nums">{cell.totalLabel}</span>
          </button>
        )
      })}
    </div>
  )
}
