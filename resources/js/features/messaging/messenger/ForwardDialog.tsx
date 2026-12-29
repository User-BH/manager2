import { useQuery } from '@tanstack/react-query'
import { Modal } from '@/shared/ui/Modal'
import { ErrorState, InlineSpinner } from '@/shared/ui/PageState'
import { api } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'
import type { ConversationsResponse } from './types'

/**
 * مقصدِ هدایتِ یک پیام (مرحلهٔ ۱۰ · فاز ۱۰؛ بندهای ۵۲ و ۵۳).
 *
 * فقط گفت‌وگوهایی که سرور می‌گوید این شخص در آن‌ها **می‌نویسد** (`canPost`). با انتخاب، همان لحظه گفت‌وگوی مقصد باز می‌شود و
 * خودش پیام را می‌فرستد («جزئیات ۵»، بندِ ۱۲)؛ سرور هر دو دسترسی را جدا می‌سنجد.
 */
export function ForwardDialog({
  fromConversationId,
  onPick,
  onClose,
}: {
  fromConversationId: number
  onPick: (conversationId: number) => void
  onClose: () => void
}) {
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.messenger.conversations('', 1),
    queryFn: ({ signal }) => api<ConversationsResponse>('/messenger/conversations?', { signal }),
  })

  const targets = (data?.data ?? []).filter((c) => c.canPost && c.id !== fromConversationId)

  return (
    <Modal open title="هدایت به…" onClose={onClose}>
      {isLoading && <InlineSpinner />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data && (
        <ul aria-label="مقصد هدایت" className="flex flex-col gap-1">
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
                className="w-full rounded-xl px-3 py-2 text-right text-small hover:bg-[var(--surface-sunken)]"
                style={{ color: 'var(--text-primary)' }}
              >
                {target.title}
              </button>
            </li>
          ))}
        </ul>
      )}
    </Modal>
  )
}
