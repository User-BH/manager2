import { useState } from 'react'
import { useParams } from 'react-router-dom'
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query'
import { ChevronLeft, ChevronRight, ExternalLink, MapPin } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { useApiAction } from '@/shared/hooks/useAction'
import { api } from '@/shared/lib/api'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { FeatureGate, FileGallery } from '../communityParts'
import { AmenityCover, type Amenity } from './amenityParts'

interface Slot {
  start: string
  end: string
  left: number
  mine: boolean
  past: boolean
}

interface Day {
  date: string
  label: string
  weekday: string
  slots: Slot[]
}

interface WeekResponse {
  amenity: Amenity
  days: Day[]
  from: string
  previous: string | null
  next: string | null
}

export const AmenityBookingPage = () => (
  <FeatureGate feature="amenities" label="رزرو مشاعات">
    <BookingBoard />
  </FeatureGate>
)

/**
 * رزروِ یک مشاع، «مثلِ رزروِ دکتر که روزها را با ساعت نشان می‌دهد» (۱۶/۱۰). پر و خالی از سرور است و با هر رزرو دوباره خوانده
 * می‌شود؛ اگر در همین فاصله کسی نوبت را گرفته باشد سرور رد می‌کند و صفحه تازه می‌شود.
 */
function BookingBoard() {
  const { id = '' } = useParams()
  const client = useQueryClient()
  const [from, setFrom] = useState('')
  const [picked, setPicked] = useState<string | null>(null)
  const { call, isBusy } = useApiAction()
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.amenities.week(id, from),
    queryFn: ({ signal }) =>
      api<WeekResponse>(`/amenities/${encodeURIComponent(id)}?from=${from}`, { signal }),
    placeholderData: keepPreviousData,
  })
  useDocumentTitle(data ? `رزرو ${data.amenity.name}` : 'رزرو مشاعات')

  const days = data?.days ?? []
  const free = (day: Day) => day.slots.filter((s) => s.left > 0 && !s.past && !s.mine).length
  const day = days.find((d) => d.date === picked) ?? days.find((d) => free(d) > 0) ?? days[0]

  async function book(slot: Slot) {
    if (!data || !day) return
    await call(
      `/amenities/${encodeURIComponent(id)}/bookings`,
      { method: 'POST', body: { date: day.date, time: slot.start } },
      {
        confirm: {
          title: `رزرو ${data.amenity.name}`,
          text: `${day.weekday} ${day.label}، ساعت ${slot.start} تا ${slot.end}`,
          confirmLabel: 'رزرو کن',
        },
        success: 'نوبت شما رزرو شد.',
        errorFallback: 'رزرو ممکن نشد.',
      },
    )
    // پس از خطا هم: شاید همین حالا پر شده باشد
    void client.invalidateQueries({ queryKey: queryKeys.amenities.all() })
  }

  function turn(to: string) {
    setFrom(to)
    setPicked(null)
  }

  if (isLoading) return <CardListSkeleton items={3} />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data) return null
  const { amenity } = data

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title={amenity.name} back="/amenities/list" />

      <section
        className="overflow-hidden rounded-3xl border"
        style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
      >
        <AmenityCover amenity={amenity} tall />
        <div
          className="flex flex-col gap-2 p-5 text-small"
          style={{ color: 'var(--text-secondary)' }}
        >
          {amenity.location && (
            <span className="flex items-center gap-1.5">
              <MapPin size={13} />
              {amenity.location}
            </span>
          )}
          {amenity.description && (
            <p className="whitespace-pre-line leading-7">{amenity.description}</p>
          )}
          <p style={{ color: 'var(--text-tertiary)' }}>{termsOf(amenity)}</p>
        </div>
      </section>

      {amenity.externalUrl ? (
        <Card title="رزرو در سایت مشاع">
          <p className="mb-3 text-small leading-7" style={{ color: 'var(--text-secondary)' }}>
            رزرو این مشاع از سایت خودش انجام می‌شود و سابقه‌اش در ساکنا ذخیره نمی‌شود.
          </p>
          <a
            href={amenity.externalUrl}
            target="_blank"
            rel="noopener noreferrer"
            className="inline-flex items-center gap-2 rounded-xl px-5 py-2.5 text-body font-bold text-white"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            <ExternalLink size={15} />
            رفتن به صفحه‌ی رزرو
          </a>
        </Card>
      ) : (
        <Card
          title="انتخاب روز و ساعت"
          actions={
            <span className="flex gap-1.5">
              <WeekButton label="هفته‌ی قبل" to={data.previous} onTurn={turn}>
                <ChevronRight size={16} />
              </WeekButton>
              <WeekButton label="هفته‌ی بعد" to={data.next} onTurn={turn}>
                <ChevronLeft size={16} />
              </WeekButton>
            </span>
          }
        >
          <div role="tablist" aria-label="روز" className="flex gap-2 overflow-x-auto pb-2">
            {days.map((d) => {
              const active = d.date === day?.date
              return (
                <button
                  key={d.date}
                  type="button"
                  role="tab"
                  aria-selected={active}
                  onClick={() => setPicked(d.date)}
                  className="flex min-w-24 flex-1 flex-col items-center gap-0.5 rounded-2xl border px-3 py-2.5 text-small"
                  style={{
                    borderColor: active ? 'var(--color-brand-500)' : 'var(--border-default)',
                    backgroundColor: active ? 'var(--color-brand-500)' : 'var(--surface-base)',
                    color: active ? 'white' : 'var(--text-primary)',
                  }}
                >
                  <strong>{d.weekday}</strong>
                  <span>{d.label}</span>
                  <span className="text-tiny">
                    {d.slots.length === 0
                      ? 'تعطیل'
                      : free(d) > 0
                        ? `${formatNumber(free(d))} نوبت خالی`
                        : d.slots.every((s) => s.past)
                          ? 'تمام شد'
                          : 'پر'}
                  </span>
                </button>
              )
            })}
          </div>

          {day && day.slots.length > 0 ? (
            <ul
              aria-label={`نوبت‌های ${day.weekday}`}
              className="mt-4 grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-4"
            >
              {day.slots.map((slot) => (
                <li key={slot.start}>
                  <SlotButton
                    slot={slot}
                    shared={amenity.capacity > 1}
                    busy={isBusy}
                    onPick={() => void book(slot)}
                  />
                </li>
              ))}
            </ul>
          ) : (
            <EmptyState message="این روز نوبتی ندارد." />
          )}
        </Card>
      )}

      {amenity.files.length > 0 && (
        <Card title="تصویرها و فایل‌ها">
          <FileGallery files={amenity.files} />
        </Card>
      )}
    </div>
  )
}

function termsOf(amenity: Amenity): string {
  return [
    `هر نوبت ${formatNumber(amenity.slotMinutes)} دقیقه`,
    amenity.capacity > 1 && `ظرفیت هر نوبت ${formatNumber(amenity.capacity)} نفر`,
    `روزی حداکثر ${formatNumber(amenity.slotsPerDay)} نوبت برای هر نفر`,
    amenity.limitDays &&
      amenity.limitPeriod &&
      `در هر ${formatNumber(amenity.limitPeriod)} روز حداکثر ${formatNumber(amenity.limitDays)} روز`,
    amenity.cancelHours > 0 && `لغو تا ${formatNumber(amenity.cancelHours)} ساعت قبل از نوبت`,
  ]
    .filter(Boolean)
    .join(' · ')
}

function WeekButton({
  label,
  to,
  onTurn,
  children,
}: {
  label: string
  to: string | null
  onTurn: (to: string) => void
  children: React.ReactNode
}) {
  return (
    <button
      type="button"
      aria-label={label}
      disabled={to === null}
      onClick={() => to && onTurn(to)}
      className="flex h-10 w-10 items-center justify-center rounded-xl border disabled:opacity-40"
      style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
    >
      {children}
    </button>
  )
}

/** حالتِ نوبت با متن، نه فقط رنگ */
function SlotButton({
  slot,
  shared,
  busy,
  onPick,
}: {
  slot: Slot
  shared: boolean
  busy: boolean
  onPick: () => void
}) {
  const state = slot.mine ? 'نوبت شما' : slot.past ? 'گذشته' : slot.left === 0 ? 'پر' : 'خالی'
  const open = state === 'خالی'
  return (
    <button
      type="button"
      disabled={!open || busy}
      aria-label={`${slot.start} تا ${slot.end}، ${state}`}
      onClick={onPick}
      className="flex w-full flex-col items-center gap-0.5 rounded-2xl border px-2 py-3 text-small transition-transform enabled:hover:-translate-y-0.5 disabled:cursor-not-allowed"
      style={{
        borderColor: open || slot.mine ? 'var(--color-brand-500)' : 'var(--border-subtle)',
        backgroundColor: slot.mine
          ? 'var(--color-brand-500)'
          : open
            ? 'var(--surface-base)'
            : 'var(--surface-sunken)',
        color: slot.mine ? 'white' : open ? 'var(--text-primary)' : 'var(--text-tertiary)',
      }}
    >
      <strong
        className="tabular-nums"
        style={{ textDecoration: open || slot.mine ? undefined : 'line-through' }}
      >
        {slot.start} تا {slot.end}
      </strong>
      <span className="text-tiny">
        {open && shared ? `${formatNumber(slot.left)} جای خالی` : state}
      </span>
    </button>
  )
}
