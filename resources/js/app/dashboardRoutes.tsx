import { lazy, type ComponentType, type LazyExoticComponent } from 'react'
import { Navigate, Route, Routes, matchPath, useLocation } from 'react-router-dom'
import { Loader2 } from 'lucide-react'
import { leaveToAuth } from '@/shared/lib/leaveToAuth'
import { useAuth, useAuthStore } from '@/shared/stores/authStore'
import type { UserRole } from '@/shared/types'
import { ProtectedRoute } from './ProtectedRoute'

/*
 * سه داشبورد، سه روتر (بندِ ۲ ِ فایلِ «بررسی جدید ۲»؛ مرحلهٔ ۱۰ · فاز ۱۶).
 *
 * پیش از این یک `AppRouter` بود با سه گروهِ مسیرِ نقش‌محور: مسیرِ مدیر در روترِ ساکن هم ثبت بود و فقط `ProtectedRoute`
 * با فهرستِ نقش جلویش را می‌گرفت. حالا هر داشبورد روترِ خودش را دارد که **فقط** مسیرهای خودش را می‌شناسد، و
 * `AppRouter` یکی را از نقشِ زمینه‌ی فعال (۱۰/۳) برمی‌گزیند. ظاهر، پوسته (`DashboardLayout`) و صفحه‌ها همان‌اند؛ مرزِ
 * دسترسیِ واقعی همچنان در سرور است.
 *
 * هر صفحه‌ی داشبورد چانک جدا می‌شود تا بازدیدکننده‌ی یک داشبورد صفحه‌های داشبوردِ دیگر را دانلود نکند.
 */
const page = <T extends Record<string, ComponentType>>(load: () => Promise<T>, name: keyof T) =>
  lazy(() => load().then((m) => ({ default: m[name] })))

const DashboardLayout = page(() => import('@/shared/layout/DashboardLayout'), 'DashboardLayout')
const ForbiddenPage = page(() => import('@/features/error/ForbiddenPage'), 'ForbiddenPage')
const NotFoundPage = page(() => import('@/features/error/NotFoundPage'), 'NotFoundPage')

/** یک مسیرِ داشبورد: نشانی و صفحه‌اش. روترها و آزمونِ هم‌خوانیِ منو هر دو از همین جدول می‌خوانند. */
export interface DashboardRoute {
  path: string
  page: LazyExoticComponent<ComponentType>
}

const CalendarPage = page(() => import('@/features/calendar/CalendarPage'), 'CalendarPage')
const panel = () => import('@/features/system/panel/pages')
const systemPages = () => import('@/features/system/pages')
const systemBilling = () => import('@/features/system/billing/pages')
const DashboardHome = page(() => import('@/features/dashboard/DashboardPage'), 'DashboardPage')
const PlatformOverview = page(panel, 'PlatformOverviewPanel')
function PlatformHomePage() {
  const inComplex = useAuthStore((state) => Boolean(state.user?.complex))
  return (
    <div className="flex flex-col gap-5">
      <PlatformOverview />
      {inComplex && <DashboardHome />}
    </div>
  )
}
// صفحه‌ی اصلیِ سوپر ادمین (۱۴/۹؛ سند ۵): نمای کلی و، اگر مجتمعی را برگزیده، زیرش داشبوردِ همان؛ چانکِ ریزِ تازه نمی‌سازد
const PlatformHome = lazy(() => Promise.resolve({ default: PlatformHomePage }))
const billing = () => import('@/features/billing/pages')
const ledger = () => import('@/features/billing/ledger/pages')
const managers = () => import('@/features/managers/pages')
const operations = () => import('@/features/operations/pages')
const announcements = () => import('@/features/messaging/announcements/AnnouncementsPage')
// چهار فرمِ اطلاعات، خروجیِ واحد و «تنظیمات داشبورد» یک چانک‌اند (۱۶/۵)
const information = () => import('@/features/information/pages')

/** مشترکِ هر سه: هر عضوِ واردشده — مدیر و ادمینِ کل هم واحدِ شخصی و کیف دارند. */
export const SHARED_ROUTES: DashboardRoute[] = [
  {
    path: '/dashboard',
    page: DashboardHome,
  },
  // ۱۶/۱۰: هر بخش دو کارت دارد — دیدن (`list`) و «ایجاد…» (`manage`)
  { path: '/announcements', page: page(operations, 'AnnouncementsHome') },
  { path: '/announcements/list', page: page(announcements, 'AnnouncementsPage') },
  { path: '/announcements/manage', page: page(announcements, 'ManageAnnouncementsPage') },
  { path: '/announcements/manage/new', page: page(announcements, 'AnnouncementFormPage') },
  { path: '/announcements/manage/:id/edit', page: page(announcements, 'AnnouncementFormPage') },
  {
    path: '/messenger',
    page: page(() => import('@/features/messaging/messenger/MessengerPage'), 'MessengerPage'),
  },
  {
    path: '/messenger/:id',
    page: page(() => import('@/features/messaging/messenger/MessengerPage'), 'MessengerPage'),
  },
  // همه‌ی اعلان‌ها، برای همه‌ی نقش‌ها (R27)
  {
    path: '/notifications',
    page: page(() => import('@/features/notifications/NotificationsPage'), 'NotificationsPage'),
  },
  {
    path: '/my-bills',
    page: page(() => import('@/features/billing/my-bills/pages'), 'MyBillsPage'),
  },
  { path: '/my-reports', page: page(billing, 'MyReportsPage') },
  { path: '/my-reports/bills', page: page(billing, 'MyBillReportPage') },
  { path: '/my-reports/expenses', page: page(ledger, 'MyExpensesReportPage') },
  { path: '/my-reports/incomes', page: page(ledger, 'MyIncomesReportPage') },
  { path: '/my-expenses/*', page: page(ledger, 'MyExpensesPage') },
  { path: '/my-incomes/*', page: page(ledger, 'MyIncomesPage') },
  // ۱۴/۶ و ۱۶/۱۰: امورِ عمومی برای هر عضو؛ «ایجاد…» خودش مجوز را می‌سنجد و سرور دوباره
  { path: '/services', page: page(operations, 'ServicesHome') },
  { path: '/services/list', page: page(operations, 'ServicesPage') },
  { path: '/services/manage', page: page(operations, 'ServicesManagePage') },
  { path: '/services/manage/new', page: page(operations, 'ServiceFormPage') },
  { path: '/services/manage/:id/edit', page: page(operations, 'ServiceFormPage') },
  { path: '/guards', page: page(operations, 'GuardsHome') },
  { path: '/guards/list', page: page(operations, 'GuardsPage') },
  { path: '/guards/manage', page: page(operations, 'GuardsManagePage') },
  { path: '/guards/manage/new', page: page(operations, 'GuardFormPage') },
  { path: '/guards/manage/:id/edit', page: page(operations, 'GuardFormPage') },
  { path: '/incidents', page: page(operations, 'IncidentsHome') },
  { path: '/incidents/list', page: page(operations, 'IncidentsPage') },
  { path: '/incidents/list/new', page: page(operations, 'IncidentFormPage') },
  { path: '/incidents/manage', page: page(operations, 'IncidentsManagePage') },
  { path: '/incidents/manage/new', page: page(operations, 'IncidentSendPage') },
  { path: '/incidents/received', page: page(operations, 'IncidentsReceivedPage') },
  { path: '/incidents/:id', page: page(operations, 'IncidentDetailPage') },
  { path: '/complaints', page: page(operations, 'ComplaintsHome') },
  { path: '/complaints/list', page: page(operations, 'ComplaintsPage') },
  { path: '/complaints/list/new', page: page(operations, 'ComplaintFormPage') },
  { path: '/complaints/manage', page: page(operations, 'ComplaintsManagePage') },
  { path: '/complaints/manage/new', page: page(operations, 'ComplaintSendPage') },
  { path: '/complaints/received', page: page(operations, 'ComplaintsReceivedPage') },
  { path: '/complaints/:id', page: page(operations, 'ComplaintDetailPage') },
  { path: '/amenities', page: page(operations, 'AmenitiesHome') },
  { path: '/amenities/list', page: page(operations, 'AmenitiesPage') },
  { path: '/amenities/mine', page: page(operations, 'MyBookingsPage') },
  { path: '/amenities/manage', page: page(operations, 'AmenitiesManagePage') },
  { path: '/amenities/manage/new', page: page(operations, 'AmenityFormPage') },
  { path: '/amenities/manage/:id', page: page(operations, 'AmenityBookingsPage') },
  { path: '/amenities/manage/:id/edit', page: page(operations, 'AmenityFormPage') },
  { path: '/amenities/:id', page: page(operations, 'AmenityBookingPage') },
  { path: '/rules', page: page(operations, 'RulesPage') },
  // قراردادها (۱۶/۱۱): برای مدیر جدولِ افراد، برای واحد پوشه‌های خودش
  { path: '/contracts', page: page(operations, 'ContractsPage') },
  // فضاهای تبلیغاتی («جزئیات ۴»، بندِ ۱۰): برای مدیر دو کارت و مدیریتِ رزروها، برای واحد خودِ فضاها و خریدِ جا
  { path: '/ad-spaces', page: page(operations, 'AdSpacesHome') },
  { path: '/ad-spaces/history', page: page(operations, 'AdHistoryPage') },
  { path: '/ad-spaces/:id', page: page(operations, 'AdSpaceDetailPage') },
  // ۱۴/۵: دفترچه‌ی تلفن برای هر عضو و مدیرانِ مجتمع برای ساکن
  {
    path: '/phone-book',
    page: page(() => import('@/features/residents/pages'), 'PhoneBookPage'),
  },
  { path: '/community-managers', page: page(managers, 'ManagersListPage') },
  // ۱۴/۴: تیکتِ پشتیبانیِ خودِ حساب — مدیر و واحد (حسابِ اولیه در `RegistrantRouter`)
  {
    path: '/tickets',
    page: page(() => import('@/features/support/tickets/TicketsPage'), 'TicketsPage'),
  },
  {
    path: '/tickets/:id',
    page: page(() => import('@/features/support/tickets/TicketDetailPage'), 'TicketDetailPage'),
  },
  // ۱۴/۳: مالیِ مجتمع برای ساکن (سیاستِ نمایشِ مدیر، سمتِ سرور)
  // منوی واحد (۱۴/۱۱): «اطلاعات واحد» و بسته‌ی خروجی، یک چانک
  { path: '/my-unit', page: page(information, 'MyUnitPage') },
  {
    path: '/pay/:billId',
    page: page(() => import('@/features/billing/my-bills/pages'), 'PayBillPage'),
  },
  {
    path: '/search',
    page: page(() => import('@/features/tools/search/SearchResultsPage'), 'SearchResultsPage'),
  },
  {
    path: '/calculator',
    page: page(() => import('@/features/tools/calculator/CalculatorPage'), 'CalculatorPage'),
  },
  { path: '/profile', page: page(() => import('@/features/profile/pages'), 'ProfilePage') },
  /*
   * تقویم و یادآورها (۱۳/۷؛ ایرادات ۱۰، بندهای ۶۸ و ۶۹): واحد، مدیر و سوپر ادمین — نه داشبوردِ اولیه (روترِ خودش آن را
   * ندارد و سرور هم رد می‌کند). تاریخچه همان صفحه با محتوای دیگر.
   */
  { path: '/calendar', page: CalendarPage },
  { path: '/calendar/history', page: CalendarPage },
  // چینش و تمِ خودِ حساب — هر چهار داشبورد و سکو (۱۶/۵)
  { path: '/settings/dashboard', page: page(information, 'DashboardSettingsPage') },
  // مالک/مستأجرِ فعلی یا مدیر — مجوز در سرور (مرحلهٔ ۱۰ · فاز ۷)
  {
    path: '/units/:unitId/information',
    page: page(information, 'UnitInformationPage'),
  },
]

/** مدیریتِ مجتمع: مدیر، و ادمینِ کل در مجتمعی که برگزیده. */
const AccountPage = page(() => import('@/features/account/AccountPage'), 'AccountPage')

export const MANAGER_ROUTES: DashboardRoute[] = [
  // آیین‌نامه (۱۶/۱۰): تابلو در `/rules` برای همه است؛ نوشتنش فقط با مدیرِ اصلی
  { path: '/rules/board', page: page(operations, 'RulesBoardPage') },
  { path: '/rules/manage', page: page(operations, 'RulesManagePage') },
  { path: '/rules/manage/:section', page: page(operations, 'RulesManagePage') },
  // قراردادِ هر نفر، «قراردادهای دیگر» و فضاهای تبلیغاتی (۱۶/۱۱؛ فقط تجاری)
  { path: '/contracts/general', page: page(operations, 'GeneralContractsPage') },
  { path: '/contracts/people/:id', page: page(operations, 'ContractPersonPage') },
  { path: '/ad-spaces/list', page: page(operations, 'AdSpacesPage') },
  { path: '/ad-spaces/manage', page: page(operations, 'AdSpacesManagePage') },
  { path: '/ad-spaces/new', page: page(operations, 'AdSpaceFormPage') },
  { path: '/ad-spaces/contracts', page: page(operations, 'AdContractsPage') },
  { path: '/ad-spaces/schedule', page: page(operations, 'AdSchedulePage') },
  { path: '/ad-spaces/report', page: page(operations, 'AdReportPage') },
  { path: '/ad-spaces/:id/edit', page: page(operations, 'AdSpaceFormPage') },
  { path: '/ad-spaces/:id/contracts', page: page(operations, 'AdSpaceContractsPage') },
  { path: '/ad-spaces/:id/units', page: page(operations, 'AdSpaceUnitsPage') },
  /*
   * «تنظیماتِ حساب» (۱۳/۶؛ ایرادات ۱۰، بندِ ۲): فقط داشبوردِ مدیر — نه واحد (پیش از این در مسیرهای مشترک بود). سوپر
   * ادمین «تنظیماتِ حساب» اش مدیریتِ پلن‌هاست (`/system/plans`) و سرور خرید را از او هم رد می‌کند. `/new-complex`
   * از ۱۳/۳ نیست: خریدِ مجتمعِ تازه از همان داشبوردِ اولیه است (ایرادات ۱۱، بندِ ۵.۶).
   */
  { path: '/account', page: AccountPage },
  // «تاریخچه‌ی پرداخت‌ها» — همان صفحه، محتوای دیگر (بندِ ۲۶)
  { path: '/account/history', page: AccountPage },
  // سهمیه‌ی ماهانه‌ی پیامک — فقط مدیر (R27)
  {
    path: '/sms-campaign',
    page: page(() => import('@/features/notifications/SmsCampaignPage'), 'SmsCampaignPage'),
  },
  {
    path: '/invitations',
    page: page(() => import('@/features/residents/pages'), 'InvitationsPage'),
  },
  {
    path: '/invitations/qr',
    page: page(() => import('@/features/residents/pages'), 'InviteQrPage'),
  },
  {
    path: '/invitations/link',
    page: page(() => import('@/features/residents/pages'), 'InviteLinkPage'),
  },
  {
    path: '/invitations/in-app',
    page: page(() => import('@/features/residents/pages'), 'InAppInvitationsPage'),
  },
  {
    path: '/invitations/send',
    page: page(() => import('@/features/residents/pages'), 'SendInvitationsPage'),
  },
  {
    path: '/invitations/received',
    page: page(() => import('@/features/residents/pages'), 'ReceivedRequestsPage'),
  },
  {
    path: '/residents',
    page: page(() => import('@/features/residents/pages'), 'ResidentsPage'),
  },
  {
    path: '/residents/removed',
    page: page(() => import('@/features/residents/pages'), 'RemovedResidentsPage'),
  },
  {
    path: '/residents/:residentId',
    page: page(() => import('@/features/information/pages'), 'ResidentOverviewPage'),
  },
  { path: '/bills', page: page(billing, 'IssuedBillsPage') },
  { path: '/bills/new', page: page(billing, 'BillFormPage') },
  { path: '/bills/:batchId/edit', page: page(billing, 'BillFormPage') },
  { path: '/managers', page: page(managers, 'ManagersPage') },
  { path: '/managers/assign', page: page(managers, 'AssignManagersPage') },
  { path: '/managers/assign/primary', page: page(managers, 'PrimaryManagersPage') },
  { path: '/managers/assign/sub', page: page(managers, 'SubManagersPage') },
  { path: '/rent', page: page(billing, 'RentPage') },
  { path: '/rent/amounts', page: page(billing, 'RentAmountsPage') },
  { path: '/rent/issue', page: page(billing, 'RentIssuedPage') },
  { path: '/rent/issue/new', page: page(billing, 'RentIssueFormPage') },
  { path: '/rent/issue/schedule', page: page(billing, 'RentSchedulePage') },
  { path: '/rent/issue/:batchId/edit', page: page(billing, 'RentEditPage') },
  { path: '/expenses/*', page: page(ledger, 'ExpensesPage') },
  { path: '/incomes/*', page: page(ledger, 'IncomesPage') },
  { path: '/reports', page: page(billing, 'ManagerReportsPage') },
  { path: '/reports/bills', page: page(billing, 'BillReportPage') },
  { path: '/reports/rent', page: page(billing, 'RentReportPage') },
  { path: '/reports/expenses', page: page(ledger, 'ExpensesReportPage') },
  { path: '/reports/incomes', page: page(ledger, 'IncomesReportPage') },
  { path: '/payments', page: page(billing, 'PaymentsPage') },
  { path: '/payments/history', page: page(billing, 'PaymentHistoryPage') },
  { path: '/payments/:batchId', page: page(billing, 'BatchPage') },
  { path: '/payments/:batchId/bills/:billId', page: page(billing, 'BatchBillPage') },
  { path: '/payments/:batchId/:state', page: page(billing, 'BatchPeoplePage') },
  {
    path: '/settings/information',
    page: page(information, 'ComplexInformationPage'),
  },
  {
    path: '/settings/complex',
    page: page(() => import('@/features/settings/ComplexSettingsPage'), 'ComplexSettingsPage'),
  },
]

/** فقط ادمینِ کلِ سکو. */
export const PLATFORM_ROUTES: DashboardRoute[] = [
  {
    path: '/system/complexes',
    page: page(() => import('@/features/system/ComplexesPage'), 'ComplexesPage'),
  },
  // آمارِ کلِ پلتفرم (R29)
  {
    path: '/system/stats',
    page: page(() => import('@/features/system/PlatformStatsPage'), 'PlatformStatsPage'),
  },
  // «تنظیمات حساب» و «خریدها» (۱۶/۱۲)
  { path: '/system/plans', page: page(systemBilling, 'PricingPage') },
  { path: '/system/purchases', page: page(systemBilling, 'PurchasesPage') },
  {
    path: '/system/ads',
    page: page(() => import('@/features/system/ads/AdvertisementsPage'), 'AdvertisementsPage'),
  },
  {
    path: '/system/blog',
    page: page(() => import('@/features/system/blog/BlogPostsPage'), 'BlogPostsPage'),
  },
  {
    path: '/system/blog/new',
    page: page(() => import('@/features/system/blog/BlogEditorPage'), 'BlogEditorPage'),
  },
  {
    path: '/system/blog/:id',
    page: page(() => import('@/features/system/blog/BlogEditorPage'), 'BlogEditorPage'),
  },
  {
    path: '/system/site',
    page: page(systemPages, 'SiteSettingsPage'),
  },
  // ۱۴/۴: صفِ تیکت‌های پشتیبانی
  {
    path: '/system/tickets',
    page: page(
      () => import('@/features/support/tickets/staff/SystemTicketsPage'),
      'SystemTicketsPage',
    ),
  },
  {
    path: '/system/tickets/:id',
    page: page(
      () => import('@/features/support/tickets/staff/SystemTicketDetailPage'),
      'SystemTicketDetailPage',
    ),
  },
  {
    path: '/system/feedback',
    page: page(systemPages, 'FeedbackInboxPage'),
  },
  {
    path: '/system/settlement-accounts',
    page: page(systemPages, 'SettlementAccountsPage'),
  },
  {
    path: '/system/members',
    page: page(() => import('@/features/system/MembersPage'), 'MembersPage'),
  },
  { path: '/system/sms', page: page(systemPages, 'SmsPage') },
  { path: '/system/events', page: page(panel, 'SystemEventsPage') },
  { path: '/system/complexes/deleted', page: page(panel, 'DeletedComplexesPage') },
  { path: '/system/members/deleted', page: page(panel, 'DeletedMembersPage') },
  { path: '/system/complexes/:id', page: page(panel, 'ComplexDetailPage') },
  { path: '/system/complexes/:id/information', page: page(panel, 'ComplexInformationView') },
  { path: '/system/complexes/:id/people', page: page(panel, 'ComplexPeoplePage') },
  { path: '/system/complexes/:id/people/:userId', page: page(panel, 'ComplexUnitView') },
  { path: '/system/members/:id', page: page(panel, 'MemberDetailPage') },
  {
    path: '/system/communications',
    page: page(systemPages, 'CommunicationsPage'),
  },
  {
    path: '/system/observability',
    page: page(
      () => import('@/features/system/observability/ObservabilityPage'),
      'ObservabilityPage',
    ),
  },
  {
    path: '/system/audit',
    page: page(systemPages, 'AuditLogPage'),
  },
  {
    path: '/system/backup',
    page: page(() => import('@/features/system/SystemBackupPage'), 'SystemBackupPage'),
  },
]

export type Dashboard = 'unit' | 'manager' | 'platform'

/** مسیرهای هر داشبورد — همان‌هایی که روترش ثبت می‌کند و نه بیشتر. */
export const DASHBOARD_ROUTES: Record<Dashboard, DashboardRoute[]> = {
  unit: SHARED_ROUTES,
  manager: [...SHARED_ROUTES, ...MANAGER_ROUTES],
  // `/dashboard` برای سوپر ادمین با نمای کلی (۱۴/۹)
  platform: [
    ...SHARED_ROUTES.map((route) =>
      route.path === '/dashboard' ? { ...route, page: PlatformHome } : route,
    ),
    ...MANAGER_ROUTES,
    ...PLATFORM_ROUTES,
  ],
}

/** داشبوردِ هر نقش — نقشِ زمینه‌ی فعال، نه نقشِ ذخیره در حساب (۱۰/۳). */
export function dashboardFor(
  role: UserRole | undefined,
  declared?: 'select' | 'initial' | Dashboard,
): Dashboard {
  // ۱۲/۱: داشبورد را سرور اعلام می‌کند؛ نقش فقط برای پاسخِ سرورِ قدیمی‌تر. «انتخاب» و «اولیه» روترِ خودشان را دارند
  if (declared && declared !== 'initial' && declared !== 'select') return declared
  if (role === 'super_admin') return 'platform'
  if (role === 'complex_admin') return 'manager'
  return 'unit'
}

/** آیا این نشانی مالِ یکی از داشبوردهاست (هر کدام)؟ */
export function isDashboardPath(pathname: string): boolean {
  return Object.values(DASHBOARD_ROUTES).some((routes) =>
    routes.some((route) => matchPath(route.path, pathname) !== null),
  )
}

/**
 * نشانی‌ای که در این داشبورد نیست: مالِ داشبوردِ دیگر ← «دسترسی ندارید» (همان رفتارِ پیشین)، ناشناخته ← ۴۰۴.
 * بیرون از نشست، مسیرِ داشبوردِ دیگر هم به ورود می‌رود — همان کاری که `ProtectedRoute` می‌کرد.
 */
function OutsideThisDashboard() {
  const { pathname } = useLocation()
  const { isAuthenticated, isLoading } = useAuth()

  if (!isDashboardPath(pathname)) return <NotFoundPage />

  // نقش هنوز نرسیده: شاید همین مسیر مالِ داشبوردی باشد که پس از `/me` برگزیده می‌شود
  if (isLoading) {
    return (
      <div
        className="flex min-h-screen items-center justify-center"
        style={{ backgroundColor: 'var(--surface-canvas)' }}
      >
        <Loader2 size={28} className="animate-spin" style={{ color: 'var(--color-brand-500)' }} />
      </div>
    )
  }

  if (!isAuthenticated) {
    leaveToAuth()
    return null
  }

  return <Navigate to="/forbidden" replace />
}

/** روترِ یک داشبورد: فقط مسیرهای خودش، در همان پوسته. */
export function DashboardRouter({ dashboard }: { dashboard: Dashboard }) {
  return (
    <Routes>
      {/* صفحه‌های عمومی (/ , /auth , /demo , /support) اینجا نیستند؛ لاراول آن‌ها را MPA سرو می‌کند */}
      <Route path="/forbidden" element={<ForbiddenPage />} />

      <Route element={<ProtectedRoute />}>
        <Route element={<DashboardLayout />}>
          {DASHBOARD_ROUTES[dashboard].map(({ path, page: Page }) => (
            <Route key={path} path={path} element={<Page />} />
          ))}
        </Route>
      </Route>

      <Route path="*" element={<OutsideThisDashboard />} />
    </Routes>
  )
}
