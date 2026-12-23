import { expect, type Browser, type Locator, type Page } from '@playwright/test'

/** داشبوردِ یک حساب در زمینه‌ی مرورگرِ خودش */
export async function signedIn(browser: Browser, phone: string): Promise<Page> {
  const page = await (await browser.newContext()).newPage()
  await page.goto('/auth')

  const status = await page.evaluate(async (number) => {
    await fetch('/api/csrf-token', { credentials: 'include' })
    const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '')
    const send = (url: string, data: object) =>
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
    const res = await send('/api/login', { phone: number }).then(async (r) =>
      r.ok
        ? send('/api/login/verify', { code: ((await r.json()) as { dev_code: string }).dev_code })
        : r,
    )
    return res.status
  }, phone)

  expect(status).toBe(200)
  return page
}

/** تأییدِ دوباره‌ی هویت پیش از دادن و گرفتنِ اختیار، با رمزِ «ورود با ایمیل»؛ در تأییدِ تازه (چند ثانیه) پنجره نمی‌آید */
export async function confirmed(page: Page, done: Locator) {
  const byPassword = page.getByRole('button', { name: /تأیید با رمزِ ورود با ایمیل/ })
  await expect(byPassword.or(done).first()).toBeVisible()
  if (await byPassword.isVisible()) {
    await byPassword.click()
    await page.getByLabel('رمز عبور').fill('password')
    await page.getByRole('button', { name: 'تأیید', exact: true }).click()
  }
  await expect(done.first()).toBeVisible()
}

/** آخرین روزِ ماهِ بعد در تقویمِ شمسی؛ تقویم تایپ نمی‌پذیرد */
export async function pickDate(page: Page, label: string) {
  await page.getByLabel(label).click()
  await page
    .locator('.rmdp-arrow-container.rmdp-right, .rmdp-arrow-container.rmdp-left')
    .last()
    .click()
  await page
    .locator(
      '.rmdp-day-picker .rmdp-day:not(.rmdp-disabled):not(.rmdp-day-hidden):not(.rmdp-deactive)',
    )
    .last()
    .click()
  await expect(page.getByLabel(label)).not.toHaveValue('')
}

/**
 * خطاهای JavaScript ِ صفحه، بی یک هشدارِ دروغین: WebKit درخواستِ XHR ِ **لغوشده با ناوبری** را «… due to access control checks»
 * می‌نویسد و Playwright آن را `pageerror` می‌شمارد. نشانیِ این آزمون‌ها با API یکی است، پس چنین خطایی هرگز CORS ِ واقعی نیست.
 */
export function pageErrors(page: Page): string[] {
  const errors: string[] = []
  page.on('pageerror', ({ message }) => {
    if (!message.endsWith('due to access control checks.')) errors.push(message)
  })
  return errors
}
