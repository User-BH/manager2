import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Banknote, Hash, History, Pencil, Plus, Receipt, Trash2 } from 'lucide-react'
import { Card, ListEnd, PageHeader } from '@/shared/ui/Card'
import { HistoryCard } from '@/shared/ui/DocumentUi'
import { CheckField, SelectField } from '@/shared/ui/Field'
import { Modal } from '@/shared/ui/Modal'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { SearchInput } from '@/shared/ui/SearchInput'
import { DashboardSkeleton } from '@/shared/ui/Skeleton'
import { StatCard } from '@/shared/ui/StatCard'
import { useDocumentTitle } from '@/shared/hooks'
import { useApiAction } from '@/shared/hooks/useAction'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { UpgradeNotice, useEntitlement } from '@/shared/layout/DashboardGuards'
import { promptText } from '@/shared/lib/alert'
import { api } from '@/shared/lib/api'
import { formatMoney, formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { MonthField, currentPeriod } from '../billParts'
import { MonthBars, TypeDonut } from './LedgerCharts'
import { LedgerForm } from './LedgerForm'
import { LEDGER_TEXT, type LedgerEntry, type LedgerKind, type LedgerPageData } from './ledgerData'

export const ExpensesPage = () => <Gate kind="expenses" />
export const IncomesPage = () => <Gate kind="incomes" />
/** دفترِ خودِ واحد: جدا از مالِ مدیر و فقط برای صاحبش (سندِ «تجاری - واحد»، مالی ۴ و ۵) */
export const MyExpensesPage = () => <Gate kind="expenses" mine />
export const MyIncomesPage = () => <Gate kind="incomes" mine />

function Gate({ kind, mine = false }: { kind: LedgerKind; mine?: boolean }) {
  const text = LEDGER_TEXT[kind]
  useDocumentTitle(text.title)
  if (!useEntitlement(kind))
    return <UpgradeNotice feature={kind} label={text.title} canUpgrade={!mine} />
  return <Ledger kind={kind} mine={mine} />
}

type Dialog = { mode: 'form'; entry?: LedgerEntry } | { mode: 'history'; entry: LedgerEntry }

function Ledger({ kind, mine }: { kind: LedgerKind; mine: boolean }) {
  const text = LEDGER_TEXT[kind]
  // نتیجه‌ی جستجوی بالای صفحه با `?q=` می‌آید و ماهش معلوم نیست
  const [initial] = useState(useSearchParams()[0].get('q') ?? '')
  const [q, setQ] = useState(initial)
  const [allMonths, setAllMonths] = useState(initial !== '')
  const [period, setPeriod] = useState(currentPeriod)
  const [type, setType] = useState('')
  const [removed, setRemoved] = useState(false)
  const [dialog, setDialog] = useState<Dialog | null>(null)
  const { call, isBusy } = useApiAction()

  const params = new URLSearchParams({
    ...(allMonths ? {} : { period }),
    ...(q ? { q } : {}),
    ...(type ? { type } : {}),
    ...(removed ? { removed: '1' } : {}),
  }).toString()
  const list = useInfiniteList<LedgerEntry, LedgerPageData>(
    queryKeys.ledger.list(kind, mine, params),
    (page, signal) =>
      mine
        ? api<LedgerPageData>(`/my-ledger/${kind}?page=${page}&${params}`, { signal })
        : api<LedgerPageData>(`/ledger/${kind}?page=${page}&${params}`, { signal }),
    (row) => row.id,
  )
  const summary = list.first?.summary
  const currency = list.first?.currency ?? ''

  async function remove(entry: LedgerEntry) {
    const reason = await promptText({
      title: `حذفِ «${entry.title}»`,
      text: 'از جمع‌ها و گزارش‌ها بیرون می‌رود و با همین دلیل در «حذف‌شده‌ها» می‌ماند.',
      placeholder: 'دلیل حذف',
      confirmLabel: 'حذف',
      required: true,
    })
    if (reason === null) return
    await call(
      mine ? `/my-ledger/${kind}/${entry.id}` : `/ledger/${kind}/${entry.id}`,
      { method: 'DELETE', body: { reason } },
      {
        success: `${text.one} حذف شد.`,
        errorFallback: 'حذف ممکن نشد.',
        invalidate: [queryKeys.ledger.all(), queryKeys.dashboard.all()],
      },
    )
  }

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title={text.title}
        text={mine ? 'فقط برای خودتان؛ مدیر مجتمع این صفحه را نمی‌بیند.' : undefined}
      >
        <button
          type="button"
          disabled={!list.first}
          onClick={() => setDialog({ mode: 'form' })}
          className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-small font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          <Plus size={16} />
          ثبت {text.one}
        </button>
      </PageHeader>

      <Card>
        <div className="grid gap-4 lg:grid-cols-[2fr_1fr_1.5fr] lg:items-end">
          {allMonths ? (
            <span className="hidden lg:block" />
          ) : (
            <MonthField value={period} onChange={setPeriod} />
          )}
          <SelectField
            label="دسته‌بندی"
            placeholder="همه"
            options={list.first?.types ?? []}
            value={type}
            onChange={(e) => setType(e.target.value)}
          />
          <SearchInput initial={initial} onSearch={setQ} placeholder="جستجوی نام یا توضیحات…" />
        </div>
        <div className="mt-4 flex flex-wrap gap-x-6 gap-y-2">
          <CheckField
            label="همه‌ی ماه‌ها"
            checked={allMonths}
            onChange={(e) => setAllMonths(e.target.checked)}
          />
          <CheckField
            label="حذف‌شده‌ها"
            checked={removed}
            onChange={(e) => setRemoved(e.target.checked)}
          />
        </div>
      </Card>

      {list.isLoading && <DashboardSkeleton />}
      {list.error && <ErrorState error={list.error} onRetry={() => void list.refetch()} />}

      {summary && (
        <>
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <StatCard
              label={`جمع ${text.title}`}
              value={formatMoney(summary.total)}
              unit={currency}
              icon={Banknote}
              tone={kind === 'expenses' ? 'danger' : 'success'}
            />
            <StatCard label="تعداد" value={formatNumber(summary.count)} icon={Hash} tone="info" />
            {summary.collected !== null ? (
              <StatCard
                label="دریافتی از قبوض و اجاره‌بها"
                value={formatMoney(summary.collected)}
                unit={currency}
                icon={Receipt}
              />
            ) : (
              summary.previous !== null && (
                <StatCard
                  label="ماه پیش از آن"
                  value={formatMoney(summary.previous)}
                  unit={currency}
                  icon={History}
                />
              )
            )}
          </div>
          {summary.months.some((month) => month.total > 0) && (
            <div className="grid gap-5 lg:grid-cols-2">
              {summary.types.length > 0 && <TypeDonut rows={summary.types} currency={currency} />}
              <MonthBars months={summary.months} currency={currency} />
            </div>
          )}
        </>
      )}

      {list.first &&
        (list.rows.length === 0 ? (
          <Card>
            <EmptyState
              message={removed ? 'چیزی حذف نشده است.' : `${text.any} با این فیلترها نیست.`}
              hint={removed ? undefined : `با «ثبت ${text.one}» اولین ردیف را بسازید.`}
            />
          </Card>
        ) : (
          <Card title={removed ? 'حذف‌شده‌ها' : 'ردیف‌ها'}>
            <div className="overflow-x-auto">
              <table
                className="w-full min-w-[680px] text-small"
                style={{ color: 'var(--text-secondary)' }}
              >
                <thead style={{ color: 'var(--text-tertiary)' }}>
                  <tr>
                    {[
                      'تاریخ',
                      'نام',
                      'دسته',
                      'مبلغ',
                      removed ? 'دلیل حذف' : 'توضیحات',
                      'کارها',
                    ].map((head) => (
                      <th key={head} className="px-2 pb-3 text-start font-medium">
                        {head}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {list.rows.map((row) => (
                    <tr
                      key={row.id}
                      className="border-t"
                      style={{ borderColor: 'var(--border-subtle)' }}
                    >
                      <td className="px-2 py-2.5 tabular-nums">{row.date ?? '—'}</td>
                      <td
                        className="px-2 py-2.5 font-semibold"
                        style={{ color: 'var(--text-primary)' }}
                      >
                        {row.title}
                      </td>
                      <td className="px-2 py-2.5">{row.typeLabel}</td>
                      <td
                        className="px-2 py-2.5 font-bold tabular-nums"
                        style={{ color: 'var(--text-primary)' }}
                      >
                        {formatMoney(row.amount)}
                      </td>
                      <td className="px-2 py-2.5">
                        {(removed ? row.removeReason : row.description) ?? '—'}
                      </td>
                      <td className="px-2 py-1.5">
                        <span className="flex gap-1">
                          {row.revisions.length > 0 && (
                            <RowButton
                              label={`تاریخچه‌ی ${row.title}`}
                              icon={History}
                              onClick={() => setDialog({ mode: 'history', entry: row })}
                            />
                          )}
                          {!removed && (
                            <>
                              <RowButton
                                label={`ویرایش ${row.title}`}
                                icon={Pencil}
                                onClick={() => setDialog({ mode: 'form', entry: row })}
                              />
                              <RowButton
                                label={`حذف ${row.title}`}
                                icon={Trash2}
                                danger
                                disabled={isBusy}
                                onClick={() => void remove(row)}
                              />
                            </>
                          )}
                        </span>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <ListEnd sentinel={list.sentinel} loading={list.isLoadingMore} />
          </Card>
        ))}

      <Modal
        open={dialog !== null}
        title={
          dialog?.mode === 'history'
            ? dialog.entry.title
            : dialog?.entry
              ? `ویرایش ${dialog.entry.title}`
              : `ثبت ${text.one}`
        }
        onClose={() => setDialog(null)}
      >
        {dialog?.mode === 'form' && list.first && (
          <LedgerForm
            kind={kind}
            mine={mine}
            currency={currency}
            types={list.first.types}
            entry={dialog.entry}
            onDone={() => setDialog(null)}
          />
        )}
        {dialog?.mode === 'history' && (
          <HistoryCard
            rows={[...dialog.entry.revisions]
              .reverse()
              .map((row) => ({ at: row.at, summary: row.text, note: null, actor: row.by }))}
          />
        )}
      </Modal>
    </div>
  )
}

function RowButton({
  label,
  icon: Icon,
  danger,
  disabled,
  onClick,
}: {
  label: string
  icon: typeof Pencil
  danger?: boolean
  disabled?: boolean
  onClick: () => void
}) {
  return (
    <button
      type="button"
      aria-label={label}
      title={label}
      disabled={disabled}
      onClick={onClick}
      className="flex h-9 w-9 items-center justify-center rounded-lg disabled:opacity-60"
      style={{ color: danger ? 'var(--color-danger)' : 'var(--text-secondary)' }}
    >
      <Icon size={15} />
    </button>
  )
}
