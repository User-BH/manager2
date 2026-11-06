import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Bell, Megaphone, Settings2, Trash2 } from 'lucide-react'
import { api } from '@/shared/lib/api'
import { alertError, confirmAction, toastSuccess } from '@/shared/lib/alert'
import { useNotificationStore } from '@/shared/stores/notificationStore'
import { INVITATIONS_PATH, enterInitialContext } from '@/shared/lib/accountContext'
import { useAuth } from '@/shared/stores/authStore'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { Card } from '@/shared/ui/Card'
import { EmptyState, ErrorState, InlineSpinner } from '@/shared/ui/PageState'
import { formatNumber } from '@/shared/lib/format'
import { cn } from '@/shared/lib/cn'
import { NotificationSettings } from './NotificationSettings'

interface HistoryItem {
  id: string
  kind: 'announcement' | 'personal' | 'platform'
  title: string
  excerpt: string
  isRead: boolean
  publishedAt: string | null
  link: string | null
}

interface HistoryResponse {
  items: HistoryItem[]
  total: number
  currentPage: number
  lastPage: number
  unreadCount: number
}

/**
 * تاریخچه‌ی اعلان‌ها و تنظیماتشان (R27).
 *
 * ─── چرا این صفحه لازم بود ─────────────────────────────────────────────────
 * دراپ‌داونِ زنگوله عمداً سه تا پنج آیتم نشان می‌دهد. تا امروز راهی برای
 * دیدنِ بقیه نبود: اعلانی که کاربر یک بار از دستش می‌داد — مثلاً نتیجه‌ی
 * بررسیِ رسیدِ پرداخت — برای همیشه از دسترس خارج می‌شد.
 */
export function NotificationsPage() {
  const [page, setPage] = useState(1)
  const [tab, setTab] = useState<'history' | 'settings'>('history')

  useDocumentTitle('اعلان‌ها')
  const { user } = useAuth()
  const client = useQueryClient()

  /** حذف فقط از فهرستِ همین حساب؛ قبض، دعوت یا اطلاعیه‌ی منبع می‌ماند (اولیه ۱۰.۵) */
  async function dismiss(path: string, fallback: string) {
    try {
      await api(path, { method: 'POST' })
      void client.invalidateQueries({ queryKey: queryKeys.notifications.all() })
      void useNotificationStore.getState().refresh()
    } catch (err) {
      alertError(err, fallback)
    }
  }

  function hidePath(item: HistoryItem) {
    const id = item.id.slice(2)
    if (item.kind === 'announcement') return `/notifications/${id}/hide`
    return item.kind === 'platform'
      ? `/notifications/platform/${id}/hide`
      : `/notifications/personal/${id}/hide`
  }

  async function clearAll() {
    const ok = await confirmAction({
      title: 'پاک‌کردنِ تاریخچه',
      text: 'فقط فهرستِ اعلان‌های شما خالی می‌شود؛ قبض، دعوت، پیام و اطلاعیه‌ی اصلی سرِ جایشان می‌مانند.',
      confirmLabel: 'پاک کن',
    })
    if (!ok) return
    await dismiss('/notifications/clear', 'پاک‌کردن ممکن نشد.')
    toastSuccess('تاریخچه‌ی اعلان‌ها پاک شد.')
    setPage(1)
  }

  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.notifications.history(page),
    queryFn: ({ signal }) =>
      api<HistoryResponse>(`/notifications/history?page=${page}`, { signal }),
    enabled: tab === 'history',
  })

  return (
    <div className="flex flex-col gap-5">
      <header>
        <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
          اعلان‌ها
        </h1>
        <p className="mt-1 text-[13px]" style={{ color: 'var(--text-tertiary)' }}>
          تاریخچه‌ی کامل اطلاعیه‌ها و اعلان‌های شخصی شما
        </p>
      </header>

      <div className="flex items-center gap-2">
        {(
          [
            { value: 'history', label: 'تاریخچه', icon: Bell },
            { value: 'settings', label: 'تنظیمات', icon: Settings2 },
          ] as const
        ).map((option) => (
          <button
            key={option.value}
            type="button"
            onClick={() => setTab(option.value)}
            className={cn(
              'flex items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-[12.5px]',
              tab === option.value && 'font-bold',
            )}
            style={{
              borderColor: tab === option.value ? 'var(--color-brand-500)' : 'var(--border-subtle)',
              color: tab === option.value ? 'var(--color-brand-500)' : 'var(--text-secondary)',
            }}
          >
            <option.icon size={13} />
            {option.label}
          </button>
        ))}
      </div>

      {tab === 'settings' ? (
        <Card>
          <NotificationSettings />
        </Card>
      ) : isLoading ? (
        <InlineSpinner />
      ) : error ? (
        <ErrorState error={error} onRetry={() => void refetch()} />
      ) : !data || data.items.length === 0 ? (
        <EmptyState
          message="هنوز اعلانی ندارید"
          hint="اطلاعیه‌ها و خبرهای شما اینجا جمع می‌شوند."
        />
      ) : (
        <>
          <button
            type="button"
            onClick={() => void clearAll()}
            className="flex items-center gap-1 self-start text-small font-semibold"
            style={{ color: 'var(--text-secondary)' }}
          >
            <Trash2 size={13} />
            پاک‌کردنِ تاریخچه
          </button>
          <ul className="flex flex-col gap-2">
            {data.items.map((item) => {
              const body = (
                <>
                  <div className="flex items-center gap-2">
                    {item.kind !== 'personal' ? (
                      <Megaphone size={14} style={{ color: 'var(--color-brand-500)' }} />
                    ) : (
                      <Bell size={14} style={{ color: 'var(--color-brand-500)' }} />
                    )}
                    <span
                      className={cn('text-[13.5px]', !item.isRead && 'font-bold')}
                      style={{ color: 'var(--text-primary)' }}
                    >
                      {item.title}
                    </span>
                    {/* نخوانده‌ها با نقطه مشخص می‌شوند، نه فقط با ضخامتِ قلم */}
                    {!item.isRead && (
                      <span
                        className="h-1.5 w-1.5 shrink-0 rounded-full"
                        style={{ backgroundColor: 'var(--color-brand-500)' }}
                      />
                    )}
                  </div>

                  {item.excerpt && (
                    <p
                      className="mt-1 text-[12.5px] leading-6"
                      style={{ color: 'var(--text-secondary)' }}
                    >
                      {item.excerpt}
                    </p>
                  )}

                  {item.publishedAt && (
                    <p className="mt-1 text-[11px]" style={{ color: 'var(--text-tertiary)' }}>
                      {item.publishedAt}
                    </p>
                  )}
                </>
              )

              return (
                <li
                  key={item.id}
                  className="rounded-2xl border p-4"
                  style={{
                    borderColor: 'var(--border-subtle)',
                    backgroundColor: 'var(--surface-base)',
                  }}
                >
                  {/* اعلانی که مقصد ندارد نباید شبیهِ لینک دیده شود */}
                  {item.link === INVITATIONS_PATH && user?.dashboard !== 'initial' ? (
                    // دعوت (۱۳/۵) در داشبوردِ اولیه است: از داشبوردِ مجتمع با زمینه‌ی اولیه، نه پیوندِ بی‌صاحب
                    <button
                      type="button"
                      onClick={() => void enterInitialContext(INVITATIONS_PATH)}
                      className="block w-full text-right"
                    >
                      {body}
                    </button>
                  ) : item.link ? (
                    <Link to={item.link} className="block">
                      {body}
                    </Link>
                  ) : (
                    body
                  )}
                  <button
                    type="button"
                    aria-label={`حذف اعلان ${item.title}`}
                    onClick={() => void dismiss(hidePath(item), 'حذفِ اعلان ممکن نشد.')}
                    className="mt-2 flex items-center gap-1 text-tiny"
                    style={{ color: 'var(--text-tertiary)' }}
                  >
                    <Trash2 size={12} />
                    حذف از فهرست
                  </button>
                </li>
              )
            })}
          </ul>

          {data.lastPage > 1 && (
            <div className="flex items-center justify-center gap-3 text-[12.5px]">
              <button
                type="button"
                onClick={() => setPage((p) => Math.max(1, p - 1))}
                disabled={data.currentPage <= 1}
                className="rounded-lg border px-3 py-1.5 disabled:opacity-40"
                style={{ borderColor: 'var(--border-subtle)', color: 'var(--text-secondary)' }}
              >
                تازه‌تر
              </button>
              <span style={{ color: 'var(--text-tertiary)' }}>
                صفحه‌ی {formatNumber(data.currentPage)} از {formatNumber(data.lastPage)}
              </span>
              <button
                type="button"
                onClick={() => setPage((p) => Math.min(data.lastPage, p + 1))}
                disabled={data.currentPage >= data.lastPage}
                className="rounded-lg border px-3 py-1.5 disabled:opacity-40"
                style={{ borderColor: 'var(--border-subtle)', color: 'var(--text-secondary)' }}
              >
                قدیمی‌تر
              </button>
            </div>
          )}
        </>
      )}
    </div>
  )
}
