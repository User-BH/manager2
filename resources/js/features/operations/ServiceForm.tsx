import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Navigate, useNavigate, useParams } from 'react-router-dom'
import { useForm, useWatch, type UseFormRegisterReturn } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Loader2, Save } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { PhotoPicker } from '@/shared/ui/DocumentPicker'
import { ToggleCard } from '@/shared/ui/DocumentUi'
import { ErrorState } from '@/shared/ui/PageState'
import { FormSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import {
  CheckField,
  DigitsField,
  RialField,
  SelectField,
  TextAreaField,
  TextField,
} from '@/shared/ui/Field'
import { JalaliDatePicker, TimeField } from '@/shared/ui/JalaliDatePicker'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { normalizeDigits } from '@/shared/lib/calculator'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ManageGate, WEEKDAYS, type Rating } from './communityParts'
import { today } from './operationsParts'

export interface Service extends Rating {
  id: number
  title: string
  category: string
  categoryOther: string | null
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
  dates: string[] | null
  startDate: string
  endDate: string | null
  status: 'active' | 'paused' | 'ended'
  statusLabel: string
  next: string | null
  hasAttachment: boolean
  hasImage: boolean
  attachmentUrl: string | null
  link: string | null
  estimatedCost: number | null
  adminNote?: string | null
  contractEndsOn?: string | null
  visibleToUnits?: boolean
  showPhone?: boolean
  showLink?: boolean
  showCompany?: boolean
  showCost?: boolean
}

export interface ServicesResponse {
  data: Service[]
  can: { manage: boolean; rate: boolean }
  categories: { value: string; label: string }[]
  currency: string
}

/** همان `PeriodicService::MAX_DATES` */
const MAX_DATES = 60

const schema = z
  .object({
    title: z.string().trim().min(2, 'عنوان را بنویسید').max(120),
    category: z.string().min(1, 'نوع را انتخاب کنید'),
    category_other: z.string().max(60).optional(),
    repeat: z.string(),
    every_days: z.string().optional(),
    dates_count: z.string(),
    dates: z.array(z.string()),
    start_date: z.string(),
    end_date: z.string().optional(),
    start_time: z.string().min(1, 'ساعت را انتخاب کنید'),
    duration_minutes: z.string().optional(),
    provider_company: z.string().max(120).optional(),
    contact_name: z.string().max(120).optional(),
    contact_phone: z
      .string()
      .transform((value) => normalizeDigits(value).replace(/[\s-]/g, ''))
      .refine((value) => /^\+?\d{3,15}$/.test(value), 'شماره‌ی تماس را درست بنویسید'),
    link: z.string().trim().max(500).optional(),
    visible_to_units: z.boolean(),
    show_phone: z.boolean(),
    show_link: z.boolean(),
    show_company: z.boolean(),
    show_cost: z.boolean(),
    location: z.string().max(120).optional(),
    description: z.string().max(1000).optional(),
    admin_note: z.string().max(500).optional(),
    estimated_cost: z.string().optional(),
  })
  .refine((v) => v.category !== 'other' || Boolean(v.category_other?.trim()), {
    path: ['category_other'],
    message: 'نوع سرویس را بنویسید',
  })
  .superRefine((v, ctx) => {
    const fail = (path: (string | number)[], message: string) =>
      ctx.addIssue({ code: 'custom', path, message })
    if (v.repeat !== 'dates') {
      if (!v.start_date) fail(['start_date'], 'تاریخ شروع را انتخاب کنید')
      return
    }
    if (v.dates.length === 0) fail(['dates_count'], 'بنویسید چند روز')
    v.dates.forEach((date, index) => {
      if (!date) fail(['dates', index], 'این روز را انتخاب کنید')
      else if (v.dates.indexOf(date) < index) fail(['dates', index], 'این روز تکراری است')
    })
  })

type Values = z.input<typeof schema>

/** صفحه‌ی «ایجاد» و «ویرایش» («جزئیات ۴»، بندِ ۷)؛ نشانیِ مستقیم هم مجوز می‌خواهد */
export function ServiceFormPage() {
  const { id } = useParams()
  const title = id ? 'ویرایش سرویس دوره‌ای' : 'ایجاد سرویس دوره‌ای'
  useDocumentTitle(title)
  const navigate = useNavigate()
  const client = useQueryClient()
  const { data, error, refetch } = useQuery({
    queryKey: queryKeys.operations.services(),
    queryFn: ({ signal }) => api<ServicesResponse>('/services', { signal }),
  })
  const service = data?.data.find((row) => String(row.id) === id)
  if (data && id && !service) return <Navigate to="/services/manage" replace />

  return (
    <ManageGate permission="periodic_services">
      <div className="flex flex-col gap-5">
        <PageHeader title={title} back="/services/manage" />
        {error && <ErrorState error={error} onRetry={() => void refetch()} />}
        {!data && !error && <FormSkeleton />}
        {data && (
          <ServiceForm
            key={id ?? 'new'}
            service={service ?? null}
            categories={data.categories}
            currency={data.currency}
            onSaved={() => {
              void client.invalidateQueries({ queryKey: queryKeys.operations.all() })
              void navigate('/services/manage')
            }}
          />
        )}
      </div>
    </ManageGate>
  )
}

/** ثبت و ویرایشِ سرویس؛ برنامه هزینه نمی‌سازد */
export function ServiceForm({
  service,
  categories,
  currency,
  onSaved,
}: {
  service: Service | null
  categories: { value: string; label: string }[]
  currency: string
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
  } = useForm<Values, unknown, z.output<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: {
      title: service?.title ?? '',
      category: service?.category ?? '',
      category_other: service?.categoryOther ?? '',
      repeat: service?.repeat ?? 'monthly',
      every_days: service?.everyDays ? String(service.everyDays) : '',
      dates_count: service?.dates ? String(service.dates.length) : '',
      dates: service?.dates ?? [],
      start_date: service?.startDate ?? today(),
      end_date: service?.endDate ?? '',
      start_time: service?.startTime ?? '09:00',
      duration_minutes: service?.durationMinutes ? String(service.durationMinutes) : '',
      provider_company: service?.providerCompany ?? '',
      contact_name: service?.contactName ?? '',
      contact_phone: service?.contactPhone ?? '',
      link: service?.link ?? '',
      visible_to_units: service?.visibleToUnits ?? true,
      show_phone: service?.showPhone ?? true,
      show_link: service?.showLink ?? true,
      show_company: service?.showCompany ?? true,
      show_cost: service?.showCost ?? true,
      location: service?.location ?? '',
      description: service?.description ?? '',
      admin_note: service?.adminNote ?? '',
      estimated_cost: service?.estimatedCost != null ? String(service.estimatedCost) : '',
    },
  })
  const repeat = useWatch({ control, name: 'repeat' })
  const category = useWatch({ control, name: 'category' })
  const startDate = useWatch({ control, name: 'start_date' })
  const endDate = useWatch({ control, name: 'end_date' })
  const visible = useWatch({ control, name: 'visible_to_units' })
  const cost = useWatch({ control, name: 'estimated_cost' })
  const dates = useWatch({ control, name: 'dates' })

  /** به همان تعداد فیلدِ تاریخ؛ روزهای انتخاب‌شده با کم و زیاد کردنِ عدد نمی‌پرند */
  function resize(count: number) {
    const size = Math.min(Math.max(count, 0), MAX_DATES)
    setValue(
      'dates',
      Array.from({ length: size }, (_, index) => dates[index] ?? ''),
    )
  }

  async function onSubmit(values: z.output<typeof schema>) {
    const form = new FormData()
    const { dates: chosen, dates_count: _count, ...rest } = values
    Object.entries(rest).forEach(([key, value]) => {
      if (typeof value === 'boolean') form.append(key, value ? '1' : '0')
      else if (value) form.append(key, value)
    })
    if (repeat === 'dates') chosen.forEach((date) => form.append('dates[]', date))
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
          setError((field === 'dates' ? 'dates_count' : field) as keyof Values, {
            message: messages[0],
          })
        }
        return
      }
      alertError(error, 'ذخیره‌ی سرویس ممکن نشد.')
    }
  }

  return (
    <form
      onSubmit={(event) => void handleSubmit(onSubmit)(event)}
      className="flex flex-col gap-5"
      noValidate
    >
      <ToggleCard
        title="نمایش به واحدها"
        on="واحدها این سرویس را در صفحه‌ی سرویس‌ها و روی تقویم خود می‌بینند."
        off="فقط مدیران این سرویس را می‌بینند؛ واحدها از آن خبر ندارند."
        checked={visible}
        onChange={(next) => setValue('visible_to_units', next)}
      />

      <Card title="مشخصات">
        <div className="grid gap-4 sm:grid-cols-2">
          <TextField label="عنوان" error={errors.title?.message} {...register('title')} />
          <SelectField
            label="نوع"
            placeholder="انتخاب کنید…"
            options={categories}
            error={errors.category?.message}
            {...register('category')}
          />
          {category === 'other' && (
            <TextField
              label="نوع سرویس را بنویسید"
              error={errors.category_other?.message}
              {...register('category_other')}
            />
          )}
          <TextField
            label="مکان (اختیاری)"
            error={errors.location?.message}
            {...register('location')}
          />
          <div className="sm:col-span-2">
            <TextAreaField
              label="توضیحات (اختیاری)"
              rows={3}
              error={errors.description?.message}
              {...register('description')}
            />
          </div>
          <div className="sm:col-span-2">
            <PhotoPicker
              label={service?.hasImage ? 'تصویر سرویس' : 'تصویر سرویس (اختیاری)'}
              file={file}
              current={service?.hasImage ? service.attachmentUrl : null}
              onChange={setFile}
            />
          </div>
        </div>
      </Card>

      <Card title="برنامه">
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <SelectField
            label="تکرار"
            options={[
              { value: 'once', label: 'یک‌باره' },
              { value: 'weekly', label: 'هفتگی' },
              { value: 'every_days', label: 'هر چند روز' },
              { value: 'monthly', label: 'ماهانه' },
              { value: 'dates', label: 'روزهای انتخابی' },
            ]}
            error={errors.repeat?.message}
            {...register('repeat')}
          />
          {repeat === 'every_days' && (
            <DigitsField
              label="هر چند روز"
              error={errors.every_days?.message}
              {...register('every_days')}
            />
          )}
          {repeat === 'dates' && (
            <DigitsField
              label="تعداد روزها"
              placeholder="مثلاً ۵"
              maxLength={2}
              error={errors.dates_count?.message}
              {...register('dates_count', {
                onChange: (event: { target: { value: string } }) =>
                  resize(Number(event.target.value)),
              })}
            />
          )}
          {repeat !== 'dates' && (
            <JalaliDatePicker
              label="تاریخ شروع"
              value={startDate}
              onChange={(iso) => setValue('start_date', iso, { shouldValidate: true })}
              error={errors.start_date?.message}
            />
          )}
          {repeat !== 'dates' && repeat !== 'once' && (
            <JalaliDatePicker
              label="تاریخ پایان (اختیاری)"
              value={endDate ?? ''}
              onChange={(iso) => setValue('end_date', iso)}
              error={errors.end_date?.message}
            />
          )}
          <TimeField label="ساعت" error={errors.start_time?.message} {...register('start_time')} />
          <DigitsField
            label="مدت به دقیقه (اختیاری)"
            error={errors.duration_minutes?.message}
            {...register('duration_minutes')}
          />
        </div>
        {repeat === 'weekly' && (
          <fieldset
            className="mt-4 flex flex-wrap gap-x-4 gap-y-2 text-small"
            style={{ color: 'var(--text-secondary)' }}
          >
            <legend className="mb-2 font-semibold">روزهای هفته</legend>
            {WEEKDAYS.map(([day, label]) => (
              <label key={day} className="flex min-h-9 items-center gap-1.5">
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
          </fieldset>
        )}
        {repeat === 'dates' && dates.length > 0 && (
          <div
            role="group"
            aria-label="روزهای انتخابی"
            className="mt-4 grid gap-4 rounded-2xl p-4 sm:grid-cols-2 lg:grid-cols-4"
            style={{ backgroundColor: 'var(--surface-sunken)' }}
          >
            {dates.map((date, index) => (
              <JalaliDatePicker
                key={`date-${index}`}
                label={`روز ${formatNumber(index + 1)}`}
                value={date}
                onChange={(iso) => setValue(`dates.${index}`, iso, { shouldValidate: true })}
                error={errors.dates?.[index]?.message}
              />
            ))}
          </div>
        )}
      </Card>

      <Card title="تماس و مجری">
        <div className="grid gap-4 sm:grid-cols-2">
          <div className="flex flex-col gap-2">
            <TextField
              label="شماره‌ی تماس"
              dir="ltr"
              inputMode="tel"
              error={errors.contact_phone?.message}
              {...register('contact_phone')}
            />
            <Shown field={register('show_phone')} what="شماره‌ی تماس" disabled={!visible} />
          </div>
          <TextField
            label="نام مسئول (اختیاری)"
            error={errors.contact_name?.message}
            {...register('contact_name')}
          />
          <div className="flex flex-col gap-2">
            <TextField
              label="شرکت (اختیاری)"
              error={errors.provider_company?.message}
              {...register('provider_company')}
            />
            <Shown field={register('show_company')} what="نام شرکت" disabled={!visible} />
          </div>
          <div className="flex flex-col gap-2">
            <TextField
              label="لینک اینترنتی (اختیاری)"
              dir="ltr"
              inputMode="url"
              placeholder="example.com"
              error={errors.link?.message}
              {...register('link')}
            />
            <Shown field={register('show_link')} what="لینک" disabled={!visible} />
          </div>
        </div>
      </Card>

      <Card title="هزینه و یادداشت">
        <div className="grid items-start gap-4 sm:grid-cols-2">
          <div className="flex flex-col gap-2">
            <RialField
              label={`هزینه‌ی برآوردی، ${currency} (اختیاری)`}
              amount={cost}
              error={errors.estimated_cost?.message}
              {...register('estimated_cost')}
            />
            <Shown field={register('show_cost')} what="هزینه‌ی برآوردی" disabled={!visible} />
          </div>
          <TextAreaField
            label="یادداشت مدیر؛ واحدها نمی‌بینند"
            rows={3}
            error={errors.admin_note?.message}
            {...register('admin_note')}
          />
        </div>
      </Card>

      <button
        type="submit"
        disabled={isSubmitting}
        className="flex items-center justify-center gap-2 rounded-xl py-3 text-body font-bold text-white disabled:opacity-60"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Save size={15} />}
        ذخیره
      </button>
    </form>
  )
}

/** چک‌باکسِ زیرِ هر مورد: واحدها همین یکی را ببینند یا نه */
function Shown({
  field,
  what,
  disabled,
}: {
  field: UseFormRegisterReturn
  what: string
  disabled: boolean
}) {
  return (
    <span className={disabled ? 'opacity-50' : undefined}>
      <CheckField label={`واحدها ${what} را ببینند`} {...field} />
    </span>
  )
}
