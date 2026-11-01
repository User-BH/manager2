import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, Landmark, Plus, Undo2, X } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { StatCard } from '@/shared/ui/StatCard'
import { Modal } from '@/shared/ui/Modal'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { DashboardSkeleton } from '@/shared/ui/Skeleton'
import { queryKeys } from '@/shared/lib/queryKeys'
import { api } from '@/shared/lib/api'
import { alertError, confirmAction, promptText, toastSuccess } from '@/shared/lib/alert'
import { formatMoney } from '@/shared/lib/format'
import { useDocumentTitle } from '@/shared/hooks'
import { useAuthStore } from '@/shared/stores/authStore'
import { useEntitlement, UpgradeNotice } from '@/shared/layout/DashboardGuards'
import { FundEntryForm } from './FundEntryForm'

interface Entry {
  id: number
  kindLabel: string
  direction: 'in' | 'out'
  amount: number
  occurredOn: string
  reason: string
  reference: string | null
  statusLabel: string
  requestedBy: string | null
  decisionNote: string | null
  reversible: boolean
}

interface FundResponse {
  balance: number
  currency: string
  canDecide: boolean
  hasOpening: boolean
  statement: {
    opening: number
    closing: number
    totalIn: number
    totalOut: number
    truncated: boolean
    lines: {
      key: string
      at: string
      direction: 'in' | 'out'
      amount: number
      label: string
      reference: string | null
      balance: number
    }[]
  }
  pending: Entry[]
  manual: Entry[]
}

/**
 * صندوقِ ساختمان (۱۴/۳؛ سندِ مدیر ۱۳): موجودیِ امروز، صورت‌حسابِ ۳۰ روزِ اخیر با مانده‌ی هر ردیف، برداشت‌های در انتظارِ
 * تأیید و ردیف‌های دستی. موجودی از دفترِ سرور می‌آید (پرداخت‌ها، درآمدها، هزینه‌های تأییدشده، بازپرداخت‌ها و ردیف‌های
 * دستی)؛ این صفحه چیزی جمع نمی‌زند.
 */
export function FundPage() {
  useDocumentTitle('صندوق ساختمان')
  const entitled = useEntitlement('building_fund')
  const isManager = useAuthStore((s) => s.user?.role === 'complex_admin')
  const [adding, setAdding] = useState(false)
  const queryClient = useQueryClient()

  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.fund.summary(),
    queryFn: ({ signal }) => api<FundResponse>('/fund', { signal }),
    enabled: entitled,
  })

  const refresh = () => void queryClient.invalidateQueries({ queryKey: queryKeys.fund.all() })

  async function decide(entry: Entry, approve: boolean) {
    let note: string | null = null
    if (approve) {
      const ok = await confirmAction({
        title: 'برداشت تأیید شود؟',
        text: `${formatMoney(entry.amount)} از صندوق کم می‌شود.`,
        confirmLabel: 'تأیید',
      })
      if (!ok) return
    } else {
      note = await promptText({ title: 'دلیلِ رد', confirmLabel: 'رد کن', required: true })
      if (note === null) return
    }
    try {
      const res = await api<{ message: string }>(`/fund/entries/${entry.id}/decide`, {
        method: 'POST',
        body: { approve, note },
      })
      toastSuccess(res.message)
      refresh()
    } catch (err) {
      alertError(err, 'ثبتِ تصمیم ممکن نشد.')
    }
  }

  async function reverse(entry: Entry) {
    const reason = await promptText({
      title: 'برگشتِ این ردیف',
      text: 'ردیفی هم‌مبلغ و در جهتِ مخالف ثبت می‌شود؛ ردیفِ اصلی حذف نمی‌شود.',
      placeholder: 'دلیلِ برگشت',
      confirmLabel: 'ثبتِ برگشت',
      required: true,
    })
    if (reason === null) return
    try {
      const res = await api<{ message: string }>(`/fund/entries/${entry.id}/reverse`, {
        method: 'POST',
        body: { reason },
      })
      toastSuccess(res.message)
      refresh()
    } catch (err) {
      alertError(err, 'ثبتِ برگشت ممکن نشد.')
    }
  }

  if (!entitled) {
    return (
      <div className="flex flex-col gap-5">
        <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
          صندوق ساختمان
        </h1>
        <UpgradeNotice feature="building_fund" label="صندوقِ ساختمان" canUpgrade={isManager} />
      </div>
    )
  }

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
          صندوق ساختمان
        </h1>
        <button
          onClick={() => setAdding(true)}
          disabled={!data}
          className="flex items-center gap-1.5 rounded-lg px-3 py-2 text-xs font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          <Plus size={14} />
          ردیفِ تازه
        </button>
      </header>

      {isLoading && <DashboardSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {data && (
        <>
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <StatCard
              label="موجودیِ امروز"
              value={formatMoney(data.balance)}
              unit={data.currency}
              icon={Landmark}
              tone={data.balance >= 0 ? 'brand' : 'danger'}
            />
            <StatCard
              label="ورودیِ ۳۰ روز"
              value={formatMoney(data.statement.totalIn)}
              unit={data.currency}
              icon={Landmark}
              tone="success"
              delay={0.05}
            />
            <StatCard
              label="خروجیِ ۳۰ روز"
              value={formatMoney(data.statement.totalOut)}
              unit={data.currency}
              icon={Landmark}
              tone="warning"
              delay={0.1}
            />
          </div>

          {data.pending.length > 0 && (
            <Card title="برداشت‌های در انتظارِ تأیید">
              <ul className="flex flex-col gap-2">
                {data.pending.map((entry) => (
                  <li
                    key={entry.id}
                    className="flex flex-wrap items-center justify-between gap-3 rounded-xl px-3.5 py-3"
                    style={{ backgroundColor: 'var(--surface-sunken)' }}
                  >
                    <div className="min-w-0 text-body" style={{ color: 'var(--text-primary)' }}>
                      <p className="font-semibold">{entry.reason}</p>
                      <p className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                        {entry.occurredOn}
                        {entry.requestedBy && ` · ${entry.requestedBy}`}
                      </p>
                    </div>
                    <div className="flex items-center gap-2">
                      <span className="tabular-nums text-body font-bold">
                        {formatMoney(entry.amount)}
                      </span>
                      {data.canDecide && (
                        <>
                          <button
                            onClick={() => decide(entry, true)}
                            aria-label={`تأیید ${entry.reason}`}
                            className="flex h-7 w-7 items-center justify-center rounded-lg"
                            style={{ color: 'var(--state-success)' }}
                          >
                            <Check size={15} />
                          </button>
                          <button
                            onClick={() => decide(entry, false)}
                            aria-label={`رد ${entry.reason}`}
                            className="flex h-7 w-7 items-center justify-center rounded-lg"
                            style={{ color: 'var(--color-danger)' }}
                          >
                            <X size={15} />
                          </button>
                        </>
                      )}
                    </div>
                  </li>
                ))}
              </ul>
            </Card>
          )}

          <Card title="صورت‌حسابِ ۳۰ روزِ اخیر">
            <p className="mb-3 text-small" style={{ color: 'var(--text-tertiary)' }}>
              مانده‌ی آغاز: {formatMoney(data.statement.opening)} · مانده‌ی پایان:{' '}
              {formatMoney(data.statement.closing)} {data.currency}
            </p>
            {data.statement.lines.length === 0 ? (
              <EmptyState message="در این بازه گردشی نیست." />
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-small" style={{ color: 'var(--text-primary)' }}>
                  <thead>
                    <tr style={{ color: 'var(--text-tertiary)' }}>
                      <th className="px-2 py-2 text-start">تاریخ</th>
                      <th className="px-2 py-2 text-start">شرح</th>
                      <th className="px-2 py-2 text-start">ورودی</th>
                      <th className="px-2 py-2 text-start">خروجی</th>
                      <th className="px-2 py-2 text-start">مانده</th>
                    </tr>
                  </thead>
                  <tbody>
                    {data.statement.lines.map((line) => (
                      <tr
                        key={line.key}
                        className="border-t"
                        style={{ borderColor: 'var(--border-subtle)' }}
                      >
                        <td className="whitespace-nowrap px-2 py-2">{line.at}</td>
                        <td className="px-2 py-2">{line.label}</td>
                        <td className="tabular-nums px-2 py-2">
                          {line.direction === 'in' ? formatMoney(line.amount) : ''}
                        </td>
                        <td className="tabular-nums px-2 py-2">
                          {line.direction === 'out' ? formatMoney(line.amount) : ''}
                        </td>
                        <td className="tabular-nums px-2 py-2">{formatMoney(line.balance)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </Card>

          <Card title="ردیف‌های دستی">
            {data.manual.length === 0 ? (
              <EmptyState message="ردیفِ دستی‌ای ثبت نشده است." />
            ) : (
              <ul className="flex flex-col gap-2">
                {data.manual.map((entry) => (
                  <li
                    key={entry.id}
                    className="flex flex-wrap items-center justify-between gap-3 rounded-xl px-3.5 py-3"
                    style={{ backgroundColor: 'var(--surface-sunken)' }}
                  >
                    <div className="min-w-0 text-body" style={{ color: 'var(--text-primary)' }}>
                      <p className="font-semibold">
                        {entry.kindLabel} · {entry.reason}
                      </p>
                      <p className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                        {entry.occurredOn} · {entry.statusLabel}
                        {entry.decisionNote && ` · ${entry.decisionNote}`}
                      </p>
                    </div>
                    <div className="flex items-center gap-2">
                      <span className="tabular-nums text-body font-bold">
                        {entry.direction === 'out' ? '−' : '+'}
                        {formatMoney(entry.amount)}
                      </span>
                      {data.canDecide && entry.reversible && (
                        <button
                          onClick={() => reverse(entry)}
                          aria-label={`برگشت ${entry.reason}`}
                          className="flex h-7 w-7 items-center justify-center rounded-lg"
                          style={{ color: 'var(--color-danger)' }}
                        >
                          <Undo2 size={14} />
                        </button>
                      )}
                    </div>
                  </li>
                ))}
              </ul>
            )}
          </Card>
        </>
      )}

      <Modal open={adding} title="ردیفِ تازه‌ی صندوق" onClose={() => setAdding(false)}>
        {data && adding && (
          <FundEntryForm
            isPrimary={data.canDecide}
            hasOpening={data.hasOpening}
            onSaved={(message) => {
              setAdding(false)
              toastSuccess(message)
              refresh()
            }}
            onCancel={() => setAdding(false)}
          />
        )}
      </Modal>
    </div>
  )
}
