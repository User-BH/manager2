import { useState, type ReactNode } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { ChevronDown } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { Pager, type PageMeta } from '@/shared/ui/Pager'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { api } from '@/shared/lib/api'
import { formatMoney } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'

interface HistoryItem {
  id: number
  title: string
  badge: { label: string; color: string }
  range: string
  amountRial: number | null
  body: ReactNode
}

/**
 * «تاریخچه» ِ پایینِ صفحه‌ی قراردادها و خریدارها («جزئیات ۶»، بندِ ۱): همه‌ی ردیف‌ها، حتی کارتی که از بالای صفحه حذف شده. هر ردیف با
 * یک کلیک کاملش را نشان می‌دهد.
 */
export function AdHistoryBox<Row>({
  path,
  noun,
  empty,
  present,
}: {
  /** نشانیِ فهرستِ صفحه‌بندی‌شده، بی `page` */
  path: string
  noun: string
  empty: string
  present: (row: Row) => HistoryItem
}) {
  const [page, setPage] = useState(1)
  const url = `${path}&page=${page}`
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.adSpaces.history(url),
    queryFn: ({ signal }) => api<{ data: Row[]; meta: PageMeta }>(url, { signal }),
    placeholderData: keepPreviousData,
  })

  return (
    <Card
      title="تاریخچه"
      subtitle="همه‌ی موارد از اول تا امروز؛ با حذف کارت چیزی از این‌جا کم نمی‌شود."
    >
      {isLoading && <CardListSkeleton items={2} />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data?.data.length === 0 && <EmptyState message={empty} />}
      <ul aria-label="تاریخچه" className="flex flex-col gap-2">
        {data?.data.map(present).map((item) => (
          <li key={item.id}>
            <details
              className="group rounded-2xl border"
              style={{ borderColor: 'var(--border-default)' }}
            >
              <summary
                className="flex min-h-12 cursor-pointer list-none flex-wrap items-center gap-x-4 gap-y-1.5 px-4 py-2.5 text-small"
                style={{ color: 'var(--text-secondary)' }}
              >
                <strong style={{ color: 'var(--text-primary)' }}>{item.title}</strong>
                <ToneBadge label={item.badge.label} color={item.badge.color} />
                <span>{item.range}</span>
                {item.amountRial !== null && <span>{formatMoney(item.amountRial)} ریال</span>}
                <ChevronDown
                  size={16}
                  aria-hidden
                  className="ms-auto transition-transform group-open:rotate-180"
                />
              </summary>
              <ul className="p-2 pt-0">{item.body}</ul>
            </details>
          </li>
        ))}
      </ul>
      {data && <Pager meta={data.meta} noun={noun} onChange={setPage} />}
    </Card>
  )
}
