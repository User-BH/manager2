/* تکه‌های مشترکِ «قبوض»، «بررسی پرداخت‌ها»، «صورت‌حساب‌های من» و گزارش‌ها (۱۶/۸). */
import { JALALI_MONTHS, faDigits, todayInTehran } from '@/shared/lib/jalali'
import { SelectField } from '@/shared/ui/Field'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import type { PageMeta } from '@/shared/ui/Pager'

/** قبضِ صادرشده در کارت‌ها — `BillBatchController::card` */
export interface BatchCard {
  id: number
  name: string
  typeLabel: string
  periodLabel: string
  issuedAt: string
  dueDate: string
  isOverdue: boolean
  payerLabel: string
  totalAmount: number
  collected: number
  unitsCount: number
  paidCount: number
  unpaidCount: number
  waitingCount: number
}

export interface BatchList {
  period: string
  periodLabel: string
  currency: string
  items: BatchCard[]
  meta: PageMeta
}

const TONES: Record<string, string> = {
  paid: 'emerald',
  success: 'emerald',
  partial: 'amber',
  pending: 'sky',
  unpaid: 'rose',
  rejected: 'rose',
  failed: 'rose',
}

export function StatusBadge({ status, label }: { status: string; label: string }) {
  return <ToneBadge label={label} color={TONES[status] ?? 'slate'} />
}

/** ماهِ جاریِ شمسی به شکلِ «۱۴۰۵-۰۴» ِ سرور */
export function currentPeriod(): string {
  const { jy, jm } = todayInTehran()
  return periodOf(jy, jm)
}

const periodOf = (year: number, month: number) => `${year}-${String(month).padStart(2, '0')}`

/** ماه و سال (سند: «فرمی که شامل ماه و سال می‌باشد») */
export function MonthField({
  value,
  onChange,
  prefix = '',
}: {
  value: string
  onChange: (period: string) => void
  /** پیش از نامِ دو فیلد، وقتی دو بازه کنارِ هم‌اند («از »، «تا ») */
  prefix?: string
}) {
  const [year, month] = value.split('-').map(Number)
  const now = todayInTehran().jy
  // از پنج سال پیش تا سالِ بعد؛ سالی که بیرون از این بازه در نشانی آمده هم دیده شود
  const years = Array.from({ length: 7 }, (_, i) => now + 1 - i)
  if (!years.includes(year)) years.push(year)

  return (
    <div className="grid grid-cols-2 gap-3">
      <SelectField
        label={`${prefix}ماه`}
        options={JALALI_MONTHS.map((label, i) => ({ value: i + 1, label }))}
        value={month}
        onChange={(e) => onChange(periodOf(year, Number(e.target.value)))}
      />
      <SelectField
        label={`${prefix}سال`}
        options={years.map((y) => ({ value: y, label: faDigits(y) }))}
        value={year}
        onChange={(e) => onChange(periodOf(Number(e.target.value), month))}
      />
    </div>
  )
}

/** سهمِ پرداخت‌شده از کل — در کارتِ قبض و گزارش */
export function PaidMeter({ paid, total, label }: { paid: number; total: number; label: string }) {
  const percent = total > 0 ? Math.min(100, (paid / total) * 100) : 0
  return (
    <div
      role="img"
      aria-label={label}
      title={label}
      className="h-2 w-full overflow-hidden rounded-full"
      style={{ backgroundColor: 'var(--surface-sunken)' }}
    >
      <div
        className="h-full rounded-full"
        style={{ width: `${percent}%`, backgroundColor: 'var(--color-brand-500)' }}
      />
    </div>
  )
}

/** ردیفِ «برچسب: مقدار» در جزئیات */
export function Fact({
  label,
  value,
  strong,
}: {
  label: string
  value: string | null | undefined
  strong?: boolean
}) {
  if (!value) return null
  return (
    <div className="flex items-baseline justify-between gap-3 text-small">
      <dt style={{ color: 'var(--text-tertiary)' }}>{label}</dt>
      <dd
        className={strong ? 'text-body font-extrabold tabular-nums' : 'font-semibold tabular-nums'}
        style={{ color: 'var(--text-primary)' }}
      >
        {value}
      </dd>
    </div>
  )
}
