import type { ReactNode } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { ClipboardList, Sparkles } from 'lucide-react'
import { useAuthStore } from '@/shared/stores/authStore'

/*
 * نگهبان‌های رابطِ داشبورد (مرحلهٔ ۱۴/۱): قابلیتِ پلن (`useEntitlement`، `UpgradeNotice`) و قفلِ واحدِ ناقص
 * (`UnitCompletionGate`). در یک ماژول کنارِ پوسته‌ی داشبورد، تا در چانکِ همان پوسته بنشینند — نه دو فایلِ ریزِ جدا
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
 * قفلِ واحدِ ناقص در رابط (مرحلهٔ ۱۴/۱؛ تصمیمِ د-۵؛ سندِ واحد ۱۵): «ابتدا اطلاعاتِ واحد را تکمیل کنید» و پیوند به همان
 * فرم. مرزِ واقعی سرور است (`EnsureUnitComplete`، ۴۲۳)؛ این‌جا فقط نمی‌گذارد کاربر به صفحه‌ای برود که هر درخواستش رد
 * می‌شود. استثناها همان ۱۵.۱: نمای کلی، خودِ فرم، پروفایل و امنیت، اعلان‌ها و پشتیبانی.
 */
const OPEN = [
  /^\/dashboard$/,
  /^\/units\/\d+\/information$/,
  /^\/profile/,
  /^\/notifications/,
  /^\/support/,
  // تیکتِ پشتیبانی (۱۴/۴؛ سندِ واحد ۲۶۳: «ارسالِ تیکت در صورتِ مشکل در تکمیلِ اطلاعات»)
  /^\/tickets/,
]

export function UnitCompletionGate({ children }: { children: ReactNode }) {
  const { pathname } = useLocation()
  const completion = useAuthStore((state) => state.user?.completion)

  if (!completion?.unitId || OPEN.some((pattern) => pattern.test(pathname))) return <>{children}</>

  return (
    <div
      role="alert"
      className="mx-auto mt-6 flex max-w-xl flex-col items-start gap-3 rounded-2xl border p-6 text-[13.5px] leading-7"
      style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
    >
      <h1
        className="flex items-center gap-2 text-lg font-extrabold"
        style={{ color: 'var(--text-primary)' }}
      >
        <ClipboardList size={19} />
        ابتدا اطلاعات واحد را تکمیل کنید
      </h1>
      <p style={{ color: 'var(--text-secondary)' }}>
        تا تکمیلِ اطلاعاتِ لازمِ واحد، فقط نمای کلی، پروفایل، اعلان‌ها و پشتیبانی در دسترس است.
        {completion.missing.length > 0 && <> مانده: {completion.missing.join('، ')}.</>}
      </p>
      <Link
        to={`/units/${completion.unitId}/information`}
        className="rounded-xl px-4 py-2.5 font-bold text-white"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        تکمیلِ اطلاعاتِ واحد
      </Link>
    </div>
  )
}
