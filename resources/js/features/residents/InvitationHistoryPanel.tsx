import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { Pager } from '@/shared/ui/Pager'
import { queryKeys } from '@/shared/lib/queryKeys'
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
export function InvitationHistoryPanel() {
  const [kind, setKind] = useState<'invites' | 'requests'>('invites')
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
          aria-label="نوع"
          value={kind}
          onChange={(e) => {
            setKind(e.target.value as 'invites' | 'requests')
            setStatus('')
            setPage(1)
          }}
          className="field rounded-lg px-2.5 py-1.5 text-small"
        >
          <option value="invites">دعوت‌های مستقیم</option>
          <option value="requests">درخواست‌های عضویت</option>
        </select>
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
