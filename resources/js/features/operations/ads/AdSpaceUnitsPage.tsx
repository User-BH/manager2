import { useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Card, PageHeader } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { api } from '@/shared/lib/api'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { FeatureGate } from '../communityParts'
import { AdHistoryBox } from './AdHistoryBox'
import type { AdSpace, Place } from './adParts'
import { ReservationCard, type AdReservation } from './ReservationCard'

const PLACE_LABEL: Record<Place['state'], string> = {
  free: 'خالی',
  busy: 'در حال پرداخت',
  taken: 'گرفته شده',
  mine: 'گرفته شده',
}

/** «مشاهده کل» ِ جاهای واحدها: همه‌ی خریدارها با رسید و تصمیمش، و تاریخچه‌ی کامل («جزئیات ۶»، بندِ ۱) */
export function AdSpaceUnitsPage() {
  const { id = '' } = useParams()
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.adSpaces.reservations(id),
    queryFn: ({ signal }) =>
      api<{ space: AdSpace; places: Place[]; data: AdReservation[] }>(
        `/ad-spaces/${encodeURIComponent(id)}/reservations`,
        { signal },
      ),
  })
  useDocumentTitle('جاهای واحدها و خریدارها')

  return (
    <FeatureGate feature="ad_spaces" label="فضاهای تبلیغاتی">
      <div className="flex flex-col gap-5">
        <PageHeader
          title="جاهای واحدها و خریدارها"
          text={data?.space.name}
          back={`/ad-spaces/${id}`}
        />
        {isLoading && <CardListSkeleton items={3} />}
        {error && <ErrorState error={error} onRetry={() => void refetch()} />}
        {data && (
          <>
            {data.places.length > 0 && (
              <ul aria-label="جاهای واحدها" className="flex flex-wrap gap-2">
                {data.places.map((place) => (
                  <li
                    key={place.no}
                    className="flex items-center gap-2 rounded-xl border px-3 py-2 text-small"
                    style={{
                      borderColor: 'var(--border-default)',
                      backgroundColor: 'var(--surface-base)',
                      color: 'var(--text-secondary)',
                    }}
                  >
                    <strong style={{ color: 'var(--text-primary)' }}>
                      جای {formatNumber(place.no)}
                    </strong>
                    {place.untilLabel ? `تا ${place.untilLabel}` : PLACE_LABEL[place.state]}
                  </li>
                ))}
              </ul>
            )}
            <Card title="خریدارها">
              {data.data.length === 0 && (
                <EmptyState message="کارتی برای نمایش نیست." hint="خریدهای قبلی در تاریخچه است." />
              )}
              <ul aria-label="رزروهای واحدها" className="flex flex-col gap-3">
                {data.data.map((row) => (
                  <ReservationCard key={row.id} row={row} manager removable />
                ))}
              </ul>
            </Card>
          </>
        )}
        <AdHistoryBox<AdReservation>
          path={`/ad-spaces/history?space=${encodeURIComponent(id)}`}
          noun="رزرو"
          empty="هنوز واحدی جایی نخریده است."
          present={(row) => ({
            id: row.id,
            title: [row.unitLabel, row.person].filter(Boolean).join(' · '),
            badge: { label: row.statusLabel, color: row.statusColor },
            range: row.startLabel
              ? `${row.startLabel} تا ${row.endLabel}`
              : `ثبت: ${row.createdAt}`,
            amountRial: row.amountRial,
            body: <ReservationCard row={row} manager />,
          })}
        />
      </div>
    </FeatureGate>
  )
}
