import { AuthScreen } from './components/AuthScreen'
import { PasswordLoginForm } from './components/PasswordLoginForm'
import { useDocumentTitle } from '@/shared/hooks'

/**
 * دو صفحه‌ای که **فقط** نام کاربری و رمز می‌گیرند (مرحلهٔ ۱۳ · فاز ۱). کاربرِ سایت همین فرم را زیرِ «ورود با رمز عبور» ِ `AuthPage`
 * می‌بیند.
 *
 *   - `demo`: حساب‌های نمونه‌ی Preview روی همان `/auth` ِ Preview (`POST /login`)؛ بی عاملِ دوم.
 *   - `admin`: دو مدیرِ سامانه روی `/auth/admin` ِ سایت اصلی (`POST /admin/login`، ۲۰۲۶-۱۰-۳۰)؛ گامِ دوم کدِ Authenticator.
 *     هیچ پیوندی در سایت به این در نیست.
 */
const VARIANTS = {
  demo: {
    title: 'ورود به محیط آزمایشی',
    subtitle: 'با نام کاربری و رمز حساب‌های نمونه',
    endpoint: '/login',
  },
  admin: {
    title: 'ورود مدیران سامانه',
    subtitle: 'اول نام کاربری و رمز، بعد کد برنامه‌ی Authenticator',
    endpoint: '/admin/login',
  },
} as const

export default function UsernameLoginPage({
  variant = 'demo',
}: {
  variant?: keyof typeof VARIANTS
}) {
  const { title, subtitle, endpoint } = VARIANTS[variant]
  useDocumentTitle(title)

  return (
    <AuthScreen title={title} subtitle={subtitle}>
      <PasswordLoginForm shape="system" endpoint={endpoint} />
    </AuthScreen>
  )
}
