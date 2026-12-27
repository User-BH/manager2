import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Check, X } from 'lucide-react'
import { useAction } from '@/shared/hooks/useAction'
import { api } from '@/shared/lib/api'
import { toastSuccess } from '@/shared/lib/alert'
import { formatJalaliDateTime, formatNumber, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useNotificationStore } from '@/shared/stores/notificationStore'

interface Received {
  data: { id: number; name: string | null; phone: string | null; createdAt: string | null }[]
  complexes: { id: number; name: string; blocker: string | null }[]
}

interface Outcome {
  message: string
  failed: number
  results: { id: number; name: string | null; ok: boolean; message: string | null }[]
}

type Verdict = 'approve' | 'reject'

/**
 * درخواست‌های عضویتی که با شماره‌ی خودِ این مدیر آمده‌اند («جزئیات ۱»، بندِ ۱۰). یکی، چند تا یا همه را با هم پاسخ می‌دهد
 * («جزئیات ۳»، بندِ ۳). مدیرِ چند مجتمع پیش از تأیید می‌گوید این افراد به کدام مجتمعش بروند؛ سرور همان انتخاب را از عضویتِ
 * خودِ مدیر دوباره می‌سنجد.
 */
export function ReceivedMembershipRequests() {
  const { data } = useQuery({
    queryKey: queryKeys.joinRequests.received(),
    queryFn: ({ signal }) => api<Received>('/received-requests', { signal }),
  })
  if (!data?.data.length) return null
  return <Requests requests={data.data} complexes={data.complexes} />
}

function Requests({
  requests,
  complexes,
}: {
  requests: Received['data']
  complexes: Received['complexes']
}) {
  const { run, pendingKey } = useAction()
  const refreshBadge = useNotificationStore((state) => state.refresh)
  const [picked, setPicked] = useState<number[]>([])
  const [chosen, setChosen] = useState<number | null>(null)
  const [outcome, setOutcome] = useState<Outcome | null>(null)

  const target = complexes.length === 1 ? complexes[0] : complexes.find((c) => c.id === chosen)
  // درخواستی که در این فاصله پاسخ گرفته دیگر انتخاب‌شده نیست
  const selected = picked.filter((id) => requests.some((request) => request.id === id))
  const blocked = pendingKey !== null || !target || target.blocker !== null
  const failures = outcome?.results.filter((row) => !row.ok) ?? []

  const respond = (verdict: Verdict, ids: number[], who: string) =>
    run(
      async () => {
        const answer = await (verdict === 'approve'
          ? api<Outcome>('/received-requests/bulk-approve', {
              method: 'POST',
              body: { ids, complex_id: target?.id },
            })
          : api<Outcome>('/received-requests/bulk-reject', { method: 'POST', body: { ids } }))
        setOutcome(answer)
        setPicked([])
        if (answer.failed === 0) toastSuccess(answer.message)
        void refreshBadge()
      },
      {
        key: `${verdict}-${ids.join('-')}`,
        confirm:
          verdict === 'reject'
            ? { title: `درخواست ${who} رد شود؟`, confirmLabel: 'رد', danger: true }
            : ids.length > 1
              ? {
                  title: `${who} به «${target?.name}» اضافه شوند؟`,
                  confirmLabel: 'تأیید و افزودن',
                }
              : undefined,
        invalidate: [queryKeys.joinRequests.all()],
      },
    )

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
        این افراد با شماره موبایل شما درخواست عضویت داده‌اند. با تأیید شما داشبورد واحدشان همان لحظه
        باز می‌شود.
      </p>

      {complexes.length > 1 ? (
        <label
          htmlFor="requests-complex"
          className="flex flex-col gap-1.5 text-small font-semibold"
        >
          <span style={{ color: 'var(--text-secondary)' }}>به کدام مجتمع اضافه شوند؟</span>
          <select
            id="requests-complex"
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
      ) : (
        <p className="text-small" style={{ color: 'var(--text-secondary)' }}>
          {`مجتمع: ${complexes[0]?.name ?? '—'}`}
        </p>
      )}
      {target?.blocker && (
        <p role="alert" className="text-small leading-6" style={{ color: 'var(--color-danger)' }}>
          {target.blocker}
        </p>
      )}
      {failures.length > 0 && (
        <div role="alert" className="flex flex-col gap-1 text-small leading-6">
          <strong style={{ color: 'var(--text-primary)' }}>{outcome?.message}</strong>
          {failures.map((row) => (
            <span key={row.id} style={{ color: 'var(--color-danger)' }}>
              {row.name ?? 'درخواست'}: {row.message}
            </span>
          ))}
        </div>
      )}

      {requests.length > 1 && (
        <div className="flex flex-wrap items-center gap-3 text-small">
          <label className="flex items-center gap-2" style={{ color: 'var(--text-secondary)' }}>
            <input
              type="checkbox"
              checked={selected.length === requests.length}
              onChange={(event) =>
                setPicked(event.target.checked ? requests.map((request) => request.id) : [])
              }
            />
            انتخاب همه ({formatNumber(requests.length)})
          </label>
          {selected.length > 0 && (
            <Answers
              label={`${formatNumber(selected.length)} نفر`}
              approveDisabled={blocked}
              rejectDisabled={pendingKey !== null}
              onAnswer={(verdict) =>
                void respond(verdict, selected, `${formatNumber(selected.length)} نفر`)
              }
            />
          )}
        </div>
      )}

      <ul className="flex flex-col gap-2">
        {requests.map((request) => (
          <li
            key={request.id}
            className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border p-4"
            style={{ borderColor: 'var(--border-default)', backgroundColor: 'var(--surface-base)' }}
          >
            <label className="flex min-w-0 items-center gap-3">
              {requests.length > 1 && (
                <input
                  type="checkbox"
                  checked={selected.includes(request.id)}
                  onChange={(event) =>
                    setPicked(
                      event.target.checked
                        ? [...selected, request.id]
                        : selected.filter((id) => id !== request.id),
                    )
                  }
                />
              )}
              <span className="min-w-0">
                <span
                  className="block truncate text-body font-bold"
                  style={{ color: 'var(--text-primary)' }}
                >
                  {request.name ?? 'بدون نام'}
                </span>
                <span
                  className="block text-small tabular-nums"
                  style={{ color: 'var(--text-tertiary)' }}
                >
                  <bdi>{toPersianDigits(request.phone ?? '')}</bdi>
                  {request.createdAt && ` · ${formatJalaliDateTime(new Date(request.createdAt))}`}
                </span>
              </span>
            </label>
            <Answers
              name={request.name ?? 'این فرد'}
              approveDisabled={blocked}
              rejectDisabled={pendingKey !== null}
              onAnswer={(verdict) => void respond(verdict, [request.id], request.name ?? 'این فرد')}
            />
          </li>
        ))}
      </ul>
    </section>
  )
}

/** دو دکمه‌ی پاسخ؛ برای یک نفر نامش در برچسبِ دسترس‌پذیری است و برای چند نفر تعداد روی خودِ دکمه */
function Answers({
  label,
  name,
  approveDisabled,
  rejectDisabled,
  onAnswer,
}: {
  label?: string
  name?: string
  approveDisabled: boolean
  rejectDisabled: boolean
  onAnswer: (verdict: Verdict) => void
}) {
  return (
    <span className="flex gap-2">
      <button
        type="button"
        aria-label={name && `تأیید ${name}`}
        onClick={() => onAnswer('approve')}
        disabled={approveDisabled}
        className="flex items-center gap-1.5 rounded-xl px-4 py-2 text-small font-bold text-white disabled:cursor-not-allowed disabled:opacity-50"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        <Check size={14} />
        {label ? `تأیید ${label}` : 'تأیید'}
      </button>
      <button
        type="button"
        aria-label={name && `رد ${name}`}
        onClick={() => onAnswer('reject')}
        disabled={rejectDisabled}
        className="flex items-center gap-1.5 rounded-xl border px-4 py-2 text-small font-semibold disabled:opacity-60"
        style={{ borderColor: 'var(--border-default)', color: 'var(--text-secondary)' }}
      >
        <X size={14} />
        {label ? `رد ${label}` : 'رد'}
      </button>
    </span>
  )
}
