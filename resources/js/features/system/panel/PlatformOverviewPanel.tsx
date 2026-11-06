import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Card } from '@/shared/ui/Card'
import { ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { api } from '@/shared/lib/api'
import { formatMoney, formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { RangePicker, rangeQuery, type RangeValue } from './panelParts'

interface OverviewCard {
  key: string
  label: string
  value: number | string | null
  money: boolean
  definition: string
  link: string
}

function display(card: OverviewCard): string {
  if (card.value === null) return 'اندازه‌گیری نشده'
  if (typeof card.value === 'string') return card.value
  return card.money ? formatMoney(card.value) : formatNumber(card.value)
}

/**
 * نمای کلیِ سوپر ادمین (۱۴/۹؛ سند ۵–۷): هر کارت تعریف و مقصد دارد و با بازه به‌روز می‌شود. مقدارِ نسنجیده عدد نمی‌گیرد. تازه‌سازی فقط با بازگشت به تب و تغییرِ بازه است و ادعای
 * زنده‌بودن ندارد.
 */
export function PlatformOverviewPanel() {
  const [range, setRange] = useState<RangeValue>({ range: '30d', from: '', to: '' })
  const query = rangeQuery(range)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.platform.list(`overview:${query ?? ''}`, 1),
    queryFn: ({ signal }) =>
      api<{ rangeLabel: string; cards: OverviewCard[] }>(`/system/overview?${query}`, { signal }),
    enabled: query !== null,
  })

  return (
    <Card title="نمای کلیِ پلتفرم">
      <div className="flex flex-col gap-4">
        <RangePicker value={range} onChange={setRange} />
        {isLoading && <TableSkeleton />}
        {error && <ErrorState error={error} onRetry={() => void refetch()} />}
        {data && (
          <ul aria-label="شاخص‌ها" className="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-4">
            {data.cards.map((card) => (
              <li key={card.key}>
                <Link
                  to={card.link}
                  data-card={card.key}
                  className="flex h-full flex-col gap-1 rounded-xl px-3 py-2.5"
                  style={{ backgroundColor: 'var(--surface-sunken)' }}
                >
                  <span className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                    {card.label}
                  </span>
                  <strong className="text-body" style={{ color: 'var(--text-primary)' }}>
                    {display(card)}
                  </strong>
                  <span className="text-tiny leading-5" style={{ color: 'var(--text-tertiary)' }}>
                    {card.definition}
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </div>
    </Card>
  )
}
