import { Link } from 'react-router-dom'
import { Sparkles } from 'lucide-react'
import { ENTITLEMENT_TIER, type EntitlementKey } from '@/shared/hooks/useEntitlement'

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
