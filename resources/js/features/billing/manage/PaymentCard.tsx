import { Check, FileText, Loader2, X } from 'lucide-react'
import { useApiAction } from '@/shared/hooks/useAction'
import { promptText } from '@/shared/lib/alert'
import { formatMoney } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { Fact, StatusBadge, type SentFile } from '../billParts'

export interface PaymentDetail {
  id: number
  amount: number
  paymentTotal?: number
  methodLabel: string | null
  status: string
  statusLabel: string
  payerName: string | null
  paidAt: string | null
  sentAt: string | null
  receiptPaidOn: string | null
  trackingCode: string | null
  description: string | null
  reviewedBy: string | null
  reviewNote: string | null
  receiptUrl: string | null
  /** تا پنج فایل: تصویر، PDF یا آفیس */
  receiptFiles: SentFile[]
  pdfUrl: string | null
  canReview: boolean
}

/** تأیید و ردِ رسید؛ در صفِ رسیدها و در جزئیاتِ پرداختِ هر واحد یکی است. */
export function ReviewButtons({ id, amount, who }: { id: number; amount: number; who: string }) {
  const { call, isBusy, isPending } = useApiAction()
  const invalidate = [queryKeys.payments.all(), queryKeys.bills.all(), queryKeys.dashboard.all()]

  async function reject() {
    const note = await promptText({
      title: 'رد کردن رسید',
      text: 'دلیل رد شدن برای پرداخت‌کننده نمایش داده می‌شود.',
      defaultValue: 'رسید نامعتبر',
      placeholder: 'دلیل (اختیاری)',
      confirmLabel: 'رد کن',
    })
    if (note === null) return
    await call(
      `/payments/${id}/reject`,
      { method: 'POST', body: { note } },
      { key: 'reject', success: 'رسید رد شد.', errorFallback: 'رد کردن ناموفق بود.', invalidate },
    )
  }

  return (
    <div className="flex items-center gap-2">
      <button
        type="button"
        disabled={isBusy}
        onClick={() =>
          void call(
            `/payments/${id}/approve`,
            { method: 'POST' },
            {
              key: 'approve',
              confirm: {
                title: `پرداخت ${formatMoney(amount)} تایید شود؟`,
                text: `${who} — قبض تسویه و از فهرست «پرداخت‌نشده» خارج می‌شود.`,
                confirmLabel: 'تایید پرداخت',
              },
              success: 'پرداخت تایید شد.',
              errorFallback: 'تایید ناموفق بود.',
              invalidate,
            },
          )
        }
        className="flex items-center gap-1 rounded-lg px-3 py-1.5 text-small font-bold text-white disabled:opacity-60"
        style={{ backgroundColor: 'var(--state-success)' }}
      >
        {isPending('approve') ? (
          <Loader2 size={13} className="animate-spin" />
        ) : (
          <Check size={13} />
        )}
        تایید
      </button>
      <button
        type="button"
        disabled={isBusy}
        onClick={() => void reject()}
        className="flex items-center gap-1 rounded-lg px-3 py-1.5 text-small font-bold text-white disabled:opacity-60"
        style={{ backgroundColor: 'var(--color-danger)' }}
      >
        <X size={13} />
        رد
      </button>
    </div>
  )
}

/** محتوای پرداختِ یک شخص (سند: رسیدِ کارت‌به‌کارت یا اطلاعاتِ پرداختِ آنلاین). */
export function PaymentCard({ payment, currency }: { payment: PaymentDetail; currency: string }) {
  return (
    <article
      className="flex flex-col gap-4 rounded-2xl p-4"
      style={{ backgroundColor: 'var(--surface-sunken)' }}
    >
      <dl className="flex flex-col gap-2">
        <Fact label="مبلغ" value={`${formatMoney(payment.amount)} ${currency}`} strong />
        <Fact label="نوع پرداخت" value={payment.methodLabel} />
        <Fact label="پرداخت‌کننده" value={payment.payerName} />
        <Fact label="زمان پرداخت" value={payment.paidAt} />
        <Fact label="زمان ارسال رسید" value={payment.receiptUrl ? payment.sentAt : null} />
        <Fact label="تاریخ واریز روی رسید" value={payment.receiptPaidOn} />
        <Fact label="شناسه پرداخت" value={payment.trackingCode} />
        <Fact label="توضیح پرداخت‌کننده" value={payment.description} />
        <Fact label="بررسی‌کننده" value={payment.reviewedBy} />
        <Fact label="یادداشت بررسی" value={payment.reviewNote} />
        {payment.paymentTotal !== undefined && payment.paymentTotal !== payment.amount && (
          <Fact label="مبلغ کل همین تراکنش" value={formatMoney(payment.paymentTotal)} />
        )}
      </dl>

      {payment.receiptFiles.length > 0 && (
        <ul className="flex flex-wrap items-end gap-3" aria-label="فایل‌های رسید">
          {payment.receiptFiles.map((file) => (
            <li key={file.url} className="min-w-0 max-w-full">
              <a
                href={file.url}
                target="_blank"
                rel="noopener noreferrer"
                className="flex max-w-full items-center gap-1.5 text-small font-semibold underline"
                style={{ color: 'var(--color-brand-600)' }}
              >
                {file.isImage ? (
                  /* cls-safe: ظرف قدِ ثابت دارد؛ ابعادِ رسیدِ کاربر از پیش معلوم نیست */
                  <span
                    className={`block max-w-full ${payment.receiptFiles.length > 1 ? 'h-44' : 'h-72'}`}
                  >
                    <img
                      src={file.url}
                      alt={`رسید پرداخت: ${file.name}`}
                      loading="lazy"
                      className="h-full rounded-xl object-contain"
                    />
                  </span>
                ) : (
                  <>
                    <FileText size={14} className="shrink-0" />
                    <bdi className="truncate">{file.name}</bdi>
                  </>
                )}
              </a>
            </li>
          ))}
        </ul>
      )}

      <div className="flex flex-wrap items-center justify-between gap-3">
        <StatusBadge status={payment.status} label={payment.statusLabel} />
        {payment.pdfUrl && (
          <a
            href={payment.pdfUrl}
            className="text-small font-semibold underline"
            style={{ color: 'var(--color-brand-600)' }}
          >
            رسید PDF
          </a>
        )}
        {payment.canReview && (
          <ReviewButtons
            id={payment.id}
            amount={payment.amount}
            who={payment.payerName ?? 'پرداخت‌کننده'}
          />
        )}
      </div>
    </article>
  )
}
