import { Bell, LayoutDashboard, LifeBuoy, UserRound, WalletCards } from 'lucide-react'

/**
 * منوی تجربه‌ی «ثبت‌نام‌کننده‌ی اولیه» (مرحلهٔ ۸ · فاز ۱).
 *
 * فقط صفحه‌هایی که این حالت واقعاً به کارشان دارد و همین حالا وجود دارند:
 * داشبوردِ خودش (دعوت‌ها و دو راهِ پیوستن)، اعلان‌ها، پروفایل، و حساب — که
 * خریدِ اشتراک، راهِ دومِ بیرون‌رفتن از این حالت، در آن است.
 *
 * کیفِ پول از ۲۰۲۶-۱۰-۳۱ برداشته شد (تصمیمِ کارفرما)؛ طلبِ هر کس «بازپرداختِ معوق» است که مدیرِ مجتمع برمی‌گرداند.
 */
export const REGISTRANT_NAV = [
  { to: '/dashboard', label: 'داشبورد', icon: LayoutDashboard },
  { to: '/notifications', label: 'اعلان‌ها', icon: Bell },
  { to: '/profile', label: 'پروفایل', icon: UserRound },
  { to: '/account', label: 'حساب و اشتراک', icon: WalletCards },
  // تیکتِ پشتیبانی (۱۴/۴؛ سندِ اولیه ۱۱)
  { to: '/tickets', label: 'پشتیبانی', icon: LifeBuoy },
] as const
