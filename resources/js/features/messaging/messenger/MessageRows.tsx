import { useRef } from 'react'
import { Check } from 'lucide-react'
import { UserAvatar } from '@/shared/ui/UserAvatar'
import { cn } from '@/shared/lib/cn'
import { MessageBubble, type BubbleHandlers } from './MessageBubble'
import type { MenuAnchor } from './MessageMenu'
import { layoutRows } from './messageLayout'
import { selectable } from './threadState'
import type { ChatMessage } from './types'

export interface OpenMenu {
  id: number
  anchor: MenuAnchor
}

/** لمسِ این‌ها کارِ خودشان است (پیوند، پخش، رأی، واکنش)، نه باز کردنِ منوی پیام */
const OWN_ACTION = 'a, button, input, select, textarea, video, audio, [role="slider"]'

/**
 * ردیف‌های یک گفت‌وگو: جداکننده‌ی روز، نام و عکسِ فرستنده، حباب، و دو کارِ «جزئیات ۶» (بندِ ۲) که به **کلِ ردیف** مربوط‌اند،
 * نه فقط حباب:
 *
 * - منو با کلیکِ راست در رایانه و یک لمس در گوشی، روی پیام یا کنارش؛
 * - حالتِ انتخاب: دایره‌ای کنارِ هر پیام، و کلیک روی هر جای ردیف انتخابش می‌کند.
 */
export function MessageRows({
  messages,
  firstUnread,
  pinnedIds,
  isAdmin,
  showNames,
  menu,
  onMenu,
  selected,
  onSelect,
  handlersFor,
}: {
  messages: ChatMessage[]
  firstUnread: number | null
  pinnedIds: number[]
  isAdmin: boolean
  showNames: boolean
  menu: OpenMenu | null
  onMenu: (menu: OpenMenu | null) => void
  /** پیام‌های انتخاب‌شده؛ null یعنی حالتِ انتخاب نیست */
  selected: Set<number> | null
  onSelect: (id: number) => void
  handlersFor: (message: ChatMessage) => BubbleHandlers
}) {
  // لمسی که منوی باز را می‌بندد، همان لحظه منوی دیگری باز نمی‌کند
  const tapped = useRef(false)
  const rows = layoutRows(messages, firstUnread)

  function openMenu(message: ChatMessage, row: HTMLElement, point: { x: number; y: number }) {
    const frame = row.closest('.chat-list')?.getBoundingClientRect()
    const bubble = row.querySelector('.msg-wrap')?.getBoundingClientRect()
    // کلیدِ «منو» ِ صفحه‌کلید و دکمه‌ی نادیدنی مختصات ندارند
    const at = point.x || point.y ? point : { x: bubble?.right ?? 0, y: (bubble?.bottom ?? 0) + 4 }
    onMenu({ id: message.id, anchor: { ...at, frame: frame ?? { top: 0, bottom: 0 } } })
  }

  return (
    <ul className="flex flex-col" aria-label="پیام‌ها">
      {messages.map((message, index) => {
        const row = rows[index]
        const open = menu?.id === message.id ? menu.anchor : null
        const picking = selected !== null && selectable(message)
        const picked = selected?.has(message.id) ?? false
        const handlers = handlersFor(message)

        return (
          // کلیکِ ردیف میان‌برِ همان دکمه‌ی «کارهای پیام» ِ درونِ حباب است که صفحه‌کلید دارد
          // eslint-disable-next-line jsx-a11y/no-noninteractive-element-interactions, jsx-a11y/click-events-have-key-events
          <li
            key={message.clientId && message.id < 0 ? message.clientId : message.id}
            data-message-id={message.id > 0 ? message.id : undefined}
            className={cn(
              'chat-row flex flex-col',
              row.groupStart ? 'mt-2.5' : 'mt-0.5',
              open && 'chat-row-active',
              picked && 'chat-row-picked',
            )}
            onContextMenu={(event) => {
              if (selected !== null || message.id < 0) return
              event.preventDefault()
              openMenu(message, event.currentTarget, { x: event.clientX, y: event.clientY })
            }}
            onPointerDown={(event) => {
              tapped.current =
                event.pointerType === 'touch' && document.querySelector('.msg-menu') === null
            }}
            onClick={(event) => {
              if (!tapped.current || selected !== null || message.id < 0) return
              tapped.current = false
              if ((event.target as Element).closest(OWN_ACTION)) return
              openMenu(message, event.currentTarget, { x: event.clientX, y: event.clientY })
            }}
          >
            {row.day && (
              <span className="msg-pill mb-2 rounded-full px-3 py-0.5 text-tiny">{row.day}</span>
            )}
            {row.unreadStart && (
              <span className="msg-unread mb-2 py-0.5 text-center text-tiny font-semibold">
                پیام‌های خوانده‌نشده
              </span>
            )}
            <div className="relative flex items-center gap-2">
              {selected !== null && (
                <span
                  className={cn('pick-circle', picked && 'pick-circle-on', !picking && 'invisible')}
                  aria-hidden="true"
                >
                  {picked && <Check size={14} strokeWidth={3} />}
                </span>
              )}
              <div
                className={cn(
                  'flex min-w-0 flex-1 items-end gap-1.5',
                  message.isMine ? 'justify-start' : 'justify-end',
                )}
                // در حالتِ انتخاب درونِ حباب کاری ندارد: نه پیوند، نه رأی، نه پخش
                inert={selected !== null}
              >
                <MessageBubble
                  message={message}
                  isAdmin={isAdmin}
                  isPinned={pinnedIds.includes(message.id)}
                  menu={open}
                  onMenu={(next) => {
                    const element = document.querySelector<HTMLElement>(
                      `[data-message-id="${message.id}"]`,
                    )
                    if (next && element) openMenu(message, element, { x: 0, y: 0 })
                    else onMenu(null)
                  }}
                  handlers={handlers}
                  showSender={showNames && row.groupStart}
                  tail={row.groupEnd}
                />
                {/* آواتارِ دیگران کنارِ آخرینِ دسته؛ بقیه جای خالی تا لبه‌ها هم‌تراز بمانند */}
                {!message.isMine && (
                  <span className="w-8 shrink-0">
                    {row.groupEnd &&
                      (message.canOpenPrivate ? (
                        <button
                          type="button"
                          onClick={handlers.onOpenPrivate}
                          aria-label={`گفت‌وگوی خصوصی با ${message.authorName}`}
                          title={`گفت‌وگوی خصوصی با ${message.authorName}`}
                          className="msg-ava rounded-full"
                        >
                          <UserAvatar
                            name={message.authorName}
                            url={message.authorAvatarUrl}
                            size={32}
                          />
                        </button>
                      ) : (
                        <span aria-hidden="true">
                          <UserAvatar
                            name={message.authorName}
                            url={message.authorAvatarUrl}
                            size={32}
                          />
                        </span>
                      ))}
                  </span>
                )}
              </div>
              {picking && (
                <button
                  type="button"
                  role="checkbox"
                  aria-checked={picked}
                  aria-label={`انتخاب پیام ${message.authorName}: ${(message.body || message.attachment?.name || 'نظرسنجی').slice(0, 60)}`}
                  onClick={() => onSelect(message.id)}
                  className="absolute inset-0 cursor-pointer rounded-xl"
                />
              )}
            </div>
          </li>
        )
      })}
    </ul>
  )
}
