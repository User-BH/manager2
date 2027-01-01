import { build, filterHints, filterMobile, toAsciiDigits, type FilterResult } from './inputFilters'

/** پالایه‌های فرم‌های داشبورد؛ جدا از `inputFilters` تا صفحه‌ی ورود و سایت هزینه‌شان را ندهند (`bundleBudget`) */

/**
 * موبایلِ ایران: جز ۰۹… نوشته نمی‌شود. شماره‌ی چسبانده‌شده با ‎+98‎ یا ‎0098‎ خودش به شکلِ ۰۹ درمی‌آید.
 */
export function filterIranMobile(value: string): FilterResult {
  const base = filterMobile(toAsciiDigits(value).replace(/^\s*(?:\+|00)98(?=9)/, '0'))
  const cleaned = base.value.replace(/^9/, '09').slice(0, 11)
  return /^(?:0(?:9\d*)?)?$/.test(cleaned)
    ? { ...base, value: cleaned }
    : { value: cleaned.startsWith('0') ? '0' : '', changed: true, hint: filterHints.iranMobile }
}

/** کدِ ملی: فقط ده رقم */
export function filterNationalId(value: string): FilterResult {
  const ascii = toAsciiDigits(value)
  const digits = ascii.replace(/\D/g, '')
  return {
    value: digits.slice(0, 10),
    changed: digits.length !== ascii.length || digits.length > 10,
    hint: digits.length > 10 ? 'کد ملی ۱۰ رقم است.' : filterHints.mobile,
  }
}

/** نام کاربریِ خودِ کاربر: فقط حرفِ انگلیسی؛ حرفِ بزرگ بی هشدار کوچک می‌شود */
export function filterUsername(value: string): FilterResult {
  const lower = value.toLowerCase()
  return {
    ...build(lower, lower.replace(/[^a-z]/g, '').slice(0, 32)),
    hint: 'نام کاربری فقط با حروف انگلیسی نوشته می‌شود.',
  }
}

/** رمزِ عبور بی فاصله و بی حرفِ فارسی */
export function filterVisibleAscii(value: string): FilterResult {
  return { ...build(value, value.replace(/[^\x21-\x7E]/g, '')), hint: filterHints.asciiPassword }
}

/** عددِ صحیح یا اعشاری؛ منفی فقط اولِ عدد و فقط وقتی مجاز است. رقمِ فارسی همان می‌ماند. */
export function filterNumber(
  value: string,
  { signed = false, decimal = false, digits = 12 } = {},
): FilterResult {
  const sign = signed && /^\s*[-−]/.test(value) ? '-' : ''
  let body = value.replace(decimal ? /[^0-9۰-۹٠-٩.٫/]/g : /[^0-9۰-۹٠-٩]/g, '')
  if (decimal) {
    const [whole, ...rest] = body.split(/[.٫/]/)
    body = rest.length > 0 ? `${whole.slice(0, digits)}٫${rest.join('').slice(0, 2)}` : whole
  }
  return {
    ...build(value, sign + (decimal ? body : body.slice(0, digits))),
    hint: filterHints.mobile,
  }
}

/** فقط نویسه‌های یک کلاسِ regex (همان که سرور با تعریفِ فیلد می‌فرستد) و حداکثر `max` نویسه */
export function filterChars(value: string, chars: string, max = Infinity): FilterResult {
  return build(value, value.replace(new RegExp(`[^${chars}]`, 'gu'), '').slice(0, max))
}

/**
 * پالایه روی ورودیِ React Hook Form: مقدارِ پاک‌شده همان لحظه در خودِ ورودی می‌نشیند و جای نشانگر حفظ می‌شود، بعد
 * `onChange` ِ فرم همان را می‌بیند.
 */
export function filtered<E extends { target: HTMLInputElement | HTMLTextAreaElement }>(
  filter: (value: string) => FilterResult,
  next: (event: E) => unknown,
  onHint?: (hint: string | null) => void,
) {
  return (event: E) => {
    const input = event.target
    const result = filter(input.value)
    if (result.value !== input.value) {
      const caret = filter(input.value.slice(0, input.selectionStart ?? input.value.length)).value
      input.value = result.value
      // `type=email` جای نشانگر ندارد
      if (input.selectionStart !== null) input.setSelectionRange(caret.length, caret.length)
    }
    onHint?.(result.changed ? (result.hint ?? null) : null)
    return next(event)
  }
}
