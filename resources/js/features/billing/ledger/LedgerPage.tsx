import { useState } from 'react'
import { Link, Navigate, useLocation, useParams, useSearchParams } from 'react-router-dom'
import { Archive, Banknote, Hash, History, Pencil, Plus, Trash2, Undo2 } from 'lucide-react'
import { Card, PageHeader, TableRegion } from '@/shared/ui/Card'
import { HistoryCard } from '@/shared/ui/DocumentUi'
import { SelectField } from '@/shared/ui/Field'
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
import { MonthBars, TypeDonut } from '@/shared/ui/MoneyCharts'
import { LedgerFormPage } from './LedgerFormPage'
import { LEDGER_TEXT, type LedgerEntry, type LedgerKind, type LedgerPageData } from './ledgerData'

export const ExpensesPage = () => <Gate kind="expenses" />
export const IncomesPage = () => <Gate kind="incomes" />
/** دفترِ خودِ واحد: جدا از مالِ مدیر و فقط برای صاحبش (سندِ «تجاری - واحد»، مالی ۴ و ۵) */
export const MyExpensesPage = () => <Gate kind="expenses" mine />
export const MyIncomesPage = () => <Gate kind="incomes" mine />

function Gate({ kind, mine = false }: { kind: LedgerKind; mine?: boolean }) {
  const text = LEDGER_TEXT[kind]
  const rest = useParams()['*'] ?? ''
  // فهرست با همان ماه و فیلتری که «ویرایش» از آن زده شد باز می‌گردد («جزئیات ۴»، بندِ ۴)
  const { list = '' } = (useLocation().state ?? {}) as { list?: string }
  const base = `/${mine ? 'my-' : ''}${kind}`
  useDocumentTitle(text.title)
  if (!useEntitlement(kind))
    return <UpgradeNotice feature={kind} label={text.title} canUpgrade={!mine} />
  // «/expenses/new» و «/expenses/7/edit» همین قفل و همین صفحه را دارند
  if (/^(new|\d+\/edit)$/.test(rest))
    return (
      <LedgerFormPage
        kind={kind}
        mine={mine}
        entryId={rest === 'new' ? undefined : rest.split('/')[0]}
        back={base + list}
      />
    )
  return rest ? <Navigate to={base} replace /> : <Ledger kind={kind} mine={mine} base={base} />
}

function Ledger({ kind, mine, base }: { kind: LedgerKind; mine: boolean; base: string }) {
  const text = LEDGER_TEXT[kind]
  // فیلترها در نشانی‌اند: بازگشت از ویرایش، تازه‌کردنِ صفحه و نتیجه‌ی جستجوی بالای صفحه همان را نشان می‌دهد
  const [query, setQuery] = useSearchParams()
  const q = query.get('q') ?? ''
  const [initial] = useState(q)
  // نتیجه‌ی جستجوی بی‌ماه: همه‌ی ماه‌های امسال
  const [fallback] = useState(() => (q ? currentPeriod().slice(0, 4) : currentPeriod()))
  const period = query.get('period') ?? fallback
  const type = query.get('type') ?? ''
  const setFilter = (name: 'period' | 'type' | 'q', value: string) =>
    setQuery(
      (old) => {
        const next = new URLSearchParams(old)
        next.set('period', old.get('period') ?? fallback)
        if (value) next.set(name, value)
        else next.delete(name)
        return next
      },
      { replace: true },
    )
  const [removed, setRemoved] = useState(false)
  const [history, setHistory] = useState<LedgerEntry | null>(null)
  const { call, isBusy } = useApiAction()

  const params = new URLSearchParams({
    period,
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
  const listState = {
    list: `?${new URLSearchParams({ period, ...(q ? { q } : {}), ...(type ? { type } : {}) })}`,
  }
  const summary = list.first?.summary
  const currency = list.first?.currency ?? ''

  async function remove(entry: LedgerEntry) {
    const reason = await promptText({
      title: `حذف «${entry.title}»`,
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
          aria-pressed={removed}
          onClick={() => setRemoved(!removed)}
          className="flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-small font-semibold"
          style={{
            borderColor: removed ? 'var(--color-brand-500)' : 'var(--border-default)',
            color: 'var(--text-primary)',
          }}
        >
          {removed ? <Undo2 size={16} /> : <Archive size={16} />}
          {removed ? `بازگشت به ${text.title}` : 'حذف‌شده‌ها'}
        </button>
        <Link
          to={`${base}/new`}
          state={listState}
          className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-small font-bold text-white"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          <Plus size={16} />
          ثبت {text.one}
        </Link>
      </PageHeader>

      <Card>
        <div className="grid gap-4 lg:grid-cols-[2fr_1fr_1.5fr] lg:items-end">
          <MonthField
            value={period}
            onChange={(next) => setFilter('period', next)}
            allLabel="همه‌ی ماه‌ها"
          />
          <SelectField
            label="دسته‌بندی"
            placeholder="همه"
            options={list.first?.types ?? []}
            value={type}
            onChange={(e) => setFilter('type', e.target.value)}
          />
          <SearchInput
            initial={initial}
            onSearch={(next) => setFilter('q', next)}
            placeholder="جستجوی نام یا توضیحات…"
          />
        </div>
      </Card>

      {list.isLoading && <DashboardSkeleton />}
      {list.error && <ErrorState error={list.error} onRetry={() => void list.refetch()} />}

      {summary && (
        <>
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <StatCard
              label={`جمع ${text.title}`}
              value={formatMoney(summary.total)}
              unit={currency}
              icon={Banknote}
              tone={kind === 'expenses' ? 'danger' : 'success'}
            />
            <StatCard label="تعداد" value={formatNumber(summary.count)} icon={Hash} tone="info" />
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
            <TableRegion label="ردیف‌ها" list={list}>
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
                              onClick={() => setHistory(row)}
                            />
                          )}
                          {!removed && (
                            <>
                              <Link
                                to={`${base}/${row.id}/edit`}
                                state={listState}
                                aria-label={`ویرایش ${row.title}`}
                                title={`ویرایش ${row.title}`}
                                className="flex h-9 w-9 items-center justify-center rounded-lg"
                                style={{ color: 'var(--text-secondary)' }}
                              >
                                <Pencil size={15} />
                              </Link>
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
            </TableRegion>
          </Card>
        ))}

      <Modal open={history !== null} title={history?.title ?? ''} onClose={() => setHistory(null)}>
        <HistoryCard
          rows={[...(history?.revisions ?? [])]
            .reverse()
            .map((row) => ({ at: row.at, summary: row.text, note: null, actor: row.by }))}
        />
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
