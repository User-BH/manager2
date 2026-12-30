import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Modal } from '@/shared/ui/Modal'
import { ErrorState, InlineSpinner } from '@/shared/ui/PageState'
import { useDebounce } from '@/shared/hooks'
import { api } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ChatAvatar } from './chatIcons'
import type { ConversationsResponse } from './types'

/**
 * مقصدِ هدایتِ یک یا چند پیام (مرحلهٔ ۱۰ · فاز ۱۰؛ بندهای ۵۲ و ۵۳).
 *
 * فقط گفت‌وگوهایی که سرور می‌گوید این شخص در آن‌ها **می‌نویسد** (`canPost`). با انتخاب، همان لحظه گفت‌وگوی مقصد باز می‌شود و
 * خودش پیام را می‌فرستد («جزئیات ۵»، بندِ ۱۲)؛ سرور هر دو دسترسی را جدا می‌سنجد. فهرست صفحه‌ی اول است و مدیری با صدها
 * گفت‌وگو بقیه را با نام پیدا می‌کند — همان جست‌وجوی فهرستِ اصلی.
 */
export function ForwardDialog({
  fromConversationId,
  isAdmin,
  onPick,
  onClose,
}: {
  fromConversationId: number
  isAdmin: boolean
  onPick: (conversationId: number) => void
  onClose: () => void
}) {
  const [term, setTerm] = useState('')
  const typed = useDebounce(term.trim(), 350)
  const search = typed.length >= 2 ? typed : ''
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.messenger.conversations(search, 1),
    queryFn: ({ signal }) =>
      api<ConversationsResponse>(
        `/messenger/conversations?${search ? new URLSearchParams({ q: search }).toString() : ''}`,
        { signal },
      ),
  })

  const targets = (data?.data ?? []).filter((c) => c.canPost && c.id !== fromConversationId)

  return (
    <Modal open title="هدایت به…" onClose={onClose}>
      <div className="flex flex-col gap-3">
        {isAdmin && (
          <input
            type="search"
            value={term}
            onChange={(event) => setTerm(event.target.value)}
            aria-label="جست‌وجوی مقصد"
            placeholder="نام فرد، شماره‌ی واحد یا گروه…"
            className="field w-full rounded-xl px-3 py-2 text-small"
          />
        )}
        {isLoading && <InlineSpinner />}
        {error && <ErrorState error={error} onRetry={() => void refetch()} />}
        {data && (
          <ul aria-label="مقصد هدایت" className="flex flex-col gap-2">
            {targets.length === 0 && (
              <li className="p-3 text-center text-small" style={{ color: 'var(--text-tertiary)' }}>
                گفت‌وگویی برای هدایت نیست.
              </li>
            )}
            {targets.map((target) => (
              <li key={target.id}>
                <button
                  type="button"
                  onClick={() => onPick(target.id)}
                  className="chat-card flex w-full items-center gap-3 px-3 py-2 text-right text-small font-semibold"
                >
                  <ChatAvatar conversation={target} isAdmin={isAdmin} size={36} />
                  <span className="min-w-0 truncate">{target.title}</span>
                </button>
              </li>
            ))}
          </ul>
        )}
      </div>
    </Modal>
  )
}
