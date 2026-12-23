import { useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Loader2, Save } from 'lucide-react'
import { z } from 'zod'
import { Card, PageHeader } from '@/shared/ui/Card'
import { CheckField, TextAreaField, TextField } from '@/shared/ui/Field'
import { ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { api, ApiError } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'
import { FeatureGate, StagedFiles, useFileSender } from '../communityParts'
import type { AdSpace } from './adParts'

const schema = z.object({
  name: z.string().trim().min(2, 'نام فضا را بنویسید').max(120),
  location: z.string().max(150),
  description: z.string().max(3000),
  monthly_rial: z
    .string()
    .regex(/^\d*$/, 'عددِ صحیح بنویسید')
    .refine((value) => value === '' || Number(value) >= 10_000, 'دستِ کم ۱۰٬۰۰۰ ریال'),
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

  return (
    <FeatureGate feature="ad_spaces" label="فضاهای تبلیغاتی">
      <div className="flex flex-col gap-5">
        <PageHeader title={title} back={id ? `/ad-spaces/${id}` : '/ad-spaces'} />
        {isLoading && <CardListSkeleton items={3} />}
        {error && <ErrorState error={error} onRetry={() => void refetch()} />}
        {(!id || data) && <SpaceForm key={id ?? 'new'} space={data?.space ?? null} />}
      </div>
    </FeatureGate>
  )
}

function SpaceForm({ space }: { space: AdSpace | null }) {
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
            monthly_rial: values.monthly_rial === '' ? null : Number(values.monthly_rial),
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
          <TextField
            label="محل قرارگیری (اختیاری)"
            placeholder="لابی، آسانسور شمالی، نمای غربی…"
            error={errors.location?.message}
            {...register('location')}
          />
          <TextField
            label="تعرفه‌ی ماهانه به ریال (اختیاری)"
            inputMode="numeric"
            error={errors.monthly_rial?.message}
            {...register('monthly_rial')}
          />
          <div className="sm:col-span-2">
            <TextAreaField
              label="توضیحات (اختیاری)"
              rows={4}
              placeholder="ابعاد، نور، شرایط نصب…"
              error={errors.description?.message}
              {...register('description')}
            />
          </div>
        </div>
        <div className="mt-4 flex flex-col gap-2">
          <CheckField label="فعال است و رزرو می‌پذیرد" {...register('is_active')} />
          {!space && (
            <CheckField
              label="پس از ایجاد، فرم رزرو (برند، تماس، مبلغ و تاریخ) باز شود"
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
