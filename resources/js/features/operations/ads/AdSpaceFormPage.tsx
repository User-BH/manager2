import { useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Loader2, Save } from 'lucide-react'
import { z } from 'zod'
import { Card, PageHeader } from '@/shared/ui/Card'
import { CheckField, SelectField, TextAreaField, TextField } from '@/shared/ui/Field'
import { ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { api, ApiError } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'
import { FeatureGate, StagedFiles, useFileSender } from '../communityParts'
import type { AdSpace, AdSpacesResponse } from './adParts'

const rial = z
  .string()
  .regex(/^\d*$/, 'عدد صحیح بنویسید')
  .refine((value) => value === '' || Number(value) >= 10_000, 'حداقل ۱۰٬۰۰۰ ریال')

const centimetres = z
  .string()
  .regex(/^\d*$/, 'عدد صحیح بنویسید')
  .refine(
    (value) => value === '' || (Number(value) >= 1 && Number(value) <= 100_000),
    'عدد درست نیست',
  )

const schema = z.object({
  kind: z.string().min(1, 'نوع فضا را انتخاب کنید'),
  code: z.string().max(20),
  floor: z.string().max(60),
  width_cm: centimetres,
  height_cm: centimetres,
  is_lit: z.boolean(),
  capacity: z
    .string()
    .refine(
      (value) => /^\d+$/.test(value) && Number(value) >= 1 && Number(value) <= 50,
      'عددی از ۱ تا ۵۰ بنویسید',
    ),
  name: z.string().trim().min(2, 'نام فضا را بنویسید').max(120),
  location: z.string().max(150),
  description: z.string().max(3000),
  daily_rial: rial,
  monthly_rial: rial,
  is_active: z.boolean(),
  book: z.boolean(),
})

type Values = z.infer<typeof schema>

export function AdSpaceFormPage() {
  const { id } = useParams()
  const title = id ? 'ویرایش فضای تبلیغاتی' : 'ایجاد فضای تبلیغاتی'
  useDocumentTitle(title)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.adSpaces.one(id ?? ''),
    queryFn: ({ signal }) =>
      api<{ space: AdSpace }>(`/ad-spaces/${encodeURIComponent(id ?? '')}`, { signal }),
    enabled: id !== undefined,
  })
  const kinds = useQuery({
    queryKey: queryKeys.adSpaces.list(),
    queryFn: ({ signal }) => api<AdSpacesResponse>('/ad-spaces', { signal }),
  })

  return (
    <FeatureGate feature="ad_spaces" label="فضاهای تبلیغاتی">
      <div className="flex flex-col gap-5">
        <PageHeader title={title} back={id ? `/ad-spaces/${id}` : '/ad-spaces'} />
        {(isLoading || kinds.isLoading) && <CardListSkeleton items={3} />}
        {(error || kinds.error) && (
          <ErrorState
            error={error ?? kinds.error}
            onRetry={() => void Promise.all([refetch(), kinds.refetch()])}
          />
        )}
        {(!id || data) && kinds.data && (
          <SpaceForm key={id ?? 'new'} space={data?.space ?? null} kinds={kinds.data.kinds} />
        )}
      </div>
    </FeatureGate>
  )
}

const number = (value: string) => (value === '' ? null : Number(value))

function SpaceForm({ space, kinds }: { space: AdSpace | null; kinds: AdSpacesResponse['kinds'] }) {
  const navigate = useNavigate()
  const client = useQueryClient()
  const [files, setFiles] = useState<File[]>([])
  const sender = useFileSender()
  const {
    register,
    setError,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      name: space?.name ?? '',
      location: space?.location ?? '',
      description: space?.description ?? '',
      kind: space?.kind ?? '',
      code: space?.code ?? '',
      floor: space?.floor ?? '',
      width_cm: space?.widthCm ? String(space.widthCm) : '',
      height_cm: space?.heightCm ? String(space.heightCm) : '',
      is_lit: space?.isLit ?? false,
      capacity: String(space?.capacity ?? 1),
      daily_rial: space?.dailyRial ? String(space.dailyRial) : '',
      monthly_rial: space?.monthlyRial ? String(space.monthlyRial) : '',
      is_active: space?.isActive ?? true,
      book: space === null,
    },
  })

  async function save({ book, ...values }: Values) {
    try {
      const result = await api<{ message: string; id?: number }>(
        space ? `/ad-spaces/${space.id}` : '/ad-spaces',
        {
          method: space ? 'PUT' : 'POST',
          body: {
            ...values,
            width_cm: number(values.width_cm),
            height_cm: number(values.height_cm),
            capacity: Number(values.capacity),
            daily_rial: number(values.daily_rial),
            monthly_rial: number(values.monthly_rial),
          },
        },
      )
      const id = space?.id ?? result.id
      await sender.send(
        (form, options) =>
          api(`/ad-spaces/${id}/files`, { method: 'POST', body: form, ...options }),
        files,
      )
      toastSuccess(result.message)
      void client.invalidateQueries({ queryKey: queryKeys.adSpaces.all() })
      void navigate(`/ad-spaces/${id}${!space && book && values.is_active ? '?book=1' : ''}`)
    } catch (error) {
      const fields = error instanceof ApiError ? Object.entries(error.errors) : []
      fields.forEach(([field, [message]]) => setError(field as keyof Values, { message }))
      if (fields.length === 0) alertError(error, 'ذخیره‌ی فضا ممکن نشد.')
    }
  }

  return (
    <form
      noValidate
      onSubmit={(event) => void handleSubmit(save)(event)}
      className="flex flex-col gap-5"
    >
      <Card title="مشخصات">
        <div className="grid gap-3 sm:grid-cols-2">
          <TextField
            label="نام فضا"
            placeholder="بیلبورد ورودی اصلی"
            error={errors.name?.message}
            {...register('name')}
          />
          <SelectField
            label="نوع فضا"
            placeholder="انتخاب کنید…"
            options={kinds}
            error={errors.kind?.message}
            {...register('kind')}
          />
          <TextField
            label="محل قرارگیری (اختیاری)"
            placeholder="لابی، آسانسور شمالی، نمای غربی…"
            error={errors.location?.message}
            {...register('location')}
          />
          <TextField label="طبقه (اختیاری)" error={errors.floor?.message} {...register('floor')} />
          <TextField
            label="عرض به سانتی‌متر (اختیاری)"
            inputMode="numeric"
            error={errors.width_cm?.message}
            {...register('width_cm')}
          />
          <TextField
            label="ارتفاع به سانتی‌متر (اختیاری)"
            inputMode="numeric"
            error={errors.height_cm?.message}
            {...register('height_cm')}
          />
          <TextField
            label="کد فضا (اختیاری)"
            placeholder="A-12"
            error={errors.code?.message}
            {...register('code')}
          />
          <div className="sm:col-span-2">
            <TextAreaField
              label="توضیحات (اختیاری)"
              rows={4}
              placeholder="جنس، شرایط نصب، ساعت پررفت‌وآمد…"
              error={errors.description?.message}
              {...register('description')}
            />
          </div>
        </div>
        <div className="mt-4">
          <CheckField label="نور دارد" {...register('is_lit')} />
        </div>
      </Card>
      <Card
        title="ظرفیت و تعرفه"
        subtitle="ظرفیت یعنی چند تبلیغ همزمان جا می‌شود؛ مثلاً نمایشگری که سه تبلیغ می‌چرخاند، ۳ است."
      >
        <div className="grid gap-3 sm:grid-cols-3">
          <TextField
            label="ظرفیت همزمان"
            inputMode="numeric"
            error={errors.capacity?.message}
            {...register('capacity')}
          />
          <TextField
            label="تعرفه‌ی روزانه به ریال (اختیاری)"
            inputMode="numeric"
            error={errors.daily_rial?.message}
            {...register('daily_rial')}
          />
          <TextField
            label="تعرفه‌ی ماهانه به ریال (اختیاری)"
            inputMode="numeric"
            error={errors.monthly_rial?.message}
            {...register('monthly_rial')}
          />
        </div>
        <div className="mt-4 flex flex-col gap-2">
          <CheckField label="فعال است و قرارداد می‌پذیرد" {...register('is_active')} />
          {!space && (
            <CheckField
              label="بعد از ایجاد، فرم قرارداد (برند، تماس، مبلغ و تاریخ) باز شود"
              {...register('book')}
            />
          )}
        </div>
      </Card>
      <Card title="تصویر و فایل" subtitle="اولین تصویر، کاور کارت می‌شود">
        <div className="flex flex-col gap-4">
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
        {space ? 'ذخیره‌ی تغییرات' : 'ایجاد فضا'}
      </button>
    </form>
  )
}
