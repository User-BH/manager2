import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { ChevronLeft, ChevronRight, Plus } from 'lucide-react'
import { Card, PageHeader, TableRegion } from '@/shared/ui/Card'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { api } from '@/shared/lib/api'
import { formatNumber } from '@/shared/lib/format'
import {
  faDigits,
  fromIso,
  JALALI_MONTHS,
  JALALI_WEEKDAYS,
  jalaliWeekday,
} from '@/shared/lib/jalali'
import { queryKeys } from '@/shared/lib/queryKeys'
import { FeatureGate } from '../communityParts'
import type { AdBooking } from './adParts'

interface Row {
  id: number
  name: string
  kindLabel: string
  capacity: number
  isActive: boolean
  /** تبلیغِ همزمانِ هر روزِ ماه */
  used: number[]
  outsidePlaces: number
  /** همان، فقط برای قراردادهای بیرون */
  outsideUsed: number[]
  bookings: (AdBooking & { shows: string[] })[]
}

interface Schedule {
  month: string
  label: string
  dates: string[]
  today: string
  spaces: Row[]
}

const shift = (month: string, by: number) => {
  const [year, number] = month.split('-').map(Number)
  const index = year * 12 + number - 1 + by
  return `${Math.floor(index / 12)}-${String((index % 12) + 1).padStart(2, '0')}`
}

const dayTitle = (iso: string) => {
  const { jy, jm, jd } = fromIso(iso)
  return `${JALALI_WEEKDAYS[jalaliWeekday(jy, jm, jd)]} ${faDigits(jd)} ${JALALI_MONTHS[jm - 1]}`
}

/** زمان‌بندیِ نمایش («جزئیات ۳»، بندِ ۱۹): جدولِ ماهِ همه‌ی فضاها، و تبلیغ‌های روزی که انتخاب شود — از اول، امروز */
export function AdSchedulePage() {
  useDocumentTitle('زمان‌بندی نمایش')
  const [month, setMonth] = useState<string | null>(null)
  const [picked, setPicked] = useState<string | null>(null)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.adSpaces.schedule(month ?? ''),
    queryFn: ({ signal }) =>
      api<Schedule>(`/ad-spaces/schedule${month ? `?month=${month}` : ''}`, { signal }),
    placeholderData: keepPreviousData,
  })
  const day =
    data &&
    [picked, data.today, data.dates[0]].find((date) => date !== null && data.dates.includes(date))
  const go = (by: number) => data && setMonth(shift(data.month, by))

  return (
    <FeatureGate feature="ad_spaces" label="فضاهای تبلیغاتی">
      <div className="flex flex-col gap-5">
        <PageHeader
          title="زمان‌بندی نمایش"
          text="هر روز کدام تبلیغ روی کدام فضاست و کجا جای خالی دارید."
          back="/ad-spaces/list"
        />
        {isLoading && <TableSkeleton />}
        {error && <ErrorState error={error} onRetry={() => void refetch()} />}
        {data && day && (
          <>
            <Card
              title={data.label}
              subtitle="روی هر روز بزنید تا تبلیغ‌های آن روز پایین جدول بیاید."
              actions={
                <span className="flex items-center gap-2">
                  <Step label="ماه قبل" onClick={() => go(-1)}>
                    <ChevronRight size={16} />
                  </Step>
                  <Step label="ماه بعد" onClick={() => go(1)}>
                    <ChevronLeft size={16} />
                  </Step>
                </span>
              }
            >
              {data.spaces.length === 0 ? (
                <EmptyState message="هنوز فضایی تعریف نشده است." />
              ) : (
                <>
                  <Month data={data} day={day} onPick={setPicked} />
                  <Legend />
                </>
              )}
            </Card>
            {data.spaces.length > 0 && <Day data={data} day={day} />}
          </>
        )}
      </div>
    </FeatureGate>
  )
}

function Step({
  label,
  onClick,
  children,
}: {
  label: string
  onClick: () => void
  children: React.ReactNode
}) {
  return (
    <button
      type="button"
      aria-label={label}
      onClick={onClick}
      className="flex h-10 w-10 items-center justify-center rounded-xl border"
      style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
    >
      {children}
    </button>
  )
}

const FULL = 'var(--color-brand-500)'
const PART = 'color-mix(in srgb, var(--color-brand-500) 32%, var(--surface-base))'

function Month({
  data,
  day,
  onPick,
}: {
  data: Schedule
  day: string
  onPick: (date: string) => void
}) {
  // در صفحه‌ی باریک فقط چند روز جا می‌شود؛ با هر ماه، روزِ انتخاب‌شده (در آغاز، امروز) جلوی چشم می‌آید
  const picked = useRef<HTMLButtonElement>(null)
  useEffect(() => {
    picked.current?.scrollIntoView?.({ block: 'nearest', inline: 'center' })
  }, [data.month])

  return (
    <TableRegion label={`زمان‌بندی ${data.label}`}>
      <table className="w-full border-separate text-small" style={{ borderSpacing: 2 }}>
        <thead>
          <tr>
            <th
              scope="col"
              className="min-w-36 px-2 py-2 text-right"
              style={{ insetInlineStart: 0, zIndex: 3, backgroundColor: 'var(--surface-base)' }}
            >
              فضا
            </th>
            {data.dates.map((date) => (
              <th key={date} scope="col" className="p-0">
                <button
                  type="button"
                  ref={date === day ? picked : undefined}
                  aria-pressed={date === day}
                  aria-label={dayTitle(date)}
                  onClick={() => onPick(date)}
                  className="h-10 w-9 rounded-lg font-bold tabular-nums"
                  style={{
                    backgroundColor: date === day ? 'var(--text-primary)' : 'transparent',
                    color:
                      date === day
                        ? 'var(--surface-base)'
                        : date === data.today
                          ? 'var(--color-brand-600)'
                          : 'var(--text-secondary)',
                  }}
                >
                  {faDigits(fromIso(date).jd)}
                </button>
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {data.spaces.map((space) => (
            <tr key={space.id}>
              <th
                scope="row"
                className="sticky px-2 py-2 text-right font-semibold"
                style={{
                  insetInlineStart: 0,
                  zIndex: 1,
                  backgroundColor: 'var(--surface-base)',
                  color: 'var(--text-primary)',
                }}
              >
                <Link to={`/ad-spaces/${space.id}`} className="name-link">
                  {space.name}
                </Link>
              </th>
              {space.used.map((used, index) => {
                const date = data.dates[index]
                const full = used >= space.capacity
                return (
                  <td
                    key={date}
                    title={`${space.name}، ${dayTitle(date)}: ${formatNumber(used)} از ${formatNumber(space.capacity)}`}
                    className="h-9 rounded-md text-center text-tiny font-bold tabular-nums"
                    style={{
                      backgroundColor: used === 0 ? 'var(--surface-sunken)' : full ? FULL : PART,
                      color: full && used > 0 ? 'white' : 'var(--text-primary)',
                      outline: date === day ? '2px solid var(--text-primary)' : undefined,
                    }}
                  >
                    {used > 0 && formatNumber(used)}
                  </td>
                )
              })}
            </tr>
          ))}
        </tbody>
      </table>
    </TableRegion>
  )
}

function Legend() {
  return (
    <p
      className="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2 text-small"
      style={{ color: 'var(--text-secondary)' }}
    >
      {[
        ['پر', FULL],
        ['هنوز جا دارد', PART],
        ['خالی', 'var(--surface-sunken)'],
      ].map(([label, color]) => (
        <span key={label} className="flex items-center gap-1.5">
          <span
            aria-hidden
            className="h-3.5 w-3.5 rounded border"
            style={{ backgroundColor: color, borderColor: 'var(--border-default)' }}
          />
          {label}
        </span>
      ))}
      <span>عدد هر خانه، شمار تبلیغ همزمان آن روز است.</span>
    </p>
  )
}

function Day({ data, day }: { data: Schedule; day: string }) {
  const index = data.dates.indexOf(day)
  return (
    <Card title={day === data.today ? `امروز، ${dayTitle(day)}` : dayTitle(day)}>
      <ul aria-label="تبلیغ‌های این روز" className="grid gap-3 md:grid-cols-2">
        {data.spaces.map((space) => {
          const ads = space.bookings.filter((booking) => booking.shows.includes(day))
          const free = space.capacity - space.used[index]
          return (
            <li
              key={space.id}
              className="flex flex-col gap-2.5 rounded-2xl p-4 text-small leading-6"
              style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
            >
              <span className="flex flex-wrap items-center justify-between gap-2">
                <strong className="text-body" style={{ color: 'var(--text-primary)' }}>
                  {space.name}
                </strong>
                {!space.isActive ? (
                  <ToneBadge label="غیرفعال" />
                ) : (
                  <ToneBadge
                    label={free > 0 ? `${formatNumber(free)} جای خالی` : 'پر'}
                    color={free > 0 ? 'emerald' : 'sky'}
                  />
                )}
              </span>
              {ads.map((ad) => (
                <span key={ad.id}>
                  <b style={{ color: 'var(--text-primary)' }}>{ad.brand}</b>
                  {' · '}
                  {ad.showDays}، {ad.showHours}
                  {' · '}
                  تا {ad.endLabel}
                </span>
              ))}
              {space.isActive &&
                space.outsideUsed[index] < space.outsidePlaces &&
                day >= data.today && (
                  <Link
                    to={`/ad-spaces/${space.id}/contracts?book=1&from=${day}`}
                    aria-label={`قرارداد از این روز برای ${space.name}`}
                    className="flex min-h-9 items-center gap-1.5 self-start font-bold"
                    style={{ color: 'var(--color-brand-600)' }}
                  >
                    <Plus size={14} />
                    قرارداد از این روز
                  </Link>
                )}
            </li>
          )
        })}
      </ul>
    </Card>
  )
}
