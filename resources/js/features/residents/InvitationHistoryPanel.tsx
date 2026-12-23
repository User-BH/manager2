import { useState } from 'react'
import { Trash2 } from 'lucide-react'
import { useQuery } from '@tanstack/react-query'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { Pager } from '@/shared/ui/Pager'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useAction } from '@/shared/hooks/useAction'
import { api } from '@/shared/lib/api'

interface HistoryRow {
  id: number
  phone: string | null
  name: string | null
  roleLabel: string
  unitLabel: string | null
  invitedBy: string | null
  status: string
  statusLabel: string
  createdAt: string | null
  respondedAt: string | null
}

interface HistoryResponse {
  data: HistoryRow[]
  meta: { currentPage: number; lastPage: number; total: number }
}

const STATUSES = {
  invites: [
    ['pending', 'در انتظار'],
    ['accepted', 'پذیرفته‌شده'],
    ['expired', 'منقضی‌شده'],
    ['revoked', 'لغوشده'],
    ['declined', 'ردشده'],
  ],
  requests: [
    ['pending', 'در انتظار'],
    ['accepted', 'تأییدشده'],
    ['declined', 'ردشده'],
  ],
} as const

/**
 * تاریخچه‌ی دعوت‌ها و درخواست‌های عضویت (۱۴/۵؛ سندِ مدیر ۸.۱ و ۸.۸). فقط سابقه: پیوند و توکن این‌جا نیست، و لغوِ دعوت
 * عضویتی را که پیش‌تر ساخته شده برنمی‌دارد (سرور).
 */
export function InvitationHistoryPanel({ kind }: { kind: 'invites' | 'requests' }) {
  const { run, pendingKey } = useAction()
  const [status, setStatus] = useState('')
  const [page, setPage] = useState(1)

  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.sentInvitations.history({ kind, status, page }),
    queryFn: ({ signal }) =>
      api<HistoryResponse>(`/sent-invitations/history?page=${page}&kind=${kind}&status=${status}`, {
        signal,
      }),
  })

  return (
    <div className="flex flex-col gap-3">
      <div className="flex flex-wrap items-center gap-2">
        <select
          aria-label="وضعیت"
          value={status}
          onChange={(e) => {
            setStatus(e.target.value)
            setPage(1)
          }}
          className="field rounded-lg px-2.5 py-1.5 text-small"
        >
          <option value="">همه‌ی وضعیت‌ها</option>
          {STATUSES[kind].map(([value, label]) => (
            <option key={value} value={value}>
              {label}
            </option>
          ))}
        </select>
        <button
          type="button"
          disabled={pendingKey !== null || !data?.data.length}
          onClick={() =>
            void run(() => api(`/sent-invitations/history?kind=${kind}`, { method: 'DELETE' }), {
              confirm: {
                title: 'تاریخچه پاک شود؟',
                text: 'ردیف‌های بسته‌شده دیگر در این فهرست دیده نمی‌شوند. آن‌چه هنوز در انتظار است می‌ماند.',
                confirmLabel: 'پاک کن',
                danger: true,
              },
              success: 'تاریخچه پاک شد.',
              invalidate: [queryKeys.sentInvitations.all()],
              onDone: () => setPage(1),
            })
          }
          className="ms-auto flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-small font-semibold disabled:opacity-50"
          style={{ borderColor: 'var(--border-default)', color: 'var(--color-danger)' }}
        >
          <Trash2 size={13} />
          پاک کردن تاریخچه
        </button>
      </div>

      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {data &&
        (data.data.length === 0 ? (
          <EmptyState message="سابقه‌ای نیست." />
        ) : (
          <ul className="flex flex-col gap-2">
            {data.data.map((row) => (
              <li
                key={row.id}
                className="flex flex-wrap items-center justify-between gap-2 rounded-xl px-3 py-2.5"
                style={{ backgroundColor: 'var(--surface-sunken)' }}
              >
                <div className="min-w-0">
                  <p className="text-small font-bold" style={{ color: 'var(--text-primary)' }}>
                    {row.name && <span className="me-2">{row.name}</span>}
                    <span dir="ltr" className="tabular-nums">
                      {row.phone}
                    </span>
                  </p>
                  <p className="mt-0.5 text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                    {[
                      row.roleLabel,
                      row.unitLabel,
                      row.invitedBy && `دعوت‌کننده: ${row.invitedBy}`,
                      row.createdAt && `ثبت: ${row.createdAt}`,
                      row.respondedAt && `پاسخ: ${row.respondedAt}`,
                    ]
                      .filter(Boolean)
                      .join(' · ')}
                  </p>
                </div>
                <span
                  className="text-small font-semibold"
                  style={{ color: 'var(--text-secondary)' }}
                >
                  {row.statusLabel}
                </span>
              </li>
            ))}
          </ul>
        ))}
      {data && <Pager meta={data.meta} onChange={setPage} noun="سابقه" />}
    </div>
  )
}
