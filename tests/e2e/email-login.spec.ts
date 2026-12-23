import { expect, test, type Page } from '@playwright/test'
import { solvePuzzle } from './puzzle'

/**
 * «ورود با ایمیل» از ثبت تا ورود (مرحلهٔ ۱۶ · فاز ۴): کاربر در «اطلاعات کاربری» ایمیل و رمز می‌گذارد و با کدِ ایمیلی تأیید
 * می‌کند؛ سپس بیرون می‌آید و از صفحه‌ی ورود با همان ایمیل، رمز و کد وارد می‌شود. درایورِ ایمیلِ محلی `log` است و کد در پاسخ
 * می‌آید — تحویلِ واقعیِ ایمیل این‌جا سنجیده نمی‌شود (`NOT_VERIFIED`).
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

test('ثبتِ ایمیل با کد، و ورودِ بعدی با ایمیل + رمز + کد در همان فرم', async ({
  page,
}, testInfo) => {
  const engine = testInfo.project.name
  const email = `e2e-${engine}-${Date.now()}@example.com`
  await signInByPhone(page, OWNERS[engine] ?? OWNERS.chromium)

  // ── ثبت ──
  await page.goto('/profile')
  const card = page
    .locator('section')
    .filter({ has: page.getByRole('heading', { name: 'ورود با ایمیل' }) })
  await card.getByLabel('ایمیل').fill(email)
  await card.getByLabel('رمز عبور', { exact: true }).fill(PASSWORD)
  const started = page.waitForResponse(
    (r) => r.url().endsWith('/profile/email-login') && r.request().method() === 'POST',
  )
  await card.getByRole('button', { name: /دریافتِ کدِ ایمیلی/ }).click()
  const { devCode } = (await (await started).json()) as { devCode: string }
  await card.getByLabel(/کدِ فرستاده‌شده به/).fill(devCode)
  await card.getByRole('button', { name: /تأییدِ کد/ }).click()
  await expect(card.getByText(email)).toBeVisible()

  // ── ورود ──
  // داشبوردِ باز بی کوکی خودش به /auth می‌رود و با `goto` مسابقه می‌داد (net::ERR_ABORTED در CI)؛ اول بسته می‌شود
  await page.goto('about:blank')
  await page.context().clearCookies()
  await page.goto('/auth')
  await page.getByRole('button', { name: 'ورود با ایمیل' }).filter({ visible: true }).click()
  await page.getByLabel('ایمیل').filter({ visible: true }).fill(email)
  await page.getByLabel('رمز عبور', { exact: true }).filter({ visible: true }).fill(PASSWORD)
  await solvePuzzle(page)

  const first = page.waitForResponse((r) => r.url().endsWith('/login/email'))
  await page.getByRole('button', { name: 'دریافت کد ایمیلی' }).filter({ visible: true }).click()
  const { dev_code: code } = (await (await first).json()) as { dev_code: string }

  await expect(page.getByTestId('email-code-step').filter({ visible: true })).toContainText(email)
  await expect(page).toHaveURL(/\/auth\?method=email$/)
  await page.getByLabel('رقم 1 کد').filter({ visible: true }).click()
  await page.keyboard.type(code)
  await page.waitForURL(/\/dashboard/)
})
