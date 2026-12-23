import { PasswordCard } from './PasswordCard'
import { SecurityCard } from './SecurityCard'
import TwoFactorCard from './TwoFactorCard'

/**
 * کارت‌های حسابِ رمزدار: دو مدیرِ سامانه و حساب‌های نمونه‌ی Preview. سندِ سه‌بخشی مالِ داشبوردهای مجتمع است؛ ورودِ مدیرِ
 * سامانه با نام کاربری، رمز و Authenticator می‌ماند (ع-۱۳) و جای مدیریتش همین‌جاست.
 */
export default function AdminAccountCards({ isSuperAdmin }: { isSuperAdmin: boolean }) {
  return (
    <>
      {isSuperAdmin && <TwoFactorCard />}
      <PasswordCard />
      <SecurityCard />
    </>
  )
}
