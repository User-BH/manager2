import { useState } from 'react'
import { Navigate, useNavigate } from 'react-router-dom'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { CheckCheck, Trash2 } from 'lucide-react'
import { api } from '@/shared/lib/api'
import { alertError, confirmAction, toastSuccess } from '@/shared/lib/alert'
import { useNotificationStore } from '@/shared/stores/notificationStore'
import { openTarget } from '@/shared/lib/accountContext'
import { useAuth } from '@/shared/stores/authStore'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { useInboxSync } from '@/shared/hooks/useInboxSync'
import { Card, PageHeader } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { NotificationCard, ToolButton } from '@/shared/ui/NotificationCard'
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
  const { user } = useAuth()
  // سوپر ادمین یک «اعلان‌ها» دارد: آیتمِ خودش در پنلِ سامانه («جزئیات ۷»، بندِ ۴)
  return user?.isSuperAdmin ? <Navigate to="/system/events" replace /> : <History />
}

function History() {
  useDocumentTitle('اعلان‌ها')
  const { user } = useAuth()
  const sync = useInboxSync()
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
      sync()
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
      void useNotificationStore.getState().markRead(item).then(sync)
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
