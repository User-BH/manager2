import { useCallback, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Crown, Loader2, UserMinus } from 'lucide-react'
import { Card, PageHeader, TableRegion } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { Pager } from '@/shared/ui/Pager'
import { SearchInput } from '@/shared/ui/SearchInput'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { UserAvatar } from '@/shared/ui/UserAvatar'
import { api } from '@/shared/lib/api'
import { toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { useAction } from '@/shared/hooks/useAction'
import { useAuthStore } from '@/shared/stores/authStore'

interface Member {
  id: number
  name: string
  phone: string | null
  avatarUrl: string | null
  isPrimary: boolean
  isFounder: boolean
  isSelf: boolean
  unit: string | null
  roleLabel: string
}

/**
 * «ایجاد مدیر اصلی» (۱۶/۷): اول مدیرانِ اصلی، بعد بقیه به ترتیبِ واحد («جزئیات ۶»، بندِ ۶). مدیرِ اصلیِ تازه هم‌رده‌ی همین مدیر است و داشبوردش همان لحظه عوض
 * می‌شود؛ پس پیش از هر کار نتیجه‌اش گفته و تأیید گرفته می‌شود. نخستین مدیر را کسی خارج نمی‌کند («جزئیات ۳»، بندِ ۱۱) و فقط
 * خودش می‌تواند کنار برود؛ جایش را دومین مدیر می‌گیرد («جزئیات ۵»، بندِ ۳).
 */
export function PrimaryManagersPage() {
  useDocumentTitle('ایجاد مدیر اصلی')
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const queryClient = useQueryClient()
  const isFounder = useAuthStore((state) => state.user?.isFounder === true)
  const { run, pendingKey } = useAction()
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.managers.members(search, page),
    queryFn: ({ signal }) =>
      api<{ data: Member[]; meta: { currentPage: number; lastPage: number; total: number } }>(
        `/managers/members?page=${page}&search=${encodeURIComponent(search)}`,
        { signal },
      ),
  })
  const handleSearch = useCallback((value: string) => {
    setSearch(value)
    setPage(1)
  }, [])

  const change = (member: Member) => {
    const demoting = member.isPrimary
    return run(
      () =>
        api<{ message: string }>(`/managers/${member.id}/primary`, {
          method: demoting ? 'DELETE' : 'POST',
        }),
      {
        key: member.id,
        confirm: demoting
          ? {
              title: `${member.name} از مدیریت اصلی خارج شود؟`,
              text: 'داشبورد او بلافاصله به داشبورد واحد تبدیل می‌شود و دیگر دسترسی مدیریتی ندارد. سابقه‌ی کارها حفظ می‌شود.',
              confirmLabel: 'خارج کردن',
              danger: true,
            }
          : {
              title: `${member.name} مدیر اصلی مجتمع شود؟`,
              text: 'هم‌رده‌ی شما می‌شود: داشبوردش بلافاصله داشبورد مدیر می‌شود و همه‌ی اختیارات شما را دارد.',
              confirmLabel: 'مدیر اصلی شود',
            },
        success: demoting
          ? `${member.name} دیگر مدیر اصلی نیست.`
          : `${member.name} مدیر اصلی مجتمع شد.`,
        onDone: () => void queryClient.invalidateQueries(),
      },
    )
  }

  /** فقط نخستین مدیر: داشبوردش همان لحظه داشبوردِ واحد می‌شود، پس صفحه از نو بار می‌شود */
  const stepDown = (member: Member) =>
    run(() => api<{ message: string }>(`/managers/${member.id}/primary`, { method: 'DELETE' }), {
      key: member.id,
      confirm: {
        title: 'از مدیریت مجتمع خارج می‌شوید؟',
        text: 'داشبورد شما بلافاصله به داشبورد واحد تبدیل می‌شود و دیگر اختیارات مدیر را ندارید. دومین مدیر اصلی، نخستین مدیر مجتمع می‌شود و فقط او یا مدیران دیگر می‌توانند دوباره شما را مدیر کنند.',
        confirmLabel: 'از مدیریت خارج شوم',
        danger: true,
      },
      onDone: () => window.location.assign('/dashboard'),
    })

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title="ایجاد مدیر اصلی" back="/managers/assign" />

      <Explanation>
        با انتخاب یک نفر، او <b>هم‌رده‌ی خود شما</b> و مدیر اصلی مجتمع می‌شود. داشبوردش همان لحظه از
        داشبورد واحد به داشبورد مدیر تغییر می‌کند و دقیقاً همه‌ی اختیارات شما را دارد. این برای
        مجتمع‌هایی است که چند مدیر اصلی دارند؛ اگر فقط می‌خواهید بخشی از کارها را بسپارید، «مدیر
        فرعی» بسازید. مدیران اصلی دیگر را از همین جدول می‌توانید به داشبورد واحد برگردانید.{' '}
        {isFounder
          ? 'شما نخستین مدیر مجتمع هستید: مدیر دیگری نمی‌تواند شما را خارج کند و فقط خودتان، از ردیف نام خودتان، می‌توانید از مدیریت کنار بروید؛ بعد از آن دومین مدیر اصلی جای شما را می‌گیرد.'
          : 'نخستین مدیر مجتمع را کسی جز خودش نمی‌تواند خارج کند.'}
      </Explanation>

      <SearchInput onSearch={handleSearch} placeholder="نام، موبایل، واحد یا نقش…" />

      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data && (
        <Card>
          {data.data.length === 0 ? (
            <EmptyState message="عضوی با این مشخصات نیست." />
          ) : (
            <TableRegion label="اعضا">
              <table className="w-full text-start text-small">
                <thead className="max-sm:sr-only">
                  <tr style={{ color: 'var(--text-tertiary)' }}>
                    <th className="px-3 pb-3 text-start font-medium">نام و نام خانوادگی</th>
                    <th className="px-3 pb-3 text-start font-medium">نقش</th>
                    <th className="px-3 pb-3 text-start font-medium">شماره موبایل</th>
                    <th className="px-3 pb-3 text-end font-medium">مدیریت اصلی</th>
                  </tr>
                </thead>
                <tbody>
                  {data.data.map((member) => (
                    <tr
                      key={member.id}
                      className="odd:bg-[var(--surface-sunken)] max-sm:flex max-sm:flex-wrap max-sm:items-center max-sm:gap-2 max-sm:rounded-2xl max-sm:p-3"
                    >
                      <td className="rounded-s-xl max-sm:w-full sm:px-3 sm:py-2.5">
                        <span
                          className="flex items-center gap-3 text-body font-bold"
                          style={{ color: 'var(--text-primary)' }}
                        >
                          <UserAvatar name={member.name} url={member.avatarUrl} size={34} />
                          {member.name}
                          {member.isPrimary && (
                            <span
                              className="flex items-center gap-1 rounded-full px-2 py-0.5 text-tiny font-bold text-white"
                              style={{ backgroundColor: 'var(--color-brand-500)' }}
                            >
                              <Crown size={11} />
                              {member.isSelf ? 'شما، مدیر اصلی' : 'مدیر اصلی'}
                              {member.isFounder && '، نخستین مدیر'}
                            </span>
                          )}
                        </span>
                      </td>
                      <td className="sm:px-3 sm:py-2.5" style={{ color: 'var(--text-secondary)' }}>
                        {member.isPrimary ? 'مدیر' : member.roleLabel}
                        {member.unit && ` واحد ${toPersianDigits(member.unit)}`}
                      </td>
                      <td
                        className="tabular-nums sm:px-3 sm:py-2.5"
                        style={{ color: 'var(--text-secondary)' }}
                      >
                        <bdi>{toPersianDigits(member.phone ?? '—')}</bdi>
                      </td>
                      <td className="rounded-e-xl max-sm:ms-auto sm:px-3 sm:py-2.5">
                        {(member.isSelf ? isFounder : !member.isFounder) && (
                          <button
                            type="button"
                            disabled={pendingKey !== null}
                            onClick={() => void (member.isSelf ? stepDown(member) : change(member))}
                            className="ms-auto flex items-center gap-1.5 rounded-lg border px-3 py-2 font-semibold disabled:opacity-60"
                            style={{
                              borderColor: 'var(--border-default)',
                              color: member.isPrimary
                                ? 'var(--color-danger)'
                                : 'var(--text-primary)',
                            }}
                          >
                            {pendingKey === member.id ? (
                              <Loader2 size={14} className="animate-spin" />
                            ) : member.isPrimary ? (
                              <UserMinus size={14} />
                            ) : (
                              <Crown size={14} />
                            )}
                            {member.isSelf
                              ? 'خروج از مدیریت'
                              : member.isPrimary
                                ? 'خارج کردن'
                                : 'انتخاب'}
                          </button>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </TableRegion>
          )}
          <Pager meta={data.meta} onChange={setPage} noun="عضو" />
        </Card>
      )}
    </div>
  )
}

/** «این توضیحات باید کامل نوشته شود تا مدیر بداند» — بالای هر دو جدولِ تعیینِ مدیر */
export function Explanation({ children }: { children: React.ReactNode }) {
  return (
    <p
      role="note"
      className="rounded-2xl border p-4 text-small leading-7"
      style={{
        borderColor: 'color-mix(in srgb, var(--color-brand-500) 35%, transparent)',
        backgroundColor: 'color-mix(in srgb, var(--color-brand-500) 6%, transparent)',
        color: 'var(--text-primary)',
      }}
    >
      {children}
    </p>
  )
}
