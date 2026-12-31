import { useEffect, useMemo, useState } from 'react'
import debounce from 'lodash/debounce'
import { Search, X } from 'lucide-react'
import { toPersianDigits } from '@/shared/lib/format'
import { JALALI_MONTHS, jalaliMonthLength, todayInTehran } from '@/shared/lib/jalali'

interface SearchInputProps {
  onSearch: (query: string) => void
  placeholder?: string
  delay?: number
  /** جستجویی که با نشانی آمده */
  initial?: string
}

/**
 * جستجو با تاخیر — هر حرفی که تایپ می‌شود یک درخواست به سرور نمی‌فرستد.
 * debounce از lodash گرفته شده و با useMemo پایدار نگه داشته می‌شود تا هر
 * رندر یک نسخه‌ی تازه (و بی‌اثر) نسازد.
 */
export function SearchInput({
  onSearch,
  placeholder = 'جستجو…',
  delay = 400,
  initial = '',
}: SearchInputProps) {
  const [value, setValue] = useState(initial)

  const debounced = useMemo(() => debounce(onSearch, delay), [onSearch, delay])

  useEffect(() => () => debounced.cancel(), [debounced])

  function update(next: string) {
    setValue(next)
    debounced(next.trim())
  }

  return (
    <div className="relative w-full sm:max-w-xs">
      <Search
        size={16}
        className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2"
        style={{ color: 'var(--text-tertiary)' }}
      />
      <input
        value={value}
        onChange={(e) => update(e.target.value)}
        placeholder={placeholder}
        className="field w-full rounded-xl py-2.5 pl-9 pr-9 text-[13.5px]"
      />
      {value && (
        <button
          onClick={() => update('')}
          aria-label="پاک کردن جستجو"
          className="absolute left-2.5 top-1/2 flex h-5 w-5 -translate-y-1/2 items-center justify-center rounded-full"
          style={{ color: 'var(--text-tertiary)' }}
        >
          <X size={13} />
        </button>
      )}
    </div>
  )
}

/** ساکنا از همین سال عرضه می‌شود */
const FIRST_YEAR = 1405

const two = (value: number) => String(value).padStart(2, '0')

/**
 * فیلترِ تاریخچه‌ها با سلکتِ سال، ماه و (اگر بخواهید) روز («جزئیات ۴»، بندهای ۱۰ و ۱۴). مقدار «۱۴۰۵»، «۱۴۰۵-۰۷» یا «۱۴۰۵-۰۷-۱۲»
 * است و خالی یعنی همه؛ ماه یا روزِ بی سال، همین سال و ماه را می‌گیرد.
 */
export function DateSelects({
  value,
  onChange,
  withDay = false,
  yearRequired = false,
}: {
  value: string
  onChange: (next: string) => void
  withDay?: boolean
  /** «همه‌ی سال‌ها» ندارد؛ همیشه یک سال انتخاب است */
  yearRequired?: boolean
}) {
  const [year = 0, month = 0, day = 0] = value === '' ? [] : value.split('-').map(Number)
  const today = todayInTehran()
  const last = Math.max(today.jy, FIRST_YEAR)
  const years = Array.from({ length: last - FIRST_YEAR + 1 }, (_, i) => last - i)

  function pick(y: number, m: number, d: number) {
    const jy = y || (m || d ? last : 0)
    const jm = m || (d ? today.jm : 0)
    if (!jy) return onChange('')
    if (!jm) return onChange(String(jy))
    const jd = Math.min(d, jalaliMonthLength(jy, jm))
    onChange(`${jy}-${two(jm)}${jd ? `-${two(jd)}` : ''}`)
  }

  const days = jalaliMonthLength(year || last, month || today.jm)
  return (
    <>
      {withDay && (
        <FilterSelect
          label="روز"
          all="روز"
          value={day}
          options={Array.from({ length: days }, (_, i) => [i + 1, toPersianDigits(String(i + 1))])}
          onChange={(next) => pick(year, month, Number(next))}
        />
      )}
      <FilterSelect
        label="ماه"
        // سه سلکتِ کنارِ هم در موبایل جای «همه‌ی …» را ندارند و متن بریده می‌شد
        all={withDay ? 'ماه' : 'همه‌ی ماه‌ها'}
        value={month}
        options={JALALI_MONTHS.map((name, i) => [i + 1, name])}
        onChange={(next) => pick(year, Number(next), Number(next) ? day : 0)}
      />
      <FilterSelect
        label="سال"
        all={yearRequired ? null : withDay ? 'سال' : 'همه‌ی سال‌ها'}
        value={year}
        options={years.map((y) => [y, toPersianDigits(String(y))])}
        onChange={(next) => (Number(next) ? pick(Number(next), month, day) : onChange(''))}
      />
    </>
  )
}

/** سلکتِ فیلتر کنارِ جستجو؛ گزینه‌ی اول «همه» است */
export function FilterSelect({
  label,
  all,
  value,
  options,
  onChange,
}: {
  label: string
  /** `null` یعنی گزینه‌ی «همه» ندارد */
  all: string | null
  value: string | number
  options: readonly (readonly [string | number, string])[]
  onChange: (next: string) => void
}) {
  return (
    <select
      aria-label={label}
      value={value || ''}
      onChange={(event) => onChange(event.target.value)}
      className="field min-w-0 rounded-xl px-3 py-2.5 text-small"
    >
      {all !== null && <option value="">{all}</option>}
      {options.map(([key, text]) => (
        <option key={key} value={key}>
          {text}
        </option>
      ))}
    </select>
  )
}
