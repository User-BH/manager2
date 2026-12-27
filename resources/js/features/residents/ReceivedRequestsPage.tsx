import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Check, History, X } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { Modal } from '@/shared/ui/Modal'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { api } from '@/shared/lib/api'
import { alertError, confirmAction, toastSuccess } from '@/shared/lib/alert'
import { formatJalaliDateTime, formatNumber, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { useAction } from '@/shared/hooks/useAction'
import { InvitationHistoryPanel } from './InvitationHistoryPanel'

interface JoinRequest {
  id: number
  name: string | null
  phone: string | null
  createdAt: string | null
}

interface BulkOutcome {
  message: string
  failed: number
  results: { id: number; name: string | null; ok: boolean; message: string | null }[]
}

type Verdict = 'approve' | 'reject'

/**
 * «دعوت‌های دریافتی» (مرحلهٔ ۱۶ · فاز ۶): فقط کسانی که QR ِ همین مجتمع را اسکن کرده‌اند؛ درخواست با شماره‌ی مدیر به داشبوردِ اولیه‌ی خودش می‌رود («جزئیات ۱»، بندِ ۱۰). تأیید همان لحظه عضو می‌کند؛ شماره‌ی
 * واحد و نسبت را خودِ شخص در «اطلاعات واحد» می‌نویسد، پس این‌جا پرسیده نمی‌شود.
 */
export function ReceivedRequestsPage() {
  useDocumentTitle('دعوت‌های دریافتی')
  const { run, pendingKey } = useAction()
  const [selected, setSelected] = useState<number[]>([])
  const [outcome, setOutcome] = useState<BulkOutcome | null>(null)
  const [showingHistory, setShowingHistory] = useState(false)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.joinRequests.all(),
    queryFn: ({ signal }) => api<{ data: JoinRequest[] }>('/join-requests', { signal }),
  })
  const invalidate = [
    queryKeys.joinRequests.all(),
    queryKeys.residents.all(),
    queryKeys.sentInvitations.all(),
  ]

  const respond = (request: JoinRequest, verdict: Verdict) =>
    run(() => api(`/join-requests/${request.id}/${verdict}`, { method: 'POST' }), {
      key: request.id,
      confirm:
        verdict === 'reject'
          ? {
              title: `درخواست ${request.name ?? 'این فرد'} رد شود؟`,
              confirmLabel: 'رد',
              danger: true,
            }
          : undefined,
      success: verdict === 'approve' ? 'به مجتمع اضافه شد.' : 'درخواست رد شد.',
      invalidate,
    })

  async function bulk(verdict: Verdict) {
    const ok = await confirmAction({
      title: `${formatNumber(selected.length)} درخواست ${verdict === 'approve' ? 'تأیید' : 'رد'} شود؟`,
      text: 'نتیجه‌ی هر درخواست جدا گزارش می‌شود.',
      confirmLabel: verdict === 'approve' ? 'تأیید' : 'رد',
      danger: verdict === 'reject',
    })
    if (!ok) return
    await run(
      async () => {
        try {
          const path =
            verdict === 'approve' ? '/join-requests/bulk-approve' : '/join-requests/bulk-reject'
          const answer = await api<BulkOutcome>(path, {
            method: 'POST',
            body:
              verdict === 'approve' ? { items: selected.map((id) => ({ id })) } : { ids: selected },
          })
          setOutcome(answer)
          setSelected([])
          if (answer.failed === 0) toastSuccess(answer.message)
        } catch (err) {
          alertError(err, 'عمل گروهی انجام نشد.')
        }
      },
      { key: 'bulk', invalidate },
    )
  }

  const requests = data?.data ?? []
  const failures = outcome?.results.filter((row) => !row.ok) ?? []

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title="دعوت‌های دریافتی" back="/invitations/in-app">
        <button
          type="button"
          onClick={() => setShowingHistory(true)}
          className="flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-small font-semibold"
          style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
        >
          <History size={15} />
          تاریخچه
        </button>
      </PageHeader>

      {failures.length > 0 && (
        <div
          role="alert"
          className="flex flex-col gap-1 rounded-2xl px-4 py-3 text-small leading-6"
          style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-primary)' }}
        >
          <strong>{outcome?.message}</strong>
          {failures.map((row) => (
            <span key={row.id} style={{ color: 'var(--color-danger)' }}>
              {row.name ?? 'درخواست'}: {row.message}
            </span>
          ))}
        </div>
      )}

      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {data && (
        <Card>
          {requests.length === 0 ? (
            <EmptyState
              message="درخواستی در انتظار نیست."
              hint="وقتی کسی QR این مجتمع را اسکن کند و وارد حسابش شود، درخواستش اینجا می‌آید. با تأیید شما داشبورد واحد او باز می‌شود."
            />
          ) : (
            <>
              <p className="mb-3 text-small leading-6" style={{ color: 'var(--text-secondary)' }}>
                این افراد QR مجتمع را اسکن کرده‌اند. تا تأیید نکنید عضو نمی‌شوند؛ با تأیید شما
                داشبورد واحدشان باز می‌شود.
              </p>
              <div className="mb-3 flex flex-wrap items-center gap-2 text-small">
                <label
                  className="flex items-center gap-2"
                  style={{ color: 'var(--text-secondary)' }}
                >
                  <input
                    type="checkbox"
                    checked={selected.length === requests.length}
                    onChange={(event) =>
                      setSelected(event.target.checked ? requests.map((r) => r.id) : [])
                    }
                  />
                  همه ({formatNumber(requests.length)})
                </label>
                {selected.length > 0 && (
                  <>
                    <button
                      type="button"
                      disabled={pendingKey !== null}
                      onClick={() => void bulk('approve')}
                      className="rounded-lg px-3 py-1.5 font-bold text-white disabled:opacity-60"
                      style={{ backgroundColor: 'var(--color-brand-500)' }}
                    >
                      تأیید گروهی
                    </button>
                    <button
                      type="button"
                      disabled={pendingKey !== null}
                      onClick={() => void bulk('reject')}
                      className="rounded-lg border px-3 py-1.5 font-semibold disabled:opacity-60"
                      style={{
                        borderColor: 'var(--border-default)',
                        color: 'var(--text-secondary)',
                      }}
                    >
                      رد گروهی
                    </button>
                  </>
                )}
              </div>
              <ul aria-label="درخواست‌های عضویت" className="flex flex-col gap-2">
                {requests.map((request) => (
                  <li
                    key={request.id}
                    className="flex flex-wrap items-center justify-between gap-3 rounded-2xl px-4 py-3"
                    style={{ backgroundColor: 'var(--surface-sunken)' }}
                  >
                    <label className="flex min-w-0 items-center gap-3">
                      <input
                        type="checkbox"
                        aria-label={`انتخاب ${request.name ?? 'متقاضی'}`}
                        checked={selected.includes(request.id)}
                        onChange={(event) =>
                          setSelected((current) =>
                            event.target.checked
                              ? [...current, request.id]
                              : current.filter((id) => id !== request.id),
                          )
                        }
                      />
                      <span className="min-w-0">
                        <span
                          className="block truncate text-body font-bold"
                          style={{ color: 'var(--text-primary)' }}
                        >
                          {request.name}
                        </span>
                        <span
                          className="block text-small tabular-nums"
                          style={{ color: 'var(--text-tertiary)' }}
                        >
                          <bdi>{toPersianDigits(request.phone ?? '')}</bdi>
                          {request.createdAt &&
                            ` · ${formatJalaliDateTime(new Date(request.createdAt))}`}
                        </span>
                      </span>
                    </label>
                    <span className="flex gap-2 max-sm:w-full">
                      <button
                        type="button"
                        disabled={pendingKey !== null}
                        onClick={() => void respond(request, 'approve')}
                        className="flex flex-1 items-center justify-center gap-1.5 rounded-xl px-4 py-2 text-small font-bold text-white disabled:opacity-60"
                        style={{ backgroundColor: 'var(--color-brand-500)' }}
                      >
                        <Check size={14} />
                        تأیید
                      </button>
                      <button
                        type="button"
                        disabled={pendingKey !== null}
                        onClick={() => void respond(request, 'reject')}
                        className="flex flex-1 items-center justify-center gap-1.5 rounded-xl border px-4 py-2 text-small font-semibold disabled:opacity-60"
                        style={{
                          borderColor: 'var(--border-default)',
                          color: 'var(--text-secondary)',
                        }}
                      >
                        <X size={14} />
                        رد
                      </button>
                    </span>
                  </li>
                ))}
              </ul>
            </>
          )}
        </Card>
      )}

      <Modal
        open={showingHistory}
        title="تاریخچه دعوت‌های دریافتی"
        onClose={() => setShowingHistory(false)}
      >
        <InvitationHistoryPanel kind="requests" />
      </Modal>
    </div>
  )
}
