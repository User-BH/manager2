import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { z } from 'zod'
import { Loader2, Save } from 'lucide-react'
import { Modal } from '@/shared/ui/Modal'
import { ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { SelectField } from '@/shared/ui/Field'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { formatMoney, formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'

interface ServiceDetails {
  ratings: {
    id: number
    name: string | null
    score: number
    comment: string | null
    period: string
  }[]
  expenses: { id: number; title: string; amount: number; date: string | null }[]
  history: { at: string | null; summary: string; note: string | null; actor: string | null }[]
}

interface ExpenseOption {
  id: number
  title: string
  amount: number
  serviceId: number | null
}

const schema = z.object({ expense_id: z.string().min(1, 'هزینه را انتخاب کنید') })

type Values = z.infer<typeof schema>

function LinkExpenseForm({
  serviceId,
  linked,
  currency,
}: {
  serviceId: number
  linked: number[]
  currency: string
}) {
  const client = useQueryClient()
  const { data } = useQuery({
    queryKey: queryKeys.operations.expenseOptions(),
    queryFn: ({ signal }) =>
      api<{ data: ExpenseOption[] }>('/services/expense-options', { signal }),
  })
  const {
    register,
    reset,
    setError,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: { expense_id: '' },
  })

  const options = (data?.data ?? [])
    .filter((expense) => !linked.includes(expense.id))
    .map((expense) => ({
      value: expense.id,
      label:
        `${expense.title} · ${formatMoney(expense.amount)} ${currency}` +
        (expense.serviceId ? ' · از سرویسِ دیگری جابه‌جا می‌شود' : ''),
    }))

  async function onSubmit(values: Values) {
    try {
      const res = await api<{ message: string }>(`/services/${serviceId}/expense`, {
        method: 'POST',
        body: { expense_id: Number(values.expense_id) },
      })
      toastSuccess(res.message)
      reset()
      void client.invalidateQueries({ queryKey: queryKeys.operations.all() })
    } catch (error) {
      if (error instanceof ApiError && error.errors.expense_id) {
        setError('expense_id', { message: error.errors.expense_id[0] })
        return
      }
      alertError(error, 'پیوندِ هزینه ممکن نشد.')
    }
  }

  if (data && options.length === 0) {
    return (
      <p className="text-small" style={{ color: 'var(--text-tertiary)' }}>
        هزینه‌ی ثبت‌شده‌ی دیگری برای پیوند نیست.
      </p>
    )
  }

  return (
    <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-2">
      <SelectField
        label="هزینه‌ی ثبت‌شده"
        placeholder="انتخاب کنید…"
        options={options}
        error={errors.expense_id?.message}
        {...register('expense_id')}
      />
      <button
        type="submit"
        disabled={isSubmitting}
        className="flex items-center justify-center gap-2 rounded-xl py-2 text-body font-bold text-white disabled:opacity-60"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Save size={15} />}
        پیوند به این سرویس
      </button>
    </form>
  )
}

function Section({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <section className="flex flex-col gap-2">
      <h3 className="text-body font-bold" style={{ color: 'var(--text-primary)' }}>
        {title}
      </h3>
      {children}
    </section>
  )
}

/**
 * جزئیاتِ سرویس برای مدیر (مدیر ۱۸.۲، ۱۸.۴، ۱۸.۵): امتیازها با نام و نظر، هزینه‌های پیوندشده و تاریخچه. پیوند فقط به هزینه‌ی
 * ثبت‌شده اشاره می‌کند؛ هزینه‌ای این‌جا ساخته نمی‌شود.
 */
export function ServiceDetailsModal({
  serviceId,
  title,
  currency,
  canLinkExpense,
  onClose,
}: {
  serviceId: number
  title: string
  currency: string
  /** دفترِ هزینه فقط در مجتمعِ تجاری هست و با مدیرِ اصلی؛ در مسکونی این بخش نیست */
  canLinkExpense: boolean
  onClose: () => void
}) {
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.operations.serviceDetails(serviceId),
    queryFn: ({ signal }) => api<ServiceDetails>(`/services/${serviceId}/details`, { signal }),
  })
  const muted = { color: 'var(--text-tertiary)' }

  return (
    <Modal open title={`جزئیاتِ ${title}`} onClose={onClose}>
      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data && (
        <div className="flex flex-col gap-5 text-small" style={{ color: 'var(--text-secondary)' }}>
          <Section title="امتیازها">
            {data.ratings.length === 0 ? (
              <p style={muted}>هنوز امتیازی ثبت نشده است.</p>
            ) : (
              <ul aria-label="امتیازها" className="flex flex-col gap-1.5">
                {data.ratings.map((row) => (
                  <li key={row.id}>
                    <strong style={{ color: 'var(--text-primary)' }}>
                      {formatNumber(row.score)} از {formatNumber(5)}
                    </strong>
                    {' · '}
                    {[row.name, row.period].filter(Boolean).join(' · ')}
                    {row.comment && <p className="mt-0.5">{row.comment}</p>}
                  </li>
                ))}
              </ul>
            )}
          </Section>

          {canLinkExpense && (
            <Section title="هزینه‌های پیوندشده">
              {data.expenses.length > 0 && (
                <ul aria-label="هزینه‌های پیوندشده" className="flex flex-col gap-1.5">
                  {data.expenses.map((row) => (
                    <li key={row.id}>
                      <strong style={{ color: 'var(--text-primary)' }}>{row.title}</strong>
                      {' · '}
                      {formatMoney(row.amount)} {currency}
                      {row.date && ` · ${row.date}`}
                    </li>
                  ))}
                </ul>
              )}
              <LinkExpenseForm
                serviceId={serviceId}
                linked={data.expenses.map((row) => row.id)}
                currency={currency}
              />
            </Section>
          )}

          <Section title="تاریخچه">
            <ol aria-label="تاریخچه" className="flex flex-col gap-1.5">
              {data.history.map((row, index) => (
                <li key={`${row.at}-${index}`}>
                  <strong style={{ color: 'var(--text-primary)' }}>{row.summary}</strong>
                  {' · '}
                  {[row.at, row.actor].filter(Boolean).join(' · ')}
                  {row.note && <p className="mt-0.5">{row.note}</p>}
                </li>
              ))}
            </ol>
          </Section>
        </div>
      )}
    </Modal>
  )
}
