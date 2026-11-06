import { Link, useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { ArrowRight } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { api } from '@/shared/lib/api'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { AuditList, Fact } from './panelParts'

interface MemberDetail {
  profile: {
    id: number
    name: string
    phone: string | null
    username: string | null
    roleLabel: string
    isActive: boolean
    phoneVerified: boolean
    createdAt: string | null
    lastSeenAt: string | null
  }
  memberships: {
    id: number
    complexId: number
    complex: string | null
    roleLabel: string
    status: string
    isPrimary: boolean
    isCurrent: boolean
    startedAt: string | null
    endedAt: string | null
    endReason: string | null
  }[]
  units: {
    unit: string
    complex: string
    relation: string
    isCurrent: boolean
    from: string | null
    to: string | null
  }[]
  recoveries: { id: number; status: string; createdAt: string | null }[]
  tickets: { id: number; title: string; statusLabel: string }[]
  history: {
    id: number
    action: string
    description: string | null
    actor: string | null
    at: string | null
    requestId: string | null
  }[]
}

/**
 * جزئیاتِ حساب برای سوپر ادمین (سند ۱۸): عضویت‌های جاری و تاریخی، واحدها، تیکت و بازیابی. رمز و پیام‌های خصوصی هرگز نمی‌آیند و دیدن حقِ تغییرِ نقش نمی‌دهد.
 */
export function MemberDetailPage() {
  useDocumentTitle('جزئیات حساب')
  const { id = '' } = useParams()
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.platform.list(`member:${id}`, 1),
    queryFn: ({ signal }) => api<MemberDetail>(`/system/members/${id}/details`, { signal }),
  })

  return (
    <div className="flex flex-col gap-5">
      <Link
        to="/system/members"
        className="flex items-center gap-1 text-small"
        style={{ color: 'var(--text-secondary)' }}
      >
        <ArrowRight size={14} />
        کاربران
      </Link>
      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data && (
        <>
          <header className="flex flex-wrap items-center gap-2">
            <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
              {data.profile.name || 'بی نام'}
            </h1>
            <ToneBadge
              label={data.profile.isActive ? 'فعال' : 'غیرفعال'}
              color={data.profile.isActive ? 'emerald' : 'rose'}
            />
          </header>

          <Card title="پروفایل">
            <div className="grid gap-3 sm:grid-cols-3">
              <Fact label="شناسه">{formatNumber(data.profile.id)}</Fact>
              <Fact label="شماره">
                <span dir="ltr">{data.profile.phone}</span>
              </Fact>
              <Fact label="نام کاربری">{data.profile.username}</Fact>
              <Fact label="نقش">{data.profile.roleLabel}</Fact>
              <Fact label="تأیید شماره">
                {data.profile.phoneVerified ? 'تأییدشده' : 'تأییدنشده'}
              </Fact>
              <Fact label="ثبت‌نام">{data.profile.createdAt}</Fact>
              <Fact label="آخرین فعالیت">{data.profile.lastSeenAt}</Fact>
            </div>
          </Card>

          <Card title="عضویت‌ها">
            <ul
              aria-label="عضویت‌ها"
              className="flex flex-col gap-1.5 text-small"
              style={{ color: 'var(--text-secondary)' }}
            >
              {data.memberships.map((m) => (
                <li key={m.id}>
                  <Link
                    to={`/system/complexes/${m.complexId}`}
                    className="font-bold"
                    style={{ color: 'var(--text-primary)' }}
                  >
                    {m.complex}
                  </Link>
                  {` · ${m.roleLabel}${m.isPrimary ? ' (اصلی)' : ''} · ${m.isCurrent ? 'جاری' : 'پایان‌یافته'}`}
                  <span className="ms-1 text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                    {[m.startedAt, m.endedAt && `تا ${m.endedAt}`, m.endReason]
                      .filter(Boolean)
                      .join(' · ')}
                  </span>
                </li>
              ))}
              {data.memberships.length === 0 && <li>عضویتی ندارد.</li>}
            </ul>
          </Card>

          <Card title="واحدها">
            <ul
              aria-label="واحدهای حساب"
              className="flex flex-col gap-1.5 text-small"
              style={{ color: 'var(--text-secondary)' }}
            >
              {data.units.map((u) => (
                <li key={`${u.complex}-${u.unit}-${u.from}`}>
                  {`واحد ${u.unit}، ${u.complex} · ${u.relation} · ${u.isCurrent ? 'جاری' : 'پیشین'}`}
                </li>
              ))}
              {data.units.length === 0 && <li>واحدی ندارد.</li>}
            </ul>
          </Card>

          <Card title="تیکت‌ها و بازیابی">
            <ul
              className="flex flex-col gap-1.5 text-small"
              style={{ color: 'var(--text-secondary)' }}
            >
              {data.tickets.map((t) => (
                <li key={t.id}>
                  <Link to={`/system/tickets/${t.id}`} className="underline">
                    {t.title}
                  </Link>
                  {` · ${t.statusLabel}`}
                </li>
              ))}
              {data.recoveries.map((r) => (
                <li key={r.id}>{`درخواست بازیابی · ${r.status} · ${r.createdAt ?? ''}`}</li>
              ))}
              {data.tickets.length + data.recoveries.length === 0 && <li>موردی نیست.</li>}
            </ul>
          </Card>

          <Card title="سابقه">
            <AuditList rows={data.history} />
          </Card>
        </>
      )}
    </div>
  )
}
