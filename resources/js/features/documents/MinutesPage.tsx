import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Plus } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { Pager, type PageMeta } from '@/shared/ui/Pager'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { useEntitlement, UpgradeNotice } from '@/shared/layout/DashboardGuards'
import { api } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { PageHeader } from './documentParts'
import { MinuteForm } from './MinuteForm'

interface MinuteRow {
  id: number
  title: string
  heldOn: string
  status: string
  statusLabel: string
  statusColor: string
  visibilityLabel: string
  version: number
  needsMyConfirmation: boolean
}

/** صورت‌جلسات (۱۴/۷؛ سندِ مدیر ۲۱، سندِ واحد ۷۸–۸۳). با پایانِ پلن، دیدن می‌ماند و فقط ساختن بسته است. */
export function MinutesPage() {
  useDocumentTitle('صورت‌جلسات')
  const client = useQueryClient()
  const navigate = useNavigate()
  const entitled = useEntitlement('meeting_minutes')
  const [page, setPage] = useState(1)
  const [adding, setAdding] = useState(false)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.documents.list('minutes', page),
    queryFn: ({ signal }) =>
      api<{ data: MinuteRow[]; meta: PageMeta; can: { manage: boolean } }>(
        `/meeting-minutes?page=${page}`,
        { signal },
      ),
  })

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title="صورت‌جلسات">
        {data?.can.manage && entitled && (
          <button
            onClick={() => setAdding(true)}
            className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-body font-bold text-white"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            <Plus size={16} />
            صورت‌جلسه‌ی تازه
          </button>
        )}
      </PageHeader>

      {!entitled && (
        <UpgradeNotice
          feature="meeting_minutes"
          label="صورت‌جلسات"
          canUpgrade={data?.can.manage ?? false}
        />
      )}
      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {data && (
        <Card title="فهرست">
          {data.data.length === 0 ? (
            <EmptyState message="صورت‌جلسه‌ای برای نمایش نیست." />
          ) : (
            <ul className="flex flex-col gap-2">
              {data.data.map((row) => (
                <li key={row.id}>
                  <Link
                    to={`/minutes/${row.id}`}
                    className="flex flex-wrap items-center justify-between gap-2 rounded-xl px-3.5 py-3"
                    style={{ backgroundColor: 'var(--surface-sunken)' }}
                  >
                    <span className="min-w-0">
                      <span
                        className="block truncate text-body font-semibold"
                        style={{ color: 'var(--text-primary)' }}
                      >
                        {row.title}
                      </span>
                      <span
                        className="mt-0.5 block text-tiny"
                        style={{ color: 'var(--text-tertiary)' }}
                      >
                        {row.heldOn}
                        {data.can.manage && ` · نمایش: ${row.visibilityLabel}`}
                      </span>
                    </span>
                    <span className="flex items-center gap-1.5">
                      {row.needsMyConfirmation && (
                        <ToneBadge label="منتظرِ تأییدِ شما" color="sky" />
                      )}
                      <ToneBadge label={row.statusLabel} color={row.statusColor} />
                    </span>
                  </Link>
                </li>
              ))}
            </ul>
          )}
          <Pager meta={data.meta} onChange={setPage} noun="صورت‌جلسه" />
        </Card>
      )}

      {adding && (
        <MinuteForm
          minute={null}
          onClose={() => setAdding(false)}
          onSaved={(id) => {
            setAdding(false)
            void client.invalidateQueries({ queryKey: queryKeys.documents.all() })
            if (id) void navigate(`/minutes/${id}`)
          }}
        />
      )}
    </div>
  )
}
