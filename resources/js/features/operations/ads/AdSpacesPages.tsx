import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { motion } from 'framer-motion'
import {
  Banknote,
  CalendarDays,
  ChartColumn,
  DoorOpen,
  Eye,
  FileText,
  LayoutGrid,
  MapPin,
  Megaphone,
  Pencil,
  Percent,
  Plus,
  Power,
  ScanSearch,
  Trash2,
} from 'lucide-react'
import { Card, PageHeader, SectionCards } from '@/shared/ui/Card'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { SearchInput } from '@/shared/ui/SearchInput'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { StatCard } from '@/shared/ui/StatCard'
import { useDocumentTitle } from '@/shared/hooks'
import { useApiAction } from '@/shared/hooks/useAction'
import { api } from '@/shared/lib/api'
import { formatMoney, formatNumber, toPersianDigits } from '@/shared/lib/format'
import { looseMatch } from '@/shared/lib/looseMatch'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ActionButton, FeatureGate } from '../communityParts'
import {
  AdCover,
  Chips,
  HistoryLink,
  outsidePlaces,
  removal,
  roomLabel,
  sizeLabel,
  useIsManager,
  type AdSpace,
  type AdSpacesResponse,
} from './adParts'
import { UnitAdSpaces } from './UnitAdSpaces'

const useSpaces = () =>
  useQuery({
    queryKey: queryKeys.adSpaces.list(),
    queryFn: ({ signal }) => api<AdSpacesResponse>('/ad-spaces', { signal }),
  })

/** فضاهای تبلیغاتی (فقط تجاری): برای مدیر دو کارت، برای واحد خودِ فضاها («جزئیات ۴»، بندِ ۱۰) */
export function AdSpacesHome() {
  const manager = useIsManager()
  return (
    <FeatureGate feature="ad_spaces" label="فضاهای تبلیغاتی">
      {manager ? <ManagerHome /> : <UnitAdSpaces />}
    </FeatureGate>
  )
}

function ManagerHome() {
  useDocumentTitle('فضاهای تبلیغاتی')
  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="فضاهای تبلیغاتی"
        text="جای تبلیغ مجتمع را بسازید، به واحدها یا بیرون از مجتمع بفروشید و پرداخت‌هایش را ببینید."
      />
      <SectionCards
        cards={[
          {
            to: '/ad-spaces/list',
            icon: Megaphone,
            title: 'فضای تبلیغاتی',
            text: 'هر فضا با خریدارهایش، رسیدهای منتظر تایید، قراردادها و درآمد.',
          },
          {
            to: '/ad-spaces/manage',
            icon: Plus,
            title: 'ایجاد فضای تبلیغاتی',
            text: 'ایجاد، ویرایش و حذف فضاها با محل، تعداد جا، قیمت و مدت.',
          },
        ]}
      />
    </div>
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

const TOOLS = [
  { to: '/ad-spaces/contracts', label: 'قراردادها', icon: FileText },
  { to: '/ad-spaces/schedule', label: 'زمان‌بندی نمایش', icon: CalendarDays },
  { to: '/ad-spaces/report', label: 'گزارش درآمد', icon: ChartColumn },
]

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
        <PageHeader title="فضای تبلیغاتی" back="/ad-spaces">
          <HistoryLink />
        </PageHeader>
        <Inventory />
        <nav aria-label="بخش‌های دیگر" className="flex flex-wrap gap-2">
          {TOOLS.map(({ to, label, icon: Icon }) => (
            <Link
              key={to}
              to={to}
              className="flex min-h-10 items-center gap-1.5 rounded-xl px-4 py-2 text-small font-semibold"
              style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
            >
              <Icon size={15} />
              {label}
            </Link>
          ))}
        </nav>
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
              hint={
                all.length === 0 ? 'از کارت «ایجاد فضای تبلیغاتی» اولین فضا را بسازید.' : undefined
              }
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
        {space.waiting ? (
          <ToneBadge label={`${formatNumber(space.waiting)} رسید منتظر تایید`} color="amber" />
        ) : (
          <ToneBadge label={space.statusLabel} color={space.statusColor} />
        )}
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
      <UnitShare space={space} />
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

/** سهمِ واحدها از یک فضا: جاهای گرفته و قیمت */
function UnitShare({ space }: { space: AdSpace }) {
  const places = space.places ?? []
  if (places.length === 0) return null
  const taken = places.filter((place) => place.state !== 'free').length
  return (
    <span className="flex items-center gap-1.5">
      <DoorOpen size={12} className="shrink-0" />
      واحدها: {formatNumber(taken)} از {formatNumber(places.length)} جا گرفته شده
    </span>
  )
}

/** «ایجاد فضای تبلیغاتی»: ساختن، ویرایش، خاموش کردن و حذف */
export function AdSpacesManagePage() {
  useDocumentTitle('ایجاد فضای تبلیغاتی')
  const { data, error, isLoading, refetch } = useSpaces()
  return (
    <FeatureGate feature="ad_spaces" label="فضاهای تبلیغاتی">
      <div className="flex flex-col gap-5">
        <PageHeader
          title="ایجاد فضای تبلیغاتی"
          text="اگر حتی یک جا را برای واحدها بگذارید، کارت فضا برای همه‌ی واحدها می‌رود."
          back="/ad-spaces"
        >
          <Link
            to="/ad-spaces/identify"
            className="flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-small font-semibold"
            style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
          >
            <ScanSearch size={15} />
            ساخت گروهی
          </Link>
          <Link
            to="/ad-spaces/new"
            className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-small font-bold text-white"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            <Plus size={16} />
            ایجاد
          </Link>
        </PageHeader>
        {isLoading && <CardListSkeleton items={4} />}
        {error && <ErrorState error={error} onRetry={() => void refetch()} />}
        {data?.data.length === 0 && (
          <Card>
            <EmptyState
              message="هنوز فضایی تعریف نشده است."
              hint="با دکمه‌ی «ایجاد» اولین فضا را بسازید."
            />
          </Card>
        )}
        <ul aria-label="فضاهای ساخته‌شده" className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          {data?.data.map((space) => (
            <ManageCard key={space.id} space={space} />
          ))}
        </ul>
      </div>
    </FeatureGate>
  )
}

function ManageCard({ space }: { space: AdSpace }) {
  const navigate = useNavigate()
  const { call, isPending } = useApiAction()
  const invalidate = [queryKeys.adSpaces.all()]
  const toggle = () =>
    void call(
      `/ad-spaces/${space.id}`,
      { method: 'PUT', body: { name: space.name, is_active: !space.isActive } },
      {
        key: 'toggle',
        confirm: space.isActive
          ? {
              title: `«${space.name}» غیرفعال شود؟`,
              text: 'از دید واحدها برداشته می‌شود و خرید یا قرارداد تازه نمی‌پذیرد؛ رزروهای فعلی می‌مانند.',
              confirmLabel: 'غیرفعال کن',
            }
          : undefined,
        success: space.isActive ? 'فضا غیرفعال شد.' : 'فضا فعال شد.',
        invalidate,
      },
    )

  return (
    <li
      aria-label={space.name}
      className="flex flex-col overflow-hidden rounded-3xl border"
      style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
    >
      <AdCover space={space} />
      <div
        className="flex flex-1 flex-col gap-2 p-4 text-small"
        style={{ color: 'var(--text-secondary)' }}
      >
        <span className="flex items-center justify-between gap-2">
          <strong className="text-body" style={{ color: 'var(--text-primary)' }}>
            {space.name}
          </strong>
          <ToneBadge
            label={space.isActive ? 'فعال' : 'غیرفعال'}
            color={space.isActive ? 'emerald' : 'slate'}
          />
        </span>
        {space.location && (
          <span className="flex items-center gap-1.5">
            <MapPin size={12} className="shrink-0" />
            {space.location}
          </span>
        )}
        <span>
          {formatNumber(space.unitPlaces)} جا برای واحدها، {formatNumber(outsidePlaces(space))} جا
          برای بیرون
        </span>
        {space.priceRial !== null && space.unitPlaces > 0 && (
          <span>
            هر جا {formatMoney(space.priceRial)} ریال برای {formatNumber(space.periodDays ?? 0)} روز
          </span>
        )}
        <span className="mt-auto flex flex-wrap gap-2 pt-2">
          <ActionButton
            label="مشاهده"
            ariaLabel={`مشاهده ${space.name}`}
            icon={<Eye size={13} />}
            onClick={() => void navigate(`/ad-spaces/${space.id}`)}
          />
          <ActionButton
            label="ویرایش"
            ariaLabel={`ویرایش ${space.name}`}
            icon={<Pencil size={13} />}
            onClick={() => void navigate(`/ad-spaces/${space.id}/edit`)}
          />
          <ActionButton
            label={space.isActive ? 'غیرفعال' : 'فعال'}
            ariaLabel={`${space.isActive ? 'غیرفعال' : 'فعال'} کردن ${space.name}`}
            busy={isPending('toggle')}
            icon={<Power size={13} />}
            onClick={toggle}
          />
          <ActionButton
            label="حذف"
            ariaLabel={`حذف ${space.name}`}
            danger
            busy={isPending('remove')}
            icon={<Trash2 size={13} />}
            onClick={() =>
              void call(
                `/ad-spaces/${space.id}`,
                { method: 'DELETE' },
                { key: 'remove', confirm: removal(space), success: 'فضا حذف شد.', invalidate },
              )
            }
          />
        </span>
      </div>
    </li>
  )
}
