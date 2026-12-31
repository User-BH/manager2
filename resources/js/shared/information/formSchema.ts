import { z } from 'zod'
import { toEnglishDigits, toPersianDigits } from '@/shared/lib/format'
import { type FilterResult } from '@/shared/lib/inputFilters'
import { filterChars, filterNumber } from '@/shared/lib/formFilters'

/**
 * فرمی که تعریفش از سرور می‌آید (`App\Support\Information\InformationForms`، مرحلهٔ ۱۶ · فاز ۵).
 *
 * مسکونی و تجاری، مجتمع و واحد، چهار فهرستِ جدا دارند و سرور همان فهرست را اعتبارسنجی می‌کند؛ این‌جا Zod از رویش ساخته
 * می‌شود تا «لازم»، بازه و گزینه در دو جا نوشته نشود.
 */
export interface SchemaField {
  name: string
  label: string
  kind: 'text' | 'textarea' | 'integer' | 'decimal' | 'select' | 'multi' | 'pick'
  required: boolean
  group: string
  options?: { value: string; label: string }[]
  min?: number
  max?: number
  pattern?: string
  patternMessage?: string
  /** نویسه‌های مجاز (کلاسِ regex)؛ بقیه هنگامِ تایپ وارد نمی‌شوند */
  chars?: string
  hint?: string
  /** فقط وقتی دیده و فرستاده می‌شود که فیلدِ دیگری این گزینه را دارد */
  showWhen?: { field: string; value: string }
  /** فیلدِ اختیاری که باید کنارِ فیلدِ لازمش دیده شود (حرفِ واحد) */
  beside?: boolean
  readOnly?: boolean
}

/** کدام فیلدِ وابسته با مقدارهای امروزِ فرم دیده می‌شود */
export function isShown(field: SchemaField, values: Partial<SchemaValues>): boolean {
  if (!field.showWhen) return true
  const current = values[field.showWhen.field]
  return Array.isArray(current)
    ? current.includes(field.showWhen.value)
    : current === field.showWhen.value
}

/** پالایه‌ی تایپ برای همین فیلد؛ null یعنی هر نویسه‌ای مجاز است (آدرس، توضیحات) */
export function typingFilter(field: SchemaField): ((value: string) => FilterResult) | null {
  if (field.kind === 'integer' || field.kind === 'decimal') {
    const digits = String(
      Math.max(Math.abs(field.max ?? 999_999_999), Math.abs(field.min ?? 0)),
    ).length
    return (value) =>
      filterNumber(value, {
        signed: (field.min ?? 0) < 0,
        decimal: field.kind === 'decimal',
        digits,
      })
  }
  return field.chars === undefined
    ? null
    : (value) => filterChars(value, field.chars as string, field.max)
}

export type SchemaValues = Record<string, string | string[]>

const NUMBER = { integer: /^-?\d+$/, decimal: /^-?\d+(\.\d+)?$/ }

function fieldSchema(field: SchemaField) {
  if (isList(field)) return z.array(z.string())

  return z.string().superRefine((raw, ctx) => {
    const fail = (message: string) => ctx.addIssue({ code: 'custom', message })
    const value = clean(field, raw)

    if (value === '') {
      if (field.required) fail(`${field.label} را وارد کنید.`)
      return
    }
    if (field.kind === 'integer' || field.kind === 'decimal') {
      if (!NUMBER[field.kind].test(value))
        fail(field.kind === 'integer' ? 'فقط عدد صحیح بنویسید.' : 'فقط عدد بنویسید.')
      else if (Number(value) < (field.min ?? -Infinity) || Number(value) > (field.max ?? Infinity))
        fail(`عددی بین ${field.min} و ${field.max} بنویسید.`)
      return
    }
    if (field.kind === 'select') return
    if (field.max && value.length > field.max) fail(`حداکثر ${field.max} کاراکتر.`)
    else if (field.pattern && !new RegExp(field.pattern, 'u').test(value))
      fail(field.patternMessage ?? 'قالب درست نیست.')
  })
}

/** رقمِ فارسی فقط جایی انگلیسی می‌شود که عدد یا قالبِ معلوم است؛ متنِ آزاد همان می‌ماند */
function clean(field: SchemaField, raw: string): string {
  const value = raw.trim()
  return field.pattern || field.kind === 'integer' || field.kind === 'decimal'
    ? toEnglishDigits(value).replace('٫', '.')
    : value
}

export function buildSchema(fields: SchemaField[]) {
  return z.object(Object.fromEntries(fields.map((field) => [field.name, fieldSchema(field)])))
}

export function formValues(fields: SchemaField[], values: Record<string, unknown>): SchemaValues {
  const filled = Object.fromEntries(
    fields.map((field): [string, string | string[]] => {
      const value = values[field.name]
      if (isList(field)) return [field.name, Array.isArray(value) ? value.map(String) : []]
      return [
        field.name,
        value === null || value === undefined
          ? ''
          : typeof value === 'number'
            ? toPersianDigits(value).replace('.', '٫')
            : (value as string),
      ]
    }),
  )
  // نوشته‌ی پیش از «سایر» (مشاعاتِ قدیمی) پنهان نمی‌ماند: گزینه‌اش خودش انتخاب می‌شود
  for (const { name, showWhen } of fields) {
    const list = showWhen && filled[showWhen.field]
    if (Array.isArray(list) && filled[name] !== '' && !list.includes(showWhen!.value)) {
      filled[showWhen!.field] = [...list, showWhen!.value]
    }
  }
  return filled
}

function isList(field: SchemaField): boolean {
  return field.kind === 'multi' || field.kind === 'pick'
}

/** بدنه‌ی درخواست: خالی یعنی null، نه رشته‌ی خالی؛ فیلدِ فقط‌خواندنی فرستاده نمی‌شود */
export function requestBody(fields: SchemaField[], values: SchemaValues): Record<string, unknown> {
  return Object.fromEntries(
    fields
      .filter((field) => !field.readOnly)
      .map((field): [string, unknown] => {
        const value = values[field.name]
        if (!isShown(field, values)) return [field.name, null]
        if (Array.isArray(value)) return [field.name, value]
        const text = clean(field, value)
        if (text === '') return [field.name, null]
        return [field.name, NUMBER_KINDS.includes(field.kind) ? Number(text) : text]
      }),
  )
}

const NUMBER_KINDS = ['integer', 'decimal']
