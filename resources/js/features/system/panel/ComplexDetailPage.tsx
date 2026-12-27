import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { ArrowRight } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { Pager, type PageMeta } from '@/shared/ui/Pager'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { api } from '@/shared/lib/api'
import { formatMoney, formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { AuditList, Fact } from './panelParts'

interface ComplexDetail {
  identity: {
    id: number
    name: string
    brandName: string | null
    typeLabel: string
    address: string | null
    city: string | null
    province: string | null
    postalCode: string | null
    description: string | null
    facilities: string[]
    isActive: boolean
    suspensionReason: string | null
    isComplete: boolean
    createdAt: string | null
  }
  structure: {
    buildings: number
    blocks: number
    floors: number | null
    units: number
    occupied: number
    vacant: number
    structure: string | null
    commonAreas: string | null
    members: number
  }
  managers: {
    id: number
    name: string
    phone: string | null
    accountActive: boolean
    isPrimary: boolean
    status: string
    startedAt: string | null
    endedAt: string | null
    lastSeenAt: string | null
    permissions: string[]
  }[]
  subscriptions: {
    id: number
    plan: string
    statusLabel: string
    amount: number
    startsAt: string | null
    endsAt: string | null
    paidAt: string | null
    reference: string | null
  }[]
  settlement: {
    holder: string
    iban: string
    status: string
    submittedAt: string | null
  } | null
  backups: number
  history: {
    id: number
    action: string
    description: string | null
    actor: string | null
    at: string | null
    requestId: string | null
  }[]
}

interface UnitRow {
  id: number
  number: string
  block: string | null
  floor: number | null
  area: string | number | null
  type: string | null
  rooms: number | null
  parking: string | null
  storage: string | null
  occupancy: string | null
  isComplete: boolean
  residents: { id: number; name: string; relation: string; isCurrent: boolean }[]
}

function UnitsCard({ complexId }: { complexId: string }) {
  const [page, setPage] = useState(1)
  const { data } = useQuery({
    queryKey: queryKeys.platform.list(`complex-units:${complexId}`, page),
    queryFn: ({ signal }) =>
      api<{ data: UnitRow[]; meta: PageMeta }>(
        `/system/complexes/${complexId}/units?page=${page}`,
        {
          signal,
        },
      ),
  })

  return (
    <Card title="واحدها">
      {!data ? (
        <TableSkeleton />
      ) : (
        <ul
          aria-label="واحدها"
          className="flex flex-col gap-2 text-small"
          style={{ color: 'var(--text-secondary)' }}
        >
          {data.data.map((unit) => (
            <li
              key={unit.id}
              className="flex flex-col gap-1 rounded-xl px-3 py-2"
              style={{ backgroundColor: 'var(--surface-sunken)' }}
            >
              <strong style={{ color: 'var(--text-primary)' }}>واحد {unit.number}</strong>
              <span className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                {[
                  unit.block && `بلوک ${unit.block}`,
                  unit.floor != null && `طبقه ${formatNumber(unit.floor)}`,
                  unit.type,
                  unit.rooms != null && `${formatNumber(unit.rooms)} اتاق`,
                  unit.parking && `پارکینگ ${unit.parking}`,
                  unit.storage && `انباری ${unit.storage}`,
                  unit.isComplete ? 'تکمیل‌شده' : 'اطلاعات ناقص',
                ]
                  .filter(Boolean)
                  .join(' · ')}
              </span>
              <span>
                {unit.residents.length === 0
                  ? 'بدون ساکن'
                  : unit.residents.map((r) => (
                      <Link
                        key={`${r.id}-${r.relation}`}
                        to={`/system/members/${r.id}`}
                        className="me-2 underline"
                      >
                        {r.name} ({r.relation}
                        {r.isCurrent ? '' : '، قبلی'})
                      </Link>
                    ))}
              </span>
            </li>
          ))}
        </ul>
      )}
      {data && <Pager meta={data.meta} onChange={setPage} noun="واحد" />}
    </Card>
  )
}

/** جزئیاتِ کاملِ مجتمع برای سوپر ادمین (سند ۱۴–۱۵): فقط خواندن از داده‌ی اصلی؛ شبا پوشیده است و هر مشاهده در audit می‌ماند. */
export function ComplexDetailPage() {
  useDocumentTitle('جزئیات مجتمع')
  const { id = '' } = useParams()
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.platform.list(`complex:${id}`, 1),
    queryFn: ({ signal }) => api<ComplexDetail>(`/system/complexes/${id}/details`, { signal }),
  })

  return (
    <div className="flex flex-col gap-5">
      <Link
        to="/system/complexes"
        className="flex items-center gap-1 text-small"
        style={{ color: 'var(--text-secondary)' }}
      >
        <ArrowRight size={14} />
        مجتمع‌ها
      </Link>
      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data && (
        <>
          <header className="flex flex-wrap items-center gap-2">
            <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
              {data.identity.name}
            </h1>
            <ToneBadge
              label={data.identity.isActive ? 'فعال' : 'تعلیق‌شده'}
              color={data.identity.isActive ? 'emerald' : 'rose'}
            />
          </header>

          <Card title="اطلاعات هویتی">
            <div className="grid gap-3 sm:grid-cols-3">
              <Fact label="شناسه">{formatNumber(data.identity.id)}</Fact>
              <Fact label="نوع">{data.identity.typeLabel}</Fact>
              <Fact label="نام تجاری">{data.identity.brandName}</Fact>
              <Fact label="استان و شهر">
                {[data.identity.province, data.identity.city].filter(Boolean).join('، ') || null}
              </Fact>
              <Fact label="کد پستی">{data.identity.postalCode}</Fact>
              <Fact label="آدرس">{data.identity.address}</Fact>
              <Fact label="تکمیل اطلاعات">{data.identity.isComplete ? 'کامل' : 'ناقص'}</Fact>
              <Fact label="تاریخ ایجاد">{data.identity.createdAt}</Fact>
              <Fact label="دلیل تعلیق">{data.identity.suspensionReason}</Fact>
              <Fact label="امکانات">{data.identity.facilities.join('، ') || null}</Fact>
            </div>
          </Card>

          <Card title="اطلاعات ساختاری">
            <div className="grid gap-3 sm:grid-cols-4">
              <Fact label="ساختمان">{formatNumber(data.structure.buildings)}</Fact>
              <Fact label="بلوک">{formatNumber(data.structure.blocks)}</Fact>
              <Fact label="بالاترین طبقه">
                {data.structure.floors === null ? null : formatNumber(data.structure.floors)}
              </Fact>
              <Fact label="واحد">{formatNumber(data.structure.units)}</Fact>
              <Fact label="واحد دارای ساکن">{formatNumber(data.structure.occupied)}</Fact>
              <Fact label="واحد خالی">{formatNumber(data.structure.vacant)}</Fact>
              <Fact label="عضو فعال">{formatNumber(data.structure.members)}</Fact>
              <Fact label="بخش‌های مشترک">{data.structure.commonAreas}</Fact>
            </div>
          </Card>

          <Card title="مدیران">
            <ul
              aria-label="مدیران"
              className="flex flex-col gap-2 text-small"
              style={{ color: 'var(--text-secondary)' }}
            >
              {data.managers.map((m) => (
                <li key={`${m.id}-${m.startedAt}`}>
                  <Link
                    to={`/system/members/${m.id}`}
                    className="font-bold"
                    style={{ color: 'var(--text-primary)' }}
                  >
                    {m.name}
                  </Link>
                  {m.isPrimary && ' · مدیر اصلی'}
                  {` · ${m.status}`}
                  {m.phone && (
                    <span dir="ltr" className="ms-1">
                      {m.phone}
                    </span>
                  )}
                  <p className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                    {[
                      m.startedAt && `شروع: ${m.startedAt}`,
                      m.endedAt && `پایان: ${m.endedAt}`,
                      m.lastSeenAt && `آخرین فعالیت: ${m.lastSeenAt}`,
                      m.accountActive ? null : 'حساب غیرفعال',
                    ]
                      .filter(Boolean)
                      .join(' · ')}
                  </p>
                  <p className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                    {m.permissions.join('، ') || 'بدون مجوز'}
                  </p>
                </li>
              ))}
            </ul>
          </Card>

          <UnitsCard complexId={id} />

          <Card title="اشتراک و پرداخت پلن">
            {data.subscriptions.length === 0 ? (
              <p className="text-small" style={{ color: 'var(--text-tertiary)' }}>
                سفارشی ثبت نشده است.
              </p>
            ) : (
              <ul
                aria-label="اشتراک‌ها"
                className="flex flex-col gap-1.5 text-small"
                style={{ color: 'var(--text-secondary)' }}
              >
                {data.subscriptions.map((s) => (
                  <li key={s.id}>
                    <strong style={{ color: 'var(--text-primary)' }}>{s.plan}</strong>
                    {` · ${s.statusLabel} · ${formatMoney(s.amount)} ریال`}
                    {[s.startsAt && ` · از ${s.startsAt}`, s.endsAt && ` تا ${s.endsAt}`]
                      .filter(Boolean)
                      .join('')}
                    {s.reference && (
                      <span dir="ltr" className="ms-1 text-tiny">
                        {s.reference}
                      </span>
                    )}
                  </li>
                ))}
              </ul>
            )}
          </Card>

          <Card title="حساب تسهیم">
            {data.settlement ? (
              <div className="grid gap-3 sm:grid-cols-3">
                <Fact label="صاحب حساب">{data.settlement.holder}</Fact>
                <Fact label="شبا (پوشیده)">
                  <span dir="ltr">{data.settlement.iban}</span>
                </Fact>
                <Fact label="وضعیت">{data.settlement.status}</Fact>
              </div>
            ) : (
              <p className="text-small" style={{ color: 'var(--text-tertiary)' }}>
                حسابی ثبت نشده است.
              </p>
            )}
          </Card>

          <Card title="تاریخچه">
            <AuditList rows={data.history} />
          </Card>
        </>
      )}
    </div>
  )
}
