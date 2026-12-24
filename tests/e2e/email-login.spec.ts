import { expect, test, type Locator, type Page } from '@playwright/test'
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

/**
 * تأییدِ دوباره‌ی هویت با کدِ پیامکی: پیش از ثبتِ ایمیل لازم است و اگر بارشدنِ صفحه از عمرِ تأییدِ ورود (۵ ثانیه در CI) بگذرد
 * پنجره‌اش باز می‌شود؛ در موتورِ تند نمی‌آید.
 */
async function confirmedByCode(page: Page, done: Locator) {
  const send = page.getByRole('button', { name: 'ارسال کد', exact: true })
  await expect(send.or(done).first()).toBeVisible()
  if (await send.isVisible()) {
    await send.click()
    const hint = await page.getByText(/کدِ محیطِ آزمایشی: \d+/).textContent()
    await page.getByLabel('کدِ پیامک‌شده').fill(/\d+/.exec(hint ?? '')?.[0] ?? '')
    await page.getByRole('button', { name: 'تأیید', exact: true }).click()
  }
  await expect(done).toBeVisible()
}

test('ثبتِ ایمیل با کد، و ورودِ بعدی با ایمیل + رمز + کد در همان فرم', async ({
  page,
  browser,
}, testInfo) => {
  // دو ورودِ کامل؛ WebKit ِ CI گاهی به ۳۰ ثانیه نمی‌رسد
  test.slow()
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
    (r) => r.url().endsWith('/profile/email-login') && r.request().method() === 'POST' && r.ok(),
  )
  await card.getByRole('button', { name: /دریافتِ کدِ ایمیلی/ }).click()
  await confirmedByCode(page, card.getByLabel(/کدِ فرستاده‌شده به/))
  const { devCode } = (await (await started).json()) as { devCode: string }
  await card.getByLabel(/کدِ فرستاده‌شده به/).fill(devCode)
  const confirmed = page.waitForResponse((r) => r.url().endsWith('/profile/email-login/verify'))
  await card.getByRole('button', { name: /تأییدِ کد/ }).click()
  // ایمیل در برچسبِ فیلدِ کد هم هست؛ منتظرِ آن ماندن پیش از پایانِ ثبت می‌گذشت و `about:blank` درخواست را می‌برید (CI ِ 91923e7)
  expect((await confirmed).status()).toBe(200)
  await expect(card.getByText(/^ورود با .* فعال است/)).toContainText(email)

  // ── ورود ──
  // دستگاهِ تازه، نه پاک‌کردنِ کوکی: پاسخِ دیررسِ `web-vitals` ِ داشبوردی که بسته می‌شد کوکیِ نشست را پس از پاک‌کردن
  // دوباره می‌گذاشت و `/auth` به داشبورد می‌رفت (WebKit ِ CI، 1bcc12a)
  const device = await browser.newContext()
  const visitor = await device.newPage()
  await visitor.goto('/auth')
  await visitor.getByRole('button', { name: 'ورود با ایمیل' }).filter({ visible: true }).click()
  await visitor.getByLabel('ایمیل').filter({ visible: true }).fill(email)
  await visitor.getByLabel('رمز عبور', { exact: true }).filter({ visible: true }).fill(PASSWORD)
  await solvePuzzle(visitor)

  const first = visitor.waitForResponse((r) => r.url().endsWith('/login/email'))
  await visitor.getByRole('button', { name: 'دریافت کد ایمیلی' }).filter({ visible: true }).click()
  const { dev_code: code } = (await (await first).json()) as { dev_code: string }

  await expect(visitor.getByTestId('email-code-step').filter({ visible: true })).toContainText(
    email,
  )
  await expect(visitor).toHaveURL(/\/auth\?method=email$/)
  await visitor.getByLabel('رقم 1 کد').filter({ visible: true }).click()
  await visitor.keyboard.type(code)
  await visitor.waitForURL(/\/dashboard/)
  await device.close()
})
