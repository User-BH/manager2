import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { Loader2, Save } from 'lucide-react'
import { z } from 'zod'
import { SelectField, TextAreaField, TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { isoTodayInTehran } from '@/shared/lib/jalali'
import { queryKeys } from '@/shared/lib/queryKeys'
import { LEDGER_TEXT, type LedgerEntry, type LedgerKind, type LedgerPageData } from './ledgerData'

const schema = z.object({
  title: z.string().trim().min(1, 'نام را بنویسید').max(150, 'حداکثر ۱۵۰ کاراکتر'),
  amount: z.coerce
    .number({ message: 'مبلغ را وارد کنید' })
    .int('عدد صحیح بنویسید')
    .min(1, 'مبلغ را وارد کنید'),
  type: z.string().min(1, 'دسته را انتخاب کنید'),
  date: z.string().min(1, 'تاریخ را انتخاب کنید'),
  description: z.string().max(255, 'حداکثر ۲۵۵ کاراکتر').optional(),
})

type FormInput = z.input<typeof schema>
type FormValues = z.output<typeof schema>

/** ثبت و ویرایشِ یک هزینه یا درآمد؛ ماهِ آن از تاریخش می‌آید. */
export function LedgerForm({
  kind,
  mine,
  currency,
  types,
  entry,
  onDone,
}: {
  kind: LedgerKind
  mine: boolean
  currency: string
  types: LedgerPageData['types']
  entry?: LedgerEntry
  onDone: () => void
}) {
  const queryClient = useQueryClient()
  const text = LEDGER_TEXT[kind]
  const {
    register,
    handleSubmit,
    setValue,
    setError,
    control,
    formState: { errors, isSubmitting },
  } = useForm<FormInput, unknown, FormValues>({
    resolver: zodResolver(schema),
    defaultValues: {
      title: entry?.title ?? '',
      amount: entry?.amount,
      type: entry?.type ?? '',
      // بیشترِ ردیف‌ها همان روز ثبت می‌شوند
      date: entry?.dateIso ?? isoTodayInTehran(),
      description: entry?.description ?? '',
    },
  })
  const date = useWatch({ control, name: 'date' })

  async function save(values: FormValues) {
    const init = { method: entry ? ('PUT' as const) : ('POST' as const), body: values }
    const path = entry ? `/${entry.id}` : ''
    try {
      const result = await (mine
        ? api<{ message: string }>(`/my-ledger/${kind}${path}`, init)
        : api<{ message: string }>(`/ledger/${kind}${path}`, init))
      toastSuccess(result.message)
      await Promise.all(
        [queryKeys.ledger.all(), queryKeys.dashboard.all()].map((queryKey) =>
          queryClient.invalidateQueries({ queryKey }),
        ),
      )
      onDone()
    } catch (err) {
      const fields = err instanceof ApiError ? Object.entries(err.errors) : []
      fields.forEach(([field, [message]]) => setError(field as keyof FormInput, { message }))
      if (fields.length === 0) alertError(err, 'ذخیره ممکن نشد.')
    }
  }

  return (
    <form
      onSubmit={(event) => void handleSubmit(save)(event)}
      className="flex flex-col gap-4"
      noValidate
    >
      <TextField label={`نام ${text.one}`} error={errors.title?.message} {...register('title')} />
      <TextField
        label={`مبلغ (${currency})`}
        type="number"
        inputMode="numeric"
        min={1}
        error={errors.amount?.message}
        {...register('amount')}
      />
      <SelectField
        label="دسته‌بندی"
        placeholder="انتخاب کنید"
        options={types}
        error={errors.type?.message}
        {...register('type')}
      />
      <JalaliDatePicker
        label="تاریخ"
        value={date}
        maxToday
        onChange={(value) => setValue('date', value, { shouldValidate: true })}
        error={errors.date?.message}
      />
      <TextAreaField
        label="توضیحات (اختیاری)"
        rows={2}
        error={errors.description?.message}
        {...register('description')}
      />
      <button
        type="submit"
        disabled={isSubmitting}
        className="flex items-center justify-center gap-2 rounded-xl py-3 text-body font-bold text-white disabled:opacity-70"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {isSubmitting ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />}
        {entry ? 'ذخیره‌ی تغییرات' : `ثبت ${text.one}`}
      </button>
    </form>
  )
}
