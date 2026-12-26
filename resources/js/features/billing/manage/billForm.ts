/* شکلِ داده و قاعده‌های فرمِ قبض (`BillFormPage`). */
import { z } from 'zod'

interface Option {
  value: string
  label: string
}

export interface BillFormOptions {
  /** یک واحدِ پولِ مجتمع چند ریال است؛ همه‌ی مبلغ‌های این فرم ریال‌اند */
  rialRate: number
  types: Option[]
  payers: Option[]
  /** `hint` می‌گوید عددِ هر واحد از کجا می‌آید */
  splitMethods: (Option & { hint: string })[]
  coefficients: Record<string, Option[]>
  penalties: Option[]
  units: { value: number; label: string }[]
}

export interface BatchDetail {
  batch: {
    id: number
    name: string
    isVoid: boolean
    type: string
    title: string | null
    description: string | null
    /** مبلغِ نوشته‌شده هنگامِ صدور، بی جریمه */
    splitTotal: number
    splitMethod: string
    splitLabel: string
    coefficients: Record<string, number>
    allUnits: boolean
    /** همه‌ی واحدهایی که این قبض برایشان صادر شده، با مبلغِ فعلی */
    units: { unitId: number; label: string; amount: number; paid: number }[]
    payer: string
    dueOn: string
    penaltyType: string | null
    penaltyValue: number
    files: { id: number; name: string; url: string }[]
  }
  history: { label: string; details: string; by: string | null; at: string | null }[]
}

export interface PreviewRow {
  unitId: number
  unitNumber: string
  basis: string
  amount: number
  payer: string | null
  payerLabel: string
}

const digits = z.string().regex(/^\d*$/, 'فقط عدد بنویسید')

export const billSchema = z
  .object({
    type: z.string().min(1, 'نوع قبض را انتخاب کنید'),
    title: z.string().max(100, 'حداکثر ۱۰۰ کاراکتر'),
    description: z.string().max(2000, 'حداکثر ۲۰۰۰ کاراکتر'),
    /** مبلغِ کل تقسیم می‌شود (صدور، یا تقسیمِ دوباره در ویرایش)؛ وگرنه مبلغِ هر واحد جدا نوشته شده است */
    split: z.boolean(),
    total_amount: digits,
    split_method: z.string().min(1, 'روش تقسیم را انتخاب کنید'),
    payer: z.string().min(1, 'پرداخت‌کننده را انتخاب کنید'),
    due_date: z.string().min(1, 'مهلت پرداخت را انتخاب کنید'),
    penalty_type: z.string(),
    penalty_value: z.string(),
    all_units: z.boolean(),
    unit_ids: z.array(z.number()),
    coefficients: z.record(z.string(), z.string()),
    shares: z.record(z.string(), digits),
    amounts: z.record(z.string(), digits),
  })
  .superRefine((values, context) => {
    const issue = (path: string, message: string) =>
      context.addIssue({ code: 'custom', path: [path], message })
    if (values.split) {
      if (Number(values.total_amount) < 10_000)
        issue(
          'total_amount',
          values.total_amount ? 'مبلغ باید حداقل ۱۰٬۰۰۰ ریال باشد' : 'مبلغ کل را وارد کنید',
        )
      if (!values.all_units && values.unit_ids.length === 0)
        issue('unit_ids', 'حداقل یک واحد را انتخاب کنید')
    } else if (!Object.values(values.amounts).some((amount) => Number(amount) > 0))
      issue('amounts', 'مبلغ حداقل یک واحد را بنویسید؛ برای حذف همه، خود قبض را حذف کنید.')
  })

export type BillFormValues = z.infer<typeof billSchema>

/** «۰» و خالی یعنی این واحد در قبض نیست */
export const billedAmounts = (amounts: Record<string, string> | undefined) =>
  Object.entries(amounts ?? {}).filter(([, amount]) => Number(amount) > 0)

export const sumOf = (rows: [string, string][]) =>
  rows.reduce((sum, [, amount]) => sum + Number(amount), 0)
