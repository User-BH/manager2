import { useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Loader2, Save } from 'lucide-react'
import { z } from 'zod'
import { Card, PageHeader } from '@/shared/ui/Card'
import {
  CheckField,
  DigitsField,
  RialField,
  SelectField,
  TextAreaField,
  TextField,
} from '@/shared/ui/Field'
import { ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { api, ApiError } from '@/shared/lib/api'
import { formatMoney, formatNumber } from '@/shared/lib/format'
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

const between = (value: string, min: number, max: number) =>
  /^\d+$/.test(value) && Number(value) >= min && Number(value) <= max

const schema = z
  .object({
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
    unit_places: z.string(),
    price_rial: rial,
    period_days: z.string(),
    unit_limit: z.string(),
    name: z.string().trim().min(2, 'نام فضا را بنویسید').max(120),
    location: z.string().max(150),
    description: z.string().max(3000),
    daily_rial: rial,
    monthly_rial: rial,
    is_active: z.boolean(),
    book: z.boolean(),
  })
  .superRefine((values, context) => {
    const fail = (path: string, message: string) =>
      context.addIssue({ code: 'custom', path: [path], message })
    if (!between(values.unit_places, 0, Number(values.capacity) || 0))
      return fail('unit_places', 'عددی از صفر تا تعداد کل جاها بنویسید')
    if (Number(values.unit_places) === 0) return
    if (values.price_rial === '') fail('price_rial', 'قیمت هر جا را بنویسید')
    if (!between(values.period_days, 1, 730)) fail('period_days', 'عددی از ۱ تا ۷۳۰ بنویسید')
    if (!between(values.unit_limit, 1, 50)) fail('unit_limit', 'عددی از ۱ تا ۵۰ بنویسید')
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
        <PageHeader title={title} back="/ad-spaces/manage" />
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
    control,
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
      unit_places: String(space?.unitPlaces ?? 1),
      price_rial: space?.priceRial ? String(space.priceRial) : '',
      period_days: String(space?.periodDays ?? 30),
      unit_limit: String(space?.unitLimit ?? 1),
      daily_rial: space?.dailyRial ? String(space.dailyRial) : '',
      monthly_rial: space?.monthlyRial ? String(space.monthlyRial) : '',
      is_active: space?.isActive ?? true,
      book: false,
    },
  })

  const [capacity, unitPlaces, price] = useWatch({
    control,
    name: ['capacity', 'unit_places', 'price_rial'],
  })
  const total = Number(capacity) || 0
  const forUnits = Math.min(Number(unitPlaces) || 0, total)
  const outside = total - forUnits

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
            unit_places: Number(values.unit_places),
            price_rial: number(values.price_rial),
            period_days: number(values.period_days),
            unit_limit: Number(values.unit_limit) || 1,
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
      void navigate(
        !space && book && values.is_active && outside > 0
          ? `/ad-spaces/${id}?book=1`
          : '/ad-spaces/manage',
      )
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
          <DigitsField
            label="عرض به سانتی‌متر (اختیاری)"
            error={errors.width_cm?.message}
            {...register('width_cm')}
          />
          <DigitsField
            label="ارتفاع به سانتی‌متر (اختیاری)"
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
        title="تعداد جا"
        subtitle="یعنی چند تبلیغ همزمان در این فضا جا می‌شود و چند تای آن را واحدهای خود مجتمع می‌توانند بخرند."
      >
        <div className="grid gap-3 sm:grid-cols-3">
          <DigitsField
            label="تعداد کل جاها"
            error={errors.capacity?.message}
            {...register('capacity')}
          />
          <DigitsField
            label="چند جا برای واحدهای مجتمع"
            error={errors.unit_places?.message}
            {...register('unit_places')}
          />
          <div
            aria-live="polite"
            className="flex flex-col justify-center gap-0.5 rounded-xl px-4 py-2.5 text-small"
            style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
          >
            <span>برای شرکت‌ها و افراد بیرون</span>
            <strong className="text-body" style={{ color: 'var(--text-primary)' }}>
              {formatNumber(outside)} جا
            </strong>
          </div>
        </div>
        <p className="mt-3 text-small leading-6" style={{ color: 'var(--text-secondary)' }}>
          {forUnits > 0
            ? `کارت این فضا برای همه‌ی واحدها فرستاده می‌شود و ${formatNumber(forUnits)} جا را می‌بینند.`
            : 'همه‌ی جاها برای بیرون است؛ کارت این فضا برای واحدها فرستاده نمی‌شود.'}
        </p>
      </Card>
      {forUnits > 0 && (
        <Card
          title="فروش به واحدها"
          subtitle="واحد جا را انتخاب می‌کند، ده دقیقه برایش نگه داشته می‌شود و از درگاه یا با رسید می‌پردازد."
        >
          <div className="grid gap-3 sm:grid-cols-3">
            <RialField
              label="قیمت هر جا به ریال"
              error={errors.price_rial?.message}
              {...register('price_rial')}
            />
            <DigitsField
              label="برای چند روز"
              error={errors.period_days?.message}
              {...register('period_days')}
            />
            <DigitsField
              label="هر واحد حداکثر چند جا"
              error={errors.unit_limit?.message}
              {...register('unit_limit')}
            />
          </div>
          <p className="mt-3 text-small leading-6" style={{ color: 'var(--text-secondary)' }}>
            سقف برای شماره‌ی واحد است و بین مالک و مستاجر مشترک: اگر ۱ باشد و یکی از آن‌ها بخرد،
            دیگری نمی‌تواند.
            {Number(price) > 0 &&
              ` درآمد این فضا اگر همه‌ی جاهای واحدها پر شود: ${formatMoney(Number(price) * forUnits)} ریال.`}
          </p>
        </Card>
      )}
      {outside > 0 && (
        <Card
          title="تعرفه برای بیرون از مجتمع"
          subtitle="هنگام نوشتن قرارداد، مبلغ از همین‌جا پیشنهاد می‌شود."
        >
          <div className="grid gap-3 sm:grid-cols-2">
            <RialField
              label="روزانه به ریال (اختیاری)"
              error={errors.daily_rial?.message}
              {...register('daily_rial')}
            />
            <RialField
              label="ماهانه به ریال (اختیاری)"
              error={errors.monthly_rial?.message}
              {...register('monthly_rial')}
            />
          </div>
          {!space && (
            <div className="mt-4">
              <CheckField
                label="بعد از ایجاد، فرم قرارداد (برند، تماس، مبلغ و تاریخ) باز شود"
                {...register('book')}
              />
            </div>
          )}
        </Card>
      )}
      <Card>
        <CheckField
          label="فعال است: واحدها می‌بینند و قرارداد می‌پذیرد"
          {...register('is_active')}
        />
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
