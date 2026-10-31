import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Ban, Check, X } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { TextAreaField } from '@/shared/ui/Field'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { useApiAction } from '@/shared/hooks/useAction'
import { useDocumentTitle } from '@/shared/hooks'
import { api } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'

interface SettlementAccount {
  id: number
  complexName: string | null
  iban: string
  holderName: string
  status: 'pending' | 'active' | 'rejected' | 'suspended'
  statusLabel: string
  submittedBy: string | null
  submittedByPhone: string | null
  submittedAt: string | null
  reviewedBy: string | null
  reviewedAt: string | null
  reviewNote: string | null
}

/**
 * صفِ حساب‌های تسویه‌ی تسهیم (۲۰۲۶-۱۰-۳۱) — فقط سوپر ادمین.
 *
 * تأیید یعنی پرداختِ اینترنتیِ قبضِ آن مجتمع باز می‌شود و پولِ ساکنان مستقیم به همین شبا می‌رود. فرایندِ نهایی
 * (استعلامِ کدِ ملی و شبا، سندِ امضاشده، نهادِ تسهیم) هنوز اعلام نشده؛ تا آن زمان آن مراحل بیرون از سامانه دیده
 * می‌شوند و تصمیم و دلیلش این‌جا ثبت و در لاگِ فعالیت ماندگار می‌شود.
 */
export function SettlementAccountsPage() {
  useDocumentTitle('حساب‌های تسهیم')

  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.system.settlementAccounts(),
    queryFn: ({ signal }) =>
      api<{ data: SettlementAccount[] }>('/system/settlement-accounts', { signal }),
  })

  if (isLoading) return <TableSkeleton rows={4} columns={4} />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />

  const accounts = data?.data ?? []

  return (
    <div className="flex flex-col gap-5">
      <header>
        <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
          حساب‌های تسهیم
        </h1>
        <p className="mt-1 text-sm" style={{ color: 'var(--text-tertiary)' }}>
          شبای مدیرانِ مجتمع برای پرداختِ اینترنتیِ قبض. تأیید درگاهِ آن مجتمع را باز می‌کند؛ تعلیق
          همان لحظه می‌بندد. هر تغییرِ شبا دوباره به این صف می‌آید.
        </p>
      </header>

      {accounts.length === 0 ? (
        <EmptyState message="حسابی برای بررسی ثبت نشده است." />
      ) : (
        accounts.map((account) => <AccountCard key={account.id} account={account} />)
      )}
    </div>
  )
}

function AccountCard({ account }: { account: SettlementAccount }) {
  const { call, isPending } = useApiAction()
  const [note, setNote] = useState('')
  const busy = isPending(account.id)
  const invalidate = [queryKeys.system.settlementAccounts()]

  const decide = (action: 'approve' | 'reject' | 'suspend', success: string) =>
    void call(
      `/system/settlement-accounts/${account.id}/${action}`,
      { method: 'POST', body: { note: note.trim() || null } },
      {
        key: account.id,
        success,
        invalidate,
        ...(action === 'approve' && {
          confirm: {
            title: 'تأییدِ حسابِ تسهیم',
            text: `پرداختِ اینترنتیِ قبضِ «${account.complexName ?? ''}» باز می‌شود و به ${account.iban} می‌رود.`,
          },
        }),
      },
    )

  const reviewable = account.status === 'pending' || account.status === 'suspended'

  return (
    <Card
      title={account.complexName ?? 'مجتمعِ حذف‌شده'}
      subtitle={`${account.statusLabel} · ${account.submittedAt ?? ''}`}
    >
      <dl className="grid grid-cols-1 gap-2 text-sm sm:grid-cols-2">
        <Fact label="شبا">
          <span dir="ltr" className="font-mono">
            {account.iban}
          </span>
        </Fact>
        <Fact label="صاحبِ حساب">{account.holderName}</Fact>
        <Fact label="ثبت‌کننده">
          {[account.submittedBy, account.submittedByPhone].filter(Boolean).join(' · ') || '—'}
        </Fact>
        {account.reviewedAt && (
          <Fact label="آخرین تصمیم">
            {`${account.reviewedBy ?? ''} · ${account.reviewedAt}${account.reviewNote ? ` — ${account.reviewNote}` : ''}`}
          </Fact>
        )}
      </dl>

      {(reviewable || account.status === 'active') && (
        <div className="mt-4 flex flex-col gap-3">
          <TextAreaField
            label={account.status === 'pending' ? 'یادداشت (برای رد الزامی)' : 'دلیل'}
            rows={2}
            value={note}
            onChange={(event) => setNote(event.target.value)}
          />
          <div className="flex flex-wrap gap-2">
            {reviewable && (
              <button
                type="button"
                disabled={busy}
                onClick={() => decide('approve', 'حساب تأیید شد.')}
                className="flex items-center gap-1.5 rounded-xl px-4 py-2 text-sm font-bold text-white disabled:opacity-60"
                style={{ backgroundColor: 'var(--color-brand-500)' }}
              >
                <Check size={15} />
                {account.status === 'suspended' ? 'بازگشایی' : 'تأیید'}
              </button>
            )}
            {account.status === 'pending' && (
              <button
                type="button"
                disabled={busy}
                onClick={() => decide('reject', 'حساب رد شد.')}
                className="flex items-center gap-1.5 rounded-xl border px-4 py-2 text-sm font-bold disabled:opacity-60"
                style={{ borderColor: 'var(--border-default)', color: 'var(--color-danger)' }}
              >
                <X size={15} />
                رد
              </button>
            )}
            {account.status === 'active' && (
              <button
                type="button"
                disabled={busy}
                onClick={() => decide('suspend', 'حساب معلق شد.')}
                className="flex items-center gap-1.5 rounded-xl border px-4 py-2 text-sm font-bold disabled:opacity-60"
                style={{ borderColor: 'var(--border-default)', color: 'var(--color-danger)' }}
              >
                <Ban size={15} />
                تعلیق
              </button>
            )}
          </div>
        </div>
      )}
    </Card>
  )
}

function Fact({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div>
      <dt className="text-xs" style={{ color: 'var(--text-tertiary)' }}>
        {label}
      </dt>
      <dd style={{ color: 'var(--text-primary)' }}>{children}</dd>
    </div>
  )
}
