import { useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Card, PageHeader } from '@/shared/ui/Card'
import { TextField } from '@/shared/ui/Field'
import { ErrorState } from '@/shared/ui/PageState'
import { FormSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { api } from '@/shared/lib/api'
import { toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { StateMark } from './tableParts'

interface MemberDetail {
  profile: {
    name: string
    firstName: string | null
    lastName: string | null
    phone: string | null
    username: string | null
    nationalId: string | null
    birthDateLabel: string | null
    isActive: boolean
    joinedAt: string | null
  }
  passwordSet: boolean
  complexes: {
    id: number
    name: string
    roleLabel: string
    typeLabel: string
    isSuspended: boolean
  }[]
}

const EMPTY = 'ننوشته'

/**
 * «نمای کلی» ِ یک کاربر («جزئیات ۷»، بندِ ۳): همه‌ی «اطلاعات کاربری»، فقط خواندنی، و مجتمع‌هایش با سمت و نوع. رمز عبور درهم‌ریخته ذخیره
 * می‌شود و خواندنی نیست؛ فقط ثبت‌شدنش معلوم است.
 */
export function MemberDetailPage() {
  const { id } = useParams()
  useDocumentTitle('نمای کلی کاربر')
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.platform.list(`member:${id}`, 1),
    queryFn: ({ signal }) => api<MemberDetail>(`/system/members/${id}/details`, { signal }),
  })

  if (isLoading) return <FormSkeleton />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data) return null

  const { profile } = data
  const digits = (value: string | null) => (value ? toPersianDigits(value) : EMPTY)
  const fields: [string, string][] = [
    ['نام', profile.firstName || EMPTY],
    ['نام خانوادگی', profile.lastName || EMPTY],
    ['شماره موبایل', digits(profile.phone)],
    ['نام کاربری', profile.username || EMPTY],
    ['رمز عبور', data.passwordSet ? 'ثبت شده' : 'ثبت نشده'],
    ['کد ملی', digits(profile.nationalId)],
    ['تاریخ تولد', digits(profile.birthDateLabel)],
    ['تاریخ ثبت‌نام', digits(profile.joinedAt)],
  ]

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title={profile.name || 'کاربر بی‌نام'}
        back="/system/members"
        text={profile.isActive ? undefined : <StateMark label="تعلیق‌شده" />}
      />

      <Card title="اطلاعات کاربری" subtitle="فقط خواندنی">
        <div className="grid gap-4 sm:grid-cols-2">
          {fields.map(([label, value]) => (
            <TextField key={label} label={label} value={value} readOnly data-auto />
          ))}
        </div>
        <p className="mt-3 text-small leading-6" style={{ color: 'var(--text-tertiary)' }}>
          متن رمز عبور در ساکنا ذخیره نمی‌شود و هیچ‌کس، حتی مدیر سامانه، آن را نمی‌بیند. اگر کاربر
          رمزش را فراموش کند، خودش از صفحه‌ی ورود رمز تازه می‌گذارد.
        </p>
      </Card>

      <Card title="مجتمع‌ها">
        {data.complexes.length === 0 ? (
          <p className="text-small" style={{ color: 'var(--text-tertiary)' }}>
            این کاربر در هیچ مجتمعی عضو نیست.
          </p>
        ) : (
          <table className="w-full text-start text-small">
            <thead>
              <tr style={{ color: 'var(--text-tertiary)' }}>
                {['مجتمع', 'سمت', 'نوع مجتمع'].map((title) => (
                  <th key={title} className="px-3 pb-3 text-start font-medium">
                    {title}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {data.complexes.map((row) => (
                <tr key={row.id} className="odd:bg-[var(--surface-sunken)]">
                  <td
                    className="rounded-s-xl px-3 py-3 font-bold"
                    style={{ color: 'var(--text-primary)' }}
                  >
                    {row.name}
                    {row.isSuspended && <StateMark label="غیرفعال" />}
                  </td>
                  <td className="px-3 py-3" style={{ color: 'var(--text-secondary)' }}>
                    {row.roleLabel}
                  </td>
                  <td className="rounded-e-xl px-3 py-3" style={{ color: 'var(--text-secondary)' }}>
                    {row.typeLabel}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </Card>
    </div>
  )
}
