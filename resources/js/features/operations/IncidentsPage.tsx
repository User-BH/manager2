import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query'
import { z } from 'zod'
import { Loader2, Plus, Save } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { Modal } from '@/shared/ui/Modal'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { Pager, type PageMeta } from '@/shared/ui/Pager'
import { SelectField, TextAreaField, TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { Badge, FilePicker, today, type Option } from './operationsParts'

interface IncidentRow {
  id: number
  number: string
  title: string
  categoryLabel: string
  severityLabel: string
  status: string
  statusLabel: string
  statusColor: string
  occurredOn: string
  unitLabel: string
  visibilityLabel: string
}

interface IncidentsResponse {
  data: IncidentRow[]
  meta: PageMeta
  can: { manage: boolean }
  options: { categories: Option[]; severities: Option[]; statuses: Option[]; units: Option[] }
}

const schema = z.object({
  title: z.string().trim().min(3, 'عنوان را بنویسید').max(150),
  category: z.string().min(1, 'دسته را انتخاب کنید'),
  description: z.string().trim().min(5, 'شرح را بنویسید').max(5000),
  occurred_on: z.string().min(1, 'تاریخ را انتخاب کنید'),
  location: z.string().max(120).optional(),
  severity: z.string(),
  unit_id: z.string().optional(),
})

type Values = z.infer<typeof schema>

function IncidentForm({
  options,
  onClose,
  onSaved,
}: {
  options: IncidentsResponse['options']
  onClose: () => void
  onSaved: () => void
}) {
  const [file, setFile] = useState<File | null>(null)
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
      title: '',
      category: '',
      description: '',
      occurred_on: today(),
      location: '',
      severity: 'normal',
      unit_id: '',
    },
  })
  const occurredOn = useWatch({ control, name: 'occurred_on' })

  async function onSubmit(values: Values) {
    try {
      const res = await api<{ message: string; id: number }>('/incidents', {
        method: 'POST',
        body: { ...values, unit_id: values.unit_id ? Number(values.unit_id) : null },
      })
      if (file) {
        const form = new FormData()
        form.append('attachment', file)
        await api(`/incidents/${res.id}/attachments`, { method: 'POST', body: form })
      }
      toastSuccess(res.message)
      onSaved()
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.errors).length > 0) {
        for (const [field, messages] of Object.entries(error.errors)) {
          setError(field as keyof Values, { message: messages[0] })
        }
        return
      }
      alertError(error, 'ثبتِ حادثه ممکن نشد.')
    }
  }

  return (
    <Modal open title="ثبتِ خسارت یا حادثه" onClose={onClose}>
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3">
        <TextField label="عنوان" error={errors.title?.message} {...register('title')} />
        <SelectField
          label="دسته"
          placeholder="انتخاب کنید…"
          options={options.categories}
          error={errors.category?.message}
          {...register('category')}
        />
        <TextAreaField
          label="شرح"
          rows={4}
          error={errors.description?.message}
          {...register('description')}
        />
        <JalaliDatePicker
          label="تاریخِ وقوع"
          value={occurredOn}
          onChange={(iso) => setValue('occurred_on', iso, { shouldValidate: true })}
          error={errors.occurred_on?.message}
          maxToday
        />
        <SelectField
          label="واحدِ مرتبط"
          placeholder="فضای مشترک"
          options={options.units}
          error={errors.unit_id?.message}
          {...register('unit_id')}
        />
        <TextField label="محل (اختیاری)" {...register('location')} />
        <SelectField label="شدت" options={options.severities} {...register('severity')} />
        <FilePicker file={file} onChange={setFile} label="افزودنِ تصویر یا فایل (اختیاری)" />
        <p className="text-small" style={{ color: 'var(--text-tertiary)' }}>
          تا مدیر سیاستِ نمایش را تعیین کند، فقط شما و مدیران این گزارش را می‌بینید. ثبتِ حادثه
          هزینه‌ای نمی‌سازد.
        </p>
        <button
          type="submit"
          disabled={isSubmitting}
          className="mt-1 flex items-center justify-center gap-2 rounded-xl py-2.5 text-body font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Save size={15} />}
          ثبت
        </button>
      </form>
    </Modal>
  )
}

/**
 * خسارات و حوادث (۱۴/۶؛ سندِ مدیر ۲۰، سندِ واحد ۷۱–۷۷). فهرست همان است که سرور برای این بیننده مجاز می‌داند؛ این صفحه چیزی
 * پنهان نمی‌کند.
 */
export function IncidentsPage() {
  useDocumentTitle('خسارات و حوادث')
  const client = useQueryClient()
  const [page, setPage] = useState(1)
  // فیلترِ اولیه از کارتِ نمای کلی (۱۴/۱۱؛ سندِ مدیر ۳.۲)
  const [params] = useSearchParams()
  const [status, setStatus] = useState(params.get('status') ?? '')
  const [adding, setAdding] = useState(false)

  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.operations.incidents({ status, page }),
    queryFn: ({ signal }) =>
      api<IncidentsResponse>(`/incidents?page=${page}&status=${status}`, { signal }),
    placeholderData: keepPreviousData,
  })

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
          خسارات و حوادث
        </h1>
        <div className="flex flex-wrap items-center gap-2">
          <select
            aria-label="وضعیت"
            value={status}
            onChange={(e) => {
              setStatus(e.target.value)
              setPage(1)
            }}
            className="field rounded-xl px-3 py-2.5 text-body"
          >
            <option value="">همه‌ی وضعیت‌ها</option>
            {data?.options.statuses.map((s) => (
              <option key={s.value} value={s.value}>
                {s.label}
              </option>
            ))}
          </select>
          <button
            onClick={() => setAdding(true)}
            disabled={!data}
            className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-body font-bold text-white disabled:opacity-60"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            <Plus size={16} />
            ثبتِ حادثه
          </button>
        </div>
      </header>

      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {data && (
        <Card title="فهرست">
          {data.data.length === 0 ? (
            <EmptyState message="حادثه‌ای برای نمایش نیست." />
          ) : (
            <ul className="flex flex-col gap-2">
              {data.data.map((row) => (
                <li key={row.id}>
                  <Link
                    to={`/incidents/${row.id}`}
                    className="flex flex-wrap items-center justify-between gap-2 rounded-xl px-3.5 py-3"
                    style={{ backgroundColor: 'var(--surface-sunken)' }}
                  >
                    <span className="min-w-0">
                      <span
                        className="block truncate text-body font-semibold"
                        style={{ color: 'var(--text-primary)' }}
                      >
                        {row.title}
                      </span>
                      <span
                        className="mt-0.5 block text-tiny"
                        style={{ color: 'var(--text-tertiary)' }}
                      >
                        {[
                          row.number,
                          row.categoryLabel,
                          row.unitLabel,
                          row.occurredOn,
                          `شدت: ${row.severityLabel}`,
                        ].join(' · ')}
                        {data.can.manage && ` · نمایش: ${row.visibilityLabel}`}
                      </span>
                    </span>
                    <Badge label={row.statusLabel} color={row.statusColor} />
                  </Link>
                </li>
              ))}
            </ul>
          )}
          <Pager meta={data.meta} onChange={setPage} noun="حادثه" />
        </Card>
      )}

      {adding && data && (
        <IncidentForm
          options={data.options}
          onClose={() => setAdding(false)}
          onSaved={() => {
            setAdding(false)
            void client.invalidateQueries({ queryKey: queryKeys.operations.all() })
          }}
        />
      )}
    </div>
  )
}
