import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { motion } from 'framer-motion'
import { CalendarDays, ExternalLink, History, Pencil, Plus, Trash2, Users } from 'lucide-react'
import { Card, ListEnd, PageHeader } from '@/shared/ui/Card'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import type { PageMeta } from '@/shared/ui/Pager'
import { useDocumentTitle } from '@/shared/hooks'
import { useApiAction } from '@/shared/hooks/useAction'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { api } from '@/shared/lib/api'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ActionButton, FeatureGate, ManageGate } from '../communityParts'
import {
  AmenityCover,
  BOOKING_TONE,
  type AmenitiesResponse,
  type Amenity,
  type Booking,
} from './amenityParts'

export const AmenitiesPage = () => (
  <FeatureGate feature="amenities" label="رزرو مشاعات">
    <Amenities manage={false} />
  </FeatureGate>
)

export const AmenitiesManagePage = () => (
  <FeatureGate feature="amenities" label="رزرو مشاعات">
    <ManageGate permission="amenities">
      <Amenities manage />
    </ManageGate>
  </FeatureGate>
)

const LINK_BUTTON =
  'flex min-h-9 items-center gap-1.5 rounded-lg border px-3 py-1.5 text-small font-semibold'

/** یک کارت برای هر مشاع (۱۶/۱۰). در «رزرو» کلِ کارت به صفحه‌ی نوبت می‌رود؛ در «ایجاد» همان کارت دکمه‌های مدیر را دارد. */
function Amenities({ manage }: { manage: boolean }) {
  const title = manage ? 'ایجاد مشاعات' : 'رزرو مشاعات'
  useDocumentTitle(title)
  const { call, isPending } = useApiAction()
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.amenities.list(),
    queryFn: ({ signal }) => api<AmenitiesResponse>('/amenities', { signal }),
  })
  const rows = (data?.data ?? []).filter((a) => manage || a.isActive)

  function remove(amenity: Amenity) {
    const upcoming = amenity.upcomingCount ?? 0
    void call(
      `/amenities/${amenity.id}`,
      { method: 'DELETE' },
      {
        key: amenity.id,
        confirm: {
          title: `«${amenity.name}» حذف شود؟`,
          text:
            upcoming > 0
              ? `${formatNumber(upcoming)} رزروِ پیشِ رو لغو می‌شود و به رزروکننده‌ها خبر می‌رسد.`
              : 'رزرو پیشِ رویی ندارد.',
          confirmLabel: 'حذف کن',
          danger: true,
        },
        success: 'مشاع حذف شد.',
        invalidate: [queryKeys.amenities.all()],
      },
    )
  }

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title={title}
        back="/amenities"
        text={
          manage
            ? 'تعریف، ویرایش و دیدنِ رزروکننده‌ها.'
            : 'روی هر مشاع بزنید تا نوبت‌های خالی‌اش را ببینید.'
        }
      >
        {manage ? (
          <Link
            to="/amenities/manage/new"
            className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-small font-bold text-white"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            <Plus size={15} />
            ایجاد
          </Link>
        ) : (
          <Link
            to="/amenities/mine"
            className="flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-small font-semibold"
            style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
          >
            <History size={15} />
            رزروهای من
          </Link>
        )}
      </PageHeader>

      {isLoading && <CardListSkeleton items={4} />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data && rows.length === 0 && (
        <Card>
          <EmptyState
            message="هنوز مشاعی تعریف نشده است."
            hint={manage ? 'با دکمه‌ی «ایجاد» اولین مشاع را بسازید.' : undefined}
          />
        </Card>
      )}

      <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        {rows.map((amenity, index) => (
          <motion.li
            key={amenity.id}
            initial={{ opacity: 0, y: 16 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.35, delay: Math.min(index * 0.06, 0.4) }}
            className="group flex flex-col overflow-hidden rounded-3xl border"
            style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
          >
            {manage ? (
              <>
                <AmenityCover amenity={amenity} />
                <Summary amenity={amenity} />
                <div className="mt-auto flex flex-wrap gap-2 px-4 pb-4">
                  <Link
                    to={`/amenities/manage/${amenity.id}`}
                    className={LINK_BUTTON}
                    style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
                  >
                    <Users size={13} />
                    رزروها ({formatNumber(amenity.upcomingCount ?? 0)})
                  </Link>
                  <Link
                    to={`/amenities/manage/${amenity.id}/edit`}
                    aria-label={`ویرایش ${amenity.name}`}
                    className={LINK_BUTTON}
                    style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
                  >
                    <Pencil size={13} />
                    ویرایش
                  </Link>
                  <ActionButton
                    label="حذف"
                    ariaLabel={`حذف ${amenity.name}`}
                    danger
                    icon={<Trash2 size={13} />}
                    busy={isPending(amenity.id)}
                    onClick={() => remove(amenity)}
                  />
                </div>
              </>
            ) : (
              <Link to={`/amenities/${amenity.id}`} className="flex h-full flex-col">
                <AmenityCover amenity={amenity} />
                <Summary amenity={amenity} />
              </Link>
            )}
          </motion.li>
        ))}
      </ul>
    </div>
  )
}

function Summary({ amenity }: { amenity: Amenity }) {
  return (
    <span className="flex flex-col gap-1.5 p-4">
      <span className="flex items-center justify-between gap-2">
        <strong className="text-body" style={{ color: 'var(--text-primary)' }}>
          {amenity.name}
        </strong>
        {!amenity.isActive && <ToneBadge label="غیرفعال" />}
        {amenity.externalUrl && (
          <ExternalLink size={14} style={{ color: 'var(--text-tertiary)' }} />
        )}
      </span>
      {amenity.description && (
        <span
          className="line-clamp-2 text-small leading-6"
          style={{ color: 'var(--text-secondary)' }}
        >
          {amenity.description}
        </span>
      )}
      <span
        className="flex items-center gap-1.5 text-tiny leading-5"
        style={{ color: 'var(--text-tertiary)' }}
      >
        <CalendarDays size={12} className="shrink-0" />
        {amenity.days.length === 7 ? 'همه‌ی روزها' : amenity.days.join('، ')} · هر نوبت{' '}
        {formatNumber(amenity.slotMinutes)} دقیقه
      </span>
    </span>
  )
}

interface BookingPage {
  items: Booking[]
  meta: PageMeta
}

/** «رزروهای من»: پیشِ رو، گذشته و لغوشده با دلیل */
export function MyBookingsPage() {
  useDocumentTitle('رزروهای من')
  const { call, isPending } = useApiAction()
  const list = useInfiniteList<Booking, BookingPage>(
    queryKeys.amenities.mine(),
    (page, signal) =>
      api<{ data: Booking[]; meta: PageMeta }>(`/amenities/bookings?page=${page}`, {
        signal,
      }).then(({ data, meta }) => ({ items: data, meta })),
    (row) => row.id,
  )

  return (
    <FeatureGate feature="amenities" label="رزرو مشاعات">
      <div className="flex flex-col gap-5">
        <PageHeader title="رزروهای من" back="/amenities/list" />
        {list.isLoading && <CardListSkeleton items={4} />}
        {list.error && <ErrorState error={list.error} onRetry={() => void list.refetch()} />}
        {list.first && (
          <Card>
            {list.rows.length === 0 && <EmptyState message="هنوز نوبتی رزرو نکرده‌اید." />}
            <ul aria-label="رزروهای من" className="flex flex-col gap-2">
              {list.rows.map((row) => (
                <li
                  key={row.id}
                  className="flex flex-wrap items-center justify-between gap-2 rounded-xl px-3.5 py-3 text-small"
                  style={{
                    backgroundColor: 'var(--surface-sunken)',
                    color: 'var(--text-secondary)',
                  }}
                >
                  <span className="leading-6">
                    <strong style={{ color: 'var(--text-primary)' }}>{row.amenity}</strong>
                    {' · '}
                    {row.weekday} {row.date} · {row.time}
                    {row.reason && ` · ${row.reason}`}
                  </span>
                  <span className="flex items-center gap-2">
                    <ToneBadge label={row.statusLabel} color={BOOKING_TONE[row.status]} />
                    {row.canCancel && (
                      <ActionButton
                        label="لغو نوبت"
                        danger
                        busy={isPending(row.id)}
                        onClick={() =>
                          void call(
                            `/amenities/bookings/${row.id}/cancel`,
                            { method: 'POST' },
                            {
                              key: row.id,
                              confirm: {
                                title: 'این نوبت لغو شود؟',
                                text: `${row.amenity} · ${row.weekday} ${row.date} · ${row.time}`,
                                confirmLabel: 'لغو کن',
                                danger: true,
                              },
                              success: 'نوبت لغو شد.',
                              invalidate: [queryKeys.amenities.all()],
                            },
                          )
                        }
                      />
                    )}
                  </span>
                </li>
              ))}
            </ul>
            <ListEnd sentinel={list.sentinel} loading={list.isLoadingMore} />
          </Card>
        )}
      </div>
    </FeatureGate>
  )
}
