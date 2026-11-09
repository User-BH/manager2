import { DashboardLayout } from '@/shared/layout/DashboardLayout'
import type { NavSection } from '@/shared/types'
import { REGISTRANT_NAV } from './navigation'

/** سایدبارِ همین حالت: یک بخشِ «نمای کلی» با پنج گزینه (۱۵/۱؛ سندِ داشبوردِ اولیه ۲.۲) */
const SECTIONS: NavSection[] = [
  {
    id: 'overview',
    title: 'نمای کلی',
    items: REGISTRANT_NAV.map(({ to, label, icon }) => ({ label, path: to, icon })),
  },
]

/**
 * پوسته‌ی تجربه‌ی «ثبت‌نام‌کننده‌ی اولیه» (مرحلهٔ ۸ · فاز ۱).
 *
 * از ۲۰۲۶-۱۰-۲۹ (بندِ ۷) همان پوسته‌ی سه داشبوردِ دیگر است: آیتم‌ها در سایدبارِ سمتِ راست (و کشوی موبایل)، نه
 * زبانه‌های زیرِ سرصفحه — همان رفتار، همان جمع‌شدن و همان نوارِ بالا. فقط منو مالِ خودش است (پنج مقصدِ همین حالت)،
 * و ابزارهای نوار از ماتریسِ `topBar.ts` (`initial`: آدمک، اعلان و تم — بی جست‌وجو، ماشین‌حساب و تقویم).
 *
 * ⚠️ مرزِ اصلی سمتِ سرور است، نه این منو: `LockInitialAccount` و `RegistrantRouter`.
 */
export function RegistrantLayout() {
  return (
    <DashboardLayout
      sections={SECTIONS}
      navLabel="منوی حساب"
      experience="registrant"
      presence={false}
    />
  )
}
