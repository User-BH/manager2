import { useState } from 'react'
import { BarChart3, Check, Loader2, Lock, Trophy, Users, TriangleAlert } from 'lucide-react'
import { api } from '@/shared/lib/api'
import { alertError } from '@/shared/lib/alert'
import { cn } from '@/shared/lib/cn'

export interface MessagePollOption {
  id: number
  label: string
  /** تعدادِ رأی‌دهنده — با شمارشِ وزنی لزوماً برابرِ `weight` نیست. */
  votes: number
  /** وزنِ جمع‌شده: نفر، واحد، یا متر مربع بسته به `weightMode`. */
  weight: number
  /** سهم از **آرای داده‌شده**، نه از کلِ جامعه‌ی آماری. */
  share: number
}

export interface MessagePoll {
  /** بستن و اعلامِ نتیجه: مدیر، یا مدیرِ فرعیِ دارای مجوزِ نظرسنجی (۱۶/۷) */
  canClose?: boolean
  id: number
  question: string
  isClosed: boolean
  closesAt: string | null
  voterScope: 'residents' | 'owners' | 'tenants'
  voterScopeLabel: string
  weightMode: 'per_person' | 'per_unit' | 'by_area'
  weightModeLabel: string
  /** واحدِ نمایشیِ نتیجه: «رأی» یا «متر مربع». */
  weightUnit: string
  allowChange: boolean

  options: MessagePollOption[]
  totalVotes: number
  myOptionId: number | null
  /** ۱۰/۱۱: همه‌ی گزینه‌های بیننده (چندگزینه‌ای) و سقفِ انتخاب؛ ۱ یعنی تک‌گزینه‌ای */
  myOptionIds?: number[]
  maxSelections?: number
  /** چرا این کاربر نمی‌تواند رأی بدهد؛ `null` یعنی می‌تواند. */
  blockReason: string | null
  /** بندِ ۶۶: می‌بیند ولی حقِ رأی ندارد — جدا از «بسته است» */
  eligible?: boolean

  eligibleWeight: number
  castWeight: number
  turnoutPercent: number
  quorumPercent: number | null
  quorumMet: boolean
  /** نظرسنجیِ وزنی که متراژِ واحدها ثبت نشده — نتیجه‌اش بی‌معناست. */
  weightUnavailable: boolean

  /** برنده فقط پس از بسته‌شدن اعلام می‌شود. */
  leaderId: number | null
  isTie: boolean
}

/**
 * نظرسنجیِ درون‌چت (R23b) با نتیجه‌گیریِ حرفه‌ای (R24).
 *
 * نتیجه **همیشه** دیده می‌شود، نه فقط پس از رأی‌دادن. ولی «۳ رأی به بله» یک
 * عدد است نه یک تصمیم؛ پس درصدِ مشارکت و وضعیتِ حد نصاب کنارش می‌آیند و
 * برنده تا بسته‌نشدنِ نظرسنجی اعلام نمی‌شود — اعلامِ برنده وسطِ رأی‌گیری
 * خودش روی رأی‌های بعدی اثر می‌گذارد.
 */
export function PollCard({
  poll,
  onVoted,
  isMine,
  isAdmin = false,
}: {
  poll: MessagePoll
  onVoted: (poll: MessagePoll) => void
  isMine: boolean
  isAdmin?: boolean
}) {
  const [pendingId, setPendingId] = useState<number | null>(null)
  const [isClosing, setIsClosing] = useState(false)
  // چندگزینه‌ای (بندِ ۶۴): انتخاب‌ها پیش از «ثبتِ رأی» جمع می‌شوند؛ سقف را سرور هم می‌سنجد
  const maxSelections = poll.maxSelections ?? 1
  const multiple = maxSelections > 1
  const [picked, setPicked] = useState<number[]>(() => poll.myOptionIds ?? [])

  // پیامِ خود روی زمینه‌ی سبز است؛ همان نقش‌ها با سفیدِ نیم‌شفاف
  const muted = isMine ? 'rgba(255,255,255,0.8)' : 'var(--text-secondary)'
  const line = isMine ? 'rgba(255,255,255,0.28)' : 'var(--border-default)'
  const soft = isMine ? 'rgba(255,255,255,0.14)' : 'var(--surface-sunken)'
  const strong = isMine ? '#ffffff' : 'var(--color-brand-500)'
  const onStrong = isMine ? 'var(--color-brand-700)' : '#ffffff'
  const chip = 'flex items-center gap-1 rounded-full px-2 py-0.5 text-tiny'

  const canVote = poll.blockReason === null

  async function vote(optionId: number) {
    if (!canVote || pendingId !== null) return

    setPendingId(optionId)

    /*
     * به‌روزرسانیِ خوش‌بینانه، با در نظر گرفتنِ **تعویضِ** رأی: شمارشِ گزینه‌ی
     * قبلی یکی کم می‌شود. اگر این نبود، کاربری که نظرش را عوض می‌کند تا
     * واکشیِ بعدی جمعی می‌دید که از تعدادِ رأی‌دهنده‌ها بیشتر است.
     *
     * وزن اینجا حدس زده نمی‌شود (متراژِ واحدِ خودِ کاربر را نمی‌دانیم)؛ پاسخِ
     * سرور نتیجه‌ی دقیق را برمی‌گرداند و جایگزینش می‌کند.
     */
    const previousId = poll.myOptionId

    onVoted({
      ...poll,
      myOptionId: optionId,
      totalVotes: previousId === null ? poll.totalVotes + 1 : poll.totalVotes,
      options: poll.options.map((option) => ({
        ...option,
        votes:
          option.id === optionId
            ? option.votes + 1
            : option.id === previousId
              ? option.votes - 1
              : option.votes,
      })),
    })

    try {
      const { poll: fresh } = await api<{ poll: MessagePoll }>(`/messenger/polls/${poll.id}/vote`, {
        method: 'POST',
        body: { option_id: optionId },
      })

      onVoted(fresh)
    } catch (err) {
      onVoted(poll) // بازگشت به وضعیتِ پیش از کلیک
      alertError(err, 'ثبت رأی ممکن نشد.')
    } finally {
      setPendingId(null)
    }
  }

  async function submitMany() {
    if (!canVote || pendingId !== null || picked.length === 0) return

    setPendingId(-1)
    try {
      const { poll: fresh } = await api<{ poll: MessagePoll }>(`/messenger/polls/${poll.id}/vote`, {
        method: 'POST',
        body: { option_ids: picked },
      })
      onVoted(fresh)
    } catch (err) {
      alertError(err, 'ثبت رأی ممکن نشد.')
    } finally {
      setPendingId(null)
    }
  }

  function toggle(optionId: number) {
    setPicked((current) =>
      current.includes(optionId)
        ? current.filter((id) => id !== optionId)
        : current.length < maxSelections
          ? [...current, optionId]
          : current,
    )
  }

  async function close() {
    setIsClosing(true)

    try {
      const { poll: fresh } = await api<{ poll: MessagePoll }>(
        `/messenger/polls/${poll.id}/close`,
        { method: 'POST' },
      )

      onVoted(fresh)
    } catch (err) {
      alertError(err, 'بستن نظرسنجی ممکن نشد.')
    } finally {
      setIsClosing(false)
    }
  }

  return (
    <div className="poll-card flex max-w-full flex-col gap-3 py-1">
      <div className="flex items-start gap-2.5">
        <span
          className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl"
          style={{ backgroundColor: soft, color: strong }}
        >
          <BarChart3 size={18} aria-hidden="true" />
        </span>
        <span className="min-w-0 flex-1">
          <span
            className="flex items-center justify-between gap-2 text-tiny"
            style={{ color: muted }}
          >
            نظرسنجی
            <span className={chip} style={{ backgroundColor: soft }}>
              {poll.isClosed ? <Lock size={10} aria-hidden="true" /> : null}
              {poll.isClosed ? 'بسته شد' : 'در حال رأی‌گیری'}
            </span>
          </span>
          <span className="mt-0.5 block text-body font-bold leading-7">{poll.question}</span>
        </span>
      </div>

      {/* قواعدِ نظرسنجی پیش از گزینه‌ها، تا کاربر بداند رأیش چطور شمرده می‌شود */}
      <div className="flex flex-wrap gap-1.5" style={{ color: muted }}>
        <span className={chip} style={{ backgroundColor: soft }}>
          <Users size={11} aria-hidden="true" />
          {poll.voterScopeLabel}
        </span>
        <span className={chip} style={{ backgroundColor: soft }}>
          {poll.weightModeLabel}
        </span>
        {multiple && (
          <span className={chip} style={{ backgroundColor: soft }}>
            تا {maxSelections} گزینه
          </span>
        )}
        {!poll.allowChange && (
          <span className={chip} style={{ backgroundColor: soft }}>
            <Lock size={10} aria-hidden="true" />
            رأی قابل تغییر نیست
          </span>
        )}
      </div>

      <ul className="flex flex-col gap-2">
        {poll.options.map((option) => {
          const isMyVote = multiple
            ? (poll.myOptionIds ?? []).includes(option.id)
            : poll.myOptionId === option.id
          const isPicked = multiple ? picked.includes(option.id) : isMyVote
          const isLeader = poll.leaderId === option.id

          return (
            <li key={option.id}>
              <button
                type="button"
                onClick={() => (multiple ? toggle(option.id) : void vote(option.id))}
                disabled={!canVote || pendingId !== null}
                aria-pressed={isPicked}
                className="block w-full rounded-xl border px-3 py-2.5 text-right text-small transition-colors disabled:cursor-default"
                style={{
                  borderColor: isPicked || isLeader ? strong : line,
                  backgroundColor: isPicked ? soft : 'transparent',
                }}
              >
                <span className="flex items-center gap-2.5">
                  <span className={cn('min-w-0 flex-1', (isLeader || isPicked) && 'font-bold')}>
                    {option.label}
                  </span>
                  {isLeader && <Trophy size={14} style={{ color: strong }} aria-label="برنده" />}
                  <span className="font-bold tabular-nums">{option.share}٪</span>
                  <span
                    className={cn(
                      'flex h-5 w-5 shrink-0 items-center justify-center border-2',
                      multiple ? 'rounded-md' : 'rounded-full',
                    )}
                    style={{
                      borderColor: isPicked ? strong : line,
                      backgroundColor: isPicked ? strong : 'transparent',
                      color: onStrong,
                    }}
                    aria-hidden="true"
                  >
                    {pendingId === option.id ? (
                      <Loader2 size={12} className="animate-spin" />
                    ) : (
                      isPicked && <Check size={12} strokeWidth={3.5} />
                    )}
                  </span>
                </span>
                <span
                  className="mt-2 block h-1.5 overflow-hidden rounded-full"
                  style={{
                    backgroundColor: isMine ? 'rgba(255,255,255,0.18)' : 'var(--border-subtle)',
                  }}
                  aria-hidden="true"
                >
                  <span
                    className="block h-full rounded-full transition-[width] duration-500"
                    style={{ width: `${option.share}%`, backgroundColor: strong }}
                  />
                </span>
              </button>
            </li>
          )
        })}
      </ul>

      {multiple && canVote && (
        <button
          type="button"
          onClick={() => void submitMany()}
          disabled={pendingId !== null || picked.length === 0}
          className="w-full rounded-xl py-2.5 text-small font-bold disabled:opacity-60"
          style={{ backgroundColor: strong, color: onStrong }}
        >
          {pendingId !== null ? 'در حال ثبت…' : 'ثبت رأی'}
        </button>
      )}

      {/* ── آمار ─────────────────────────────────────────────────────────── */}
      <div
        className="flex flex-col gap-1 border-t pt-2 text-tiny leading-5"
        style={{ borderColor: line, color: muted }}
      >
        <p className="tabular-nums">
          مشارکت {poll.turnoutPercent}٪ ({poll.castWeight} از {poll.eligibleWeight}{' '}
          {poll.weightUnit})
          {poll.quorumPercent !== null && (
            <>
              {' · '}
              حد نصاب {poll.quorumPercent}٪{' '}
              <span
                className="font-bold"
                style={{ color: poll.quorumMet || isMine ? undefined : 'var(--color-danger)' }}
              >
                {poll.quorumMet ? '✓' : '✗'}
              </span>
            </>
          )}
        </p>

        {poll.isTie && <p className="font-semibold">نتیجه مساوی شد.</p>}

        {poll.weightUnavailable && (
          <p
            className="flex items-center gap-1"
            style={{ color: isMine ? undefined : 'var(--tone-warning-fg)' }}
          >
            <TriangleAlert size={11} aria-hidden="true" />
            متراژ واحدها ثبت نشده؛ نتیجه‌ی وزنی معتبر نیست.
          </p>
        )}

        {/* بندِ ۶۶: «می‌بیند ولی مجاز نیست» روشن گفته می‌شود؛ دلیلِ دقیقش کنارش */}
        {poll.eligible === false && !isAdmin && !poll.isClosed && (
          <p className="font-semibold">شما مجاز به رأی دادن در این نظرسنجی نیستید.</p>
        )}
        {poll.blockReason && <p>{poll.blockReason}</p>}
      </div>

      {(poll.canClose ?? isAdmin) && !poll.isClosed && (
        <button
          type="button"
          onClick={() => void close()}
          disabled={isClosing}
          className="flex items-center justify-center gap-1.5 rounded-xl border py-2 text-small font-semibold disabled:opacity-60"
          style={{ borderColor: line }}
        >
          {isClosing ? (
            <Loader2 size={13} className="animate-spin" />
          ) : (
            <Lock size={13} aria-hidden="true" />
          )}
          بستن نظرسنجی و اعلام نتیجه
        </button>
      )}
    </div>
  )
}
