import { useAuthStore } from '@/shared/stores/authStore'

/**
 * کلیدهای canonical ِ قابلیتِ پلن (مرحلهٔ ۱۴/۱) — همان `App\Enums\Feature` ِ سرور.
 *
 * ⚠️ این فقط برای رابط است: سرور همین کلید را با `entitled:` و `Entitlements` جدا می‌سنجد و مسیرِ مستقیمِ API را با
 * ۴۰۲ رد می‌کند. رابط فقط نمی‌گذارد کاربر به درِ بسته بخورد و می‌گوید کدام پلن بازش می‌کند.
 */
export type EntitlementKey =
  | 'calendar_reminders'
  | 'manager_accounts'
  | 'incomes'
  | 'online_bill_payment'
  | 'building_fund'
  | 'pdf_reports'
  | 'ai_assistant'
  | 'excel_reports'
  | 'meeting_minutes'
  | 'contracts'

/** پلنی که هر قابلیت را باز می‌کند — برای متنِ پیشنهادِ ارتقا */
export const ENTITLEMENT_TIER: Record<EntitlementKey, string> = {
  calendar_reminders: 'حرفه‌ای',
  manager_accounts: 'حرفه‌ای',
  incomes: 'حرفه‌ای',
  online_bill_payment: 'حرفه‌ای',
  building_fund: 'حرفه‌ای',
  pdf_reports: 'حرفه‌ای',
  ai_assistant: 'پیشرفته',
  excel_reports: 'پیشرفته',
  meeting_minutes: 'پیشرفته',
  contracts: 'پیشرفته',
}

/**
 * ⚠️ پاسخِ `/me` ِ بی `entitlements` (نسخه‌ی کش‌شده‌ی پیش از ۱۴/۱) یعنی «نمی‌دانم»، نه «ندارد» — همان پیش‌فرضِ
 * `useFeatures`: رابط تکه‌تکه ناپدید نمی‌شود و اگر پلن واقعاً نداشته باشد سرور ۴۰۲ با پیامِ روشن می‌دهد.
 */
export function useEntitlement(key: EntitlementKey): boolean {
  const entitlements = useAuthStore((state) => state.user?.entitlements)
  return entitlements === undefined || entitlements.includes(key)
}
