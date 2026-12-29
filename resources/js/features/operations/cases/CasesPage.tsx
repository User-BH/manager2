import { useState } from 'react'
import { Link, Navigate, useSearchParams } from 'react-router-dom'
import { Plus } from 'lucide-react'
import { Card, ListEnd, PageHeader } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import type { PageMeta } from '@/shared/ui/Pager'
import { useDocumentTitle } from '@/shared/hooks'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { useAuth } from '@/shared/stores/authStore'
import { api } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'
import { FeatureGate, ManageGate } from '../communityParts'
import { Badge } from '../operationsParts'
import { CASE_TEXT, type CaseBox, type CaseRow, type CasesPageData } from './caseData'

/** سه کارتِ سند («جزئیات ۵»، بندِ ۱۰): «ثبت…» ِ واحد، «ایجاد…» و «…دریافتی» ِ صاحبِ مجوز */
type View = 'mine' | 'sent' | 'received'

export const IncidentsPage = () => <Gate box="incidents" view="mine" />
export const ComplaintsPage = () => <Gate box="complaints" view="mine" />
export const IncidentsManagePage = () => <Gate box="incidents" view="sent" />
export const ComplaintsManagePage = () => <Gate box="complaints" view="sent" />
export const IncidentsReceivedPage = () => <Gate box="incidents" view="received" />
export const ComplaintsReceivedPage = () => <Gate box="complaints" view="received" />

function Gate({ box, view }: { box: CaseBox; view: View }) {
  const { user } = useAuth()
  const [params] = useSearchParams()
  const list = <Cases key={`${box}-${view}`} box={box} view={view} />
  // مدیرِ اصلی برای خودش ثبت نمی‌کند؛ نشانیِ قدیمیِ این صفحه همان «دریافتی» ِ اوست
  if (view === 'mine' && user?.role !== 'owner' && user?.role !== 'tenant')
    return <Navigate to={`/${box}/received?${params}`} replace />
  return (
    <FeatureGate feature={CASE_TEXT[box].feature} label={CASE_TEXT[box].list}>
      {view === 'mine' ? list : <ManageGate permission={box}>{list}</ManageGate>}
    </FeatureGate>
  )
}

/** یک فهرست برای هر سه کارت؛ سرور تعیین می‌کند چه کسی چه می‌بیند و این صفحه چیزی پنهان نمی‌کند (۱۶/۱۰) */
function Cases({ box, view }: { box: CaseBox; view: View }) {
  const text = CASE_TEXT[box]
  const sending = view === 'sent'
  const title = { mine: text.list, sent: text.manage, received: text.received }[view]
  const path = `/${box}/${{ mine: 'list', sent: 'manage', received: 'received' }[view]}`
  useDocumentTitle(title)
  // فیلترِ اولیه از کارتِ نمای کلی (۱۴/۱۱)
  const [params] = useSearchParams()
  const [status, setStatus] = useState(params.get('status') ?? '')
  const files = view !== 'received'

  const list = useInfiniteList<CaseRow, CasesPageData>(
    queryKeys.operations.cases(box, { from: view, status }),
    (page, signal) =>
      api<Omit<CasesPageData, 'items'> & { data: CaseRow[]; meta: PageMeta }>(
        `/${box}?page=${page}&status=${status}&box=${view}`,
        { signal },
      ).then(({ data, ...rest }) => ({ ...rest, items: data })),
    (row) => row.id,
  )
  const options = list.first?.options

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title={title} back={`/${box}`}>
        <select
          aria-label="وضعیت"
          value={status}
          onChange={(e) => setStatus(e.target.value)}
          className="field rounded-xl px-3 py-2.5 text-small"
        >
          <option value="">همه‌ی وضعیت‌ها</option>
          {options?.statuses.map((s) => (
            <option key={s.value} value={s.value}>
              {s.label}
            </option>
          ))}
        </select>
        {files && (
          <Link
            to={`${path}/new`}
            className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-small font-bold text-white"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            <Plus size={16} />
            {sending ? 'ایجاد' : text.create}
          </Link>
        )}
      </PageHeader>

      {list.isLoading && <TableSkeleton />}
      {list.error && <ErrorState error={list.error} onRetry={() => void list.refetch()} />}

      {list.first && (
        <Card
          title={{ mine: 'موردهای من', sent: 'فرستاده‌شده‌ها', received: 'رسیده از واحدها' }[view]}
        >
          {list.rows.length === 0 && (
            <EmptyState
              message={`${text.noun}ی برای نمایش نیست.`}
              hint={files ? `با دکمه‌ی «${sending ? 'ایجاد' : text.create}» شروع کنید.` : undefined}
            />
          )}
          <ul className="flex flex-col gap-2">
            {list.rows.map((row) => (
              <li key={row.id}>
                <Link
                  to={`/${box}/${row.id}`}
                  state={{ from: path }}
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
                    {row.reporter && !row.fromManager && (
                      <span className="block text-small" style={{ color: 'var(--text-secondary)' }}>
                        ثبت‌کننده: {row.reporter} از {row.unitLabel}
                      </span>
                    )}
                    <span
                      className="mt-0.5 block text-tiny leading-5"
                      style={{ color: 'var(--text-tertiary)' }}
                    >
                      {[
                        row.number,
                        row.categoryLabel,
                        !row.reporter && row.unitLabel,
                        row.createdAt,
                        `شدت: ${row.severityLabel}`,
                        row.fromManager &&
                          (sending ? `گیرنده: ${row.visibilityLabel}` : 'از مدیریت'),
                      ]
                        .filter(Boolean)
                        .join(' · ')}
                    </span>
                  </span>
                  <Badge label={row.statusLabel} color={row.statusColor} />
                </Link>
              </li>
            ))}
          </ul>
          <ListEnd sentinel={list.sentinel} loading={list.isLoadingMore} />
        </Card>
      )}
    </div>
  )
}
