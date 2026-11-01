import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { AlertCircle, Loader2, Save } from 'lucide-react'
import { z } from 'zod'
import { SelectField, TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { api, ApiError } from '@/shared/lib/api'

const today = () => new Date().toISOString().slice(0, 10)

const schema = z
  .object({
    kind: z.enum(['opening', 'withdrawal', 'adjustment']),
    direction: z.enum(['in', 'out']).optional(),
    amount: z.coerce.number({ message: 'مبلغ را وارد کنید' }).min(1, 'مبلغ باید مثبت باشد'),
    reason: z.string().min(3, 'شرح را بنویسید').max(255),
    reference: z.string().max(100).optional(),
    occurred_on: z.string().min(1, 'تاریخ را انتخاب کنید'),
  })
  .refine((v) => v.kind !== 'adjustment' || v.direction, {
    path: ['direction'],
    message: 'جهتِ اصلاح را انتخاب کنید',
  })

type Input = z.input<typeof schema>
type Values = z.output<typeof schema>

/**
 * ردیفِ دستیِ صندوق (۱۴/۳؛ سندِ مدیر ۱۳): مانده‌ی افتتاحیه (یک بار)، برداشت (مدیرِ فرعی → صفِ تأیید) و اصلاحی (فقط
 * مدیرِ اصلی). سرور همه را دوباره می‌سنجد؛ این‌جا فقط گزینه‌های بی‌معنا نشان داده نمی‌شوند.
 */
export function FundEntryForm({
  isPrimary,
  hasOpening,
  onSaved,
  onCancel,
}: {
  isPrimary: boolean
  hasOpening: boolean
  onSaved: (message: string) => void
  onCancel: () => void
}) {
  const [formError, setFormError] = useState<string | null>(null)
  const kinds = [
    ...(isPrimary && !hasOpening ? [{ value: 'opening', label: 'مانده‌ی افتتاحیه' }] : []),
    { value: 'withdrawal', label: 'برداشت از صندوق' },
    ...(isPrimary ? [{ value: 'adjustment', label: 'اصلاحی' }] : []),
  ]

  const {
    register,
    handleSubmit,
    setError,
    setValue,
    control,
    formState: { errors, isSubmitting },
  } = useForm<Input, unknown, Values>({
    resolver: zodResolver(schema),
    defaultValues: { kind: 'withdrawal', reason: '', reference: '', occurred_on: today() },
  })
  // `useWatch` و نه `watch()` (همان قاعده‌ی `ChargeRulesPage`)
  const kind = useWatch({ control, name: 'kind' })
  const occurredOn = useWatch({ control, name: 'occurred_on' })

  async function onSubmit(values: Values) {
    setFormError(null)
    try {
      const res = await api<{ message: string }>('/fund/entries', { method: 'POST', body: values })
      onSaved(res.message)
    } catch (err) {
      if (err instanceof ApiError) {
        let handled = false
        for (const [field, messages] of Object.entries(err.errors)) {
          setError(field as keyof Input, { message: messages[0] })
          handled = true
        }
        if (!handled) setFormError(err.message)
      } else {
        setFormError('ارتباط با سرور برقرار نشد.')
      }
    }
  }

  return (
    <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-4">
      {/* درون‌خطی، مثلِ فرم‌های دیگر — نه از `financeFormParts` که چانکِ ریزِ مشترک می‌ساخت (`bundleBudget.test.ts`) */}
      {formError && (
        <div
          className="flex items-center gap-2 rounded-xl px-3.5 py-2.5 text-xs"
          style={{
            backgroundColor: 'color-mix(in srgb, var(--color-danger) 12%, transparent)',
            color: 'var(--color-danger)',
          }}
        >
          <AlertCircle size={15} className="shrink-0" />
          {formError}
        </div>
      )}

      <SelectField label="نوع" options={kinds} error={errors.kind?.message} {...register('kind')} />
      {kind === 'adjustment' && (
        <SelectField
          label="جهت"
          placeholder="انتخاب کنید"
          options={[
            { value: 'in', label: 'افزایشِ موجودی' },
            { value: 'out', label: 'کاهشِ موجودی' },
          ]}
          error={errors.direction?.message}
          {...register('direction')}
        />
      )}
      <TextField
        label="مبلغ"
        type="number"
        step="0.01"
        error={errors.amount?.message}
        {...register('amount')}
      />
      <TextField label="شرح" error={errors.reason?.message} {...register('reason')} />
      <TextField
        label="شماره‌ی پیگیری یا سند (اختیاری)"
        error={errors.reference?.message}
        {...register('reference')}
      />
      <JalaliDatePicker
        label="تاریخ"
        value={occurredOn}
        onChange={(iso) => setValue('occurred_on', iso, { shouldValidate: true })}
        error={errors.occurred_on?.message}
        maxToday
      />

      <div className="mt-2 flex items-center gap-2">
        <button
          type="submit"
          disabled={isSubmitting}
          className="flex flex-1 items-center justify-center gap-2 rounded-xl py-3 text-sm font-bold text-white disabled:opacity-70"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />}
          ثبت
        </button>
        <button
          type="button"
          onClick={onCancel}
          className="rounded-xl border px-5 py-3 text-sm font-semibold"
          style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
        >
          انصراف
        </button>
      </div>
    </form>
  )
}
