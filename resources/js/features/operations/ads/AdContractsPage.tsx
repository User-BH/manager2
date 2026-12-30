import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { Plus } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { SelectField } from '@/shared/ui/Field'
import { Modal } from '@/shared/ui/Modal'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { Pager, type PageMeta } from '@/shared/ui/Pager'
import { SearchInput } from '@/shared/ui/SearchInput'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { api } from '@/shared/lib/api'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ActionButton, FeatureGate } from '../communityParts'
import { Chips, contractBlock, type AdContract, type AdSpacesResponse } from './adParts'
import { ContractCard } from './ContractCard'

type Row = AdContract & { spaceId: number; spaceName: string | null; spaceRemoved: boolean }

const STATUSES = [
  { value: '', label: 'همه' },
  { value: 'running', label: 'در حال نمایش' },
  { value: 'reserved', label: 'رزرو شده' },
  { value: 'owed', label: 'مانده‌دار' },
  { value: 'ended', label: 'پایان‌یافته' },
  { value: 'cancelled', label: 'لغو شده' },
]

/** همه‌ی قراردادهای تبلیغ در یک جا: جست‌وجو، وضعیت و حسابِ هر کدام («جزئیات ۳»، بندِ ۱۹) */
export function AdContractsPage() {
  useDocumentTitle('قراردادهای تبلیغ')
  const navigate = useNavigate()
  const [filter, setFilter] = useState({ q: '', status: '', page: 1 })
  const { q, status, page } = filter
  const [creating, setCreating] = useState(false)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.adSpaces.contracts(filter),
    queryFn: ({ signal }) =>
      api<{ data: Row[]; meta: PageMeta }>(
        `/ad-spaces/contracts?q=${encodeURIComponent(q)}&status=${status}&page=${page}`,
        { signal },
      ),
    placeholderData: keepPreviousData,
  })

  return (
    <FeatureGate feature="ad_spaces" label="فضاهای تبلیغاتی">
      <div className="flex flex-col gap-5">
        <PageHeader
          title="قراردادهای تبلیغ"
          text="همه‌ی قراردادها با مبلغ، دریافتی و مانده‌شان."
          back="/ad-spaces/list"
        >
          <ActionButton
            label="قرارداد تازه"
            icon={<Plus size={14} />}
            onClick={() => setCreating(true)}
          />
        </PageHeader>
        <Card title="قراردادها">
          <div className="mb-4 flex flex-col gap-3">
            <SearchInput
              placeholder="برند، شماره قرارداد، تماس یا فضا…"
              onSearch={(next) => setFilter((f) => ({ ...f, q: next, page: 1 }))}
            />
            <Chips
              label="وضعیت قرارداد"
              options={STATUSES}
              value={status}
              onChange={(next) => setFilter((f) => ({ ...f, status: next, page: 1 }))}
            />
          </div>
          {isLoading && <CardListSkeleton items={3} />}
          {error && <ErrorState error={error} onRetry={() => void refetch()} />}
          {data?.data.length === 0 && <EmptyState message="قراردادی پیدا نشد." />}
          <ul aria-label="قراردادها" className="flex flex-col gap-3">
            {data?.data.map((row) => (
              <ContractCard
                key={row.id}
                contract={row}
                heading={
                  row.spaceRemoved ? (
                    <span>{row.spaceName} (حذف شده)</span>
                  ) : (
                    <Link className="name-link" to={`/ad-spaces/${row.spaceId}`}>
                      {row.spaceName}
                    </Link>
                  )
                }
                onEdit={
                  row.spaceRemoved
                    ? undefined
                    : () => void navigate(`/ad-spaces/${row.spaceId}/contracts?edit=${row.id}`)
                }
              />
            ))}
          </ul>
          {data && (
            <Pager
              meta={data.meta}
              noun="قرارداد"
              onChange={(next) => setFilter((f) => ({ ...f, page: next }))}
            />
          )}
        </Card>
        {creating && <PickSpace onClose={() => setCreating(false)} />}
      </div>
    </FeatureGate>
  )
}

/** قراردادِ تازه از انتخابِ فضا شروع می‌شود */
function PickSpace({ onClose }: { onClose: () => void }) {
  const navigate = useNavigate()
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.adSpaces.list(),
    queryFn: ({ signal }) => api<AdSpacesResponse>('/ad-spaces', { signal }),
  })
  const spaces = data?.data.filter((space) => contractBlock(space) === null) ?? []

  return (
    <Modal open title="قرارداد برای کدام فضا؟" onClose={onClose}>
      {isLoading && <CardListSkeleton items={2} />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data &&
        (spaces.length === 0 ? (
          <EmptyState
            message="امروز هیچ فضایی جای خالی برای بیرون از مجتمع ندارد."
            hint="برای روزهای بعد، از «زمان‌بندی نمایش» روز خالی را انتخاب کنید."
          />
        ) : (
          <SelectField
            label="فضا"
            placeholder="انتخاب کنید…"
            defaultValue=""
            options={spaces.map((space) => ({
              value: space.id,
              label: `${space.name}، ${formatNumber(space.outsideFree)} جای خالی`,
            }))}
            onChange={(event) => void navigate(`/ad-spaces/${event.target.value}/contracts?book=1`)}
          />
        ))}
    </Modal>
  )
}
