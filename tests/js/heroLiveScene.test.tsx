import { act, fireEvent, render, screen } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import HeroLiveScene from '@/features/landing/home/components/HeroLiveScene'
import type { HeroSceneOptions } from '@/features/landing/home/scene/createHeroScene'
import { faces, units } from '@/features/landing/home/scene/layout'
import { topics, unitEvents } from '@/features/landing/home/scene/unitEvents'

/**
 * ساختمانِ سه‌بعدیِ هیرو. خودِ WebGL در jsdom نیست، پس صحنه بدل است و این‌ها سنجیده می‌شود: هر پنجره متنِ یکتای خودش را دارد،
 * نمای پشت با روبه‌رو یکی است، داستان به ترتیب می‌آید، چرخاندن با لمس اشتباه نمی‌شود، و بی WebGL هم متن‌ها در دسترس‌اند.
 */

const scene = {
  light: vi.fn(),
  select: vi.fn(),
  cabin: vi.fn(),
  sweep: vi.fn(),
  intro: vi.fn(),
  drag: vi.fn(),
  release: vi.fn(),
  face: vi.fn(),
  spin: vi.fn(),
  pick: vi.fn(() => 40),
  resize: vi.fn(),
  run: vi.fn(),
  dispose: vi.fn(),
}
let options: HeroSceneOptions | null = null
let broken = false
const imported = vi.fn()
const getContext = vi.fn()
/** کروم نامِ واقعیِ رندرکننده را پشتِ افزونه نگه می‌دارد */
const chromeWith = (gpu: string) => ({
  RENDERER: 1,
  getExtension: () => ({ UNMASKED_RENDERER_WEBGL: 2 }),
  getParameter: (key: number) => (key === 2 ? gpu : 'WebKit WebGL'),
})

vi.mock('@/features/landing/home/scene/createHeroScene', () => ({
  createHeroScene: (given: HeroSceneOptions) => {
    imported()
    if (broken) throw new Error('scene failed')
    options = given
    return scene
  },
}))

let watchers: ((ratio: number) => void)[] = []
/** ناظرِ کنترل‌شده: ساختمان فقط وقتی «دیده می‌شود» که تست بگوید */
class FakeObserver {
  constructor(callback: IntersectionObserverCallback) {
    watchers.push((ratio) =>
      callback(
        [{ isIntersecting: ratio > 0, intersectionRatio: ratio } as IntersectionObserverEntry],
        this as never,
      ),
    )
  }
  observe() {}
  disconnect() {}
}

const scrollTo = (ratio: number) => act(() => watchers.forEach((watch) => watch(ratio)))
const wait = (ms: number) =>
  act(async () => {
    await vi.advanceTimersByTimeAsync(ms)
  })
const open = async () => {
  const view = render(<HeroLiveScene />)
  await wait(400)
  await act(async () => {
    await vi.dynamicImportSettled()
  })
  act(() => options?.onReady())
  return view
}
const building = () => screen.getByRole('button', { name: /^ساختمان ساکنا/ })
const textOf = (unit: number) => {
  const number = unit.toLocaleString('fa-IR', { useGrouping: false })
  return unitEvents[unit - 1].title.replace('#', number)
}

beforeEach(() => {
  options = null
  broken = false
  imported.mockClear()
  getContext.mockReturnValue(chromeWith('ANGLE (NVIDIA GeForce RTX 3060)'))
  vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockImplementation(getContext)
  watchers = []
  Object.values(scene).forEach((mock) => mock.mockClear())
  vi.useFakeTimers()
  vi.stubGlobal('IntersectionObserver', FakeObserver)
})

afterEach(() => {
  vi.useRealTimers()
  vi.unstubAllGlobals()
})

describe('نقشه و متن‌ها', () => {
  it('هر پنجره متن یکتای خودش را دارد و همه‌ی بخش‌ها پوشش داده شده‌اند', () => {
    expect(units.map((item) => item.unit)).toEqual(units.map((_, i) => i + 1))
    expect(unitEvents).toHaveLength(units.length)
    expect(new Set(unitEvents.map((item) => item.title)).size).toBe(units.length)
    expect(new Set(unitEvents.map((item) => item.note)).size).toBe(units.length)

    // نمای روبه‌رو به‌تنهایی هم از همه‌ی بخش‌ها حرف می‌زند
    const front = units.filter((item) => item.face.includes('front'))
    const told = new Set(front.map((item) => unitEvents[item.unit - 1].topic))
    expect(Object.keys(topics).filter((topic) => !told.has(topic as never))).toEqual([])
  })

  it('نمای پشت قرینه‌ی روبه‌روست و پهلوها هم پنجره دارند', () => {
    const spots = (side: 'front' | 'back', sign: number) =>
      units
        .filter((item) => item.face.includes(side))
        .map((item) => `${item.x.toFixed(2)},${item.y.toFixed(2)},${(item.z * sign).toFixed(2)}`)
        .sort()
    expect(spots('back', -1)).toEqual(spots('front', 1))
    for (const side of ['wing-left', 'wing-right', 'tower-left', 'tower-right'])
      expect(units.some((item) => item.face === side)).toBe(true)
    expect(faces).toHaveLength(12)
  })
})

describe('صحنه‌ی زنده‌ی هیرو', () => {
  it('پس از دیده شدن: معرفی، شارژ، آسانسور، اطلاعیه و بعد همه‌ی چراغ‌ها', async () => {
    await open()
    // روی موبایل ساختمان زیرِ متن است؛ تا دیده نشود داستان شروع نمی‌شود
    await wait(20_000)
    expect(scene.intro).not.toHaveBeenCalled()

    scrollTo(0.8)
    expect(scene.intro).toHaveBeenCalledOnce()
    await wait(5_000)
    expect(screen.getByText('شارژ واحد ۲ پرداخت شد')).toBeInTheDocument()
    expect(scene.select).toHaveBeenLastCalledWith(2)
    await wait(3_400)
    expect(screen.getByText('خرابی آسانسور برطرف شد')).toBeInTheDocument()
    expect(scene.cabin).toHaveBeenLastCalledWith(true)
    await wait(3_700)
    expect(screen.getByText('اطلاعیه‌ی جدید برای همه‌ی ساکنین')).toBeInTheDocument()
    await wait(600)
    expect(scene.light).toHaveBeenLastCalledWith('all')
    expect(scene.spin).toHaveBeenLastCalledWith(true)
    expect(screen.getByText('بچرخانید و روی پنجره‌ها بزنید')).toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: 'توقف چرخش خودکار ساختمان' }))
    expect(scene.spin).toHaveBeenLastCalledWith(false)
  })

  it('لمس یک پنجره متن همان واحد را می‌آورد و داستان خودکار را نگه می‌دارد', async () => {
    await open()
    scrollTo(0.8)
    vi.spyOn(building(), 'getBoundingClientRect').mockReturnValue(new DOMRect(0, 0, 400, 300))
    fireEvent.click(building(), { detail: 1, clientX: 100, clientY: 150 })
    expect(scene.pick).toHaveBeenCalledWith(0.25, 0.5)
    expect(screen.getByText(textOf(40))).toBeInTheDocument()
    await wait(20_000)
    expect(screen.queryByText('خرابی آسانسور برطرف شد')).toBeNull()
  })

  it('کشیدن با ماوس ساختمان را می‌چرخاند و رها کردنش کلیک حساب نمی‌شود', async () => {
    await open()
    const mouse = { pointerId: 1, isPrimary: true, pointerType: 'mouse' }
    fireEvent.pointerDown(building(), { ...mouse, clientX: 100, clientY: 100 })
    fireEvent.pointerMove(building(), { ...mouse, clientX: 130, clientY: 90 })
    fireEvent.pointerMove(building(), { ...mouse, clientX: 150, clientY: 95 })
    fireEvent.pointerUp(building(), mouse)
    fireEvent.click(building(), { detail: 1, clientX: 150, clientY: 95 })
    expect(scene.drag.mock.calls).toEqual([
      [30, -10],
      [20, 5],
    ])
    expect(scene.release).toHaveBeenCalledOnce()
    expect(scene.pick).not.toHaveBeenCalled()
  })

  it('انگشت: افقی می‌چرخاند، عمودیِ سریع به اسکرولِ صفحه می‌رسد، و نگه داشتن هر جهتی را آزاد می‌کند', async () => {
    await open()
    const touch = { pointerId: 1, isPrimary: true, pointerType: 'touch' }
    const swipe = async (dx: number, dy: number, hold: number) => {
      fireEvent.pointerDown(building(), { ...touch, clientX: 100, clientY: 100 })
      fireEvent.touchStart(building())
      await wait(hold)
      fireEvent.pointerMove(building(), { ...touch, clientX: 100 + dx, clientY: 100 + dy })
      const allowed = fireEvent.touchMove(building(), { cancelable: true })
      fireEvent.pointerUp(building(), touch)
      fireEvent.touchEnd(building())
      return allowed ? 'scroll' : 'turn'
    }
    expect(await swipe(4, 40, 0)).toBe('scroll')
    expect(scene.drag).not.toHaveBeenCalled()
    expect(await swipe(40, 4, 0)).toBe('turn')
    expect(await swipe(4, 40, 250)).toBe('turn')
    expect(scene.drag.mock.calls).toEqual([
      [40, 4],
      [4, 40],
    ])
  })

  it('با صفحه‌کلید می‌چرخد و هر بار واحدی دیگر روبه‌روی بیننده می‌آید', async () => {
    await open()
    fireEvent.keyDown(building(), { key: 'ArrowLeft' })
    expect(scene.drag).toHaveBeenCalledWith(-70, 0)
    fireEvent.click(building())
    fireEvent.click(building())
    expect(scene.face.mock.calls).toEqual([[3], [20]])
    expect(screen.getByText(textOf(20))).toBeInTheDocument()
  })

  it('بیرون از دید هیچ فریمی کشیده نمی‌شود', async () => {
    await open()
    scrollTo(0.8)
    expect(scene.run).toHaveBeenLastCalledWith(true)
    scrollTo(0)
    expect(scene.run).toHaveBeenLastCalledWith(false)
  })

  it.each([
    ['بی WebGL', () => getContext.mockReturnValue(null), 0],
    [
      'با WebGL نرم‌افزاری',
      () => getContext.mockReturnValue(chromeWith('ANGLE (Google, SwiftShader driver)')),
      0,
    ],
    ['با خطای خود صحنه', () => void (broken = true), 1],
  ])('%s عکس می‌ماند و لمس باز هم متن واحدها را نشان می‌دهد', async (_, spoil, tries) => {
    spoil()
    const { container } = await open()
    await wait(100)
    expect(container.querySelector('[data-stage="photo"]')).not.toBeNull()
    // بی WebGL سراغِ three هم نمی‌رود، وگرنه در کنسول خطا می‌نویسد
    expect(imported).toHaveBeenCalledTimes(tries)
    fireEvent.click(building(), { detail: 1 })
    expect(screen.getByText(textOf(3))).toBeInTheDocument()
  })

  it('با «کاهش حرکت» معرفی و چرخش خودکار نیست و همه‌ی چراغ‌ها از اول روشن است', async () => {
    vi.spyOn(window, 'matchMedia').mockImplementation(
      (query: string) =>
        ({
          matches: query.includes('reduce'),
          media: query,
          addEventListener: vi.fn(),
          removeEventListener: vi.fn(),
        }) as unknown as MediaQueryList,
    )
    await open()
    scrollTo(0.8)
    await wait(20_000)
    expect(options?.reduced).toBe(true)
    expect(scene.intro).not.toHaveBeenCalled()
    expect(scene.light).toHaveBeenLastCalledWith('all')
    expect(screen.queryByRole('button', { name: /چرخش خودکار/ })).toBeNull()
    expect(screen.getByText('اطلاعیه‌ی جدید برای همه‌ی ساکنین')).toBeInTheDocument()
  })
})
