import {
  Landmark,
  Activity,
  LifeBuoy,
  FileBarChart,
  PiggyBank,
  Award,
  BadgePercent,
  BarChart3,
  Building,
  Building2,
  CircleUserRound,
  ClipboardCheck,
  ClipboardList,
  Crown,
  DatabaseBackup,
  LayoutDashboard,
  Megaphone,
  Megaphone as MegaphoneIcon,
  Newspaper,
  BellRing,
  MessageSquare,
  MessageSquareWarning,
  Receipt,
  ScrollText,
  ScrollText as AuditIcon,
  Server,
  Settings2,
  MessageSquareHeart,
  Share2,
  Smartphone,
  UserCog,
  Users,
  Wallet,
} from 'lucide-react'
import type { NavSection, UserRole } from '@/shared/types'

const ADMINS: UserRole[] = ['super_admin', 'complex_admin']
const RESIDENTS: UserRole[] = ['owner', 'tenant']
const SUPER: UserRole[] = ['super_admin']
const MANAGERS: UserRole[] = ['complex_admin']

/**
 * ساختار منوی داشبورد.
 *
 * `roles` تعیین می‌کند هر آیتم برای چه نقش‌هایی دیده شود؛ همان تفکیکی که
 * میدل‌ور `role:` سمت سرور اعمال می‌کند، تا منو چیزی نشان ندهد که کاربر با
 * کلیک روی آن ۴۰۳ بگیرد.
 */
export const navSections: NavSection[] = [
  {
    id: 'overview',
    title: 'نمای کلی',
    items: [{ label: 'داشبورد', path: '/dashboard', icon: LayoutDashboard }],
  },
  {
    id: 'management',
    title: 'مدیریت',
    items: [
      // `permission` (۱۴/۱): مدیرِ فرعی فقط آنچه مدیرِ اصلی داده — همان کلیدِ `manager:` ِ سرور
      {
        label: 'واحدها',
        path: '/units',
        icon: Building2,
        roles: ADMINS,
        permission: 'residents_view',
      },
      {
        label: 'ساکنین',
        path: '/residents',
        icon: Users,
        roles: ADMINS,
        permission: 'residents_view',
      },
      { label: 'مدیران مجتمع', path: '/managers', icon: UserCog, roles: ADMINS },
      {
        label: 'قوانین شارژ',
        path: '/charge-rules',
        icon: ScrollText,
        roles: ADMINS,
        permission: 'bills',
      },
      {
        label: 'هزینه‌ها و درآمدها',
        path: '/finance',
        icon: Wallet,
        roles: ADMINS,
        permission: 'reports|expenses',
      },
      // ۱۴/۳: صندوق (پلنِ حرفه‌ای؛ صفحه‌اش خودش پیشنهادِ ارتقا می‌دهد) و مرکزِ گزارش
      {
        label: 'صندوق ساختمان',
        path: '/fund',
        icon: PiggyBank,
        roles: ADMINS,
        permission: 'reports|expenses',
      },
      {
        label: 'گزارش‌ها',
        path: '/reports',
        icon: FileBarChart,
        roles: ADMINS,
        permission: 'reports',
      },
      { label: 'قبوض و شارژ', path: '/bills', icon: Receipt, roles: ADMINS, permission: 'bills' },
      {
        label: 'بررسی پرداخت‌ها',
        path: '/payments',
        icon: ClipboardCheck,
        roles: ADMINS,
        permission: 'payments',
      },
      // سهمیه‌ی ماهانه‌ی پیامک یادآوری شارژ (R27)
      {
        label: 'پیامک یادآوری',
        path: '/sms-campaign',
        icon: MessageSquareWarning,
        roles: ADMINS,
        permission: 'sms',
      },
      {
        label: 'تخفیف و بخشودگی',
        path: '/discounts',
        icon: BadgePercent,
        roles: ADMINS,
        permission: 'bills',
      },
    ],
  },
  {
    id: 'general',
    title: 'عمومی',
    items: [
      { label: 'اطلاعات واحد', path: '/my-unit', icon: Building2, roles: RESIDENTS },
      { label: 'خروجی اطلاعات واحد', path: '/unit-export', icon: DatabaseBackup, roles: RESIDENTS },
      { label: 'صورت‌حساب‌های من', path: '/my-bills', icon: Receipt, roles: RESIDENTS },
      // ۱۴/۳: آنچه مدیر از هزینه، درآمد و صندوق برای ساکنان باز کرده
      { label: 'مالی مجتمع', path: '/community-finance', icon: Wallet, roles: RESIDENTS },
      { label: 'اطلاعیه‌ها', path: '/announcements', icon: Megaphone },
      { label: 'اعلان‌ها', path: '/notifications', icon: BellRing },
      { label: 'پیام‌رسان', path: '/messenger', icon: MessageSquare },
      // ۱۴/۵: دفترچه‌ی تلفن برای هر عضو (آنچه هر کس می‌بیند از سرور) و مدیران برای ساکن
      { label: 'دفترچه تلفن', path: '/phone-book', icon: Smartphone },
      // ۱۴/۶: عملیاتِ مجتمع؛ نوشتن را سرور با «مدیریتِ عملیات» می‌بندد
      { label: 'سرویس‌های دوره‌ای', path: '/services', icon: Settings2 },
      { label: 'نگهبانی', path: '/guards', icon: UserCog },
      { label: 'خسارات و حوادث', path: '/incidents', icon: MessageSquareWarning },
      // ۱۴/۷: اسناد؛ آنچه هر کس می‌بیند در سرور است
      { label: 'صورت‌جلسات', path: '/minutes', icon: ClipboardCheck },
      { label: 'قراردادها', path: '/contracts', icon: ScrollText },
      { label: 'مدیران مجتمع', path: '/community-managers', icon: UserCog, roles: RESIDENTS },
      // برای هر سه نقش: ساکن ثبت می‌کند، مسئول پیگیری، مدیر واگذار
      { label: 'درخواست‌ها', path: '/requests', icon: ClipboardList },
      { label: 'ساکنین خوش‌حساب', path: '/top-residents', icon: Award },
      // ۱۴/۴: تیکتِ خودِ حساب با تیمِ ساکنا — نه سوپر ادمین (او صفِ خودش را دارد)
      {
        label: 'پشتیبانی',
        path: '/tickets',
        icon: LifeBuoy,
        roles: ['complex_admin', 'owner', 'tenant'],
      },
    ],
  },
  {
    id: 'settings',
    title: 'تنظیمات',
    items: [
      // «اطلاعاتِ مجتمع» — بخشِ داشبوردِ مدیر (مرحلهٔ ۱۰ · فاز ۷؛ بندهای ۷ و ۱۸)
      { label: 'اطلاعات مجتمع', path: '/settings/information', icon: Building2, roles: ADMINS },
      {
        label: 'تنظیمات مجتمع',
        path: '/settings/complex',
        icon: Settings2,
        roles: ADMINS,
        permission: 'primary',
      },
      {
        label: 'بکاپ مجتمع',
        path: '/settings/backup',
        icon: DatabaseBackup,
        roles: ADMINS,
        permission: 'primary',
      },
      /*
       * «تنظیماتِ حساب» در منوی کناری، نه منوی آدمک (۱۳/۳؛ ایرادات ۱۰، بندِ ۲ و «داشبورد های آزمایشی» ۵.۲): مدیر و
       * سوپر ادمین — نه واحد (سرور هم رد می‌کند، ۱۳/۶). مدیر: پلن، تمدید و پرداخت؛ سوپر ادمین: مدیریتِ کارت‌ها، پلن‌ها و
       * قیمت‌ها، بی هیچ خرید و پرداختی (بندِ ۵).
       */
      {
        label: 'تنظیمات حساب',
        path: '/account',
        icon: CircleUserRound,
        roles: MANAGERS,
        permission: 'primary',
      },
    ],
  },
]

/**
 * منوی واحد با چهار گروهِ سند (۱۴/۱۱؛ سندِ واحد ۶). آیتم‌ها همان آیتم‌های بالا هستند؛ فقط گروه‌بندی فرق دارد.
 * هزینه، درآمد و صندوق در «مالی مجتمع» یک‌جا است و کیفِ پول برای همه برداشته شده.
 */
const RESIDENT_MENU: [string, string[]][] = [
  ['نمای کلی', ['/dashboard', '/my-unit', '/phone-book', '/community-managers']],
  [
    'مدیریت',
    [
      '/my-bills',
      '/community-finance',
      '/services',
      '/guards',
      '/incidents',
      '/minutes',
      '/contracts',
    ],
  ],
  ['عمومی', ['/announcements', '/notifications', '/messenger', '/requests', '/top-residents']],
  ['تنظیمات', ['/unit-export', '/tickets']],
]
const residentSections: NavSection[] = RESIDENT_MENU.map(([title, paths]) => ({
  id: title,
  title,
  items: paths.flatMap((path) =>
    navSections.flatMap((section) => section.items.filter((item) => item.path === path)),
  ),
}))

/**
 * منوی سوپر ادمین — گروه‌بندیِ بندِ ۷۷ ِ «سندِ داشبوردِ سوپر ادمین»، با «پنل پیامک» و «لاگ فعالیت» در «سیستم» (دستورِ
 * کارفرما ۲۰۲۶-۱۰-۳۰). آیتم‌هایی از آن بند که هنوز صفحه ندارند — اطلاعیه‌ها و پیامکِ عمومی (۱۴/۸) — با ساختنِ صفحه‌شان
 * اضافه می‌شوند؛ پیوندِ بی‌مقصد در منو نمی‌آید. «تیکت‌ها» با ۱۴/۴ آمد.
 */
export const platformSections: NavSection[] = [
  {
    id: 'overview',
    title: 'نمای کلی',
    items: [{ label: 'داشبورد', path: '/dashboard', icon: LayoutDashboard }],
  },
  {
    id: 'p-management',
    title: 'مدیریت',
    items: [
      // پلن‌ها همان «تنظیماتِ حساب» ِ سوپر ادمین است (۱۳/۶، «داشبورد های آزمایشی» ۵.۲)
      {
        label: 'تنظیمات حساب و پلن‌ها',
        path: '/system/plans',
        icon: CircleUserRound,
        roles: SUPER,
      },
      { label: 'اشتراک‌ها', path: '/system/subscriptions', icon: Crown, roles: SUPER },
      { label: 'مجتمع‌ها', path: '/system/complexes', icon: Building, roles: SUPER },
      { label: 'کاربران', path: '/system/members', icon: Users, roles: SUPER },
      // صفِ تیکت‌های پشتیبانی (۱۴/۴) و فرمِ بازخوردِ سایت (مرحلهٔ ۷ · فاز ۴) — دو چیزِ جدا (تصمیمِ د-۴)
      { label: 'تیکت‌ها', path: '/system/tickets', icon: LifeBuoy, roles: SUPER },
      { label: 'بازخوردها', path: '/system/feedback', icon: MessageSquareHeart, roles: SUPER },
      // بازیابیِ حساب بی شماره‌ی قبلی (مرحلهٔ ۹)
      { label: 'بازیابی حساب', path: '/system/account-recovery', icon: UserCog, roles: SUPER },
      // شبای تسهیمِ مدیرانِ مجتمع (۲۰۲۶-۱۰-۳۱)
      {
        label: 'حساب‌های تسهیم',
        path: '/system/settlement-accounts',
        icon: Landmark,
        roles: SUPER,
      },
    ],
  },
  {
    id: 'p-general',
    title: 'عمومی',
    items: [{ label: 'مرکز اعلان‌ها', path: '/system/events', icon: BellRing, roles: SUPER }],
  },
  {
    id: 'system',
    title: 'سیستم',
    items: [
      { label: 'آمار پلتفرم', path: '/system/stats', icon: BarChart3, roles: SUPER },
      { label: 'تبلیغات صفحه اصلی', path: '/system/ads', icon: MegaphoneIcon, roles: SUPER },
      { label: 'بلاگ', path: '/system/blog', icon: Newspaper, roles: SUPER },
      { label: 'فوتر و شبکه‌ها', path: '/system/site', icon: Share2, roles: SUPER },
      { label: 'پایش و تحلیل', path: '/system/observability', icon: Activity, roles: SUPER },
      { label: 'پنل پیامک', path: '/system/sms', icon: Smartphone, roles: SUPER },
      { label: 'اطلاع‌رسانی', path: '/system/communications', icon: Megaphone, roles: SUPER },
      { label: 'لاگ فعالیت', path: '/system/audit', icon: AuditIcon, roles: SUPER },
    ],
  },
  {
    id: 'p-settings',
    title: 'تنظیمات',
    items: [{ label: 'بکاپ و بازیابی', path: '/system/backup', icon: Server, roles: SUPER }],
  },
]

/**
 * بخش‌هایی از منو که این نقش اجازه‌ی دیدنشان را دارد (بخش‌های خالی حذف می‌شوند).
 *
 * سوپر ادمین منوی پلتفرم را دارد؛ ابزارهای یک مجتمع (واحدها، قبوض، پیام‌رسان…) فقط وقتی مجتمعی را از «مجتمع‌ها» برگزیده،
 * در بخشِ جدای «مجتمعِ برگزیده» — بی مجتمع همه‌شان فقط «ابتدا یک مجتمع را انتخاب کنید» می‌گفتند.
 */
export function visibleSections(
  role: UserRole | undefined,
  {
    complexSelected = false,
    managerPermissions,
    isPrimaryManager = false,
  }: { complexSelected?: boolean; managerPermissions?: string[]; isPrimaryManager?: boolean } = {},
): NavSection[] {
  if (!role) return []

  if (role === 'super_admin') {
    const complexItems = navSections
      .filter((section) => section.id !== 'overview')
      .flatMap((section) => section.items)
      .filter(
        (item) =>
          item.roles?.includes('super_admin') || (!item.roles && item.path !== '/notifications'),
      )
    return complexSelected
      ? [
          ...platformSections,
          { id: 'selected-complex', title: 'مجتمعِ برگزیده', items: complexItems },
        ]
      : platformSections
  }

  return (RESIDENTS.includes(role) ? residentSections : navSections)
    .map((section) => ({
      ...section,
      items: section.items.filter(
        (item) =>
          (!item.roles || item.roles.includes(role)) &&
          managerAllows(item.permission, role, managerPermissions, isPrimaryManager),
      ),
    }))
    .filter((section) => section.items.length > 0)
}

/**
 * مجوزِ مدیرِ فرعی برای یک آیتم (۱۴/۱). فقط مدیر سنجیده می‌شود؛ پاسخِ بی `managerPermissions` (پیش از ۱۴/۱) یعنی
 * «نمی‌دانم» و چیزی پنهان نمی‌شود — سرور با ۴۰۳ و پیامِ روشن جواب می‌دهد.
 */
function managerAllows(
  permission: string | undefined,
  role: UserRole,
  granted: string[] | undefined,
  isPrimary: boolean,
): boolean {
  if (!permission || role !== 'complex_admin' || granted === undefined || isPrimary) return true
  if (permission === 'primary') return false
  return permission.split('|').some((key) => granted.includes(key))
}
