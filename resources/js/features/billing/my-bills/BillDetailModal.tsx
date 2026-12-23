import { useQuery } from '@tanstack/react-query'
import { FileText } from 'lucide-react'
import { Modal } from '@/shared/ui/Modal'
import { ErrorState, InlineSpinner } from '@/shared/ui/PageState'
import { api } from '@/shared/lib/api'
import { formatMoney } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { Fact, StatusBadge } from '../billParts'
import type { MyBill } from './myBill'

interface BillDetail extends MyBill {
  penaltyLabel: string | null
  splitLabel: string | null
  files: { id: number; name: string; url: string }[]
  breakdown: { label: string; amount: number }[]
  payments: {
    id: number
    amount: number
    method: string | null
    status: string
    statusLabel: string
    paidAt: string | null
  }[]
}

/** جزئیاتِ یک صورت‌حساب: شرح و فایل‌های مدیر، مبنای سهم، جریمه و پرداخت‌های خودش */
export function BillDetailModal({
  billId,
  onClose,
}: {
  billId: number | null
  onClose: () => void
}) {
  const { data, error, refetch } = useQuery({
    queryKey: queryKeys.bills.myDetail(billId ?? 0),
    queryFn: ({ signal }) => api<{ bill: BillDetail }>(`/my-bills/${billId}`, { signal }),
    enabled: billId !== null,
  })
  const bill = data?.bill

  return (
    <Modal
      open={billId !== null}
      title={bill ? `${bill.name} ${bill.periodLabel}` : 'جزئیات قبض'}
      onClose={onClose}
    >
      {error ? (
        <ErrorState error={error} onRetry={() => void refetch()} />
      ) : !bill ? (
        <InlineSpinner />
      ) : (
        <div className="flex flex-col gap-5">
          {bill.description && (
            <p
              className="whitespace-pre-line text-small leading-7"
              style={{ color: 'var(--text-secondary)' }}
            >
              {bill.description}
            </p>
          )}

          {bill.files.length > 0 && (
            <ul className="flex flex-col gap-2 text-small">
              {bill.files.map((file) => (
                <li key={file.id}>
                  <a
                    href={file.url}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="flex items-center gap-1.5 underline"
                    style={{ color: 'var(--color-brand-600)' }}
                  >
                    <FileText size={14} />
                    {file.name}
                  </a>
                </li>
              ))}
            </ul>
          )}

          <dl className="flex flex-col gap-2">
            <Fact label="روش تقسیم" value={bill.splitLabel} />
            {bill.breakdown.map((row, index) => (
              <Fact key={index} label={row.label} value={formatMoney(row.amount)} />
            ))}
            <Fact
              label="جریمه‌ی دیرکرد"
              value={bill.penaltyAmount > 0 ? formatMoney(bill.penaltyAmount) : null}
            />
            <Fact label="شرط جریمه" value={bill.penaltyLabel} />
            <Fact label="جمع" value={formatMoney(bill.totalAmount)} strong />
            <Fact label="تاریخ صدور" value={bill.issuedAt} />
            <Fact label="مهلت پرداخت" value={bill.dueDate} />
          </dl>

          <section>
            <h3 className="mb-2 text-body font-bold" style={{ color: 'var(--text-primary)' }}>
              پرداخت‌ها
            </h3>
            {bill.payments.length === 0 ? (
              <p className="text-small" style={{ color: 'var(--text-tertiary)' }}>
                هنوز پرداختی ثبت نشده است.
              </p>
            ) : (
              <ul className="flex flex-col gap-1">
                {bill.payments.map((payment) => (
                  <li
                    key={payment.id}
                    className="flex items-center justify-between gap-3 rounded-lg px-3 py-2 text-small"
                    style={{
                      backgroundColor: 'var(--surface-sunken)',
                      color: 'var(--text-secondary)',
                    }}
                  >
                    <span>{[payment.paidAt, payment.method].filter(Boolean).join(' · ')}</span>
                    <span className="flex items-center gap-2">
                      <StatusBadge status={payment.status} label={payment.statusLabel} />
                      <b className="tabular-nums" style={{ color: 'var(--text-primary)' }}>
                        {formatMoney(payment.amount)}
                      </b>
                    </span>
                  </li>
                ))}
              </ul>
            )}
          </section>
        </div>
      )}
    </Modal>
  )
}
