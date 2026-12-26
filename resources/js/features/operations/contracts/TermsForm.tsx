import { useFieldArray, useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { Loader2, Plus, Save, Trash2 } from 'lucide-react'
import { z } from 'zod'
import { Card } from '@/shared/ui/Card'
import { HistoryCard, ToneBadge } from '@/shared/ui/DocumentUi'
import { TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { api, ApiError } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ActionButton } from '../communityParts'

export interface UnitTerms {
  unitId: number | null
  label: string
  relation: string | null
  current: boolean
  terms: {
    rentRial: number | null
    increaseRial: number | null
    extras: { label: string; amount: number }[]
    startsOn: string | null
    endsOn: string | null
    note: string | null
    history: { at: string; by: string | null; text: string }[]
  } | null
}

const amount = z
  .string()
  .regex(/^\d*$/, 'عدد صحیح بنویسید')
  .refine((value) => value === '' || Number(value) >= 10_000, 'حداقل ۱۰٬۰۰۰ ریال')

const schema = z
  .object({
    rent_rial: amount,
    increase_rial: amount,
    extras: z.array(
      z.object({
        label: z.string().trim().min(1, 'عنوان را بنویسید').max(60),
        amount: z.string().regex(/^[1-9]\d*$/, 'مبلغ را به ریال بنویسید'),
      }),
    ),
    starts_on: z.string(),
    ends_on: z.string(),
    note: z.string().max(1000, 'حداکثر ۱۰۰۰ کاراکتر'),
  })
  .refine((v) => !v.starts_on || !v.ends_on || v.ends_on > v.starts_on, {
    path: ['ends_on'],
    message: 'پایان قرارداد باید بعد از شروع آن باشد.',
  })

type Values = z.infer<typeof schema>

/** مبالغِ قراردادِ یک نفر برای یک واحد؛ در «تعیین اجاره‌بها» با دکمه‌های «اعمال اجاره‌بها» برداشته می‌شود («جزئیات ۲») */
export function TermsCard({ person, unit }: { person: number; unit: UnitTerms }) {
  const history = unit.terms?.history ?? []
  return (
    <Card
      title={`مبالغ قرارداد · ${unit.label}`}
      subtitle="همه‌ی مبلغ‌ها به ریال است؛ اجاره‌بها را در «تعیین اجاره‌بها» با یک دکمه اعمال کنید."
      actions={
        unit.current ? (
          unit.relation && <ToneBadge label={unit.relation} color="sky" />
        ) : (
          <ToneBadge label="واحد قبلی" />
        )
      }
    >
      <div className="flex flex-col gap-5">
        <TermsForm person={person} unit={unit} />
        {history.length > 0 && (
          <HistoryCard
            rows={history.map((r) => ({ at: r.at, summary: r.text, note: null, actor: r.by }))}
          />
        )}
      </div>
    </Card>
  )
}

function TermsForm({ person, unit }: { person: number; unit: UnitTerms }) {
  const client = useQueryClient()
  const { terms } = unit
  const text = (value: number | null | undefined) => (value == null ? '' : String(value))
  const {
    register,
    control,
    setValue,
    setError,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      rent_rial: text(terms?.rentRial),
      increase_rial: text(terms?.increaseRial),
      extras: (terms?.extras ?? []).map((e) => ({ label: e.label, amount: String(e.amount) })),
      starts_on: terms?.startsOn ?? '',
      ends_on: terms?.endsOn ?? '',
      note: terms?.note ?? '',
    },
  })
  const extras = useFieldArray({ control, name: 'extras' })
  const [startsOn, endsOn] = useWatch({ control, name: ['starts_on', 'ends_on'] })

  async function save(values: Values) {
    const number = (value: string) => (value === '' ? null : Number(value))
    try {
      const result = await api<{ message: string }>(`/contracts/people/${person}/terms`, {
        method: 'PUT',
        body: {
          unit_id: unit.unitId,
          rent_rial: number(values.rent_rial),
          increase_rial: number(values.increase_rial),
          extras: values.extras.map((e) => ({ label: e.label, amount: Number(e.amount) })),
          starts_on: values.starts_on || null,
          ends_on: values.ends_on || null,
          note: values.note || null,
        },
      })
      toastSuccess(result.message)
      await Promise.all(
        [queryKeys.contracts.all(), queryKeys.bills.all(), queryKeys.dashboard.all()].map(
          (queryKey) => client.invalidateQueries({ queryKey }),
        ),
      )
    } catch (error) {
      const fields = error instanceof ApiError ? Object.entries(error.errors) : []
      fields.forEach(([field, [message]]) => setError(field as keyof Values, { message }))
      if (fields.length === 0 || fields.some(([field]) => field === 'unit_id'))
        alertError(error, 'ذخیره‌ی مبالغ ممکن نشد.')
    }
  }

  return (
    <form
      noValidate
      onSubmit={(event) => void handleSubmit(save)(event)}
      className="flex flex-col gap-4"
    >
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <TextField
          label="اجاره‌بهای ماهانه (ریال)"
          inputMode="numeric"
          error={errors.rent_rial?.message}
          {...register('rent_rial')}
        />
        <TextField
          label="افزایش سالانه (ریال)"
          inputMode="numeric"
          error={errors.increase_rial?.message}
          {...register('increase_rial')}
        />
        <JalaliDatePicker
          opens="bottom"
          label="شروع قرارداد"
          value={startsOn}
          onChange={(value) => setValue('starts_on', value, { shouldValidate: true })}
          error={errors.starts_on?.message}
        />
        <JalaliDatePicker
          opens="bottom"
          label="پایان قرارداد"
          value={endsOn}
          onChange={(value) => setValue('ends_on', value, { shouldValidate: true })}
          error={errors.ends_on?.message}
        />
      </div>

      {extras.fields.map((field, index) => (
        <div key={field.id} className="flex items-start gap-3">
          <div className="grid flex-1 gap-3 sm:grid-cols-2">
            <TextField
              label="عنوان مبلغ"
              placeholder="ودیعه، حق سرقفلی…"
              error={errors.extras?.[index]?.label?.message}
              {...register(`extras.${index}.label`)}
            />
            <TextField
              label="مبلغ (ریال)"
              inputMode="numeric"
              error={errors.extras?.[index]?.amount?.message}
              {...register(`extras.${index}.amount`)}
            />
          </div>
          <button
            type="button"
            aria-label="برداشتن این مبلغ"
            onClick={() => extras.remove(index)}
            className="mt-7 flex h-11 w-9 items-center justify-center"
            style={{ color: 'var(--color-danger)' }}
          >
            <Trash2 size={15} />
          </button>
        </div>
      ))}
      {extras.fields.length < 15 && (
        <span className="self-start">
          <ActionButton
            label="افزودن مبلغ دیگر"
            icon={<Plus size={14} />}
            onClick={() => extras.append({ label: '', amount: '' })}
          />
        </span>
      )}

      <TextField label="توضیحات (اختیاری)" error={errors.note?.message} {...register('note')} />
      <button
        type="submit"
        disabled={isSubmitting}
        className="flex items-center justify-center gap-2 self-start rounded-xl px-6 py-2.5 text-body font-bold text-white disabled:opacity-60"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {isSubmitting ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />}
        ذخیره‌ی مبالغ
      </button>
    </form>
  )
}
