import type { ReactNode } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { ArrowLeft, Lock, Sparkles, type LucideIcon } from 'lucide-react'
import { useAuthStore } from '@/shared/stores/authStore'
import { toPersianDigits } from '@/shared/lib/format'
import type { DashboardLockState } from '@/shared/types'
import './dashboard.css'

/*
 * نگهبان‌های رابطِ داشبورد (مرحلهٔ ۱۴/۱): قابلیتِ پلن (`useEntitlement`، `UpgradeNotice`) و قفلِ داشبورد
 * (`DashboardLockGate`، ۱۶/۱). در یک ماژول کنارِ پوسته‌ی داشبورد، تا در چانکِ همان پوسته بنشینند — نه دو فایلِ ریزِ جدا
 * (`tests/js/bundleBudget.test.ts`)، و نه در چانکِ مشترکِ صفحه‌های عمومی که این‌ها را لازم ندارند.
 */

/**
 * کلیدهای canonical ِ قابلیتِ پلن (مرحلهٔ ۱۴/۱) — همان `App\Enums\Feature` ِ سرور.
 *
 * ⚠️ این فقط برای رابط است: سرور همین کلید را با `entitled:` و `Entitlements` جدا می‌سنجد و مسیرِ مستقیمِ API را با
 * ۴۰۲ رد می‌کند. رابط فقط نمی‌گذارد کاربر به درِ بسته بخورد و می‌گوید کدام پلن بازش می‌کند.
 */
export type EntitlementKey =
  | 'online_bill_payment'
  | 'reports'
  | 'expenses'
  | 'incomes'
  | 'incidents'
  | 'complaints'
  | 'contracts'
  | 'ad_spaces'
  | 'amenities'
  | 'calendar_reminders'
  | 'automatic_alerts'
  | 'ai_assistant'
  | 'building_fund'
  | 'meeting_minutes'

/**
 * پلنی که هر قابلیت را باز می‌کند — برای متنِ پیشنهادِ ارتقا (ماتریسِ مرحلهٔ ۱۶). سطحِ یک قابلیت در هر نوعی که عرضه
 * می‌شود یکی است؛ «فقط تجاری» بودن را سرور با `entitlements` ِ `/me` می‌گوید. قابلیت‌های پایه این‌جا نیستند چون هر
 * پلنی دارد‌شان. `building_fund` و `meeting_minutes` بازنشسته‌اند (ت-۱) و هیچ پلنی بازشان نمی‌کند.
 */
export const ENTITLEMENT_TIER: Record<EntitlementKey, string> = {
  online_bill_payment: 'حرفه‌ای',
  reports: 'حرفه‌ای',
  expenses: 'حرفه‌ای',
  incomes: 'حرفه‌ای',
  incidents: 'حرفه‌ای',
  complaints: 'حرفه‌ای',
  contracts: 'پیشرفته',
  ad_spaces: 'پیشرفته',
  amenities: 'پیشرفته',
  calendar_reminders: 'پیشرفته',
  automatic_alerts: 'پیشرفته',
  ai_assistant: 'پیشرفته',
  building_fund: '—',
  meeting_minutes: '—',
}

/**
 * ⚠️ پاسخِ `/me` ِ بی `entitlements` (نسخه‌ی کش‌شده‌ی پیش از ۱۴/۱) یعنی «نمی‌دانم»، نه «ندارد» — همان پیش‌فرضِ
 * `useFeatures`: رابط تکه‌تکه ناپدید نمی‌شود و اگر پلن واقعاً نداشته باشد سرور ۴۰۲ با پیامِ روشن می‌دهد.
 */
export function useEntitlement(key: EntitlementKey): boolean {
  const entitlements = useAuthStore((state) => state.user?.entitlements)
  return entitlements === undefined || entitlements.includes(key)
}

interface UpgradeNoticeProps {
  feature: EntitlementKey
  /** نامِ قابلیت در متن، مثلاً «تقویم و یادآورها» */
  label: string
  /** فقط مدیر پلن را عوض می‌کند؛ ساکن پیوندِ خرید نمی‌بیند */
  canUpgrade?: boolean
}

/**
 * «این قابلیتِ پلنِ X است» (مرحلهٔ ۱۴/۱) — به‌جای فرمی که سرور با ۴۰۲ ردش می‌کند. داده‌ی قبلی پاک نشده و همان‌جاست؛
 * فقط ساختن و تغییر بسته است.
 */
export function UpgradeNotice({ feature, label, canUpgrade = false }: UpgradeNoticeProps) {
  return (
    <div
      role="note"
      data-upgrade={feature}
      className="flex flex-wrap items-center gap-2 rounded-xl border px-4 py-3 text-[13px] leading-6"
      style={{
        borderColor: 'color-mix(in srgb, var(--color-brand-500) 30%, transparent)',
        backgroundColor: 'color-mix(in srgb, var(--color-brand-500) 8%, transparent)',
        color: 'var(--text-primary)',
      }}
    >
      <Sparkles size={16} className="shrink-0" style={{ color: 'var(--color-brand-600)' }} />
      <span>
        «{label}» از امکانات پلن {ENTITLEMENT_TIER[feature]} است و پلن فعلی این مجتمع آن را ندارد.
      </span>
      {canUpgrade && (
        <Link
          to="/account"
          className="font-bold underline underline-offset-4"
          style={{ color: 'var(--color-brand-700)' }}
        >
          دیدن پلن‌ها
        </Link>
      )}
    </div>
  )
}

interface LockedSurfaceProps {
  icon: LucideIcon
  title: string
  children: ReactNode
  /** دکمه‌ی رفتن به جایی که دلیلِ بسته‌بودن همان‌جا رفع می‌شود */
  action?: { label: string; path: string } | null
  attributes: Record<`data-${string}`, string>
}

/**
 * نمای «بلورین» ِ هر بخشِ بسته («جزئیات ۱»، بندِ ۱۷) — یکی برای قفلِ داشبورد، پلن و دستیار. دلیل همیشه **بالا و وسط** است: کارت و
 * زمینه‌ی مات در یک خانه‌ی شبکه روی هم‌اند، پس در گوشی هم کارت پایین نمی‌افتد. زمینه فقط شکل است، نه داده‌ی واقعی.
 */
export function LockedSurface({
  icon: Icon,
  title,
  children,
  action,
  attributes,
}: LockedSurfaceProps) {
  return (
    <div className="locked-surface">
      <div aria-hidden className="locked-backdrop">
        <span className="locked-bar w-2/5" />
        <div className="grid gap-4 sm:grid-cols-3">
          {[0, 1, 2].map((i) => (
            <span key={i} className="locked-tile h-28">
              <i style={{ width: '55%' }} />
              <i style={{ width: '80%' }} />
            </span>
          ))}
        </div>
        <span className="locked-tile h-64 max-sm:h-40">
          <i style={{ width: '30%' }} />
          <i style={{ width: '92%' }} />
          <i style={{ width: '74%' }} />
          <i style={{ width: '86%' }} />
        </span>
      </div>
      <div role="alert" {...attributes} className="locked-card">
        <span className="locked-icon">
          <Icon size={24} />
        </span>
        <h1 className="text-lg font-extrabold" style={{ color: 'var(--text-primary)' }}>
          {title}
        </h1>
        {children}
        {action && (
          <Link
            to={action.path}
            className="mt-1 flex min-h-11 items-center gap-2 rounded-xl px-6 font-bold text-white max-sm:w-full max-sm:justify-center"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            {action.label}
            <ArrowLeft size={16} aria-hidden />
          </Link>
        )}
      </div>
    </div>
  )
}

/**
 * قفلِ داشبورد در رابط (مرحلهٔ ۱۶ · فاز ۱؛ `App\Services\Dashboard\DashboardLock`): فقط نخستینِ ترتیبِ «شخصی ← انقضا ←
 * اطلاعاتِ مجتمع/واحد ← ظرفیت». عنوان، پیام، نشانی‌های باز و دکمه همه از `/me.lock` است — این‌جا هیچ قاعده‌ای تکرار
 * نمی‌شود. مرزِ واقعی سرور است (`dashboard-lock`، ۴۲۳)؛ این‌جا صفحه‌ی بسته بلورین می‌ماند و درخواستی نمی‌فرستد.
 */
export function DashboardLockGate({ children }: { children: ReactNode }) {
  const { pathname } = useLocation()
  const lock = useAuthStore((state) => state.user?.lock)

  if (!lock || lock.openPaths.some((p) => pathname === p || pathname.startsWith(`${p}/`)))
    return <>{children}</>

  return (
    <LockedSurface
      icon={Lock}
      title={lock.title}
      action={lock.action}
      attributes={{ 'data-lock': lock.code }}
    >
      <LockReason lock={lock} />
    </LockedSurface>
  )
}

/** دلیلِ قفل با جزئیاتش: مورد‌های مانده، یا هر ناسازگاریِ ظرفیت با شماره‌ی واحد و نامِ کسانش */
export function LockReason({ lock }: { lock: DashboardLockState }) {
  const issues = (lock.details.issues ?? []) as { message: string; people: string[] }[]
  return (
    <>
      <p style={{ color: 'var(--text-secondary)' }}>{lock.message}</p>
      {issues.length > 0 && (
        <ul className="flex w-full flex-col gap-2 text-start">
          {issues.map((issue) => (
            <li
              key={issue.message}
              className="rounded-xl px-3.5 py-2.5 text-small leading-6"
              style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-primary)' }}
            >
              {toPersianDigits(issue.message)}
              {issue.people.length > 0 && (
                <span className="block font-bold">{issue.people.join('، ')}</span>
              )}
            </li>
          ))}
        </ul>
      )}
    </>
  )
}

/** آیا بیننده کسی است که پلن می‌خرد (منویش «تنظیمات اشتراک» را باز دارد)؟ */
export function useCanBuyPlan(): boolean {
  const menu = useAuthStore((state) => state.user?.menu)
  return Boolean(
    menu?.sections.some((section) =>
      section.items.some((item) => item.key === 'subscription' && item.state === 'open'),
    ),
  )
}

export const BUY_PLAN = { label: 'خرید پلن جدید', path: '/account?view=upgrade' }

/**
 * صفحه‌ی بلورینِ «این بخش در پلنِ مجتمعِ شما نیست» (مرحلهٔ ۱۶ · فاز ۳؛ سندِ مدیر، تنظیماتِ اشتراک): آیتمی از منوی سرور
 * که پلنِ امروزِ مجتمع ندارد (`locked`). داده پاک نشده و همان‌جاست؛ فقط استفاده بسته است. دکمه‌ی «خریدِ پلنِ جدید» به
 * بخشِ چهارمِ تنظیماتِ اشتراک می‌رود — فقط برای مدیر؛ ساکن فقط پیام را می‌بیند. مرزِ واقعی باز هم سرور است (`entitled:`،
 * ۴۰۲) و صفحه‌ی بسته درخواستی نمی‌فرستد.
 */
export function PlanLockGate({ children }: { children: ReactNode }) {
  const { pathname } = useLocation()
  const menu = useAuthStore((state) => state.user?.menu)
  const canBuy = useCanBuyPlan()
  const items = menu?.sections.flatMap((section) => section.items) ?? []
  const match = items
    .filter((item) => item.path && (pathname === item.path || pathname.startsWith(`${item.path}/`)))
    .sort((a, b) => (b.path?.length ?? 0) - (a.path?.length ?? 0))[0]

  if (!match || match.state !== 'locked') return <>{children}</>

  return (
    <LockedSurface
      icon={Sparkles}
      title={match.label}
      action={canBuy ? BUY_PLAN : null}
      attributes={{ 'data-plan-lock': match.key }}
    >
      <p style={{ color: 'var(--text-secondary)' }}>
        این بخش از امکانات پلن {match.requiredTier} است.{' '}
        {canBuy
          ? 'با ارتقای پلن مجتمع، همین حالا فعال می‌شود.'
          : 'برای فعال شدن آن با مدیر مجتمع صحبت کنید.'}
      </p>
    </LockedSurface>
  )
}
