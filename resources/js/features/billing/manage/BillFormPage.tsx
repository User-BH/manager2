import { useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Calculator, FileText, Loader2, Paperclip, Save, Trash2, X } from 'lucide-react'
import { z } from 'zod'
import { Card, PageHeader } from '@/shared/ui/Card'
import { CheckList, HistoryCard } from '@/shared/ui/DocumentUi'
import { CheckField, SelectField, TextAreaField, TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { ErrorState } from '@/shared/ui/PageState'
import { FormSkeleton } from '@/shared/ui/Skeleton'
import { UploadProgress } from '@/shared/ui/UploadProgress'
import { useApiAction } from '@/shared/hooks/useAction'
import { isUploadCancelled, useUpload } from '@/shared/hooks/useUpload'
import { useDocumentTitle } from '@/shared/hooks'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, confirmAction, toastSuccess } from '@/shared/lib/alert'
import { formatMoney, formatNumber, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ATTACHMENT_EXTENSIONS, acceptFor, uploadProblem } from '@/shared/lib/upload'

interface Option {
  value: string
  label: string
}

interface FormOptions {
  currency: string
  types: Option[]
  splitMethods: Option[]
  coefficients: Record<string, Option[]>
  penalties: Option[]
  units: { value: number; label: string }[]
}

interface BatchDetail {
  batch: {
    id: number
    name: string
    collected: number
    isVoid: boolean
    type: string
    title: string | null
    description: string | null
    totalAmount: number
    splitMethod: string
    coefficients: Record<string, number>
    allUnits: boolean
    unitIds: number[]
    shares: Record<string, number>
    payer: string
    dueOn: string
    penaltyType: string | null
    penaltyValue: number
    files: { id: number; name: string; url: string }[]
  }
  history: { label: string; details: string; by: string | null; at: string | null }[]
}

interface PreviewRow {
  unitId: number
  unitNumber: string
  basis: string
  amount: number
  payer: string | null
  payerLabel: string
}

const MAX_FILES = 5
const money = (message: string) => z.coerce.number({ message }).int('عدد صحیح بنویسید')

const schema = z.object({
  type: z.string().min(1, 'نوع قبض را انتخاب کنید'),
  title: z.string().max(100, 'حداکثر ۱۰۰ کاراکتر').optional(),
  description: z.string().max(2000, 'حداکثر ۲۰۰۰ کاراکتر').optional(),
  total_amount: money('مبلغ کل را وارد کنید').min(1000, 'مبلغ باید حداقل ۱۰۰۰ باشد'),
  split_method: z.string().min(1, 'روش تقسیم را انتخاب کنید'),
  payer: z.string(),
  due_date: z.string().min(1, 'مهلت پرداخت را انتخاب کنید'),
  penalty_type: z.string().optional(),
  penalty_value: z.string().optional(),
  all_units: z.boolean(),
  unit_ids: z.array(z.number()),
  coefficients: z.record(z.string(), z.string()),
  shares: z.record(z.string(), z.string()),
})

type FormInput = z.input<typeof schema>
type FormValues = z.output<typeof schema>

/** «صدور قبض» و «ویرایش قبض» (۱۶/۸؛ سندِ «مدیر»، مالی ۱) — یک فرم. */
export function BillFormPage() {
  const { batchId } = useParams()
  const editing = batchId !== undefined
  useDocumentTitle(editing ? 'ویرایش قبض' : 'صدور قبض')

  const options = useQuery({
    queryKey: queryKeys.bills.options(),
    queryFn: ({ signal }) => api<FormOptions>('/bill-batches/options', { signal }),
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
            : 'بعد از صدور، هر واحد سهمش را در داشبورد خودش می‌بیند.'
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

function BillForm({ options, detail }: { options: FormOptions; detail?: BatchDetail }) {
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const upload = useUpload()
  const { call } = useApiAction()
  const batch = detail?.batch
  const [files, setFiles] = useState<File[]>([])
  const [fileProblem, setFileProblem] = useState<string | null>(null)
  const [preview, setPreview] = useState<PreviewRow[] | null>(null)
  const [previewing, setPreviewing] = useState(false)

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
      type: batch?.type ?? options.types[0]?.value ?? '',
      title: batch?.title ?? '',
      description: batch?.description ?? '',
      total_amount: batch?.totalAmount,
      split_method: batch?.splitMethod ?? 'equal',
      payer: batch?.payer ?? 'tenant',
      due_date: batch?.dueOn ?? '',
      penalty_type: batch?.penaltyType ?? '',
      penalty_value: batch?.penaltyType ? String(batch.penaltyValue) : '',
      all_units: batch?.allUnits ?? true,
      unit_ids: batch?.unitIds ?? [],
      coefficients: Object.fromEntries(
        Object.entries(batch?.coefficients ?? {}).map(([key, value]) => [key, String(value)]),
      ),
      shares: Object.fromEntries(
        Object.entries(batch?.shares ?? {}).map(([key, value]) => [key, String(value)]),
      ),
    },
  })
  const watched = useWatch({ control })
  const method = watched.split_method ?? 'equal'
  const selected = watched.all_units
    ? options.units
    : options.units.filter((unit) => watched.unit_ids?.includes(unit.value))
  const coefficients = options.coefficients[method] ?? []
  const total = Number(watched.total_amount) || 0
  const assigned = selected.reduce(
    (sum, unit) => sum + (Number(watched.shares?.[unit.value]) || 0),
    0,
  )

  /** همان بدنه برای پیش‌نمایش و صدور؛ فقط فیلدهای روشِ انتخاب‌شده فرستاده می‌شود */
  function body(values: FormValues): FormData {
    const form = new FormData()
    form.append('type', values.type)
    form.append('total_amount', String(values.total_amount))
    form.append('split_method', values.split_method)
    form.append('payer', values.payer)
    form.append('due_date', values.due_date)
    form.append('all_units', values.all_units ? '1' : '0')
    if (values.type === 'other') form.append('title', values.title ?? '')
    if (values.description) form.append('description', values.description)
    if (values.penalty_type) {
      form.append('penalty_type', values.penalty_type)
      form.append('penalty_value', values.penalty_value ?? '')
    }
    if (!values.all_units) values.unit_ids.forEach((id) => form.append('unit_ids[]', String(id)))
    coefficients.forEach(({ value }) =>
      form.append(`coefficients[${value}]`, values.coefficients[value] ?? ''),
    )
    if (values.split_method === 'custom')
      selected.forEach(({ value }) => form.append(`shares[${value}]`, values.shares[value] ?? ''))
    return form
  }

  /** خطای هر فیلد زیرِ خودش؛ آنچه فیلدی ندارد پیامِ کلی می‌شود */
  function showErrors(err: unknown, fallback: string) {
    const fields = err instanceof ApiError ? Object.entries(err.errors) : []
    fields.forEach(([field, [message]]) => {
      if (field.startsWith('files')) setFileProblem(message)
      else setError(field as keyof FormInput, { message })
    })
    if (fields.length === 0) alertError(err, fallback)
  }

  async function showPreview(values: FormValues) {
    setPreviewing(true)
    try {
      const result = await api<{ rows: PreviewRow[] }>('/bill-batches/preview', {
        method: 'POST',
        body: body(values),
      })
      setPreview(result.rows)
    } catch (err) {
      setPreview(null)
      showErrors(err, 'محاسبه‌ی سهم‌ها ممکن نشد.')
    } finally {
      setPreviewing(false)
    }
  }

  async function save(values: FormValues, acknowledged = false): Promise<void> {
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

  function addFiles(list: FileList | null) {
    const next = [...files, ...Array.from(list ?? [])]
    const problem =
      next.length + (batch?.files.length ?? 0) > MAX_FILES
        ? `حداکثر ${formatNumber(MAX_FILES)} فایل برای هر قبض.`
        : next.map((file) => uploadProblem(file, ATTACHMENT_EXTENSIONS)).find(Boolean)
    setFileProblem(problem ?? null)
    if (!problem) setFiles(next)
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
          <TextField
            label={`مبلغ کل (${options.currency})`}
            type="number"
            inputMode="numeric"
            min={0}
            error={errors.total_amount?.message}
            {...register('total_amount')}
          />
          <JalaliDatePicker
            opens="bottom"
            label="مهلت پرداخت"
            value={watched.due_date ?? ''}
            onChange={(value) => setValue('due_date', value, { shouldValidate: true })}
            error={errors.due_date?.message}
          />
          <SelectField
            label="پرداخت‌کننده"
            options={[
              { value: 'tenant', label: 'مستأجر (واحد بی‌مستأجر: مالک)' },
              { value: 'owner', label: 'مالک' },
            ]}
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
          {watched.penalty_type && (
            <TextField
              label={
                watched.penalty_type === 'fixed'
                  ? `مبلغ جریمه (${options.currency})`
                  : watched.penalty_type === 'percent'
                    ? 'درصد جریمه'
                    : 'درصد جریمه برای هر روز'
              }
              type="number"
              step="any"
              min={0}
              error={errors.penalty_value?.message}
              {...register('penalty_value')}
            />
          )}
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

      <Card title="تصویر یا فایل قبض" subtitle="عکس یا PDF، تا ۵ فایل ۴ مگابایتی">
        <ul className="flex flex-col gap-2 text-small" style={{ color: 'var(--text-secondary)' }}>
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
          {files.map((file, index) => (
            <li key={`${file.name}-${index}`} className="flex items-center gap-2">
              <Paperclip size={14} />
              <span className="flex-1 truncate">{file.name}</span>
              <button
                type="button"
                aria-label={`برداشتن ${file.name}`}
                onClick={() => setFiles(files.filter((_, i) => i !== index))}
              >
                <X size={14} />
              </button>
            </li>
          ))}
        </ul>
        <label
          className="mt-3 inline-flex cursor-pointer items-center gap-1.5 text-small font-semibold"
          style={{ color: 'var(--color-brand-600)' }}
        >
          <Paperclip size={14} />
          افزودن فایل
          <input
            type="file"
            multiple
            accept={acceptFor(ATTACHMENT_EXTENSIONS)}
            className="sr-only"
            onChange={(event) => {
              addFiles(event.target.files)
              event.target.value = ''
            }}
          />
        </label>
        {fileProblem && (
          <p role="alert" className="mt-2 text-small" style={{ color: 'var(--color-danger)' }}>
            {fileProblem}
          </p>
        )}
      </Card>

      <Card title="واحدها و تقسیم" subtitle="سهم هر واحد از مبلغ کل، از روی اطلاعات واحدها">
        <div className="flex flex-col gap-4">
          <CheckField label="برای همه‌ی واحدها" {...register('all_units')} />
          {!watched.all_units && (
            <CheckList
              label="واحدها"
              options={options.units}
              value={watched.unit_ids ?? []}
              onChange={(ids) => setValue('unit_ids', ids, { shouldValidate: true })}
              error={errors.unit_ids?.message}
            />
          )}
          <div className="sm:max-w-sm">
            <SelectField
              label="روش تقسیم"
              options={options.splitMethods}
              error={errors.split_method?.message}
              {...register('split_method')}
            />
          </div>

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
                  <TextField
                    key={unit.value}
                    label={unit.label}
                    type="number"
                    min={0}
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
                جمع سهم‌ها: {formatMoney(assigned)} از {formatMoney(total)}
              </p>
              {typeof errors.shares?.message === 'string' && (
                <p role="alert" className="text-small" style={{ color: 'var(--color-danger)' }}>
                  {errors.shares.message}
                </p>
              )}
            </fieldset>
          )}

          <button
            type="button"
            disabled={busy}
            onClick={() => void handleSubmit(showPreview)()}
            className="flex items-center gap-2 self-start rounded-xl border px-4 py-2.5 text-small font-semibold disabled:opacity-60"
            style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
          >
            {previewing ? <Loader2 size={15} className="animate-spin" /> : <Calculator size={15} />}
            پیش‌نمایش سهم‌ها
          </button>

          {preview && (
            <div className="overflow-x-auto">
              <table
                aria-label="پیش‌نمایش سهم‌ها"
                className="w-full min-w-[480px] text-start text-small"
                style={{ color: 'var(--text-secondary)' }}
              >
                <thead style={{ color: 'var(--text-tertiary)' }}>
                  <tr>
                    {['واحد', 'مبنای محاسبه', 'پرداخت‌کننده', 'سهم'].map((head) => (
                      <th key={head} className="px-2 py-2 text-start font-medium">
                        {head}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {preview.map((row) => (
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
                        {formatMoney(row.amount)}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>
      </Card>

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
