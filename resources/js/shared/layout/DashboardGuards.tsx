import type { ReactNode } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { Lock, Sparkles } from 'lucide-react'
import { useAuthStore } from '@/shared/stores/authStore'
import { toPersianDigits } from '@/shared/lib/format'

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
        «{label}» از امکاناتِ پلنِ {ENTITLEMENT_TIER[feature]} است و پلنِ فعلیِ این مجتمع آن را
        ندارد.
      </span>
      {canUpgrade && (
        <Link
          to="/account"
          className="font-bold underline underline-offset-4"
          style={{ color: 'var(--color-brand-700)' }}
        >
          دیدنِ پلن‌ها
        </Link>
      )}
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

  const issues = (lock.details.issues ?? []) as { message: string; people: string[] }[]

  return (
    <div className="relative min-h-80">
      <div aria-hidden className="grid gap-4 opacity-60 blur-sm sm:grid-cols-3">
        {[0, 1, 2, 3, 4, 5].map((i) => (
          <div
            key={i}
            className="h-28 rounded-2xl"
            style={{ backgroundColor: 'var(--surface-sunken)' }}
          />
        ))}
      </div>
      <div
        role="alert"
        data-lock={lock.code}
        className="relative mx-auto -mt-52 flex max-w-xl flex-col items-start gap-3 rounded-2xl border p-6 text-[13.5px] leading-7 shadow-lg"
        style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
      >
        <h1
          className="flex items-center gap-2 text-lg font-extrabold"
          style={{ color: 'var(--text-primary)' }}
        >
          <Lock size={19} />
          {lock.title}
        </h1>
        <p style={{ color: 'var(--text-secondary)' }}>{lock.message}</p>
        {/* ظرفیت (۱۶/۶): هر ناسازگاری با شماره‌ی واحد و نامِ کسانش، تا مدیر بی حدس اصلاح کند */}
        {issues.length > 0 && (
          <ul className="flex w-full flex-col gap-2">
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
        {lock.action && (
          <Link
            to={lock.action.path}
            className="rounded-xl px-4 py-2.5 font-bold text-white"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            {lock.action.label}
          </Link>
        )}
      </div>
    </div>
  )
}

/**
 * صفحه‌ی بلورینِ «این آیتم برای مجتمعِ شما فعال نیست» (مرحلهٔ ۱۶ · فاز ۳؛ سندِ مدیر، تنظیماتِ اشتراک): آیتمی از منوی سرور
 * که پلنِ امروزِ مجتمع ندارد (`locked`). داده پاک نشده و همان‌جاست؛ فقط استفاده بسته است. دکمه‌ی «خریدِ پلنِ جدید» به
 * بخشِ چهارمِ تنظیماتِ اشتراک می‌رود — فقط برای کسی که منویش «تنظیماتِ اشتراک» را باز دارد (مدیر)؛ ساکن فقط پیام را
 * می‌بیند. مرزِ واقعی باز هم سرور است (`entitled:`، ۴۰۲) و صفحه‌ی بسته درخواستی نمی‌فرستد.
 */
export function PlanLockGate({ children }: { children: ReactNode }) {
  const { pathname } = useLocation()
  const menu = useAuthStore((state) => state.user?.menu)
  const items = menu?.sections.flatMap((section) => section.items) ?? []
  const match = items
    .filter((item) => item.path && (pathname === item.path || pathname.startsWith(`${item.path}/`)))
    .sort((a, b) => (b.path?.length ?? 0) - (a.path?.length ?? 0))[0]

  if (!match || match.state !== 'locked') return <>{children}</>

  const canBuy = items.some((item) => item.key === 'subscription' && item.state === 'open')

  return (
    <div className="relative min-h-80">
      <div aria-hidden className="grid gap-4 opacity-60 blur-sm sm:grid-cols-3">
        {[0, 1, 2, 3, 4, 5].map((i) => (
          <div
            key={i}
            className="h-28 rounded-2xl"
            style={{ backgroundColor: 'var(--surface-sunken)' }}
          />
        ))}
      </div>
      <div
        role="alert"
        data-plan-lock={match.key}
        className="absolute inset-x-0 top-6 mx-auto flex max-w-xl flex-col items-start gap-3 rounded-2xl border p-6 text-body leading-7 shadow-lg"
        style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
      >
        <h1
          className="flex items-center gap-2 text-lg font-extrabold"
          style={{ color: 'var(--text-primary)' }}
        >
          <Sparkles size={19} style={{ color: 'var(--color-brand-600)' }} />
          {match.label}
        </h1>
        <p style={{ color: 'var(--text-secondary)' }}>
          این آیتم برای مجتمعِ شما فعال نیست و برای استفاده نیاز به پلنِ {match.requiredTier} دارد.
        </p>
        {canBuy && (
          <Link
            to="/account?view=upgrade"
            className="rounded-xl px-4 py-2.5 font-bold text-white"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            خریدِ پلنِ جدید
          </Link>
        )}
      </div>
    </div>
  )
}
