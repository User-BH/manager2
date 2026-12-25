import { useState } from 'react'
import { useParams } from 'react-router-dom'
import { Card, ListEnd, PageHeader } from '@/shared/ui/Card'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import type { PageMeta } from '@/shared/ui/Pager'
import { useDocumentTitle } from '@/shared/hooks'
import { useApiAction } from '@/shared/hooks/useAction'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { toPersianDigits } from '@/shared/lib/format'
import { api } from '@/shared/lib/api'
import { promptText } from '@/shared/lib/alert'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ActionButton, FeatureGate, ManageGate } from '../communityParts'
import { PhoneLink } from '../operationsParts'
import { BOOKING_TONE, type Booking } from './amenityParts'

interface Row extends Booking {
  person: string
  phone: string | null
  unit: string
}

export const AmenityBookingsPage = () => (
  <FeatureGate feature="amenities" label="رزرو مشاعات">
    <ManageGate permission="amenities">
      <Bookings />
    </ManageGate>
  </FeatureGate>
)

/** «مدیر باید ببیند که چه افرادی مشاعاتِ ایجادشده را رزرو کرده‌اند» */
function Bookings() {
  useDocumentTitle('رزروهای مشاع')
  const { id = '' } = useParams()
  const [past, setPast] = useState(false)
  const { call, isPending } = useApiAction()
  const list = useInfiniteList<Row, { items: Row[]; meta: PageMeta }>(
    queryKeys.amenities.bookings(id, past),
    (page, signal) =>
      api<{ data: Row[]; meta: PageMeta }>(
        `/amenities/${encodeURIComponent(id)}/bookings?page=${page}&past=${past ? 1 : 0}`,
        { signal },
      ).then(({ data, meta }) => ({ items: data, meta })),
    (row) => row.id,
  )

  async function cancel(row: Row) {
    const reason = await promptText({
      title: `لغو نوبت ${row.person}`,
      text: `${row.weekday} ${row.date} · ${row.time}. دلیل برای رزروکننده فرستاده می‌شود.`,
      placeholder: 'دلیل لغو',
      confirmLabel: 'لغو کن',
      required: true,
    })
    if (reason === null) return
    await call(
      `/amenities/bookings/${row.id}/cancel`,
      { method: 'POST', body: { reason } },
      { key: row.id, success: 'نوبت لغو شد.', invalidate: [queryKeys.amenities.all()] },
    )
  }

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title="رزروکننده‌ها" back="/amenities/manage">
        {[false, true].map((value) => (
          <button
            key={String(value)}
            type="button"
            aria-pressed={past === value}
            onClick={() => setPast(value)}
            className="rounded-xl border px-4 py-2.5 text-small font-semibold"
            style={{
              borderColor: past === value ? 'var(--color-brand-500)' : 'var(--border-default)',
              color: past === value ? 'var(--color-brand-600)' : 'var(--text-secondary)',
            }}
          >
            {value ? 'گذشته' : 'پیش رو'}
          </button>
        ))}
      </PageHeader>
      {list.isLoading && <TableSkeleton />}
      {list.error && <ErrorState error={list.error} onRetry={() => void list.refetch()} />}
      {list.first && (
        <Card>
          {list.rows.length === 0 && <EmptyState message="رزروی برای نمایش نیست." />}
          <ul aria-label="رزروها" className="flex flex-col gap-2">
            {list.rows.map((row) => (
              <li
                key={row.id}
                className="flex flex-wrap items-center justify-between gap-2 rounded-xl px-3.5 py-3 text-small"
                style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
              >
                <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                  <strong style={{ color: 'var(--text-primary)' }}>{row.person}</strong>
                  <span>{toPersianDigits(row.unit)}</span>
                  <span>
                    {row.weekday} {row.date} · {row.time}
                  </span>
                  {row.phone && <PhoneLink phone={row.phone} />}
                  {row.reason && <span>دلیل: {row.reason}</span>}
                </span>
                <span className="flex items-center gap-2">
                  <ToneBadge label={row.statusLabel} color={BOOKING_TONE[row.status]} />
                  {row.canCancel && (
                    <ActionButton
                      label="لغو"
                      ariaLabel={`لغو نوبت ${row.person}`}
                      danger
                      busy={isPending(row.id)}
                      onClick={() => void cancel(row)}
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
  )
}
