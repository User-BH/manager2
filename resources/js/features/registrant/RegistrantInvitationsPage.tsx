import { useQuery } from '@tanstack/react-query'
import { MailOpen } from 'lucide-react'
import { api } from '@/shared/lib/api'
import { toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { ReceivedInvitations } from '@/shared/ui/invitations/ReceivedInvitations'
import { JoinByManagerPhone } from './JoinByManagerPhone'
import { ReceivedMembershipRequests } from './ReceivedMembershipRequests'

/**
 * دعوت‌های مدیرانِ مجتمع‌ها — صفحه‌ی داشبوردِ اولیه (مرحلهٔ ۱۳ · فاز ۵؛ ایرادات ۱۱، بندهای ۳.۴، ۳.۶ و ۵.۱۳).
 *
 * مقصدِ اعلانِ دعوت و گزینه‌ی «دعوت‌ها» ِ منوی آدمک؛ از داشبوردِ مجتمع با زمینه‌ی اولیه به این‌جا می‌آییم. هر دعوت با
 * داده‌ی واقعیِ سرور (`GET invitations`): نامِ مجتمع، واحد، نقش و دعوت‌کننده؛ پیوستن با کدِ تأییدِ تازه و رد. دیدنِ
 * این صفحه یا خواندنِ اعلان هیچ عضویتی نمی‌سازد (بندِ ۳.۵).
 */
export function RegistrantInvitationsPage() {
  useDocumentTitle('دعوت‌ها و درخواست‌ها')

  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-5">
      <header>
        <h1 className="text-lg font-extrabold" style={{ color: 'var(--text-primary)' }}>
          دعوت‌ها و درخواست‌ها
        </h1>
        <p className="mt-1 text-body leading-6" style={{ color: 'var(--text-secondary)' }}>
          دعوت‌هایی که مدیران مجتمع‌ها برای شما فرستاده‌اند و درخواست‌هایی که به شماره شما رسیده
          است. برای پذیرفتن دعوت، کد تأیید به موبایل خودتان فرستاده می‌شود.
        </p>
      </header>

      <ReceivedMembershipRequests />
      <ReceivedInvitations
        showTitle={false}
        empty={
          <div
            className="flex flex-col items-center gap-2 rounded-2xl border border-dashed p-8 text-center"
            style={{ borderColor: 'var(--border-default)' }}
          >
            <MailOpen size={26} aria-hidden="true" style={{ color: 'var(--text-tertiary)' }} />
            <p className="text-sm font-semibold" style={{ color: 'var(--text-secondary)' }}>
              دعوت در انتظاری ندارید.
            </p>
            <p className="text-small" style={{ color: 'var(--text-tertiary)' }}>
              دعوت‌هایی که پذیرفته، رد، باطل یا منقضی شده‌اند اینجا نمایش داده نمی‌شوند.
            </p>
          </div>
        }
      />
    </div>
  )
}

/**
 * «درخواست عضویت» (۱۵/۱؛ سندِ داشبوردِ اولیه ۹ و تصمیمِ ت-۲): ارسالِ درخواست به مدیر، و دعوت‌های دریافتی. فرمِ یک‌فیلدی،
 * محدودیتِ ۷۲ ساعته و تاریخچه‌ی درخواست‌های ارسالی در ۱۵/۵ می‌آیند.
 *
 * هم‌چانکِ روترِ داشبوردِ اولیه است، نه چانکِ ریزِ تازه (`bundleBudget.test.ts`).
 */
export function RegistrantMembershipPage() {
  useDocumentTitle('درخواست عضویت')

  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-5">
      <h1 className="text-lg font-extrabold" style={{ color: 'var(--text-primary)' }}>
        درخواست عضویت
      </h1>
      <ReceivedMembershipRequests />
      <h2 className="text-sm font-bold" style={{ color: 'var(--text-primary)' }}>
        ارسال درخواست
      </h2>
      <JoinByManagerPhone />
      <h2 className="text-sm font-bold" style={{ color: 'var(--text-primary)' }}>
        دعوت‌های دریافتی
      </h2>
      <ReceivedInvitations showTitle={false} />
      <MyRequests />
    </div>
  )
}

interface MyRequest {
  id: number
  complexName: string | null
  sentTo: string | null
  status: string
  statusLabel: string
  sentAt: string | null
  respondedAt: string | null
}

const REQUEST_COLOR: Record<string, string> = {
  pending: 'var(--state-info)',
  accepted: 'var(--state-success)',
  declined: 'var(--color-danger)',
}

/** تاریخچه‌ی درخواست‌هایی که خودِ کاربر فرستاده (۱۵/۵؛ تصمیمِ ت-۲) — `GET join-requests/mine`، فقط ردیف‌های خودش */
function MyRequests() {
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: [...queryKeys.joinRequests.all(), 'mine'],
    queryFn: ({ signal }) => api<{ data: MyRequest[] }>('/join-requests/mine', { signal }),
  })

  return (
    <section aria-labelledby="my-requests" className="flex flex-col gap-2">
      <h2 id="my-requests" className="text-sm font-bold" style={{ color: 'var(--text-primary)' }}>
        درخواست‌های من
      </h2>
      {isLoading ? (
        <CardListSkeleton items={2} />
      ) : error ? (
        <ErrorState error={error} onRetry={() => void refetch()} />
      ) : (data?.data.length ?? 0) === 0 ? (
        <p className="text-small" style={{ color: 'var(--text-tertiary)' }}>
          هنوز درخواستی نفرستاده‌اید.
        </p>
      ) : (
        <ul className="flex flex-col gap-2">
          {data?.data.map((row) => (
            <li
              key={row.id}
              className="flex flex-wrap items-center justify-between gap-2 rounded-2xl border p-3"
              style={{
                borderColor: 'var(--border-default)',
                backgroundColor: 'var(--surface-base)',
              }}
            >
              <span className="flex flex-col">
                <span className="text-sm font-semibold" style={{ color: 'var(--text-primary)' }}>
                  {row.complexName ?? `درخواست به شماره ${toPersianDigits(row.sentTo ?? '')}`}
                </span>
                <span className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                  {`ارسال: ${row.sentAt ?? '—'}${row.respondedAt ? ` · پاسخ: ${row.respondedAt}` : ''}`}
                </span>
              </span>
              <span
                className="rounded-full px-2.5 py-1 text-tiny font-bold"
                style={{
                  color: REQUEST_COLOR[row.status] ?? 'var(--text-tertiary)',
                  backgroundColor: `color-mix(in srgb, ${REQUEST_COLOR[row.status] ?? 'var(--text-tertiary)'} 12%, transparent)`,
                }}
              >
                {row.statusLabel}
              </span>
            </li>
          ))}
        </ul>
      )}
    </section>
  )
}
