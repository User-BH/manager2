import { useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Calculator, CheckCircle2, FileText, Info, Loader2, Save, Trash2 } from 'lucide-react'
import { Card, PageHeader, TableRegion } from '@/shared/ui/Card'
import { HistoryCard } from '@/shared/ui/DocumentUi'
import { RialField, SelectField, TextAreaField, TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { FormSkeleton } from '@/shared/ui/Skeleton'
import { UploadProgress } from '@/shared/ui/UploadProgress'
import { useApiAction } from '@/shared/hooks/useAction'
import { isUploadCancelled, useUpload } from '@/shared/hooks/useUpload'
import { useDocumentTitle } from '@/shared/hooks'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, alertInfo, confirmAction, toastSuccess } from '@/shared/lib/alert'
import { formatMoney, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { UnitsPicker, penaltyInput } from '../billParts'
import { DocumentPicker } from '@/shared/ui/DocumentPicker'
import {
  billSchema,
  billedAmounts,
  sumOf,
  type BatchDetail,
  type BillFormOptions,
  type BillFormValues,
  type PreviewRow,
} from './billForm'

/** «صدور قبض» و «ویرایش قبض» (۱۶/۸؛ سندِ «مدیر»، مالی ۱) — یک فرم. */
export function BillFormPage() {
  const { batchId } = useParams()
  const editing = batchId !== undefined
  useDocumentTitle(editing ? 'ویرایش قبض' : 'صدور قبض')

  const options = useQuery({
    queryKey: queryKeys.bills.options(),
    queryFn: ({ signal }) => api<BillFormOptions>('/bill-batches/options', { signal }),
  })
  const batch = useQuery({
    queryKey: queryKeys.bills.batch(batchId ?? ''),
    queryFn: ({ signal }) => api<BatchDetail>(`/bill-batches/${batchId}`, { signal }),
    enabled: editing,
  })

  const error = options.error ?? batch.error
  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title={editing ? `ویرایش قبض ${batch.data?.batch.name ?? ''}` : 'صدور قبض'}
        text={
          editing
            ? 'تغییرات بلافاصله در صورت‌حساب واحدها نمایش داده می‌شود.'
            : 'همه‌ی مبلغ‌ها به ریال است. بعد از صدور، هر واحد سهمش را در داشبورد خودش می‌بیند.'
        }
        back="/bills"
      />
      {error ? (
        <ErrorState
          error={error}
          onRetry={() => void (options.error ? options.refetch() : batch.refetch())}
        />
      ) : !options.data || (editing && !batch.data) ? (
        <FormSkeleton fields={6} />
      ) : batch.data?.batch.isVoid ? (
        <EmptyState
          message="این قبض حذف شده است و ویرایش نمی‌شود."
          hint="سابقه‌اش در تاریخچه‌ی همان ماه می‌ماند."
        />
      ) : (
        <>
          <BillForm options={options.data} detail={batch.data} />
          {batch.data && batch.data.history.length > 0 && (
            <HistoryCard
              rows={batch.data.history.map((row) => ({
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

function BillForm({ options, detail }: { options: BillFormOptions; detail?: BatchDetail }) {
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const upload = useUpload()
  const { call } = useApiAction()
  const batch = detail?.batch
  const rate = options.rialRate
  const rial = (amount: number) => String(amount * rate)
  const [files, setFiles] = useState<File[]>([])
  const [fileProblem, setFileProblem] = useState<string | null>(null)
  // `key` همان مقدارهایی است که سهم‌ها با آن حساب شد؛ با تغییرِ هرکدام پیش‌نمایش دیگر معتبر نیست
  const [preview, setPreview] = useState<{ key: string; rows: PreviewRow[] } | null>(null)
  const [previewing, setPreviewing] = useState(false)

  const {
    register,
    handleSubmit,
    setValue,
    setError,
    control,
    formState: { errors, isSubmitting },
  } = useForm<BillFormValues>({
    resolver: zodResolver(billSchema),
    defaultValues: {
      type: batch?.type ?? options.types[0]?.value ?? '',
      title: batch?.title ?? '',
      description: batch?.description ?? '',
      split: !batch,
      total_amount: batch ? rial(batch.splitTotal) : '',
      split_method: batch?.splitMethod ?? 'equal',
      payer: batch?.payer ?? 'tenant_first',
      due_date: batch?.dueOn ?? '',
      penalty_type: batch?.penaltyType ?? '',
      penalty_value: penaltyInput(batch?.penaltyType, batch?.penaltyValue ?? 0, rate),
      all_units: batch?.allUnits ?? true,
      unit_ids: batch?.units.map((unit) => unit.unitId) ?? [],
      coefficients: Object.fromEntries(
        Object.entries(batch?.coefficients ?? {}).map(([key, value]) => [key, String(value)]),
      ),
      shares: Object.fromEntries((batch?.units ?? []).map((u) => [u.unitId, rial(u.amount)])),
      amounts: Object.fromEntries((batch?.units ?? []).map((u) => [u.unitId, rial(u.amount)])),
    },
  })
  const watched = useWatch({ control }) as BillFormValues
  const method = watched.split_method
  const hint = options.splitMethods.find((option) => option.value === method)?.hint
  const coefficients = options.coefficients[method] ?? []
  const selected = chosenUnits(watched)
  const total = Number(watched.total_amount) || 0
  const assigned = selected.reduce(
    (sum, unit) => sum + (Number(watched.shares[unit.value]) || 0),
    0,
  )
  const previewed = preview !== null && preview.key === shareKey(watched)

  function chosenUnits(values: BillFormValues) {
    return values.all_units
      ? options.units
      : options.units.filter((unit) => values.unit_ids.includes(unit.value))
  }

  /** هرچه سهمِ یک واحد یا پرداخت‌کننده‌اش را عوض می‌کند */
  function shareKey(values: BillFormValues): string {
    return JSON.stringify([
      Number(values.total_amount),
      values.split_method,
      values.payer,
      chosenUnits(values).map((unit) => [
        unit.value,
        values.split_method === 'custom' ? values.shares[unit.value] : null,
      ]),
      (options.coefficients[values.split_method] ?? []).map(
        ({ value }) => values.coefficients[value],
      ),
    ])
  }

  /** بخشِ «چه مبلغی برای کدام واحد» ِ بدنه */
  function appendShares(form: FormData, values: BillFormValues) {
    const units = (ids: (number | string)[]) => {
      form.append('all_units', '0')
      ids.forEach((id) => form.append('unit_ids[]', String(id)))
    }
    const custom = (rows: [string, string][]) =>
      rows.forEach(([id, amount]) => form.append(`shares[${id}]`, amount))
    const coefficient = (from: string, read: (key: string) => string | undefined) =>
      (options.coefficients[from] ?? []).forEach(({ value }) =>
        form.append(`coefficients[${value}]`, read(value) ?? ''),
      )

    if (values.split || !batch) {
      form.append('total_amount', values.total_amount)
      form.append('split_method', values.split_method)
      coefficient(values.split_method, (key) => values.coefficients[key])
      const chosen = chosenUnits(values).map((unit) => String(unit.value))
      if (values.split_method === 'custom')
        custom(chosen.map((id) => [id, values.shares[id] ?? '']))
      // در ویرایش واحدها همیشه نام برده می‌شوند، تا همان چیزی ذخیره شود که پیش‌نمایش نشان داد
      if (values.all_units && !batch) form.append('all_units', '1')
      else units(chosen)
      return
    }

    const rows = billedAmounts(values.amounts)
    const untouched =
      rows.length === batch.units.length &&
      batch.units.every((unit) => values.amounts[unit.unitId] === rial(unit.amount))
    if (untouched && batch.splitMethod !== 'custom') {
      // هیچ مبلغی عوض نشده: روشِ تقسیمِ خودِ قبض می‌ماند
      form.append('total_amount', rial(batch.splitTotal))
      form.append('split_method', batch.splitMethod)
      coefficient(batch.splitMethod, (key) => batch.coefficients[key]?.toString())
      if (batch.allUnits) form.append('all_units', '1')
      else units(rows.map(([id]) => id))
      return
    }
    form.append('total_amount', String(sumOf(rows)))
    form.append('split_method', 'custom')
    custom(rows)
    units(rows.map(([id]) => id))
  }

  /** همان بدنه برای پیش‌نمایش و صدور */
  function body(values: BillFormValues): FormData {
    const form = new FormData()
    form.append('amounts_in', 'rial')
    form.append('type', values.type)
    form.append('payer', values.payer)
    form.append('due_date', values.due_date)
    if (values.type === 'other') form.append('title', values.title)
    if (values.description) form.append('description', values.description)
    if (values.penalty_type) {
      form.append('penalty_type', values.penalty_type)
      form.append('penalty_value', values.penalty_value)
    }
    appendShares(form, values)
    return form
  }

  /** خطای هر فیلد زیرِ خودش؛ آنچه فیلدی ندارد پیامِ کلی می‌شود */
  function showErrors(err: unknown, fallback: string) {
    const fields = err instanceof ApiError ? Object.entries(err.errors) : []
    // در ویرایشِ مبلغ‌ها همه‌ی خطاهای مبلغ به همان جدول برمی‌گردد؛ این فیلدها آن‌جا دیده نمی‌شوند
    const amounts = !watched.split && ['total_amount', 'shares', 'split_method', 'unit_ids']
    fields.forEach(([field, [message]]) => {
      const root = field.split('.')[0]
      if (root === 'files') setFileProblem(message)
      else if (amounts && amounts.includes(root))
        setError(
          (root === 'shares' && field !== root
            ? field.replace(root, 'amounts')
            : 'amounts') as 'amounts',
          { message },
        )
      else setError(field as keyof BillFormValues, { message })
    })
    if (fields.length === 0) alertError(err, fallback)
  }

  async function showPreview(values: BillFormValues) {
    setPreviewing(true)
    try {
      const result = await api<{ rows: PreviewRow[] }>('/bill-batches/preview', {
        method: 'POST',
        body: body(values),
      })
      setPreview({ key: shareKey(values), rows: result.rows })
    } catch (err) {
      setPreview(null)
      showErrors(err, 'محاسبه‌ی سهم‌ها ممکن نشد.')
    } finally {
      setPreviewing(false)
    }
  }

  async function save(values: BillFormValues, acknowledged = false): Promise<void> {
    if (values.split && preview?.key !== shareKey(values)) {
      void alertInfo(
        'اول پیش‌نمایش سهم‌ها را ببینید',
        `${preview ? 'مبلغ، واحدها یا روش تقسیم بعد از پیش‌نمایش عوض شده است. ' : ''}دکمه‌ی «پیش‌نمایش سهم‌ها» را بزنید و اگر سهم واحدها درست بود، ${batch ? 'تغییرات را ذخیره' : 'قبض را صادر'} کنید.`,
      )
      return
    }
    const form = body(values)
    files.forEach((file) => form.append('files[]', file))
    if (acknowledged) form.append('acknowledge_payments', '1')

    try {
      const result = await upload.send((send) =>
        batch
          ? api<{ message: string }>(`/bill-batches/${batch.id}`, {
              method: 'POST',
              body: form,
              ...send,
            })
          : api<{ message: string }>('/bill-batches', { method: 'POST', body: form, ...send }),
      )
      toastSuccess(result.message)
      await Promise.all(
        [queryKeys.bills.all(), queryKeys.payments.all(), queryKeys.dashboard.all()].map((key) =>
          queryClient.invalidateQueries({ queryKey: key }),
        ),
      )
      void navigate('/bills')
    } catch (err) {
      if (isUploadCancelled(err)) return
      if (err instanceof ApiError && err.code === 'bill.payments_affected') {
        // سهمِ کسی که پرداخت کرده عوض می‌شود؛ تصمیمش با مدیر است
        const ok = await confirmAction({
          title: 'سهم پرداخت‌شده تغییر می‌کند',
          text: err.message,
          confirmLabel: 'می‌دانم، ذخیره شود',
          danger: true,
        })
        if (ok) await save(values, true)
        return
      }
      showErrors(err, 'ذخیره‌ی قبض ممکن نشد.')
    }
  }

  const busy = isSubmitting || previewing

  return (
    <form
      onSubmit={(event) => void handleSubmit((values) => save(values))(event)}
      className="flex flex-col gap-5"
      noValidate
    >
      <Card title="مشخصات قبض">
        <div className="grid gap-4 sm:grid-cols-2">
          <SelectField
            label="نوع قبض"
            options={options.types}
            error={errors.type?.message}
            {...register('type')}
          />
          {watched.type === 'other' && (
            <TextField label="نام قبض" error={errors.title?.message} {...register('title')} />
          )}
          {watched.split && (
            <RialField
              label="مبلغ کل (ریال)"
              amount={watched.total_amount}
              error={errors.total_amount?.message}
              {...register('total_amount')}
            />
          )}
          <JalaliDatePicker
            opens="bottom"
            label="مهلت پرداخت"
            value={watched.due_date ?? ''}
            onChange={(value) => setValue('due_date', value, { shouldValidate: true })}
            error={errors.due_date?.message}
          />
          <SelectField
            label="پرداخت‌کننده"
            options={options.payers}
            error={errors.payer?.message}
            {...register('payer')}
          />
          <SelectField
            label="جریمه‌ی دیرکرد"
            placeholder="بدون جریمه"
            options={options.penalties}
            error={errors.penalty_type?.message}
            {...register('penalty_type')}
          />
          {watched.penalty_type === 'fixed' ? (
            <RialField
              key="rial"
              label="مبلغ جریمه (ریال)"
              amount={watched.penalty_value}
              error={errors.penalty_value?.message}
              {...register('penalty_value')}
            />
          ) : watched.penalty_type ? (
            <TextField
              key="percent"
              label={watched.penalty_type === 'percent' ? 'درصد جریمه' : 'درصد جریمه برای هر روز'}
              type="number"
              step="any"
              min={0}
              error={errors.penalty_value?.message}
              {...register('penalty_value')}
            />
          ) : null}
          <div className="sm:col-span-2">
            <TextAreaField
              label="توضیحات (اختیاری)"
              rows={3}
              error={errors.description?.message}
              {...register('description')}
            />
          </div>
        </div>
      </Card>

      <Card title="تصویر یا فایل قبض (اختیاری)">
        <ul
          className="mb-3 flex flex-col gap-2 text-small empty:hidden"
          style={{ color: 'var(--text-secondary)' }}
        >
          {batch?.files.map((file) => (
            <li key={file.id} className="flex items-center gap-2">
              <FileText size={14} />
              <a
                href={file.url}
                target="_blank"
                rel="noopener noreferrer"
                className="flex-1 truncate underline"
              >
                {file.name}
              </a>
              <button
                type="button"
                disabled={busy}
                aria-label={`حذف ${file.name}`}
                onClick={() =>
                  void call(
                    `/bill-files/${file.id}`,
                    { method: 'DELETE' },
                    {
                      confirm: { title: `«${file.name}» حذف شود؟`, danger: true },
                      success: 'فایل حذف شد.',
                      invalidate: [queryKeys.bills.batch(batch.id)],
                    },
                  )
                }
              >
                <Trash2 size={14} style={{ color: 'var(--color-danger)' }} />
              </button>
            </li>
          ))}
        </ul>
        <DocumentPicker
          label="فایل قبض"
          title="فایل قبض را اینجا رها کنید یا برای انتخاب بزنید"
          files={files}
          onChange={(next) => {
            setFiles(next)
            setFileProblem(null)
          }}
          taken={batch?.files.length ?? 0}
          error={fileProblem}
        />
      </Card>

      {batch && !watched.split && (
        <Card
          title="مبلغ هر واحد (ریال)"
          subtitle="همه‌ی واحدهایی که این قبض برایشان صادر شده است. مبلغ هر واحد را عوض کنید یا برای حذف آن واحد از این قبض، خالی بگذارید."
          actions={
            <button
              type="button"
              onClick={() => setValue('split', true)}
              className="flex items-center gap-1.5 rounded-xl border px-3.5 py-2 text-small font-semibold"
              style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
            >
              <Calculator size={14} />
              تقسیم دوباره‌ی مبلغ کل
            </button>
          }
        >
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {batch.units.map((unit) => (
              <RialField
                key={unit.unitId}
                label={
                  unit.paid > 0
                    ? `${toPersianDigits(unit.label)} (${formatMoney(unit.paid * rate)} ریال پرداخت شده)`
                    : toPersianDigits(unit.label)
                }
                amount={watched.amounts[unit.unitId]}
                error={errors.amounts?.[unit.unitId]?.message}
                {...register(`amounts.${unit.unitId}`)}
              />
            ))}
          </div>
          <p
            role="status"
            className="mt-4 text-small font-semibold"
            style={{ color: 'var(--text-primary)' }}
          >
            جمع {toPersianDigits(billedAmounts(watched.amounts).length)} واحد:{' '}
            {formatMoney(sumOf(billedAmounts(watched.amounts)))} ریال
          </p>
          {typeof errors.amounts?.message === 'string' && (
            <p role="alert" className="mt-2 text-small" style={{ color: 'var(--color-danger)' }}>
              {errors.amounts.message}
            </p>
          )}
        </Card>
      )}

      {watched.split && (
        <Card
          title="واحدها و تقسیم"
          subtitle="سهم هر واحد از مبلغ کل"
          actions={
            batch && (
              <button
                type="button"
                onClick={() => setValue('split', false)}
                className="text-small font-semibold underline"
                style={{ color: 'var(--color-brand-600)' }}
              >
                برگشت به مبلغ هر واحد
              </button>
            )
          }
        >
          <div className="flex flex-col gap-5">
            <UnitsPicker
              all={watched.all_units}
              onAll={(all) => setValue('all_units', all)}
              options={options.units}
              value={watched.unit_ids}
              onChange={(ids) => setValue('unit_ids', ids, { shouldValidate: true })}
              error={errors.unit_ids?.message}
            />
            <div className="grid items-end gap-x-4 gap-y-2 sm:grid-cols-2">
              <SelectField
                label="روش تقسیم"
                options={options.splitMethods}
                {...register('split_method')}
              />
              {hint && (
                <p
                  className="flex items-start gap-2 rounded-xl px-3.5 py-2.5 text-small leading-6"
                  style={{
                    backgroundColor: 'var(--tone-info-bg)',
                    color: 'var(--tone-info-fg)',
                  }}
                >
                  <Info size={16} className="mt-1 shrink-0" aria-hidden />
                  {hint}
                </p>
              )}
            </div>
            {errors.split_method?.message && (
              <p
                role="alert"
                className="rounded-xl px-4 py-3 text-small leading-7"
                style={{ backgroundColor: 'var(--tone-danger-bg)', color: 'var(--tone-danger-fg)' }}
              >
                {errors.split_method.message}
              </p>
            )}

            {coefficients.length > 0 && (
              <fieldset className="grid gap-3 sm:grid-cols-3">
                <legend className="mb-2 text-small" style={{ color: 'var(--text-tertiary)' }}>
                  ضریب هر گروه؛ مثلاً ۲ یعنی دو برابر گروهی که ضریبش ۱ است.
                </legend>
                {coefficients.map((option) => (
                  <TextField
                    key={option.value}
                    label={option.label}
                    type="number"
                    step="any"
                    min={0}
                    error={errors.coefficients?.[option.value]?.message}
                    {...register(`coefficients.${option.value}`)}
                  />
                ))}
              </fieldset>
            )}

            {method === 'custom' && (
              <fieldset className="flex flex-col gap-3">
                <legend className="mb-2 text-small" style={{ color: 'var(--text-tertiary)' }}>
                  سهم هر واحد را خودتان بنویسید؛ جمع باید برابر مبلغ کل باشد.
                </legend>
                <div className="grid gap-3 sm:grid-cols-3">
                  {selected.map((unit) => (
                    <RialField
                      key={unit.value}
                      label={`${toPersianDigits(unit.label)} (ریال)`}
                      amount={watched.shares[unit.value]}
                      error={errors.shares?.[unit.value]?.message}
                      {...register(`shares.${unit.value}`)}
                    />
                  ))}
                </div>
                <p
                  role="status"
                  className="text-small font-semibold"
                  style={{
                    color: assigned === total ? 'var(--state-success)' : 'var(--text-secondary)',
                  }}
                >
                  جمع سهم‌ها: {formatMoney(assigned)} از {formatMoney(total)} ریال
                </p>
                {typeof errors.shares?.message === 'string' && (
                  <p role="alert" className="text-small" style={{ color: 'var(--color-danger)' }}>
                    {errors.shares.message}
                  </p>
                )}
              </fieldset>
            )}

            <div
              className="flex flex-wrap items-center gap-x-5 gap-y-3 rounded-2xl border p-4"
              style={{
                borderColor: 'var(--color-accent-500)',
                backgroundColor: 'color-mix(in srgb, var(--color-accent-500) 8%, transparent)',
              }}
            >
              <button
                type="button"
                disabled={busy}
                onClick={() => void handleSubmit(showPreview)()}
                className="flex items-center gap-2 rounded-xl px-6 py-3.5 text-body font-bold text-white disabled:opacity-60"
                style={{ backgroundColor: 'var(--color-accent-600)' }}
              >
                {previewing ? (
                  <Loader2 size={18} className="animate-spin" />
                ) : (
                  <Calculator size={18} />
                )}
                پیش‌نمایش سهم‌ها
              </button>
              <p
                className="min-w-[220px] flex-1 text-small leading-7"
                style={{ color: 'var(--text-secondary)' }}
              >
                {previewed ? (
                  <span
                    className="flex items-center gap-1.5 font-semibold"
                    style={{ color: 'var(--state-success)' }}
                  >
                    <CheckCircle2 size={16} className="shrink-0" />
                    سهم‌ها را پایین ببینید. اگر درست است، {batch ? 'ذخیره' : 'صدور قبض'} را بزنید.
                  </span>
                ) : preview ? (
                  'مقدارها بعد از پیش‌نمایش عوض شد؛ دوباره پیش‌نمایش بگیرید.'
                ) : (
                  `اول این دکمه را بزنید و سهم و پرداخت‌کننده‌ی هر واحد را ببینید. اگر تایید کردید، ${batch ? 'تغییرات را ذخیره' : 'قبض را صادر'} کنید.`
                )}
              </p>
            </div>

            {preview && previewed && (
              <TableRegion label="پیش‌نمایش سهم‌ها">
                <table
                  aria-label="پیش‌نمایش سهم‌ها"
                  className="w-full min-w-[480px] text-start text-small"
                  style={{ color: 'var(--text-secondary)' }}
                >
                  <thead style={{ color: 'var(--text-tertiary)' }}>
                    <tr>
                      {['واحد', 'مبنای محاسبه', 'پرداخت‌کننده', 'سهم (ریال)'].map((head) => (
                        <th key={head} className="px-2 py-2 text-start font-medium">
                          {head}
                        </th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {preview.rows.map((row) => (
                      <tr
                        key={row.unitId}
                        className="border-t"
                        style={{ borderColor: 'var(--border-subtle)' }}
                      >
                        <td className="px-2 py-2">{toPersianDigits(row.unitNumber)}</td>
                        <td className="px-2 py-2">{row.basis}</td>
                        <td className="px-2 py-2">
                          {row.payer
                            ? `${row.payer} (${row.payerLabel})`
                            : `${row.payerLabel}، ثبت نشده`}
                        </td>
                        <td
                          className="px-2 py-2 font-bold tabular-nums"
                          style={{ color: 'var(--text-primary)' }}
                        >
                          {formatMoney(row.amount * rate)}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </TableRegion>
            )}
          </div>
        </Card>
      )}

      {upload.progress !== null && files.length > 0 && <UploadProgress upload={upload} />}

      <button
        type="submit"
        disabled={busy}
        className="flex items-center justify-center gap-2 rounded-xl py-3.5 text-body font-bold text-white disabled:opacity-70"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {isSubmitting ? <Loader2 size={17} className="animate-spin" /> : <Save size={17} />}
        {batch ? 'ذخیره‌ی تغییرات' : 'صدور قبض'}
      </button>
    </form>
  )
}
