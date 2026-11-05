import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { z } from 'zod'
import {
  Award,
  CalendarDays,
  Loader2,
  MessageSquareWarning,
  Pencil,
  Plus,
  Save,
} from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { Modal } from '@/shared/ui/Modal'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { SelectField, TextAreaField, TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, promptText, toastSuccess } from '@/shared/lib/alert'
import { formatMoney } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { Badge, FilePicker, PhoneLink, ReportModal, ReportsCard, today } from './operationsParts'
import { ServiceDetailsModal } from './ServiceDetailsModal'

interface Service {
  id: number
  title: string
  category: string
  categoryLabel: string
  description: string | null
  providerCompany: string | null
  contactName: string | null
  contactPhone: string | null
  location: string | null
  startTime: string
  durationMinutes: number | null
  repeat: string
  repeatLabel: string
  weekdays: number[] | null
  everyDays: number | null
  startDate: string
  endDate: string | null
  status: 'active' | 'paused' | 'ended'
  statusLabel: string
  next: string | null
  ratingAverage: number | null
  ratingCount: number
  myScore: number | null
  hasAttachment: boolean
  adminNote?: string | null
  estimatedCost?: number | null
  contractEndsOn?: string | null
  expensesTotal?: number
}

interface ServicesResponse {
  data: Service[]
  can: { manage: boolean; rate: boolean }
  categories: { value: string; label: string }[]
  currency: string
}

const WEEKDAYS: [number, string][] = [
  [6, 'شنبه'],
  [0, 'یکشنبه'],
  [1, 'دوشنبه'],
  [2, 'سه‌شنبه'],
  [3, 'چهارشنبه'],
  [4, 'پنجشنبه'],
  [5, 'جمعه'],
]

const schema = z.object({
  title: z.string().trim().min(2, 'عنوان را بنویسید').max(120),
  category: z.string().min(1, 'نوع را انتخاب کنید'),
  repeat: z.string(),
  every_days: z.string().optional(),
  start_date: z.string().min(1, 'تاریخِ شروع را انتخاب کنید'),
  end_date: z.string().optional(),
  start_time: z.string().min(1, 'ساعت را انتخاب کنید'),
  duration_minutes: z.string().optional(),
  provider_company: z.string().max(120).optional(),
  contact_name: z.string().max(120).optional(),
  contact_phone: z.string().max(30).optional(),
  location: z.string().max(120).optional(),
  description: z.string().max(1000).optional(),
  admin_note: z.string().max(500).optional(),
  estimated_cost: z.string().optional(),
})

type Values = z.infer<typeof schema>

function ServiceForm({
  service,
  categories,
  onClose,
  onSaved,
}: {
  service: Service | null
  categories: { value: string; label: string }[]
  onClose: () => void
  onSaved: () => void
}) {
  const [weekdays, setWeekdays] = useState<number[]>(service?.weekdays ?? [])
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
      title: service?.title ?? '',
      category: service?.category ?? '',
      repeat: service?.repeat ?? 'monthly',
      every_days: service?.everyDays ? String(service.everyDays) : '',
      start_date: service?.startDate ?? today(),
      end_date: service?.endDate ?? '',
      start_time: service?.startTime ?? '09:00',
      duration_minutes: service?.durationMinutes ? String(service.durationMinutes) : '',
      provider_company: service?.providerCompany ?? '',
      contact_name: service?.contactName ?? '',
      contact_phone: service?.contactPhone ?? '',
      location: service?.location ?? '',
      description: service?.description ?? '',
      admin_note: service?.adminNote ?? '',
      estimated_cost: service?.estimatedCost != null ? String(service.estimatedCost) : '',
    },
  })
  const repeat = useWatch({ control, name: 'repeat' })
  const startDate = useWatch({ control, name: 'start_date' })
  const endDate = useWatch({ control, name: 'end_date' })

  async function onSubmit(values: Values) {
    const form = new FormData()
    Object.entries(values).forEach(([key, value]) => {
      if (value) form.append(key, value)
    })
    if (repeat === 'weekly') weekdays.forEach((d) => form.append('weekdays[]', String(d)))
    if (file) form.append('attachment', file)
    try {
      const res = await api<{ message: string }>(
        service ? `/services/${service.id}` : '/services',
        { method: 'POST', body: form },
      )
      toastSuccess(res.message)
      onSaved()
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.errors).length > 0) {
        for (const [field, messages] of Object.entries(error.errors)) {
          setError(field as keyof Values, { message: messages[0] })
        }
        return
      }
      alertError(error, 'ذخیره‌ی سرویس ممکن نشد.')
    }
  }

  return (
    <Modal open title={service ? 'ویرایشِ سرویس' : 'سرویسِ تازه'} onClose={onClose}>
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3">
        <TextField label="عنوان" error={errors.title?.message} {...register('title')} />
        <SelectField
          label="نوع"
          placeholder="انتخاب کنید…"
          options={categories}
          error={errors.category?.message}
          {...register('category')}
        />
        <SelectField
          label="تکرار"
          options={[
            { value: 'once', label: 'یک‌باره' },
            { value: 'weekly', label: 'هفتگی' },
            { value: 'every_days', label: 'هر چند روز' },
            { value: 'monthly', label: 'ماهانه' },
          ]}
          {...register('repeat')}
        />
        {repeat === 'weekly' && (
          <div
            className="flex flex-wrap gap-2 text-small"
            style={{ color: 'var(--text-secondary)' }}
          >
            {WEEKDAYS.map(([day, label]) => (
              <label key={day} className="flex items-center gap-1">
                <input
                  type="checkbox"
                  checked={weekdays.includes(day)}
                  onChange={(e) =>
                    setWeekdays(
                      e.target.checked ? [...weekdays, day] : weekdays.filter((d) => d !== day),
                    )
                  }
                />
                {label}
              </label>
            ))}
          </div>
        )}
        {repeat === 'every_days' && (
          <TextField
            label="هر چند روز"
            type="number"
            error={errors.every_days?.message}
            {...register('every_days')}
          />
        )}
        <JalaliDatePicker
          label="تاریخِ شروع"
          value={startDate}
          onChange={(iso) => setValue('start_date', iso, { shouldValidate: true })}
          error={errors.start_date?.message}
        />
        {repeat !== 'once' && (
          <JalaliDatePicker
            label="تاریخِ پایان (اختیاری)"
            value={endDate ?? ''}
            onChange={(iso) => setValue('end_date', iso)}
            error={errors.end_date?.message}
          />
        )}
        <TextField
          label="ساعت"
          type="time"
          dir="ltr"
          error={errors.start_time?.message}
          {...register('start_time')}
        />
        <TextField label="مدت به دقیقه (اختیاری)" type="number" {...register('duration_minutes')} />
        <TextField label="شرکت (اختیاری)" {...register('provider_company')} />
        <TextField label="نامِ مسئول (اختیاری)" {...register('contact_name')} />
        <TextField
          label="شماره‌ی تماس (اختیاری)"
          dir="ltr"
          inputMode="tel"
          error={errors.contact_phone?.message}
          {...register('contact_phone')}
        />
        <TextField label="مکان (اختیاری)" {...register('location')} />
        <TextAreaField label="توضیحات (اختیاری)" rows={2} {...register('description')} />
        <TextAreaField label="یادداشتِ مدیر؛ ساکن نمی‌بیند" rows={2} {...register('admin_note')} />
        <TextField
          label="هزینه‌ی برآوردی؛ هزینه‌ی ثبت‌شده نمی‌سازد"
          type="number"
          {...register('estimated_cost')}
        />
        {!service && <FilePicker file={file} onChange={setFile} />}
        <button
          type="submit"
          disabled={isSubmitting}
          className="mt-1 flex items-center justify-center gap-2 rounded-xl py-2.5 text-body font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Save size={15} />}
          ذخیره
        </button>
      </form>
    </Modal>
  )
}

/**
 * سرویس‌های دوره‌ای (۱۴/۶؛ سندِ مدیر ۱۸، سندِ واحد ۵۹–۶۵): برنامه، سرویس‌دهنده، امتیاز و گزارشِ مشکل. ساکن فقط می‌بیند، امتیاز
 * می‌دهد و گزارش می‌کند؛ ثبتِ برنامه هزینه نمی‌سازد.
 */
export function ServicesPage() {
  useDocumentTitle('سرویس‌های دوره‌ای')
  const client = useQueryClient()
  const [form, setForm] = useState<{ service: Service | null } | null>(null)
  const [reporting, setReporting] = useState<Service | null>(null)
  const [details, setDetails] = useState<Service | null>(null)

  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.operations.services(),
    queryFn: ({ signal }) => api<ServicesResponse>('/services', { signal }),
  })
  const refresh = () => void client.invalidateQueries({ queryKey: queryKeys.operations.all() })

  async function act(path: string, body: unknown, fallback: string) {
    try {
      const res = await api<{ message: string }>(path, { method: 'POST', body })
      toastSuccess(res.message)
      refresh()
    } catch (err) {
      alertError(err, fallback)
    }
  }

  async function rate(service: Service, score: number) {
    const comment = await promptText({
      title: `امتیازِ ${score} به «${service.title}»`,
      text: 'توضیح اختیاری است و فقط مدیر می‌بیند.',
      confirmLabel: 'ثبتِ امتیاز',
    })
    if (comment === null) return
    await act(
      `/services/${service.id}/rate`,
      { score, comment: comment || null },
      'ثبتِ امتیاز ممکن نشد.',
    )
  }

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
          سرویس‌های دوره‌ای
        </h1>
        {data?.can.manage && (
          <button
            onClick={() => setForm({ service: null })}
            className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-body font-bold text-white"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            <Plus size={16} />
            سرویسِ تازه
          </button>
        )}
      </header>

      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data?.data.length === 0 && <EmptyState message="سرویسی ثبت نشده است." />}

      {data?.data.map((service) => (
        <Card key={service.id} title={service.title}>
          <div
            className="flex flex-col gap-2 text-small"
            style={{ color: 'var(--text-secondary)' }}
          >
            <div className="flex flex-wrap items-center gap-2">
              <Badge
                label={service.statusLabel}
                color={service.status === 'active' ? 'emerald' : 'slate'}
              />
              <span>{service.categoryLabel}</span>
              <span className="flex items-center gap-1">
                <CalendarDays size={13} />
                {service.repeatLabel} · ساعتِ {service.startTime}
              </span>
              {service.next && <strong>نوبتِ بعد: {service.next}</strong>}
            </div>
            {service.description && <p className="leading-6">{service.description}</p>}
            <div className="flex flex-wrap items-center gap-3">
              {[service.providerCompany, service.contactName, service.location]
                .filter(Boolean)
                .join(' · ')}
              {service.contactPhone && <PhoneLink phone={service.contactPhone} />}
              {service.hasAttachment && (
                <a
                  href={`/api/v1/services/${service.id}/attachment`}
                  target="_blank"
                  rel="noopener"
                  style={{ color: 'var(--color-brand-600)' }}
                >
                  پیوست
                </a>
              )}
            </div>
            <div className="flex flex-wrap items-center gap-2">
              <span className="flex items-center gap-1">
                <Award size={13} />
                {service.ratingAverage ?? '—'} ({service.ratingCount} امتیاز)
              </span>
              {data.can.rate && service.status !== 'ended' && (
                <span className="flex items-center gap-1">
                  امتیازِ شما:
                  {[1, 2, 3, 4, 5].map((score) => (
                    <button
                      key={score}
                      type="button"
                      aria-label={`امتیاز ${score} به ${service.title}`}
                      onClick={() => void rate(service, score)}
                      className="rounded px-1.5 py-0.5 font-bold"
                      style={{
                        backgroundColor:
                          service.myScore === score
                            ? 'var(--color-brand-500)'
                            : 'var(--surface-sunken)',
                        color: service.myScore === score ? 'white' : 'var(--text-secondary)',
                      }}
                    >
                      {score}
                    </button>
                  ))}
                </span>
              )}
              {data.can.rate && (
                <button
                  type="button"
                  onClick={() => setReporting(service)}
                  className="flex items-center gap-1 rounded-lg border px-2.5 py-1 font-semibold"
                  style={{ borderColor: 'var(--border-default)' }}
                >
                  <MessageSquareWarning size={12} />
                  گزارشِ مشکل
                </button>
              )}
            </div>
            {data.can.manage && (
              <div
                className="mt-1 flex flex-wrap items-center gap-2 border-t pt-2"
                style={{ borderColor: 'var(--border-subtle)' }}
              >
                {service.adminNote && <span>یادداشت: {service.adminNote}</span>}
                {service.estimatedCost != null && (
                  <span>
                    برآورد: {formatMoney(service.estimatedCost)} {data.currency}
                  </span>
                )}
                <span>
                  هزینه‌های پیوندشده: {formatMoney(service.expensesTotal ?? 0)} {data.currency}
                </span>
                <button
                  type="button"
                  aria-label={`ویرایش ${service.title}`}
                  onClick={() => setForm({ service })}
                  className="flex items-center gap-1 rounded-lg border px-2.5 py-1 font-semibold"
                  style={{ borderColor: 'var(--border-default)' }}
                >
                  <Pencil size={12} />
                  ویرایش
                </button>
                <button
                  type="button"
                  aria-label={`جزئیات ${service.title}`}
                  onClick={() => setDetails(service)}
                  className="rounded-lg border px-2.5 py-1 font-semibold"
                  style={{ borderColor: 'var(--border-default)' }}
                >
                  جزئیات
                </button>
                {(['active', 'paused', 'ended'] as const)
                  .filter((status) => status !== service.status)
                  .map((status) => (
                    <button
                      key={status}
                      type="button"
                      onClick={() =>
                        void act(
                          `/services/${service.id}/status`,
                          { status },
                          'تغییرِ وضعیت ممکن نشد.',
                        )
                      }
                      className="rounded-lg border px-2.5 py-1 font-semibold"
                      style={{ borderColor: 'var(--border-default)' }}
                    >
                      {{ active: 'ادامه', paused: 'توقف', ended: 'پایان' }[status]}
                    </button>
                  ))}
              </div>
            )}
          </div>
        </Card>
      ))}

      <ReportsCard type="service" />

      {form && data && (
        <ServiceForm
          service={form.service}
          categories={data.categories}
          onClose={() => setForm(null)}
          onSaved={() => {
            setForm(null)
            refresh()
          }}
        />
      )}
      {details && data && (
        <ServiceDetailsModal
          serviceId={details.id}
          title={details.title}
          currency={data.currency}
          onClose={() => setDetails(null)}
        />
      )}
      {reporting && (
        <ReportModal
          type="service"
          subjectId={reporting.id}
          title={`گزارشِ مشکل: ${reporting.title}`}
          onClose={() => setReporting(null)}
        />
      )}
    </div>
  )
}
