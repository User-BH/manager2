import { useState } from 'react'
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query'
import { Trash2 } from 'lucide-react'
import { Modal } from '@/shared/ui/Modal'
import { ErrorState, InlineSpinner } from '@/shared/ui/PageState'
import { UserAvatar } from '@/shared/ui/UserAvatar'
import { CheckTile } from './CheckTile'
import { ChatAvatar } from './chatIcons'
import { removeGroup } from './removeGroup'
import { api } from '@/shared/lib/api'
import { alertError } from '@/shared/lib/alert'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { messageActions } from './messageActions'
import type { GroupInfo } from './types'
import { OnlineCount, OnlineDot, clockOffset } from './presence'

/** تازه‌شدنِ پنلِ بازِ اعضا برای حضور؛ در جدولِ بارِ `FINAL_PERFORMANCE_REPORT` (`DocumentedNumbersTest`) */
const INFO_REFRESH_MS = 30_000

/**
 * اطلاعاتِ گروه (مرحلهٔ ۱۰ · فاز ۹؛ بندهای ۳۵، ۳۶ و ۷۰ ِ فایلِ معماری).
 *
 * نام، تصویر، شمارِ اعضا، مالکان و مستأجران، و فهرستِ اعضا با تصویر، نام، نقش و واحد. همه را سرور از **عضویتِ
 * فعال** می‌شمارد؛ این‌جا چیزی شمرده نمی‌شود. فهرست ۵۰ تایی است و «اعضای بیشتر» صفحه‌ی بعد را هم می‌آورد.
 * مدیر همین‌جا «فقط مدیریت بنویسد» را می‌گذارد یا برمی‌دارد.
 */
export function GroupInfoPanel({
  conversationId,
  onClose,
  onRemoved,
}: {
  conversationId: number
  onClose: () => void
  /** گروه همین حالا حذف شد */
  onRemoved?: () => void
}) {
  const queryClient = useQueryClient()
  const [pages, setPages] = useState(1)

  const { data, error, isLoading, isFetching, refetch } = useQuery({
    queryKey: queryKeys.messenger.info(conversationId, pages),
    queryFn: async ({ signal }) => {
      const read: GroupInfo[] = []
      do {
        read.push(
          await api<GroupInfo>(
            `/messenger/conversations/${conversationId}/info?page=${read.length + 1}`,
            { signal },
          ),
        )
      } while (read[read.length - 1]?.hasMore && read.length < pages)

      const last = read[read.length - 1]
      return {
        ...last,
        members: read.flatMap((page) => page.members),
        clockOffsetMs: clockOffset(last?.serverTime),
      }
    },
    placeholderData: keepPreviousData,
    // حضورِ اعضا تا وقتی پنل باز و تب دیده می‌شود تازه می‌ماند («چند نکته»، بندِ ۳)
    refetchInterval: INFO_REFRESH_MS,
    refetchIntervalInBackground: false,
  })

  // ناظرِ گروه (۱۰/۱۰): فقط مدیر، فقط برای مالک و مستأجر
  async function setModerator(userId: number, moderator: boolean) {
    try {
      await messageActions.moderator(conversationId, userId, moderator)
      await queryClient.invalidateQueries({ queryKey: queryKeys.messenger.all() })
    } catch (failure) {
      alertError(failure, 'تغییر ثبت نشد.')
    }
  }

  async function setPosting(membersCanPost: boolean) {
    try {
      await api(`/messenger/conversations/${conversationId}/posting`, {
        method: 'POST',
        body: { members_can_post: membersCanPost },
      })
      await queryClient.invalidateQueries({ queryKey: queryKeys.messenger.all() })
    } catch (failure) {
      alertError(failure, 'تغییر ثبت نشد.')
    }
  }

  return (
    <Modal open title="اطلاعات گروه" onClose={onClose}>
      {isLoading && <InlineSpinner />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {data && (
        <div className="flex flex-col gap-4">
          {/* «جزئیات ۶»، بندِ ۲: پیش از دکمه‌ها گفته می‌شود «ناظر کن» چه اختیاری می‌دهد */}
          {data.conversation.canManage && (
            <p
              className="rounded-xl px-3 py-2.5 text-small leading-6"
              style={{ backgroundColor: 'var(--tone-info-bg)', color: 'var(--tone-info-fg)' }}
            >
              با «ناظر کن» آن فرد در همین گروه مثل شما می‌تواند پیام‌های خودش و دیگران را حذف کند،
              پیامی را برای بقیه پنهان یا آشکار کند، پیام‌ها را سنجاق کند یا بردارد و تاریخچه‌ی گروه
              را پاک کند. به بخش‌های دیگر مجتمع دسترسی نمی‌گیرد.
            </p>
          )}

          <div className="flex items-center gap-3">
            <ChatAvatar conversation={data.conversation} isAdmin size={48} />
            <div className="min-w-0">
              <p className="truncate text-body font-bold" style={{ color: 'var(--text-primary)' }}>
                {data.conversation.title}
              </p>
              <p
                className="flex items-center gap-2 text-small"
                style={{ color: 'var(--text-tertiary)' }}
              >
                {formatNumber(data.counts.members)} عضو
                <OnlineCount
                  count={data.counts.online}
                  serverTime={data.serverTime}
                  offsetMs={data.clockOffsetMs}
                />
              </p>
            </div>
          </div>

          <dl className="grid grid-cols-3 gap-2 text-center">
            {[
              ['اعضا', data.counts.members],
              ['مالکان', data.counts.owners],
              ['مستأجران', data.counts.tenants],
            ].map(([label, value]) => (
              <div
                key={label}
                className="rounded-xl py-2"
                style={{ backgroundColor: 'var(--surface-sunken)' }}
              >
                <dt className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                  {label}
                </dt>
                <dd className="text-body font-bold" style={{ color: 'var(--text-primary)' }}>
                  {formatNumber(Number(value))}
                </dd>
              </div>
            ))}
          </dl>

          {data.conversation.canManage && (
            <CheckTile
              label="فقط مدیریت در این گروه بنویسد"
              checked={!data.conversation.membersCanPost}
              onChange={(checked) => void setPosting(!checked)}
            />
          )}

          <ul aria-label="اعضای گروه" className="flex flex-col gap-2">
            {data.members.map((member) => (
              <li
                key={member.id}
                className="flex items-center gap-3 rounded-xl border px-2.5 py-2"
                style={{ borderColor: 'var(--border-subtle)' }}
              >
                <UserAvatar name={member.name} url={member.avatarUrl} size={36} />
                <span className="min-w-0 flex-1">
                  <span className="flex min-w-0 items-center gap-1.5">
                    <span
                      className="truncate text-small font-semibold"
                      style={{ color: 'var(--text-primary)' }}
                    >
                      {member.name}
                    </span>
                    <OnlineDot until={member.onlineUntil} offsetMs={data.clockOffsetMs} />
                  </span>
                  <span className="block text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                    {[member.roleLabel, member.unit].filter(Boolean).join(' · ')}
                    {member.isModerator && ' · ناظر گروه'}
                  </span>
                </span>
                {data.conversation.canManage && member.role !== 'complex_admin' && (
                  <button
                    type="button"
                    onClick={() => void setModerator(member.id, !member.isModerator)}
                    className="shrink-0 rounded-lg border px-2.5 py-1.5 text-tiny font-semibold"
                    style={
                      member.isModerator
                        ? { borderColor: 'var(--border-default)', color: 'var(--text-secondary)' }
                        : {
                            borderColor: 'var(--color-brand-500)',
                            color: 'var(--tone-brand-fg)',
                            backgroundColor: 'var(--tone-brand-bg)',
                          }
                    }
                  >
                    {member.isModerator ? 'برداشتن ناظر' : 'ناظر کن'}
                  </button>
                )}
              </li>
            ))}
          </ul>

          {data.hasMore && (
            <button
              type="button"
              disabled={isFetching}
              onClick={() => setPages((count) => count + 1)}
              className="rounded-xl py-2 text-small font-semibold disabled:opacity-60"
              style={{ color: 'var(--color-brand-600)', backgroundColor: 'var(--surface-sunken)' }}
            >
              {isFetching ? 'در حال بارگذاری…' : 'اعضای بیشتر'}
            </button>
          )}

          {/* گروهِ مجتمع حذف نمی‌شود؛ فقط گروهی که مدیر خودش ساخته */}
          {data.conversation.canManage && data.conversation.type === 'group' && (
            <button
              type="button"
              onClick={() =>
                void removeGroup(conversationId, data.conversation.title).then((gone) => {
                  if (!gone) return
                  onClose()
                  onRemoved?.()
                  void queryClient.invalidateQueries({ queryKey: queryKeys.messenger.all() })
                })
              }
              className="flex items-center justify-center gap-2 rounded-xl border py-2.5 text-small font-bold"
              style={{ borderColor: 'var(--color-danger)', color: 'var(--color-danger)' }}
            >
              <Trash2 size={16} /> حذف کامل گروه
            </button>
          )}
        </div>
      )}
    </Modal>
  )
}
