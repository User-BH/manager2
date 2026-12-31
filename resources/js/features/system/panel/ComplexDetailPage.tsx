import { useState } from 'react'
import { useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Building2, DoorOpen, Eye } from 'lucide-react'
import {
  ComplexInformationForm,
  type ComplexInformation,
} from '@/shared/information/ComplexInformationForm'
import {
  UnitInformationForm,
  type MyUnitInformation,
} from '@/shared/information/UnitInformationForm'
import { PageHeader, SectionCards } from '@/shared/ui/Card'
import { ErrorState } from '@/shared/ui/PageState'
import { FilterSelect, SearchInput } from '@/shared/ui/SearchInput'
import { FormSkeleton } from '@/shared/ui/Skeleton'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { useDocumentTitle } from '@/shared/hooks'
import { api } from '@/shared/lib/api'
import { formatNumber, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import type { PageMeta } from '@/shared/ui/Pager'
import { PanelTable, RowAction, StateMark } from './tableParts'

interface Header {
  id: number
  name: string
  typeLabel: string
  isSuspended: boolean
  isClosed: boolean
  createdAt: string | null
}

function useHeader(id: string | undefined) {
  return useQuery({
    queryKey: queryKeys.platform.list(`complex:${id}`, 1),
    queryFn: ({ signal }) => api<Header>(`/system/complexes/${id}/details`, { signal }),
  })
}

/** «نمای کلی» ِ یک مجتمع («جزئیات ۷»، بندِ ۲): دو کارتِ «اطلاعات مجتمع» و «اطلاعات واحدها»؛ همه فقط خواندنی */
export function ComplexDetailPage() {
  const { id } = useParams()
  useDocumentTitle('نمای کلی مجتمع')
  const { data, error, isLoading, refetch } = useHeader(id)

  if (isLoading) return <FormSkeleton />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data) return null

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title={data.name}
        back="/system/complexes"
        text={
          <>
            {[data.typeLabel, data.createdAt && `ثبت در ${data.createdAt}`]
              .filter(Boolean)
              .join(' · ')}
            {data.isSuspended && <StateMark label={data.isClosed ? 'حذف‌شده' : 'تعلیق‌شده'} />}
          </>
        }
      />
      <SectionCards
        cards={[
          {
            to: `/system/complexes/${id}/information`,
            icon: Building2,
            title: 'اطلاعات مجتمع',
            text: 'همان فرمی که مدیر در داشبوردش پر کرده است، فقط برای خواندن.',
          },
          {
            to: `/system/complexes/${id}/people`,
            icon: DoorOpen,
            title: 'اطلاعات واحدها',
            text: 'مدیران، مالک‌ها و مستأجرهای این مجتمع به ترتیب شماره‌ی واحد.',
          },
        ]}
      />
    </div>
  )
}

export function ComplexInformationView() {
  const { id } = useParams()
  useDocumentTitle('اطلاعات مجتمع')
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.platform.list(`complex:${id}:information`, 1),
    queryFn: ({ signal }) =>
      api<ComplexInformation>(`/system/complexes/${id}/information`, { signal }),
  })

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title={data?.information.name ?? 'اطلاعات مجتمع'}
        text="این فرم فقط خواندنی است؛ مدیر مجتمع آن را در داشبورد خودش ویرایش می‌کند."
        back={`/system/complexes/${id}`}
      />
      {isLoading && <FormSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data && <ComplexInformationForm data={data} />}
    </div>
  )
}

interface Person {
  key: string
  userId: number
  name: string
  phone: string | null
  role: string
  roleLabel: string
  unitNumber: string | null
}

const FILTERS = [
  ['managers', 'مدیران'],
  ['units', 'واحدها'],
  ['owners', 'مالک‌ها'],
  ['tenants', 'مستأجرها'],
] as const

/** «اطلاعات واحدها»: اول مدیران و بعد واحدها به ترتیبِ شماره؛ هر مالک و هر مستأجر یک ردیف */
export function ComplexPeoplePage() {
  const { id } = useParams()
  useDocumentTitle('اطلاعات واحدها')
  const header = useHeader(id)
  const [q, setQ] = useState('')
  const [filter, setFilter] = useState('')
  const list = useInfiniteList<Person>(
    queryKeys.platform.list(`complex:${id}:people:${filter}:${q}`, 0),
    async (page, signal) => {
      const query = new URLSearchParams({ page: String(page), q, filter })
      const { data, meta } = await api<{ data: Person[]; meta: PageMeta }>(
        `/system/complexes/${id}/people?${query.toString()}`,
        { signal },
      )
      return { items: data, meta }
    },
    (row) => row.key,
  )

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="اطلاعات واحدها"
        text={[header.data?.name, !list.isLoading && `${formatNumber(list.total)} ردیف`]
          .filter(Boolean)
          .join(' · ')}
        back={`/system/complexes/${id}`}
      />
      <div className="flex flex-wrap items-center gap-2">
        <SearchInput placeholder="نام، موبایل یا شماره واحد…" onSearch={setQ} />
        <FilterSelect
          label="فیلتر"
          all="همه"
          value={filter}
          options={FILTERS}
          onChange={setFilter}
        />
      </div>
      <PanelTable
        label="اطلاعات واحدها"
        list={list}
        keyOf={(row) => row.key}
        empty={q || filter ? 'کسی با این مشخصات پیدا نشد.' : 'هنوز کسی عضو این مجتمع نشده است.'}
        columns={[
          { title: 'نام و نام خانوادگی', strong: true, cell: (row) => row.name || '—' },
          {
            title: 'شماره موبایل',
            cell: (row) => <bdi>{row.phone ? toPersianDigits(row.phone) : '—'}</bdi>,
          },
          { title: 'سمت', cell: (row) => row.roleLabel },
          {
            title: 'شماره واحد',
            cell: (row) =>
              row.role === 'complex_admin'
                ? '—'
                : row.unitNumber
                  ? toPersianDigits(row.unitNumber)
                  : 'واحد ننوشته',
          },
        ]}
        actions={(row) =>
          row.role === 'complex_admin' ? null : (
            <RowAction
              label="نمای کلی"
              name={row.name}
              icon={Eye}
              tone="brand"
              to={`/system/complexes/${id}/people/${row.userId}`}
            />
          )
        }
      />
    </div>
  )
}

/** «نمای کلی» ِ یک واحد: همان فرمِ «اطلاعات واحد» که خودش پر کرده */
export function ComplexUnitView() {
  const { id, userId } = useParams()
  useDocumentTitle('اطلاعات واحد')
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.platform.list(`complex:${id}:unit:${userId}`, 1),
    queryFn: ({ signal }) =>
      api<MyUnitInformation & { person: { name: string; phone: string | null } }>(
        `/system/complexes/${id}/people/${userId}/unit`,
        { signal },
      ),
  })

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title={data?.person.name ?? 'اطلاعات واحد'}
        text={
          data &&
          [
            data.person.phone && toPersianDigits(data.person.phone),
            data.savedAt ? 'فقط خواندنی' : 'این عضو هنوز فرمش را پر نکرده است.',
          ]
            .filter(Boolean)
            .join(' · ')
        }
        back={`/system/complexes/${id}/people`}
      />
      {isLoading && <FormSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data && <UnitInformationForm data={data} />}
    </div>
  )
}
