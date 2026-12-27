import { useSearchParams } from 'react-router-dom'
import { useState } from 'react'
import { Search } from 'lucide-react'
import { Card, PageHeader, TableRegion } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { api } from '@/shared/lib/api'
import { formatNumber, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { ResidentSearchForm } from './ResidentSearchForm'

interface Row {
  id: number
  name: string | null
  phone: string | null
  unit: string | null
  roleLabel: string
  joinedAt: string | null
  removedAt: string | null
  removedBy: string | null
  rejoined: boolean
}

interface Response {
  data: Row[]
  meta: { currentPage: number; lastPage: number; total: number }
}

/**
 * «کاربران حذف شده» («جزئیات ۱»، بندِ ۱۲): هر حذف با مشخصاتِ همان لحظه و روز و ساعتش. در گوشی هر ردیف کارت می‌شود و
 * برچسبِ ستون کنارِ مقدار می‌آید.
 */
export function RemovedResidentsPage() {
  useDocumentTitle('کاربران حذف شده')
  const [params, setParams] = useSearchParams()
  const search = params.get('search') ?? ''
  const [searching, setSearching] = useState(search !== '')

  const list = useInfiniteList<Row, Omit<Response, 'data'> & { items: Row[] }>(
    queryKeys.residents.removed(search),
    async (page, signal) => {
      const query = new URLSearchParams({ page: String(page), search })
      const { data, ...rest } = await api<Response>(`/residents/removed?${query.toString()}`, {
        signal,
      })
      return { items: data, ...rest }
    },
    (row) => row.id,
  )

  const columns: [string, (row: Row) => React.ReactNode][] = [
    ['شماره موبایل', (row) => <bdi>{row.phone ? toPersianDigits(row.phone) : '—'}</bdi>],
    ['شماره واحد', (row) => (row.unit ? toPersianDigits(row.unit) : '—')],
    ['مالک یا مستأجر', (row) => row.roleLabel],
    ['تاریخ عضویت', (row) => (row.joinedAt ? toPersianDigits(row.joinedAt) : '—')],
    ['روز و ساعت حذف', (row) => (row.removedAt ? toPersianDigits(row.removedAt) : '—')],
    ['حذف‌کننده', (row) => row.removedBy ?? '—'],
  ]

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="کاربران حذف شده"
        back="/residents"
        text={list.isLoading ? 'در حال بارگذاری…' : `${formatNumber(list.total)} مورد`}
      >
        <button
          type="button"
          aria-expanded={searching}
          onClick={() => setSearching((open) => !open)}
          className="flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-small font-semibold"
          style={{
            borderColor: searching ? 'var(--color-brand-500)' : 'var(--border-default)',
            color: searching ? 'var(--color-brand-600)' : 'var(--text-primary)',
          }}
        >
          <Search size={15} />
          جستجو
        </button>
      </PageHeader>

      {searching && (
        <ResidentSearchForm
          key={search}
          search={search}
          onSearch={(value) => setParams(value ? { search: value } : {}, { replace: true })}
        />
      )}

      {list.isLoading && <TableSkeleton rows={6} columns={4} />}
      {list.error && <ErrorState error={list.error} onRetry={() => void list.refetch()} />}

      {!list.isLoading && !list.error && (
        <Card>
          {list.rows.length === 0 ? (
            <EmptyState
              message={
                search
                  ? 'کسی با این مشخصات در کاربران حذف‌شده پیدا نشد.'
                  : 'هنوز کسی از مجتمع حذف نشده است.'
              }
            />
          ) : (
            <TableRegion label="کاربران حذف شده" list={list}>
              <table className="w-full text-start text-small">
                <thead className="max-lg:sr-only">
                  <tr style={{ color: 'var(--text-tertiary)' }}>
                    {['نام و نام خانوادگی', ...columns.map(([label]) => label)].map((label) => (
                      <th key={label} className="px-3 pb-3 text-start font-medium">
                        {label}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {list.rows.map((row) => (
                    <tr
                      key={row.id}
                      className="odd:bg-[var(--surface-sunken)] max-lg:grid max-lg:grid-cols-2 max-lg:gap-2 max-lg:rounded-2xl max-lg:p-3"
                    >
                      <td
                        className="rounded-s-xl text-body font-bold max-lg:col-span-2 lg:px-3 lg:py-3"
                        style={{ color: 'var(--text-primary)' }}
                      >
                        {row.name ?? '—'}
                        {row.rejoined && (
                          <span
                            className="ms-2 rounded-full px-2 py-0.5 text-tiny font-medium"
                            style={{
                              backgroundColor:
                                'color-mix(in srgb, var(--color-brand-500) 14%, transparent)',
                              color: 'var(--color-brand-700)',
                            }}
                          >
                            دوباره عضو شده
                          </span>
                        )}
                      </td>
                      {columns.map(([label, value]) => (
                        <td
                          key={label}
                          className="last:rounded-e-xl lg:px-3 lg:py-3"
                          style={{ color: 'var(--text-secondary)' }}
                        >
                          <span
                            aria-hidden="true"
                            className="block text-tiny lg:hidden"
                            style={{ color: 'var(--text-tertiary)' }}
                          >
                            {label}
                          </span>
                          {value(row)}
                        </td>
                      ))}
                    </tr>
                  ))}
                </tbody>
              </table>
            </TableRegion>
          )}
        </Card>
      )}
    </div>
  )
}
