import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { motion } from 'framer-motion'
import {
  Banknote,
  CalendarDays,
  ChartColumn,
  FileText,
  LayoutGrid,
  MapPin,
  Megaphone,
  Percent,
  Plus,
  ScanSearch,
} from 'lucide-react'
import { Card, PageHeader, SectionCards } from '@/shared/ui/Card'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { SearchInput } from '@/shared/ui/SearchInput'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { StatCard } from '@/shared/ui/StatCard'
import { useDocumentTitle } from '@/shared/hooks'
import { api } from '@/shared/lib/api'
import { formatMoney, formatNumber, toPersianDigits } from '@/shared/lib/format'
import { looseMatch } from '@/shared/lib/looseMatch'
import { queryKeys } from '@/shared/lib/queryKeys'
import { FeatureGate } from '../communityParts'
import {
  AdCover,
  Chips,
  roomLabel,
  sizeLabel,
  type AdSpace,
  type AdSpacesResponse,
} from './adParts'

const useSpaces = () =>
  useQuery({
    queryKey: queryKeys.adSpaces.list(),
    queryFn: ({ signal }) => api<AdSpacesResponse>('/ad-spaces', { signal }),
  })

/** فضاهای تبلیغاتی (۱۶/۱۱؛ فقط تجاری، فقط مدیرِ اصلی): از شناساییِ فضا تا گزارشِ درآمدش («جزئیات ۳»، بندِ ۱۹) */
export function AdSpacesHome() {
  useDocumentTitle('فضاهای تبلیغاتی')
  return (
    <FeatureGate feature="ad_spaces" label="فضاهای تبلیغاتی">
      <div className="flex flex-col gap-5">
        <PageHeader
          title="فضاهای تبلیغاتی"
          text="بیلبورد، آسانسور، لابی و هر جای تبلیغ مجتمع، با قرارداد، زمان نمایش و درآمدش."
        />
        <Inventory />
        <SectionCards
          cards={[
            {
              to: '/ad-spaces/list',
              icon: Megaphone,
              title: 'فضاها و موجودی',
              text: 'مشخصات و جای هر فضا، ظرفیت، جای خالی و قراردادهایش.',
            },
            {
              to: '/ad-spaces/identify',
              icon: ScanSearch,
              title: 'شناسایی فضاها',
              text: 'فهرست جاهایی که می‌شود تبلیغ گذاشت؛ تعداد را بنویسید تا با هم ساخته شوند.',
            },
            {
              to: '/ad-spaces/new',
              icon: Plus,
              title: 'ایجاد فضای تبلیغاتی',
              text: 'یک فضا با نوع، محل، ابعاد، تصویر، ظرفیت و تعرفه.',
            },
            {
              to: '/ad-spaces/contracts',
              icon: FileText,
              title: 'قراردادها',
              text: 'همه‌ی قراردادها با مبلغ، دریافتی و مانده؛ جست‌وجو و فیلتر.',
            },
            {
              to: '/ad-spaces/schedule',
              icon: CalendarDays,
              title: 'زمان‌بندی نمایش',
              text: 'جدول ماه: هر روز کدام تبلیغ کجاست و کجا جای خالی دارید.',
            },
            {
              to: '/ad-spaces/report',
              icon: ChartColumn,
              title: 'گزارش درآمد و عملکرد',
              text: 'درآمد، دریافتی و درصد اشغال هر فضا در هر سال.',
            },
          ]}
        />
      </div>
    </FeatureGate>
  )
}

/** موجودیِ امروز و ظرفیتِ قابل‌فروشِ سی روزِ آینده */
function Inventory() {
  const { data } = useSpaces()
  const spaces = data?.data.filter((space) => space.isActive) ?? []
  if (spaces.length === 0) return null
  const sum = (of: (space: AdSpace) => number) => spaces.reduce((all, s) => all + of(s), 0)
  const rooms = sum((s) => s.capacity)
  const worth = sum((s) => s.freeDays30 * (s.dailyRial ?? Math.floor((s.monthlyRial ?? 0) / 30)))

  return (
    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
      <StatCard label="فضای فعال" value={formatNumber(spaces.length)} icon={Megaphone} />
      <StatCard
        label="جای خالی امروز"
        value={formatNumber(rooms - sum((s) => s.usedToday))}
        unit={`از ${formatNumber(rooms)}`}
        icon={LayoutGrid}
        tone="success"
        delay={0.05}
      />
      <StatCard
        label="فروخته‌ی ۳۰ روز آینده"
        value={`${formatNumber(Math.round(100 - (sum((s) => s.freeDays30) / (rooms * 30)) * 100))}٪`}
        icon={Percent}
        tone="info"
        delay={0.1}
      />
      <StatCard
        label="ارزش جای خالی ۳۰ روز آینده"
        value={worth > 0 ? formatMoney(worth) : '—'}
        unit={worth > 0 ? 'ریال' : undefined}
        icon={Banknote}
        tone="warning"
        delay={0.15}
      />
    </div>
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
  const [kind, setKind] = useState('')
  const [search, setSearch] = useState('')
  const { data, error, isLoading, refetch } = useSpaces()
  const all = data?.data ?? []
  const count = (value: string) =>
    value === 'all' ? all.length : all.filter((s) => s.status === value).length
  const rows = all.filter(
    (s) =>
      (filter === 'all' || s.status === filter) &&
      (kind === '' || s.kind === kind) &&
      looseMatch(
        [s.name, s.code, s.kindLabel, s.location, s.floor, s.booking?.brand].join(' '),
        search,
      ),
  )

  return (
    <FeatureGate feature="ad_spaces" label="فضاهای تبلیغاتی">
      <div className="flex flex-col gap-5">
        <PageHeader title="فضاها و موجودی" back="/ad-spaces">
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
          <div className="flex flex-col gap-3">
            <div className="flex flex-wrap items-center gap-3">
              <SearchInput placeholder="نام، کد، محل یا برند…" delay={150} onSearch={setSearch} />
              <select
                aria-label="نوع فضا"
                value={kind}
                onChange={(event) => setKind(event.target.value)}
                className="field rounded-xl px-3 py-2.5 text-small"
              >
                <option value="">همه‌ی نوع‌ها</option>
                {data?.kinds.map((option) => (
                  <option key={option.value} value={option.value}>
                    {option.label}
                  </option>
                ))}
              </select>
            </div>
            <Chips
              label="وضعیت"
              value={filter}
              onChange={setFilter}
              options={FILTERS.map(({ value, label }) => ({
                value,
                label: `${label} (${formatNumber(count(value))})`,
              }))}
            />
          </div>
        )}
        {data && rows.length === 0 && (
          <Card>
            <EmptyState
              message={
                all.length === 0 ? 'هنوز فضایی تعریف نشده است.' : 'فضایی با این مشخصات نیست.'
              }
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
      <span>
        {[space.kindLabel, sizeLabel(space), space.code && toPersianDigits(space.code)]
          .filter(Boolean)
          .join(' · ')}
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
      {space.isActive && (
        <>
          <span className="flex items-center justify-between gap-2">
            <b style={{ color: 'var(--text-primary)' }}>{roomLabel(space)}</b>
            {space.usedToday >= space.capacity && space.freeFromLabel && (
              <span>خالی از {space.freeFromLabel}</span>
            )}
          </span>
          <span
            role="img"
            aria-label={`${formatNumber(space.sold30)}٪ سی روز آینده فروخته شده`}
            className="block h-1.5 overflow-hidden rounded-full"
            style={{ backgroundColor: 'var(--surface-sunken)' }}
          >
            <span
              className="block h-full rounded-full"
              style={{ width: `${space.sold30}%`, backgroundColor: 'var(--color-brand-500)' }}
            />
          </span>
        </>
      )}
      {(space.monthlyRial ?? space.dailyRial) !== null && (
        <span style={{ color: 'var(--text-tertiary)' }}>
          {space.monthlyRial !== null
            ? `ماهی ${formatMoney(space.monthlyRial)} ریال`
            : `روزی ${formatMoney(space.dailyRial ?? 0)} ریال`}
        </span>
      )}
    </span>
  )
}
