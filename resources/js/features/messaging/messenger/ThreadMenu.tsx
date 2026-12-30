import { useCallback, useRef, useState } from 'react'
import { Check, Trash2, X } from 'lucide-react'
import { useClickOutside } from '@/shared/hooks'
import { cn } from '@/shared/lib/cn'
import { formatNumber } from '@/shared/lib/format'
import { DotsIcon, ForwardIcon } from './chatIcons'

/**
 * سه‌نقطه‌ی بالای گفت‌وگو («جزئیات ۶»، بندِ ۲): «پاک کردن تاریخچه» و «انتخاب پیام‌ها». پاک کردن برای کسی که حقش را ندارد
 * دیده می‌شود ولی خاموش است و دلیلش را می‌گوید؛ در حالتِ انتخاب، همان گزینه راهِ خروج است.
 */
export function ThreadMenu({
  canClear,
  selecting,
  onClear,
  onSelect,
}: {
  canClear: boolean
  selecting: boolean
  onClear: () => void
  onSelect: () => void
}) {
  const [open, setOpen] = useState(false)
  const boxRef = useRef<HTMLDivElement>(null)
  useClickOutside(
    boxRef,
    useCallback(() => setOpen(false), []),
  )

  const run = (task: () => void) => () => {
    setOpen(false)
    task()
  }

  return (
    <div
      ref={boxRef}
      className="relative"
      onKeyDown={(event) => event.key === 'Escape' && setOpen(false)}
      role="presentation"
    >
      <button
        type="button"
        onClick={() => setOpen((current) => !current)}
        aria-label="گزینه‌های گفت‌وگو"
        aria-haspopup="menu"
        aria-expanded={open}
        className="flex h-10 w-10 items-center justify-center rounded-xl"
        style={{ color: 'var(--text-secondary)' }}
      >
        <DotsIcon size={20} />
      </button>
      {open && (
        <div role="menu" aria-label="گزینه‌های گفت‌وگو" className="thread-menu">
          <button
            type="button"
            role="menuitem"
            onClick={run(onSelect)}
            className="thread-menu-item"
          >
            {selecting ? <X size={16} /> : <Check size={16} />}
            {selecting ? 'خارج کردن از حالت انتخاب پیام‌ها' : 'انتخاب پیام‌ها'}
          </button>
          <button
            type="button"
            role="menuitem"
            aria-disabled={!canClear || undefined}
            title={
              canClear ? undefined : 'پاک کردن تاریخچه فقط با مدیر اصلی یا ناظر همین گروه است.'
            }
            onClick={() => canClear && run(onClear)()}
            className={cn('thread-menu-item', canClear ? 'thread-menu-danger' : 'thread-menu-off')}
          >
            <Trash2 size={16} /> پاک کردن تاریخچه
          </button>
        </div>
      )}
    </div>
  )
}

/** پایینِ گفت‌وگو در حالتِ انتخاب، جای کادرِ نوشتن */
export function SelectionBar({
  count,
  deleteBlocked,
  forwardBlocked,
  onDelete,
  onForward,
  onLeave,
}: {
  count: number
  /** چرا حذف ممکن نیست؛ null یعنی ممکن است */
  deleteBlocked: string | null
  forwardBlocked: string | null
  onDelete: () => void
  onForward: () => void
  onLeave: () => void
}) {
  const none = count === 0 ? 'اول چند پیام را انتخاب کنید.' : null

  return (
    <div role="toolbar" aria-label="کار روی پیام‌های انتخاب‌شده" className="select-bar">
      <Action label="هدایت" blocked={none ?? forwardBlocked} onClick={onForward}>
        <ForwardIcon size={18} />
      </Action>
      <Action label="حذف" danger blocked={deleteBlocked ?? none} onClick={onDelete}>
        <Trash2 size={18} />
      </Action>
      <span
        role="status"
        className="min-w-0 flex-1 truncate text-center text-small"
        style={{ color: 'var(--text-secondary)' }}
      >
        {count === 0 ? 'پیامی انتخاب نشده' : `${formatNumber(count)} پیام انتخاب شده`}
      </span>
      <button
        type="button"
        onClick={onLeave}
        aria-label="خروج از انتخاب پیام‌ها"
        title="خروج"
        className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full"
        style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-primary)' }}
      >
        <X size={20} />
      </button>
    </div>
  )
}

function Action({
  label,
  blocked,
  danger = false,
  onClick,
  children,
}: {
  label: string
  blocked: string | null
  danger?: boolean
  onClick: () => void
  children: React.ReactNode
}) {
  return (
    <button
      type="button"
      // `aria-disabled` نه `disabled`: نشانگر و صفحه‌خوان باید دلیلِ خاموش بودن را برسانند
      aria-disabled={blocked !== null || undefined}
      title={blocked ?? undefined}
      onClick={() => blocked === null && onClick()}
      className={cn('select-action', danger && 'select-action-danger')}
    >
      {children}
      {label}
    </button>
  )
}
