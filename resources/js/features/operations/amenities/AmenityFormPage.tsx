import { useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { z } from 'zod'
import { Loader2, Save } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { CheckField, SelectField, TextAreaField, TextField } from '@/shared/ui/Field'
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

const number = (min: number, max: number, message: string) =>
  z.string().refine((v) => /^\d+$/.test(v) && Number(v) >= min && Number(v) <= max, message)

const schema = z
  .object({
    name: z.string().trim().min(2, 'نام مشاع را بنویسید').max(120),
    kind: z.string(),
    description: z.string().max(2000),
    location: z.string().max(120),
    slot_minutes: number(10, 1440, 'از ۱۰ تا ۱۴۴۰ دقیقه'),
    gap_minutes: number(0, 240, 'از صفر تا ۲۴۰ دقیقه'),
    capacity: number(1, 500, 'از ۱ تا ۵۰۰ نفر'),
    slots_per_day: number(1, 20, 'از ۱ تا ۲۰ نوبت'),
    limit_period: z.string(),
    limit_days: z.string(),
    advance_days: number(1, 90, 'از ۱ تا ۹۰ روز'),
    cancel_hours: number(0, 168, 'از صفر تا ۱۶۸ ساعت'),
    external_url: z
      .string()
      .trim()
      .refine((v) => v === '' || /^https?:\/\/\S+\.\S+/.test(v), 'نشانی باید با https:// شروع شود'),
    is_active: z.boolean(),
  })
  .refine(
    (v) =>
      v.limit_period === '' ||
      (/^\d+$/.test(v.limit_days) &&
        Number(v.limit_days) >= 1 &&
        Number(v.limit_days) <= Number(v.limit_period)),
    { path: ['limit_days'], message: 'تعداد روز باید از ۱ تا طول دوره باشد' },
  )

type Values = z.infer<typeof schema>

const PERIODS = [
  { value: '', label: 'بدون سقف' },
  { value: '7', label: 'هر هفته' },
  { value: '14', label: 'هر دو هفته' },
  { value: '30', label: 'هر ۳۰ روز' },
  { value: '60', label: 'هر ۶۰ روز' },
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
      name: amenity?.name ?? '',
      kind: amenity?.kind ?? '',
      description: amenity?.description ?? '',
      location: amenity?.location ?? '',
      slot_minutes: String(amenity?.slotMinutes ?? 60),
      gap_minutes: String(amenity?.gapMinutes ?? 0),
      capacity: String(amenity?.capacity ?? 1),
      slots_per_day: String(amenity?.slotsPerDay ?? 1),
      limit_period: amenity?.limitPeriod ? String(amenity.limitPeriod) : '',
      limit_days: amenity?.limitDays ? String(amenity.limitDays) : '2',
      advance_days: String(amenity?.advanceDays ?? 14),
      cancel_hours: String(amenity?.cancelHours ?? 0),
      external_url: amenity?.externalUrl ?? '',
      is_active: amenity?.isActive ?? true,
    },
  })

  const limitPeriod = useWatch({ control, name: 'limit_period' })

  async function onSubmit(values: Values) {
    setWeekError(undefined)
    if (Object.keys(week).length === 0) {
      setWeekError('دستِ کم یک روز را انتخاب کنید.')
      return
    }
    const limited = values.limit_period !== ''
    const body = {
      ...values,
      kind: values.kind || null,
      schedule: week,
      external_url: values.external_url || null,
      limit_period: limited ? Number(values.limit_period) : null,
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

  const numeric = { type: 'number', inputMode: 'numeric', dir: 'ltr' } as const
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
          <TextField
            label="لینک رزرو در سایت دیگر (اختیاری)"
            dir="ltr"
            inputMode="url"
            placeholder="https://"
            error={errors.external_url?.message}
            {...register('external_url')}
          />
          <div className="sm:col-span-2">
            <TextAreaField
              label="توضیحات (اختیاری)"
              rows={4}
              error={errors.description?.message}
              {...register('description')}
            />
          </div>
        </div>
      </Card>

      <Card title="روزها و ساعت‌های استفاده">
        <WeekField
          label="در چه روزهایی و چه ساعت‌هایی باز است؟"
          value={week}
          onChange={setWeek}
          error={weekError}
        />
      </Card>

      <Card title="قاعده‌های رزرو">
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          <TextField
            label="مدت هر رزرو (دقیقه)"
            {...numeric}
            error={errors.slot_minutes?.message}
            {...register('slot_minutes')}
          />
          <TextField
            label="فاصله‌ی دو نوبت (دقیقه)"
            {...numeric}
            error={errors.gap_minutes?.message}
            {...register('gap_minutes')}
          />
          <TextField
            label="ظرفیت هم‌زمان (نفر)"
            {...numeric}
            error={errors.capacity?.message}
            {...register('capacity')}
          />
          <TextField
            label="حداکثر نوبت هر نفر در روز"
            {...numeric}
            error={errors.slots_per_day?.message}
            {...register('slots_per_day')}
          />
          <SelectField
            label="سقف هر نفر در دوره"
            options={PERIODS}
            error={errors.limit_period?.message}
            {...register('limit_period')}
          />
          {limitPeriod !== '' && (
            <TextField
              label="چند روز در هر دوره"
              {...numeric}
              error={errors.limit_days?.message}
              {...register('limit_days')}
            />
          )}
          <TextField
            label="رزرو از چند روز قبل باز باشد"
            {...numeric}
            error={errors.advance_days?.message}
            {...register('advance_days')}
          />
          <TextField
            label="مهلت لغو (ساعت پیش از نوبت)"
            {...numeric}
            error={errors.cancel_hours?.message}
            {...register('cancel_hours')}
          />
        </div>
        <div className="mt-4">
          <CheckField label="فعال باشد و رزرو بپذیرد" {...register('is_active')} />
        </div>
      </Card>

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
