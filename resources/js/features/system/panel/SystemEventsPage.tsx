import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { CheckCheck, Trash2 } from 'lucide-react'
import { Card, ListEnd, PageHeader } from '@/shared/ui/Card'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { NotificationCard, ToolButton } from '@/shared/ui/NotificationCard'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import type { PageMeta } from '@/shared/ui/Pager'
import { FilterSelect, SearchInput } from '@/shared/ui/SearchInput'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { useInboxSync } from '@/shared/hooks/useInboxSync'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { api } from '@/shared/lib/api'
import { alertError, confirmAction, toastSuccess } from '@/shared/lib/alert'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'

interface EventRow {
  id: number
  typeLabel: string
  severity: string
  title: string
  summary: string | null
  url: string | null
  requestId: string | null
  occurredAt: string
  isRead: boolean
}

interface EventsPage {
  items: EventRow[]
  meta: PageMeta
  unreadCount: number
  types: { value: string; label: string }[]
}

const SEVERITY: Record<string, { label: string; color: string }> = {
  info: { label: 'اطلاع', color: 'sky' },
  warning: { label: 'هشدار', color: 'amber' },
  critical: { label: 'بحرانی', color: 'rose' },
}

/**
 * «اعلان‌ها» ِ سوپر ادمین (۱۴/۹؛ «جزئیات ۷»، بندِ ۴): همان صندوقی که زنگوله‌ی بالا نشان می‌دهد. هر کارت کامل کلیک‌پذیر است و صفحه‌ی همان
 * موضوع را باز می‌کند. حذف و پاک کردن فقط از فهرستِ همین مدیر است و خودِ رویداد می‌ماند.
 */
export function SystemEventsPage() {
  useDocumentTitle('اعلان‌ها')
  const navigate = useNavigate()
  const sync = useInboxSync()
  const [q, setQ] = useState('')
  const [severity, setSeverity] = useState('')
  const [type, setType] = useState('')
  const [state, setState] = useState('')
  const list = useInfiniteList<EventRow, EventsPage>(
    queryKeys.platform.list(`events:${severity}:${type}:${state}:${q}`, 0),
    async (page, signal) => {
      const query = new URLSearchParams({
        page: String(page),
        q,
        severity,
        type,
        unread: state === 'unread' ? '1' : '0',
      })
      const { data, ...rest } = await api<Omit<EventsPage, 'items'> & { data: EventRow[] }>(
        `/system/events?${query.toString()}`,
        { signal },
      )
      return { items: data, ...rest }
    },
    (row) => row.id,
  )
  const unread = list.first?.unreadCount ?? 0
  const filtered = q !== '' || severity !== '' || type !== '' || state !== ''

  async function act(path: string, done?: string) {
    try {
      await api(path, { method: 'POST' })
      sync()
      if (done) toastSuccess(done)
    } catch (err) {
      alertError(err, 'این کار ممکن نشد.')
    }
  }

  async function clear() {
    const ok = await confirmAction({
      title: 'تاریخچه‌ی اعلان‌ها پاک شود؟',
      text: 'همه‌ی اعلان‌ها از فهرست شما پاک می‌شود. مجتمع‌ها، تیکت‌ها و گزارش‌های مربوط به آن‌ها سر جایشان می‌ماند.',
      confirmLabel: 'پاک کن',
      danger: true,
    })
    if (ok) await act('/system/events/clear', 'تاریخچه‌ی اعلان‌ها پاک شد.')
  }

  function open(row: EventRow) {
    if (!row.isRead) void act(`/system/events/${row.id}/read`)
    if (row.url) void navigate(row.url)
  }

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="اعلان‌ها"
        text={
          list.isLoading
            ? 'در حال بارگذاری…'
            : `${formatNumber(list.total)} اعلان` +
              (unread > 0 ? ` · ${formatNumber(unread)} خوانده‌نشده` : '')
        }
      >
        <ToolButton
          label="همه را خواندم"
          icon={CheckCheck}
          disabled={unread === 0}
          onClick={() => void act('/system/events/read-all', 'همه‌ی اعلان‌ها خوانده شد.')}
        />
        <ToolButton
          label="پاک کردن تاریخچه اعلان‌ها"
          icon={Trash2}
          danger
          disabled={!filtered && list.total === 0}
          onClick={() => void clear()}
        />
      </PageHeader>

      <div className="flex flex-wrap items-center gap-2">
        <SearchInput placeholder="جستجوی اعلان…" onSearch={setQ} />
        <FilterSelect
          label="اهمیت"
          all="همه‌ی سطح‌ها"
          value={severity}
          options={Object.entries(SEVERITY).map(([value, row]) => [value, row.label] as const)}
          onChange={setSeverity}
        />
        <FilterSelect
          label="نوع"
          all="همه‌ی نوع‌ها"
          value={type}
          options={(list.first?.types ?? []).map((row) => [row.value, row.label] as const)}
          onChange={setType}
        />
        <FilterSelect
          label="خوانده یا نخوانده"
          all="خوانده و نخوانده"
          value={state}
          options={[['unread', 'فقط نخوانده‌ها']]}
          onChange={setState}
        />
      </div>

      {list.isLoading && <CardListSkeleton items={5} />}
      {list.error && <ErrorState error={list.error} onRetry={() => void list.refetch()} />}
      {!list.isLoading && !list.error && list.rows.length === 0 && (
        <Card>
          <EmptyState
            message={filtered ? 'اعلانی با این مشخصات پیدا نشد.' : 'اعلانی برای نمایش نیست.'}
          />
        </Card>
      )}
      {list.rows.length > 0 && (
        <div>
          <ul aria-label="اعلان‌ها" className="flex flex-col gap-3">
            {list.rows.map((row) => (
              <NotificationCard
                key={row.id}
                badge={
                  <ToneBadge
                    label={SEVERITY[row.severity]?.label ?? row.severity}
                    color={SEVERITY[row.severity]?.color}
                  />
                }
                item={{
                  kind: 'event',
                  title: row.title,
                  excerpt: row.summary ?? '',
                  isRead: row.isRead,
                  publishedAt: [row.typeLabel, row.occurredAt].join(' · '),
                  link: row.url,
                }}
                onOpen={() => open(row)}
                onRemove={() => void act(`/system/events/${row.id}/hide`)}
              />
            ))}
          </ul>
          <ListEnd sentinel={list.sentinel} loading={list.isLoadingMore} />
        </div>
      )}
    </div>
  )
}
