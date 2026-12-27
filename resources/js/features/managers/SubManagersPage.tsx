import { useCallback, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { KeyRound } from 'lucide-react'
import { Card, PageHeader, TableRegion } from '@/shared/ui/Card'
import { Modal } from '@/shared/ui/Modal'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { SearchInput } from '@/shared/ui/SearchInput'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { api } from '@/shared/lib/api'
import { toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { ManagerPermissionsForm, type PermissionOption } from './ManagerPermissionsForm'
import { Explanation } from './PrimaryManagersPage'

interface Member {
  id: number
  name: string
  phone: string | null
  unit: string | null
  roleLabel: string
  permissions: string[]
}

interface MembersPage {
  items: Member[]
  permissionOptions: PermissionOption[]
  meta: { currentPage: number; lastPage: number; total: number }
}

/**
 * «ایجاد مدیر فرعی» (۱۶/۷): همه‌ی مالک‌ها و مستأجرها به ترتیبِ واحد. دسترسی‌ها همان لحظه در سرور اعمال می‌شوند و داشبوردِ
 * بازِ آن فرد با نخستین درخواستش تازه می‌شود.
 */
export function SubManagersPage() {
  useDocumentTitle('ایجاد مدیر فرعی')
  const queryClient = useQueryClient()
  const [search, setSearch] = useState('')
  const [editing, setEditing] = useState<Member | null>(null)
  const handleSearch = useCallback((value: string) => setSearch(value), [])
  const list = useInfiniteList<Member, MembersPage>(
    queryKeys.managers.unitMembers(search),
    async (page, signal) => {
      const { data, ...rest } = await api<Omit<MembersPage, 'items'> & { data: Member[] }>(
        `/managers/unit-members?page=${page}&search=${encodeURIComponent(search)}`,
        { signal },
      )
      return { items: data, ...rest }
    },
    (member) => member.id,
  )

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title="ایجاد مدیر فرعی" back="/managers/assign" />

      <Explanation>
        با انتخاب یک نفر، مشخص می‌کنید کدام کارها را به او می‌سپارید. داشبوردش{' '}
        <b>همان داشبورد واحد</b> می‌ماند و فقط همان بخش‌ها که تا حالا برایش غیرفعال بودند باز
        می‌شوند؛ آن بخش بین شما و او یکسان است. هر دسترسی را هر وقت خواستید بردارید، همان لحظه برایش
        بسته می‌شود. امور مالی، ساکنین، دعوت و اشتراک هرگز به مدیر فرعی نمی‌رسد.
      </Explanation>

      <SearchInput onSearch={handleSearch} placeholder="نام، موبایل، واحد یا نقش…" />

      {list.isLoading && <TableSkeleton />}
      {list.error && <ErrorState error={list.error} onRetry={() => void list.refetch()} />}
      {!list.isLoading && !list.error && (
        <Card>
          {list.rows.length === 0 ? (
            <EmptyState
              message={search ? 'عضوی با این مشخصات نیست.' : 'هنوز مالک یا مستأجری عضو نشده است.'}
            />
          ) : (
            <TableRegion label="اعضا" list={list}>
              <table className="w-full text-start text-small">
                <thead className="max-sm:sr-only">
                  <tr style={{ color: 'var(--text-tertiary)' }}>
                    <th className="px-3 pb-3 text-start font-medium">نام و نام خانوادگی</th>
                    <th className="px-3 pb-3 text-start font-medium">واحد</th>
                    <th className="px-3 pb-3 text-start font-medium">شماره موبایل</th>
                    <th className="px-3 pb-3 text-end font-medium">دسترسی‌ها</th>
                  </tr>
                </thead>
                <tbody>
                  {list.rows.map((member) => (
                    <tr
                      key={member.id}
                      className="odd:bg-[var(--surface-sunken)] max-sm:flex max-sm:flex-wrap max-sm:items-center max-sm:gap-x-3 max-sm:gap-y-1 max-sm:rounded-2xl max-sm:p-3"
                    >
                      <td
                        className="rounded-s-xl text-body font-bold max-sm:w-full sm:px-3 sm:py-2.5"
                        style={{ color: 'var(--text-primary)' }}
                      >
                        {member.name}
                        {member.permissions.length > 0 && (
                          <span
                            className="ms-2 rounded-full px-2 py-0.5 text-tiny font-bold"
                            style={{
                              backgroundColor:
                                'color-mix(in srgb, var(--color-brand-500) 14%, transparent)',
                              color: 'var(--color-brand-600)',
                            }}
                          >
                            مدیر فرعی، {toPersianDigits(String(member.permissions.length))} دسترسی
                          </span>
                        )}
                      </td>
                      <td className="sm:px-3 sm:py-2.5" style={{ color: 'var(--text-secondary)' }}>
                        {member.roleLabel}
                        {member.unit && ` واحد ${toPersianDigits(member.unit)}`}
                      </td>
                      <td
                        className="tabular-nums sm:px-3 sm:py-2.5"
                        style={{ color: 'var(--text-secondary)' }}
                      >
                        <bdi>{toPersianDigits(member.phone ?? '—')}</bdi>
                      </td>
                      <td className="rounded-e-xl max-sm:mt-1 max-sm:w-full sm:px-3 sm:py-2.5">
                        <button
                          type="button"
                          aria-label={`دسترسی‌های ${member.name}`}
                          onClick={() => setEditing(member)}
                          className="ms-auto flex items-center justify-center gap-1.5 rounded-lg border px-3 py-2 font-semibold max-sm:w-full"
                          style={{
                            borderColor: 'var(--border-default)',
                            color: 'var(--text-primary)',
                          }}
                        >
                          <KeyRound size={14} />
                          {member.permissions.length > 0 ? 'تغییر دسترسی‌ها' : 'انتخاب'}
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </TableRegion>
          )}
        </Card>
      )}

      <Modal
        open={editing !== null}
        title={editing ? `دسترسی‌های ${editing.name}` : ''}
        onClose={() => setEditing(null)}
      >
        {editing && (
          <ManagerPermissionsForm
            managerId={editing.id}
            managerName={editing.name}
            current={editing.permissions}
            options={list.first?.permissionOptions ?? []}
            onSaved={() => {
              setEditing(null)
              void queryClient.invalidateQueries({ queryKey: queryKeys.managers.all() })
            }}
          />
        )}
      </Modal>
    </div>
  )
}
