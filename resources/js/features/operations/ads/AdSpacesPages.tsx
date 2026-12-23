import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { motion } from 'framer-motion'
import { CalendarDays, MapPin, Megaphone, Plus } from 'lucide-react'
import { Card, PageHeader, SectionCards } from '@/shared/ui/Card'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { api } from '@/shared/lib/api'
import { formatMoney, formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { FeatureGate } from '../communityParts'
import { AdCover, type AdSpace } from './adParts'

/** فضاهای تبلیغاتی (۱۶/۱۱؛ فقط تجاری، فقط مدیرِ اصلی) */
export function AdSpacesHome() {
  useDocumentTitle('فضاهای تبلیغاتی')
  return (
    <FeatureGate feature="ad_spaces" label="فضاهای تبلیغاتی">
      <div className="flex flex-col gap-5">
        <PageHeader
          title="فضاهای تبلیغاتی"
          text="بیلبورد، آسانسور، لابی و هر جای تبلیغِ مجتمع، با رزرو و قراردادش."
        />
        <SectionCards
          cards={[
            {
              to: '/ad-spaces/list',
              icon: Megaphone,
              title: 'فضاهای تبلیغاتی',
              text: 'وضعیت هر فضا، برندِ جاری، تاریخ پایان، قراردادها و تاریخچه.',
            },
            {
              to: '/ad-spaces/new',
              icon: Plus,
              title: 'ایجاد فضای تبلیغاتی',
              text: 'نام، محل، تصویر، تعرفه و توضیحات؛ سپس رزرو برای یک برند.',
            },
          ]}
        />
      </div>
    </FeatureGate>
  )
}

const FILTERS = [
  { value: 'all', label: 'همه' },
  { value: 'running', label: 'در حال نمایش' },
  { value: 'reserved', label: 'رزرو شده' },
  { value: 'free', label: 'آزاد' },
  { value: 'out', label: 'غیرفعال' },
]

export function AdSpacesPage() {
  useDocumentTitle('فضاهای تبلیغاتی')
  const [filter, setFilter] = useState('all')
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.adSpaces.list(),
    queryFn: ({ signal }) => api<{ data: AdSpace[] }>('/ad-spaces', { signal }),
  })
  const all = data?.data ?? []
  const count = (value: string) =>
    value === 'all' ? all.length : all.filter((s) => s.status === value).length
  const rows = filter === 'all' ? all : all.filter((s) => s.status === filter)

  return (
    <FeatureGate feature="ad_spaces" label="فضاهای تبلیغاتی">
      <div className="flex flex-col gap-5">
        <PageHeader title="فضاهای تبلیغاتی" back="/ad-spaces">
          <Link
            to="/ad-spaces/new"
            className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-small font-bold text-white"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            <Plus size={15} />
            ایجاد
          </Link>
        </PageHeader>
        {isLoading && <CardListSkeleton items={4} />}
        {error && <ErrorState error={error} onRetry={() => void refetch()} />}
        {all.length > 0 && (
          <div role="group" aria-label="وضعیت" className="flex flex-wrap gap-2 text-small">
            {FILTERS.map(({ value, label }) => (
              <button
                key={value}
                type="button"
                aria-pressed={filter === value}
                onClick={() => setFilter(value)}
                className="min-h-9 rounded-full px-4 py-1.5 font-semibold"
                style={{
                  backgroundColor:
                    filter === value ? 'var(--color-brand-500)' : 'var(--surface-sunken)',
                  color: filter === value ? 'white' : 'var(--text-secondary)',
                }}
              >
                {label} ({formatNumber(count(value))})
              </button>
            ))}
          </div>
        )}
        {data && rows.length === 0 && (
          <Card>
            <EmptyState
              message={all.length === 0 ? 'هنوز فضایی تعریف نشده است.' : 'فضایی با این وضعیت نیست.'}
              hint={all.length === 0 ? 'با دکمه‌ی «ایجاد» اولین فضا را بسازید.' : undefined}
            />
          </Card>
        )}
        <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          {rows.map((space, index) => (
            <motion.li
              key={space.id}
              initial={{ opacity: 0, y: 16 }}
              animate={{ opacity: 1, y: 0 }}
              transition={{ duration: 0.35, delay: Math.min(index * 0.06, 0.4) }}
              className="group overflow-hidden rounded-3xl border"
              style={{
                borderColor: 'var(--border-subtle)',
                backgroundColor: 'var(--surface-base)',
              }}
            >
              <Link to={`/ad-spaces/${space.id}`} className="flex h-full flex-col">
                <AdCover space={space} />
                <Summary space={space} />
              </Link>
            </motion.li>
          ))}
        </ul>
      </div>
    </FeatureGate>
  )
}

function Summary({ space }: { space: AdSpace }) {
  return (
    <span
      className="flex flex-col gap-1.5 p-4 text-small"
      style={{ color: 'var(--text-secondary)' }}
    >
      <span className="flex items-center justify-between gap-2">
        <strong className="text-body" style={{ color: 'var(--text-primary)' }}>
          {space.name}
        </strong>
        <ToneBadge label={space.statusLabel} color={space.statusColor} />
      </span>
      {space.location && (
        <span className="flex items-center gap-1.5">
          <MapPin size={12} className="shrink-0" />
          {space.location}
        </span>
      )}
      {space.booking && (
        <span className="flex items-center gap-1.5">
          <CalendarDays size={12} className="shrink-0" />
          {space.booking.brand} · {space.booking.startLabel} تا {space.booking.endLabel}
        </span>
      )}
      {space.monthlyRial !== null && (
        <span style={{ color: 'var(--text-tertiary)' }}>
          تعرفه‌ی ماهانه {formatMoney(space.monthlyRial)} ریال
        </span>
      )}
    </span>
  )
}
