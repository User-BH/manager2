import { z } from 'zod'
import { toEnglishDigits, toPersianDigits } from '@/shared/lib/format'

/**
 * فرمی که تعریفش از سرور می‌آید (`App\Support\Information\InformationForms`، مرحلهٔ ۱۶ · فاز ۵).
 *
 * مسکونی و تجاری، مجتمع و واحد، چهار فهرستِ جدا دارند و سرور همان فهرست را اعتبارسنجی می‌کند؛ این‌جا Zod از رویش ساخته
 * می‌شود تا «لازم»، بازه و گزینه در دو جا نوشته نشود.
 */
export interface SchemaField {
  name: string
  label: string
  kind: 'text' | 'textarea' | 'integer' | 'decimal' | 'select' | 'multi'
  required: boolean
  group: string
  options?: { value: string; label: string }[]
  min?: number
  max?: number
  pattern?: string
  patternMessage?: string
  hint?: string
  /** فیلدِ اختیاری که باید کنارِ فیلدِ لازمش دیده شود (حرفِ واحد) */
  beside?: boolean
  readOnly?: boolean
}

export type SchemaValues = Record<string, string | string[]>

const NUMBER = { integer: /^-?\d+$/, decimal: /^-?\d+(\.\d+)?$/ }

function fieldSchema(field: SchemaField) {
  if (field.kind === 'multi') return z.array(z.string())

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
  return Object.fromEntries(
    fields.map((field): [string, string | string[]] => {
      const value = values[field.name]
      if (field.kind === 'multi') return [field.name, Array.isArray(value) ? value.map(String) : []]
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
}

/** بدنه‌ی درخواست: خالی یعنی null، نه رشته‌ی خالی؛ فیلدِ فقط‌خواندنی فرستاده نمی‌شود */
export function requestBody(fields: SchemaField[], values: SchemaValues): Record<string, unknown> {
  return Object.fromEntries(
    fields
      .filter((field) => !field.readOnly)
      .map((field): [string, unknown] => {
        const value = values[field.name]
        if (Array.isArray(value)) return [field.name, value]
        const text = clean(field, value)
        if (text === '') return [field.name, null]
        return [field.name, NUMBER_KINDS.includes(field.kind) ? Number(text) : text]
      }),
  )
}

const NUMBER_KINDS = ['integer', 'decimal']
