import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { FileText } from 'lucide-react'
import { Card, PageHeader, TableRegion } from '@/shared/ui/Card'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import type { PageMeta } from '@/shared/ui/Pager'
import { SearchInput } from '@/shared/ui/SearchInput'
import { CardListSkeleton, TableSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { api } from '@/shared/lib/api'
import { formatMoney, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useAuth } from '@/shared/stores/authStore'
import { FeatureGate } from '../communityParts'
import { ShelfBrowser } from './ShelfBrowser'
import { TermsCard, type UnitTerms } from './TermsForm'

interface PersonRow {
  id: number
  name: string
  phone: string | null
  unit: string | null
  relation: string
  ended: boolean
  rentRial: number | null
}

/** «قراردادها» (۱۶/۱۱؛ فقط تجاری): برای مدیر جدولِ افراد، برای واحد پوشه‌های خودش */
export function ContractsPage() {
  const { user } = useAuth()
  const manager = user?.role === 'complex_admin' || user?.role === 'super_admin'
  return (
    <FeatureGate feature="contracts" label="قراردادها">
      {manager ? <PeopleTable /> : <MyContracts />}
    </FeatureGate>
  )
}

function MyContracts() {
  useDocumentTitle('قراردادها')
  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="قراردادها"
        text="پوشه‌ها و فایل‌های این بخش فقط برای خود شماست؛ مدیر مجتمع آن‌ها را نمی‌بیند."
      />
      <ShelfBrowser shelf="mine" title="پوشه‌های من" />
    </div>
  )
}

function PeopleTable() {
  useDocumentTitle('قراردادها')
  const [q, setQ] = useState('')
  const list = useInfiniteList<PersonRow, { items: PersonRow[]; meta: PageMeta }>(
    queryKeys.contracts.people(q),
    (page, signal) =>
      api<{ data: PersonRow[]; meta: PageMeta }>(
        `/contracts/people?page=${page}&q=${encodeURIComponent(q)}`,
        { signal },
      ).then(({ data, meta }) => ({ items: data, meta })),
    (row) => row.id,
  )

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="قراردادها"
        text="روی نام هر نفر بزنید تا مبالغ، پوشه‌ها و فایل‌های قراردادش باز شود."
      >
        <Link
          to="/contracts/general"
          className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-small font-bold text-white"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          <FileText size={15} />
          قراردادهای دیگر
        </Link>
      </PageHeader>
      <Card>
        <div className="mb-4">
          <SearchInput onSearch={setQ} placeholder="نام، موبایل یا شماره واحد…" />
        </div>
        {list.isLoading && <TableSkeleton rows={6} columns={5} />}
        {list.error && <ErrorState error={list.error} onRetry={() => void list.refetch()} />}
        {list.first && list.rows.length === 0 && (
          <EmptyState
            message={q ? 'کسی با این جستجو نیست.' : 'هنوز مالک یا مستأجری در مجتمع نیست.'}
          />
        )}
        {list.rows.length > 0 && (
          <TableRegion label="افراد" list={list}>
            <table
              className="w-full min-w-[640px] text-small"
              style={{ color: 'var(--text-secondary)' }}
            >
              <thead style={{ color: 'var(--text-tertiary)' }}>
                <tr>
                  {['نام', 'موبایل', 'واحد', 'مالک / مستأجر', 'اجاره‌ی قرارداد (ریال)'].map(
                    (head) => (
                      <th key={head} className="px-2 pb-3 text-start font-medium">
                        {head}
                      </th>
                    ),
                  )}
                </tr>
              </thead>
              <tbody>
                {list.rows.map((row) => (
                  <tr
                    key={row.id}
                    className="border-t"
                    style={{ borderColor: 'var(--border-subtle)' }}
                  >
                    <td className="px-2 py-1.5">
                      <Link
                        to={`/contracts/people/${row.id}`}
                        className="flex min-h-11 items-center font-bold"
                        style={{ color: 'var(--color-brand-600)' }}
                      >
                        <span className="name-link">{row.name}</span>
                      </Link>
                    </td>
                    <td className="px-2 py-1.5 tabular-nums" dir="ltr">
                      <span className="block text-end">
                        {row.phone ? toPersianDigits(row.phone) : '—'}
                      </span>
                    </td>
                    <td className="px-2 py-1.5">{row.unit ?? '—'}</td>
                    <td className="px-2 py-1.5">
                      <span className="flex flex-wrap items-center gap-2">
                        {row.relation}
                        {row.ended && <ToneBadge label="رفته" />}
                      </span>
                    </td>
                    <td
                      className="px-2 py-1.5 font-semibold tabular-nums"
                      style={{ color: 'var(--text-primary)' }}
                    >
                      {row.rentRial === null ? '—' : formatMoney(row.rentRial)}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </TableRegion>
        )}
      </Card>
    </div>
  )
}

interface PersonResponse {
  person: { id: number; name: string; phone: string | null }
  units: UnitTerms[]
}

/** قراردادِ یک نفر: بالا مبالغِ هر واحد، زیرش پوشه‌ها و فایل‌ها */
export function ContractPersonPage() {
  const { id = '' } = useParams()
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.contracts.person(id),
    queryFn: ({ signal }) =>
      api<PersonResponse>(`/contracts/people/${encodeURIComponent(id)}`, { signal }),
  })
  useDocumentTitle(data ? `قرارداد ${data.person.name}` : 'قراردادها')

  return (
    <FeatureGate feature="contracts" label="قراردادها">
      <div className="flex flex-col gap-5">
        <PageHeader
          title={data ? `قرارداد ${data.person.name}` : 'قراردادها'}
          text={data?.person.phone ? toPersianDigits(data.person.phone) : undefined}
          back="/contracts"
        />
        {isLoading && <CardListSkeleton items={3} />}
        {error && <ErrorState error={error} onRetry={() => void refetch()} />}
        {data && (
          <>
            {data.units.map((unit) => (
              <TermsCard key={unit.unitId ?? 0} person={data.person.id} unit={unit} />
            ))}
            <ShelfBrowser shelf={`person-${data.person.id}`} title="پوشه‌ها و فایل‌های قرارداد" />
          </>
        )}
      </div>
    </FeatureGate>
  )
}

/** «قراردادهای دیگر»: بیمه، پیمانکار و هر قراردادی که طرفش یکی از افرادِ مجتمع نیست */
export function GeneralContractsPage() {
  useDocumentTitle('قراردادهای دیگر')
  return (
    <FeatureGate feature="contracts" label="قراردادها">
      <div className="flex flex-col gap-5">
        <PageHeader
          title="قراردادهای دیگر"
          text="بیمه، پیمانکاران و هر قرارداد عمومی مجتمع. فقط مدیر اصلی این بخش را می‌بیند."
          back="/contracts"
        />
        <ShelfBrowser shelf="general" title="پوشه‌ها و فایل‌ها" />
      </div>
    </FeatureGate>
  )
}
