import {
  forwardRef,
  useEffect,
  useId,
  useRef,
  useState,
  type ChangeEvent,
  type ComponentProps,
  type FocusEvent,
  type KeyboardEvent,
} from 'react'
import DatePickerModule, { type DateObject } from 'react-multi-date-picker'
import persian from 'react-date-object/calendars/persian'
import persian_fa from 'react-date-object/locales/persian_fa'
import { TextField } from './Field'
import { formatNumber, toPersianDigits } from '@/shared/lib/format'
import { toAsciiDigits } from '@/shared/lib/inputFilters'
import './jalali.css'

/*
 * react-multi-date-picker یک ماژول CommonJS با `__esModule: true` است و
 * کامپوننت را زیر `.default` می‌گذارد. اینتراپِ rolldown گاهی به‌جای همان
 * default، کل namespace را به import پیش‌فرض می‌دهد؛ آن‌وقت رندرِ
 * `<DatePicker>` با «element type is invalid» می‌ترکد. این خط هر دو حالت را
 * می‌پذیرد: اگر namespace بود default را برمی‌دارد، وگرنه خودش کامپوننت است.
 */
const DatePicker =
  (DatePickerModule as { default?: typeof DatePickerModule }).default ?? DatePickerModule

/**
 * انتخابگر تاریخِ شمسی.
 *
 * مقدار در فرم به‌صورت میلادی ISO («YYYY-MM-DD») نگه داشته می‌شود، چون
 * دیتابیس و اعتبارسنجی سرور با همان کار می‌کنند؛ ولی به کاربر تقویم شمسی
 * نشان داده و انتخابش هم شمسی است. تبدیل رفت‌وبرگشت همین‌جا انجام می‌شود، پس
 * بقیه‌ی فرم اصلاً درگیر تقویم نیست.
 */
function toGregorianISO(date: DateObject | null): string {
  if (!date) return ''

  // toDate() معادلِ میلادیِ همان روزِ شمسی را به‌صورت Date جاوااسکریپت می‌دهد.
  // اجزا را دستی می‌چینیم تا منطقه‌ی زمانی روی تاریخِ خالی اثر نگذارد.
  const d = date.toDate()
  const year = d.getFullYear()
  const month = String(d.getMonth() + 1).padStart(2, '0')
  const day = String(d.getDate()).padStart(2, '0')

  return `${year}-${month}-${day}`
}

export function JalaliDatePicker({
  label,
  value,
  onChange,
  error,
  opens = 'top',
  placeholder = 'انتخاب تاریخ',
  maxToday = false,
}: {
  label: string
  /** میلادی ISO یا رشته‌ی خالی. */
  value: string
  onChange: (isoDate: string) => void
  error?: string
  /** فیلدِ بالای صفحه `bottom` می‌خواهد؛ وگرنه سرآیندِ ماه و سال از بالای صفحه بیرون می‌زند (۱۶/۴) */
  opens?: 'top' | 'bottom'
  placeholder?: string
  /** جلوی انتخاب تاریخِ آینده را می‌گیرد (مثلاً برای تاریخ تولد). */
  maxToday?: boolean
}) {
  const id = useId()

  return (
    <div className="flex flex-col gap-1.5">
      <label
        htmlFor={id}
        className="text-[13px] font-medium"
        style={{ color: 'var(--text-secondary)' }}
      >
        {label}
      </label>

      <DatePicker
        id={id}
        calendar={persian}
        locale={persian_fa}
        // مقدارِ میلادی به‌صورت Date داده می‌شود تا کتابخانه خودش معادل شمسی
        // را نمایش دهد؛ اگر رشته می‌دادیم آن را شمسی تفسیر می‌کرد و غلط می‌شد.
        value={value ? new Date(value) : ''}
        onChange={(date) => onChange(toGregorianISO(date))}
        format="YYYY/MM/DD"
        maxDate={maxToday ? new Date() : undefined}
        // فقط از تقویم؛ تایپ دستیِ تاریخ خطای فرمت می‌سازد
        editable={false}
        // ظاهر و حالت از `.field` (مرحلهٔ ۷ · فاز ۱). کتابخانه صفتِ دلخواه را به
        // ورودی نمی‌دهد، پس حالتِ خطا اینجا کلاس است نه `aria-invalid`.
        inputClass={error ? 'field jalali-input jalali-input-error' : 'field jalali-input'}
        containerClassName="jalali-container"
        // همیشه یک سمت (پیش‌فرض بالا) باز شود و با عوض شدن ماه (که ارتفاع تقویم کمی
        // فرق می‌کند) بالا-پایین نپرد. fixMainPosition جلوی چرخشِ خودکارِ
        // popper را می‌گیرد.
        calendarPosition={`${opens}-right`}
        fixMainPosition
        placeholder={placeholder}
        arrow={false}
      />

      {error && (
        <p className="text-xs" style={{ color: 'var(--color-danger)' }}>
          {error}
        </p>
      )}
    </div>
  )
}

const pad = (value: number) => String(value).padStart(2, '0')
const HOURS = Array.from({ length: 24 }, (_, i) => pad(i))
const MINUTES = Array.from({ length: 12 }, (_, i) => pad(i * 5))
const TIME = /^([01]\d|2[0-3]):[0-5]\d$/

/** «100» ← «01:00»، «1300» ← «13:00»، «9» ← «09:00»؛ آنچه ساعت نیست دست نمی‌خورد تا خطایش گفته شود */
function readTime(raw: string): string {
  const text = toAsciiDigits(raw).trim()
  const [hour, minute] = text.includes(':')
    ? text.split(':')
    : text.length <= 2
      ? [text, '']
      : [text.slice(0, -2), text.slice(-2)]
  if (!/^\d{1,2}$/.test(hour) || !/^\d{0,2}$/.test(minute ?? '')) return text
  const time = `${hour.padStart(2, '0')}:${(minute ?? '').padStart(2, '0')}`
  return TIME.test(time) ? time : text
}

/** «۱ بعدازظهر»؛ کنارِ ساعتِ ۲۴ ساعته تا اشتباه نشود */
function spoken(time: string): string {
  const [hour, minute] = time.split(':').map(Number)
  const part =
    hour < 5 ? 'بامداد' : hour < 12 ? 'صبح' : hour === 12 ? 'ظهر' : hour < 19 ? 'بعدازظهر' : 'شب'
  const twelve = hour % 12 || 12
  return `${formatNumber(twelve)}${minute ? ` و ${formatNumber(minute)} دقیقه‌ی` : ''} ${part}`
}

/**
 * ساعتِ ۲۴ ساعته، بی AM و PM («جزئیات ۴»، بندِ ۸): کلیک روی هر جای ورودی فهرستِ ساعت و دقیقه را باز می‌کند و نوشتن هم می‌شود
 * («1300» همان ۱۳:۰۰ است). ورودیِ متنیِ معمولی است، پس با `register` و با `value` هر دو کار می‌کند.
 */
export const TimeField = forwardRef<
  HTMLInputElement,
  Omit<ComponentProps<typeof TextField>, 'type'> & { bare?: boolean }
>(({ bare = false, onBlur, onKeyDown, onChange, ...props }, ref) => {
  const input = useRef<HTMLInputElement | null>(null)
  const panel = useRef<HTMLDivElement>(null)
  /** انگشت یا ماوس روی خودِ فهرست (نوارِ اسکرول هم): برداشته‌شدنِ فوکوس فهرست را نمی‌بندد («جزئیات ۵»، بندِ ۵) */
  const pressing = useRef(false)
  const [open, setOpen] = useState(false)
  const [time, setTime] = useState('')

  /** مثلِ نوشتنِ خودِ کاربر: رویدادِ واقعی، تا React Hook Form و ورودیِ کنترل‌شده هر دو بشنوند */
  function write(next: string) {
    const element = input.current
    if (!element || element.value === next) return
    Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set?.call(element, next)
    element.dispatchEvent(new Event('input', { bubbles: true }))
  }

  function show() {
    setTime(readTime(input.current?.value ?? ''))
    setOpen(true)
  }

  useEffect(() => {
    if (!open) return
    panel.current?.scrollIntoView?.({ block: 'nearest' })
    panel.current?.querySelectorAll('[aria-pressed="true"]').forEach((button) => {
      const column = button.parentElement
      if (column && button instanceof HTMLElement) column.scrollTop = button.offsetTop - 60
    })
    const away = (event: PointerEvent) => {
      const target = event.target as Node
      if (!panel.current?.contains(target) && !input.current?.contains(target)) setOpen(false)
    }
    // نوارِ اسکرول رها شد: فوکوس به ورودی برمی‌گردد تا نوشتن و Escape کار کنند
    const released = () => {
      if (!pressing.current) return
      pressing.current = false
      if (document.activeElement !== input.current) input.current?.focus({ preventScroll: true })
    }
    const box = panel.current
    const pressed = () => {
      pressing.current = true
    }
    box?.addEventListener('mousedown', pressed)
    document.addEventListener('pointerdown', away)
    document.addEventListener('mouseup', released)
    return () => {
      pressing.current = false
      box?.removeEventListener('mousedown', pressed)
      document.removeEventListener('pointerdown', away)
      document.removeEventListener('mouseup', released)
    }
  }, [open])

  const [hour, minute] = TIME.test(time) ? time.split(':') : ['', '']
  const pick = (next: string) => {
    setTime(next)
    write(next)
  }

  const shared = {
    ...props,
    ref: (element: HTMLInputElement | null) => {
      input.current = element
      if (typeof ref === 'function') ref(element)
      else if (ref) ref.current = element
    },
    dir: 'ltr',
    inputMode: 'numeric' as const,
    autoComplete: 'off',
    placeholder: props.placeholder ?? '13:00',
    maxLength: 5,
    'aria-expanded': open,
    'aria-haspopup': 'dialog' as const,
    onClick: show,
    onFocus: show,
    onChange: (event: ChangeEvent<HTMLInputElement>) => {
      const clean = toAsciiDigits(event.target.value).replace(/[^\d:]/g, '')
      const next = /^\d{4}$/.test(clean) ? readTime(clean) : clean
      if (next !== event.target.value) event.target.value = next
      setTime(next)
      onChange?.(event)
    },
    onBlur: (event: FocusEvent<HTMLInputElement>) => {
      write(readTime(event.target.value))
      if (pressing.current) return
      if (!panel.current?.contains(event.relatedTarget)) setOpen(false)
      onBlur?.(event)
    },
    onKeyDown: (event: KeyboardEvent<HTMLInputElement>) => {
      if (event.key === 'Enter') write(readTime(event.currentTarget.value))
      if (event.key === 'Escape' && open) {
        event.stopPropagation()
        setOpen(false)
      }
      onKeyDown?.(event)
    },
  }

  return (
    <div className="relative">
      {bare ? (
        <input {...shared} aria-label={props.label} className="field w-20 rounded-lg px-2 py-1.5" />
      ) : (
        <TextField {...shared} />
      )}
      {open && (
        <div
          ref={panel}
          role="dialog"
          aria-label={`انتخاب ${props.label}`}
          className="absolute inset-x-0 top-full z-30 mt-1 min-w-44 rounded-2xl border p-2 shadow-xl"
          style={{ borderColor: 'var(--border-default)', backgroundColor: 'var(--surface-base)' }}
        >
          <p
            className="px-1 pb-1.5 text-center text-tiny"
            style={{ color: 'var(--text-secondary)' }}
          >
            {hour ? spoken(time) : 'ساعت را انتخاب کنید یا بنویسید؛ مثلاً ۱۳۰۰'}
          </p>
          <div dir="ltr" className="grid grid-cols-2 gap-1.5">
            <TimeColumn
              title="ساعت"
              values={HOURS}
              value={hour}
              onPick={(next) => pick(`${next}:${minute || '00'}`)}
            />
            <TimeColumn
              title="دقیقه"
              values={MINUTES}
              value={minute}
              onPick={(next) => {
                pick(`${hour || '00'}:${next}`)
                setOpen(false)
              }}
            />
          </div>
        </div>
      )}
    </div>
  )
})
TimeField.displayName = 'TimeField'

function TimeColumn({
  title,
  values,
  value,
  onPick,
}: {
  title: string
  values: string[]
  value: string
  onPick: (next: string) => void
}) {
  return (
    <div role="group" aria-label={title}>
      <p className="pb-1 text-center text-tiny font-bold" style={{ color: 'var(--text-tertiary)' }}>
        {title}
      </p>
      <div className="time-column relative flex h-44 flex-col gap-0.5 overflow-y-scroll pe-1">
        {values.map((item) => (
          <button
            key={item}
            type="button"
            tabIndex={-1}
            aria-label={`${title} ${toPersianDigits(item)}`}
            aria-pressed={item === value}
            // فوکوس روی ورودی می‌ماند تا فهرست وسطِ انتخاب بسته نشود
            onMouseDown={(event) => event.preventDefault()}
            onClick={() => onPick(item)}
            className="h-10 shrink-0 rounded-lg text-body font-semibold tabular-nums"
            style={
              item === value
                ? { backgroundColor: 'var(--color-brand-500)', color: '#fff' }
                : { color: 'var(--text-primary)' }
            }
          >
            {toPersianDigits(item)}
          </button>
        ))}
      </div>
    </div>
  )
}

/** روزِ شمسی و ساعتِ ۲۴ ساعته کنارِ هم؛ مقدار همان `YYYY-MM-DDTHH:MM` ِ `datetime-local` است (وقتِ محلی) */
export function DateTimeField({
  label,
  value,
  onChange,
  error,
}: {
  label: string
  value: string
  onChange: (value: string) => void
  error?: string
}) {
  const [date, time = ''] = value.split('T')
  return (
    <div className="grid grid-cols-2 gap-3">
      <JalaliDatePicker
        label={label}
        value={date}
        onChange={(next) => onChange(next ? `${next}T${time || '09:00'}` : '')}
        error={error}
      />
      <TimeField
        label="ساعت"
        value={time}
        disabled={!date}
        onChange={(event) => onChange(`${date}T${event.target.value}`)}
      />
    </div>
  )
}
