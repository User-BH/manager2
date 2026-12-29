import { act, renderHook } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { SIGNAL_INTERVAL, useLiveSignal } from '@/features/messaging/messenger/liveSignal'

/** پیامِ لحظه‌ای («جزئیات ۵»، بندِ ۱۲): فقط شماره‌ی تازه خبر است، و نبودنش صفحه را نمی‌شکند. */
describe('خبر لحظه‌ای پیام‌رسان', () => {
  const channel = 'a'.repeat(40)
  let answer: () => Response
  const fetchMock = vi.fn(() => Promise.resolve(answer()))

  beforeEach(() => {
    vi.useFakeTimers()
    fetchMock.mockClear()
    vi.stubGlobal('fetch', fetchMock)
  })
  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
  })
  const tick = () => act(() => vi.advanceTimersByTimeAsync(SIGNAL_INTERVAL))

  it('شماره‌ی تازه یک بار خبر می‌دهد و شماره‌ی خود پاسخ دوباره خبر نیست', async () => {
    const changed = vi.fn()
    answer = () => new Response('100')
    const { rerender } = renderHook(({ version }) => useLiveSignal({ channel, version }, changed), {
      initialProps: { version: '100' },
    })
    await tick()
    expect(fetchMock).toHaveBeenCalledWith(`/live.php?c=${channel}`, expect.anything())
    expect(changed).not.toHaveBeenCalled()

    answer = () => new Response('200')
    await tick()
    await tick()
    expect(changed).toHaveBeenCalledTimes(1)

    // پاسخِ API تا ۳۰۰ را دارد؛ خبرِ ۳۰۰ دیگر چیزی نمی‌پرسد
    rerender({ version: '300' })
    answer = () => new Response('300')
    await tick()
    expect(changed).toHaveBeenCalledTimes(1)
  })

  it('سروری که جواب درست نمی‌دهد رها می‌شود، نه اینکه هر ثانیه پرسیده شود', async () => {
    const changed = vi.fn()
    answer = () => new Response('<html>', { status: 200 })
    renderHook(() => useLiveSignal({ channel, version: '1' }, changed))
    for (let i = 0; i < 12; i++) await tick()
    expect(changed).not.toHaveBeenCalled()
    expect(fetchMock.mock.calls.length).toBeLessThanOrEqual(5)
  })
})
