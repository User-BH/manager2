import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Loader2, Save } from 'lucide-react'
import { z } from 'zod'
import { SelectField, TextField } from '@/shared/ui/Field'
import { api, ApiError } from '@/shared/lib/api'
import { toastSuccess } from '@/shared/lib/alert'
import { FormError, type Option } from './financeFormParts'

/**
 * ثبتِ هزینه‌ی مجتمع: عنوان، مبلغ، دسته، نوع و شرح. تقسیم بین واحدها کارِ «صدور قبض» است (۱۶/۸)، نه هزینه؛ هزینه‌ی
 * مدیرِ فرعی به صفِ تأیید می‌رود.
 */
const expenseSchema = z.object({
  title: z.string().min(1, 'عنوان را وارد کنید').max(150),
  amount: z.coerce.number({ message: 'مبلغ را وارد کنید' }).min(0, 'مبلغ نمی‌تواند منفی باشد'),
  category: z.string().min(1, 'دسته را انتخاب کنید'),
  // نوعِ هزینه (۱۴/۲؛ سندِ مدیر ۱۱.۱) — «سایر» شرح می‌خواهد (سرور هم می‌سنجد)
  expense_type: z.string().optional(),
  description: z.string().max(255, 'شرح حداکثر ۲۵۵ نویسه است').optional(),
})

type ExpenseInput = z.input<typeof expenseSchema>
type ExpenseValues = z.output<typeof expenseSchema>

export function ExpenseForm({
  period,
  categories,
  expenseTypes,
  onSaved,
  onCancel,
}: {
  period: string
  categories: Option[]
  expenseTypes: Option[]
  onSaved: () => void
  onCancel: () => void
}) {
  const [formError, setFormError] = useState<string | null>(null)

  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<ExpenseInput, unknown, ExpenseValues>({
    resolver: zodResolver(expenseSchema),
    defaultValues: {
      title: '',
      category: categories[0]?.value ?? 'tenant',
      expense_type: 'other',
    },
  })

  async function onSubmit(values: ExpenseValues) {
    setFormError(null)

    try {
      const result = await api<{ message: string }>('/finance/expenses', {
        method: 'POST',
        body: {
          ...values,
          period,
        },
      })
      // هزینه‌ی مدیرِ فرعی به صفِ تأیید می‌رود (۱۴/۱) — پیامِ سرور همین را می‌گوید
      toastSuccess(result.message)
      onSaved()
    } catch (err) {
      if (err instanceof ApiError) {
        let handled = false
        for (const [field, messages] of Object.entries(err.errors)) {
          setError(field as keyof ExpenseInput, { message: messages[0] })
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

      <TextField label="عنوان هزینه" error={errors.title?.message} {...register('title')} />
      <TextField
        label="مبلغ"
        type="number"
        step="0.01"
        error={errors.amount?.message}
        {...register('amount')}
      />
      <SelectField
        label="دسته"
        options={categories}
        error={errors.category?.message}
        {...register('category')}
      />
      {expenseTypes.length > 0 && (
        <SelectField
          label="نوع هزینه"
          options={expenseTypes}
          error={errors.expense_type?.message}
          {...register('expense_type')}
        />
      )}

      <TextField
        label="توضیحات (اختیاری)"
        error={errors.description?.message}
        {...register('description')}
      />

      <div className="mt-2 flex items-center gap-2">
        <button
          type="submit"
          disabled={isSubmitting}
          className="flex flex-1 items-center justify-center gap-2 rounded-xl py-3 text-sm font-bold text-white disabled:opacity-70"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />}
          ثبت هزینه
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
