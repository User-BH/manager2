import { act, fireEvent, render, screen } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import HeroLiveScene from '@/features/landing/home/components/HeroLiveScene'
import type { HeroSceneOptions, Hit } from '@/features/landing/home/scene/createHeroScene'
import { faces, units } from '@/features/landing/home/scene/layout'
import { REST, paneUnder, rayAt } from '@/features/landing/home/scene/pick'
import { topics, unitEvents } from '@/features/landing/home/scene/unitEvents'

/**
 * ساختمانِ سه‌بعدیِ هیرو. خودِ WebGL در jsdom نیست، پس صحنه بدل است و این‌ها سنجیده می‌شود: هر پنجره متنِ یکتای خودش را دارد،
 * نمای پشت با روبه‌رو یکی است، متن فقط با زدنِ خودِ پنجره می‌آید و پس از پنج ثانیه می‌رود، چرخاندن با لمس اشتباه نمی‌شود، و بی
 * WebGL هم متن‌ها در دسترس‌اند.
 */

const scene = {
  select: vi.fn(),
  grab: vi.fn(),
  drag: vi.fn(),
  release: vi.fn(),
  face: vi.fn(),
  pick: vi.fn<() => Hit>(() => null),
  celebrate: vi.fn(),
  resize: vi.fn(),
  run: vi.fn(),
  restored: vi.fn(),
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
  const click = (clientX = 100, clientY = 150) => {
    vi.spyOn(building(), 'getBoundingClientRect').mockReturnValue(new DOMRect(0, 0, 400, 300))
    fireEvent.click(building(), { detail: 1, clientX, clientY })
  }
  const cardOf = (container: HTMLElement) => container.querySelector('.hero-live-card')

  it('هیچ متنی خودکار نمی‌آید و دکمه‌ی توقف ندارد', async () => {
    const { container } = await open()
    scrollTo(1)
    await wait(60_000)
    expect(cardOf(container)).toBeNull()
    expect(screen.getAllByRole('button')).toHaveLength(1)
  })

  it('متن فقط با زدن خود پنجره می‌آید و پنج ثانیه بعد با قابش می‌رود', async () => {
    const { container } = await open()
    click()
    expect(scene.pick).toHaveBeenCalledWith(0.25, 0.5, expect.any(Number))
    expect(cardOf(container)).toBeNull()

    scene.pick.mockReturnValue({ kind: 'unit', unit: 40 })
    click()
    expect(screen.getByText(textOf(40))).toBeInTheDocument()
    expect(scene.select).toHaveBeenLastCalledWith(40)

    // زدنِ پنجره‌ی دیگر، پنج ثانیه‌ی تازه می‌دهد
    await wait(4_000)
    scene.pick.mockReturnValue({ kind: 'unit', unit: 41 })
    click()
    await wait(4_000)
    expect(screen.getByText(textOf(41))).toBeInTheDocument()
    await wait(1_100)
    expect(cardOf(container)).toBeNull()
    expect(scene.select).toHaveBeenLastCalledWith(null)
  })

  it('زدن لوگوی بام فشفشه پرتاب می‌کند و متنی نمی‌آورد', async () => {
    const { container } = await open()
    scene.pick.mockReturnValue({ kind: 'logo' })
    click()
    expect(scene.celebrate).toHaveBeenCalledOnce()
    expect(cardOf(container)).toBeNull()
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
    expect(scene.grab).toHaveBeenCalledOnce()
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
    // رها نکردنش چرخشِ خودکار را برای همیشه نگه می‌داشت
    expect(scene.release).toHaveBeenCalledTimes(scene.grab.mock.calls.length)
    expect(await swipe(4, 40, 250)).toBe('turn')
    // درست پس از چرخاندن همه‌ی جهت‌ها آزادند، بعد دوباره اسکرول
    expect(await swipe(4, 40, 0)).toBe('turn')
    await wait(3_000)
    expect(await swipe(4, 40, 0)).toBe('scroll')
    expect(await swipe(30, 40, 0)).toBe('turn')
    expect(await swipe(40, 4, 0)).toBe('turn')
    expect(scene.release).toHaveBeenCalledTimes(scene.grab.mock.calls.length)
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

  it('بیرون از دید می‌ایستد و با هر برگشت دوباره می‌چرخد؛ صحنه هرگز جایش را به عکس نمی‌دهد', async () => {
    const { container } = await open()
    for (let visit = 0; visit < 3; visit++) {
      scrollTo(1)
      expect(scene.run).toHaveBeenLastCalledWith(true)
      scrollTo(0)
      expect(scene.run).toHaveBeenLastCalledWith(false)
    }
    expect(container.querySelector('[data-stage="live"]')).not.toBeNull()
    expect(scene.dispose).not.toHaveBeenCalled()
  })

  it('کارت گرافیک که برگردد صحنه هم برمی‌گردد', async () => {
    const { container } = await open()
    const canvas = container.querySelector('canvas')!
    fireEvent(canvas, new Event('webglcontextlost'))
    expect(container.querySelector('[data-stage="photo"]')).not.toBeNull()
    fireEvent(canvas, new Event('webglcontextrestored'))
    expect(scene.restored).toHaveBeenCalledOnce()
    expect(container.querySelector('[data-stage="live"]')).not.toBeNull()
  })

  it.each([
    ['بی WebGL', () => getContext.mockReturnValue(null), 0],
    [
      'با WebGL نرم‌افزاری',
      () => getContext.mockReturnValue(chromeWith('ANGLE (Google, SwiftShader driver)')),
      0,
    ],
    ['با خطای خود صحنه', () => void (broken = true), 1],
  ])('%s عکس می‌ماند و پنجره‌هایش جواب می‌دهند', async (_, spoil, tries) => {
    spoil()
    const { container } = await open()
    await wait(100)
    expect(container.querySelector('[data-stage="photo"]')).not.toBeNull()
    // بی WebGL سراغِ three هم نمی‌رود، وگرنه در کنسول خطا می‌نویسد
    expect(imported).toHaveBeenCalledTimes(tries)
    // جای یک پنجره‌ی روبه‌رو در عکس، و بعد آسمانِ خالی
    const spots = Array.from({ length: 40 * 40 }, (_, i) => [
      (i % 40) / 40,
      Math.floor(i / 40) / 40,
    ])
    const [x, y] = spots.find(([a, b]) => paneUnder(rayAt(REST, a, b, 400 / 300), 0.01))!
    click(10, 10)
    expect(cardOf(container)).toBeNull()
    click(x * 400, y * 300)
    expect(cardOf(container)).not.toBeNull()
  })

  it('با «کاهش حرکت» صحنه بی حرکت خودکار ساخته می‌شود', async () => {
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
    expect(options?.reduced).toBe(true)
  })
})

describe('پنجره‌ی زیر انگشت', () => {
  const aspect = 19 / 17

  it('مرکز هر پنجره همان پنجره را می‌دهد و بیرونش هیچ', () => {
    for (const unit of units) {
      // دوربین روبه‌روی همان نما و هم‌ترازِ پنجره
      const view = { yaw: unit.turn, pitch: 0, distance: 69, height: unit.y }
      const side = unit.x * Math.cos(unit.turn) - unit.z * Math.sin(unit.turn)
      const depth = 69 - (unit.x * Math.sin(unit.turn) + unit.z * Math.cos(unit.turn))
      const x = (along: number) => 0.5 + along / depth / (2 * Math.tan(Math.PI / 9) * aspect)
      const wall = depth + 1.2
      expect(paneUnder(rayAt(view, x(side), 0.5, aspect), 0.08, wall)?.unit).toBe(unit.unit)
      // نیم‌متر بیرون از قاب، یعنی وسطِ سنگِ بینِ دو پنجره
      expect(paneUnder(rayAt(view, x(side + 1.15), 0.5, aspect), 0.08, wall)?.unit).not.toBe(
        unit.unit,
      )
    }
  })
})
