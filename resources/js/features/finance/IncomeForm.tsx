import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Loader2, Save } from 'lucide-react'
import { z } from 'zod'
import { SelectField, TextField } from '@/shared/ui/Field'
import { api, ApiError } from '@/shared/lib/api'
import { FormError, type Option } from './financeFormParts'

const incomeSchema = z.object({
  title: z.string().min(1, 'عنوان را وارد کنید').max(150),
  amount: z.coerce.number({ message: 'مبلغ را وارد کنید' }).min(0, 'مبلغ نمی‌تواند منفی باشد'),
  // ۱۴/۳: نوعِ درآمد (اجاره‌ی مشاعات، پارکینگ، تبلیغات، ...)
  income_type: z.string().min(1, 'نوعِ درآمد را انتخاب کنید'),
  source: z.string().max(120).optional(),
})

type IncomeInput = z.input<typeof incomeSchema>
type IncomeValues = z.output<typeof incomeSchema>

/** فرمِ درآمدِ تازه (از `FinancePage` جدا شد، ۱۴/۳) */
export function IncomeForm({
  period,
  incomeTypes,
  onSaved,
  onCancel,
}: {
  period: string
  incomeTypes: Option[]
  onSaved: () => void
  onCancel: () => void
}) {
  const [formError, setFormError] = useState<string | null>(null)

  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<IncomeInput, unknown, IncomeValues>({
    resolver: zodResolver(incomeSchema),
    defaultValues: { title: '', source: '', income_type: 'other' },
  })

  async function onSubmit(values: IncomeValues) {
    setFormError(null)

    try {
      await api('/finance/incomes', { method: 'POST', body: { ...values, period } })
      onSaved()
    } catch (err) {
      if (err instanceof ApiError) {
        let handled = false
        for (const [field, messages] of Object.entries(err.errors)) {
          setError(field as keyof IncomeInput, { message: messages[0] })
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
      {formError && <FormError message={formError} />}

      <TextField label="عنوان درآمد" error={errors.title?.message} {...register('title')} />
      <SelectField
        label="نوع درآمد"
        options={incomeTypes}
        error={errors.income_type?.message}
        {...register('income_type')}
      />
      <TextField
        label="مبلغ"
        type="number"
        step="0.01"
        error={errors.amount?.message}
        {...register('amount')}
      />
      <TextField label="منبع (اختیاری)" error={errors.source?.message} {...register('source')} />

      <div className="mt-2 flex items-center gap-2">
        <button
          type="submit"
          disabled={isSubmitting}
          className="flex flex-1 items-center justify-center gap-2 rounded-xl py-3 text-sm font-bold text-white disabled:opacity-70"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />}
          ثبت درآمد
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
