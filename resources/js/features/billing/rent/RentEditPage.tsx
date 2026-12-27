import { useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { FormProvider, useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Loader2, Save } from 'lucide-react'
import { z } from 'zod'
import { Card, PageHeader } from '@/shared/ui/Card'
import { HistoryCard, ToggleCard } from '@/shared/ui/DocumentUi'
import { SelectField, TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { FormSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { alertError, confirmAction, toastSuccess } from '@/shared/lib/alert'
import { api, ApiError } from '@/shared/lib/api'
import { faDigits } from '@/shared/lib/jalali'
import { formatMoney } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { RialField, UnitsPicker, penaltyInput } from '../billParts'
import { RentTermsFields, termsBody, termsShape, type RentOptions } from './RentTerms'

interface RentBatch extends RentOptions {
  batch: {
    id: number
    isVoid: boolean
    periodLabel: string
    description: string | null
    payer: string
    dueOn: string
    penaltyType: string | null
    penaltyValue: number
    units: { unitId: number; label: string; amount: number; paid: number }[]
  }
  history: { label: string; details: string; by: string | null; at: string | null }[]
}

const editSchema = z.object({
  ...termsShape,
  due_date: z.string().min(1, 'مهلت پرداخت را انتخاب کنید'),
  description: z.string().max(2000, 'حداکثر ۲۰۰۰ کاراکتر'),
  amounts: z.record(z.string(), z.string().regex(/^\d+$/, 'مبلغ را وارد کنید').or(z.literal(''))),
})

type EditValues = z.infer<typeof editSchema>

/** اصلاحِ اجاره‌ی صادرشده؛ همان لحظه در داشبوردِ واحد. واحدی که مبلغش خالی شود از این اجاره حذف می‌شود. */
export function RentEditPage() {
  const { batchId = '' } = useParams()
  useDocumentTitle('ویرایش اجاره‌بها')
  const { data, error, refetch } = useQuery({
    queryKey: queryKeys.bills.batch(batchId),
    queryFn: ({ signal }) => api<RentBatch>(`/bill-batches/${batchId}`, { signal }),
  })

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title={`ویرایش اجاره‌ی ${data?.batch.periodLabel ?? ''}`}
        text="تغییرات بلافاصله در صورت‌حساب واحدها نمایش داده می‌شود."
        back="/rent/issue"
      />
      {error ? (
        <ErrorState error={error} onRetry={() => void refetch()} />
      ) : !data ? (
        <FormSkeleton fields={5} />
      ) : data.batch.isVoid ? (
        <EmptyState
          message="این اجاره‌بها حذف شده است و ویرایش نمی‌شود."
          hint="برای همین ماه می‌توانید از «صدور اجاره‌ی ماه» دوباره صادر کنید."
        />
      ) : (
        <>
          <RentEditForm data={data} />
          {data.history.length > 0 && (
            <HistoryCard
              rows={data.history.map((row) => ({
                at: row.at,
                summary: row.label,
                note: row.details || null,
                actor: row.by,
              }))}
            />
          )}
        </>
      )}
    </div>
  )
}

function RentEditForm({ data }: { data: RentBatch }) {
  const { batch, rialRate } = data
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const form = useForm<EditValues>({
    resolver: zodResolver(editSchema),
    defaultValues: {
      payer: batch.payer,
      due_date: batch.dueOn,
      penalty_type: batch.penaltyType ?? '',
      penalty_value: penaltyInput(batch.penaltyType, batch.penaltyValue, rialRate),
      description: batch.description ?? '',
      amounts: Object.fromEntries(
        batch.units.map((u) => [String(u.unitId), String(u.amount * rialRate)]),
      ),
    },
  })
  const {
    register,
    handleSubmit,
    setValue,
    setError,
    control,
    formState: { errors, isSubmitting },
  } = form
  const [dueDate, amounts] = useWatch({ control, name: ['due_date', 'amounts'] })

  async function save(values: EditValues, acknowledged = false): Promise<void> {
    const amounts = Object.fromEntries(
      Object.entries(values.amounts)
        .filter(([, amount]) => amount !== '')
        .map(([id, amount]) => [id, Number(amount)]),
    )
    try {
      const result = await api<{ message: string }>(`/rents/batches/${batch.id}`, {
        method: 'PUT',
        body: {
          ...termsBody(values),
          due_date: values.due_date,
          description: values.description || null,
          amounts,
          acknowledge_payments: acknowledged,
        },
      })
      toastSuccess(result.message)
      await Promise.all(
        [queryKeys.bills.all(), queryKeys.payments.all(), queryKeys.dashboard.all()].map(
          (queryKey) => queryClient.invalidateQueries({ queryKey }),
        ),
      )
      void navigate('/rent/issue')
    } catch (err) {
      if (err instanceof ApiError && err.code === 'bill.payments_affected') {
        const ok = await confirmAction({
          title: 'اجاره‌ی پرداخت‌شده تغییر می‌کند',
          text: err.message,
          confirmLabel: 'می‌دانم، ذخیره شود',
          danger: true,
        })
        if (ok) await save(values, true)
        return
      }
      const fields = err instanceof ApiError ? Object.entries(err.errors) : []
      fields.forEach(([field, [message]]) => setError(field as keyof EditValues, { message }))
      if (fields.length === 0) alertError(err, 'ذخیره‌ی اجاره‌بها ممکن نشد.')
    }
  }

  return (
    <FormProvider {...form}>
      <form
        onSubmit={(event) => void handleSubmit((values) => save(values))(event)}
        className="flex flex-col gap-5"
        noValidate
      >
        <Card>
          <div className="grid gap-4 sm:grid-cols-2">
            <JalaliDatePicker
              opens="bottom"
              label="مهلت پرداخت"
              value={dueDate}
              onChange={(value) => setValue('due_date', value, { shouldValidate: true })}
              error={errors.due_date?.message}
            />
            <RentTermsFields penalties={data.penalties} />
            <TextField
              label="توضیحات (اختیاری)"
              error={errors.description?.message}
              {...register('description')}
            />
          </div>
        </Card>
        <Card
          title="مبلغ هر واحد (ریال)"
          subtitle="واحدی که مبلغش را خالی کنید از این اجاره حذف می‌شود."
        >
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {batch.units.map((unit) => (
              <RialField
                key={unit.unitId}
                label={
                  unit.paid > 0
                    ? `${faDigits(unit.label)} (${formatMoney(unit.paid * rialRate)} ریال پرداخت شده)`
                    : faDigits(unit.label)
                }
                amount={amounts?.[unit.unitId]}
                error={errors.amounts?.[unit.unitId]?.message}
                {...register(`amounts.${unit.unitId}`)}
              />
            ))}
          </div>
          {typeof errors.amounts?.message === 'string' && (
            <p role="alert" className="mt-3 text-small" style={{ color: 'var(--color-danger)' }}>
              {errors.amounts.message}
            </p>
          )}
        </Card>
        <SubmitButton busy={isSubmitting} label="ذخیره‌ی تغییرات" />
      </form>
    </FormProvider>
  )
}

interface Schedule {
  isActive: boolean
  day: number
  dueDays: number
  payer: string
  allUnits: boolean
  unitIds: number[]
  penaltyType: string | null
  penaltyValue: number
  nextLabel: string | null
  lastResult: { issued: number; skipped: string[]; at: string } | null
}

interface ScheduleData extends RentOptions {
  schedule: Schedule | null
  units: { value: number; label: string }[]
}

const scheduleSchema = z.object({
  ...termsShape,
  is_active: z.boolean(),
  day: z.coerce.number().int().min(1).max(31),
  due_days: z.coerce
    .number({ message: 'تعداد روز را بنویسید' })
    .int('عدد صحیح بنویسید')
    .min(0, 'منفی نمی‌شود')
    .max(90, 'حداکثر ۹۰ روز'),
  all_units: z.boolean(),
  unit_ids: z.array(z.number()),
})

type ScheduleInput = z.input<typeof scheduleSchema>
type ScheduleValues = z.output<typeof scheduleSchema>

/** «صدور خودکار»: روزِ هر ماه، برای همه یا چند واحد (سند) */
export function RentSchedulePage() {
  useDocumentTitle('صدور خودکار اجاره‌بها')
  const { data, error, refetch } = useQuery({
    queryKey: queryKeys.bills.rentSchedule(),
    queryFn: ({ signal }) => api<ScheduleData>('/rents/schedule', { signal }),
  })
  const last = data?.schedule?.lastResult

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="صدور خودکار اجاره‌بها"
        text={
          data?.schedule?.nextLabel
            ? `صدور بعدی: ${data.schedule.nextLabel}`
            : 'اجاره‌ی هر ماه، خودکار در روزی که انتخاب می‌کنید صادر می‌شود.'
        }
        back="/rent/issue"
      />
      {error ? (
        <ErrorState error={error} onRetry={() => void refetch()} />
      ) : !data ? (
        <FormSkeleton fields={5} />
      ) : (
        <ScheduleForm data={data} />
      )}
      {last && (
        <HistoryCard
          rows={[
            {
              at: last.at,
              summary: `آخرین صدور خودکار: ${faDigits(last.issued)} واحد`,
              note: last.skipped.join('؛ ') || null,
              actor: null,
            },
          ]}
        />
      )}
    </div>
  )
}

function ScheduleForm({ data }: { data: ScheduleData }) {
  const { schedule } = data
  const queryClient = useQueryClient()
  const [switching, setSwitching] = useState(false)
  const initial: ScheduleInput = {
    is_active: schedule?.isActive ?? true,
    day: schedule?.day ?? 1,
    due_days: schedule?.dueDays ?? 5,
    payer: schedule?.payer ?? 'tenant',
    all_units: schedule?.allUnits ?? true,
    unit_ids: schedule?.unitIds ?? [],
    penalty_type: schedule?.penaltyType ?? '',
    penalty_value: penaltyInput(schedule?.penaltyType, schedule?.penaltyValue ?? 0, data.rialRate),
  }
  const form = useForm<ScheduleInput, unknown, ScheduleValues>({
    resolver: zodResolver(scheduleSchema),
    defaultValues: initial,
  })
  const {
    register,
    handleSubmit,
    setValue,
    setError,
    control,
    formState: { errors, isSubmitting },
  } = form
  const watched = useWatch({ control })

  /** کلیدِ روشن و خاموش جدا از فرم است: تنظیمِ ذخیره‌شده همان لحظه عوض می‌شود، بی آن‌که تغییرِ نیمه‌کاره‌ی فرم ذخیره شود */
  async function toggle(next: boolean) {
    setValue('is_active', next)
    if (!schedule) return
    setSwitching(true)
    const saved = scheduleSchema.parse({ ...initial, is_active: next })
    if (!(await save(saved))) setValue('is_active', !next)
    setSwitching(false)
  }

  async function save(values: ScheduleValues): Promise<boolean> {
    try {
      const result = await api<{ message: string }>('/rents/schedule', {
        method: 'PUT',
        body: {
          ...termsBody(values),
          is_active: values.is_active,
          day: values.day,
          due_days: values.due_days,
          all_units: values.all_units,
          unit_ids: values.all_units ? null : values.unit_ids,
        },
      })
      toastSuccess(result.message)
      await queryClient.invalidateQueries({ queryKey: queryKeys.bills.rentSchedule() })
      return true
    } catch (err) {
      const fields = err instanceof ApiError ? Object.entries(err.errors) : []
      fields.forEach(([field, [message]]) => setError(field as keyof ScheduleInput, { message }))
      if (fields.length === 0) alertError(err, 'ذخیره ممکن نشد.')
      return false
    }
  }

  return (
    <FormProvider {...form}>
      <form
        onSubmit={(event) => void handleSubmit(async (values) => void (await save(values)))(event)}
        className="flex flex-col gap-5"
        noValidate
      >
        <ToggleCard
          title="صدور خودکار اجاره‌بها"
          on="اجاره‌بها هر ماه در روزی که پایین تعیین کرده‌اید، خودکار صادر می‌شود."
          off="اجاره‌بها دیگر خودکار صادر نمی‌شود و هر ماه باید خودتان آن را صادر کنید."
          checked={watched.is_active ?? true}
          onChange={(next) => void toggle(next)}
          disabled={switching}
        />
        <Card>
          <div className="flex flex-col gap-4">
            <div className="grid gap-4 sm:grid-cols-2">
              <SelectField
                label="روز صدور در هر ماه"
                options={Array.from({ length: 31 }, (_, i) => ({
                  value: i + 1,
                  label: faDigits(i + 1),
                }))}
                error={errors.day?.message}
                {...register('day')}
              />
              <TextField
                label="مهلت پرداخت (روز بعد از صدور)"
                type="number"
                min={0}
                max={90}
                error={errors.due_days?.message}
                {...register('due_days')}
              />
              <RentTermsFields penalties={data.penalties} />
            </div>
            <p className="text-small" style={{ color: 'var(--text-tertiary)' }}>
              اگر ماهی این روز را نداشته باشد، روز آخرش صادر می‌شود.
            </p>
            <UnitsPicker
              all={watched.all_units ?? true}
              onAll={(all) => setValue('all_units', all)}
              options={data.units}
              value={watched.unit_ids ?? []}
              onChange={(ids) => setValue('unit_ids', ids, { shouldValidate: true })}
              error={errors.unit_ids?.message}
            />
          </div>
        </Card>
        <SubmitButton busy={isSubmitting} label="ذخیره" />
      </form>
    </FormProvider>
  )
}

function SubmitButton({ busy, label }: { busy: boolean; label: string }) {
  return (
    <button
      type="submit"
      disabled={busy}
      className="flex items-center justify-center gap-2 rounded-xl py-3.5 text-body font-bold text-white disabled:opacity-70"
      style={{ backgroundColor: 'var(--color-brand-500)' }}
    >
      {busy ? <Loader2 size={17} className="animate-spin" /> : <Save size={17} />}
      {label}
    </button>
  )
}
