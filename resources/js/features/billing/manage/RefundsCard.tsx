import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Loader2, Undo2 } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { EmptyState } from '@/shared/ui/PageState'
import { api, ApiError } from '@/shared/lib/api'
import { promptText, toastSuccess } from '@/shared/lib/alert'
import { formatMoney } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'

export interface RefundRow {
  id: number
  amount: number
  reason: string
  reasonLabel: string
  status: 'pending' | 'paid'
  note: string | null
  unitLabel: string | null
  payerName: string
  payerPhone: string | null
  createdAt: string | null
  paidAt: string | null
  paidBy: string | null
  paidReference: string | null
}

/**
 * بازپرداخت‌های معوق (۲۰۲۶-۱۰-۳۱، جایگزینِ کیف پول).
 *
 * پولِ اضافه نزدِ مجتمع است و سامانه آن را جابه‌جا نمی‌کند: مدیر به کارتِ پرداخت‌کننده برمی‌گرداند و «بازپرداخت شد» را
 * با مرجعِ همان انتقال ثبت می‌کند تا پرداخت‌کننده بتواند پیگیری کند.
 */
interface RefundsResponse {
  currency: string
  refunds: RefundRow[]
  refundsTotal: number
  refunded: RefundRow[]
}

export function RefundsCard() {
  const { data, refetch } = useQuery({
    queryKey: queryKeys.payments.refunds(),
    queryFn: ({ signal }) => api<RefundsResponse>('/refunds', { signal }),
  })
  const refunds = data?.refunds ?? []
  const refunded = data?.refunded ?? []
  const total = data?.refundsTotal ?? 0
  const currency = data?.currency ?? ''
  const onChanged = () => void refetch()
  const [busyId, setBusyId] = useState<number | null>(null)
  const [error, setError] = useState<string | null>(null)

  async function markPaid(refund: RefundRow) {
    const reference = await promptText({
      title: `بازپرداخت ${formatMoney(refund.amount)} ${currency} به ${refund.payerName}`,
      text: 'بعد از برگرداندن مبلغ به کارت پرداخت‌کننده، مرجع انتقال یا شماره‌ی پیگیری را بنویسید.',
      placeholder: 'شماره‌ی پیگیری',
      confirmLabel: 'بازپرداخت شد',
      required: true,
    })
    if (reference === null) return

    setBusyId(refund.id)
    setError(null)
    try {
      await api(`/refunds/${refund.id}/paid`, { method: 'POST', body: { reference } })
      toastSuccess('بازپرداخت ثبت شد.')
      onChanged()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'ثبت بازپرداخت ناموفق بود.')
    } finally {
      setBusyId(null)
    }
  }

  return (
    <Card
      title="بازپرداخت‌های معوق"
      subtitle={
        refunds.length > 0
          ? `${formatMoney(total)} ${currency} باید به پرداخت‌کنندگان برگردد`
          : 'اگر مبلغ اضافه‌ای پرداخت شود یا قبض پرداخت‌شده‌ای کم شود، اینجا می‌بینید'
      }
      delay={0.12}
    >
      {error && (
        <p role="alert" className="mb-3 text-sm" style={{ color: 'var(--color-danger)' }}>
          {error}
        </p>
      )}

      {refunds.length === 0 ? (
        <EmptyState message="بازپرداخت معوقی نیست." />
      ) : (
        <ul className="flex flex-col gap-2">
          {refunds.map((refund) => (
            <li
              key={refund.id}
              className="flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3"
              style={{ borderColor: 'var(--border-subtle)' }}
            >
              <div className="flex flex-col gap-0.5 text-[13px]">
                <span className="font-bold" style={{ color: 'var(--text-primary)' }}>
                  {formatMoney(refund.amount)} {currency} — {refund.payerName}
                  {refund.payerPhone && (
                    <span className="mr-1 font-normal" dir="ltr">
                      {refund.payerPhone}
                    </span>
                  )}
                </span>
                <span style={{ color: 'var(--text-tertiary)' }}>
                  {[refund.reasonLabel, refund.unitLabel, refund.createdAt]
                    .filter(Boolean)
                    .join(' · ')}
                </span>
              </div>
              <button
                type="button"
                disabled={busyId === refund.id}
                onClick={() => void markPaid(refund)}
                className="flex items-center gap-1.5 rounded-xl px-4 py-2 text-[13px] font-bold text-white disabled:opacity-60"
                style={{ backgroundColor: 'var(--color-brand-500)' }}
              >
                {busyId === refund.id ? (
                  <Loader2 size={15} className="animate-spin" />
                ) : (
                  <Undo2 size={15} />
                )}
                بازپرداخت شد
              </button>
            </li>
          ))}
        </ul>
      )}

      {refunded.length > 0 && (
        <details className="mt-4 text-[12.5px]" style={{ color: 'var(--text-secondary)' }}>
          <summary className="cursor-pointer">بازپرداخت‌های اخیر</summary>
          <ul className="mt-2 flex flex-col gap-1">
            {refunded.map((refund) => (
              <li key={refund.id}>
                {formatMoney(refund.amount)} {currency} — {refund.payerName} · {refund.paidAt ?? ''}{' '}
                · مرجع: {refund.paidReference ?? '—'}
                {refund.paidBy ? ` · ${refund.paidBy}` : ''}
              </li>
            ))}
          </ul>
        </details>
      )}
    </Card>
  )
}
