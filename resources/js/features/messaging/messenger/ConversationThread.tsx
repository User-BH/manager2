import { useCallback, useEffect, useRef, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { ArrowRight, Loader2, Lock, Pin, Search, Upload } from 'lucide-react'
import { ErrorState, InlineSpinner } from '@/shared/ui/PageState'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, confirmAction, toastSuccess } from '@/shared/lib/alert'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useAuth } from '@/shared/stores/authStore'
import { Composer, type ComposeTarget, type OutgoingDraft } from './Composer'
import type { BubbleHandlers } from './MessageBubble'
import { MessageRows, type OpenMenu } from './MessageRows'
import { SelectionBar, ThreadMenu } from './ThreadMenu'
import { ChatAvatar } from './chatIcons'
import { messageActions } from './messageActions'
import { ThreadSearch } from './ThreadSearch'
import { GroupInfoPanel } from './GroupInfoPanel'
import { ForwardDialog } from './ForwardDialog'
import { OnlineCount, OnlineLabel, clockOffset } from './presence'
import { useLiveSignal, type LiveState } from './liveSignal'
import { useFileDrop, useStickToBottom, useVisiblePolling } from './threadEffects'
import { copyText } from '@/shared/lib/clipboard'
import { formatNumber } from '@/shared/lib/format'
import { firstUnreadId } from './messageLayout'
import {
  MAX_SELECTED,
  applyReadUpTo,
  dropCleared,
  markFailed,
  markPending,
  mergeMessages,
  newClientId,
  newestId,
  removeByClientId,
} from './threadState'
import type { ChatMessage, ConversationSummary, MessagesResponse, UploadRules } from './types'

const POLL_INTERVAL = 8000

/** هم‌پوشانیِ `changed_after`: ساعتِ سرور ثانیه‌ای است و تغییرِ همان ثانیه نباید جا بماند. */
const CHANGE_OVERLAP_SECONDS = 2

interface ThreadInfo {
  conversation: ConversationSummary | null
  canSend: boolean
  isAdmin: boolean
  canPoll: boolean
  rights: NonNullable<MessagesResponse['rights']>
  /** ۱۰/۱۰: چند سنجاق، تازه‌ترین اول */
  pins: ChatMessage[]
  /** حضور («چند نکته»، بندِ ۳): شمارِ آنلاینِ گروه، ساعتِ سرور و اختلافش با این دستگاه */
  onlineCount: number | null
  serverTime: number | undefined
  clockOffsetMs: number
}

const NO_RIGHTS: ThreadInfo['rights'] = {
  isModerator: false,
  canPin: false,
  canDeleteOthers: false,
  canHide: false,
  canClear: false,
}

/**
 * یک گفت‌وگو (مرحلهٔ ۶ · فاز ۱۲ و ۱۴).
 *
 * ─── لحظه‌ای («جزئیات ۵»، بندِ ۱۲) ──────────────────────────────────────────
 * `useLiveSignal` هر ثانیه می‌پرسد «چیزی عوض شد؟» و با خبرِ تازه همان پرسشِ `since`
 * می‌رود — ویرایش، حذف، واکنش و پنهان‌شدنِ پیام‌های از قبل رسیده هم با آن می‌آیند
 * (`changed_after`، فاز ۱۴). پرسشِ ۸ ثانیه‌ای پشتیبانِ آن است.
 *
 * ─── تاریخچه ─────────────────────────────────────────────────────────────
 * صفحه‌ی آخر اول می‌آید و قدیمی‌تر با نشانگر، بی‌آنکه جای اسکرول بپرد. کلِ
 * تاریخچه هرگز یک‌جا بار نمی‌شود. تا خواننده پایینِ گفت‌وگوست، پایین می‌ماند: پیامِ
 * تازه، بار شدنِ تصویر و باز شدنِ صفحه‌کلیدِ گوشی جایش را عوض نمی‌کند (`stickRef`).
 *
 * ─── تحویل ───────────────────────────────────────────────────────────────
 * ارسال خوش‌بینانه است و `client_id` دارد: پیامِ ناموفق با متنش می‌ماند و
 * «دوباره» همان شناسه را می‌فرستد — اگر اولی در واقع رسیده بود، سرور همان را
 * برمی‌گرداند و پیامِ دوم ساخته نمی‌شود.
 */
export function ConversationThread({
  conversationId,
  onBack,
  forward = null,
  onForwardTaken,
  onForward,
  onOpenChat,
}: {
  conversationId: number
  /** پیام‌هایی که به همین گفت‌وگو هدایت شده‌اند؛ پس از بار شدن یک بار فرستاده می‌شوند */
  forward?: ChatMessage[] | null
  onForwardTaken?: () => void
  /** مقصدِ هدایت انتخاب شد: همان لحظه به آن گفت‌وگو */
  onForward?: (conversationId: number, messages: ChatMessage[]) => void
  /** رفتن به گفت‌وگویی دیگر (خصوصی با نویسنده)، یا null به فهرست وقتی گروه حذف شد */
  onOpenChat?: (conversationId: number | null) => void
  /** موبایل (۱۲/۷): برگشت به فهرست از سربرگِ خودِ گفت‌وگو، نه پیوندِ جدا بالای صفحه */
  onBack?: () => void
}) {
  const { user } = useAuth()
  const queryClient = useQueryClient()

  const [showInfo, setShowInfo] = useState(false)
  const [forwarding, setForwarding] = useState<ChatMessage[] | null>(null)
  const [live, setLive] = useState<LiveState | null>(null)
  const [pinIndex, setPinIndex] = useState(0)
  const [uploads, setUploads] = useState<UploadRules | null>(null)
  const [messages, setMessages] = useState<ChatMessage[]>([])
  const [info, setInfo] = useState<ThreadInfo>({
    conversation: null,
    canSend: false,
    isAdmin: false,
    canPoll: false,
    rights: NO_RIGHTS,
    pins: [],
    onlineCount: null,
    serverTime: undefined,
    clockOffsetMs: 0,
  })
  const [older, setOlder] = useState<{ has: boolean; cursor: number | null; loading: boolean }>({
    has: false,
    cursor: null,
    loading: false,
  })
  const [load, setLoad] = useState<{ loading: boolean; error: unknown }>({
    loading: true,
    error: null,
  })
  const [notice, setNotice] = useState<string | null>(null)
  // مرزِ «پیام‌های خوانده‌نشده» — فقط همان لحظه‌ی باز کردن (۱۲/۷)
  const [firstUnread, setFirstUnread] = useState<number | null>(null)
  const [compose, setCompose] = useState<ComposeTarget>(null)
  // یک منوی باز در هر لحظه، جعبه‌ی جست‌وجو، و پیام‌های انتخاب‌شده (null یعنی حالتِ انتخاب نیست)
  const [ui, setUi] = useState<{
    menu: OpenMenu | null
    search: boolean
    selected: Set<number> | null
  }>({ menu: null, search: false, selected: null })
  const dropRef = useRef<(files: File[]) => void>(null)
  const { areaRef, dragging } = useFileDrop(info.canSend && ui.selected === null, (files) =>
    dropRef.current?.(files),
  )

  const { listRef, stickRef, scrollToBottom } = useStickToBottom(!load.loading)
  const outgoingRef = useRef(new Map<string, OutgoingDraft>())
  const readUpToRef = useRef(0)
  const serverTimeRef = useRef(0)
  // آخرین فهرست برای تایمر، بی‌آنکه هر پیام تایمر را از نو بسازد
  const messagesRef = useRef<ChatMessage[]>([])
  useEffect(() => {
    messagesRef.current = messages
  }, [messages])

  const apply = useCallback((data: MessagesResponse) => {
    if (data.serverTime) serverTimeRef.current = data.serverTime
    if (data.live) setLive(data.live)
    setInfo({
      conversation: data.conversation,
      canSend: data.canSend,
      isAdmin: data.isAdmin,
      canPoll: data.canPoll ?? data.isAdmin,
      rights: data.rights ?? NO_RIGHTS,
      pins: data.pins ?? (data.pinned ? [data.pinned] : []),
      onlineCount: data.onlineCount ?? null,
      serverTime: data.serverTime,
      clockOffsetMs: clockOffset(data.serverTime),
    })
    if (data.uploads) setUploads(data.uploads)
    setMessages((current) =>
      applyReadUpTo(
        mergeMessages(
          dropCleared(current, data.clearedUpTo ?? 0),
          [...(data.changed ?? []), ...data.messages],
          data.hiddenIds,
          data.rights?.canHide ?? data.isAdmin,
        ),
        data.readUpTo,
      ),
    )
  }, [])

  const replace = useCallback(
    (updated: ChatMessage) => setMessages((current) => mergeMessages(current, [updated])),
    [],
  )

  // بارِ اول: تازه‌ترین صفحه
  useEffect(() => {
    let cancelled = false

    api<MessagesResponse>(`/messenger/conversations/${conversationId}/messages`)
      .then((data) => {
        if (cancelled) return
        apply(data)
        setFirstUnread(firstUnreadId(data.messages, data.conversation?.unreadCount ?? 0))
        setOlder({ has: data.hasOlder, cursor: data.nextCursor, loading: false })
        setLoad({ loading: false, error: null })
        scrollToBottom(true)
      })
      .catch((error: unknown) => !cancelled && setLoad({ loading: false, error }))

    return () => {
      cancelled = true
    }
  }, [conversationId, apply, scrollToBottom])

  /** پیام‌های تازه و تغییرها؛ خبری که وسطِ یک پرسش برسد، یک پرسشِ دیگر پشتِ همان می‌برد */
  const asking = useRef<'no' | 'yes' | 'again'>('no')
  const poll = useCallback(() => {
    if (asking.current !== 'no') {
      asking.current = 'again'
      return
    }
    asking.current = 'yes'
    const ask = (): Promise<void> => {
      const changedAfter = Math.max(0, serverTimeRef.current - CHANGE_OVERLAP_SECONDS)

      return api<MessagesResponse>(
        `/messenger/conversations/${conversationId}/messages?since=${newestId(messagesRef.current)}&changed_after=${changedAfter}`,
      )
        .then((data) => {
          apply(data)
          if (data.messages.length > 0) scrollToBottom()
        })
        .catch((error: unknown) => {
          // گروهی که همین لحظه حذف شد یا دیگر عضوش نیستید؛ خطای گذرا را تیکِ بعدی جبران می‌کند
          if (error instanceof ApiError && error.status === 404) setLoad({ loading: false, error })
        })
        .then(() => {
          if (asking.current !== 'again') {
            asking.current = 'no'
            return
          }
          asking.current = 'yes'
          return ask()
        })
    }
    void ask()
  }, [conversationId, apply, scrollToBottom])

  const isGroup = info.conversation?.type === 'channel' || info.conversation?.type === 'group'
  const refreshList = () => queryClient.invalidateQueries({ queryKey: queryKeys.messenger.all() })
  // در گروه زمانِ پرسیدن کمی پراکنده است تا همه‌ی اعضا در یک لحظه به سرور نزنند
  useLiveSignal(live, () => void setTimeout(poll, isGroup ? Math.random() * 400 : 0))

  // پشتیبانِ خبرِ لحظه‌ای، فقط وقتی تب دیده می‌شود
  useVisiblePolling(!load.loading, poll, POLL_INTERVAL)

  /*
   * رسیدِ خواندن: «تا این پیام خواندم» — یک درخواست برای کلِ گفت‌وگو، نه یکی
   * برای هر پیام. شکستش بی‌صداست؛ تیکِ بعد دوباره می‌فرستد.
   */
  useEffect(() => {
    if (document.hidden) return
    const upTo = messages.reduce((max, m) => (!m.isMine && m.id > max ? m.id : max), 0)
    if (upTo <= readUpToRef.current) return

    const timer = setTimeout(() => {
      readUpToRef.current = upTo
      void api(`/messenger/conversations/${conversationId}/read`, {
        method: 'POST',
        body: { up_to: upTo },
      })
        .then(() => queryClient.invalidateQueries({ queryKey: queryKeys.messenger.all() }))
        .catch(() => {
          readUpToRef.current = 0
        })
    }, 800)

    return () => clearTimeout(timer)
  }, [messages, conversationId, queryClient])

  async function loadOlder() {
    if (!older.cursor || older.loading) return
    const el = listRef.current
    const before = el?.scrollHeight ?? 0

    setOlder((o) => ({ ...o, loading: true }))
    try {
      const data = await api<MessagesResponse>(
        `/messenger/conversations/${conversationId}/messages?before=${older.cursor}`,
      )
      apply(data)
      setOlder({ has: data.hasOlder, cursor: data.nextCursor, loading: false })
      // جای خواندن نمی‌پرد: همان فاصله از پایین حفظ می‌شود
      requestAnimationFrame(() => {
        if (el) el.scrollTop += el.scrollHeight - before
      })
    } catch (error) {
      setOlder((o) => ({ ...o, loading: false }))
      alertError(error, 'پیام‌های قدیمی‌تر بار نشد.')
    }
  }

  async function deliver(clientId: string) {
    const outgoing = outgoingRef.current.get(clientId)
    if (!outgoing) return

    const payload: Record<string, string | string[]> = { client_id: clientId, body: outgoing.body }
    if (outgoing.replyTo) payload.reply_to_id = String(outgoing.replyTo.id)

    if (outgoing.poll && info.canPoll) {
      const poll = outgoing.poll
      payload.poll_question = poll.question.trim()
      const options = poll.options.map((o) => o.text.trim()).filter(Boolean)
      payload.poll_options = options
      payload.poll_voter_scope = poll.voterScope
      payload.poll_weight_mode = poll.weightMode
      payload.poll_allow_change = poll.allowChange ? '1' : '0'
      // چندگزینه‌ای (۱۰/۱۱)؛ سقف از شمارِ گزینه‌ها نمی‌گذرد — سرور هم می‌سنجد
      payload.poll_max_selections = String(
        Math.min(Number(poll.maxSelections) || 1, options.length),
      )
      if (poll.quorumPercent) payload.poll_quorum_percent = poll.quorumPercent
      if (poll.closesAt) payload.poll_closes_at = new Date(poll.closesAt).toISOString()
    }

    let body: unknown = payload
    if (outgoing.attachment) {
      const form = new FormData()
      // پیامِ صوتی فیلدِ خودش را دارد؛ سرور نوعش را از همین می‌فهمد، نه از حدس
      form.append(
        outgoing.voice ? 'voice' : outgoing.videoMessage ? 'video_message' : 'attachment',
        outgoing.attachment,
      )
      for (const [key, value] of Object.entries(payload)) {
        if (Array.isArray(value)) value.forEach((item) => form.append(`${key}[]`, item))
        else form.append(key, value)
      }
      body = form
    }

    setMessages((current) => markPending(current, clientId))

    try {
      const { message } = await (outgoing.forward
        ? messageActions.forward(conversationId, outgoing.forward.id, clientId)
        : api<{ message: ChatMessage }>(`/messenger/conversations/${conversationId}/messages`, {
            method: 'POST',
            body,
          }))
      outgoingRef.current.delete(clientId)
      // نسخه‌ی حافظه‌ی مرورگر (ضبطِ تازه) جایش را به نشانیِ سرور داد
      const local = messagesRef.current.find((m) => m.clientId === clientId)?.attachment?.url
      if (local?.startsWith('blob:')) URL.revokeObjectURL(local)
      replace(message)
      void refreshList()
    } catch (error) {
      setMessages((current) => markFailed(current, clientId))
      setNotice(error instanceof ApiError ? error.message : 'ارسال پیام ناموفق بود.')
    }
  }

  async function send(draft: OutgoingDraft) {
    const clientId = newClientId()
    const recorded = draft.voice || draft.videoMessage
    outgoingRef.current.set(clientId, draft)
    setCompose(null)

    setMessages((current) => [
      ...current,
      {
        id: -Date.now(),
        clientId,
        // ضبطِ تازه همان لحظه با پخش‌کننده‌ی خودش دیده و شنیده می‌شود، پیش از رسیدنِ پاسخِ سرور
        body: draft.body || (recorded ? '' : (draft.attachment?.name ?? '')),
        attachment:
          recorded && draft.attachment
            ? {
                name: draft.attachment.name,
                kind: draft.voice ? 'audio' : 'video_message',
                url: URL.createObjectURL(draft.attachment),
              }
            : draft.forward?.attachment,
        forwardedFrom: draft.forward ? { authorName: draft.forward.authorName } : null,
        authorName: user?.name ?? 'شما',
        unitLabel: '',
        isMine: true,
        isHidden: false,
        sentAt: '',
        status: 'pending',
        replyTo: draft.replyTo
          ? {
              id: draft.replyTo.id,
              authorName: draft.replyTo.authorName,
              excerpt: draft.replyTo.body,
              isDeleted: false,
            }
          : null,
      },
    ])
    scrollToBottom(true)

    await deliver(clientId)
  }

  /** چند پیامِ انتخاب‌شده، یک‌جا و به ترتیب؛ سرور یا همه را می‌پذیرد یا هیچ‌کدام */
  async function receiveMany(ids: number[]) {
    try {
      const { messages: copies } = await messageActions.forwardMany(
        conversationId,
        ids,
        newClientId(),
      )
      setMessages((current) => mergeMessages(current, copies))
      scrollToBottom(true)
      void refreshList()
    } catch (error) {
      alertError(error, 'هدایت پیام‌ها انجام نشد.')
    }
  }

  // هدایت: گفت‌وگوی مقصد همان لحظه باز شده و پیام را خودش می‌فرستد؛ شکست هم همین‌جا «دوباره» دارد
  const taken = useRef<ChatMessage[] | null>(null)
  useEffect(() => {
    if (!forward || load.loading || load.error || taken.current === forward) return
    taken.current = forward
    onForwardTaken?.()
    if (forward.length > 1) {
      // eslint-disable-next-line react-hooks/set-state-in-effect -- یک بار، با رسیدن به گفت‌وگوی مقصد
      void receiveMany(forward.map((message) => message.id))
      return
    }
    void send({
      body: forward[0].body ?? '',
      attachment: null,
      voice: false,
      poll: null,
      replyTo: null,
      forward: forward[0],
    })
    // eslint-disable-next-line react-hooks/exhaustive-deps -- یک بار برای هر هدایت
  }, [forward, load.loading, load.error])

  async function removeSelected() {
    const ids = [...(ui.selected ?? [])]
    const ok = await confirmAction({
      title: `حذف ${formatNumber(ids.length)} پیام`,
      text: 'متن و پیوست این پیام‌ها برای همه پاک می‌شود و برنمی‌گردد.',
      confirmLabel: 'حذف',
      danger: true,
    })
    if (!ok) return
    try {
      const { messages: gone } = await messageActions.removeMany(conversationId, ids)
      setMessages((current) => mergeMessages(current, gone))
      setUi((current) => ({ ...current, selected: null }))
      void refreshList()
    } catch (error) {
      alertError(error, 'حذف انجام نشد.')
    }
  }

  async function clearHistory() {
    const ok = await confirmAction({
      title: 'پاک کردن تاریخچه',
      text: 'همه‌ی پیام‌ها و فایل‌های این گفت‌وگو برای همه پاک می‌شود و برنمی‌گردد.',
      confirmLabel: 'پاک کن',
      danger: true,
    })
    if (!ok) return
    try {
      await messageActions.clear(conversationId)
      setMessages((current) => dropCleared(current, newestId(current)))
      setOlder({ has: false, cursor: null, loading: false })
      setInfo((current) => ({ ...current, pins: [] }))
      toastSuccess('تاریخچه گفت‌وگو پاک شد.')
      void refreshList()
    } catch (error) {
      alertError(error, 'پاک کردن تاریخچه انجام نشد.')
    }
  }

  function toggleSelected(id: number) {
    setUi((current) => {
      const next = new Set(current.selected)
      if (!next.delete(id) && next.size < MAX_SELECTED) next.add(id)
      return { ...current, selected: next }
    })
  }

  async function edit(message: ChatMessage, body: string) {
    const { message: updated } = await messageActions.edit(conversationId, message.id, body)
    replace(updated)
    setCompose(null)
  }

  function discard(clientId: string) {
    outgoingRef.current.delete(clientId)
    setMessages((current) => removeByClientId(current, clientId))
  }

  /** پرش به پیامی که در فهرستِ بارشده هست؛ وگرنه همین را می‌گوید، نه سکوت. */
  function jumpTo(id: number) {
    const row = listRef.current?.querySelector<HTMLElement>(`[data-message-id="${id}"]`)
    if (!row) {
      setNotice('این پیام در بخش بارشده نیست؛ «پیام‌های قدیمی‌تر» را بزنید.')
      return
    }
    row.scrollIntoView({ block: 'center' })
    row.classList.add('chat-row-flash')
    setTimeout(() => row.classList.remove('chat-row-flash'), 1600)
  }

  function handlersFor(message: ChatMessage): BubbleHandlers {
    const act = (task: () => Promise<{ message: ChatMessage }>, failure: string) => () =>
      void task()
        .then(({ message: updated }) => replace(updated))
        .catch((error: unknown) => alertError(error, failure))

    const isPinned = info.pins.some((pin) => pin.id === message.id)

    return {
      onReply: () => setCompose({ mode: 'reply', message }),
      onEdit: () => setCompose({ mode: 'edit', message }),
      onReact: (emoji) =>
        act(() => messageActions.react(conversationId, message.id, emoji), 'واکنش ثبت نشد.')(),
      onDelete: () =>
        void confirmAction({
          title: 'حذف پیام',
          text: 'متن و پیوست این پیام برای همه پاک می‌شود و برنمی‌گردد.',
          confirmLabel: 'حذف',
          danger: true,
        }).then((ok) => {
          if (ok) act(() => messageActions.remove(conversationId, message.id), 'حذف انجام نشد.')()
        }),
      onPin: () =>
        void messageActions
          .pin(conversationId, message.id, !isPinned)
          .then(({ pins }) => setInfo((current) => ({ ...current, pins })))
          .catch((error: unknown) => alertError(error, 'سنجاق ثبت نشد.')),
      onCopy: () =>
        void copyText(message.body ?? '').then((ok) =>
          ok ? toastSuccess('متن کپی شد.') : alertError(null, 'کپی ممکن نشد.'),
        ),
      onForward: () => setForwarding([message]),
      onOpenPrivate: () =>
        void messageActions
          .openPrivate(conversationId, message.id)
          .then(({ conversation }) => {
            void refreshList()
            onOpenChat?.(conversation.id)
          })
          .catch((error: unknown) => alertError(error, 'گفت‌وگوی خصوصی باز نشد.')),
      onDownload: () => {
        if (!message.attachment) return
        const link = document.createElement('a')
        link.href = message.attachment.url
        link.download = message.attachment.name
        link.click()
      },

      onHide: () =>
        void api<{ message: ChatMessage }>(`/messenger/${message.id}/toggle-hide`, {
          method: 'PATCH',
        })
          .then(({ message: updated }) => {
            replace(updated)
            toastSuccess(
              updated.isHidden ? 'پیام برای اعضا پنهان شد.' : 'پیام دوباره نمایش داده می‌شود.',
            )
          })
          .catch((error: unknown) => alertError(error, 'تغییر وضعیت پیام ممکن نشد.')),
      onRetry: () => message.clientId && void deliver(message.clientId),
      onDiscard: () => message.clientId && discard(message.clientId),
      onJump: jumpTo,
      onPollChange: (poll) => replace({ ...message, poll }),
    }
  }

  if (load.loading) return <InlineSpinner />
  if (load.error) return <ErrorState error={load.error} />

  const { conversation, pins } = info
  const pinned = pins.length > 0 ? pins[pinIndex % pins.length] : null
  const readOnlyGroup = conversation && !conversation.canPost
  const chosen = messages.filter((message) => ui.selected?.has(message.id))

  return (
    <div ref={areaRef} className="relative flex h-full min-h-0 flex-col">
      {dragging && (
        <div className="drop-here" role="status">
          <span className="drop-here-box">
            <Upload size={34} aria-hidden="true" />
            <span className="text-body font-bold">فایل را همین‌جا رها کنید</span>
            <span className="text-small">پیش از ارسال می‌توانید برایش متن بنویسید.</span>
          </span>
        </div>
      )}
      {/*
       * سربرگِ فشرده (۱۲/۷، بندهای ۴۳ و ۴۵): برگشت (موبایل)، نشانِ گفت‌وگو، نام و حضور، جست‌وجو. کلیک روی نامِ گروه
       * اطلاعاتِ گروه را باز می‌کند (بندِ ۳۵).
       */}
      <header
        className="chat-head flex items-center gap-2 px-2 py-1.5"
        style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
      >
        {onBack && (
          <button
            type="button"
            onClick={onBack}
            aria-label="همه‌ی گفت‌وگوها"
            className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl md:hidden"
            style={{ color: 'var(--text-secondary)' }}
          >
            <ArrowRight size={20} />
          </button>
        )}
        {conversation &&
          (isGroup ? (
            <button
              type="button"
              onClick={() => setShowInfo(true)}
              className="rounded-full"
              aria-label="اعضا و ناظرهای گروه"
            >
              <ChatAvatar conversation={conversation} isAdmin={info.isAdmin} size={40} />
            </button>
          ) : (
            <ChatAvatar conversation={conversation} isAdmin={info.isAdmin} size={40} />
          ))}
        {conversation && isGroup ? (
          <div className="flex min-w-0 flex-1 flex-col">
            <button
              type="button"
              onClick={() => setShowInfo(true)}
              className="truncate text-right text-body font-bold"
              style={{ color: 'var(--text-primary)' }}
              aria-label={`اطلاعات ${conversation.title}`}
            >
              {conversation.title}
            </button>
            <OnlineCount
              count={info.onlineCount}
              serverTime={info.serverTime}
              offsetMs={info.clockOffsetMs}
            />
          </div>
        ) : (
          <div className="flex min-w-0 flex-1 flex-col">
            <h2 className="truncate text-body font-bold" style={{ color: 'var(--text-primary)' }}>
              {conversation?.title}
            </h2>
            <OnlineLabel until={conversation?.peerOnlineUntil} offsetMs={info.clockOffsetMs} />
          </div>
        )}
        <div className="flex shrink-0 items-center gap-1">
          {conversation && !isGroup ? (
            <span
              className="flex items-center gap-1 px-1 text-tiny"
              style={{ color: 'var(--text-tertiary)' }}
            >
              <Lock size={12} /> خصوصی
            </span>
          ) : null}
          <button
            type="button"
            onClick={() => setUi((current) => ({ ...current, search: !current.search }))}
            aria-label="جست‌وجو در این گفت‌وگو"
            aria-pressed={ui.search}
            className="flex h-10 w-10 items-center justify-center rounded-xl"
            style={{ color: 'var(--text-secondary)' }}
          >
            <Search size={18} />
          </button>
          <ThreadMenu
            canClear={info.rights.canClear ?? false}
            selecting={ui.selected !== null}
            onClear={() => void clearHistory()}
            onSelect={() =>
              setUi((current) => ({
                ...current,
                menu: null,
                selected: current.selected ? null : new Set(),
              }))
            }
          />
        </div>
      </header>

      {ui.search && (
        <ThreadSearch
          conversationId={conversationId}
          onPick={jumpTo}
          onClose={() => setUi((current) => ({ ...current, search: false }))}
        />
      )}

      {pinned && (
        <button
          type="button"
          onClick={() => {
            jumpTo(pinned.id)
            // سنجاق‌ها یکی‌یکی، مثلِ پیام‌رسان‌های آشنا
            setPinIndex((index) => index + 1)
          }}
          className="flex items-center gap-2 rounded-xl border px-3 py-2 text-right text-small"
          style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
        >
          <Pin size={14} style={{ color: 'var(--color-brand-500)' }} aria-hidden="true" />
          <span className="sr-only">پیام سنجاق‌شده:</span>
          <span className="min-w-0 flex-1 truncate" style={{ color: 'var(--text-primary)' }}>
            {pinned.body || pinned.attachment?.name || 'نظرسنجی'}
          </span>
          {pins.length > 1 && (
            <span className="text-tiny tabular-nums" style={{ color: 'var(--text-tertiary)' }}>
              {formatNumber((pinIndex % pins.length) + 1)} از {formatNumber(pins.length)}
            </span>
          )}
        </button>
      )}

      <div
        ref={listRef}
        // پس‌زمینه‌ی اختصاصی (۱۲/۷، بندِ ۴۲): `.chat-surface` در `app.css`
        className="chat-surface chat-list scrollbar-thin min-h-0 flex-1 overflow-y-auto"
        style={{ borderColor: 'var(--border-subtle)' }}
        onScroll={(event) => {
          const el = event.currentTarget
          stickRef.current = el.scrollHeight - el.scrollTop - el.clientHeight < 120
        }}
      >
        {/* پیام‌های کم کنارِ کادرِ نوشتن می‌نشینند، نه بالای صفحه‌ی خالی */}
        <div className="flex min-h-full flex-col justify-end py-3">
          {older.has && (
            <div className="mb-3 flex justify-center">
              <button
                type="button"
                onClick={() => void loadOlder()}
                disabled={older.loading}
                className="flex items-center gap-1 rounded-full border px-3 py-1 text-tiny"
                style={{ borderColor: 'var(--border-subtle)', color: 'var(--text-secondary)' }}
              >
                {older.loading && <Loader2 size={12} className="animate-spin" />}
                پیام‌های قدیمی‌تر
              </button>
            </div>
          )}

          {messages.length === 0 ? (
            <p className="py-10 text-center text-small" style={{ color: 'var(--text-tertiary)' }}>
              هنوز پیامی رد و بدل نشده است.
            </p>
          ) : (
            <MessageRows
              messages={messages}
              firstUnread={firstUnread}
              pinnedIds={pins.map((pin) => pin.id)}
              isAdmin={info.isAdmin}
              showNames={conversation?.type !== 'saved'}
              menu={ui.menu}
              onMenu={(menu) => setUi((current) => ({ ...current, menu }))}
              selected={ui.selected}
              onSelect={toggleSelected}
              handlersFor={handlersFor}
            />
          )}
        </div>
      </div>

      {notice && (
        <p
          role="alert"
          className="chat-side px-3 py-1 text-small"
          style={{
            color: 'var(--color-danger)',
            backgroundColor: 'var(--surface-base)',
            borderColor: 'var(--border-subtle)',
          }}
        >
          {notice}
        </p>
      )}

      {ui.selected !== null ? (
        <div
          className="chat-foot px-2 py-2"
          style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
        >
          <SelectionBar
            count={chosen.length}
            deleteBlocked={
              isGroup && !info.rights.canDeleteOthers
                ? 'در گروه فقط مدیر و ناظر پیام حذف می‌کنند.'
                : chosen.some((message) => !message.canDelete)
                  ? 'در گفت‌وگوی خصوصی فقط پیام‌های خودتان حذف می‌شود.'
                  : null
            }
            forwardBlocked={
              chosen.some((message) => !message.canForward)
                ? 'نظرسنجی و پیام پنهان‌شده هدایت نمی‌شود؛ از انتخاب بیرونشان بیاورید.'
                : null
            }
            onDelete={() => void removeSelected()}
            onForward={() => setForwarding(chosen)}
            onLeave={() => setUi((current) => ({ ...current, selected: null }))}
          />
        </div>
      ) : info.canSend ? (
        <div
          className="chat-foot px-2 py-2"
          style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
        >
          <Composer
            uploads={uploads ?? undefined}
            dropRef={dropRef}
            // دکمه همه‌جا هست («جزئیات ۶»، بندِ ۲)؛ کسی که نمی‌تواند، دلیلش را می‌بیند
            pollBlocked={
              !info.canPoll
                ? 'نظرسنجی را مدیر، یا مدیر فرعی دارای این اجازه، می‌سازد.'
                : !isGroup
                  ? 'نظرسنجی فقط در گروه ساخته می‌شود.'
                  : null
            }
            target={compose}
            onCancelTarget={() => setCompose(null)}
            onSend={send}
            onEdit={edit}
            onNotice={setNotice}
          />
        </div>
      ) : (
        <div
          className="chat-foot flex items-center gap-2 px-4 py-3 text-small"
          style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
        >
          <Lock size={15} />
          {readOnlyGroup
            ? (conversation.readOnlyReason ?? 'در این گفت‌وگو فقط مدیریت پیام می‌فرستد.')
            : 'امکان ارسال پیام برای شما فعال نیست.'}
        </div>
      )}

      {showInfo && (
        <GroupInfoPanel
          conversationId={conversationId}
          onClose={() => setShowInfo(false)}
          onRemoved={() => onOpenChat?.(null)}
        />
      )}

      {forwarding && (
        <ForwardDialog
          fromConversationId={conversationId}
          isAdmin={info.isAdmin}
          onPick={(target) => {
            setForwarding(null)
            setUi((current) => ({ ...current, selected: null }))
            onForward?.(target, forwarding)
          }}
          onClose={() => setForwarding(null)}
        />
      )}
    </div>
  )
}
