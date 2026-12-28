import { useState } from 'react'
import { Link } from 'react-router-dom'
import { motion } from 'framer-motion'
import { Upload } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { GatewayForm } from '@/shared/ui/GatewayForm'
import { EmptyState } from '@/shared/ui/PageState'
import { formatMoney, formatNumber } from '@/shared/lib/format'
import { StatusBadge } from '../billParts'
import type { MyBillsResponse } from './myBill'

/**
 * صورت‌حساب‌های باز (سندِ «واحد»، مالی ۱): یکی، چند تا یا همه را انتخاب و یک‌جا اینترنتی پرداخت می‌کند؛ کارت‌به‌کارت با
 * رسید برای هر قبض جداست، چون مدیر هر رسید را جدا تأیید می‌کند.
 */
export function OpenBills({
  data,
  onDetail,
}: {
  data: MyBillsResponse
  onDetail: (id: number) => void
}) {
  const [picked, setPicked] = useState<number[]>([])
  // رسیدِ در انتظار را دوباره نپردازد
  const payable = data.data.filter((bill) => !bill.receiptWaiting)
  const selected = payable.filter((bill) => picked.includes(bill.id))
  const all = payable.length > 0 && selected.length === payable.length
  const total = selected.reduce((sum, bill) => sum + bill.remaining, 0)

  if (data.data.length === 0) {
    return (
      <Card>
        <EmptyState
          message="صورت‌حساب پرداخت‌نشده‌ای ندارید."
          hint="قبض‌های جدید مدیر همین‌جا می‌آید."
        />
      </Card>
    )
  }

  return (
    <div className="flex flex-col gap-3">
      {data.onlineEnabled && payable.length > 1 && (
        <label
          className="flex items-center gap-2 text-small font-semibold"
          style={{ color: 'var(--text-secondary)' }}
        >
          <input
            type="checkbox"
            className="h-4 w-4"
            checked={all}
            onChange={() => setPicked(all ? [] : payable.map((bill) => bill.id))}
          />
          انتخاب همه
        </label>
      )}

      <ul className="flex flex-col gap-3">
        {data.data.map((bill, index) => (
          <motion.li
            key={bill.id}
            initial={{ opacity: 0, y: 10 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.3, delay: Math.min(index * 0.04, 0.3) }}
            className="flex flex-wrap items-center gap-4 rounded-2xl border p-4 sm:p-5"
            style={{
              borderColor: picked.includes(bill.id)
                ? 'var(--color-brand-500)'
                : 'var(--border-subtle)',
              backgroundColor: 'var(--surface-base)',
            }}
          >
            {data.onlineEnabled && !bill.receiptWaiting && (
              <input
                type="checkbox"
                className="h-5 w-5 shrink-0"
                aria-label={`انتخاب ${bill.name} ${bill.periodLabel}`}
                checked={picked.includes(bill.id)}
                onChange={(event) =>
                  setPicked(
                    event.target.checked
                      ? [...picked, bill.id]
                      : picked.filter((id) => id !== bill.id),
                  )
                }
              />
            )}
            <div className="min-w-0 flex-1 basis-48">
              <h2 className="text-reading font-bold" style={{ color: 'var(--text-primary)' }}>
                {bill.name}
              </h2>
              <p className="mt-0.5 text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                {bill.periodLabel} · {bill.unitLabel}
                {bill.dueDate && ` · مهلت ${bill.dueDate}`}
              </p>
              <div className="mt-2 flex flex-wrap items-center gap-2">
                {bill.receiptWaiting ? (
                  <StatusBadge status="pending" label="رسید در انتظار تایید مدیر" />
                ) : bill.isOverdue ? (
                  <StatusBadge status="unpaid" label="مهلت گذشته" />
                ) : (
                  <StatusBadge status={bill.status} label={bill.statusLabel} />
                )}
                <button
                  type="button"
                  onClick={() => onDetail(bill.id)}
                  className="text-small font-semibold underline"
                  style={{ color: 'var(--color-brand-600)' }}
                >
                  جزئیات
                </button>
              </div>
            </div>
            <div className="text-end">
              <p
                className="text-reading font-extrabold tabular-nums"
                style={{ color: 'var(--text-primary)' }}
              >
                {formatMoney(bill.remaining)}{' '}
                <span className="text-tiny font-normal">{data.currency}</span>
              </p>
              {bill.penaltyAmount > 0 && (
                <p className="mt-0.5 text-tiny" style={{ color: 'var(--color-danger)' }}>
                  با {formatMoney(bill.penaltyAmount)} جریمه‌ی دیرکرد
                </p>
              )}
              {!bill.receiptWaiting && (
                <Link
                  to={bill.payPath}
                  className="mt-2 inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-small font-semibold"
                  style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
                >
                  <Upload size={13} />
                  پرداخت یا ارسال رسید
                </Link>
              )}
            </div>
          </motion.li>
        ))}
      </ul>

      {selected.length > 0 && (
        <div
          data-money-flow
          className="sticky bottom-3 z-10 flex flex-wrap items-center justify-between gap-3 rounded-2xl border p-4 shadow-lg"
          style={{ borderColor: 'var(--border-default)', backgroundColor: 'var(--surface-raised)' }}
        >
          <p role="status" className="text-small" style={{ color: 'var(--text-secondary)' }}>
            {formatNumber(selected.length)} صورت‌حساب، جمعاً{' '}
            <b className="text-reading tabular-nums" style={{ color: 'var(--text-primary)' }}>
              {formatMoney(total)} {data.currency}
            </b>
          </p>
          <GatewayForm
            action="/pay/online"
            billIds={selected.map((bill) => bill.id)}
            label="پرداخت آنلاین"
          />
        </div>
      )}
    </div>
  )
}
