import { NavLink } from 'react-router-dom'
import { motion, AnimatePresence } from 'framer-motion'
import { Lock, type LucideIcon } from 'lucide-react'
import { cn } from '@/shared/lib/cn'
import type { MenuItemState } from '@/shared/types'

interface SidebarLinkProps {
  label: string
  path: string
  icon: LucideIcon
  collapsed: boolean
  onNavigate?: () => void
  /**
   * از منوی سرور (۱۶/۱): «به‌زودی» و «بسته‌ی قفلِ داشبورد» (`blocked`) پیوند نیستند؛ «بسته‌ی پلن» (`locked`) پیوند است
   * و می‌گوید کدام پلن بازش می‌کند (صفحه‌اش پیشنهادِ ارتقا را نشان می‌دهد).
   */
  state?: MenuItemState
  requiredTier?: string | null
}

export function SidebarLink({
  label,
  path,
  icon: Icon,
  collapsed,
  onNavigate,
  state = 'open',
  requiredTier,
}: SidebarLinkProps) {
  /*
   * ⚠️ آیتمِ «به‌زودی» و «بسته‌ی قفلِ داشبورد» عمداً `NavLink` نیستند: اولی صفحه ندارد و دومی را سرور با ۴۲۳ رد می‌کند.
   * ولی در منو می‌مانند، چون سند می‌گوید منو دقیقاً همین آیتم‌ها را دارد — پنهان‌کردنشان منو را از سند جدا می‌کرد.
   */
  if (state === 'soon' || state === 'blocked') {
    const note = state === 'soon' ? 'به‌زودی' : 'بسته'
    return (
      <span
        aria-disabled="true"
        data-state={state}
        title={collapsed ? `${label} (${note})` : undefined}
        className={cn(
          'flex cursor-not-allowed items-center gap-3 rounded-xl px-2.5 py-2.5 text-[13.5px] font-medium opacity-60',
          collapsed && 'justify-center',
        )}
        style={{ color: 'var(--text-tertiary)' }}
      >
        <span className="flex shrink-0 items-center justify-center">
          <Icon size={19} strokeWidth={1.9} />
        </span>
        {!collapsed && (
          <>
            <span className="overflow-hidden whitespace-nowrap">{label}</span>
            {state === 'soon' ? (
              <span
                className="ms-auto rounded-full px-2 py-0.5 text-[10.5px] font-semibold"
                style={{ backgroundColor: 'var(--surface-sunken)' }}
              >
                {note}
              </span>
            ) : (
              <Lock size={13} aria-label={note} className="ms-auto shrink-0" />
            )}
          </>
        )}
      </span>
    )
  }

  const locked = state === 'locked'
  const lockNote = locked && requiredTier ? `نیاز به پلنِ ${requiredTier}` : undefined

  return (
    <NavLink
      to={path}
      onClick={onNavigate}
      title={collapsed ? (lockNote ? `${label} — ${lockNote}` : label) : lockNote}
      data-locked={locked || undefined}
      className={({ isActive }) =>
        cn(
          'group relative flex items-center gap-3 rounded-xl px-2.5 py-2.5 text-[13.5px] font-medium transition-colors duration-150',
          collapsed && 'justify-center',
          !isActive && 'hover:bg-(--surface-sunken)',
        )
      }
      style={({ isActive }) => ({
        color: isActive ? 'var(--text-on-brand)' : 'var(--text-secondary)',
      })}
    >
      {({ isActive }) => (
        <>
          {isActive && (
            <motion.span
              layoutId="active-nav-pill"
              transition={{ type: 'spring', stiffness: 400, damping: 32 }}
              className="absolute inset-0 rounded-xl"
              style={{ backgroundColor: 'var(--color-brand-500)' }}
            />
          )}

          <span className="relative z-10 flex shrink-0 items-center justify-center transition-transform duration-200 group-hover:scale-110">
            <Icon size={19} strokeWidth={1.9} />
          </span>

          <AnimatePresence>
            {!collapsed && (
              <motion.span
                initial={{ opacity: 0, width: 0 }}
                animate={{ opacity: 1, width: 'auto' }}
                exit={{ opacity: 0, width: 0 }}
                transition={{ duration: 0.15 }}
                className="relative z-10 overflow-hidden whitespace-nowrap"
              >
                {label}
              </motion.span>
            )}
          </AnimatePresence>

          {locked && !collapsed && (
            <Lock
              size={13}
              aria-label={lockNote ?? 'بسته'}
              className="relative z-10 ms-auto shrink-0"
            />
          )}
        </>
      )}
    </NavLink>
  )
}
