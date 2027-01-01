import type { ReactNode } from 'react'
import { Link } from 'react-router-dom'
import { Loader2, Trash2, type LucideIcon } from 'lucide-react'
import { Card, TableRegion } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import type { useInfiniteList } from '@/shared/hooks/useInfiniteList'

type List<T> = Pick<
  ReturnType<typeof useInfiniteList<T>>,
  'rows' | 'sentinel' | 'isLoading' | 'isLoadingMore' | 'error' | 'refetch'
>

interface Column<T> {
  title: string
  cell: (row: T) => ReactNode
  /** در موبایل زیرِ نام می‌آید؛ ستونِ اول نامِ ردیف است */
  strong?: boolean
}

/**
 * جدولِ «infinite scroll» ِ پنلِ سوپر ادمین («جزئیات ۷»، بندهای ۱ تا ۳): ستون‌ها و دکمه‌های هر ردیف؛ در موبایل هر ردیف یک کارت است.
 */
export function PanelTable<T>({
  label,
  list,
  columns,
  actions,
  keyOf,
  empty,
}: {
  label: string
  list: List<T>
  columns: Column<T>[]
  /** جدولِ فقط خواندنی ستونِ «عملیات» ندارد */
  actions?: (row: T) => ReactNode
  keyOf: (row: T) => string | number
  empty: string
}) {
  if (list.isLoading) return <TableSkeleton rows={6} columns={columns.length + 1} />
  if (list.error) return <ErrorState error={list.error} onRetry={() => void list.refetch()} />

  return (
    <Card>
      {list.rows.length === 0 ? (
        <EmptyState message={empty} />
      ) : (
        <TableRegion label={label} list={list}>
          <table className="w-full text-start text-small">
            <thead className="max-sm:sr-only">
              <tr style={{ color: 'var(--text-tertiary)' }}>
                {columns.map((column) => (
                  <th key={column.title} className="px-3 pb-3 text-start font-medium">
                    {column.title}
                  </th>
                ))}
                {actions && <th className="px-3 pb-3 text-end font-medium">عملیات</th>}
              </tr>
            </thead>
            <tbody>
              {list.rows.map((row) => (
                <tr
                  key={keyOf(row)}
                  className="odd:bg-[var(--surface-sunken)] max-sm:flex max-sm:flex-wrap max-sm:items-center max-sm:gap-x-3 max-sm:gap-y-1 max-sm:rounded-2xl max-sm:p-3"
                >
                  {columns.map((column) => (
                    <td
                      key={column.title}
                      className={`sm:px-3 sm:py-3 ${column.strong ? 'rounded-s-xl text-body font-bold max-sm:w-full' : ''}`}
                      style={{
                        color: column.strong ? 'var(--text-primary)' : 'var(--text-secondary)',
                      }}
                    >
                      {column.cell(row)}
                    </td>
                  ))}
                  {actions && (
                    <td className="rounded-e-xl max-sm:mt-2 max-sm:w-full sm:px-3 sm:py-2">
                      <span className="flex justify-end gap-2">{actions(row)}</span>
                    </td>
                  )}
                </tr>
              ))}
            </tbody>
          </table>
        </TableRegion>
      )}
    </Card>
  )
}

const TONES = {
  plain: 'var(--text-primary)',
  brand: 'var(--color-brand-600)',
  danger: 'var(--color-danger)',
  success: 'var(--state-success)',
} as const

/** دکمه‌ی یک ردیف؛ `to` پیوند می‌سازد. نامِ ردیف برای صفحه‌خوان به دکمه می‌چسبد. */
export function RowAction({
  label,
  name,
  icon: Icon,
  tone = 'plain',
  to,
  busy = false,
  disabled = false,
  onClick,
}: {
  label: string
  name: string
  icon: LucideIcon
  tone?: keyof typeof TONES
  to?: string
  busy?: boolean
  disabled?: boolean
  onClick?: () => void
}) {
  const className =
    'flex items-center justify-center gap-1.5 rounded-lg border px-3 py-2 font-semibold whitespace-nowrap disabled:opacity-60 max-sm:flex-1'
  const style = {
    color: TONES[tone],
    borderColor:
      tone === 'plain'
        ? 'var(--border-default)'
        : `color-mix(in srgb, ${TONES[tone]} 35%, transparent)`,
  }
  const face = (
    <>
      {busy ? <Loader2 size={14} className="animate-spin" /> : <Icon size={14} />}
      {label}
    </>
  )

  return to ? (
    <Link to={to} aria-label={`${label} ${name}`} className={className} style={style}>
      {face}
    </Link>
  ) : (
    <button
      type="button"
      aria-label={`${label} ${name}`}
      disabled={busy || disabled}
      onClick={onClick}
      className={className}
      style={style}
    >
      {face}
    </button>
  )
}

export function StateMark({ label }: { label: string }) {
  return (
    <span
      className="ms-2 inline-block rounded-full px-2 py-0.5 text-tiny font-bold"
      style={{
        backgroundColor: 'color-mix(in srgb, var(--color-danger) 12%, transparent)',
        color: 'var(--color-danger)',
      }}
    >
      {label}
    </span>
  )
}

/** دکمه‌ی «حذف شده‌ها» ِ بالای «مجتمع‌ها» و «کاربران» («جزئیات ۸»، بندِ ۱) */
export function DeletedLink({ to }: { to: string }) {
  return (
    <Link
      to={to}
      className="flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-small font-semibold"
      style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
    >
      <Trash2 size={15} style={{ color: 'var(--color-danger)' }} />
      حذف شده‌ها
    </Link>
  )
}
