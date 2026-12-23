import { lazy } from 'react'
import { Navigate, Route, Routes, useLocation } from 'react-router-dom'
/*
 * صفحه‌ی دعوت‌ها (۱۳/۵) ایستا، درونِ چانکِ همین روتر که خودش تنبل است: جدا، چانکِ ریزِ بیست‌وششم می‌ساخت و از سقفِ
 * فایل‌های ریزِ باندل (`bundleBudget.test.ts`) می‌گذشت. بیشترِ وزنش (`ReceivedInvitations`) از پیش چانکِ مشترکِ خودش را دارد.
 */
import {
  RegistrantInvitationsPage,
  RegistrantMembershipPage,
} from '@/features/registrant/RegistrantInvitationsPage'
import { RegistrantLayout } from '@/features/registrant/RegistrantLayout'
import { LEGACY_PURCHASE_PATH, REGISTRANT_NAV } from '@/features/registrant/navigation'
import { INVITATIONS_PATH } from '@/shared/lib/accountContext'
import { ProtectedRoute } from './ProtectedRoute'

/**
 * تجربه‌ی «ثبت‌نام‌کننده‌ی اولیه» — چهارمین داشبورد (مرحلهٔ ۸ · فاز ۱).
 *
 * ─── چرا روترِ جدا و نه پنهان‌کردنِ آیتم‌ها ────────────────────────────────
 * پیش از این، کسی که ثبت‌نام کرده ولی به مجتمعی وصل نبود همان پوسته و همان
 * مسیرهای ساکن را می‌گرفت (قبض‌های من، درخواست‌ها، پیام‌رسان …) و
 * فقط صفحه‌ی `/dashboard` برایش شاخه‌ی دیگری داشت؛ بقیه‌ی صفحه‌ها یا خالی
 * بودند یا نوشتن را رد می‌کردند. خواستِ کارفرما چهار تجربه‌ی مستقل است، نه
 * یک داشبورد که با نقش چیزهایی در آن پنهان شود.
 *
 * پس این‌جا **فقط** مسیرهای همین حالت تعریف شده‌اند و هر آدرسِ دیگری به
 * داشبوردِ خودش برمی‌گردد. چیدمان و صفحه‌ها (`features/registrant`) مالِ خودش‌اند؛ اجزای مشترک
 * (اعلان، تم، منوی کاربر، صفحه‌های پروفایل و حساب) بازاستفاده‌اند.
 *
 * ⚠️ مرزِ اصلی سمتِ سرور است، نه این‌جا: `LockInitialAccount` هر نوشتنی جز
 * راه‌های بیرون‌رفتن از این حالت را رد می‌کند و دامنه‌ی داده‌ی کاربرِ
 * بی‌مجتمع «هیچ‌چیز» است (`InitialAccountTest`).
 *
 * ⚠️ عمداً قابلیتِ تازه‌ای این‌جا نیامده: جزئیاتِ این داشبورد را کارفرما در
 * فایلِ داشبورد مشخص می‌کند. فقط پایه‌ای درست و قابلِ استفاده.
 */
const RegistrantDashboardPage = lazy(() =>
  import('@/features/registrant/RegistrantDashboardPage').then((m) => ({
    default: m.RegistrantDashboardPage,
  })),
)
const NotificationsPage = lazy(() =>
  import('@/features/notifications/NotificationsPage').then((m) => ({
    default: m.NotificationsPage,
  })),
)
const ProfilePage = lazy(() =>
  import('@/features/profile/pages').then((m) => ({ default: m.ProfilePage })),
)
const SecurityPage = lazy(() =>
  import('@/features/profile/pages').then((m) => ({ default: m.SecurityPage })),
)
/*
 * «حساب و اشتراک» ِ حسابِ اولیه صفحه‌ی خودش را دارد (مرحلهٔ ۹ · فاز ۵): ساختِ
 * مجتمع و خریدِ آنلاین، بی رسید. `AccountPage` ِ مشترک مالِ مدیر است و دست نمی‌خورد.
 */
const RegistrantPurchasePage = lazy(() =>
  import('@/features/registrant/RegistrantPurchasePage').then((m) => ({
    default: m.RegistrantPurchasePage,
  })),
)

// تیکتِ پشتیبانی (۱۴/۴؛ سندِ اولیه ۱۱) — همان صفحه‌های داشبوردهای دیگر
const TicketsPage = lazy(() =>
  import('@/features/support/tickets/TicketsPage').then((m) => ({ default: m.TicketsPage })),
)
const TicketDetailPage = lazy(() =>
  import('@/features/support/tickets/TicketDetailPage').then((m) => ({
    default: m.TicketDetailPage,
  })),
)

const PAGES: Record<(typeof REGISTRANT_NAV)[number]['to'], React.ReactElement> = {
  '/dashboard': <RegistrantDashboardPage />,
  '/create-complex': <RegistrantPurchasePage />,
  '/membership': <RegistrantMembershipPage />,
  '/notifications': <NotificationsPage />,
  '/tickets': <TicketsPage />,
}

/**
 * نشانیِ قدیمیِ «حساب و اشتراک» به «ایجاد مجتمع» با همان پرسش (`?checkout=…` ِ بازگشتِ درگاه، `?type=&plan=` ِ کارت‌ها).
 * بازگشتِ درگاه را سرور می‌سازد و نباید با تغییرِ منو بشکند.
 */
function LegacyPurchaseRedirect() {
  const { search } = useLocation()

  return <Navigate to={`/create-complex${search}`} replace />
}

export function RegistrantRouter() {
  return (
    <Routes>
      <Route element={<ProtectedRoute />}>
        <Route element={<RegistrantLayout />}>
          {REGISTRANT_NAV.map((item) => (
            <Route key={item.to} path={item.to} element={PAGES[item.to]} />
          ))}
          {/* مقصدِ اعلانِ دعوت و گزینه‌ی «دعوت‌ها» ِ منوی آدمک (۱۳/۵) — زبانه‌ی جدا نیست؛ داشبورد هم دعوت‌ها را دارد */}
          <Route path={INVITATIONS_PATH} element={<RegistrantInvitationsPage />} />
          {/* پروفایل از منوی آدمک (۱۵/۱): در سایدبار نیست ولی مسیرش هست */}
          <Route path="/profile" element={<ProfilePage />} />
          <Route path="/profile/security" element={<SecurityPage />} />
          <Route path={LEGACY_PURCHASE_PATH} element={<LegacyPurchaseRedirect />} />
          {/* «تاریخچه‌ی پرداخت‌ها» ِ «حساب و اشتراک» (۱۳/۶، بندِ ۲۶) — همان صفحه، محتوای دیگر */}
          <Route path="/account/history" element={<RegistrantPurchasePage />} />
          {/* مقصدِ اعلانِ پاسخِ تیکت */}
          <Route path="/tickets/:id" element={<TicketDetailPage />} />
        </Route>
      </Route>

      {/* هر مسیرِ دیگری — صفحه‌های ساکن، مدیر یا ادمینِ کل — مالِ این حالت نیست */}
      <Route path="*" element={<Navigate to="/dashboard" replace />} />
    </Routes>
  )
}
