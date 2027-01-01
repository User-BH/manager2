import { expect, test } from '@playwright/test'
import { signedIn } from './accounts'

/**
 * صدای اعلان («جزئیات ۸»، بندِ ۵): با ورود به داشبورد اگر اعلانِ خوانده‌نشده هست، با رسیدنِ اعلانِ تازه، و نه وقتی کاربر قطعش کرده.
 * خودِ صدا را آزمون نمی‌شنود؛ نواخته‌شدنِ نُت‌ها در Web Audio شمرده می‌شود (هر زنگ دو نُت).
 */
const MANAGER = '09120000151'

declare global {
  interface Window {
    notes: number
  }
}

test('زنگ اعلان در ورود و با اعلان تازه؛ قطع از «تنظیمات داشبورد» می‌ماند', async ({
  browser,
}, testInfo) => {
  test.slow()
  // درخواستی که از Service Worker می‌گذرد در WebKit به `page.route` نمی‌رسد
  const page = await signedIn(browser, MANAGER, { serviceWorkers: 'block' })
  // اجرای دوباره پس از شکست: شاید کلید خاموش مانده باشد
  await page.evaluate(() => {
    const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '')
    return fetch('/api/notifications/sound', {
      method: 'PUT',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-XSRF-TOKEN': xsrf,
      },
      body: JSON.stringify({ enabled: true }),
    })
  })
  // WebKit ِ آزمون (بی دستگاهِ صوتی، و روی ویندوز بی Web Audio) جانشینی می‌گیرد که فقط می‌شمارد؛ کروم صدای واقعی دارد
  await page.addInitScript((real) => {
    window.notes = 0
    const Base = real
      ? AudioContext
      : (class {
          state = 'running'
          currentTime = 0
          destination = {}
          createGain() {
            const gain = { setValueAtTime() {}, exponentialRampToValueAtTime() {} }
            return { gain, connect: (next: unknown) => next }
          }
          createOscillator() {
            return { frequency: {}, connect: (next: unknown) => next, start() {}, stop() {} }
          }
        } as unknown as typeof AudioContext)
    window.AudioContext = class extends Base {
      createOscillator() {
        window.notes++
        return super.createOscillator()
      }
    }
  }, testInfo.project.name === 'chromium')
  let unread = 2
  await page.route(/\/notifications\?limit=3/, async (route) => {
    const response = await route.fetch()
    await route.fulfill({ response, json: { ...(await response.json()), unreadCount: unread } })
  })
  // بارِ اولِ داشبورد در WebKit ِ سرد به پنج ثانیه نمی‌رسد
  const unreadBell = (count: number) =>
    expect(page.getByRole('button', { name: `${count} اعلان خوانده‌نشده` })).toBeVisible({
      timeout: 20_000,
    })
  const notes = () => page.evaluate(() => window.notes)
  /** مرورگر تا نخستین لمس اجازه‌ی صدا نمی‌دهد */
  const touch = () => page.getByRole('main').click({ position: { x: 5, y: 5 } })
  const again = () => page.evaluate(() => window.dispatchEvent(new Event('online')))

  // ── ورود با اعلانِ خوانده‌نشده ──
  await page.goto('/dashboard')
  await unreadBell(2)
  await touch()
  await expect.poll(notes).toBe(2)

  // ── اعلانِ تازه؛ همان عدد دوباره زنگ نمی‌خورد ──
  await again()
  unread = 3
  await again()
  await expect.poll(notes).toBe(4)

  // ── قطع، و ماندنش پس از بارگذاریِ دوباره ──
  await page.goto('/settings/dashboard')
  await page.getByLabel('پخش صدای اعلان').uncheck()
  await page.getByRole('button', { name: 'ذخیره تنظیمات' }).click()
  await expect(page.getByText('تنظیمات داشبورد ذخیره شد.')).toBeVisible()
  await page.goto('/dashboard')
  unread = 7
  await unreadBell(7)
  await touch()
  await page.waitForTimeout(600)
  expect(await notes()).toBe(0)

  // ── وصلِ دوباره از خودِ زنگوله؛ همان لحظه نمونه‌اش پخش می‌شود ──
  await page.getByRole('button', { name: '7 اعلان خوانده‌نشده' }).hover()
  await page.getByRole('switch', { name: 'صدای اعلان' }).click()
  await expect(page.getByRole('switch', { name: 'صدای اعلان' })).toHaveAttribute(
    'aria-checked',
    'true',
  )
  await expect.poll(notes).toBe(2)
  await page.context().close()
})
