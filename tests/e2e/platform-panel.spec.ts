import { expect, test, type Page } from '@playwright/test'

/**
 * پنلِ سوپر ادمین در مرورگرِ واقعی — ۱۴/۹ (سند ۵–۱۹، ۳۱–۳۳، ۳۸–۴۲).
 *
 * قواعد در PHPUnit سنجیده می‌شوند (`PlatformPanelTest`)؛ این‌جا صفحه‌ها باز می‌شوند و مسیرِ سوپر ادمین کار می‌کند: نمای کلی با بازه، جست‌وجوی مجتمع و جزئیات، جزئیاتِ حساب، گزارش و رویدادها.
 * پیش‌نیاز: سوپر ادمینِ دمو و `E2eSeeder::DOCUMENTS`.
 */

async function signIn(page: Page) {
  await page.goto('/auth')
  const status = await page.evaluate(async () => {
    await fetch('/api/csrf-token', { credentials: 'include' })
    const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '')
    const res = await fetch('/api/admin/login', {
      method: 'POST',
      credentials: 'include',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-XSRF-TOKEN': xsrf,
      },
      body: JSON.stringify({ username: 'sakena.admin', password: 'password' }),
    })
    return res.status
  })
  expect(status).toBe(200)
}

test('نمای کلی، جزئیاتِ مجتمع و حساب، گزارش و رویدادها', async ({ page }) => {
  test.setTimeout(120_000)
  const errors: string[] = []
  page.on('pageerror', (error) => errors.push(error.message))
  await signIn(page)

  // ── نمای کلی: بیست کارت با تعریف؛ بازه درخواستِ تازه می‌زند ──
  await page.goto('/dashboard')
  const cards = page.getByRole('list', { name: 'شاخص‌ها' }).getByRole('listitem')
  await expect(cards).toHaveCount(20)
  const refreshed = page.waitForResponse((r) => r.url().includes('/system/overview?range=7d'))
  await page.getByRole('button', { name: '۷ روز' }).click()
  expect((await refreshed).status()).toBe(200)
  await expect(page.locator('[data-card="users_active"]')).toContainText('۳۰ روزِ اخیر')

  // ── مجتمع‌ها: جست‌وجو و جزئیات ──
  await page.goto('/system/complexes')
  await page.getByLabel('جست‌وجوی مجتمع').fill('مجتمع اسناد')
  await page.getByRole('link', { name: 'مجتمع اسناد سرتاسری' }).first().click()
  await expect(page).toHaveURL(/\/system\/complexes\/\d+$/)
  await expect(page.getByRole('heading', { name: 'مجتمع اسناد سرتاسری' })).toBeVisible()
  await expect(page.getByRole('list', { name: 'مدیران' })).toContainText('اسناد مدیر')
  await expect(page.getByRole('list', { name: 'واحدها' })).toContainText('واحد 71')

  // ── جزئیاتِ حساب از روی مدیر ──
  await page.getByRole('list', { name: 'مدیران' }).getByRole('link').first().click()
  await expect(page).toHaveURL(/\/system\/members\/\d+$/)
  await expect(page.getByRole('list', { name: 'عضویت‌ها' })).toContainText('مجتمع اسناد سرتاسری')
  await expect(page.getByText('password')).toHaveCount(0)

  // ── گزارش: «اندازه‌گیری نشده» به‌جای عددِ ساختگی، و پیوندِ خروجی ──
  await page.goto('/system/stats')
  await expect(page.getByText('بازدیدکننده یکتا')).toBeVisible()
  await expect(page.getByText('اندازه‌گیری نشده').first()).toBeVisible()
  await expect(page.getByRole('link', { name: 'خروجی Excel' })).toHaveAttribute(
    'href',
    /format=xlsx/,
  )

  // ── مرکزِ رویدادها ──
  await page.goto('/system/events')
  await expect(page.getByRole('heading', { name: 'مرکز رویدادها' })).toBeVisible()
  await page.getByLabel('اهمیت').selectOption('critical')
  await page.getByLabel('اهمیت').selectOption('')

  expect(errors, 'خطای JavaScript').toEqual([])
})
