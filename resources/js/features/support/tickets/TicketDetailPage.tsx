import { Link, useParams } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowRight, CheckCircle2 } from 'lucide-react'
import { ErrorState } from '@/shared/ui/PageState'
import { DashboardSkeleton } from '@/shared/ui/Skeleton'
import { queryKeys } from '@/shared/lib/queryKeys'
import { api } from '@/shared/lib/api'
import { alertError, confirmAction, toastSuccess } from '@/shared/lib/alert'
import { useDocumentTitle } from '@/shared/hooks'
import { TICKET_POLL_MS, TicketChat, TicketReplyForm, TicketStatusBadge } from './TicketThread'
import { type TicketMessage, type TicketSummary } from './ticketTypes'

interface TicketResponse {
  ticket: TicketSummary & { canReply: boolean }
  messages: TicketMessage[]
}

/**
 * یک تیکت برای مالکش (۱۴/۴؛ سندِ اولیه ۱۱.۶ و ۱۱.۷) — مقصدِ اعلانِ پاسخ. تاریخچه پس از بستن هم می‌ماند؛ تیکتِ بسته
 * پاسخ نمی‌گیرد و برای پرسشِ تازه تیکتِ تازه لازم است.
 */
export function TicketDetailPage() {
  const { id = '' } = useParams()
  const queryClient = useQueryClient()
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.tickets.detail(id),
    queryFn: ({ signal }) =>
      api<TicketResponse>(`/support/tickets/${encodeURIComponent(id)}`, { signal }),
    refetchInterval: TICKET_POLL_MS,
  })
  useDocumentTitle(data ? `${data.ticket.title} · پشتیبانی سامانه` : 'پشتیبانی سامانه')

  // فهرست‌های «همه»، «باز» و «بسته» هم همین حالا تازه می‌شوند، نه وقتی کاربر برگشت
  const refresh = () =>
    void queryClient.invalidateQueries({ queryKey: queryKeys.tickets.all(), refetchType: 'all' })

  async function close() {
    const ok = await confirmAction({
      title: 'این تیکت بسته شود؟',
      text: 'تاریخچه‌اش می‌ماند؛ بعد از بستن پاسخ نمی‌گیرد.',
      confirmLabel: 'ببند',
    })
    if (!ok) return
    try {
      const res = await api<{ message: string }>(
        `/support/tickets/${encodeURIComponent(id)}/close`,
        {
          method: 'POST',
        },
      )
      toastSuccess(res.message)
      refresh()
    } catch (err) {
      alertError(err, 'بستن تیکت ممکن نشد.')
    }
  }

  return (
    <div className="chat-page">
      <Link
        to="/tickets"
        className="flex items-center gap-1 self-start text-small"
        style={{ color: 'var(--color-brand-600)' }}
      >
        <ArrowRight size={14} />
        همه‌ی تیکت‌ها
      </Link>

      {isLoading && <DashboardSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {data && (
        <>
          <header className="flex flex-wrap items-center justify-between gap-3">
            <div className="min-w-0">
              <h1
                className="truncate text-xl font-extrabold"
                style={{ color: 'var(--text-primary)' }}
              >
                {data.ticket.title}
              </h1>
              <p className="mt-1 text-small" style={{ color: 'var(--text-tertiary)' }}>
                {data.ticket.topicLabel} · ثبت: {data.ticket.createdAt}
              </p>
            </div>
            <div className="flex items-center gap-2">
              <TicketStatusBadge label={data.ticket.statusLabel} color={data.ticket.statusColor} />
              {data.ticket.canReply && (
                <button
                  onClick={() => void close()}
                  className="flex items-center gap-1 rounded-lg border px-3 py-1.5 text-small font-semibold"
                  style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
                >
                  <CheckCircle2 size={13} />
                  بستن تیکت
                </button>
              )}
            </div>
          </header>

          <TicketChat messages={data.messages}>
            {data.ticket.canReply ? (
              <TicketReplyForm
                url={`/support/tickets/${encodeURIComponent(id)}/messages`}
                onSent={refresh}
              />
            ) : (
              <p className="text-body" style={{ color: 'var(--text-tertiary)' }}>
                این تیکت بسته شده است. برای پرسش جدید{' '}
                <Link to="/tickets" style={{ color: 'var(--color-brand-600)' }}>
                  تیکت جدید
                </Link>{' '}
                ثبت کنید.
              </p>
            )}
          </TicketChat>
        </>
      )}
    </div>
  )
}
