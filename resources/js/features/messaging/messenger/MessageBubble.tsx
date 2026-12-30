import { useRef } from 'react'
import {
  AlertCircle,
  Check,
  CheckCheck,
  Clock,
  Eye,
  EyeOff,
  FileText,
  Pin,
  RotateCcw,
  Trash2,
} from 'lucide-react'
import { PollCard } from '@/shared/ui/PollCard'
import { cn } from '@/shared/lib/cn'
import { MessageMenu, type MenuAnchor, type MessageMenuActions } from './MessageMenu'
import { VideoNote, VideoPlayer, VoicePlayer } from './mediaPlayers'
import { nameTone, splitSentAt } from './messageLayout'
import type { ChatMessage, DeliveryStatus } from './types'

const STATUS_LABEL: Record<DeliveryStatus, string> = {
  pending: 'در حال ارسال',
  failed: 'ارسال نشد',
  sent: 'ارسال شد',
  read: 'خوانده شد',
}

function StatusIcon({ status }: { status: DeliveryStatus }) {
  const Icon = { pending: Clock, failed: AlertCircle, sent: Check, read: CheckCheck }[status]

  return (
    <span className="flex items-center" title={STATUS_LABEL[status]}>
      <Icon size={14} aria-hidden="true" />
      <span className="sr-only">{STATUS_LABEL[status]}</span>
    </span>
  )
}

export interface BubbleHandlers extends MessageMenuActions {
  onRetry: () => void
  onDiscard: () => void
  onJump: (id: number) => void
  /** گفت‌وگوی خصوصی با نویسنده («جزئیات ۶»، بندِ ۲) */
  onOpenPrivate: () => void
  onPollChange: (poll: NonNullable<ChatMessage['poll']>) => void
}

/**
 * یک پیام (مرحلهٔ ۶ · فاز ۱۲ و ۱۴؛ ظاهر از مرحلهٔ ۱۲ · فاز ۷).
 *
 * ⚠️ متن همیشه به‌صورتِ **متن** رندر می‌شود (`{message.body}`)، هرگز HTML —
 * React آن را escape می‌کند. تکه‌متنِ پاسخ و نامِ پیوست هم همین‌طور.
 *
 * ─── ظاهر (۱۲/۷، نمونه‌ی تأییدشده) ───────────────────────────────────────────
 * پیام‌های پشتِ‌سرِهمِ یک نفر یک دسته‌اند (`messageLayout.ts`): نامِ فرستنده فقط روی اولی (`showSender`)، گوشه‌ی
 * دُم‌دار روی آخری (`tail`). زمان و وضعیتِ خواندن کنارِ متن؛ تاریخِ کامل برای صفحه‌خوان و راهنمای نشانگر.
 *
 * ─── منو («جزئیات ۶»، بندِ ۲) ────────────────────────────────────────────────
 * سه‌نقطه‌ای کنارِ پیام نیست: کلیکِ راست در رایانه و یک لمس در گوشی، روی خودِ پیام یا کنارش (`MessageRows`).
 * صفحه‌کلید و صفحه‌خوان دکمه‌ی نادیدنیِ «کارهای پیام» را دارند که با فوکوس، خودِ حباب قاب می‌گیرد.
 */
export function MessageBubble({
  message,
  isAdmin,
  isPinned,
  menu,
  onMenu,
  handlers,
  showSender = true,
  tail = true,
}: {
  message: ChatMessage
  isAdmin: boolean
  isPinned: boolean
  /** جای منو وقتی باز است؛ ردیف آن را از نشانگر، انگشت یا خودِ حباب می‌گیرد (`MessageRows`) */
  menu: MenuAnchor | null
  onMenu: (open: boolean) => void
  handlers: BubbleHandlers
  /** نام و برچسبِ فرستنده — نخستینِ دسته‌ی پیامِ دیگران */
  showSender?: boolean
  /** گوشه‌ی دُم‌دار — آخرینِ دسته */
  tail?: boolean
}) {
  const hasMenu = message.id > 0
  const triggerRef = useRef<HTMLButtonElement>(null)
  const { time } = splitSentAt(message.sentAt)
  const isManagement = message.unitLabel === 'مدیریت'

  return (
    <div className="msg-wrap relative">
      <div
        className={cn(
          'msg-bubble',
          message.isMine ? 'msg-mine' : 'msg-theirs',
          tail && 'msg-tail',
          message.isHidden && 'opacity-50',
          message.status === 'pending' && 'opacity-70',
        )}
      >
        {showSender && !message.isMine && (
          <div className="msg-sender text-tiny">
            {message.canOpenPrivate ? (
              <button
                type="button"
                onClick={handlers.onOpenPrivate}
                title={`گفت‌وگوی خصوصی با ${message.authorName}`}
                className={cn(
                  'msg-name-link font-bold',
                  `msg-name-${nameTone(message.authorName)}`,
                )}
              >
                {message.authorName}
              </button>
            ) : (
              <span className={cn('font-bold', `msg-name-${nameTone(message.authorName)}`)}>
                {message.authorName}
              </span>
            )}
            {message.unitLabel &&
              (isManagement ? (
                <span className="msg-badge rounded-full px-1.5 font-medium">
                  {message.unitLabel}
                </span>
              ) : (
                <span style={{ color: 'var(--text-tertiary)' }}>{message.unitLabel}</span>
              ))}
          </div>
        )}

        {message.replyTo && (
          <button
            type="button"
            onClick={() => message.replyTo && handlers.onJump(message.replyTo.id)}
            className="msg-quote mb-1 mt-0.5 block w-full rounded-lg px-2 py-0.5 text-right text-tiny leading-5"
          >
            <span className={cn('block font-bold', !message.isMine && 'msg-name-0')}>
              {message.replyTo.authorName}
            </span>
            <span className="block truncate opacity-80">
              {message.replyTo.excerpt ??
                (message.replyTo.isDeleted ? 'این پیام حذف شد' : 'پیام در دسترس نیست')}
            </span>
          </button>
        )}

        {message.forwardedFrom && !message.isDeleted && (
          <p className="mb-0.5 text-tiny italic opacity-80">
            هدایت‌شده از {message.forwardedFrom.authorName}
          </p>
        )}

        {message.isDeleted ? (
          <p className="inline-flex items-center gap-1.5 text-small italic opacity-80">
            <Trash2 size={12} />{' '}
            {message.removedByModeration
              ? 'این پیام به دست مدیریت گروه حذف شد.'
              : 'این پیام حذف شد.'}
          </p>
        ) : message.body === null ? (
          <p className="inline-flex items-center gap-1.5 text-small italic opacity-80">
            <EyeOff size={12} /> این پیام توسط مدیر پنهان شده است.
          </p>
        ) : (
          <>
            {message.attachment?.kind === 'video_message' ? (
              <VideoNote url={message.attachment.url} />
            ) : message.attachment?.kind === 'video' ? (
              <VideoPlayer url={message.attachment.url} name={message.attachment.name} />
            ) : message.attachment?.kind === 'audio' ? (
              <VoicePlayer url={message.attachment.url} name={message.attachment.name} />
            ) : message.attachment?.kind === 'image' ? (
              /* cls-safe: ابعاد از ظرفِ ثابت می‌آید */
              <a
                href={message.attachment.url}
                target="_blank"
                rel="noreferrer"
                className="msg-media block h-64 w-full max-w-xs"
              >
                <img
                  src={message.attachment.url}
                  alt={message.attachment.name}
                  loading="lazy"
                  decoding="async"
                  className="h-full w-full rounded-lg object-cover"
                />
              </a>
            ) : message.attachment ? (
              <a
                href={message.attachment.url}
                target="_blank"
                rel="noreferrer"
                className="msg-quote msg-media flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-small underline"
              >
                <FileText size={14} />
                {message.attachment.name}
              </a>
            ) : null}

            {message.poll && (
              <PollCard
                poll={message.poll}
                isMine={message.isMine}
                isAdmin={isAdmin}
                onVoted={handlers.onPollChange}
              />
            )}

            {message.body && <span className="whitespace-pre-line">{message.body}</span>}
          </>
        )}

        {/* زمان و وضعیت کنارِ متن (`.msg-meta` شناور در لبه‌ی پایانی) */}
        <span className="msg-meta">
          {isPinned && <Pin size={11} aria-label="سنجاق‌شده" />}
          {message.isEdited && <span>ویرایش‌شده</span>}
          {typeof message.readCount === 'number' && message.readCount > 0 && (
            <span className="flex items-center gap-0.5 tabular-nums" title="تعداد خواننده‌ها">
              <Eye size={11} />
              {message.readCount}
            </span>
          )}
          {message.sentAt && (
            <time className="tabular-nums" title={message.sentAt}>
              <span aria-hidden="true">{time || message.sentAt}</span>
              <span className="sr-only">{message.sentAt}</span>
            </time>
          )}
          {message.isMine && message.status && <StatusIcon status={message.status} />}
        </span>

        {message.status === 'failed' && (
          <span className="mt-1 flex items-center gap-3 text-tiny">
            <button
              type="button"
              onClick={handlers.onRetry}
              className="flex items-center gap-1 underline"
            >
              <RotateCcw size={11} /> دوباره
            </button>
            <button type="button" onClick={handlers.onDiscard} className="underline">
              حذف
            </button>
          </span>
        )}
        <span className="msg-clear" aria-hidden="true" />
      </div>

      {hasMenu && (
        <button
          ref={triggerRef}
          type="button"
          // ⚠️ بی‌این، «کلیک بیرونِ منو» پیش از کلیکِ همین دکمه منو را می‌بست و دکمه دوباره بازش می‌کرد
          onMouseDown={(event) => event.stopPropagation()}
          onClick={() => onMenu(!menu)}
          aria-label="کارهای پیام"
          aria-haspopup="menu"
          aria-expanded={menu !== null}
          className="msg-key sr-only"
        />
      )}

      {message.reactions && message.reactions.length > 0 && (
        <div className="msg-reacts relative flex flex-wrap gap-1 px-2" aria-label="واکنش‌ها">
          {message.reactions.map((reaction) => (
            <button
              key={reaction.emoji}
              type="button"
              onClick={() => handlers.onReact(reaction.emoji)}
              aria-pressed={reaction.mine}
              aria-label={`${reaction.emoji} ${reaction.count}`}
              className="msg-react flex items-center gap-1 rounded-full border px-2 text-tiny tabular-nums"
              style={{
                borderColor: reaction.mine ? 'var(--color-brand-300)' : 'var(--border-subtle)',
                backgroundColor: reaction.mine ? 'var(--tone-brand-bg)' : 'var(--surface-raised)',
                color: 'var(--text-secondary)',
                boxShadow: 'var(--msg-shadow)',
              }}
            >
              <span>{reaction.emoji}</span>
              {reaction.count}
            </button>
          ))}
        </div>
      )}

      {menu && (
        <MessageMenu
          message={message}
          isPinned={isPinned}
          anchor={menu}
          onClose={() => onMenu(false)}
          onEscape={() => {
            onMenu(false)
            triggerRef.current?.focus()
          }}
          actions={handlers}
        />
      )}
    </div>
  )
}
