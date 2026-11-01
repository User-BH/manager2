import { useRef, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Ban, Loader2, Paperclip, Upload } from 'lucide-react'
import { api, ApiError } from '@/shared/lib/api'
import { confirmAction, promptText, toastSuccess } from '@/shared/lib/alert'
import { formatMoney } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { InlineSpinner } from '@/shared/ui/PageState'

interface BillDetailResponse {
  bill: {
    id: number
    unitLabel: string
    periodLabel: string
    status: string
    statusLabel: string
    items: { label: string; category: string; amount: number }[]
    totalAmount: number
    paidAmount: number
    ownerPayer: string | null
    tenantPayer: string | null
    responsibleLabel: string | null
    attachmentName: string | null
    attachmentUrl: string | null
    void: { at: string | null; by: string | null; reason: string | null; total: number } | null
  }
  events: {
    label: string
    oldTotal: number | null
    newTotal: number | null
    by: string | null
    note: string | null
    at: string | null
  }[]
  currency: string
}

/**
 * جزئیاتِ قبض برای مدیر (۱۴/۲؛ سندِ مدیر ۱۱، ۱۱.۸، ۱۱.۱۰ و ۱۱.۱۱): اقلام، مسئولانِ پرداختِ تاریخی، پیوستِ خصوصی،
 * ابطال با دلیل و تاریخچه‌ی تغییرات. ابطال مبلغِ دریافت‌شده را «بازپرداختِ معوق» می‌کند، نه بازپرداختِ خودکار.
 */
export function BillDetail({ billId, onChanged }: { billId: number; onChanged: () => void }) {
  const { data, isLoading, refetch } = useQuery({
    queryKey: queryKeys.bills.detail(billId),
    queryFn: ({ signal }) => api<BillDetailResponse>(`/bills/${billId}`, { signal }),
  })
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const file = useRef<HTMLInputElement>(null)

  if (isLoading || !data) return <InlineSpinner />
  const { bill } = data

  async function voidBill() {
    const reason = await promptText({
      title: `ابطالِ قبضِ ${bill.unitLabel}`,
      text:
        bill.paidAmount > 0
          ? `مبلغِ پرداخت‌شده (${formatMoney(bill.paidAmount)} ${data!.currency}) به «بازپرداخت‌های معوق» می‌رود تا به پرداخت‌کننده برگردانید.`
          : 'قبض از بدهی‌ها کنار می‌رود و سابقه‌اش می‌ماند.',
      placeholder: 'دلیلِ ابطال',
      confirmLabel: 'ابطال کن',
      required: true,
    })
    if (reason === null) return
    if (
      !(await confirmAction({
        title: 'ابطال قطعی است. ادامه می‌دهید؟',
        confirmLabel: 'ابطال',
        danger: true,
      }))
    )
      return

    setBusy(true)
    setError(null)
    try {
      const result = await api<{ message: string }>(`/bills/${bill.id}/void`, {
        method: 'POST',
        body: { reason },
      })
      toastSuccess(result.message)
      void refetch()
      onChanged()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'ابطال ناموفق بود.')
    } finally {
      setBusy(false)
    }
  }

  async function upload(selected: File | undefined) {
    if (!selected) return
    const body = new FormData()
    body.append('attachment', selected)
    setBusy(true)
    setError(null)
    try {
      await api(`/bills/${bill.id}/attachment`, { method: 'POST', body })
      toastSuccess('سندِ قبض پیوست شد.')
      void refetch()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'پیوست ناموفق بود.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="flex flex-col gap-4 text-[13px]" style={{ color: 'var(--text-primary)' }}>
      <p style={{ color: 'var(--text-secondary)' }}>
        {bill.periodLabel} · {bill.statusLabel}
        {bill.responsibleLabel && ` · مسئولِ پرداخت: ${bill.responsibleLabel}`}
      </p>

      {bill.void && (
        <p
          role="note"
          className="rounded-xl px-3 py-2"
          style={{ backgroundColor: 'var(--surface-sunken)' }}
        >
          ابطال‌شده {bill.void.at && `در ${bill.void.at}`} {bill.void.by && `توسطِ ${bill.void.by}`}{' '}
          — مبلغِ پیش از ابطال {formatMoney(bill.void.total)} {data.currency}. دلیل:{' '}
          {bill.void.reason}
        </p>
      )}

      <ul className="flex flex-col gap-1">
        {bill.items.map((item, index) => (
          <li key={index} className="flex justify-between gap-3">
            <span>
              {item.label}{' '}
              <span style={{ color: 'var(--text-tertiary)' }}>
                ({item.category === 'owner' ? 'مالکانه' : 'مستأجرانه'})
              </span>
            </span>
            <span className="tabular-nums">{formatMoney(item.amount)}</span>
          </li>
        ))}
      </ul>

      <p style={{ color: 'var(--text-secondary)' }}>
        مالک: {bill.ownerPayer ?? '—'} · مستأجر: {bill.tenantPayer ?? 'ندارد'}
      </p>

      <div className="flex flex-wrap items-center gap-3">
        {bill.attachmentUrl ? (
          <a
            href={bill.attachmentUrl}
            target="_blank"
            rel="noopener"
            className="flex items-center gap-1 underline underline-offset-4"
          >
            <Paperclip size={14} />
            {bill.attachmentName ?? 'سندِ قبض'}
          </a>
        ) : (
          <span style={{ color: 'var(--text-tertiary)' }}>سندی پیوست نشده است.</span>
        )}
        <input
          ref={file}
          type="file"
          accept="image/jpeg,image/png,image/webp,application/pdf"
          className="hidden"
          aria-label="سندِ قبض"
          onChange={(event) => void upload(event.target.files?.[0])}
        />
        <button
          type="button"
          disabled={busy}
          onClick={() => file.current?.click()}
          className="flex items-center gap-1 rounded-xl border px-3 py-2 disabled:opacity-60"
          style={{ borderColor: 'var(--border-default)' }}
        >
          <Upload size={14} />
          {bill.attachmentUrl ? 'جایگزینیِ سند' : 'پیوستِ سند'}
        </button>
        {!bill.void && (
          <button
            type="button"
            disabled={busy}
            onClick={() => void voidBill()}
            className="flex items-center gap-1 rounded-xl border px-3 py-2 disabled:opacity-60"
            style={{ borderColor: 'var(--color-danger)', color: 'var(--color-danger)' }}
          >
            {busy ? <Loader2 size={14} className="animate-spin" /> : <Ban size={14} />}
            ابطالِ قبض
          </button>
        )}
      </div>

      {error && (
        <p role="alert" style={{ color: 'var(--color-danger)' }}>
          {error}
        </p>
      )}

      <section>
        <h3 className="mb-1 font-bold" style={{ color: 'var(--text-secondary)' }}>
          تاریخچه‌ی تغییرات
        </h3>
        <ol className="flex flex-col gap-1" style={{ color: 'var(--text-secondary)' }}>
          {data.events.map((event, index) => (
            <li key={index}>
              {event.at} — {event.label}
              {event.newTotal !== null &&
                `: ${event.oldTotal !== null ? `${formatMoney(event.oldTotal)} ← ` : ''}${formatMoney(event.newTotal)}`}
              {event.by && ` · ${event.by}`}
              {event.note && ` · ${event.note}`}
            </li>
          ))}
        </ol>
      </section>
    </div>
  )
}
