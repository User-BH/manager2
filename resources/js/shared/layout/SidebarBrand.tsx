import { AnimatePresence, motion } from 'framer-motion'
import { PanelRightClose, PanelRightOpen } from 'lucide-react'
import { LogoMark } from '@/shared/common/LogoMark'
import { BRAND_NAME } from '@/shared/config/brand'
import { useAuth } from '@/shared/stores/authStore'
import { Tooltip } from '@/shared/ui/Tooltip'
import { cn } from '@/shared/lib/cn'

/**
 * سربرگِ نوارِ کناری. دکمه‌ی جمع‌کردن **درونِ** همین نوار است («جزئیات ۱»، بندِ ۱۸): پیش از این نیمی از آن بیرون می‌زد و زیرِ نوارِ
 * بالا و کادرِ جست‌وجو می‌رفت. در حالتِ جمع‌شده زیرِ نشان می‌نشیند.
 */
export function SidebarBrand({
  collapsed,
  onToggle,
}: {
  collapsed: boolean
  /** فقط نوارِ ثابتِ دسکتاپ؛ کشوی گوشی دکمه‌ی بستنِ خودش را دارد */
  onToggle?: () => void
}) {
  const { user } = useAuth()

  return (
    <div
      className={cn(
        'flex min-h-16 shrink-0 items-center gap-2.5 border-b px-4',
        collapsed && 'flex-col justify-center px-0 py-3',
      )}
      style={{ borderColor: 'var(--border-subtle)' }}
    >
      <LogoMark size={34} className="shrink-0" />

      <AnimatePresence>
        {!collapsed && (
          <motion.div
            initial={{ opacity: 0, width: 0 }}
            animate={{ opacity: 1, width: 'auto' }}
            exit={{ opacity: 0, width: 0 }}
            transition={{ duration: 0.18 }}
            className="min-w-0 overflow-hidden whitespace-nowrap"
          >
            <p className="text-sm font-bold" style={{ color: 'var(--text-primary)' }}>
              {BRAND_NAME}
            </p>
            <p className="truncate text-xs" style={{ color: 'var(--text-tertiary)' }}>
              {user?.complex?.name ??
                (user?.accountState === 'initial'
                  ? 'حساب ثبت‌شده · بدون مجتمع'
                  : 'پنل مدیریتی ساکنین')}
            </p>
          </motion.div>
        )}
      </AnimatePresence>

      {onToggle && (
        <div className={collapsed ? undefined : 'ms-auto'}>
          <Tooltip label={collapsed ? 'باز کردن منو' : 'جمع کردن منو'}>
            <button
              type="button"
              onClick={onToggle}
              aria-label={collapsed ? 'باز کردن منو' : 'جمع کردن منو'}
              aria-expanded={!collapsed}
              className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl transition-colors hover:bg-(--surface-sunken)"
              style={{ color: 'var(--text-secondary)' }}
            >
              {collapsed ? <PanelRightOpen size={19} /> : <PanelRightClose size={19} />}
            </button>
          </Tooltip>
        </div>
      )}
    </div>
  )
}
