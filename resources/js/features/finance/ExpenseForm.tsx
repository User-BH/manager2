import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery } from '@tanstack/react-query'
import { Loader2, Save } from 'lucide-react'
import { z } from 'zod'
import { SelectField, TextField } from '@/shared/ui/Field'
import { api, ApiError } from '@/shared/lib/api'
import { toastSuccess } from '@/shared/lib/alert'
import { formatMoney } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { FormError, type Option } from './financeFormParts'

/**
 * ثبتِ هزینه (۱۴/۲؛ سندِ مدیر ۱۱.۱–۱۱.۶): نوع، روشِ تقسیم، واحدهای مشمول و معاف با دلیل، و سهمِ سفارشی.
 * سرور مجتمعِ واحدها و جمعِ سهم‌ها را می‌سنجد (`ExpenseSplit`)؛ هزینه‌ی مدیرِ فرعی به صفِ تأیید می‌رود.
 */
const expenseSchema = z.object({
  title: z.string().min(1, 'عنوان را وارد کنید').max(150),
  amount: z.coerce.number({ message: 'مبلغ را وارد کنید' }).min(0, 'مبلغ نمی‌تواند منفی باشد'),
  category: z.string().min(1, 'دسته را انتخاب کنید'),
  split_method: z.string().optional(),
  // نوعِ هزینه (۱۴/۲؛ سندِ مدیر ۱۱.۱) — «سایر» شرح می‌خواهد (سرور هم می‌سنجد)
  expense_type: z.string().optional(),
  description: z.string().max(255, 'شرح حداکثر ۲۵۵ نویسه است').optional(),
})

type ExpenseInput = z.input<typeof expenseSchema>
type ExpenseValues = z.output<typeof expenseSchema>

export function ExpenseForm({
  period,
  categories,
  splitMethods,
  expenseTypes,
  onSaved,
  onCancel,
}: {
  period: string
  categories: Option[]
  splitMethods: Option[]
  expenseTypes: Option[]
  onSaved: () => void
  onCancel: () => void
}) {
  const [formError, setFormError] = useState<string | null>(null)
  /*
   * ۱۴/۲ (سندِ مدیر ۱۱.۵ و ۱۱.۶): هر واحد مشمول است مگر معاف شود (با دلیل)، و در روشِ سفارشی سهمِ خودش را دارد.
   * سرور مجتمعِ واحدها، دلیلِ معافیت و برابریِ جمعِ سهم‌ها با مبلغِ کل را می‌سنجد (`ExpenseSplit`).
   */
  // واحدها فقط وقتی فرم باز است (جدا از `/finance`، تا فهرستِ مالی کوئریِ اضافه نزند)
  const { data: unitData } = useQuery({
    queryKey: queryKeys.finance.units(),
    queryFn: ({ signal }) =>
      api<{ data: { id: number; label: string; area: number }[] }>('/finance/units', { signal }),
  })
  const units = unitData?.data ?? []
  // ردیفِ نیامده یعنی «مشمول، بی سهم»
  const [rows, setRows] = useState<
    Record<number, { included: boolean; reason: string; share: string }>
  >({})
  const setRow = (
    id: number,
    patch: Partial<{ included: boolean; reason: string; share: string }>,
  ) =>
    setRows((current) => ({
      ...current,
      [id]: { ...(current[id] ?? { included: true, reason: '', share: '' }), ...patch },
    }))

  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
    control,
  } = useForm<ExpenseInput, unknown, ExpenseValues>({
    resolver: zodResolver(expenseSchema),
    defaultValues: {
      title: '',
      category: categories[0]?.value ?? 'tenant',
      split_method: '',
      expense_type: 'other',
    },
  })
  const method = useWatch({ control, name: 'split_method' })
  const amount = Number(useWatch({ control, name: 'amount' }) ?? 0)
  const included = units.filter((u) => rows[u.id]?.included !== false)
  const sharesSum = included.reduce((sum, u) => sum + Number(rows[u.id]?.share || 0), 0)

  async function onSubmit(values: ExpenseValues) {
    setFormError(null)

    try {
      const result = await api<{ message: string }>('/finance/expenses', {
        method: 'POST',
        body: {
          ...values,
          period,
          split_method: values.split_method || null,
          exempt: values.split_method
            ? units
                .filter((u) => rows[u.id]?.included === false)
                .map((u) => ({ unit_id: u.id, reason: rows[u.id].reason }))
            : undefined,
          shares:
            values.split_method === 'custom'
              ? included.map((u) => ({ unit_id: u.id, amount: Number(rows[u.id]?.share || 0) }))
              : undefined,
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

      <SelectField
        label="روش تقسیم بین واحدها"
        placeholder="تقسیم نشود (فقط ثبت هزینه)"
        options={splitMethods}
        error={errors.split_method?.message}
        {...register('split_method')}
      />
      <p className="-mt-2 text-[11px] leading-5" style={{ color: 'var(--text-tertiary)' }}>
        اگر روش تقسیم انتخاب شود، این هزینه هنگام صدور قبضِ همین دوره بین واحدها سرشکن می‌شود.
      </p>

      {method && units.length > 0 && (
        <fieldset
          className="flex flex-col gap-2 rounded-xl border p-3"
          style={{ borderColor: 'var(--border-subtle)' }}
        >
          <legend
            className="px-1 text-[12.5px] font-semibold"
            style={{ color: 'var(--text-secondary)' }}
          >
            واحدهای مشمول{method === 'custom' && ' و سهمِ هر کدام'}
          </legend>
          <div className="flex max-h-64 flex-col gap-2 overflow-y-auto">
            {units.map((unit) => {
              const row = rows[unit.id]
              return (
                <div key={unit.id} className="flex flex-wrap items-center gap-2 text-[12.5px]">
                  <label className="flex min-w-24 items-center gap-1.5">
                    <input
                      type="checkbox"
                      checked={row?.included !== false}
                      onChange={(event) => setRow(unit.id, { included: event.target.checked })}
                    />
                    {unit.label}
                  </label>
                  {row?.included === false ? (
                    <input
                      className="field flex-1"
                      placeholder="دلیلِ معافیت از همین هزینه"
                      aria-label={`دلیلِ معافیتِ ${unit.label}`}
                      value={row.reason}
                      onChange={(event) => setRow(unit.id, { reason: event.target.value })}
                    />
                  ) : (
                    method === 'custom' && (
                      <input
                        className="field w-36"
                        inputMode="numeric"
                        placeholder="سهم"
                        aria-label={`سهمِ ${unit.label}`}
                        value={row?.share ?? ''}
                        onChange={(event) => setRow(unit.id, { share: event.target.value })}
                      />
                    )
                  )}
                </div>
              )
            })}
          </div>
          {method === 'custom' && (
            <p
              className="text-[12px]"
              style={{
                color:
                  Math.abs(sharesSum - amount) < 0.01
                    ? 'var(--state-success)'
                    : 'var(--color-danger)',
              }}
            >
              جمعِ سهم‌ها {formatMoney(sharesSum)} از {formatMoney(amount)}
            </p>
          )}
        </fieldset>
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
