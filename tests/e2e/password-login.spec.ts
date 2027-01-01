import { expect, test, type Page } from '@playwright/test'
import { solvePuzzle } from './puzzle'

/**
 * «ورود با رمز عبور» از ثبت تا ورود («جزئیات ۸»، بندِ ۶): کاربر در «اطلاعات کاربری» نام کاربری و رمز می‌گذارد؛ سپس از دستگاهِ
 * دیگری با همان دو وارد می‌شود.
 *
 * حساب: مالکِ دمو، هر موتور یکی. پازلِ کشویی مثلِ `critical-flows` با رویدادِ نشانگر حل می‌شود، نه با ماوس.
 */

const OWNERS: Record<string, string> = {
  chromium: '09121111101',
  firefox: '09121111103',
  webkit: '09121111105',
}
const PASSWORD = 'Sakena#2026'

async function signInByPhone(page: Page, phone: string) {
  await page.goto('/auth')
  const status = await page.evaluate(async (phone) => {
    await fetch('/api/csrf-token', { credentials: 'include' })
    const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '')
    const post = (url: string, data: object) =>
      fetch(url, {
        method: 'POST',
        credentials: 'include',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-XSRF-TOKEN': xsrf,
        },
        body: JSON.stringify(data),
      })
    const start = await post('/api/login', { phone })
    return (await post('/api/login/verify', { code: (await start.json()).dev_code })).status
  }, phone)
  expect(status).toBe(200)
}

test('ثبت نام کاربری و رمز، و ورود بعدی با «ورود با رمز عبور»', async ({
  page,
  browser,
}, testInfo) => {
  // دو ورودِ کامل؛ WebKit ِ CI گاهی به ۳۰ ثانیه نمی‌رسد
  test.slow()
  const engine = testInfo.project.name
  // فقط حرف: شمارنده‌ی زمان به حروف
  const username = `e2e${String(Date.now())}`.replace(/\d/g, (d) => 'abcdefghij'[Number(d)])
  await signInByPhone(page, OWNERS[engine] ?? OWNERS.chromium)

  // ── ثبت ──
  await page.goto('/profile')
  const card = page
    .locator('section')
    .filter({ has: page.getByRole('heading', { name: 'نام کاربری و رمز عبور' }) })
  await card.getByLabel('نام کاربری').pressSequentially(`${username}7_`)
  await expect(card.getByLabel('نام کاربری')).toHaveValue(username)
  await card.getByLabel('رمز عبور', { exact: true }).fill(PASSWORD)
  await card.getByLabel('تکرار رمز عبور').fill(PASSWORD)
  const saved = page.waitForResponse((r) => r.url().endsWith('/profile/credentials'))
  await card.getByRole('button', { name: 'ثبت نام کاربری و رمز عبور' }).click()
  expect((await saved).status()).toBe(200)
  await expect(card.getByText('ورود با رمز عبور فعال است.')).toBeVisible()
  await expect(card.getByLabel('نام کاربری', { exact: true })).toHaveValue(username)
  await expect(card.getByLabel('نام کاربری', { exact: true })).toBeDisabled()

  // ── ورود ──
  // دستگاهِ تازه، نه پاک‌کردنِ کوکی: پاسخِ دیررسِ `web-vitals` ِ داشبوردی که بسته می‌شد کوکیِ نشست را پس از پاک‌کردن
  // دوباره می‌گذاشت و `/auth` به داشبورد می‌رفت (WebKit ِ CI، 1bcc12a)
  const device = await browser.newContext()
  const visitor = await device.newPage()
  await visitor.goto('/auth')
  await visitor.getByRole('button', { name: 'ورود با رمز عبور' }).filter({ visible: true }).click()
  await expect(visitor).toHaveURL(/\/auth\?method=password$/)
  await visitor.getByLabel('نام کاربری').filter({ visible: true }).fill(username)
  await visitor.getByLabel('رمز عبور', { exact: true }).filter({ visible: true }).fill(PASSWORD)
  await solvePuzzle(visitor)
  await visitor.getByRole('button', { name: 'ورود به پنل' }).filter({ visible: true }).click()
  await visitor.waitForURL(/\/dashboard/)
  await device.close()
})
