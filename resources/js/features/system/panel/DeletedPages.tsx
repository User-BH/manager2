import { useState } from 'react'
import { PageHeader } from '@/shared/ui/Card'
import { DateSelects, SearchInput } from '@/shared/ui/SearchInput'
import { useDocumentTitle } from '@/shared/hooks'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { api } from '@/shared/lib/api'
import { formatNumber, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { PanelTable } from './tableParts'

interface Deleted {
  id: number
  name: string
  /** «۱۴۰۵/۱۰/۱۱ ۱۹:۲۰» به وقتِ تهران */
  deletedAt: string
  deletedBy: string | null
  reason: string | null
  since: string | null
}

interface DeletedComplex extends Deleted {
  typeLabel: string | null
  units: number | null
  members: number | null
  manager: string | null
  managerPhone: string | null
}

interface DeletedMember extends Deleted {
  phone: string | null
  roleLabel: string | null
  complexes: { name: string; role: string }[]
}

interface Meta {
  currentPage: number
  lastPage: number
  total: number
}

function useDeleted<T extends Deleted>(kind: 'complexes' | 'members') {
  const [q, setQ] = useState('')
  const [date, setDate] = useState('')
  const list = useInfiniteList<T>(
    queryKeys.system.deleted(kind, { q, date }),
    async (page, signal) => {
      const query = new URLSearchParams({ page: String(page), q, date })
      const { data, meta } = await api<{ data: T[]; meta: Meta }>(
        `/system/${kind}/deleted?${query.toString()}`,
        { signal },
      )
      return { items: data, meta }
    },
    (row) => row.id,
  )
  return { list, date, setQ, setDate, filtered: q !== '' || date !== '' }
}

const note = { color: 'var(--text-tertiary)' }

/** تاریخ و ساعتِ حذف و کسی که حذف کرده */
function When({ row }: { row: Deleted }) {
  return (
    <>
      <bdi className="font-semibold tabular-nums" style={{ color: 'var(--text-primary)' }}>
        {row.deletedAt}
      </bdi>
      {row.deletedBy && (
        <span className="mt-0.5 block text-tiny" style={note}>
          توسط {row.deletedBy}
        </span>
      )}
    </>
  )
}

export function DeletedComplexesPage() {
  useDocumentTitle('مجتمع‌های حذف‌شده')
  const { list, date, setQ, setDate, filtered } = useDeleted<DeletedComplex>('complexes')

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="مجتمع‌های حذف‌شده"
        text={list.isLoading ? 'در حال بارگذاری…' : `${formatNumber(list.total)} مجتمع`}
        back="/system/complexes"
      />
      <div className="flex flex-wrap items-center gap-2">
        <SearchInput placeholder="نام مجتمع…" onSearch={setQ} />
        <DateSelects value={date} onChange={setDate} />
      </div>
      <PanelTable
        label="مجتمع‌های حذف‌شده"
        list={list}
        keyOf={(row) => row.id}
        empty={filtered ? 'در این بازه مجتمعی حذف نشده است.' : 'تا حالا هیچ مجتمعی حذف نشده است.'}
        columns={[
          {
            title: 'نام مجتمع',
            strong: true,
            cell: (row) => (
              <>
                {row.name}
                {row.reason && (
                  <span className="mt-0.5 block text-tiny font-normal" style={note}>
                    {row.reason}
                  </span>
                )}
              </>
            ),
          },
          { title: 'نوع', cell: (row) => row.typeLabel ?? '—' },
          {
            title: 'مدیر',
            cell: (row) => (
              <>
                {row.manager ?? 'بدون مدیر'}
                {row.managerPhone && (
                  <bdi className="mt-0.5 block text-tiny" style={note}>
                    {toPersianDigits(row.managerPhone)}
                  </bdi>
                )}
              </>
            ),
          },
          {
            title: 'واحد و عضو',
            cell: (row) =>
              [
                row.units !== null && `${formatNumber(row.units)} واحد`,
                row.members !== null && `${formatNumber(row.members)} عضو`,
              ]
                .filter(Boolean)
                .join('، ') || '—',
          },
          { title: 'تاریخ و ساعت حذف', cell: (row) => <When row={row} /> },
        ]}
      />
    </div>
  )
}

export function DeletedMembersPage() {
  useDocumentTitle('کاربران حذف‌شده')
  const { list, date, setQ, setDate, filtered } = useDeleted<DeletedMember>('members')

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="کاربران حذف‌شده"
        text={list.isLoading ? 'در حال بارگذاری…' : `${formatNumber(list.total)} کاربر`}
        back="/system/members"
      />
      <div className="flex flex-wrap items-center gap-2">
        <SearchInput placeholder="نام یا شماره موبایل…" onSearch={setQ} />
        <DateSelects value={date} onChange={setDate} />
      </div>
      <PanelTable
        label="کاربران حذف‌شده"
        list={list}
        keyOf={(row) => row.id}
        empty={filtered ? 'در این بازه کاربری حذف نشده است.' : 'تا حالا هیچ کاربری حذف نشده است.'}
        columns={[
          { title: 'نام و نام خانوادگی', strong: true, cell: (row) => row.name || '—' },
          {
            title: 'شماره موبایل',
            cell: (row) => <bdi>{row.phone ? toPersianDigits(row.phone) : '—'}</bdi>,
          },
          {
            title: 'مجتمع و نقش',
            cell: (row) =>
              row.complexes.length > 0
                ? row.complexes.map((c) => `${c.name} (${c.role})`).join('، ')
                : 'عضو مجتمعی نبود',
          },
          { title: 'عضویت در ساکنا', cell: (row) => row.since ?? '—' },
          { title: 'تاریخ و ساعت حذف', cell: (row) => <When row={row} /> },
        ]}
      />
    </div>
  )
}
