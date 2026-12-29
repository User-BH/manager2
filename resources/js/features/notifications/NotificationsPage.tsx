import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query'
import { Bell, CheckCheck, ChevronLeft, Megaphone, Trash2, type LucideIcon } from 'lucide-react'
import { api } from '@/shared/lib/api'
import { alertError, confirmAction, toastSuccess } from '@/shared/lib/alert'
import { useNotificationStore } from '@/shared/stores/notificationStore'
import { openTarget } from '@/shared/lib/accountContext'
import { useAuth } from '@/shared/stores/authStore'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { Card, PageHeader } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { Pager } from '@/shared/ui/Pager'
import { DateSelects, SearchInput } from '@/shared/ui/SearchInput'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { formatNumber, toPersianDigits } from '@/shared/lib/format'
import { todayInTehran } from '@/shared/lib/jalali'
import type { NotificationItem } from '@/shared/types'

interface HistoryResponse {
  items: NotificationItem[]
  total: number
  currentPage: number
  lastPage: number
  unreadCount: number
}

/**
 * همه‌ی اعلان‌های حساب (R27؛ «جزئیات ۴»، بندِ ۱۴): جستجو با متن و روز و ماه و سال، خواندنِ همه و پاک کردن. تنظیماتی ندارد؛ اعلان
 * همیشه خودکار می‌رسد.
 */
export function NotificationsPage() {
  useDocumentTitle('اعلان‌ها')
  const { user } = useAuth()
  const client = useQueryClient()
  const navigate = useNavigate()
  // همیشه یک سال انتخاب است؛ آغازش امسال («جزئیات ۵»، بندِ ۷)
  const [filter, setFilter] = useState(() => ({
    q: '',
    date: String(todayInTehran().jy),
    page: 1,
  }))
  const { q, date, page } = filter
  const path = `/notifications/history?page=${page}&q=${encodeURIComponent(q)}&date=${date}`
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.notifications.history(path),
    queryFn: ({ signal }) => api<HistoryResponse>(path, { signal }),
    placeholderData: keepPreviousData,
  })

  /** حذف فقط از فهرستِ همین حساب؛ قبض، دعوت یا اطلاعیه‌ی منبع می‌ماند (اولیه ۱۰.۵) */
  async function send(url: string, fallback: string): Promise<boolean> {
    try {
      await api(url, { method: 'POST' })
      void client.invalidateQueries({ queryKey: queryKeys.notifications.all() })
      void useNotificationStore.getState().refresh()
      return true
    } catch (err) {
      alertError(err, fallback)
      return false
    }
  }

  function hidePath(item: NotificationItem) {
    const id = item.id.slice(2)
    if (item.kind === 'announcement') return `/notifications/${id}/hide`
    return item.kind === 'platform'
      ? `/notifications/platform/${id}/hide`
      : `/notifications/personal/${id}/hide`
  }

  async function readAll() {
    if (await send('/notifications/read-all', 'خواندن همه ممکن نشد.')) {
      void client.invalidateQueries({ queryKey: queryKeys.announcements.all() })
      toastSuccess('همه‌ی اعلان‌ها خوانده شد.')
    }
  }

  async function clearAll() {
    const ok = await confirmAction({
      title: 'پاک کردن تاریخچه',
      text: 'فقط فهرست اعلان‌های شما پاک می‌شود؛ قبض‌ها، دعوت‌ها، پیام‌ها و اطلاعیه‌ها سر جایشان هستند.',
      confirmLabel: 'پاک کن',
    })
    if (!ok) return
    if (await send('/notifications/clear', 'پاک کردن ممکن نشد.')) {
      toastSuccess('تاریخچه‌ی اعلان‌ها پاک شد.')
      setFilter((old) => ({ ...old, page: 1 }))
    }
  }

  function open(item: NotificationItem) {
    if (!item.isRead) {
      void useNotificationStore
        .getState()
        .markRead(item)
        .then(() => client.invalidateQueries({ queryKey: queryKeys.notifications.all() }))
    }
    // دعوت (۱۳/۵) در داشبوردِ اولیه است: از داشبوردِ مجتمع با زمینه‌ی اولیه، نه نشانیِ بی‌صاحب
    if (item.link) openTarget(item.link, user, (to) => void navigate(to))
  }

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="اعلان‌ها"
        text={
          data
            ? `${formatNumber(data.total)} اعلان` +
              (data.unreadCount > 0 ? ` · ${formatNumber(data.unreadCount)} خوانده‌نشده` : '')
            : 'در حال بارگذاری…'
        }
      >
        <ToolButton
          label="خواندن همه"
          icon={CheckCheck}
          disabled={!data || data.unreadCount === 0}
          onClick={() => void readAll()}
        />
        <ToolButton
          label="پاک کردن تاریخچه"
          icon={Trash2}
          danger
          disabled={!data || data.total === 0}
          onClick={() => void clearAll()}
        />
      </PageHeader>

      <div className="flex flex-col gap-3 lg:flex-row lg:items-center">
        <SearchInput
          placeholder="جستجوی اعلان…"
          onSearch={(next) => setFilter((old) => ({ ...old, q: next, page: 1 }))}
        />
        <div className="grid grid-cols-3 gap-2 lg:w-[26rem]">
          <DateSelects
            withDay
            yearRequired
            value={date}
            onChange={(next) => setFilter((old) => ({ ...old, date: next, page: 1 }))}
          />
        </div>
      </div>

      {isLoading && <CardListSkeleton items={4} />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data?.items.length === 0 && (
        <Card>
          <EmptyState
            message={
              q
                ? 'اعلانی با این مشخصات پیدا نشد.'
                : date.length === 4
                  ? `در سال ${toPersianDigits(date)} اعلانی ندارید.`
                  : 'در این تاریخ اعلانی ندارید.'
            }
            hint="سال، ماه، روز یا متن جستجو را عوض کنید."
          />
        </Card>
      )}
      {data && data.items.length > 0 && (
        <>
          <ul aria-label="اعلان‌ها" className="flex flex-col gap-3">
            {data.items.map((item) => (
              <NotificationCard
                key={item.id}
                item={item}
                onOpen={() => open(item)}
                onRemove={() => void send(hidePath(item), 'حذف اعلان ممکن نشد.')}
              />
            ))}
          </ul>
          <Pager
            meta={data}
            noun="اعلان"
            onChange={(next) => setFilter((old) => ({ ...old, page: next }))}
          />
        </>
      )}
    </div>
  )
}

function NotificationCard({
  item,
  onOpen,
  onRemove,
}: {
  item: NotificationItem
  onOpen: () => void
  onRemove: () => void
}) {
  const Icon = item.kind === 'personal' ? Bell : Megaphone
  const leads = Boolean(item.link)
  // اعلانی که نه مقصد دارد و نه نخوانده است دکمه نیست: کلیکش کاری نمی‌کرد
  const active = leads || !item.isRead
  const text = (
    <>
      <span className="flex flex-wrap items-center gap-2">
        <strong
          className="text-body"
          style={{ color: 'var(--text-primary)', fontWeight: item.isRead ? 600 : 800 }}
        >
          {item.title}
        </strong>
        {/* گیرنده بداند اطلاعیه دارد («جزئیات ۴»، بندِ ۱۲) */}
        {item.kind === 'announcement' && (
          <span
            className="rounded-full px-2 py-0.5 text-tiny font-semibold"
            style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
          >
            اطلاعیه
          </span>
        )}
        {/* نخوانده با نوشته مشخص می‌شود، نه فقط با رنگ یا ضخامتِ قلم */}
        {!item.isRead && (
          <span
            className="rounded-full px-2 py-0.5 text-tiny font-bold"
            style={{ backgroundColor: 'var(--tone-info-bg)', color: 'var(--tone-info-fg)' }}
          >
            جدید
          </span>
        )}
      </span>
      {item.excerpt && (
        <span
          className="mt-1 block text-small leading-6"
          style={{ color: 'var(--text-secondary)' }}
        >
          {item.excerpt}
        </span>
      )}
      {item.publishedAt && (
        <span className="mt-1 block text-tiny" style={{ color: 'var(--text-tertiary)' }}>
          {item.publishedAt}
        </span>
      )}
    </>
  )

  return (
    <li
      className={`relative flex items-start gap-3 rounded-2xl border p-4 ${active ? 'transition-colors hover:border-[var(--color-brand-500)]' : ''}`}
      style={{
        borderColor: item.isRead ? 'var(--border-subtle)' : 'var(--color-brand-300)',
        backgroundColor: 'var(--surface-base)',
      }}
    >
      <span
        className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl"
        style={{
          backgroundColor: 'color-mix(in srgb, var(--color-brand-500) 13%, transparent)',
          color: 'var(--color-brand-600)',
        }}
      >
        <Icon size={18} />
      </span>
      {active ? (
        // `after:inset-0` کلِ کارت را کلیک‌پذیر می‌کند، تا لبه‌ها («جزئیات ۴»، بندِ ۱۴)
        <button
          type="button"
          onClick={onOpen}
          className="min-w-0 flex-1 text-right outline-none after:absolute after:inset-0 after:cursor-pointer after:rounded-2xl after:content-[''] focus-visible:after:outline-2 focus-visible:after:outline-[var(--color-brand-500)]"
        >
          {text}
        </button>
      ) : (
        <span className="min-w-0 flex-1">{text}</span>
      )}
      <span className="relative z-10 flex shrink-0 flex-col items-end gap-2">
        <button
          type="button"
          aria-label={`حذف اعلان ${item.title}`}
          onClick={onRemove}
          className="flex min-h-9 items-center gap-1.5 rounded-xl px-3 text-small font-semibold transition-opacity hover:opacity-80"
          style={{
            backgroundColor: 'color-mix(in srgb, var(--color-danger) 10%, transparent)',
            color: 'var(--color-danger)',
          }}
        >
          <Trash2 size={14} />
          <span className="hidden sm:inline">حذف از فهرست</span>
        </button>
        {leads && (
          <ChevronLeft
            aria-hidden
            size={16}
            className="pointer-events-none"
            style={{ color: 'var(--text-tertiary)' }}
          />
        )}
      </span>
    </li>
  )
}

function ToolButton({
  label,
  icon: Icon,
  danger = false,
  disabled,
  onClick,
}: {
  label: string
  icon: LucideIcon
  danger?: boolean
  disabled: boolean
  onClick: () => void
}) {
  return (
    <button
      type="button"
      disabled={disabled}
      onClick={onClick}
      className="flex min-h-10 items-center gap-1.5 rounded-xl border px-4 py-2 text-small font-bold transition-opacity enabled:hover:opacity-80 disabled:opacity-45"
      style={{
        borderColor: 'transparent',
        backgroundColor: `color-mix(in srgb, var(${danger ? '--color-danger' : '--color-brand-500'}) 12%, transparent)`,
        color: danger ? 'var(--color-danger)' : 'var(--color-brand-600)',
      }}
    >
      <Icon size={16} />
      {label}
    </button>
  )
}
