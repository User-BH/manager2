import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Card } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { SortableGrid, type SortableItem } from '@/shared/ui/SortableGrid'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { api } from '@/shared/lib/api'
import { formatMoney, formatNumber } from '@/shared/lib/format'
import { useWidgetOrder } from '@/shared/hooks/useWidgetOrder'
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

interface OverviewResponse {
  rangeLabel: string
  /** کلیدِ نماها به ترتیبِ «تنظیمات داشبورد» */
  widgets: string[]
  cards: OverviewCard[]
  complexes: { id: number; name: string; units: number; users: number }[]
}

function display(card: OverviewCard): string {
  if (card.value === null) return 'اندازه‌گیری نشده'
  if (typeof card.value === 'string') return card.value
  return card.money ? `${formatMoney(card.value)} ریال` : formatNumber(card.value)
}

/**
 * نمای کلیِ سوپر ادمین (۱۴/۹؛ سند ۵–۷): هر کارت تعریف و مقصد دارد و با بازه به‌روز می‌شود. مقدارِ نسنجیده عدد نمی‌گیرد. تازه‌سازی فقط با بازگشت به تب و تغییرِ بازه است و ادعای
 * زنده‌بودن ندارد. چه کارتی دیده شود از «تنظیمات داشبورد» است و جایش با کشیدنِ همین‌جا.
 */
export function PlatformOverviewPanel() {
  const [range, setRange] = useState<RangeValue>({ range: '30d', from: '', to: '' })
  const query = rangeQuery(range)
  const key = queryKeys.platform.list(`overview:${query ?? ''}`, 1)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: key,
    queryFn: ({ signal }) => api<OverviewResponse>(`/system/overview?${query}`, { signal }),
    enabled: query !== null,
  })

  const saveOrder = useWidgetOrder<OverviewResponse>(key)
  const cards = new Map(data?.cards.map((card) => [card.key, card]))

  return (
    <Card title="نمای کلی پلتفرم">
      <div className="flex flex-col gap-4">
        <RangePicker value={range} onChange={setRange} />
        {isLoading && <TableSkeleton />}
        {error && <ErrorState error={error} onRetry={() => void refetch()} />}
        {data?.widgets.length === 0 && (
          <EmptyState
            message="همه‌ی نماهای داشبورد پنهان‌اند."
            hint="از «تنظیمات داشبورد» انتخابشان کنید."
          />
        )}
        {data && data.widgets.length > 0 && (
          <div className="@container">
            <SortableGrid
              label="شاخص‌ها"
              onReorder={saveOrder}
              className="grid grid-flow-dense grid-cols-1 gap-3 @md:grid-cols-2 @4xl:grid-cols-4"
              items={data.widgets.flatMap((key): SortableItem[] => {
                if (key === 'complexes')
                  return [
                    {
                      key,
                      label: 'جدیدترین مجتمع‌ها',
                      span: 'col-span-full',
                      node: <RecentComplexes rows={data.complexes} />,
                    },
                  ]
                const card = cards.get(key)
                return card ? [{ key, label: card.label, node: <OverviewItem card={card} /> }] : []
              })}
            />
          </div>
        )}
      </div>
    </Card>
  )
}

function OverviewItem({ card }: { card: OverviewCard }) {
  return (
    <Link
      to={card.link}
      data-card={card.key}
      className="card-lift flex h-full flex-col gap-1 rounded-xl border border-transparent px-3 py-2.5"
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
  )
}

function RecentComplexes({ rows }: { rows: OverviewResponse['complexes'] }) {
  return (
    <div className="flex flex-col gap-2 py-1">
      <h3 className="text-body font-bold" style={{ color: 'var(--text-primary)' }}>
        جدیدترین مجتمع‌ها
      </h3>
      {rows.length === 0 ? (
        <EmptyState message="هنوز مجتمعی ثبت نشده است." />
      ) : (
        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
          {rows.map((complex) => (
            <Link
              key={complex.id}
              to={`/system/complexes/${complex.id}`}
              className="flex items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-body"
              style={{ backgroundColor: 'var(--surface-sunken)' }}
            >
              <span className="font-semibold" style={{ color: 'var(--text-primary)' }}>
                {complex.name}
              </span>
              <span className="shrink-0 text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                {formatNumber(complex.units)} واحد · {formatNumber(complex.users)} کاربر
              </span>
            </Link>
          ))}
        </div>
      )}
    </div>
  )
}
