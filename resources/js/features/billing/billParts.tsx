/* تکه‌های مشترکِ «قبوض»، «بررسی پرداخت‌ها»، «صورت‌حساب‌های من» و گزارش‌ها (۱۶/۸). */
import { forwardRef, type ComponentProps } from 'react'
import { JALALI_MONTHS, faDigits, todayInTehran } from '@/shared/lib/jalali'
import { formatMoney } from '@/shared/lib/format'
import { toAsciiDigits } from '@/shared/lib/inputFilters'
import { SelectField, TextField } from '@/shared/ui/Field'
import { CheckList, ToneBadge } from '@/shared/ui/DocumentUi'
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
  isVoid: boolean
  /** قبضِ حذف‌شده در تاریخچه می‌ماند، با زمان، حذف‌کننده و دلیلش */
  removed: {
    at: string | null
    by: string | null
    reason: string | null
    unitsCount: number
  } | null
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

/** ساکنا از همین سال عرضه می‌شود */
const FIRST_YEAR = 1405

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
  // از سالِ آغازِ ساکنا تا سالِ بعد؛ با گذرِ زمان خودش بلند می‌شود و سالِ گذشته‌ای کم نمی‌شود («جزئیات ۲»)
  const last = Math.max(todayInTehran().jy + 1, FIRST_YEAR)
  const years = Array.from({ length: last - FIRST_YEAR + 1 }, (_, i) => FIRST_YEAR + i)
  // سالی که بیرون از این بازه در نشانی یا بازه‌ی گزارش آمده هم دیده شود
  if (!years.includes(year)) years.push(year)
  years.sort((a, b) => a - b)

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

/** مبلغِ ریالیِ یک فیلد کنارِ همان به تومان، تا یک صفرِ کم یا زیاد همان لحظه دیده شود */
function rialText(value: string | undefined): string | null {
  const rial = Number(value)
  if (!value || !Number.isFinite(rial) || rial <= 0) return null
  return `${formatMoney(rial)} ریال، برابر ${formatMoney(rial / 10)} تومان`
}

/**
 * مبلغ به ریال: فقط رقم می‌پذیرد؛ حرف و نماد همان لحظه کنار می‌رود و رقمِ فارسی همان عدد است. `amount` مقدارِ فعلی برای
 * خواندنِ مبلغ زیرِ فیلد است.
 */
export const RialField = forwardRef<
  HTMLInputElement,
  ComponentProps<typeof TextField> & { amount?: string }
>(({ amount, onChange, ...props }, ref) => {
  const text = rialText(amount)
  return (
    <div className="flex flex-col gap-1">
      <TextField
        ref={ref}
        inputMode="numeric"
        autoComplete="off"
        maxLength={15}
        {...props}
        onChange={(event) => {
          const digits = toAsciiDigits(event.target.value).replace(/\D/g, '')
          if (digits !== event.target.value) event.target.value = digits
          onChange?.(event)
        }}
      />
      {text && (
        <p className="text-tiny tabular-nums" style={{ color: 'var(--text-tertiary)' }}>
          {text}
        </p>
      )}
    </div>
  )
})
RialField.displayName = 'RialField'

/** مقدارِ ثبت‌شده‌ی جریمه برای فرمِ ریالی: مبلغِ ثابت ریال می‌شود، درصد همان است */
export const penaltyInput = (type: string | null | undefined, value: number, rialRate: number) =>
  type ? String(type === 'fixed' ? value * rialRate : value) : ''

/** «تمامی واحدها» یا «واحدهای انتخابی» — در صدورِ قبض، صدورِ اجاره و صدورِ خودکار یکی است */
export function UnitsPicker({
  all,
  onAll,
  options,
  value,
  onChange,
  error,
}: {
  all: boolean
  onAll: (all: boolean) => void
  options: { value: number; label: string }[]
  value: number[]
  onChange: (ids: number[]) => void
  error?: string
}) {
  return (
    <div className="flex flex-col gap-4">
      <div className="sm:max-w-sm">
        <SelectField
          label="واحدها"
          options={[
            { value: 'all', label: 'تمامی واحدها' },
            { value: 'some', label: 'واحدهای انتخابی' },
          ]}
          value={all ? 'all' : 'some'}
          onChange={(event) => onAll(event.target.value === 'all')}
          error={all ? error : undefined}
        />
      </div>
      {!all && (
        <CheckList
          label="انتخاب واحدها"
          options={options.map((unit) => ({ ...unit, label: faDigits(unit.label) }))}
          value={value}
          onChange={onChange}
          error={error}
        />
      )}
    </div>
  )
}

export interface SentFile {
  name: string
  url: string
  isImage: boolean
}

/** پیوندِ همه‌ی فایل‌های یک رسید */
export function ReceiptLinks({ files, label = 'رسید' }: { files: SentFile[]; label?: string }) {
  return files.map((file, index) => (
    <a
      key={file.url}
      href={file.url}
      target="_blank"
      rel="noopener noreferrer"
      title={file.name}
      className="text-small underline"
      style={{ color: 'var(--color-brand-600)' }}
    >
      {files.length === 1 ? label : `${label} ${faDigits(index + 1)}`}
    </a>
  ))
}
