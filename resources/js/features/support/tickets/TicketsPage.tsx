import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useQuery, useQueryClient, queryOptions } from '@tanstack/react-query'
import { LifeBuoy, Plus } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { DashboardSkeleton } from '@/shared/ui/Skeleton'
import { Pager } from '@/shared/ui/Pager'
import { queryKeys } from '@/shared/lib/queryKeys'
import { api } from '@/shared/lib/api'
import { toastSuccess } from '@/shared/lib/alert'
import { useDebounce, useDocumentTitle } from '@/shared/hooks'
import { NewTicketModal } from './NewTicketModal'
import { type Option, type PageMeta, type TicketSummary } from './ticketTypes'
import { TicketStatusBadge } from './TicketThread'

const STATES = [
  { value: '', label: 'همه' },
  { value: 'open', label: 'باز' },
  { value: 'closed', label: 'بسته' },
] as const

interface TicketsResponse {
  data: TicketSummary[]
  meta: PageMeta
  topics: Option[]
}

type State = (typeof STATES)[number]['value']

const inState = (ticket: TicketSummary, state: State) =>
  state === '' || (ticket.status === 'closed') === (state === 'closed')

const listQuery = (page: number, state: State, q: string) =>
  queryOptions({
    queryKey: queryKeys.tickets.list({ page, state, q }),
    queryFn: ({ signal }) =>
      api<TicketsResponse>(
        `/support/tickets?${new URLSearchParams({ page: String(page), state, q })}`,
        { signal },
      ),
  })

/**
 * «پشتیبانی» — تیکت‌های خودِ حساب (۱۴/۴؛ سندِ اولیه ۱۱.۷، سندِ واحد ۸۹ و ۶۵۹)، در هر چهار داشبورد. فقط تیکت‌های همین
 * حساب؛ مدیرِ مجتمع هم تیکتِ ساکنانش را نمی‌بیند (سرور).
 */
export function TicketsPage() {
  useDocumentTitle('پشتیبانی سامانه')
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [page, setPage] = useState(1)
  const [adding, setAdding] = useState(false)
  const [state, setState] = useState<State>('')
  const [search, setSearch] = useState('')
  const q = useDebounce(search.trim(), 300)

  const { data, error, isLoading, refetch } = useQuery({
    ...listQuery(page, state, q),
    // تا جوابِ دکمه‌ی تازه برسد، همان فهرست با فیلترِ درست دیده می‌شود، نه تیکت‌های دکمه‌ی قبلی
    placeholderData: (previous) =>
      previous && { ...previous, data: previous.data.filter((ticket) => inState(ticket, state)) },
    staleTime: 0,
    refetchInterval: 15_000,
  })

  // «همه»، «باز» و «بسته» از پیش آماده‌اند تا جابه‌جایی منتظرِ سرور نماند («جزئیات ۴»، بندِ ۱)
  useEffect(() => {
    STATES.forEach(({ value }) => void queryClient.prefetchQuery(listQuery(1, value, '')))
  }, [queryClient])

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
            پشتیبانی سامانه
          </h1>
          <p className="mt-1 text-body" style={{ color: 'var(--text-tertiary)' }}>
            پرسش یا مشکلتان را برای تیم ساکنا بفرستید؛ پاسخ را همین‌جا و در اعلان‌ها می‌بینید.
          </p>
        </div>
        <button
          onClick={() => setAdding(true)}
          disabled={!data}
          className="flex items-center gap-1.5 rounded-lg px-3 py-2 text-small font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          <Plus size={14} />
          تیکت جدید
        </button>
      </header>

      {isLoading && <DashboardSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {data && (
        <Card title="تیکت‌های من">
          <div className="sticky-tools mb-3 flex flex-wrap items-center gap-2">
            {STATES.map((option) => (
              <button
                key={option.value}
                type="button"
                aria-pressed={state === option.value}
                onClick={() => {
                  setState(option.value)
                  setPage(1)
                }}
                className="rounded-lg border px-3 py-1.5 text-small font-semibold"
                style={
                  state === option.value
                    ? {
                        borderColor: 'var(--color-brand-500)',
                        backgroundColor: 'var(--color-brand-500)',
                        color: '#fff',
                      }
                    : { borderColor: 'var(--border-default)', color: 'var(--text-primary)' }
                }
              >
                {option.label}
              </button>
            ))}
            <input
              type="search"
              value={search}
              onChange={(event) => {
                setSearch(event.target.value)
                setPage(1)
              }}
              aria-label="جست‌وجو در تیکت‌ها"
              placeholder="عنوان یا متن پیام"
              className="field min-w-0 flex-1 rounded-xl px-3 py-2 text-body"
            />
          </div>
          {data.data.length === 0 ? (
            <EmptyState
              message={state || q ? 'تیکتی با این جست‌وجو نیست.' : 'هنوز تیکتی ثبت نکرده‌اید.'}
            />
          ) : (
            <ul className="flex flex-col gap-2">
              {data.data.map((ticket) => (
                <li key={ticket.id}>
                  <Link
                    to={`/tickets/${ticket.id}`}
                    className="flex flex-wrap items-center justify-between gap-3 rounded-xl px-3.5 py-3"
                    style={{ backgroundColor: 'var(--surface-sunken)' }}
                  >
                    <div className="min-w-0">
                      <p
                        className="flex items-center gap-2 truncate text-body font-semibold"
                        style={{ color: 'var(--text-primary)' }}
                      >
                        <LifeBuoy size={14} className="shrink-0" />
                        {ticket.title}
                        {ticket.hasUnreadReply && (
                          <span
                            className="rounded-full px-2 py-0.5 text-tiny font-bold text-white"
                            style={{ backgroundColor: 'var(--color-brand-500)' }}
                          >
                            پاسخ جدید
                          </span>
                        )}
                      </p>
                      <p className="mt-0.5 text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                        {ticket.topicLabel} · ثبت: {ticket.createdAt}
                        {ticket.lastActivityAt && ` · آخرین تغییر: ${ticket.lastActivityAt}`} ·{' '}
                        {ticket.repliesCount} پیام
                      </p>
                      {ticket.lastMessage && (
                        <p
                          className="mt-1 truncate text-small"
                          style={{ color: 'var(--text-secondary)' }}
                        >
                          {`${ticket.lastMessage.fromStaff ? 'پشتیبانی' : 'شما'}: ${ticket.lastMessage.preview}`}
                        </p>
                      )}
                    </div>
                    <TicketStatusBadge label={ticket.statusLabel} color={ticket.statusColor} />
                  </Link>
                </li>
              ))}
            </ul>
          )}
          <Pager meta={data.meta} onChange={setPage} noun="تیکت" />
        </Card>
      )}

      {adding && data && (
        <NewTicketModal
          topics={data.topics}
          onClose={() => setAdding(false)}
          onCreated={(ticket, message) => {
            setAdding(false)
            toastSuccess(message)
            // همان لحظه در «همه» و «باز» بنشیند؛ بعد هر سه فهرست از سرور تازه می‌شوند
            queryClient.setQueriesData<TicketsResponse>(
              {
                predicate: ({ queryKey }) => {
                  const params = queryKey[2] as Parameters<typeof queryKeys.tickets.list>[0]
                  return (
                    queryKey[0] === 'tickets' &&
                    queryKey[1] === 'list' &&
                    params.page === 1 &&
                    params.q === '' &&
                    inState(ticket, params.state as State)
                  )
                },
              },
              (old) =>
                old && {
                  ...old,
                  data: [ticket, ...old.data.filter((row) => row.id !== ticket.id)],
                },
            )
            void queryClient.invalidateQueries({
              queryKey: queryKeys.tickets.all(),
              refetchType: 'all',
            })
            void navigate(`/tickets/${ticket.id}`)
          }}
        />
      )}
    </div>
  )
}
