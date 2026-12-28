import { useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Loader2, Save, Trash2 } from 'lucide-react'
import { z } from 'zod'
import { Card, PageHeader } from '@/shared/ui/Card'
import { AudienceFields, type Audience } from '@/shared/ui/DocumentUi'
import { DocumentPicker } from '@/shared/ui/DocumentPicker'
import { CheckField, SelectField, TextAreaField, TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { ErrorState } from '@/shared/ui/PageState'
import { FormSkeleton } from '@/shared/ui/Skeleton'
import { UploadProgress } from '@/shared/ui/UploadProgress'
import { useDocumentTitle } from '@/shared/hooks'
import { isUploadCancelled, useUpload } from '@/shared/hooks/useUpload'
import { alertError, confirmAction, toastSuccess } from '@/shared/lib/alert'
import { api, ApiError } from '@/shared/lib/api'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import type { Announcement, AnnouncementsResponse } from './types'

const MAX_FILES = 3

const schema = z.object({
  title: z.string().trim().min(1, 'عنوان را وارد کنید').max(150, 'عنوان طولانی است'),
  body: z.string().trim().min(1, 'متن اطلاعیه را وارد کنید').max(5000, 'متن بیش از حد طولانی است'),
  audience: z.string().min(1, 'مخاطب را انتخاب کنید'),
  is_pinned: z.boolean(),
  is_active: z.boolean(),
  expires_on: z.string(),
  unit_ids: z.string().optional(),
  user_ids: z.string().optional(),
})

type Values = z.infer<typeof schema>

type Options = AnnouncementsResponse['audienceOptions']

/** «ایجاد» و «ویرایش» ِ اطلاعیه، در صفحه‌ی خودش («جزئیات ۴»، بندِ ۱۲) */
export function AnnouncementFormPage() {
  const { id } = useParams()
  const title = id ? 'ویرایش اطلاعیه' : 'ایجاد اطلاعیه'
  useDocumentTitle(title)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.announcements.form(id ?? 'new'),
    queryFn: ({ signal }) =>
      api<{ announcement?: Announcement; audienceOptions: Options }>(
        id ? `/announcements/${encodeURIComponent(id)}` : '/audience',
        { signal },
      ),
    // فرمِ باز با داده‌ی تازه‌ی پس‌زمینه عوض نشود
    refetchOnWindowFocus: false,
    gcTime: 0,
  })

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title={title} back="/announcements/manage" />
      {isLoading && <FormSkeleton fields={4} />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data && (
        <AnnouncementForm
          key={id ?? 'new'}
          announcement={id ? (data.announcement ?? null) : null}
          audienceOptions={data.audienceOptions}
        />
      )}
    </div>
  )
}

function AnnouncementForm({
  announcement,
  audienceOptions,
}: {
  announcement: Announcement | null
  audienceOptions: Options
}) {
  const navigate = useNavigate()
  const client = useQueryClient()
  const upload = useUpload()
  // متن ثبت شد ولی فایل نرسید: تلاشِ بعدی همان اطلاعیه را ادامه می‌دهد، نه یکی دیگر می‌سازد
  const [savedId, setSavedId] = useState(announcement?.id ?? null)
  const [kept, setKept] = useState(announcement?.files ?? [])
  const [files, setFiles] = useState<File[]>([])
  const [fileError, setFileError] = useState<string | null>(null)
  const [audienceIds, setAudienceIds] = useState<Audience>({
    units: announcement?.unitIds ?? [],
    people: announcement?.userIds ?? [],
  })
  const {
    register,
    control,
    setValue,
    handleSubmit,
    setError,
    clearErrors,
    formState: { errors, isSubmitting },
  } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      title: announcement?.title ?? '',
      body: announcement?.body ?? '',
      audience: announcement?.audience ?? audienceOptions[0]?.value ?? 'all',
      is_pinned: announcement?.isPinned ?? false,
      is_active: announcement?.isActive ?? true,
      expires_on: announcement?.expiresOn ?? '',
    },
  })
  const [audience, expiresOn] = useWatch({ control, name: ['audience', 'expires_on'] })

  async function save(values: Values) {
    setFileError(null)
    let id = savedId
    try {
      const saved = await api<{ announcement: { id: number } }>(
        id ? `/announcements/${id}` : '/announcements',
        {
          method: id ? 'PUT' : 'POST',
          body: {
            ...values,
            expires_on: values.expires_on || null,
            unit_ids: values.audience === 'units' ? audienceIds.units : [],
            user_ids: values.audience === 'people' ? audienceIds.people : [],
          },
        },
      )
      id = saved.announcement.id
      setSavedId(id)
    } catch (error) {
      const fields = error instanceof ApiError ? Object.entries(error.errors) : []
      fields.forEach(([field, [message]]) => setError(field as keyof Values, { message }))
      if (fields.length === 0) alertError(error, 'اطلاعیه ذخیره نشد.')
      return
    }

    void client.invalidateQueries({ queryKey: queryKeys.announcements.all() })
    void client.invalidateQueries({ queryKey: queryKeys.notifications.all() })
    if (files.length > 0) {
      const form = new FormData()
      files.forEach((file) => form.append('files[]', file))
      try {
        await upload.send((options) =>
          api(`/announcements/${id}/files`, { method: 'POST', body: form, ...options }),
        )
      } catch (error) {
        setFileError(
          isUploadCancelled(error)
            ? 'ارسال فایل لغو شد؛ متن اطلاعیه ثبت شده است.'
            : `متن اطلاعیه ثبت شد ولی فایل نرسید: ${error instanceof ApiError ? error.message : 'ارتباط برقرار نشد.'}`,
        )
        return
      }
    }
    toastSuccess(announcement ? 'اطلاعیه ذخیره شد.' : 'اطلاعیه منتشر شد و به گیرنده‌ها خبر رسید.')
    void navigate('/announcements/manage')
  }

  async function removeFile(file: Announcement['files'][number]) {
    const ok = await confirmAction({
      title: `«${file.name}» حذف شود؟`,
      confirmLabel: 'حذف کن',
      danger: true,
    })
    if (!ok) return
    try {
      await api(`/announcements/files/${file.id}`, { method: 'DELETE' })
      setKept((all) => all.filter((row) => row.id !== file.id))
      void client.invalidateQueries({ queryKey: queryKeys.announcements.all() })
    } catch (error) {
      alertError(error, 'حذف فایل ممکن نشد.')
    }
  }

  return (
    <form
      noValidate
      onSubmit={(event) => void handleSubmit(save)(event)}
      className="flex flex-col gap-5"
    >
      <Card title="متن اطلاعیه">
        <div className="flex flex-col gap-4">
          <TextField label="عنوان" error={errors.title?.message} {...register('title')} />
          <TextAreaField
            label="متن اطلاعیه"
            rows={7}
            error={errors.body?.message}
            {...register('body')}
          />
        </div>
      </Card>
      <Card
        title="گیرنده‌ها"
        subtitle="هر گیرنده همان لحظه در اعلان‌هایش خبردار می‌شود که اطلاعیه‌ی تازه دارد."
      >
        <div className="flex flex-col gap-4">
          <div className="sm:max-w-sm">
            <SelectField
              label="مخاطب"
              options={audienceOptions}
              error={errors.audience?.message}
              {...register('audience')}
            />
          </div>
          <AudienceFields
            scope={audience}
            value={audienceIds}
            onChange={(next) => {
              setAudienceIds(next)
              clearErrors(['unit_ids', 'user_ids'])
            }}
            error={errors.unit_ids?.message ?? errors.user_ids?.message}
          />
        </div>
      </Card>
      <Card
        title={`فایل‌ها (${formatNumber(kept.length + files.length)} از ${formatNumber(MAX_FILES)})`}
      >
        <div className="flex flex-col gap-3">
          {kept.length > 0 && (
            <ul aria-label="فایل‌های ثبت‌شده" className="grid gap-2 sm:grid-cols-2">
              {kept.map((file) => (
                <li
                  key={file.id}
                  className="flex min-w-0 items-center gap-2 rounded-xl border p-2.5 text-small"
                  style={{ borderColor: 'var(--border-default)' }}
                >
                  <a
                    href={file.url}
                    target="_blank"
                    rel="noopener"
                    className="min-w-0 flex-1 truncate font-semibold"
                    style={{ color: 'var(--color-brand-600)' }}
                  >
                    {file.name}
                  </a>
                  <button
                    type="button"
                    aria-label={`حذف ${file.name}`}
                    onClick={() => void removeFile(file)}
                    className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg"
                    style={{ color: 'var(--color-danger)' }}
                  >
                    <Trash2 size={15} />
                  </button>
                </li>
              ))}
            </ul>
          )}
          <DocumentPicker
            label="فایل‌های اطلاعیه"
            title="فایل را اینجا رها کنید یا برای انتخاب بزنید"
            files={files}
            taken={kept.length}
            max={MAX_FILES}
            onChange={(next) => {
              setFiles(next)
              setFileError(null)
            }}
            error={fileError}
          />
          <UploadProgress upload={upload} />
        </div>
      </Card>
      <Card title="نمایش">
        <div className="flex flex-col gap-4">
          <div className="sm:max-w-sm">
            <JalaliDatePicker
              label="تاریخ انقضا (اختیاری)"
              value={expiresOn}
              onChange={(iso) => setValue('expires_on', iso)}
              error={errors.expires_on?.message}
            />
          </div>
          <CheckField label="سنجاق شود (بالای فهرست بماند)" {...register('is_pinned')} />
          <CheckField label="فعال باشد (برای ساکنین دیده شود)" {...register('is_active')} />
        </div>
      </Card>
      <button
        type="submit"
        disabled={isSubmitting}
        className="flex items-center justify-center gap-2 rounded-xl py-3 text-body font-bold text-white disabled:opacity-60"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {isSubmitting ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />}
        {announcement ? 'ذخیره تغییرات' : 'انتشار اطلاعیه'}
      </button>
    </form>
  )
}
