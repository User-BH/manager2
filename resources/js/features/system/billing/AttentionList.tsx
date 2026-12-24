import { Card } from '@/shared/ui/Card'
import { useApiAction } from '@/shared/hooks/useAction'
import { promptText } from '@/shared/lib/alert'

export interface Attention {
  id: string
  refundable: boolean
  problem: string
  title: string
  buyerName: string | null
  buyerPhone: string | null
  amountLabel: string
  transactionId: string | null
  reason: string | null
  at: string
}

/**
 * خریدهایی که به آدم نیاز دارند (۱۲/۲): پولی که گرفته شد و به نتیجه نرسید، یا نتیجه‌اش هنوز از درگاه نیامده. وقتی چیزی
 * نیست این کارت هم نیست.
 */
export function AttentionList({ rows, onDone }: { rows: Attention[]; onDone: () => void }) {
  const { call, isBusy } = useApiAction()
  if (rows.length === 0) return null

  /*
   * فقط ثبت است، پس از برگرداندنِ پول در بانک؛ هیچ چیزی فعال نمی‌شود. سرور تأییدِ تازه‌ی هویت می‌خواهد.
   */
  async function refund(row: Attention) {
    const reference = await promptText({
      title: `بازپرداخت ${row.amountLabel} تومان به ${row.buyerName ?? 'خریدار'}`,
      text: 'بعد از برگرداندن پول در بانک، مرجع بازپرداخت را وارد کنید. این کار فقط ثبت است و برگشت‌پذیر نیست.',
      defaultValue: '',
      confirmLabel: 'ثبت بازپرداخت',
    })
    if (!reference) return
    await call(
      `/system/checkouts/${encodeURIComponent(row.id)}/refund`,
      { method: 'POST', body: { reference } },
      { success: 'بازپرداخت ثبت شد.', onDone },
    )
  }

  return (
    <Card title="خریدهای نیازمند رسیدگی">
      <ul className="flex flex-col gap-2">
        {rows.map((row) => (
          <li
            key={row.id}
            className="flex flex-wrap items-center gap-3 rounded-2xl border p-3"
            style={{ borderColor: 'var(--border-subtle)' }}
          >
            <div className="min-w-0 flex-1 text-small" style={{ color: 'var(--text-secondary)' }}>
              <p className="text-body font-bold" style={{ color: 'var(--text-primary)' }}>
                {row.title} · {row.amountLabel} تومان
              </p>
              <p className="mt-1" style={{ color: 'var(--color-danger)' }}>
                {row.problem}
              </p>
              <p className="mt-1">
                {[row.buyerName, row.buyerPhone, row.at, row.transactionId]
                  .filter(Boolean)
                  .join(' · ')}
              </p>
              {row.reason && <p className="mt-1">{row.reason}</p>}
            </div>
            {row.refundable && (
              <button
                type="button"
                disabled={isBusy}
                onClick={() => void refund(row)}
                className="rounded-lg border px-3 py-1.5 text-small font-semibold disabled:opacity-60"
                style={{ borderColor: 'var(--border-default)', color: 'var(--text-secondary)' }}
              >
                ثبت بازپرداخت
              </button>
            )}
          </li>
        ))}
      </ul>
    </Card>
  )
}
