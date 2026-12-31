import { useEffect, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { motion } from 'framer-motion'
import { CheckCheck, Megaphone, Paperclip, Pencil, Pin, PinOff, Plus, Trash2 } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { Pager } from '@/shared/ui/Pager'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { useInboxSync } from '@/shared/hooks/useInboxSync'
import { useNotifications } from '@/shared/stores/notificationStore'
import { api } from '@/shared/lib/api'
import { alertError, confirmAction, toastSuccess } from '@/shared/lib/alert'
import { formatNumber } from '@/shared/lib/format'
import type { Announcement, AnnouncementsResponse } from './types'

export { AnnouncementFormPage } from './AnnouncementFormPage'

/** کارتِ «اطلاعیه‌ها» (۱۶/۱۰): برای همه، فقط دیدن — تاریخ، ساعت و گیرنده‌ها */
export const AnnouncementsPage = () => <Announcements manage={false} />
/** کارتِ «ایجادِ اطلاعیه»: مدیرِ اصلی یا کسی که این مجوز را دارد */
export const ManageAnnouncementsPage = () => <Announcements manage />

function Announcements({ manage }: { manage: boolean }) {
  const navigate = useNavigate()
  const [params] = useSearchParams()
  // «p12» یعنی اطلاعیه‌ی تیم ساکنا
  const focus = /^p?\d+$/.exec(params.get('focus') ?? '')?.[0] ?? ''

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
  const queryKey = queryKeys.announcements.list(page, manage ? 'own' : focus)

  const { data, error, isLoading, refetch } = useQuery({
    queryKey,
    queryFn: ({ signal }) =>
      api<AnnouncementsResponse>(
        `/announcements?page=${page}${manage ? '&scope=own' : ''}${focus ? `&focus=${focus}` : ''}`,
        { signal },
      ),
    placeholderData: keepPreviousData,
  })
  const { markAnnouncementRead, markRead, refresh } = useNotifications()
  const sync = useInboxSync()

  /** اطلاعیه‌ی مجتمع و تیم ساکنا دو مسیرِ خواندن دارند */
  const read = (row: Announcement) =>
    row.fromTeam
      ? markRead({
          id: `p:${row.id}`,
          kind: 'platform',
          title: row.title,
          excerpt: '',
          isPinned: false,
          isRead: false,
          publishedAt: null,
        })
      : markAnnouncementRead(row.id)

  /*
   * ورود از دراپ‌داون اعلان‌ها با ?focus=ID: همان اطلاعیه در دید قرار
   * می‌گیرد و خوانده علامت می‌خورد. بدون این، کاربر روی اعلان کلیک می‌کرد
   * و در فهرست بلند نمی‌فهمید کدام یکی بود.
   */
  useEffect(() => {
    if (!focus || !data) return

    const element = document.getElementById(`announcement-${focus}`)
    element?.scrollIntoView({ behavior: 'smooth', block: 'center' })

    const target = data.data.find((item) => rowKey(item) === focus)
    if (target && !target.isRead) void read(target).then(sync)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [focus, data])

  async function handleReadOne(announcement: Announcement) {
    if (announcement.isRead) return

    // خوش‌بینانه: فوری «خوانده» علامت بخورد و از شمارنده کم شود
    queryClient.setQueryData<AnnouncementsResponse>(queryKey, (current) =>
      current
        ? {
            ...current,
            data: current.data.map((a) =>
              rowKey(a) === rowKey(announcement) ? { ...a, isRead: true } : a,
            ),
            unreadCount: Math.max(0, current.unreadCount - 1),
          }
        : current,
    )

    try {
      await read(announcement)
      sync()
    } catch {
      void refetch()
    }
  }

  /** فقط اطلاعیه‌ها؛ اعلان‌های دیگر در صفحه‌ی خودشان خوانده می‌شوند */
  async function handleReadAll() {
    try {
      await api('/notifications/read-all', { method: 'POST', body: { scope: 'announcements' } })
      toastSuccess('همه‌ی اطلاعیه‌ها خوانده شد.')
      sync()
    } catch (err) {
      alertError(err, 'خواندن همه ممکن نشد.')
    }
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
      text: 'این اطلاعیه برای همه‌ی اعضا حذف می‌شود.',
      confirmLabel: 'حذف کن',
      danger: true,
    })
    if (!ok) return

    // خوش‌بینانه: فوری از فهرست برداشته می‌شود؛ با شکست، از سرور بازمی‌گردد.
    queryClient.setQueryData<AnnouncementsResponse>(queryKey, (current) =>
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
              (!manage && data.unreadCount > 0
                ? ` · ${formatNumber(data.unreadCount)} خوانده‌نشده`
                : '')
            : 'در حال بارگذاری…'
        }
      >
        {!manage && data && data.unreadCount > 0 && (
          <button
            type="button"
            onClick={() => void handleReadAll()}
            className="flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-[13px] font-semibold"
            style={{ borderColor: 'var(--border-default)', color: 'var(--color-brand-600)' }}
          >
            <CheckCheck size={15} />
            خواندن همه
          </button>
        )}

        {manage && data?.canManage && (
          <Link
            to="/announcements/manage/new"
            className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-small font-bold text-white"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            <Plus size={16} />
            ایجاد
          </Link>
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
                    ? 'با دکمه‌ی «ایجاد» اولین اطلاعیه را بنویسید.'
                    : undefined
                }
              />
            </Card>
          ) : (
            <div className="flex flex-col gap-3">
              {data.data.map((announcement, index) => (
                <motion.article
                  key={rowKey(announcement)}
                  id={`announcement-${rowKey(announcement)}`}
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
                  <div className="flex flex-wrap items-start justify-between gap-3">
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
                          {announcement.fromTeam && `${announcement.audienceLabel} · `}
                          {announcement.publishedAt} · گیرنده: {announcement.recipients}
                          {!announcement.isActive && ' · غیرفعال'}
                          {announcement.expiresOnLabel &&
                            ` · ${announcement.isExpired ? 'منقضی شد' : 'تا'} ${announcement.expiresOnLabel}`}
                          {announcement.editedAt && ` · اصلاح‌شده در ${announcement.editedAt}`}
                        </p>
                        <FileLinks files={announcement.files} />
                      </div>
                    </div>

                    {manage && data.canManage && (
                      <div className="flex flex-wrap items-center gap-2">
                        <CardAction
                          label={announcement.isPinned ? 'برداشتن سنجاق' : 'سنجاق'}
                          name={announcement.title}
                          icon={announcement.isPinned ? PinOff : Pin}
                          onClick={() => void handleTogglePin(announcement)}
                        />
                        <CardAction
                          label="ویرایش"
                          name={announcement.title}
                          icon={Pencil}
                          onClick={() =>
                            void navigate(`/announcements/manage/${announcement.id}/edit`)
                          }
                        />
                        <CardAction
                          label="حذف"
                          name={announcement.title}
                          icon={Trash2}
                          danger
                          onClick={() => void handleDelete(announcement)}
                        />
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
    </div>
  )
}

/** شناسه‌ی اطلاعیه‌ی تیم ساکنا با اطلاعیه‌ی مجتمع یکی نمی‌شود */
const rowKey = (row: Announcement) => (row.fromTeam ? `p${row.id}` : String(row.id))

function FileLinks({ files }: { files: Announcement['files'] }) {
  if (files.length === 0) return null
  return (
    <span className="mt-1.5 flex flex-wrap gap-2">
      {files.map((file) => (
        <a
          key={file.id}
          href={file.url}
          target="_blank"
          rel="noopener"
          onClick={(event) => event.stopPropagation()}
          className="flex max-w-full items-center gap-1.5 rounded-lg border px-2.5 py-1 text-small font-semibold"
          style={{ borderColor: 'var(--border-default)', color: 'var(--color-brand-600)' }}
        >
          <Paperclip size={13} className="shrink-0" />
          <bdi className="truncate">{file.name}</bdi>
        </a>
      ))}
    </span>
  )
}

function CardAction({
  label,
  name,
  icon: Icon,
  danger = false,
  onClick,
}: {
  label: string
  /** عنوانِ اطلاعیه، برای صفحه‌خوان */
  name: string
  icon: typeof Pin
  danger?: boolean
  onClick: () => void
}) {
  return (
    <button
      type="button"
      aria-label={`${label} ${name}`}
      // به کلیکِ خودِ کارت نرسد و اطلاعیه بی‌دلیل خوانده نشود
      onClick={(event) => {
        event.stopPropagation()
        onClick()
      }}
      className="flex min-h-9 items-center gap-1.5 rounded-lg border px-3 py-1.5 text-small font-semibold"
      style={{
        borderColor: 'var(--border-default)',
        color: danger ? 'var(--color-danger)' : 'var(--text-primary)',
      }}
    >
      <Icon size={13} />
      {label}
    </button>
  )
}
