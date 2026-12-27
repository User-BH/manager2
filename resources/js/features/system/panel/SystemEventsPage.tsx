import { useDeferredValue, useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Trash2 } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { Pager, type PageMeta } from '@/shared/ui/Pager'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { api } from '@/shared/lib/api'
import { alertError } from '@/shared/lib/alert'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'

interface EventRow {
  id: number
  type: string
  typeLabel: string
  severity: string
  title: string
  summary: string | null
  url: string | null
  requestId: string | null
  occurredAt: string
  isRead: boolean
}

const SEVERITY: Record<string, { label: string; color: string }> = {
  info: { label: 'اطلاع', color: 'sky' },
  warning: { label: 'هشدار', color: 'amber' },
  critical: { label: 'بحرانی', color: 'rose' },
}

/**
 * مرکزِ رویدادهای پلتفرم (۱۴/۹؛ سند ۳۱–۳۳): با فیلتر و جست‌وجو. حذف فقط از فهرستِ همین مدیر است و رویداد و audit می‌مانند. مقصد مجوزِ خودش را می‌سنجد.
 */
export function SystemEventsPage() {
  useDocumentTitle('مرکز رویدادها')
  const client = useQueryClient()
  const [page, setPage] = useState(1)
  const [severity, setSeverity] = useState('')
  const [type, setType] = useState('')
  const [unread, setUnread] = useState(false)
  const [term, setTerm] = useState('')
  const deferred = useDeferredValue(term)
  const filters = `severity=${severity}&type=${type}&unread=${unread ? 1 : 0}&q=${encodeURIComponent(deferred)}`
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.platform.list(`events:${filters}`, page),
    queryFn: ({ signal }) =>
      api<{
        data: EventRow[]
        meta: PageMeta
        types: { value: string; label: string }[]
      }>(`/system/events?page=${page}&${filters}`, { signal }),
  })
  const refresh = () => void client.invalidateQueries({ queryKey: queryKeys.platform.all() })

  async function act(path: string) {
    try {
      await api(path, { method: 'POST' })
      refresh()
    } catch (err) {
      alertError(err, 'این کار ممکن نشد.')
    }
  }

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
          مرکز رویدادها
        </h1>
        <button
          type="button"
          onClick={() => void act('/system/events/read-all')}
          className="rounded-xl border px-3 py-2 text-small font-semibold"
          style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
        >
          همه را خواندم
        </button>
      </header>

      <div className="sticky-tools flex flex-wrap items-center gap-2 text-small">
        <input
          aria-label="جست‌وجو"
          placeholder="عنوان یا شناسه‌ی درخواست"
          value={term}
          onChange={(e) => {
            setTerm(e.target.value)
            setPage(1)
          }}
          className="field rounded-xl px-3 py-2"
        />
        <select
          aria-label="اهمیت"
          value={severity}
          onChange={(e) => {
            setSeverity(e.target.value)
            setPage(1)
          }}
          className="field rounded-xl px-3 py-2"
        >
          <option value="">همه‌ی سطح‌ها</option>
          {Object.entries(SEVERITY).map(([value, row]) => (
            <option key={value} value={value}>
              {row.label}
            </option>
          ))}
        </select>
        <select
          aria-label="نوع"
          value={type}
          onChange={(e) => {
            setType(e.target.value)
            setPage(1)
          }}
          className="field rounded-xl px-3 py-2"
        >
          <option value="">همه‌ی نوع‌ها</option>
          {data?.types.map((row) => (
            <option key={row.value} value={row.value}>
              {row.label}
            </option>
          ))}
        </select>
        <label className="flex items-center gap-1.5" style={{ color: 'var(--text-secondary)' }}>
          <input
            type="checkbox"
            checked={unread}
            onChange={(e) => {
              setUnread(e.target.checked)
              setPage(1)
            }}
          />
          فقط نخوانده‌ها
        </label>
      </div>

      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data && (
        <Card title="رویدادها">
          {data.data.length === 0 ? (
            <EmptyState message="رویدادی برای نمایش نیست." />
          ) : (
            <ul className="flex flex-col gap-2 text-small">
              {data.data.map((row) => (
                <li
                  key={row.id}
                  className="flex flex-wrap items-center justify-between gap-2 rounded-xl px-3 py-2.5"
                  style={{ backgroundColor: 'var(--surface-sunken)' }}
                >
                  <span className="min-w-0">
                    <span className="flex flex-wrap items-center gap-1.5">
                      <ToneBadge
                        label={SEVERITY[row.severity]?.label ?? row.severity}
                        color={SEVERITY[row.severity]?.color}
                      />
                      {row.url ? (
                        <Link
                          to={row.url}
                          onClick={() => void act(`/system/events/${row.id}/read`)}
                          className={row.isRead ? '' : 'font-bold'}
                          style={{ color: 'var(--text-primary)' }}
                        >
                          {row.title}
                        </Link>
                      ) : (
                        <span
                          className={row.isRead ? '' : 'font-bold'}
                          style={{ color: 'var(--text-primary)' }}
                        >
                          {row.title}
                        </span>
                      )}
                    </span>
                    <span
                      className="mt-0.5 block text-tiny"
                      style={{ color: 'var(--text-tertiary)' }}
                    >
                      {[row.typeLabel, row.occurredAt].join(' · ')}
                      {row.requestId && (
                        <span dir="ltr" className="ms-1">
                          {row.requestId}
                        </span>
                      )}
                    </span>
                  </span>
                  <button
                    type="button"
                    aria-label={`حذف ${row.title} از فهرست`}
                    onClick={() => void act(`/system/events/${row.id}/hide`)}
                    className="flex h-7 w-7 items-center justify-center rounded-lg"
                    style={{ color: 'var(--text-tertiary)' }}
                  >
                    <Trash2 size={13} />
                  </button>
                </li>
              ))}
            </ul>
          )}
          <Pager meta={data.meta} onChange={setPage} noun="رویداد" />
        </Card>
      )}
    </div>
  )
}
