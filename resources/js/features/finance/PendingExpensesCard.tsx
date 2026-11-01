import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Check, Hourglass, Loader2, X } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { api, ApiError } from '@/shared/lib/api'
import { promptText, toastSuccess } from '@/shared/lib/alert'
import { formatMoney } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'

interface ExpenseRequest {
  id: number
  title: string
  amount: number
  periodLabel: string
  status: 'pending' | 'approved' | 'rejected'
  statusLabel: string
  requestedBy: string | null
  decidedBy: string | null
  decidedAt: string | null
  note: string | null
  createdAt: string | null
}

interface PendingResponse {
  canDecide: boolean
  currency: string
  pending: ExpenseRequest[]
  decided: ExpenseRequest[]
}

/**
 * صفِ تأییدِ هزینه‌ی مدیرانِ فرعی (مرحلهٔ ۱۴/۱، د-۳). مدیرِ اصلی تأیید یا با دلیل رد می‌کند؛ مدیرِ فرعی وضعیتِ
 * درخواست‌های خودش را می‌بیند. هزینه‌ی در انتظار هیچ اثرِ مالی ندارد تا تأیید شود.
 */
export function PendingExpensesCard({ onDecided }: { onDecided: () => void }) {
  const { data, refetch } = useQuery({
    queryKey: queryKeys.finance.pendingExpenses(),
    queryFn: ({ signal }) => api<PendingResponse>('/finance/expenses/pending', { signal }),
  })
  const [busy, setBusy] = useState<number | null>(null)
  const [error, setError] = useState<string | null>(null)

  if (!data || (data.pending.length === 0 && data.decided.length === 0)) return null

  async function decide(request: ExpenseRequest, approve: boolean) {
    let body: Record<string, string> | undefined
    if (!approve) {
      const reason = await promptText({
        title: `ردِ «${request.title}»`,
        text: 'دلیلِ رد برای ثبت‌کننده نوشته می‌شود.',
        placeholder: 'دلیل',
        confirmLabel: 'رد کن',
        required: true,
      })
      if (reason === null) return
      body = { reason }
    }

    setBusy(request.id)
    setError(null)
    try {
      await api(`/finance/expenses/${request.id}/${approve ? 'approve' : 'reject'}`, {
        method: 'POST',
        body,
      })
      toastSuccess(approve ? 'هزینه تأیید شد.' : 'هزینه رد شد.')
      void refetch()
      onDecided()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'ثبتِ تصمیم ناموفق بود.')
    } finally {
      setBusy(null)
    }
  }

  return (
    <Card
      title={data.canDecide ? 'هزینه‌های در انتظارِ تأیید' : 'درخواست‌های هزینه‌ی من'}
      subtitle="هزینه‌ی مدیرِ فرعی پس از تأییدِ مدیرِ اصلی در حساب‌ها، قبض و گزارش می‌آید"
    >
      {error && (
        <p role="alert" className="mb-3 text-sm" style={{ color: 'var(--color-danger)' }}>
          {error}
        </p>
      )}
      <ul className="flex flex-col gap-2">
        {[...data.pending, ...data.decided].map((request) => (
          <li
            key={request.id}
            className="flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3 text-[13px]"
            style={{ borderColor: 'var(--border-subtle)' }}
          >
            <div className="flex flex-col gap-0.5">
              <span className="font-bold" style={{ color: 'var(--text-primary)' }}>
                {request.title} — {formatMoney(request.amount)} {data.currency}
              </span>
              <span style={{ color: 'var(--text-tertiary)' }}>
                {[request.periodLabel, request.requestedBy, request.statusLabel, request.note]
                  .filter(Boolean)
                  .join(' · ')}
              </span>
            </div>
            {request.status === 'pending' && data.canDecide ? (
              <div className="flex gap-2">
                <button
                  type="button"
                  disabled={busy === request.id}
                  onClick={() => void decide(request, true)}
                  className="flex items-center gap-1 rounded-xl px-3 py-2 font-bold text-white disabled:opacity-60"
                  style={{ backgroundColor: 'var(--state-success)' }}
                >
                  {busy === request.id ? (
                    <Loader2 size={14} className="animate-spin" />
                  ) : (
                    <Check size={14} />
                  )}
                  تأیید
                </button>
                <button
                  type="button"
                  disabled={busy === request.id}
                  onClick={() => void decide(request, false)}
                  className="flex items-center gap-1 rounded-xl border px-3 py-2 disabled:opacity-60"
                  style={{ borderColor: 'var(--color-danger)', color: 'var(--color-danger)' }}
                >
                  <X size={14} />
                  رد
                </button>
              </div>
            ) : request.status === 'pending' ? (
              <span className="flex items-center gap-1" style={{ color: 'var(--text-tertiary)' }}>
                <Hourglass size={14} />
                در انتظار
              </span>
            ) : null}
          </li>
        ))}
      </ul>
    </Card>
  )
}
