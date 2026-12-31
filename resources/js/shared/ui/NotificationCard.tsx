import type { ReactNode } from 'react'
import { Bell, ChevronLeft, Megaphone, Trash2, type LucideIcon } from 'lucide-react'
import type { NotificationItem } from '@/shared/types'

/**
 * کارتِ یک اعلان؛ کلِ کارت کلیک‌پذیر است و به مقصدِ همان اعلان می‌رود. «اعلان‌ها» ِ داشبوردها و سوپر ادمین هر دو از همین‌اند
 * («جزئیات ۴»، بندِ ۱۴؛ «جزئیات ۷»، بندِ ۴).
 */
export function NotificationCard({
  item,
  badge,
  onOpen,
  onRemove,
}: {
  item: Pick<NotificationItem, 'kind' | 'title' | 'excerpt' | 'isRead' | 'publishedAt' | 'link'>
  /** نشانِ کنارِ عنوان */
  badge?: ReactNode
  onOpen: () => void
  onRemove: () => void
}) {
  const Icon = item.kind === 'personal' || item.kind === 'event' ? Bell : Megaphone
  const leads = Boolean(item.link)
  // اعلانی که نه مقصد دارد و نه نخوانده است دکمه نیست: کلیکش کاری نمی‌کرد
  const active = leads || !item.isRead
  const text = (
    <>
      <span className="flex flex-wrap items-center gap-2">
        <strong
          className="text-body"
          style={{ color: 'var(--text-primary)', fontWeight: item.isRead ? 600 : 800 }}
        >
          {item.title}
        </strong>
        {badge}
        {/* گیرنده بداند اطلاعیه دارد («جزئیات ۴»، بندِ ۱۲) */}
        {item.kind === 'announcement' && (
          <span
            className="rounded-full px-2 py-0.5 text-tiny font-semibold"
            style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
          >
            اطلاعیه
          </span>
        )}
        {/* نخوانده با نوشته مشخص می‌شود، نه فقط با رنگ یا ضخامتِ قلم */}
        {!item.isRead && (
          <span
            className="rounded-full px-2 py-0.5 text-tiny font-bold"
            style={{ backgroundColor: 'var(--tone-info-bg)', color: 'var(--tone-info-fg)' }}
          >
            جدید
          </span>
        )}
      </span>
      {item.excerpt && (
        <span
          className="mt-1 block text-small leading-6"
          style={{ color: 'var(--text-secondary)' }}
        >
          {item.excerpt}
        </span>
      )}
      {item.publishedAt && (
        <span className="mt-1 block text-tiny" style={{ color: 'var(--text-tertiary)' }}>
          {item.publishedAt}
        </span>
      )}
    </>
  )

  return (
    <li
      className={`relative flex items-start gap-3 rounded-2xl border p-4 ${active ? 'transition-colors hover:border-[var(--color-brand-500)]' : ''}`}
      style={{
        borderColor: item.isRead ? 'var(--border-subtle)' : 'var(--color-brand-300)',
        backgroundColor: 'var(--surface-base)',
      }}
    >
      <span
        className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl"
        style={{
          backgroundColor: 'color-mix(in srgb, var(--color-brand-500) 13%, transparent)',
          color: 'var(--color-brand-600)',
        }}
      >
        <Icon size={18} />
      </span>
      {active ? (
        // `after:inset-0` کلِ کارت را کلیک‌پذیر می‌کند، تا لبه‌ها («جزئیات ۴»، بندِ ۱۴)
        <button
          type="button"
          onClick={onOpen}
          className="min-w-0 flex-1 text-right outline-none after:absolute after:inset-0 after:cursor-pointer after:rounded-2xl after:content-[''] focus-visible:after:outline-2 focus-visible:after:outline-[var(--color-brand-500)]"
        >
          {text}
        </button>
      ) : (
        <span className="min-w-0 flex-1">{text}</span>
      )}
      <span className="relative z-10 flex shrink-0 flex-col items-end gap-2">
        <button
          type="button"
          aria-label={`حذف اعلان ${item.title}`}
          onClick={onRemove}
          title="حذف از فهرست"
          className="flex h-10 w-10 items-center justify-center rounded-xl border text-[var(--color-danger)] transition-colors hover:bg-[var(--color-danger)] hover:text-white"
          style={{
            borderColor: 'color-mix(in srgb, var(--color-danger) 30%, transparent)',
          }}
        >
          <Trash2 size={17} />
        </button>
        {leads && (
          <ChevronLeft
            aria-hidden
            size={16}
            className="pointer-events-none"
            style={{ color: 'var(--text-tertiary)' }}
          />
        )}
      </span>
    </li>
  )
}

/** دکمه‌ی گوشه‌ی بالای «اعلان‌ها» */
export function ToolButton({
  label,
  icon: Icon,
  danger = false,
  disabled,
  onClick,
}: {
  label: string
  icon: LucideIcon
  danger?: boolean
  disabled: boolean
  onClick: () => void
}) {
  return (
    <button
      type="button"
      disabled={disabled}
      onClick={onClick}
      className="flex min-h-10 items-center gap-1.5 rounded-xl border px-4 py-2 text-small font-bold transition-opacity enabled:hover:opacity-80 disabled:opacity-45"
      style={{
        borderColor: 'transparent',
        backgroundColor: `color-mix(in srgb, var(${danger ? '--color-danger' : '--color-brand-500'}) 12%, transparent)`,
        color: danger ? 'var(--color-danger)' : 'var(--color-brand-600)',
      }}
    >
      <Icon size={16} />
      {label}
    </button>
  )
}
