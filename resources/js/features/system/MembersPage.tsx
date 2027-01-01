import { useState } from 'react'
import { Eye, PauseCircle, PlayCircle, Trash2 } from 'lucide-react'
import { PageHeader } from '@/shared/ui/Card'
import { SearchInput } from '@/shared/ui/SearchInput'
import { useDocumentTitle } from '@/shared/hooks'
import { useApiAction } from '@/shared/hooks/useAction'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { api } from '@/shared/lib/api'
import { alertError, promptText } from '@/shared/lib/alert'
import { formatNumber, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { DeletedLink, PanelTable, RowAction, StateMark } from './panel/tableParts'

interface Member {
  id: number
  name: string
  phone: string | null
  isActive: boolean
}

interface MembersResponse {
  data: Member[]
  meta: { total: number; page: number; lastPage: number }
}

interface Erasure {
  complexes: { name: string; role: string; leavesWithoutManager: boolean }[]
  payments: number
  paymentsTotal: string
  messages: number
  cases: number
}

function erasureText(scope: Erasure): string {
  const complexes = scope.complexes.map((c) => `${c.name} (${c.role})`).join('، ')
  const orphans = scope.complexes.filter((c) => c.leavesWithoutManager).map((c) => c.name)
  return [
    complexes ? `از این مجتمع‌ها بیرون می‌رود: ${complexes}.` : 'این کاربر در هیچ مجتمعی عضو نیست.',
    `حساب، ${formatNumber(scope.payments)} پرداخت و رسید (جمع پرداخت‌های موفق ${toPersianDigits(scope.paymentsTotal)} ریال)، ${formatNumber(scope.messages)} پیام و ${formatNumber(scope.cases)} خسارت یا شکایتش برای همیشه پاک می‌شود و برنمی‌گردد.`,
    orphans.length > 0 && `بعد از حذف، ${orphans.join('، ')} بدون مدیر می‌ماند.`,
    'با همین شماره دوباره می‌تواند در ساکنا ثبت‌نام کند. برای بستن موقت از «تعلیق» استفاده کنید. اگر مطمئن هستید، «حذف» را بنویسید.',
  ]
    .filter(Boolean)
    .join(' ')
}

/** «کاربران» («جزئیات ۷»، بندِ ۳): همه‌ی کاربرانِ سمتِ همین ادمین به ترتیبِ الفبا، با «حذف»، «تعلیق» و «نمای کلی» */
export function MembersPage() {
  useDocumentTitle('کاربران')
  const [q, setQ] = useState('')
  const list = useInfiniteList<Member>(
    queryKeys.members.list({ q }),
    async (page, signal) => {
      const { data, meta } = await api<MembersResponse>(
        `/system/members?q=${encodeURIComponent(q)}&page=${page}`,
        { signal },
      )
      return { items: data, meta: { ...meta, currentPage: meta.page } }
    },
    (row) => row.id,
  )
  const { call, isPending } = useApiAction()
  const invalidate = [queryKeys.members.all(), queryKeys.system.all()]
  const nameOf = (row: Member) => row.name || (row.phone ?? 'کاربر')

  const toggle = (row: Member) =>
    call(
      `/system/members/${row.id}`,
      { method: 'PATCH', body: { is_active: !row.isActive } },
      {
        key: `state-${row.id}`,
        success: row.isActive ? 'کاربر تعلیق شد.' : 'کاربر از تعلیق خارج شد.',
        errorFallback: 'تغییر وضعیت ممکن نشد.',
        invalidate,
        confirm: row.isActive
          ? {
              title: `«${nameOf(row)}» تعلیق شود؟`,
              text: 'تا وقتی از تعلیق خارجش نکنید، به هیچ داشبوردی راه ندارد. اطلاعات و عضویت‌هایش می‌ماند.',
              confirmLabel: 'تعلیق شود',
              danger: true,
            }
          : undefined,
      },
    )

  /** حذفِ کامل: اول گفته می‌شود از کدام مجتمع‌ها می‌رود و چه چیزی پاک می‌شود، بعد باید «حذف» نوشته شود */
  async function remove(row: Member) {
    let scope: Erasure
    try {
      scope = await api<Erasure>(`/system/members/${row.id}/erasure`)
    } catch (err) {
      alertError(err, 'اطلاعات این کاربر خوانده نشد.')
      return
    }
    const typed = await promptText({
      title: `«${nameOf(row)}» کامل از ساکنا حذف شود؟`,
      text: erasureText(scope),
      placeholder: 'حذف',
      expect: 'حذف',
      confirmLabel: 'برای همیشه حذف شود',
    })
    if (typed === null) return
    await call(
      `/system/members/${row.id}`,
      { method: 'DELETE' },
      {
        key: `delete-${row.id}`,
        success: 'کاربر و همه‌ی اطلاعاتش حذف شد.',
        errorFallback: 'حذف کاربر ممکن نشد.',
        invalidate,
      },
    )
  }

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="کاربران"
        text={list.isLoading ? 'در حال بارگذاری…' : `${formatNumber(list.total)} کاربر`}
      >
        <DeletedLink to="/system/members/deleted" />
      </PageHeader>
      <SearchInput placeholder="نام یا شماره موبایل…" onSearch={setQ} />
      <PanelTable
        label="کاربران"
        list={list}
        keyOf={(row) => row.id}
        empty={q ? 'کاربری با این مشخصات پیدا نشد.' : 'هنوز کسی ثبت‌نام نکرده است.'}
        columns={[
          {
            title: 'نام و نام خانوادگی',
            strong: true,
            cell: (row) => (
              <>
                {row.name || '—'}
                {!row.isActive && <StateMark label="تعلیق‌شده" />}
              </>
            ),
          },
          {
            title: 'شماره موبایل',
            cell: (row) => <bdi>{row.phone ? toPersianDigits(row.phone) : '—'}</bdi>,
          },
        ]}
        actions={(row) => (
          <>
            <RowAction
              label="حذف"
              name={nameOf(row)}
              icon={Trash2}
              tone="danger"
              busy={isPending(`delete-${row.id}`)}
              onClick={() => void remove(row)}
            />
            <RowAction
              label={row.isActive ? 'تعلیق' : 'خارج کردن از تعلیق'}
              name={nameOf(row)}
              icon={row.isActive ? PauseCircle : PlayCircle}
              tone={row.isActive ? 'plain' : 'success'}
              busy={isPending(`state-${row.id}`)}
              onClick={() => void toggle(row)}
            />
            <RowAction
              label="نمای کلی"
              name={nameOf(row)}
              icon={Eye}
              tone="brand"
              to={`/system/members/${row.id}`}
            />
          </>
        )}
      />
    </div>
  )
}
