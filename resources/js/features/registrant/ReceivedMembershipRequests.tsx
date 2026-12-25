import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Check, UserRound, X } from 'lucide-react'
import { useAction } from '@/shared/hooks/useAction'
import { api } from '@/shared/lib/api'
import { toastSuccess } from '@/shared/lib/alert'
import { formatJalaliDateTime, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useNotificationStore } from '@/shared/stores/notificationStore'

interface Received {
  data: { id: number; name: string | null; phone: string | null; createdAt: string | null }[]
  complexes: { id: number; name: string; blocker: string | null }[]
}

/**
 * درخواست‌های عضویتی که با شماره‌ی خودِ این مدیر آمده‌اند («جزئیات ۱»، بندِ ۱۰). مدیرِ چند مجتمع پیش از تأیید می‌گوید متقاضی
 * به کدام مجتمعش برود؛ سرور همان انتخاب را از عضویتِ خودِ مدیر دوباره می‌سنجد.
 */
export function ReceivedMembershipRequests() {
  const { data } = useQuery({
    queryKey: queryKeys.joinRequests.received(),
    queryFn: ({ signal }) => api<Received>('/received-requests', { signal }),
  })
  if (!data?.data.length) return null

  return (
    <section aria-labelledby="received-requests" className="flex flex-col gap-3">
      <h2
        id="received-requests"
        className="text-sm font-bold"
        style={{ color: 'var(--text-primary)' }}
      >
        درخواست‌های رسیده به شما
      </h2>
      <p className="-mt-1 text-small leading-6" style={{ color: 'var(--text-secondary)' }}>
        این افراد با شماره موبایل شما درخواست عضویت داده‌اند. با تأیید شما، همان لحظه عضو مجتمع
        می‌شوند.
      </p>
      {data.data.map((request) => (
        <RequestCard key={request.id} request={request} complexes={data.complexes} />
      ))}
    </section>
  )
}

function RequestCard({
  request,
  complexes,
}: {
  request: Received['data'][number]
  complexes: Received['complexes']
}) {
  const { run, pendingKey } = useAction()
  const refreshBadge = useNotificationStore((state) => state.refresh)
  const [chosen, setChosen] = useState<number | null>(
    complexes.length === 1 ? complexes[0].id : null,
  )
  const target = complexes.find((complex) => complex.id === chosen)
  const field = `request-${request.id}-complex`

  const respond = (verdict: 'approve' | 'reject') =>
    run(
      async () => {
        const answer = await api<{ message: string }>(
          `/received-requests/${request.id}/${verdict}`,
          {
            method: 'POST',
            body: verdict === 'approve' ? { complex_id: chosen } : undefined,
          },
        )
        toastSuccess(answer.message)
        void refreshBadge()
      },
      {
        key: verdict,
        confirm:
          verdict === 'reject'
            ? {
                title: `درخواست ${request.name ?? 'این فرد'} رد شود؟`,
                confirmLabel: 'رد',
                danger: true,
              }
            : undefined,
        invalidate: [queryKeys.joinRequests.all()],
      },
    )

  return (
    <article
      aria-label={`درخواست ${request.name ?? 'عضویت'}`}
      className="flex flex-col gap-3 rounded-2xl border p-4"
      style={{ borderColor: 'var(--border-default)', backgroundColor: 'var(--surface-base)' }}
    >
      <div className="flex items-center gap-3">
        <span
          className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full"
          style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--color-brand-500)' }}
        >
          <UserRound size={18} aria-hidden="true" />
        </span>
        <div className="min-w-0">
          <p className="truncate text-body font-bold" style={{ color: 'var(--text-primary)' }}>
            {request.name ?? 'بدون نام'}
          </p>
          <p className="text-small tabular-nums" style={{ color: 'var(--text-tertiary)' }}>
            <bdi>{toPersianDigits(request.phone ?? '')}</bdi>
            {request.createdAt && ` · ${formatJalaliDateTime(new Date(request.createdAt))}`}
          </p>
        </div>
      </div>

      {complexes.length > 1 && (
        <label htmlFor={field} className="flex flex-col gap-1.5 text-small font-semibold">
          <span style={{ color: 'var(--text-secondary)' }}>به کدام مجتمع اضافه شود؟</span>
          <select
            id={field}
            value={chosen ?? ''}
            onChange={(event) => setChosen(event.target.value ? Number(event.target.value) : null)}
            className="field rounded-xl px-3.5 py-2.5 text-sm"
          >
            <option value="">انتخاب مجتمع</option>
            {complexes.map((complex) => (
              <option key={complex.id} value={complex.id}>
                {complex.name}
              </option>
            ))}
          </select>
        </label>
      )}
      {complexes.length === 1 && (
        <p className="text-small" style={{ color: 'var(--text-secondary)' }}>
          {`مجتمع: ${complexes[0].name}`}
        </p>
      )}
      {target?.blocker && (
        <p role="alert" className="text-small leading-6" style={{ color: 'var(--color-danger)' }}>
          {target.blocker}
        </p>
      )}

      <div className="flex gap-2">
        <button
          type="button"
          onClick={() => void respond('approve')}
          disabled={pendingKey !== null || !target || target.blocker !== null}
          className="flex items-center gap-1.5 rounded-xl px-4 py-2 text-small font-bold text-white disabled:cursor-not-allowed disabled:opacity-50"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          <Check size={14} />
          تأیید
        </button>
        <button
          type="button"
          onClick={() => void respond('reject')}
          disabled={pendingKey !== null}
          className="flex items-center gap-1.5 rounded-xl border px-4 py-2 text-small font-semibold disabled:opacity-60"
          style={{ borderColor: 'var(--border-default)', color: 'var(--text-secondary)' }}
        >
          <X size={14} />
          رد
        </button>
      </div>
    </article>
  )
}
