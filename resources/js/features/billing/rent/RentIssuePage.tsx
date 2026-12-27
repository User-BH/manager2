import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { FormProvider, useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { CalendarClock, ClipboardList, FilePlus2, Loader2, Plus } from 'lucide-react'
import { z } from 'zod'
import { Card, PageHeader, SectionCards } from '@/shared/ui/Card'
import { TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { alertError, alertInfo, toastSuccess } from '@/shared/lib/alert'
import { api, ApiError } from '@/shared/lib/api'
import { formatMoney, formatNumber, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { MonthField, UnitsPicker, currentPeriod } from '../billParts'
import { BatchActions, BatchCards } from '../manage/BatchCards'
import { RentTermsFields, termsBody, termsShape, type RentOptions } from './RentTerms'

/** «اجاره‌بها» (۱۶/۹؛ «تجاری - مدیر»، مالی ۱): سند دو کارت می‌خواهد. */
export function RentPage() {
  useDocumentTitle('اجاره‌بها')
  return (
    <div className="flex flex-col gap-5">
      <PageHeader title="اجاره‌بها" />
      <section
        aria-label="راهنمای اجاره‌بها"
        className="rounded-2xl border p-5 text-body leading-8"
        style={{
          borderColor: 'var(--border-subtle)',
          backgroundColor: 'color-mix(in srgb, var(--color-brand-500) 6%, var(--surface-base))',
          color: 'var(--text-secondary)',
        }}
      >
        <p>گرفتن اجاره‌بها دو مرحله دارد و ترتیب آن مهم است:</p>
        <ol className="mt-2 flex list-decimal flex-col gap-1 ps-5">
          <li>
            <strong style={{ color: 'var(--text-primary)' }}>تعیین اجاره‌بها:</strong> اول مبلغ
            اجاره‌ی ماهانه‌ی هر واحد را مشخص کنید. می‌توانید مبلغ‌ها را خودتان بنویسید یا از روی
            قراردادها بیاورید. تا وقتی مبلغ واحدی تعیین نشده، برایش اجاره صادر نمی‌شود.
          </li>
          <li>
            <strong style={{ color: 'var(--text-primary)' }}>صدور اجاره‌بها:</strong> بعد اجاره‌ی هر
            ماه را برای همه یا چند واحد صادر کنید تا در صورت‌حساب آن‌ها بیاید. اگر «صدور خودکار» را
            روشن کنید، این کار هر ماه خودش انجام می‌شود.
          </li>
        </ol>
        <p className="mt-2">
          اگر بعداً مبلغ واحدی را عوض کنید، از صدور بعدی حساب می‌شود و اجاره‌های صادرشده تغییر
          نمی‌کنند.
        </p>
      </section>
      <SectionCards
        cards={[
          {
            to: '/rent/issue',
            icon: FilePlus2,
            title: 'صدور اجاره‌بها',
            text: 'اجاره‌ی هر ماه برای همه یا چند واحد، دستی یا خودکار؛ ویرایش و حذف',
          },
          {
            to: '/rent/amounts',
            icon: ClipboardList,
            title: 'تعیین اجاره‌بها',
            text: 'مبلغ اجاره‌ی ماهانه‌ی هر واحد، دستی یا از روی قراردادها',
          },
        ]}
      />
    </div>
  )
}

/** اجاره‌های صادرشده‌ی هر ماه */
export function RentIssuedPage() {
  useDocumentTitle('صدور اجاره‌بها')
  const [period, setPeriod] = useState(currentPeriod)
  return (
    <div className="flex flex-col gap-5">
      <PageHeader title="صدور اجاره‌بها" back="/rent">
        <Link
          to="/rent/issue/schedule"
          className="flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-small font-semibold"
          style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
        >
          <CalendarClock size={16} />
          صدور خودکار
        </Link>
        <Link
          to="/rent/issue/new"
          className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-small font-bold text-white"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          <Plus size={16} />
          صدور اجاره‌ی ماه
        </Link>
      </PageHeader>
      <Card className="sm:max-w-md">
        <MonthField value={period} onChange={setPeriod} />
      </Card>
      <BatchCards
        period={period}
        kind="rent"
        history
        actions={(batch) => (
          <BatchActions batch={batch} edit={`/rent/issue/${batch.id}/edit`} noun="اجاره‌بها" />
        )}
      />
    </div>
  )
}

interface Candidate {
  unitId: number
  unitNumber: string
  amount: number
  payer: string | null
  problem: string | null
}

const schema = z.object({
  ...termsShape,
  period: z.string(),
  due_date: z.string().min(1, 'مهلت پرداخت را انتخاب کنید'),
  description: z.string().max(2000, 'حداکثر ۲۰۰۰ کاراکتر'),
  all_units: z.boolean(),
  unit_ids: z.array(z.number()),
})

type FormValues = z.infer<typeof schema>

/** صدورِ دستی: مبلغ از جدولِ «تعیین اجاره‌بها»؛ واحدِ ناآماده با دلیلش دیده می‌شود. */
export function RentIssueFormPage() {
  useDocumentTitle('صدور اجاره‌ی ماه')
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const form = useForm<FormValues>({
    resolver: zodResolver(schema),
    defaultValues: {
      period: currentPeriod(),
      payer: 'tenant',
      due_date: '',
      penalty_type: '',
      penalty_value: '',
      description: '',
      all_units: true,
      unit_ids: [],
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
  const watched = useWatch({ control })
  const period = watched.period ?? currentPeriod()
  const payer = watched.payer ?? 'tenant'
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.bills.rentCandidates(period, payer),
    queryFn: ({ signal }) =>
      api<RentOptions & { units: Candidate[] }>(
        `/rents/candidates?period=${period}&payer=${payer}`,
        { signal },
      ),
  })
  const units = data?.units ?? []
  const ready = units.filter((unit) => unit.problem === null)
  const blocked = units.filter((unit) => unit.problem !== null)
  const chosen = watched.all_units
    ? ready
    : ready.filter((unit) => watched.unit_ids?.includes(unit.unitId))
  const rate = data?.rialRate ?? 1
  const total = chosen.reduce((sum, unit) => sum + unit.amount, 0) * rate

  async function issue(values: FormValues) {
    try {
      const result = await api<{ message: string; skipped: string[] }>('/rents/issue', {
        method: 'POST',
        body: {
          ...termsBody(values),
          period: values.period,
          due_date: values.due_date,
          description: values.description || null,
          all_units: values.all_units,
          unit_ids: values.all_units ? null : chosen.map((unit) => unit.unitId),
        },
      })
      await Promise.all(
        [queryKeys.bills.all(), queryKeys.payments.all(), queryKeys.dashboard.all()].map(
          (queryKey) => queryClient.invalidateQueries({ queryKey }),
        ),
      )
      if (result.skipped.length > 0) void alertInfo(result.message, result.skipped.join('\n'))
      else toastSuccess(result.message)
      void navigate('/rent/issue')
    } catch (err) {
      const fields = err instanceof ApiError ? Object.entries(err.errors) : []
      fields.forEach(([field, [message]]) => setError(field as keyof FormValues, { message }))
      if (fields.length === 0) alertError(err, 'صدور اجاره‌بها ممکن نشد.')
    }
  }

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="صدور اجاره‌ی ماه"
        text="مبلغ هر واحد از «تعیین اجاره‌بها» خوانده می‌شود و همه‌ی مبلغ‌ها به ریال است."
        back="/rent/issue"
      />
      <FormProvider {...form}>
        <form
          onSubmit={(event) => void handleSubmit(issue)(event)}
          className="flex flex-col gap-5"
          noValidate
        >
          <Card>
            <div className="grid gap-4 sm:grid-cols-2">
              <MonthField value={period} onChange={(value) => setValue('period', value)} />
              <JalaliDatePicker
                opens="bottom"
                label="مهلت پرداخت"
                value={watched.due_date ?? ''}
                onChange={(value) => setValue('due_date', value, { shouldValidate: true })}
                error={errors.due_date?.message}
              />
              <RentTermsFields penalties={data?.penalties ?? []} />
              <TextField
                label="توضیحات (اختیاری)"
                error={errors.description?.message}
                {...register('description')}
              />
            </div>
            {errors.period?.message && (
              <p role="alert" className="mt-3 text-small" style={{ color: 'var(--color-danger)' }}>
                {errors.period.message}
              </p>
            )}
          </Card>

          <Card title="واحدها">
            {isLoading && <TableSkeleton rows={4} columns={3} />}
            {error && <ErrorState error={error} onRetry={() => void refetch()} />}
            {data && (
              <div className="flex flex-col gap-4">
                {ready.length === 0 ? (
                  <EmptyState
                    message="برای این ماه واحد آماده‌ای نیست."
                    hint="دلیل هر واحد را پایین ببینید."
                  />
                ) : (
                  <>
                    <UnitsPicker
                      all={watched.all_units ?? true}
                      onAll={(all) => setValue('all_units', all)}
                      options={ready.map((unit) => ({
                        value: unit.unitId,
                        label: `واحد ${toPersianDigits(unit.unitNumber)}`,
                        detail: `${formatMoney(unit.amount * rate)} ریال`,
                      }))}
                      value={watched.unit_ids ?? []}
                      onChange={(ids) => setValue('unit_ids', ids)}
                    />
                    <p
                      role="status"
                      className="text-small"
                      style={{ color: 'var(--text-primary)' }}
                    >
                      <strong>{formatNumber(chosen.length)} واحد</strong>، جمعاً{' '}
                      <strong className="tabular-nums">{formatMoney(total)}</strong> ریال
                    </p>
                  </>
                )}
                {errors.unit_ids?.message && (
                  <p role="alert" className="text-small" style={{ color: 'var(--color-danger)' }}>
                    {errors.unit_ids.message}
                  </p>
                )}
                {blocked.length > 0 && (
                  <details
                    // واحدِ آماده‌ای نیست؛ دلیل‌ها همان لحظه دیده شوند
                    open={ready.length === 0}
                    className="text-small"
                    style={{ color: 'var(--text-secondary)' }}
                  >
                    <summary className="cursor-pointer font-semibold">
                      {formatNumber(blocked.length)} واحد در این صدور نیست
                    </summary>
                    <ul className="mt-2 flex flex-col gap-1">
                      {blocked.map((unit) => (
                        <li key={unit.unitId}>
                          واحد {toPersianDigits(unit.unitNumber)}: {unit.problem}
                        </li>
                      ))}
                    </ul>
                  </details>
                )}
              </div>
            )}
          </Card>

          <button
            type="submit"
            disabled={isSubmitting || chosen.length === 0}
            className="flex items-center justify-center gap-2 rounded-xl py-3.5 text-body font-bold text-white disabled:opacity-60"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            {isSubmitting ? (
              <Loader2 size={17} className="animate-spin" />
            ) : (
              <FilePlus2 size={17} />
            )}
            صدور اجاره‌بها
          </button>
        </form>
      </FormProvider>
    </div>
  )
}
