import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { Undo2, Wallet } from 'lucide-react'
import { PageHeader } from '@/shared/ui/Card'
import { useGatewayError } from '@/shared/ui/GatewayForm'
import { ErrorState } from '@/shared/ui/PageState'
import { Pager } from '@/shared/ui/Pager'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { StatCard } from '@/shared/ui/StatCard'
import { useDocumentTitle } from '@/shared/hooks'
import { alertInfo, alertSuccess } from '@/shared/lib/alert'
import { api } from '@/shared/lib/api'
import { formatMoney } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { BillDetailModal } from './BillDetailModal'
import { MyHistory } from './MyHistory'
import { OpenBills } from './OpenBills'
import type { MyBillsResponse } from './myBill'

/** «صورت‌حساب‌های من» (۱۶/۸؛ سندِ «واحد»، مالی ۱): پرداختِ یکی، چند تا یا همه، و تاریخچه‌ی کامل. */
export function MyBillsPage() {
  useDocumentTitle('صورت‌حساب‌های من')
  const [params, setParams] = useSearchParams()
  const [page, setPage] = useState(1)
  const [detail, setDetail] = useState<number | null>(null)
  const history = params.get('view') === 'history'

  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.bills.mineOpen(page),
    queryFn: ({ signal }) => api<MyBillsResponse>(`/my-bills?state=open&page=${page}`, { signal }),
    placeholderData: keepPreviousData,
  })
  const owed = data?.refundsOwed ?? []

  /*
   * نتیجه‌ی بازگشت از درگاه با پارامتر آدرس می‌آید، نه با state ری‌اکت — چون
   * مرورگر واقعاً از دامنه‌ی بانک برگشته و هیچ state زنده‌ای نمانده.
   *
   * پیش از این هیچ‌کس این پارامتر را نمی‌خواند: کاربر پس از پرداخت آنلاین
   * فقط روی فهرست قبوض می‌افتاد بی‌هیچ پیامی و کد رهگیری‌اش را هم نمی‌دید.
   */
  useEffect(() => {
    const result = params.get('payment')
    if (!result) return

    if (result === 'success') {
      const tracking = params.get('tracking')
      void alertSuccess(
        'پرداخت با موفقیت انجام شد.',
        tracking ? `کد رهگیری: ${tracking}` : undefined,
      )
      void refetch()
    } else if (result === 'unknown') {
      /*
       * 🔴 حالتِ سوم، که پیش از R59 وجود نداشت.
       *
       * پیامِ شاخه‌ی پایین — «اگر مبلغی کسر شده طی ۷۲ ساعت برمی‌گردد» —
       * تضمینی بود که فقط وقتی درست است که بانک صریح گفته باشد «نه». اگر
       * اصلاً به بانک نرسیده باشیم، همان جمله ممکن است دروغ باشد.
       *
       * قبض در وضعیتِ در-انتظار می‌ماند و `payments:stale` آن را به
       * اپراتور نشان می‌دهد.
       */
      void alertInfo(
        'نتیجه‌ی پرداخت مشخص نشد.',
        'ارتباط با بانک قطع شد و نتیجه‌ی پرداخت هنوز مشخص نیست. ' +
          'فعلاً دوباره پرداخت نکنید؛ اگر مبلغی از حسابتان کم شده باشد، خودمان پیگیری می‌کنیم.',
      )
    } else {
      void alertInfo('پرداخت انجام نشد.', 'اگر مبلغی از حساب شما کسر شده، طی ۷۲ ساعت برمی‌گردد.')
    }

    // پاک کردن پارامترها تا رفرش صفحه پیام را دوباره نشان ندهد
    const next = new URLSearchParams(params)
    next.delete('payment')
    next.delete('tracking')
    setParams(next, { replace: true })
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [params])

  useGatewayError(params, (next) => setParams(next, { replace: true }))

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title="صورت‌حساب‌های من" />

      <nav aria-label="بخش‌های صورت‌حساب" className="flex gap-2">
        {[
          { label: 'پرداخت', view: '' },
          { label: 'تاریخچه', view: 'history' },
        ].map((tab) => {
          const active = history === (tab.view === 'history')
          return (
            <button
              key={tab.label}
              type="button"
              aria-pressed={active}
              onClick={() => setParams(tab.view ? { view: tab.view } : {}, { replace: true })}
              className="rounded-full border px-5 py-2 text-small font-bold"
              style={{
                borderColor: active ? 'var(--color-brand-500)' : 'var(--border-default)',
                backgroundColor: active ? 'var(--color-brand-500)' : 'transparent',
                color: active ? '#fff' : 'var(--text-secondary)',
              }}
            >
              {tab.label}
            </button>
          )
        })}
      </nav>

      {history ? (
        <MyHistory onDetail={setDetail} />
      ) : (
        <>
          {isLoading && <TableSkeleton rows={4} columns={4} />}
          {error && <ErrorState error={error} onRetry={() => void refetch()} />}
          {data && (
            <>
              <StatCard
                label="بدهی فعلی"
                value={formatMoney(data.totalDebt)}
                unit={data.currency}
                icon={Wallet}
                tone={data.totalDebt > 0 ? 'danger' : 'success'}
              />
              {owed.length > 0 && (
                <div
                  role="status"
                  className="flex items-start gap-2.5 rounded-xl border px-4 py-3 text-body leading-6"
                  style={{
                    borderColor: 'var(--state-info)',
                    backgroundColor: 'color-mix(in srgb, var(--state-info) 10%, transparent)',
                    color: 'var(--text-primary)',
                  }}
                >
                  <Undo2
                    size={16}
                    className="mt-1 shrink-0"
                    style={{ color: 'var(--state-info)' }}
                  />
                  <span>
                    مجتمع باید{' '}
                    <b className="tabular-nums">
                      {formatMoney(owed.reduce((sum, r) => sum + r.amount, 0))} {data.currency}
                    </b>{' '}
                    به شما برگرداند ({owed.map((r) => r.reasonLabel).join('، ')}). مدیر مجتمع آن را
                    به کارتتان واریز و ثبت می‌کند.
                  </span>
                </div>
              )}
              <OpenBills data={data} onDetail={setDetail} />
              <Pager meta={data.meta} onChange={setPage} noun="صورت‌حساب" />
            </>
          )}
        </>
      )}

      <BillDetailModal billId={detail} onClose={() => setDetail(null)} />
    </div>
  )
}
