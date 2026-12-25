import { PasswordCard } from './PasswordCard'
import TwoFactorCard from './TwoFactorCard'

/** کارت‌های مدیرِ سامانه: ورودش با نام کاربری، رمز و Authenticator می‌ماند (ع-۱۳) و جای مدیریتش همین‌جاست. */
export default function AdminAccountCards() {
  return (
    <>
      <TwoFactorCard />
      <PasswordCard />
    </>
  )
}
