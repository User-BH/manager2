import type { ReactNode } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { ClipboardList } from 'lucide-react'
import { useAuthStore } from '@/shared/stores/authStore'

/**
 * قفلِ واحدِ ناقص در رابط (مرحلهٔ ۱۴/۱؛ تصمیمِ د-۵؛ سندِ واحد ۱۵): «ابتدا اطلاعاتِ واحد را تکمیل کنید» و پیوند به همان
 * فرم. مرزِ واقعی سرور است (`EnsureUnitComplete`، ۴۲۳)؛ این‌جا فقط نمی‌گذارد کاربر به صفحه‌ای برود که هر درخواستش رد
 * می‌شود. استثناها همان ۱۵.۱: نمای کلی، خودِ فرم، پروفایل و امنیت، اعلان‌ها و پشتیبانی.
 */
const OPEN = [
  /^\/dashboard$/,
  /^\/units\/\d+\/information$/,
  /^\/profile/,
  /^\/notifications/,
  /^\/support/,
]

export function UnitCompletionGate({ children }: { children: ReactNode }) {
  const { pathname } = useLocation()
  const completion = useAuthStore((state) => state.user?.completion)

  if (!completion?.unitId || OPEN.some((pattern) => pattern.test(pathname))) return <>{children}</>

  return (
    <div
      role="alert"
      className="mx-auto mt-6 flex max-w-xl flex-col items-start gap-3 rounded-2xl border p-6 text-[13.5px] leading-7"
      style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
    >
      <h1
        className="flex items-center gap-2 text-lg font-extrabold"
        style={{ color: 'var(--text-primary)' }}
      >
        <ClipboardList size={19} />
        ابتدا اطلاعات واحد را تکمیل کنید
      </h1>
      <p style={{ color: 'var(--text-secondary)' }}>
        تا تکمیلِ اطلاعاتِ لازمِ واحد، فقط نمای کلی، پروفایل، اعلان‌ها و پشتیبانی در دسترس است.
        {completion.missing.length > 0 && <> مانده: {completion.missing.join('، ')}.</>}
      </p>
      <Link
        to={`/units/${completion.unitId}/information`}
        className="rounded-xl px-4 py-2.5 font-bold text-white"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        تکمیلِ اطلاعاتِ واحد
      </Link>
    </div>
  )
}
