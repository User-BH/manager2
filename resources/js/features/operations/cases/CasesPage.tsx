import { useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { useQueryClient } from '@tanstack/react-query'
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
import { FeatureGate, ManageGate, useManages } from '../communityParts'
import { Badge } from '../operationsParts'
import { CASE_TEXT, type CaseBox, type CaseRow, type CasesPageData } from './caseData'
import { CaseForm } from './CaseForm'

export const IncidentsPage = () => <Gate box="incidents" />
export const ComplaintsPage = () => <Gate box="complaints" />
export const IncidentsManagePage = () => <Gate box="incidents" sending />
export const ComplaintsManagePage = () => <Gate box="complaints" sending />

function Gate({ box, sending = false }: { box: CaseBox; sending?: boolean }) {
  const list = <Cases key={`${box}-${String(sending)}`} box={box} sending={sending} />
  return (
    <FeatureGate feature={CASE_TEXT[box].feature} label={CASE_TEXT[box].list}>
      {sending ? <ManageGate permission={box}>{list}</ManageGate> : list}
    </FeatureGate>
  )
}

/**
 * دو کارتِ سند با یک فهرست (۱۶/۱۰): کارتِ اول آنچه واحدها ثبت کرده‌اند — برای عضو، مالِ خودش و آنچه برایش آمده — و کارتِ دوم
 * آنچه مدیر فرستاده، با دکمه‌ی «ایجاد». سرور تعیین می‌کند چه کسی چه می‌بیند؛ این صفحه چیزی پنهان نمی‌کند.
 */
function Cases({ box, sending }: { box: CaseBox; sending: boolean }) {
  const text = CASE_TEXT[box]
  const title = sending ? text.manage : text.list
  useDocumentTitle(title)
  const client = useQueryClient()
  const navigate = useNavigate()
  const { user } = useAuth()
  const manages = useManages(box)
  // فیلترِ اولیه از کارتِ نمای کلی (۱۴/۱۱)
  const [params] = useSearchParams()
  const [status, setStatus] = useState(params.get('status') ?? '')
  const [adding, setAdding] = useState(false)
  const from = sending ? 'sent' : manages ? 'received' : ''
  // مدیرِ اصلی برای خودش ثبت نمی‌کند؛ مدیرِ فرعی همچنان ساکن است
  const files = sending || user?.role === 'owner' || user?.role === 'tenant'

  const list = useInfiniteList<CaseRow, CasesPageData>(
    queryKeys.operations.cases(box, { from, status }),
    (page, signal) =>
      api<Omit<CasesPageData, 'items'> & { data: CaseRow[]; meta: PageMeta }>(
        `/${box}?page=${page}&status=${status}&box=${from}`,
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
          <button
            type="button"
            onClick={() => setAdding(true)}
            disabled={!options}
            className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-small font-bold text-white disabled:opacity-60"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            <Plus size={16} />
            {sending ? 'ایجاد' : text.create}
          </button>
        )}
      </PageHeader>

      {list.isLoading && <TableSkeleton />}
      {list.error && <ErrorState error={list.error} onRetry={() => void list.refetch()} />}

      {list.first && (
        <Card title={sending ? 'فرستاده‌شده‌ها' : manages ? 'رسیده از واحدها' : 'موردهای من'}>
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

      {adding && options && (
        <CaseForm
          box={box}
          sending={sending}
          options={options}
          onClose={() => setAdding(false)}
          onSaved={(id) => {
            setAdding(false)
            void client.invalidateQueries({ queryKey: queryKeys.operations.all() })
            if (!sending) void navigate(`/${box}/${id}`)
          }}
        />
      )}
    </div>
  )
}
