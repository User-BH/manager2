import { useEffect, useRef, useState } from 'react'
import { useLocation } from 'react-router-dom'
import { motion } from 'framer-motion'
import { Ban, Plus, TrendingDown, TrendingUp, Wallet, Split } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { StatCard } from '@/shared/ui/StatCard'
import { Modal } from '@/shared/ui/Modal'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { DashboardSkeleton } from '@/shared/ui/Skeleton'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { ExportBar } from '@/shared/ui/ExportBar'
import { useAuthStore } from '@/shared/stores/authStore'
import { PendingExpensesCard } from './PendingExpensesCard'
import { ExpenseForm } from './ExpenseForm'
import { IncomeForm } from './IncomeForm'
import { VisibilityCard, type FinanceVisibility } from './VisibilityCard'
import type { Option } from './financeFormParts'
import { api } from '@/shared/lib/api'
import { alertError, promptText, toastSuccess } from '@/shared/lib/alert'
import { formatMoney } from '@/shared/lib/format'
import { useEntitlement } from '@/shared/layout/DashboardGuards'

interface FinanceResponse {
  period: string
  periodLabel: string
  periods: Option[]
  currency: string
  expenseTotal: number
  incomeTotal: number
  expenses: {
    id: number
    title: string
    amount: number
    categoryLabel: string
    splitLabel: string | null
    isDistributed: boolean
    description: string | null
    spendDate: string | null
  }[]
  incomes: {
    id: number
    title: string
    amount: number
    source: string | null
    typeLabel?: string | null
    receivedDate: string | null
  }[]
  splitMethods: Option[]
  categories: Option[]
  /** ۱۴/۲: نوعِ هزینه */
  expenseTypes?: Option[]
  /** ۱۴/۳: نوعِ درآمد و سیاستِ نمایش به ساکنان */
  incomeTypes?: Option[]
  visibility?: FinanceVisibility
  visibilityLevels?: Option[]
}

export function FinancePage() {
  const [period, setPeriod] = useState('')
  const [adding, setAdding] = useState<'expense' | 'income' | null>(null)
  // ۱۴/۱: ثبت و مدیریتِ درآمد مالِ پلنِ حرفه‌ای؛ درآمدهای ثبت‌شده همچنان دیده می‌شوند
  const incomesEntitled = useEntitlement('incomes')
  const queryClient = useQueryClient()
  // ابطالِ هزینه و درآمد (۱۴/۳) و سیاستِ نمایش با مدیرِ اصلی: اثرِ مالیِ ثبت‌شده را مدیرِ فرعی برنمی‌گرداند
  const isPrimary = useAuthStore(
    (state) => state.user?.isSuperAdmin || state.user?.isPrimaryManager !== false,
  )

  useDocumentTitle('هزینه‌ها و درآمدها')

  /*
   * ۱۶/۱: منوی سند «هزینه‌ها» و «درآمدها» را دو آیتم دارد؛ تا جداشدنِ دو صفحه (فاز ۹) `/incomes` همین صفحه است که تا
   * کارتِ درآمدها می‌رود — دو آیتم با یک نشانی هر دو «فعال» می‌شدند.
   */
  const { pathname } = useLocation()
  const incomesRef = useRef<HTMLDivElement>(null)

  const query = period ? `/finance?period=${encodeURIComponent(period)}` : '/finance'
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.finance.summary({ period }),
    queryFn: ({ signal }) => api<FinanceResponse>(query, { signal }),
  })

  useEffect(() => {
    if (pathname === '/incomes' && data) incomesRef.current?.scrollIntoView({ block: 'start' })
  }, [pathname, data])

  /** ۱۴/۳: هزینه و درآمدِ ثبت‌شده حذف نمی‌شود — با دلیل ابطال می‌شود و ردش در گزارش‌ها می‌ماند */
  async function voidRow(kind: 'expenses' | 'incomes', id: number) {
    const reason = await promptText({
      title: kind === 'expenses' ? 'ابطالِ این هزینه' : 'ابطالِ این درآمد',
      text: 'ردیف حذف نمی‌شود؛ از جمع‌ها و صندوق بیرون می‌رود و دلیلش ثبت می‌ماند.',
      placeholder: 'دلیلِ ابطال',
      confirmLabel: 'ابطال کن',
      required: true,
    })
    if (reason === null) return

    try {
      const res = await api<{ message: string }>(`/finance/${kind}/${id}/void`, {
        method: 'POST',
        body: { reason },
      })
      toastSuccess(res.message)
      void queryClient.invalidateQueries({ queryKey: queryKeys.finance.all() })
    } catch (error) {
      alertError(error, 'ابطال ممکن نشد.')
    }
  }

  return (
    <div className="print-area flex flex-col gap-5">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
            هزینه‌ها و درآمدها
          </h1>
          <p className="mt-1 text-[13px]" style={{ color: 'var(--text-tertiary)' }}>
            {data ? data.periodLabel : 'در حال بارگذاری…'}
          </p>
        </div>

        {/* خروجی PDF و چاپ (R28) — گزارش همان اعدادِ روی صفحه را دارد */}
        {data && (
          <ExportBar
            links={[
              {
                label: 'گزارش مالی (PDF)',
                href: `/reports/financial.pdf?period=${encodeURIComponent(data.period)}`,
              },
            ]}
          />
        )}

        {/* همیشه رندر می‌شود، پیش از داده غیرفعال — بی‌پرشِ سرصفحه (مرحلهٔ ۷ · فاز ۳) */}
        <select
          value={data?.period ?? ''}
          onChange={(e) => setPeriod(e.target.value)}
          disabled={!data}
          aria-label="دوره"
          className="field rounded-xl px-3 py-2.5 text-[13px]"
        >
          {data ? (
            data.periods.map((p) => (
              <option key={p.value} value={p.value}>
                {p.label}
              </option>
            ))
          ) : (
            <option value="">دوره…</option>
          )}
        </select>
      </header>

      <PendingExpensesCard
        onDecided={() => {
          void refetch()
          void queryClient.invalidateQueries({ queryKey: queryKeys.finance.all() })
        }}
      />

      {isLoading && <DashboardSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {data && !isLoading && (
        <>
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <StatCard
              label="کل هزینه"
              value={formatMoney(data.expenseTotal)}
              unit={data.currency}
              icon={TrendingDown}
              tone="warning"
            />
            <StatCard
              label="کل درآمد"
              value={formatMoney(data.incomeTotal)}
              unit={data.currency}
              icon={TrendingUp}
              tone="success"
              delay={0.05}
            />
            <StatCard
              label="تراز دوره"
              value={formatMoney(data.incomeTotal - data.expenseTotal)}
              unit={data.currency}
              icon={Wallet}
              tone={data.incomeTotal - data.expenseTotal >= 0 ? 'brand' : 'danger'}
              delay={0.1}
            />
          </div>

          <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
            <Card
              title="هزینه‌ها"
              delay={0.15}
              actions={
                <button
                  onClick={() => setAdding('expense')}
                  className="flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold text-white"
                  style={{ backgroundColor: 'var(--color-accent-500)' }}
                >
                  <Plus size={14} />
                  هزینه جدید
                </button>
              }
            >
              {data.expenses.length === 0 ? (
                <EmptyState message="هزینه‌ای برای این دوره ثبت نشده است." />
              ) : (
                <ul className="flex flex-col gap-2">
                  {data.expenses.map((expense, index) => (
                    <motion.li
                      key={expense.id}
                      initial={{ opacity: 0, y: 6 }}
                      animate={{ opacity: 1, y: 0 }}
                      transition={{ duration: 0.25, delay: Math.min(index * 0.03, 0.25) }}
                      className="flex items-start justify-between gap-3 rounded-xl px-3.5 py-3"
                      style={{ backgroundColor: 'var(--surface-sunken)' }}
                    >
                      <div className="min-w-0">
                        <p
                          className="truncate text-[13px] font-semibold"
                          style={{ color: 'var(--text-primary)' }}
                        >
                          {expense.title}
                        </p>
                        <p
                          className="mt-0.5 flex flex-wrap items-center gap-1.5 text-[11px]"
                          style={{ color: 'var(--text-tertiary)' }}
                        >
                          <span>{expense.categoryLabel}</span>
                          {expense.spendDate && <span>· {expense.spendDate}</span>}
                          {expense.isDistributed && expense.splitLabel && (
                            <span
                              className="flex items-center gap-1 rounded-full px-2 py-0.5"
                              style={{
                                backgroundColor:
                                  'color-mix(in srgb, var(--color-brand-500) 13%, transparent)',
                                color: 'var(--color-brand-600)',
                              }}
                            >
                              <Split size={9} />
                              {expense.splitLabel}
                            </span>
                          )}
                        </p>
                      </div>

                      <div className="flex shrink-0 items-center gap-2">
                        <span
                          className="tabular-nums text-[13px] font-bold"
                          style={{ color: 'var(--color-accent-600)' }}
                        >
                          {formatMoney(expense.amount)}
                        </span>
                        {isPrimary && (
                          <button
                            onClick={() => voidRow('expenses', expense.id)}
                            aria-label={`ابطال ${expense.title}`}
                            className="flex h-7 w-7 items-center justify-center rounded-lg"
                            style={{ color: 'var(--color-danger)' }}
                          >
                            <Ban size={14} />
                          </button>
                        )}
                      </div>
                    </motion.li>
                  ))}
                </ul>
              )}
            </Card>

            <div ref={incomesRef} id="incomes" className="scroll-mt-20" />
            <Card
              title="درآمدها"
              delay={0.2}
              actions={
                incomesEntitled && (
                  <button
                    onClick={() => setAdding('income')}
                    className="flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold text-white"
                    style={{ backgroundColor: 'var(--color-brand-500)' }}
                  >
                    <Plus size={14} />
                    درآمد جدید
                  </button>
                )
              }
            >
              {data.incomes.length === 0 ? (
                <EmptyState message="درآمدی برای این دوره ثبت نشده است." />
              ) : (
                <ul className="flex flex-col gap-2">
                  {data.incomes.map((income, index) => (
                    <motion.li
                      key={income.id}
                      initial={{ opacity: 0, y: 6 }}
                      animate={{ opacity: 1, y: 0 }}
                      transition={{ duration: 0.25, delay: Math.min(index * 0.03, 0.25) }}
                      className="flex items-start justify-between gap-3 rounded-xl px-3.5 py-3"
                      style={{ backgroundColor: 'var(--surface-sunken)' }}
                    >
                      <div className="min-w-0">
                        <p
                          className="truncate text-[13px] font-semibold"
                          style={{ color: 'var(--text-primary)' }}
                        >
                          {income.title}
                        </p>
                        <p className="mt-0.5 text-[11px]" style={{ color: 'var(--text-tertiary)' }}>
                          {income.typeLabel ? `${income.typeLabel} · ` : ''}
                          {income.source ?? 'بدون منبع'}
                          {income.receivedDate && ` · ${income.receivedDate}`}
                        </p>
                      </div>

                      <div className="flex shrink-0 items-center gap-2">
                        <span
                          className="tabular-nums text-[13px] font-bold"
                          style={{ color: 'var(--state-success)' }}
                        >
                          {formatMoney(income.amount)}
                        </span>
                        {isPrimary && (
                          <button
                            onClick={() => voidRow('incomes', income.id)}
                            aria-label={`ابطال ${income.title}`}
                            className="flex h-7 w-7 items-center justify-center rounded-lg"
                            style={{ color: 'var(--color-danger)' }}
                          >
                            <Ban size={14} />
                          </button>
                        )}
                      </div>
                    </motion.li>
                  ))}
                </ul>
              )}
            </Card>
          </div>

          {isPrimary && data.visibility && data.visibilityLevels && (
            <VisibilityCard
              initial={data.visibility}
              levels={data.visibilityLevels}
              onSaved={() => void refetch()}
            />
          )}
        </>
      )}

      <Modal
        open={adding !== null}
        title={adding === 'expense' ? 'هزینه جدید' : 'درآمد جدید'}
        onClose={() => setAdding(null)}
      >
        {data && adding === 'expense' && (
          <ExpenseForm
            period={data.period}
            categories={data.categories}
            splitMethods={data.splitMethods}
            expenseTypes={data.expenseTypes ?? []}
            onSaved={() => {
              setAdding(null)
              void refetch()
            }}
            onCancel={() => setAdding(null)}
          />
        )}
        {data && adding === 'income' && (
          <IncomeForm
            period={data.period}
            incomeTypes={data.incomeTypes ?? []}
            onSaved={() => {
              setAdding(null)
              void refetch()
            }}
            onCancel={() => setAdding(null)}
          />
        )}
      </Modal>
    </div>
  )
}
