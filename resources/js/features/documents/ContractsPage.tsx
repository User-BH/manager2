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
import { useAuthStore } from '@/shared/stores/authStore'
import { PageHeader } from './documentParts'
import { ContractForm, PrivateContractForm } from './ContractForms'

interface ContractRow {
  id: number
  title: string
  categoryLabel: string
  status: string
  statusLabel: string
  statusColor: string
  pastEndDate: boolean
  counterparty: string | null
  startsOn: string
  endsOn: string | null
  unitLabel: string | null
  isPrivate: boolean
  visibilityLabel: string
}

/** قراردادها (۱۴/۷؛ سندِ مدیر ۲۲، سندِ واحد ۸۴–۸۸). با پایانِ پلن، دیدن و دانلود می‌ماند و فقط ساختن بسته است. */
export function ContractsPage() {
  useDocumentTitle('قراردادها')
  const client = useQueryClient()
  const navigate = useNavigate()
  const entitled = useEntitlement('contracts')
  const role = useAuthStore((state) => state.user?.role)
  const [page, setPage] = useState(1)
  const [adding, setAdding] = useState<'manager' | 'private' | null>(null)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.documents.list('contracts', page),
    queryFn: ({ signal }) =>
      api<{ data: ContractRow[]; meta: PageMeta; can: { manage: boolean } }>(
        `/contracts?page=${page}`,
        { signal },
      ),
  })
  const resident = role === 'owner' || role === 'tenant'

  function saved(id: number | null) {
    setAdding(null)
    void client.invalidateQueries({ queryKey: queryKeys.documents.all() })
    if (id) void navigate(`/contracts/${id}`)
  }

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title="قراردادها">
        {entitled && data?.can.manage && (
          <button
            onClick={() => setAdding('manager')}
            className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-body font-bold text-white"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            <Plus size={16} />
            قراردادِ تازه
          </button>
        )}
        {entitled && resident && (
          <button
            onClick={() => setAdding('private')}
            className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-body font-bold text-white"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            <Plus size={16} />
            قراردادِ مالک و مستأجر
          </button>
        )}
      </PageHeader>

      {!entitled && (
        <UpgradeNotice
          feature="contracts"
          label="قراردادها"
          canUpgrade={data?.can.manage ?? false}
        />
      )}
      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {data && (
        <Card title="فهرست">
          {data.data.length === 0 ? (
            <EmptyState message="قراردادی برای نمایش نیست." />
          ) : (
            <ul className="flex flex-col gap-2">
              {data.data.map((row) => (
                <li key={row.id}>
                  <Link
                    to={`/contracts/${row.id}`}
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
                        {[
                          row.categoryLabel,
                          row.unitLabel,
                          row.counterparty,
                          `از ${row.startsOn}`,
                          row.endsOn && `تا ${row.endsOn}`,
                          row.visibilityLabel,
                        ]
                          .filter(Boolean)
                          .join(' · ')}
                      </span>
                    </span>
                    <span className="flex items-center gap-1.5">
                      {row.pastEndDate && <ToneBadge label="تاریخش گذشته" color="amber" />}
                      <ToneBadge label={row.statusLabel} color={row.statusColor} />
                    </span>
                  </Link>
                </li>
              ))}
            </ul>
          )}
          <Pager meta={data.meta} onChange={setPage} noun="قرارداد" />
        </Card>
      )}

      {adding === 'manager' && (
        <ContractForm contract={null} onClose={() => setAdding(null)} onSaved={saved} />
      )}
      {adding === 'private' && (
        <PrivateContractForm onClose={() => setAdding(null)} onSaved={saved} />
      )}
    </div>
  )
}
