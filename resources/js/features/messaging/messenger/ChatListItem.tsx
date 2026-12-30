import { Pin, PinOff, Trash2 } from 'lucide-react'
import { cn } from '@/shared/lib/cn'
import { formatNumber } from '@/shared/lib/format'
import { ChatAvatar } from './chatIcons'
import { dayLabel, splitSentAt } from './messageLayout'
import { OnlineDot } from './presence'
import type { ConversationSummary } from './types'

/** امروز ساعت، دیروز «دیروز»، قدیمی‌تر تاریخ — مثلِ پیام‌رسان‌های آشنا */
function lastTime(sentAt: string): string {
  const { day, time } = splitSentAt(sentAt)
  const label = dayLabel(day)
  return label === 'امروز' ? time : label
}

/**
 * یک گفت‌وگو در فهرست: کارتِ جدا با قاب، نشانِ خودش، نام، آخرین پیام، زمان و شمارِ نخوانده («جزئیات ۶»، بندِ ۲). مدیر هر
 * گفت‌وگو را بالا نگه می‌دارد و گروهِ ساخته‌ی خودش را حذف می‌کند.
 */
export function ChatListItem({
  conversation,
  active,
  isAdmin,
  clockOffsetMs,
  onOpen,
  onTop,
  onRemove,
}: {
  conversation: ConversationSummary
  active: boolean
  isAdmin: boolean
  clockOffsetMs: number
  onOpen: () => void
  onTop: () => void
  onRemove: () => void
}) {
  const { lastMessage: last, isTop = false } = conversation

  return (
    <li className={cn('chat-card', active && 'chat-card-active')}>
      <button
        type="button"
        onClick={onOpen}
        aria-current={active ? 'true' : undefined}
        className="flex min-w-0 flex-1 items-center gap-3 px-3 py-2.5 text-right"
      >
        <span className="relative shrink-0">
          <ChatAvatar conversation={conversation} isAdmin={isAdmin} size={44} />
          <OnlineDot
            until={conversation.peerOnlineUntil}
            offsetMs={clockOffsetMs}
            className="chat-card-online"
          />
        </span>
        <span className="min-w-0 flex-1">
          <span className="flex items-center justify-between gap-2">
            <span
              className="truncate text-small font-bold"
              style={{ color: 'var(--text-primary)' }}
            >
              {conversation.title}
            </span>
            {last?.sentAt && (
              <span
                className="shrink-0 text-tiny tabular-nums"
                style={{ color: 'var(--text-tertiary)' }}
              >
                {lastTime(last.sentAt)}
              </span>
            )}
          </span>
          <span className="mt-0.5 flex items-center justify-between gap-2">
            <span className="block truncate text-tiny" style={{ color: 'var(--text-secondary)' }}>
              {last
                ? `${last.isMine ? 'شما' : last.authorName}: ${last.preview ?? 'پیام پنهان‌شده'}`
                : 'هنوز پیامی نیست'}
            </span>
            {conversation.unreadCount > 0 && (
              <span
                className="shrink-0 rounded-full px-2 text-tiny font-bold tabular-nums text-white"
                style={{ backgroundColor: 'var(--color-brand-500)' }}
                aria-label={`${conversation.unreadCount} پیام نخوانده`}
              >
                {formatNumber(conversation.unreadCount)}
              </span>
            )}
          </span>
        </span>
      </button>

      {(conversation.canTop || conversation.canRemove) && (
        <span className="chat-card-tools">
          {conversation.canTop && (
            <button
              type="button"
              onClick={onTop}
              aria-pressed={isTop}
              aria-label={`${isTop ? 'برداشتن سنجاق' : 'سنجاق در بالا'}: ${conversation.title}`}
              title={isTop ? 'برداشتن از بالای فهرست' : 'سنجاق در بالای فهرست'}
              className={cn('chat-card-tool', isTop && 'chat-card-tool-on')}
            >
              {isTop ? <PinOff size={15} /> : <Pin size={15} />}
            </button>
          )}
          {conversation.canRemove && (
            <button
              type="button"
              onClick={onRemove}
              aria-label={`حذف گروه ${conversation.title}`}
              title="حذف گروه"
              className="chat-card-tool chat-card-tool-danger"
            >
              <Trash2 size={15} />
            </button>
          )}
        </span>
      )}
    </li>
  )
}
