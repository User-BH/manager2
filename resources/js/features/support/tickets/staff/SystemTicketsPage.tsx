import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Card, TableRegion } from '@/shared/ui/Card'
import { SelectField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { DashboardSkeleton } from '@/shared/ui/Skeleton'
import { Pager } from '@/shared/ui/Pager'
import { queryKeys } from '@/shared/lib/queryKeys'
import { api } from '@/shared/lib/api'
import { useDocumentTitle } from '@/shared/hooks'
import { type Option, type PageMeta, type TicketSummary } from '../ticketTypes'
import { TicketStatusBadge } from '../TicketThread'

interface QueueResponse {
  data: TicketSummary[]
  meta: PageMeta
  counts: { open: number; unanswered: number }
  options: { statuses: Option[]; priorities: Option[]; topics: Option[] }
}

const EMPTY = { status: 'open', priority: '', topic: '', q: '', from: '', to: '', user_id: '' }

/**
 * صفِ تیکت‌های پشتیبانی (۱۴/۴؛ سندِ سوپر ادمین ۶۴ و ۶۵): شناسه، عنوان، موضوع، فرستنده، زمان، وضعیت، اولویت، مسئول،
 * آخرین فعالیت و شمارِ پیام‌ها؛ فیلترِ وضعیت («باز» یعنی هر چه بسته نیست)، اولویت، موضوع، بازه و جست‌وجوی شماره یا عنوان.
 */
export function SystemTicketsPage() {
  useDocumentTitle('تیکت‌های پشتیبانی')
  const [params] = useSearchParams()
  const user = params.get('user') ?? ''
  // از صفحه‌ی یک تیکت: همه‌ی تیکت‌های همان کاربر، بسته‌ها هم
  const [filters, setFilters] = useState({
    ...EMPTY,
    user_id: user,
    status: user ? '' : EMPTY.status,
  })
  const [page, setPage] = useState(1)
  const filterQuery = new URLSearchParams(
    Object.entries(filters).filter(([, v]) => v !== ''),
  ).toString()

  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.tickets.queue({ ...filters, page: String(page) }),
    queryFn: ({ signal }) =>
      api<QueueResponse>(`/system/tickets?page=${page}&${filterQuery}`, { signal }),
  })

  const set = (key: keyof typeof EMPTY, value: string) => {
    setFilters({ ...filters, [key]: value })
    setPage(1)
  }

  return (
    <div className="flex flex-col gap-5">
      <header>
        <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
          تیکت‌های پشتیبانی
        </h1>
        {data && (
          <p className="mt-1 text-body" style={{ color: 'var(--text-tertiary)' }}>
            {data.counts.open} تیکت باز · {data.counts.unanswered} بی‌پاسخ
          </p>
        )}
      </header>

      <Card title="فیلتر">
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <SelectField
            label="وضعیت"
            options={[{ value: 'open', label: 'همه‌ی باز' }, ...(data?.options.statuses ?? [])]}
            placeholder="همه"
            value={filters.status}
            onChange={(e) => set('status', e.target.value)}
          />
          <SelectField
            label="اولویت"
            options={data?.options.priorities ?? []}
            placeholder="همه"
            value={filters.priority}
            onChange={(e) => set('priority', e.target.value)}
          />
          <SelectField
            label="موضوع"
            options={data?.options.topics ?? []}
            placeholder="همه"
            value={filters.topic}
            onChange={(e) => set('topic', e.target.value)}
          />
          <label
            className="flex flex-col gap-1.5 text-body"
            style={{ color: 'var(--text-secondary)' }}
          >
            جست‌وجو
            <input
              value={filters.q}
              onChange={(e) => set('q', e.target.value)}
              placeholder="شماره، عنوان، متن، نام یا موبایل"
              className="field rounded-xl px-3 py-2 text-body"
            />
          </label>
          <JalaliDatePicker
            label="از تاریخ"
            value={filters.from}
            onChange={(v) => set('from', v)}
            maxToday
          />
          <JalaliDatePicker
            label="تا تاریخ"
            value={filters.to}
            onChange={(v) => set('to', v)}
            maxToday
          />
        </div>
      </Card>

      {filters.user_id && (
        <button
          onClick={() => {
            setFilters(EMPTY)
            setPage(1)
          }}
          className="self-start rounded-lg border px-3 py-1.5 text-small font-semibold"
          style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
        >
          فقط تیکت‌های یک کاربر نشان داده می‌شود · همه را نشان بده
        </button>
      )}

      {isLoading && <DashboardSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {data && (
        <Card title="صف">
          {data.data.length === 0 ? (
            <EmptyState message="تیکتی با این فیلتر نیست." />
          ) : (
            <TableRegion label="صف تیکت‌ها">
              <table className="w-full text-small" style={{ color: 'var(--text-primary)' }}>
                <thead>
                  <tr style={{ color: 'var(--text-tertiary)' }}>
                    {[
                      'شناسه',
                      'عنوان',
                      'موضوع',
                      'فرستنده',
                      'ثبت',
                      'وضعیت',
                      'اولویت',
                      'مسئول',
                      'آخرین فعالیت',
                      'پیام',
                    ].map((h) => (
                      <th key={h} className="whitespace-nowrap px-2 py-2 text-start">
                        {h}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {data.data.map((t) => (
                    <tr
                      key={t.id}
                      className="border-t"
                      style={{ borderColor: 'var(--border-subtle)' }}
                    >
                      <td className="whitespace-nowrap px-2 py-2">
                        <Link
                          to={`/system/tickets/${t.id}`}
                          style={{ color: 'var(--color-brand-600)' }}
                        >
                          {t.number}
                        </Link>
                      </td>
                      <td className="px-2 py-2">
                        <Link
                          to={`/system/tickets/${t.id}`}
                          className={t.isUnseen ? 'font-bold' : undefined}
                        >
                          {t.title}
                          {t.isUnseen && (
                            <span
                              className="ms-1.5 rounded-full px-2 py-0.5 text-tiny font-bold text-white"
                              style={{ backgroundColor: 'var(--color-brand-500)' }}
                            >
                              جدید
                            </span>
                          )}
                        </Link>
                      </td>
                      <td className="whitespace-nowrap px-2 py-2">{t.topicLabel}</td>
                      <td className="whitespace-nowrap px-2 py-2">{t.sender?.name ?? '—'}</td>
                      <td className="whitespace-nowrap px-2 py-2">{t.createdAt}</td>
                      <td className="px-2 py-2">
                        <TicketStatusBadge label={t.statusLabel} color={t.statusColor} />
                      </td>
                      <td className="whitespace-nowrap px-2 py-2">{t.priorityLabel}</td>
                      <td className="whitespace-nowrap px-2 py-2">{t.assignee?.name ?? '—'}</td>
                      <td className="whitespace-nowrap px-2 py-2">{t.lastActivityAt ?? '—'}</td>
                      <td className="px-2 py-2 tabular-nums">{t.repliesCount}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </TableRegion>
          )}
          <Pager meta={data.meta} onChange={setPage} noun="تیکت" />
        </Card>
      )}
    </div>
  )
}
