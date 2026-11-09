import { Bell, BookOpenText, Building2, LifeBuoy, UserPlus } from 'lucide-react'

/**
 * منوی داشبوردِ ثبت‌نامِ اولیه — فقط بخشِ «نمای کلی» با دقیقاً پنج گزینه (مرحلهٔ ۱۵/۱؛ سندِ داشبوردِ اولیه ۲.۲).
 *
 * پروفایل از منوی آدمکِ نوارِ بالا باز می‌شود و خریدِ مجتمع همان «ایجاد مجتمع» است. گزینه‌ی تازه فقط با سندِ محصول.
 * کیفِ پول از ۲۰۲۶-۱۰-۳۱ برای همه برداشته شده و برنمی‌گردد (سند ۱۸).
 */
export const REGISTRANT_NAV = [
  { to: '/dashboard', label: 'راهنما', icon: BookOpenText },
  { to: '/create-complex', label: 'ایجاد مجتمع', icon: Building2 },
  { to: '/membership', label: 'درخواست عضویت', icon: UserPlus },
  { to: '/notifications', label: 'اعلان‌ها', icon: Bell },
  { to: '/tickets', label: 'پشتیبانی سامانه', icon: LifeBuoy },
] as const

/** نشانیِ قدیمیِ «حساب و اشتراک»؛ بازگشتِ درگاه و پیوندهای قدیمی هنوز به آن می‌آیند */
export const LEGACY_PURCHASE_PATH = '/account'
