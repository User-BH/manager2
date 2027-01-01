import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { forgetSoundState, shouldRing } from '@/shared/lib/chime'

/** صدای اعلان («جزئیات ۸»، بندِ ۵): کِی زنگ بخورد و کِی نه */
describe('کِی زنگِ اعلان بخورد', () => {
  beforeEach(() => {
    localStorage.clear()
    forgetSoundState()
  })

  it('با ورود به داشبورد فقط اگر اعلان خوانده‌نشده هست', () => {
    expect(shouldRing(1, 0, true, 0)).toBe(false)
    forgetSoundState()
    expect(shouldRing(1, 3, true, 0)).toBe(true)
  })

  it('با هر اعلان تازه؛ نه با همان عدد و نه با خوانده شدن', () => {
    shouldRing(1, 0, true, 0)
    expect(shouldRing(1, 1, true, 60_000)).toBe(true)
    expect(shouldRing(1, 1, true, 120_000)).toBe(false)
    expect(shouldRing(1, 0, true, 130_000)).toBe(false)
    // یکی خوانده شد و یکی تازه آمد: عدد همان است ولی اعلان تازه است
    expect(shouldRing(1, 1, true, 140_000)).toBe(true)
  })

  it('با صدای قطع هیچ‌وقت؛ و اعلانِ زمانِ قطع بودن بعد از وصل زنگ نمی‌خورد', () => {
    expect(shouldRing(1, 2, false, 0)).toBe(false)
    expect(shouldRing(1, 4, false, 1_000)).toBe(false)
    expect(shouldRing(1, 4, true, 2_000)).toBe(false)
    expect(shouldRing(1, 5, true, 3_000)).toBe(true)
  })

  it('چند تب یک بار زنگ می‌زنند، ولی ورود دوباره و حساب دیگر باز زنگ دارد', () => {
    expect(shouldRing(1, 2, true, 0)).toBe(true)
    // تبِ دوم
    forgetSoundState()
    expect(shouldRing(1, 2, true, 3_000)).toBe(false)
    forgetSoundState()
    expect(shouldRing(1, 2, true, 60_000)).toBe(true)
    forgetSoundState()
    expect(shouldRing(2, 2, true, 61_000)).toBe(true)
  })

  it('حافظه‌ی بسته یا خراب چیزی را نمی‌شکند', () => {
    localStorage.setItem('sakena:chime', '{خراب')
    expect(shouldRing(1, 1, true, 0)).toBe(true)
  })
})

describe('خودِ صدا', () => {
  const started = vi.fn()
  let state: AudioContextState = 'running'

  beforeEach(() => {
    vi.resetModules()
    started.mockReset()
    const param = () => ({
      value: 0,
      setValueAtTime: vi.fn(),
      exponentialRampToValueAtTime: vi.fn(),
    })
    vi.stubGlobal(
      'AudioContext',
      class {
        currentTime = 0
        destination = {}
        get state() {
          return state
        }
        resume() {
          return state === 'running' ? Promise.resolve() : new Promise(() => {})
        }
        createOscillator() {
          const node = {
            frequency: param(),
            connect: (n: unknown) => n,
            start: started,
            stop: vi.fn(),
          }
          return node
        }
        createGain() {
          return { gain: param(), connect: (n: unknown) => n }
        }
      },
    )
  })
  afterEach(() => vi.unstubAllGlobals())

  it('همان لحظه دو نت می‌نوازد', async () => {
    state = 'running'
    const { ring } = await import('@/shared/lib/chime')
    await ring()
    expect(started).toHaveBeenCalledTimes(2)
  })

  it('پیش از لمس کاربر صبر می‌کند و با نخستین لمس یک بار می‌نوازد', async () => {
    state = 'suspended'
    const { ring } = await import('@/shared/lib/chime')
    await ring()
    await ring()
    expect(started).not.toHaveBeenCalled()

    // لمسی که مرورگر نپذیرفت، فرصتِ لمسِ بعدی را نمی‌گیرد
    window.dispatchEvent(new Event('pointerup'))
    await Promise.resolve()
    expect(started).not.toHaveBeenCalled()

    state = 'running'
    window.dispatchEvent(new Event('touchend'))
    window.dispatchEvent(new Event('click'))
    await vi.waitFor(() => expect(started).toHaveBeenCalledTimes(2))
    window.dispatchEvent(new Event('click'))
    await new Promise((resolve) => setTimeout(resolve, 20))
    expect(started).toHaveBeenCalledTimes(2)
  })

  it('مرورگرِ بی Web Audio خطا نمی‌دهد', async () => {
    vi.stubGlobal('AudioContext', undefined)
    const { ring } = await import('@/shared/lib/chime')
    await expect(ring()).resolves.toBeUndefined()
  })
})
