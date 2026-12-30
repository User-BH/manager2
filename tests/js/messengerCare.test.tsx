import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import type {
  ChatMessage,
  ConversationSummary,
  MessagesResponse,
} from '@/features/messaging/messenger/types'

/**
 * پیام‌رسان در رابط — «جزئیات ۶»، بندِ ۲: منو بی سه‌نقطه، انتخابِ پیام‌ها، پاک کردنِ تاریخچه، انداختنِ فایل، گفت‌وگوی خصوصی از
 * نام، گروهِ افراد، سنجاقِ فهرست و پخش‌کننده‌ها. قاعده‌ها در سرورند (`MessengerCareTest`).
 */

const apiMock = vi.hoisted(() => vi.fn())
const confirmMock = vi.hoisted(() => vi.fn(() => Promise.resolve(true)))

vi.mock('@/shared/lib/api', async () => {
  const actual = await vi.importActual<typeof import('@/shared/lib/api')>('@/shared/lib/api')
  return { ...actual, api: apiMock }
})
vi.mock('@/shared/lib/alert', () => ({
  alertError: vi.fn(),
  confirmAction: confirmMock,
  toastSuccess: vi.fn(),
}))

const { ConversationThread } = await import('@/features/messaging/messenger/ConversationThread')
const { MessengerPage } = await import('@/features/messaging/messenger/MessengerPage')
const { NewConversationDialog } =
  await import('@/features/messaging/messenger/NewConversationDialog')
const { VoicePlayer, VideoNote, clock } =
  await import('@/features/messaging/messenger/mediaPlayers')
const { peaksOf } = await import('@/features/messaging/messenger/voiceShape')

function wrap(ui: React.ReactNode, path = '/') {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[path]}>{ui}</MemoryRouter>
    </QueryClientProvider>,
  )
}

const message = (id: number, extra: Partial<ChatMessage> = {}): ChatMessage => ({
  id,
  body: `پیام ${id}`,
  authorName: 'سارا',
  unitLabel: '',
  isMine: false,
  isHidden: false,
  sentAt: '',
  canForward: true,
  canDelete: true,
  ...extra,
})

const summary = (id: number, extra: Partial<ConversationSummary> = {}): ConversationSummary => ({
  id,
  type: 'channel',
  title: `گفت‌وگو ${id}`,
  canPost: true,
  readOnlyReason: null,
  membersCanPost: true,
  unreadCount: 0,
  lastMessage: null,
  ...extra,
})

const RIGHTS = {
  isModerator: false,
  canPin: true,
  canDeleteOthers: true,
  canHide: true,
  canClear: true,
}

const thread = (
  messages: ChatMessage[],
  extra: Partial<MessagesResponse> = {},
): MessagesResponse => ({
  messages,
  hasOlder: false,
  nextCursor: null,
  hiddenIds: [],
  readUpTo: 0,
  pins: [],
  conversation: summary(5),
  rights: RIGHTS,
  canSend: true,
  isAdmin: true,
  canPoll: true,
  ...extra,
})

const row = (text: string) => screen.getByText(text).closest('li')!
const headerMenu = () => fireEvent.click(screen.getByRole('button', { name: 'گزینه‌های گفت‌وگو' }))

beforeEach(() => {
  apiMock.mockReset()
  confirmMock.mockClear()
  Element.prototype.scrollIntoView = vi.fn()
})

describe('منوی پیام بی سه‌نقطه', () => {
  it('کلیک راست کنار پیام هم منو را باز می‌کند؛ کلیک چپ نه', async () => {
    apiMock.mockResolvedValue(thread([message(1)]))
    wrap(<ConversationThread conversationId={5} />)
    await screen.findByText('پیام 1')

    fireEvent.pointerDown(row('پیام 1'), { pointerType: 'mouse' })
    fireEvent.click(row('پیام 1'))
    expect(screen.queryByRole('menu')).toBeNull()

    // روی خودِ ردیف، بیرونِ حباب
    fireEvent.contextMenu(row('پیام 1'), { clientX: 10, clientY: 10 })
    expect(screen.getByRole('menuitem', { name: 'پاسخ' })).toBeInTheDocument()
  })

  it('در گوشی یک لمس منو را باز می‌کند و لمس بعدی فقط می‌بندد', async () => {
    apiMock.mockResolvedValue(thread([message(1)]))
    wrap(<ConversationThread conversationId={5} />)
    await screen.findByText('پیام 1')
    const tap = () => {
      // jsdom `pointerType` را از سازنده نمی‌گیرد
      const down = new MouseEvent('pointerdown', { bubbles: true })
      Object.defineProperty(down, 'pointerType', { value: 'touch' })
      fireEvent(row('پیام 1'), down)
      fireEvent.mouseDown(row('پیام 1'))
      fireEvent.click(row('پیام 1'), { clientX: 5, clientY: 5 })
    }

    tap()
    expect(screen.getByRole('menu', { name: 'کارهای پیام' })).toBeInTheDocument()
    tap()
    expect(screen.queryByRole('menu')).toBeNull()
  })
})

describe('انتخاب پیام‌ها و پاک کردن تاریخچه', () => {
  it('چند پیام با هم حذف می‌شوند و منو راه خروج است', async () => {
    apiMock.mockImplementation((url: string) =>
      Promise.resolve(
        url.endsWith('/messages/delete')
          ? { messages: [1, 2].map((id) => message(id, { body: null, isDeleted: true })) }
          : thread([message(1), message(2), message(3)]),
      ),
    )
    wrap(<ConversationThread conversationId={5} />)
    await screen.findByText('پیام 1')

    headerMenu()
    fireEvent.click(screen.getByRole('menuitem', { name: 'انتخاب پیام‌ها' }))
    expect(screen.getAllByRole('checkbox')).toHaveLength(3)
    // بی انتخاب هیچ کاری نیست
    expect(screen.getByRole('button', { name: 'حذف' })).toHaveAttribute('aria-disabled', 'true')

    fireEvent.click(screen.getByRole('checkbox', { name: /پیام 1/ }))
    fireEvent.click(screen.getByRole('checkbox', { name: /پیام 2/ }))
    expect(screen.getByRole('status')).toHaveTextContent('۲ پیام انتخاب شده')

    headerMenu()
    expect(
      screen.getByRole('menuitem', { name: 'خارج کردن از حالت انتخاب پیام‌ها' }),
    ).toBeInTheDocument()
    headerMenu()

    fireEvent.click(screen.getByRole('button', { name: 'حذف' }))
    await waitFor(() =>
      expect(apiMock).toHaveBeenCalledWith('/messenger/conversations/5/messages/delete', {
        method: 'POST',
        body: { message_ids: [1, 2] },
      }),
    )
    await waitFor(() => expect(screen.queryByRole('checkbox')).toBeNull())
    expect(screen.getAllByText(/این پیام حذف شد/)).toHaveLength(2)
  })

  it('واحد در گروه حذف و پاک کردن را خاموش می‌بیند و با ضربدر بیرون می‌رود', async () => {
    apiMock.mockResolvedValue(
      thread([message(1, { canDelete: false })], {
        isAdmin: false,
        rights: { ...RIGHTS, canDeleteOthers: false, canHide: false, canClear: false },
      }),
    )
    wrap(<ConversationThread conversationId={5} />)
    await screen.findByText('پیام 1')

    headerMenu()
    const clear = screen.getByRole('menuitem', { name: 'پاک کردن تاریخچه' })
    expect(clear).toHaveAttribute('aria-disabled', 'true')
    fireEvent.click(clear)
    expect(confirmMock).not.toHaveBeenCalled()

    fireEvent.click(screen.getByRole('menuitem', { name: 'انتخاب پیام‌ها' }))
    fireEvent.click(screen.getByRole('checkbox', { name: /پیام 1/ }))
    fireEvent.click(screen.getByRole('button', { name: 'حذف' }))
    expect(confirmMock).not.toHaveBeenCalled()
    expect(screen.getByRole('button', { name: 'هدایت' })).not.toHaveAttribute('aria-disabled')

    fireEvent.click(screen.getByRole('button', { name: 'خروج از انتخاب پیام‌ها' }))
    expect(screen.queryByRole('checkbox')).toBeNull()
    expect(screen.getByRole('textbox', { name: 'متن پیام' })).toBeInTheDocument()
  })

  it('پاک کردن تاریخچه گفت‌وگو را خالی می‌کند', async () => {
    apiMock.mockImplementation((_url: string, options?: { method?: string }) =>
      Promise.resolve(
        options?.method === 'DELETE' ? { message: '', cleared: 2 } : thread([message(1)]),
      ),
    )
    wrap(<ConversationThread conversationId={5} />)
    await screen.findByText('پیام 1')

    headerMenu()
    fireEvent.click(screen.getByRole('menuitem', { name: 'پاک کردن تاریخچه' }))
    expect(await screen.findByText('هنوز پیامی رد و بدل نشده است.')).toBeInTheDocument()
    expect(apiMock).toHaveBeenCalledWith('/messenger/conversations/5/messages', {
      method: 'DELETE',
    })
  })
})

describe('گفت‌وگوی خصوصی و انداختن فایل', () => {
  it('کلیک روی نام یا عکس فرستنده گفت‌وگوی خصوصی را باز می‌کند', async () => {
    apiMock.mockImplementation((url: string) =>
      Promise.resolve(
        url.endsWith('/private')
          ? { conversation: summary(42, { type: 'direct' }) }
          : thread([message(1, { canOpenPrivate: true })]),
      ),
    )
    const onOpenChat = vi.fn()
    wrap(<ConversationThread conversationId={5} onOpenChat={onOpenChat} />)
    await screen.findByText('پیام 1')

    fireEvent.click(screen.getByRole('button', { name: 'سارا' }))
    await waitFor(() => expect(onOpenChat).toHaveBeenCalledWith(42))
    fireEvent.click(screen.getByRole('button', { name: 'گفت‌وگوی خصوصی با سارا' }))
    await waitFor(() => expect(onOpenChat).toHaveBeenCalledTimes(2))
  })

  it('فایل‌های انداخته‌شده آماده‌ی ارسال می‌شوند', async () => {
    apiMock.mockResolvedValue(thread([message(1)]))
    wrap(<ConversationThread conversationId={5} />)
    const text = await screen.findByText('پیام 1')

    const files = [new File(['a'], 'نقشه.pdf'), new File(['b'], 'b.exe')]
    const dataTransfer = { types: ['Files'], files, dropEffect: 'none' }
    fireEvent.dragOver(text, { dataTransfer })
    expect(screen.getByText('فایل را همین‌جا رها کنید')).toBeInTheDocument()
    fireEvent.drop(text, { dataTransfer })

    const ready = await screen.findByRole('list', { name: 'فایل‌های آماده‌ی ارسال' })
    expect(within(ready).getAllByRole('listitem')).toHaveLength(1)
    expect(ready).toHaveTextContent('نقشه.pdf')
    expect(screen.getByText('این نوع فایل پذیرفته نیست.')).toBeInTheDocument()
    expect(screen.queryByText('فایل را همین‌جا رها کنید')).toBeNull()
  })
})

describe('فهرست گفت‌وگوها', () => {
  it('مدیر گفت‌وگو را بالا نگه می‌دارد و فقط گروه ساخته‌ی خودش را حذف می‌کند', async () => {
    apiMock.mockImplementation((url: string) =>
      Promise.resolve(
        url.startsWith('/messenger/conversations?')
          ? {
              data: [
                summary(1, { title: 'گروه مجتمع', canTop: true }),
                summary(2, { title: 'هیئت مدیره', type: 'group', canTop: true, canRemove: true }),
              ],
              hasMore: false,
              nextCursor: null,
              canSend: true,
              reason: null,
              isAdmin: true,
              unreadTotal: 0,
              units: [],
              members: [],
            }
          : { top: true, message: '' },
      ),
    )
    wrap(
      <Routes>
        <Route path="/messenger" element={<MessengerPage />} />
      </Routes>,
      '/messenger',
    )

    fireEvent.click(await screen.findByRole('button', { name: 'سنجاق در بالا: گروه مجتمع' }))
    await waitFor(() =>
      expect(apiMock).toHaveBeenCalledWith('/messenger/conversations/1/top', {
        method: 'POST',
        body: { top: true },
      }),
    )

    expect(screen.queryByRole('button', { name: 'حذف گروه گروه مجتمع' })).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: 'حذف گروه هیئت مدیره' }))
    await waitFor(() =>
      expect(apiMock).toHaveBeenCalledWith('/messenger/conversations/2', { method: 'DELETE' }),
    )
  })

  it('گروهی از افراد با نام، نقش و واحد', async () => {
    apiMock.mockResolvedValue({ conversation: summary(9) })
    const onCreated = vi.fn()
    wrap(
      <NewConversationDialog
        units={[]}
        members={[
          { id: 3, label: 'سارا · مالک واحد 10' },
          { id: 4, label: 'رضا · مستأجر واحد 11' },
        ]}
        onClose={vi.fn()}
        onCreated={onCreated}
      />,
    )

    fireEvent.change(screen.getByLabelText('نوع'), { target: { value: 'people' } })
    fireEvent.change(screen.getByLabelText('نام گروه'), { target: { value: 'هیئت' } })
    fireEvent.click(screen.getByRole('button', { name: 'ساخت گروه' }))
    expect(await screen.findByText('حداقل یک نفر انتخاب کنید.')).toBeInTheDocument()

    fireEvent.click(screen.getByRole('checkbox', { name: /رضا · مستأجر واحد/ }))
    fireEvent.click(screen.getByRole('button', { name: 'ساخت گروه' }))
    await waitFor(() => expect(onCreated).toHaveBeenCalled())
    expect(apiMock).toHaveBeenCalledWith('/messenger/conversations', {
      method: 'POST',
      body: { type: 'group', title: 'هیئت', user_ids: [4], members_can_post: true },
    })
  })
})

describe('پخش صدا و ویدیو', () => {
  it('پخش‌کننده‌ی خود پیام‌رسان است، نه مرورگر', () => {
    const play = vi
      .spyOn(HTMLMediaElement.prototype, 'play')
      .mockImplementation(() => Promise.resolve())
    const { container } = render(
      <>
        <VoicePlayer url="/a/1" name="voice.webm" />
        <VideoNote url="/a/2" />
      </>,
    )

    expect(container.querySelectorAll('[controls]')).toHaveLength(0)
    fireEvent.click(screen.getByRole('button', { name: 'پخش پیام صوتی' }))
    expect(play).toHaveBeenCalledTimes(1)
    fireEvent.play(container.querySelector('audio')!)
    expect(screen.getByRole('button', { name: 'توقف پیام صوتی' })).toBeInTheDocument()
    expect(screen.getByRole('slider', { name: 'پیام صوتی' })).toBeInTheDocument()
    play.mockRestore()
  })

  it('موج از بلندترین نمونه‌ی هر بازه ساخته می‌شود و زمان خواناست', () => {
    expect(peaksOf(new Float32Array([0, 0.5, -1, 0.25]), 2)).toEqual([0.5, 1])
    expect(peaksOf(new Float32Array(4), 2)).toEqual([0, 0])
    expect(clock(67.4)).toBe('۱:۰۷')
    expect(clock(Infinity)).toBe('۰:۰۰')
  })
})
