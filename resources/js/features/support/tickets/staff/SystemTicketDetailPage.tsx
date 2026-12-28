import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowRight, ChevronDown } from 'lucide-react'
import { SelectField } from '@/shared/ui/Field'
import { ErrorState } from '@/shared/ui/PageState'
import { DashboardSkeleton } from '@/shared/ui/Skeleton'
import { queryKeys } from '@/shared/lib/queryKeys'
import { api } from '@/shared/lib/api'
import { alertError, promptText, toastSuccess } from '@/shared/lib/alert'
import { useDocumentTitle } from '@/shared/hooks'
import { TICKET_POLL_MS, TicketChat, TicketReplyForm, TicketStatusBadge } from '../TicketThread'
import { type Option, type TicketMessage, type TicketSummary } from '../ticketTypes'

interface DetailResponse {
  ticket: TicketSummary & { transitions: Option[] }
  messages: TicketMessage[]
  options: { priorities: Option[]; assignees: { value: number; label: string }[] }
}

/**
 * یک تیکت برای تیمِ پشتیبانی (۱۴/۴؛ سندِ سوپر ادمین ۶۶ و ۶۷): متن و پیوست، تاریخچه‌ی کامل با رویدادها، یادداشتِ داخلیِ
 * جدا، پاسخ، وضعیت (فقط جابه‌جایی‌های مجاز که سرور می‌فرستد)، اولویت و مسئول.
 */
export function SystemTicketDetailPage() {
  const { id = '' } = useParams()
  const queryClient = useQueryClient()
  const [saving, setSaving] = useState(false)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.tickets.staffDetail(id),
    queryFn: ({ signal }) =>
      api<DetailResponse>(`/system/tickets/${encodeURIComponent(id)}`, { signal }),
    refetchInterval: TICKET_POLL_MS,
  })
  useDocumentTitle(data ? `${data.ticket.number} · تیکت‌ها` : 'تیکت‌ها')

  const refresh = () =>
    void queryClient.invalidateQueries({ queryKey: queryKeys.tickets.all(), refetchType: 'all' })

  async function change(body: Record<string, string | number | null>) {
    setSaving(true)
    try {
      const res = await api<{ message: string }>(`/system/tickets/${encodeURIComponent(id)}`, {
        method: 'PATCH',
        body,
      })
      toastSuccess(res.message)
      refresh()
    } catch (err) {
      alertError(err, 'تغییر تیکت ممکن نشد.')
    } finally {
      setSaving(false)
    }
  }

  async function addNote() {
    const body = await promptText({
      title: 'یادداشت داخلی',
      text: 'فقط تیم پشتیبانی می‌بیند؛ به کاربر نمی‌رسد.',
      confirmLabel: 'ثبت یادداشت',
      required: true,
    })
    if (body === null) return
    try {
      const res = await api<{ message: string }>(
        `/system/tickets/${encodeURIComponent(id)}/notes`,
        {
          method: 'POST',
          body: { body },
        },
      )
      toastSuccess(res.message)
      refresh()
    } catch (err) {
      alertError(err, 'ثبت یادداشت ممکن نشد.')
    }
  }

  return (
    <div className="chat-page">
      <Link
        to="/system/tickets"
        className="flex items-center gap-1 self-start text-small"
        style={{ color: 'var(--color-brand-600)' }}
      >
        <ArrowRight size={14} />
        صف تیکت‌ها
      </Link>

      {isLoading && <DashboardSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {data && (
        <>
          <header className="flex flex-wrap items-start justify-between gap-3">
            <div className="min-w-0">
              <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
                {data.ticket.title}
              </h1>
              <p className="mt-1 text-small" style={{ color: 'var(--text-tertiary)' }}>
                {data.ticket.number} · {data.ticket.topicLabel} ·{' '}
                {data.ticket.sender?.name ?? 'حساب حذف‌شده'}
                {data.ticket.sender?.phone && ` (${data.ticket.sender.phone})`}
                {data.ticket.complex && ` · ${data.ticket.complex}`} · ثبت: {data.ticket.createdAt}
              </p>
            </div>
            <TicketStatusBadge label={data.ticket.statusLabel} color={data.ticket.statusColor} />
          </header>

          {/* بسته می‌ماند تا جای گفت‌وگو را نگیرد؛ خلاصه‌اش همیشه پیداست */}
          <details
            className="group rounded-2xl border px-4 py-3"
            style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
          >
            <summary
              className="flex cursor-pointer list-none items-center justify-between gap-3 text-body font-bold"
              style={{ color: 'var(--text-primary)' }}
            >
              <span>
                رسیدگی
                <span
                  className="ms-2 text-small font-normal"
                  style={{ color: 'var(--text-tertiary)' }}
                >
                  اولویت {data.ticket.priorityLabel} · {data.ticket.assignee?.name ?? 'بدون مسئول'}
                </span>
              </span>
              <ChevronDown
                size={16}
                className="shrink-0 transition-transform group-open:rotate-180"
              />
            </summary>
            <div className="my-3 flex flex-wrap gap-2">
              {data.ticket.sender && (
                <Link
                  to={`/system/tickets?user=${data.ticket.sender.id}`}
                  className="rounded-lg border px-3 py-1.5 text-small font-semibold"
                  style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
                >
                  همه‌ی تیکت‌های این کاربر
                </Link>
              )}
              <button
                onClick={() => void addNote()}
                className="rounded-lg border px-3 py-1.5 text-small font-semibold"
                style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
              >
                یادداشت داخلی
              </button>
            </div>
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
              <SelectField
                label="تغییر وضعیت"
                placeholder="انتخاب کنید…"
                options={data.ticket.transitions}
                value=""
                disabled={saving}
                onChange={(e) => e.target.value && void change({ status: e.target.value })}
              />
              <SelectField
                label="اولویت"
                options={data.options.priorities}
                value={data.ticket.priority ?? 'normal'}
                disabled={saving}
                onChange={(e) => void change({ priority: e.target.value })}
              />
              <SelectField
                label="مسئول رسیدگی"
                placeholder="بدون مسئول"
                options={data.options.assignees}
                value={data.ticket.assignee?.id ?? ''}
                disabled={saving}
                onChange={(e) =>
                  void change({ assignee_id: e.target.value ? Number(e.target.value) : null })
                }
              />
            </div>
          </details>

          <TicketChat messages={data.messages} staff>
            {data.ticket.status === 'closed' ? (
              <p className="text-body" style={{ color: 'var(--text-tertiary)' }}>
                تیکت بسته پاسخ نمی‌گیرد؛ برای پاسخ، نخست وضعیت را به «در حال بررسی» برگردانید.
              </p>
            ) : (
              <TicketReplyForm
                url={`/system/tickets/${encodeURIComponent(id)}/replies`}
                awaitOption
                onSent={refresh}
              />
            )}
          </TicketChat>
        </>
      )}
    </div>
  )
}
