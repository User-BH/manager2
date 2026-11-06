import type { ReactNode } from 'react'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'

export interface RangeValue {
  range: string
  from: string
  to: string
}

const RANGES = [
  { value: 'today', label: 'امروز' },
  { value: '7d', label: '۷ روز' },
  { value: '30d', label: '۳۰ روز' },
  { value: 'month', label: 'ماهِ جاری' },
  { value: 'year', label: 'سالِ جاری' },
  { value: 'custom', label: 'بازه‌ی دلخواه' },
]

/** رشته‌ی پرس‌وجوی بازه؛ بازه‌ی دلخواهِ ناقص به سرور نمی‌رود */
export function rangeQuery(value: RangeValue): string | null {
  if (value.range !== 'custom') return `range=${value.range}`
  return value.from && value.to ? `range=custom&from=${value.from}&to=${value.to}` : null
}

/** انتخابِ بازه‌ی زمانی (سند ۶) */
export function RangePicker({
  value,
  onChange,
}: {
  value: RangeValue
  onChange: (next: RangeValue) => void
}) {
  return (
    <div className="flex flex-col gap-2">
      <div className="flex flex-wrap gap-1.5" role="group" aria-label="بازه‌ی زمانی">
        {RANGES.map((option) => (
          <button
            key={option.value}
            type="button"
            aria-pressed={value.range === option.value}
            onClick={() => onChange({ ...value, range: option.value })}
            className="rounded-full border px-3 py-1 text-small font-semibold"
            style={{
              borderColor:
                value.range === option.value ? 'var(--color-brand-500)' : 'var(--border-subtle)',
              color:
                value.range === option.value ? 'var(--color-brand-500)' : 'var(--text-secondary)',
            }}
          >
            {option.label}
          </button>
        ))}
      </div>
      {value.range === 'custom' && (
        <div className="grid gap-2 sm:grid-cols-2">
          <JalaliDatePicker
            label="از تاریخ"
            value={value.from}
            onChange={(iso) => onChange({ ...value, from: iso })}
          />
          <JalaliDatePicker
            label="تا تاریخ"
            value={value.to}
            onChange={(iso) => onChange({ ...value, to: iso })}
          />
        </div>
      )}
    </div>
  )
}

/** یک ردیفِ «برچسب: مقدار»؛ مقدارِ خالی خط تیره است، نه عددِ ساختگی */
export function Fact({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="flex flex-col gap-0.5 text-small">
      <span className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
        {label}
      </span>
      <span style={{ color: 'var(--text-primary)' }}>{children ?? '—'}</span>
    </div>
  )
}

export function AuditList({
  rows,
}: {
  rows: {
    id: number
    action: string
    description: string | null
    actor: string | null
    at: string | null
    requestId: string | null
  }[]
}) {
  if (rows.length === 0)
    return (
      <p className="text-small" style={{ color: 'var(--text-tertiary)' }}>
        رویدادی ثبت نشده است.
      </p>
    )

  return (
    <ul
      aria-label="تاریخچه"
      className="flex flex-col gap-1.5 text-small"
      style={{ color: 'var(--text-secondary)' }}
    >
      {rows.map((row) => (
        <li key={row.id}>
          <strong style={{ color: 'var(--text-primary)' }}>{row.description ?? row.action}</strong>
          {' · '}
          {[row.actor, row.at].filter(Boolean).join(' · ')}
          {row.requestId && (
            <span dir="ltr" className="ms-1 text-tiny" style={{ color: 'var(--text-tertiary)' }}>
              {row.requestId}
            </span>
          )}
        </li>
      ))}
    </ul>
  )
}
