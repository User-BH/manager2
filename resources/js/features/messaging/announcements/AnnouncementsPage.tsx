import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { motion } from 'framer-motion'
import {
  Plus,
  Pin,
  PinOff,
  Pencil,
  Trash2,
  Megaphone,
  Loader2,
  Save,
  AlertCircle,
  CheckCheck,
} from 'lucide-react'
import { z } from 'zod'
import { Card, PageHeader } from '@/shared/ui/Card'
import { Modal } from '@/shared/ui/Modal'
import { CheckField, SelectField, TextField } from '@/shared/ui/Field'
import { AudienceFields, FilePicker, type Audience } from '@/shared/ui/DocumentUi'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { Pager } from '@/shared/ui/Pager'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { useNotifications } from '@/shared/stores/notificationStore'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, confirmAction, toastSuccess } from '@/shared/lib/alert'
import { formatNumber } from '@/shared/lib/format'

const announcementSchema = z.object({
  title: z.string().min(1, 'عنوان را وارد کنید').max(150, 'عنوان طولانی است'),
  body: z.string().min(1, 'متن اطلاعیه را وارد کنید').max(5000, 'متن بیش از حد طولانی است'),
  audience: z.string().min(1, 'مخاطب را انتخاب کنید'),
  is_pinned: z.boolean().optional(),
  is_active: z.boolean().optional(),
  expires_on: z.string().optional(),
  unit_ids: z.string().optional(),
  user_ids: z.string().optional(),
})

type AnnouncementFormValues = z.infer<typeof announcementSchema>

interface Announcement {
  id: number
  title: string
  body: string
  audience: string
  audienceLabel: string
  isPinned: boolean
  isActive: boolean
  isRead: boolean
  publishedAt: string | null
  expiresOn: string | null
  expiresOnLabel: string | null
  isExpired: boolean
  editedAt: string | null
  attachmentName: string | null
  attachmentUrl: string | null
  /** نامِ گیرنده‌ها؛ برای «همه» همان عنوانِ مخاطب */
  recipients: string
  unitIds: number[]
  userIds: number[]
}

interface AnnouncementsResponse {
  data: Announcement[]
  meta: { currentPage: number; lastPage: number; total: number }
  unreadCount: number
  canManage: boolean
  audienceOptions: { value: string; label: string }[]
}

/** کارتِ «اطلاعیه‌ها» (۱۶/۱۰): برای همه، فقط دیدن — تاریخ، ساعت و گیرنده‌ها */
export const AnnouncementsPage = () => <Announcements manage={false} />
/** کارتِ «ایجادِ اطلاعیه»: مدیرِ اصلی یا کسی که این مجوز را دارد */
export const ManageAnnouncementsPage = () => <Announcements manage />

function Announcements({ manage }: { manage: boolean }) {
  const [creating, setCreating] = useState(false)
  const [editing, setEditing] = useState<Announcement | null>(null)
  const [params] = useSearchParams()
  const focusId = Number(params.get('focus')) || null

  useDocumentTitle(manage ? 'ایجاد اطلاعیه' : 'اطلاعیه‌ها')

  const queryClient = useQueryClient()
  /*
   * 🔴 صفحه‌بندی (مرحلهٔ ۵ · فاز ۶): سرور پانزده‌تا پانزده‌تا می‌دهد و پیش از
   * این فقط صفحه‌ی اول خواسته می‌شد؛ اطلاعیه‌ی شانزدهم به بعد دیده نمی‌شد.
   *
   * ⚠️ نوشتنِ خوش‌بینانه (خوانده/حذف) روی کلیدِ **همین صفحه** است؛ ابطال‌ها
   * پیشوندِ `announcements` را می‌زنند و همه‌ی صفحه‌ها را می‌گیرند.
   */
  const [page, setPage] = useState(1)

  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.announcements.list(page),
    queryFn: ({ signal }) => api<AnnouncementsResponse>(`/announcements?page=${page}`, { signal }),
    placeholderData: keepPreviousData,
  })
  const { markAnnouncementRead, markAllRead, refresh } = useNotifications()

  /*
   * ورود از دراپ‌داون اعلان‌ها با ?focus=ID: همان اطلاعیه در دید قرار
   * می‌گیرد و خوانده علامت می‌خورد. بدون این، کاربر روی اعلان کلیک می‌کرد
   * و در فهرست بلند نمی‌فهمید کدام یکی بود.
   */
  useEffect(() => {
    if (!focusId || !data) return

    const element = document.getElementById(`announcement-${focusId}`)
    element?.scrollIntoView({ behavior: 'smooth', block: 'center' })

    const target = data.data.find((item) => item.id === focusId)
    if (target && !target.isRead) void markAnnouncementRead(focusId).then(() => refetch())
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [focusId, data])

  async function handleReadOne(announcement: Announcement) {
    if (announcement.isRead) return

    // خوش‌بینانه: فوری «خوانده» علامت بخورد و از شمارنده کم شود
    queryClient.setQueryData<AnnouncementsResponse>(
      queryKeys.announcements.list(page),
      (current) =>
        current
          ? {
              ...current,
              data: current.data.map((a) =>
                a.id === announcement.id ? { ...a, isRead: true } : a,
              ),
              unreadCount: Math.max(0, current.unreadCount - 1),
            }
          : current,
    )

    try {
      await markAnnouncementRead(announcement.id)
    } catch {
      void refetch()
    }
  }

  async function handleReadAll() {
    await markAllRead()
    void refetch()
    toastSuccess('همه‌ی اطلاعیه‌ها خوانده شد.')
  }

  // سنجاق‌کردن/برداشتن سنجاق بدون باز کردن فرم: همان endpoint ویرایش با
  // مقادیر فعلی و فقط is_pinned برعکس‌شده.
  async function handleTogglePin(announcement: Announcement) {
    try {
      await api(`/announcements/${announcement.id}`, {
        method: 'PUT',
        body: {
          title: announcement.title,
          body: announcement.body,
          audience: announcement.audience,
          is_pinned: !announcement.isPinned,
          is_active: announcement.isActive,
          expires_on: announcement.expiresOn,
          unit_ids: announcement.unitIds,
          user_ids: announcement.userIds,
        },
      })
      toastSuccess(announcement.isPinned ? 'سنجاق برداشته شد.' : 'اطلاعیه سنجاق شد.')
      void refetch()
    } catch (err) {
      alertError(err, 'تغییر وضعیت سنجاق ممکن نشد.')
    }
  }

  async function handleDelete(announcement: Announcement) {
    const ok = await confirmAction({
      title: `اطلاعیه «${announcement.title}» حذف شود؟`,
      text: 'این اطلاعیه از فهرست همه‌ی ساکنین برداشته می‌شود.',
      confirmLabel: 'حذف کن',
      danger: true,
    })
    if (!ok) return

    // خوش‌بینانه: فوری از فهرست برداشته می‌شود؛ با شکست، از سرور بازمی‌گردد.
    queryClient.setQueryData<AnnouncementsResponse>(
      queryKeys.announcements.list(page),
      (current) =>
        current
          ? {
              ...current,
              data: current.data.filter((a) => a.id !== announcement.id),
              unreadCount: announcement.isRead
                ? current.unreadCount
                : Math.max(0, current.unreadCount - 1),
            }
          : current,
    )

    try {
      await api(`/announcements/${announcement.id}`, { method: 'DELETE' })
      toastSuccess('اطلاعیه حذف شد.')
      // حذف اطلاعیه‌ی نخوانده باید شمارنده‌ی زنگوله را هم کم کند
      void refresh()
    } catch (err) {
      void refetch()
      alertError(err, 'حذف اطلاعیه ممکن نشد.')
    }
  }

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title={manage ? 'ایجاد اطلاعیه' : 'اطلاعیه‌ها'}
        back="/announcements"
        text={
          data
            ? `${formatNumber(data.meta.total)} اطلاعیه` +
              (data.unreadCount > 0 ? ` · ${formatNumber(data.unreadCount)} خوانده‌نشده` : '')
            : 'در حال بارگذاری…'
        }
      >
        {data && data.unreadCount > 0 && (
          <button
            onClick={handleReadAll}
            className="flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-[13px] font-semibold"
            style={{ borderColor: 'var(--border-default)', color: 'var(--color-brand-600)' }}
          >
            <CheckCheck size={15} />
            خواندن همه
          </button>
        )}

        {manage && data?.canManage && (
          <button
            onClick={() => setCreating(true)}
            className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-[13px] font-bold text-white transition-transform hover:scale-[1.03]"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            <Plus size={16} />
            اطلاعیه جدید
          </button>
        )}
      </PageHeader>

      {isLoading && <CardListSkeleton items={4} />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {data && !isLoading && (
        <>
          {data.data.length === 0 ? (
            <Card>
              <EmptyState
                message="اطلاعیه‌ای منتشر نشده است."
                hint={
                  manage && data.canManage
                    ? 'با دکمه‌ی «اطلاعیه جدید» اولین اطلاعیه را بنویسید.'
                    : undefined
                }
              />
            </Card>
          ) : (
            <div className="flex flex-col gap-3">
              {data.data.map((announcement, index) => (
                <motion.article
                  key={announcement.id}
                  id={`announcement-${announcement.id}`}
                  initial={{ opacity: 0, y: 10 }}
                  animate={{ opacity: 1, y: 0 }}
                  transition={{ duration: 0.3, delay: Math.min(index * 0.04, 0.3) }}
                  onClick={() => void handleReadOne(announcement)}
                  /*
                   * 🔴 «خوانده‌شدن» فقط با ماوس ممکن بود (تکمیلِ فاز ۵ — بند ۳۳).
                   *
                   * کارت `onClick` داشت ولی نه `tabIndex` و نه کلید؛ کاربرِ کیبورد
                   * هرگز نمی‌توانست اطلاعیه‌ای را خوانده علامت بزند و شمارنده‌اش
                   * برای او هیچ‌وقت صفر نمی‌شد.
                   *
                   * ⚠️ فقط کارتِ **نخوانده** در مسیرِ Tab می‌آید: کارتِ خوانده‌شده
                   * کاری برای انجام ندارد و توقفِ Tab رویش فقط شلوغی است.
                   */
                  tabIndex={announcement.isRead ? undefined : 0}
                  aria-label={
                    announcement.isRead ? undefined : `اطلاعیهٔ نخوانده: ${announcement.title}`
                  }
                  onKeyDown={(event) => {
                    // ⚠️ کلیدِ دکمه‌های داخلِ کارت نباید کارت را هم فعال کند
                    if (event.target !== event.currentTarget) return
                    if (event.key !== 'Enter' && event.key !== ' ') return

                    event.preventDefault()
                    void handleReadOne(announcement)
                  }}
                  className="rounded-2xl border p-5 outline-none focus-visible:ring-2 focus-visible:ring-(--color-brand-500)"
                  style={{
                    // مرز پررنگ‌تر برای نخوانده‌ها؛ سنجاق‌شده‌ها هم مرز خودشان را دارند
                    borderColor: !announcement.isRead
                      ? 'var(--color-accent-500)'
                      : announcement.isPinned
                        ? 'var(--color-brand-300)'
                        : 'var(--border-subtle)',
                    backgroundColor: 'var(--surface-base)',
                    cursor: announcement.isRead ? undefined : 'pointer',
                  }}
                >
                  <div className="flex items-start justify-between gap-3">
                    <div className="flex items-start gap-2.5">
                      <span
                        className="relative flex h-9 w-9 shrink-0 items-center justify-center rounded-xl"
                        style={{
                          backgroundColor:
                            'color-mix(in srgb, var(--color-brand-500) 13%, transparent)',
                          color: 'var(--color-brand-600)',
                        }}
                      >
                        <Megaphone size={17} />
                        {!announcement.isRead && (
                          <span
                            className="absolute -left-0.5 -top-0.5 h-2.5 w-2.5 rounded-full ring-2"
                            style={{
                              backgroundColor: 'var(--color-accent-500)',
                              ['--tw-ring-color' as string]: 'var(--surface-base)',
                            }}
                          />
                        )}
                      </span>

                      <div>
                        <h2
                          className="flex items-center gap-2 text-[15px]"
                          style={{
                            color: 'var(--text-primary)',
                            fontWeight: announcement.isRead ? 700 : 800,
                          }}
                        >
                          {announcement.title}
                          {!announcement.isRead && (
                            <span
                              className="rounded-full px-2 py-0.5 text-[10px] font-bold"
                              style={{
                                backgroundColor:
                                  'color-mix(in srgb, var(--color-accent-500) 16%, transparent)',
                                color: 'var(--color-accent-600)',
                              }}
                            >
                              جدید
                            </span>
                          )}
                          {announcement.isPinned && (
                            <span
                              className="flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-medium"
                              style={{
                                backgroundColor:
                                  'color-mix(in srgb, var(--color-accent-500) 16%, transparent)',
                                color: 'var(--color-accent-600)',
                              }}
                            >
                              <Pin size={10} />
                              سنجاق‌شده
                            </span>
                          )}
                        </h2>

                        <p className="mt-0.5 text-[11px]" style={{ color: 'var(--text-tertiary)' }}>
                          {announcement.publishedAt} · گیرنده: {announcement.recipients}
                          {!announcement.isActive && ' · غیرفعال'}
                          {announcement.expiresOnLabel &&
                            ` · ${announcement.isExpired ? 'منقضی شد' : 'تا'} ${announcement.expiresOnLabel}`}
                          {announcement.editedAt && ` · اصلاح‌شده در ${announcement.editedAt}`}
                        </p>
                        {announcement.attachmentUrl && (
                          <a
                            href={announcement.attachmentUrl}
                            target="_blank"
                            rel="noopener"
                            onClick={(event) => event.stopPropagation()}
                            className="mt-0.5 block text-tiny font-semibold"
                            style={{ color: 'var(--color-brand-600)' }}
                          >
                            پیوست: {announcement.attachmentName}
                          </a>
                        )}
                      </div>
                    </div>

                    {manage && data.canManage && (
                      <div className="flex shrink-0 items-center gap-0.5">
                        {/* سنجاق/برداشتن سنجاق سریع، بدون باز کردن فرم */}
                        <button
                          onClick={(event) => {
                            event.stopPropagation()
                            void handleTogglePin(announcement)
                          }}
                          aria-label={announcement.isPinned ? 'برداشتن سنجاق' : 'سنجاق کردن'}
                          title={announcement.isPinned ? 'برداشتن سنجاق' : 'سنجاق کردن'}
                          className="flex h-8 w-8 items-center justify-center rounded-lg transition-colors hover:bg-(--surface-sunken)"
                          style={{
                            color: announcement.isPinned
                              ? 'var(--color-accent-600)'
                              : 'var(--text-tertiary)',
                          }}
                        >
                          {announcement.isPinned ? <PinOff size={15} /> : <Pin size={15} />}
                        </button>

                        <button
                          onClick={(event) => {
                            event.stopPropagation()
                            setEditing(announcement)
                          }}
                          aria-label={`ویرایش ${announcement.title}`}
                          title="ویرایش"
                          className="flex h-8 w-8 items-center justify-center rounded-lg transition-colors hover:bg-(--surface-sunken)"
                          style={{ color: 'var(--text-secondary)' }}
                        >
                          <Pencil size={15} />
                        </button>

                        <button
                          onClick={(event) => {
                            // وگرنه کلیک به کارت هم می‌رسد و اطلاعیه بی‌دلیل خوانده می‌شود
                            event.stopPropagation()
                            void handleDelete(announcement)
                          }}
                          aria-label={`حذف ${announcement.title}`}
                          title="حذف"
                          className="flex h-8 w-8 items-center justify-center rounded-lg transition-colors hover:bg-(--surface-sunken)"
                          style={{ color: 'var(--color-danger)' }}
                        >
                          <Trash2 size={15} />
                        </button>
                      </div>
                    )}
                  </div>

                  <p
                    className="mt-3 whitespace-pre-line text-[13.5px] leading-7"
                    style={{ color: 'var(--text-secondary)' }}
                  >
                    {announcement.body}
                  </p>
                </motion.article>
              ))}
            </div>
          )}

          <Pager meta={data.meta} onChange={setPage} noun="اطلاعیه" />
        </>
      )}

      <Modal
        open={creating || editing !== null}
        title={editing ? 'ویرایش اطلاعیه' : 'اطلاعیه جدید'}
        onClose={() => {
          setCreating(false)
          setEditing(null)
        }}
      >
        {data && (
          <AnnouncementForm
            announcement={editing}
            audienceOptions={data.audienceOptions}
            onSaved={() => {
              setCreating(false)
              setEditing(null)
              void refetch()
            }}
            onCancel={() => {
              setCreating(false)
              setEditing(null)
            }}
          />
        )}
      </Modal>
    </div>
  )
}

function AnnouncementForm({
  announcement,
  audienceOptions,
  onSaved,
  onCancel,
}: {
  /** اگر باشد، فرم در حالت ویرایش است و PUT می‌زند نه POST. */
  announcement: Announcement | null
  audienceOptions: { value: string; label: string }[]
  onSaved: () => void
  onCancel: () => void
}) {
  const [formError, setFormError] = useState<string | null>(null)
  const isEditing = announcement !== null
  const [audienceIds, setAudienceIds] = useState<Audience>({
    units: announcement?.unitIds ?? [],
    people: announcement?.userIds ?? [],
  })
  const [file, setFile] = useState<File | null>(null)

  const {
    register,
    control,
    setValue,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<AnnouncementFormValues>({
    resolver: zodResolver(announcementSchema),
    defaultValues: announcement
      ? {
          title: announcement.title,
          body: announcement.body,
          audience: announcement.audience,
          is_pinned: announcement.isPinned,
          is_active: announcement.isActive,
          expires_on: announcement.expiresOn ?? '',
        }
      : {
          title: '',
          body: '',
          audience: audienceOptions[0]?.value ?? 'all',
          is_pinned: false,
          is_active: true,
          expires_on: '',
        },
  })
  const audience = useWatch({ control, name: 'audience' })
  const expiresOn = useWatch({ control, name: 'expires_on' })

  async function onSubmit(values: AnnouncementFormValues) {
    setFormError(null)
    const payload = {
      ...values,
      expires_on: values.expires_on || null,
      unit_ids: values.audience === 'units' ? audienceIds.units : [],
      user_ids: values.audience === 'people' ? audienceIds.people : [],
    }

    try {
      const saved = await api<{ announcement: { id: number } }>(
        isEditing ? `/announcements/${announcement.id}` : '/announcements',
        { method: isEditing ? 'PUT' : 'POST', body: payload },
      )
      if (file) {
        const form = new FormData()
        form.append('attachment', file)
        await api(`/announcements/${saved.announcement.id}/attachment`, {
          method: 'POST',
          body: form,
        })
      }
      onSaved()
    } catch (err) {
      if (err instanceof ApiError) {
        let handled = false
        for (const [field, messages] of Object.entries(err.errors)) {
          setError(field as keyof AnnouncementFormValues, { message: messages[0] })
          handled = true
        }
        if (!handled) setFormError(err.message)
      } else {
        setFormError('ارتباط با سرور برقرار نشد.')
      }
    }
  }

  return (
    <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-4">
      {formError && (
        <div
          className="flex items-center gap-2 rounded-xl px-3.5 py-2.5 text-xs"
          style={{
            backgroundColor: 'color-mix(in srgb, var(--color-danger) 12%, transparent)',
            color: 'var(--color-danger)',
          }}
        >
          <AlertCircle size={15} className="shrink-0" />
          {formError}
        </div>
      )}

      <TextField label="عنوان" error={errors.title?.message} {...register('title')} />

      <div className="flex flex-col gap-1.5">
        <label
          htmlFor="announcement-body"
          className="text-[13px] font-medium"
          style={{ color: 'var(--text-secondary)' }}
        >
          متن اطلاعیه
        </label>
        <textarea
          id="announcement-body"
          rows={6}
          className="field w-full resize-none rounded-xl px-3 py-2.5 text-[13.5px]"
          aria-invalid={Boolean(errors.body) || undefined}
          {...register('body')}
        />
        {errors.body && (
          <p className="text-xs" style={{ color: 'var(--color-danger)' }}>
            {errors.body.message}
          </p>
        )}
      </div>

      <SelectField
        label="مخاطب"
        options={audienceOptions}
        error={errors.audience?.message}
        {...register('audience')}
      />

      <AudienceFields
        scope={audience}
        value={audienceIds}
        onChange={setAudienceIds}
        error={errors.unit_ids?.message ?? errors.user_ids?.message}
      />

      <JalaliDatePicker
        label="تاریخِ انقضا (اختیاری)"
        value={expiresOn ?? ''}
        onChange={(iso) => setValue('expires_on', iso)}
        error={errors.expires_on?.message}
      />
      <FilePicker
        file={file}
        onChange={setFile}
        label={announcement?.attachmentName ? 'جایگزینیِ پیوست' : 'افزودنِ پیوست (اختیاری)'}
      />

      <CheckField label="سنجاق شود (بالای فهرست بماند)" {...register('is_pinned')} />

      {/* ستون is_active از قبل در دیتابیس و اعتبارسنجی سرور بود ولی هیچ
          کنترلی برای تغییرش وجود نداشت؛ یعنی غیرفعال‌کردن اطلاعیه عملاً
          در دسترس مدیر نبود. */}
      <CheckField label="فعال باشد (برای ساکنین دیده شود)" {...register('is_active')} />

      <div className="mt-2 flex items-center gap-2">
        <button
          type="submit"
          disabled={isSubmitting}
          className="flex flex-1 items-center justify-center gap-2 rounded-xl py-3 text-sm font-bold text-white disabled:opacity-70"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />}
          {isEditing ? 'ذخیره تغییرات' : 'انتشار اطلاعیه'}
        </button>
        <button
          type="button"
          onClick={onCancel}
          className="rounded-xl border px-5 py-3 text-sm font-semibold"
          style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
        >
          انصراف
        </button>
      </div>
    </form>
  )
}
