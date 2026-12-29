import { useState, type ReactNode } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { z } from 'zod'
import { Loader2, Save } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { CheckField, DigitsField, SelectField, TextAreaField, TextField } from '@/shared/ui/Field'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { queryKeys } from '@/shared/lib/queryKeys'
import {
  FeatureGate,
  FileGallery,
  ManageGate,
  StagedFiles,
  WeekField,
  useFileRemoval,
  useFileSender,
  type Week,
} from '../communityParts'
import type { AmenitiesResponse, Amenity } from './amenityParts'

/** سقفِ دوره که در فهرستِ آماده نیست */
const CUSTOM = 'custom'

/** قاعده‌های رزرو: فقط عددِ حسابی، و فقط وقتی رزرو در خودِ ساکنا انجام می‌شود */
const RULES = {
  slot_minutes: [10, 1440, 'از ۱۰ تا ۱۴۴۰ دقیقه'],
  gap_minutes: [0, 240, 'از صفر تا ۲۴۰ دقیقه'],
  capacity: [1, 500, 'از ۱ تا ۵۰۰ نفر'],
  slots_per_day: [1, 20, 'از ۱ تا ۲۰ نوبت'],
  advance_days: [1, 90, 'از ۱ تا ۹۰ روز'],
  cancel_hours: [0, 168, 'از صفر تا ۱۶۸ ساعت'],
} as const

const between = (v: string, min: number, max: number) =>
  /^\d+$/.test(v) && Number(v) >= min && Number(v) <= max

/** طولِ دوره به روز؛ خالی یعنی بدون سقف */
const periodOf = (v: { limit_period: string; limit_custom: string }) =>
  v.limit_period === CUSTOM ? v.limit_custom : v.limit_period

const schema = z
  .object({
    name: z.string().trim().min(2, 'نام مشاع را بنویسید').max(120),
    kind: z.string(),
    description: z.string().max(2000),
    location: z.string().max(120),
    booking_type: z.enum(['link', 'inside'], { error: 'نوع رزرو را انتخاب کنید' }),
    external_url: z.string().trim(),
    slot_minutes: z.string(),
    gap_minutes: z.string(),
    capacity: z.string(),
    slots_per_day: z.string(),
    limit_period: z.string(),
    limit_custom: z.string(),
    limit_days: z.string(),
    advance_days: z.string(),
    cancel_hours: z.string(),
    is_active: z.boolean(),
  })
  .superRefine((v, ctx) => {
    const issue = (field: string, message: string) =>
      ctx.addIssue({ code: 'custom', path: [field], message })
    if (v.booking_type === 'link') {
      if (!/^https?:\/\/\S+\.\S+/.test(v.external_url))
        issue('external_url', 'لینک سایت رزرو را کامل و با https:// بنویسید')
      return
    }
    for (const [field, [min, max, message]] of Object.entries(RULES)) {
      if (!between(v[field as keyof typeof RULES], min, max)) issue(field, message)
    }
    if (v.limit_period === '') return
    if (!between(periodOf(v), 2, 90)) issue('limit_custom', 'از ۲ تا ۹۰ روز')
    else if (!between(v.limit_days, 1, Number(periodOf(v))))
      issue('limit_days', 'تعداد روز باید از ۱ تا طول دوره باشد')
  })

type Values = z.infer<typeof schema>

const PERIODS = [
  { value: '', label: 'بدون سقف' },
  { value: '7', label: 'هر هفته' },
  { value: '14', label: 'هر دو هفته' },
  { value: '30', label: 'هر ۳۰ روز' },
  { value: '60', label: 'هر ۶۰ روز' },
  { value: CUSTOM, label: 'تعداد روز انتخابی' },
]

export function AmenityFormPage() {
  const { id } = useParams()
  useDocumentTitle(id ? 'ویرایش مشاع' : 'ایجاد مشاع')
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.amenities.list(),
    queryFn: ({ signal }) => api<AmenitiesResponse>('/amenities', { signal }),
  })
  const amenity = id ? data?.data.find((a) => a.id === Number(id)) : undefined

  return (
    <FeatureGate feature="amenities" label="رزرو مشاعات">
      <ManageGate permission="amenities">
        <div className="flex flex-col gap-5">
          <PageHeader title={id ? 'ویرایش مشاع' : 'ایجاد مشاع'} back="/amenities/manage" />
          {isLoading && <CardListSkeleton items={3} />}
          {error && <ErrorState error={error} onRetry={() => void refetch()} />}
          {data &&
            (id && !amenity ? (
              <EmptyState message="این مشاع پیدا نشد." />
            ) : (
              <AmenityForm key={id ?? 'new'} amenity={amenity ?? null} kinds={data.kinds} />
            ))}
        </div>
      </ManageGate>
    </FeatureGate>
  )
}

function AmenityForm({
  amenity,
  kinds,
}: {
  amenity: Amenity | null
  kinds: { value: string; label: string }[]
}) {
  const navigate = useNavigate()
  const client = useQueryClient()
  const period = amenity?.limitPeriod ? String(amenity.limitPeriod) : ''
  const [week, setWeek] = useState<Week>(amenity?.schedule ?? {})
  const [weekError, setWeekError] = useState<string>()
  const [files, setFiles] = useState<File[]>([])
  const sender = useFileSender()
  const removeFile = useFileRemoval([queryKeys.amenities.all()])
  const {
    register,
    control,
    setError,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      booking_type: amenity ? (amenity.externalUrl ? 'link' : 'inside') : undefined,
      name: amenity?.name ?? '',
      kind: amenity?.kind ?? '',
      description: amenity?.description ?? '',
      location: amenity?.location ?? '',
      slot_minutes: String(amenity?.slotMinutes ?? 60),
      gap_minutes: String(amenity?.gapMinutes ?? 0),
      capacity: String(amenity?.capacity ?? 1),
      slots_per_day: String(amenity?.slotsPerDay ?? 1),
      limit_period: !period ? '' : PERIODS.some((p) => p.value === period) ? period : CUSTOM,
      limit_custom: period,
      limit_days: amenity?.limitDays ? String(amenity.limitDays) : '2',
      advance_days: String(amenity?.advanceDays ?? 14),
      cancel_hours: String(amenity?.cancelHours ?? 0),
      external_url: amenity?.externalUrl ?? '',
      is_active: amenity?.isActive ?? true,
    },
  })

  const limitPeriod = useWatch({ control, name: 'limit_period' })
  const type = useWatch({ control, name: 'booking_type' })

  async function onSubmit(values: Values) {
    setWeekError(undefined)
    const linked = values.booking_type === 'link'
    if (!linked && Object.keys(week).length === 0) {
      setWeekError('حداقل یک روز را انتخاب کنید.')
      return
    }
    const limited = values.limit_period !== ''
    const about = {
      name: values.name,
      kind: values.kind || null,
      description: values.description,
      location: values.location,
      is_active: values.is_active,
    }
    const body = linked
      ? { ...about, external_url: values.external_url }
      : {
          ...about,
          external_url: null,
          schedule: week,
          slot_minutes: values.slot_minutes,
          gap_minutes: values.gap_minutes,
          capacity: values.capacity,
          slots_per_day: values.slots_per_day,
          advance_days: values.advance_days,
          cancel_hours: values.cancel_hours,
          limit_period: limited ? Number(periodOf(values)) : null,
          limit_days: limited ? Number(values.limit_days) : null,
        }
    try {
      const res = await api<{ message: string; id?: number }>(
        amenity ? `/amenities/${amenity.id}` : '/amenities',
        { method: amenity ? 'PUT' : 'POST', body },
      )
      const id = amenity?.id ?? res.id
      await sender.send(
        (form, options) =>
          api(`/amenities/${id}/files`, { method: 'POST', body: form, ...options }),
        files,
      )
      toastSuccess(res.message)
      void client.invalidateQueries({ queryKey: queryKeys.amenities.all() })
      void navigate('/amenities/manage')
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.errors).length > 0) {
        for (const [field, messages] of Object.entries(error.errors)) {
          if (field.startsWith('schedule')) setWeekError(messages[0])
          else setError(field as keyof Values, { message: messages[0] })
        }
        return
      }
      alertError(error, 'ذخیره‌ی مشاع ممکن نشد.')
    }
  }

  return (
    <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-5">
      <Card title="مشخصات">
        <div className="grid gap-3 sm:grid-cols-2">
          <TextField label="نام مشاع" error={errors.name?.message} {...register('name')} />
          <SelectField
            label="نوع (برای تصویر پیش‌فرض)"
            placeholder="خودکار از روی نام"
            options={kinds}
            error={errors.kind?.message}
            {...register('kind')}
          />
          <TextField
            label="محل (اختیاری)"
            error={errors.location?.message}
            {...register('location')}
          />
          <SelectField
            label="نوع رزرو"
            placeholder="انتخاب کنید…"
            options={[
              { value: 'link', label: 'با لینک' },
              { value: 'inside', label: 'بدون لینک' },
            ]}
            error={errors.booking_type?.message}
            {...register('booking_type')}
          />
          {type === 'link' && (
            <div className="sm:col-span-2">
              <TextField
                label="لینک سایت رزرو"
                dir="ltr"
                inputMode="url"
                placeholder="https://"
                error={errors.external_url?.message}
                {...register('external_url')}
              />
            </div>
          )}
          <div className="sm:col-span-2">
            <TextAreaField
              label="توضیحات (اختیاری)"
              rows={4}
              error={errors.description?.message}
              {...register('description')}
            />
          </div>
          <CheckField label="فعال باشد و رزرو بپذیرد" {...register('is_active')} />
        </div>
      </Card>

      <InsideOnly open={type === 'inside'} title="روزها و ساعت‌های استفاده">
        <WeekField
          label="در چه روزهایی و چه ساعت‌هایی باز است؟"
          value={week}
          onChange={setWeek}
          error={weekError}
        />
      </InsideOnly>

      <InsideOnly open={type === 'inside'} title="قاعده‌های رزرو">
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          <DigitsField
            label="مدت هر رزرو (دقیقه)"
            error={errors.slot_minutes?.message}
            {...register('slot_minutes')}
          />
          <DigitsField
            label="فاصله‌ی دو نوبت (دقیقه)"
            error={errors.gap_minutes?.message}
            {...register('gap_minutes')}
          />
          <DigitsField
            label="ظرفیت هم‌زمان (نفر)"
            error={errors.capacity?.message}
            {...register('capacity')}
          />
          <DigitsField
            label="حداکثر نوبت هر نفر در روز"
            error={errors.slots_per_day?.message}
            {...register('slots_per_day')}
          />
          <SelectField
            label="سقف هر نفر در دوره"
            options={PERIODS}
            error={errors.limit_period?.message}
            {...register('limit_period')}
          />
          {limitPeriod === CUSTOM && (
            <DigitsField
              label="طول دوره (روز)"
              maxLength={2}
              error={errors.limit_custom?.message}
              {...register('limit_custom')}
            />
          )}
          {limitPeriod !== '' && (
            <DigitsField
              label="چند روز در هر دوره"
              error={errors.limit_days?.message}
              {...register('limit_days')}
            />
          )}
          <DigitsField
            label="رزرو از چند روز قبل باز باشد"
            error={errors.advance_days?.message}
            {...register('advance_days')}
          />
          <DigitsField
            label="مهلت لغو (ساعت قبل از نوبت)"
            error={errors.cancel_hours?.message}
            {...register('cancel_hours')}
          />
        </div>
      </InsideOnly>

      <Card title="تصویر و فایل" subtitle="اولین تصویر، کاور کارت می‌شود">
        <div className="flex flex-col gap-4">
          {amenity && (
            <FileGallery
              files={amenity.files}
              onRemove={(file) =>
                removeFile(file, () => api(`/amenities/files/${file.id}`, { method: 'DELETE' }))
              }
            />
          )}
          <StagedFiles files={files} onChange={setFiles} />
          {sender.bar}
        </div>
      </Card>

      <button
        type="submit"
        disabled={isSubmitting}
        className="flex items-center justify-center gap-2 rounded-xl py-3 text-body font-bold text-white disabled:opacity-60"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {isSubmitting ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />}
        {amenity ? 'ذخیره‌ی تغییرات' : 'ایجاد مشاع'}
      </button>
    </form>
  )
}

/** «جزئیات ۵»، بندِ ۱۱: روز و ساعت و قاعده تا «بدون لینک» انتخاب نشود بسته است */
function InsideOnly({
  open,
  title,
  children,
}: {
  open: boolean
  title: string
  children: ReactNode
}) {
  return (
    <Card
      title={title}
      subtitle={open ? undefined : 'با انتخاب «بدون لینک» در نوع رزرو باز می‌شود'}
    >
      <fieldset disabled={!open} className={open ? undefined : 'pointer-events-none opacity-50'}>
        {children}
      </fieldset>
    </Card>
  )
}
