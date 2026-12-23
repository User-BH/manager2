import { Navigate, useLocation } from 'react-router-dom'
import { ShieldCheck } from 'lucide-react'
import { AuthScreen } from './components/AuthScreen'
import { CodeEntry } from './components/CodeEntry'
import { api } from '@/shared/lib/api'
import { useAuth } from '@/shared/stores/authStore'
import { useDocumentTitle } from '@/shared/hooks'
import type { CurrentUser } from '@/shared/types'
import { afterSignIn } from './joinCode'

interface VerifyState {
  phone?: string
  devCode?: string | null
}

/**
 * صفحه‌ی تایید کد ورود (مرحله‌ی دوم).
 *
 * کاربر پس از واردکردنِ شماره اینجا می‌آید؛ کد شش‌رقمی پیامک‌شده را وارد می‌کند و به
 * محضِ کامل‌شدن، بدون فشار دکمه، ورود انجام و به داشبورد می‌رود. خودِ خانه‌ها، تایمر و
 * ارسالِ دوباره در `CodeEntry` است که «ورود با ایمیل» هم همان را دارد.
 */
export function VerifyOtpPage() {
  const location = useLocation()
  const { isAuthenticated } = useAuth()
  const state = (location.state as VerifyState | null) ?? {}

  useDocumentTitle('تایید کد ورود')

  // اگر مستقیم و بدون گامِ شماره به اینجا آمد، به ورود برگردد
  if (!state.phone && !isAuthenticated) {
    return <Navigate to="/auth" replace />
  }
  if (isAuthenticated) {
    // داشبورد سندِ جداست
    window.location.replace(afterSignIn())
    return null
  }

  async function submit(code: string) {
    const { user } = await api<{ user: CurrentUser }>('/login/verify', {
      method: 'POST',
      body: { code },
    })

    // ورود کامل شد؛ به داشبورد (سندِ SPAِ جدا) می‌رویم — با `replace`،
    // تا «بازگشت» از داشبورد به گامِ کد برنگردد (مرحلهٔ ۷ · فاز ۱). سوپر ادمینِ Production ِ بی Authenticator
    // فقط به راه‌اندازیِ آن می‌رسد (سرور بقیه را می‌بندد؛ ۲۰۲۶-۱۰-۲۵)
    window.location.replace(user.twoFactorSetupRequired ? '/profile' : afterSignIn())
  }

  async function resend() {
    const data = await api<{ dev_code?: string | null }>('/login/resend', { method: 'POST' })
    return data.dev_code ?? null
  }

  return (
    <AuthScreen
      title="کد ورود را وارد کنید"
      subtitle={
        state.phone
          ? `کد شش‌رقمی به شماره ${state.phone} پیامک شد.`
          : 'کد شش‌رقمیِ پیامک‌شده را وارد کنید.'
      }
    >
      <div className="flex flex-col gap-5">
        <span
          className="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl"
          style={{ backgroundColor: 'color-mix(in srgb, var(--color-brand-500) 14%, transparent)' }}
        >
          <ShieldCheck size={24} style={{ color: 'var(--color-brand-600)' }} />
        </span>
        <CodeEntry onSubmit={submit} onResend={resend} initialDevCode={state.devCode} />
      </div>
    </AuthScreen>
  )
}
