import type { ReactNode } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Modal } from '@/shared/ui/Modal'
import { HistoryCard, type HistoryRow } from '@/shared/ui/DocumentUi'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { api } from '@/shared/lib/api'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import type { Rating } from './communityParts'

interface Details {
  ratings: {
    id: number
    name: string | null
    score: number
    comment: string | null
    period: string
  }[]
  history: HistoryRow[]
}

/** «جزئیات» ِ سرویس و نگهبانی، فقط برای مدیر: نتیجه‌ی امتیازها با نام و نظر، و تاریخچه — چیزِ دیگری نه («جزئیات ۳») */
export function RatingDetailsModal({
  kind,
  id,
  title,
  rating,
  onClose,
}: {
  kind: 'services' | 'guards'
  id: number
  title: string
  rating: Rating
  onClose: () => void
}) {
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.operations.details(kind, id),
    queryFn: ({ signal }) =>
      kind === 'services'
        ? api<Details>(`/services/${id}/details`, { signal })
        : api<Details>(`/guards/${id}/details`, { signal }),
  })

  return (
    <Modal open title={`جزئیات ${title}`} onClose={onClose}>
      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data && (
        <div className="flex flex-col gap-5 text-small" style={{ color: 'var(--text-secondary)' }}>
          <Section title="نتیجه‌ی امتیازها">
            {rating.ratingPercent === null ? (
              <EmptyState message="هنوز امتیازی ثبت نشده است." />
            ) : (
              <>
                <p
                  className="rounded-2xl px-4 py-3 text-body font-bold"
                  style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-primary)' }}
                >
                  {formatNumber(rating.ratingPercent)}٪ رضایت؛ {formatNumber(rating.ratingCount)}{' '}
                  نفر امتیاز داده‌اند
                </p>
                <ul aria-label="امتیازها" className="flex flex-col gap-2">
                  {data.ratings.map((row) => (
                    <li key={row.id}>
                      <strong style={{ color: 'var(--text-primary)' }}>
                        {formatNumber(row.score * 20)}٪ ({formatNumber(row.score)} از{' '}
                        {formatNumber(5)})
                      </strong>
                      {' · '}
                      {[row.name, row.period].filter(Boolean).join(' · ')}
                      {row.comment && <p className="mt-0.5 leading-6">{row.comment}</p>}
                    </li>
                  ))}
                </ul>
              </>
            )}
          </Section>
          <HistoryCard rows={data.history} />
        </div>
      )}
    </Modal>
  )
}

function Section({ title, children }: { title: string; children: ReactNode }) {
  return (
    <section className="flex flex-col gap-3">
      <h3 className="text-body font-bold" style={{ color: 'var(--text-primary)' }}>
        {title}
      </h3>
      {children}
    </section>
  )
}
