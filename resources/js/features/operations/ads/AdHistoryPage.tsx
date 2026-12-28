import { useState } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { Banknote, Undo2 } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { Pager, type PageMeta } from '@/shared/ui/Pager'
import { DateSelects, FilterSelect, SearchInput } from '@/shared/ui/SearchInput'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { StatCard } from '@/shared/ui/StatCard'
import { useDocumentTitle } from '@/shared/hooks'
import { api } from '@/shared/lib/api'
import { formatMoney } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { FeatureGate } from '../communityParts'
import { useIsManager } from './adParts'
import { ReservationCard, type AdReservation } from './ReservationCard'

interface HistoryResponse {
  data: AdReservation[]
  meta: PageMeta
  summary: { paidRial: number; refundDueRial: number }
  spaces: { value: number; label: string }[]
}

const STATUSES = [
  ['active', 'خریداری شده و برقرار'],
  ['waiting', 'منتظر پرداخت یا تایید'],
  ['ended', 'پایان‌یافته'],
  ['closed', 'رد یا لغو شده'],
  ['refund', 'برگشت پول'],
  ['released', 'رها شده بی پرداخت'],
] as const

const METHODS = [
  ['online', 'درگاه پرداخت'],
  ['receipt', 'کارت‌به‌کارت'],
] as const

const EMPTY = { q: '', space: '', status: '', method: '', period: '', page: 1 }

/** «تاریخچه» ِ رزرو، خرید و پرداختِ هر فضا؛ هیچ‌وقت پاک نمی‌شود («جزئیات ۴»، بندِ ۱۰) */
export function AdHistoryPage() {
  useDocumentTitle('تاریخچه فضاهای تبلیغاتی')
  const manager = useIsManager()
  const [filter, setFilter] = useState(EMPTY)
  const { q, space, status, method, period, page } = filter
  const set = (next: Partial<typeof EMPTY>) => setFilter((old) => ({ ...old, page: 1, ...next }))
  const base = manager ? '/ad-spaces/history' : '/my-ad-spaces/history'
  const path = `${base}?q=${encodeURIComponent(q)}&space=${space}&status=${status}&method=${method}&period=${period}&page=${page}`
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.adSpaces.history(path),
    queryFn: ({ signal }) => api<HistoryResponse>(path, { signal }),
    placeholderData: keepPreviousData,
  })
  const filtered = [q, space, status, method, period].some(Boolean)

  return (
    <FeatureGate feature="ad_spaces" label="فضاهای تبلیغاتی">
      <div className="flex flex-col gap-5">
        <PageHeader
          title="تاریخچه"
          text={
            manager
              ? 'همه‌ی رزروها، خریدها و پرداخت‌های واحدها در هر فضا؛ چیزی از آن پاک نمی‌شود.'
              : 'همه‌ی رزروها، خریدها و پرداخت‌های شما؛ چیزی از آن پاک نمی‌شود.'
          }
          back={manager ? '/ad-spaces/list' : '/ad-spaces'}
        />
        {data && (
          <div className="grid gap-4 sm:grid-cols-2">
            <StatCard
              label="پرداخت‌شده"
              value={formatMoney(data.summary.paidRial)}
              unit="ریال"
              icon={Banknote}
              tone="success"
            />
            <StatCard
              label={manager ? 'باید به واحدها برگردد' : 'باید به شما برگردد'}
              value={formatMoney(data.summary.refundDueRial)}
              unit="ریال"
              icon={Undo2}
              tone="warning"
              delay={0.05}
            />
          </div>
        )}
        <Card title="رزروها و پرداخت‌ها">
          <div className="mb-4 flex flex-col gap-3">
            <SearchInput
              placeholder={
                manager ? 'واحد، نام، فضا یا شماره پیگیری…' : 'فضا، عنوان یا شماره پیگیری…'
              }
              onSearch={(next) => set({ q: next })}
            />
            <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
              <DateSelects value={period} onChange={(next) => set({ period: next })} />
              <FilterSelect
                label="فضا"
                all="همه‌ی فضاها"
                value={space}
                options={(data?.spaces ?? []).map((s) => [s.value, s.label])}
                onChange={(next) => set({ space: next })}
              />
              <FilterSelect
                label="وضعیت"
                all="همه‌ی وضعیت‌ها"
                value={status}
                options={STATUSES}
                onChange={(next) => set({ status: next })}
              />
              <FilterSelect
                label="روش پرداخت"
                all="هر روش پرداخت"
                value={method}
                options={METHODS}
                onChange={(next) => set({ method: next })}
              />
            </div>
          </div>
          {isLoading && <CardListSkeleton items={3} />}
          {error && <ErrorState error={error} onRetry={() => void refetch()} />}
          {data?.data.length === 0 && (
            <EmptyState
              message={filtered ? 'چیزی با این مشخصات نیست.' : 'هنوز رزرو یا خریدی ثبت نشده است.'}
            />
          )}
          <ul aria-label="تاریخچه" className="flex flex-col gap-3">
            {data?.data.map((row) => (
              <ReservationCard key={row.id} row={row} manager={manager} withSpace />
            ))}
          </ul>
          {data && <Pager meta={data.meta} noun="رزرو" onChange={(next) => set({ page: next })} />}
        </Card>
      </div>
    </FeatureGate>
  )
}
