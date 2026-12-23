import { expect, test, type Page } from '@playwright/test'
import { signedIn } from './accounts'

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
  const cards = page.locator('[data-card]')
  await expect(cards).toHaveCount(20)
  const refreshed = page.waitForResponse((r) => r.url().includes('/system/overview?range=7d'))
  await page.getByRole('button', { name: '۷ روز' }).click()
  expect((await refreshed).status()).toBe(200)
  await expect(page.locator('[data-card="users_active"]')).toContainText('۳۰ روزِ اخیر')

  // ── «تنظیمات داشبورد»: پنهان‌کردنِ یک کارت در نمای کلی دیده می‌شود، و برگرداندنش هم ──
  for (const visible of [false, true]) {
    await page.goto('/settings/dashboard')
    await page.getByRole('checkbox', { name: 'کلِ واحدها' }).setChecked(visible)
    const stored = page.waitForResponse(
      (r) => r.url().endsWith('/dashboard/preferences') && r.request().method() === 'PUT',
    )
    await page.getByRole('button', { name: 'ذخیره تنظیمات' }).click()
    expect((await stored).status()).toBe(200)
    // ذخیره `/me` و تنظیمات را تازه می‌کند؛ رفتن وسطِ آن در WebKit خطای «access control» می‌نویسد
    await page.waitForLoadState('networkidle')
    await page.goto('/dashboard')
    await expect(page.locator('[data-card="users_total"]')).toBeVisible()
    await expect(page.locator('[data-card="units_total"]')).toHaveCount(visible ? 1 : 0)
  }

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

test('قیمتِ تازه به خریدار می‌رسد و خریدش در «خریدها» جمع می‌شود', async ({ page, browser }) => {
  test.slow()
  const errors: string[] = []
  page.on('pageerror', (error) => errors.push(error.message))
  await signIn(page)

  // ── «تنظیمات حساب»: قیمتِ هر واحدِ پیشرفته‌ی تجاری. تلاشِ دوباره عددِ دیگری می‌نویسد تا فرم واقعاً عوض شود ──
  await page.goto('/system/plans')
  const commercial = page
    .locator('section')
    .filter({ has: page.getByRole('heading', { name: 'قیمت هر واحد — تجاری' }) })
  const field = commercial.getByLabel('پیشرفته')
  const price = (await field.inputValue()) === '210000' ? 220_000 : 210_000
  const faPrice = price === 210_000 ? '۲۱۰,۰۰۰' : '۲۲۰,۰۰۰'
  await field.fill(String(price))
  await expect(commercial.getByText(`${faPrice} تومان`)).toBeVisible()
  const saved = page.waitForResponse(
    (r) => r.url().endsWith('/system/pricing') && r.request().method() === 'PUT' && r.ok(),
  )
  await page.getByRole('button', { name: 'ذخیره‌ی قیمت‌ها' }).click()
  // تأییدِ دوباره‌ی هویت، اگر از عمرِ ورود گذشته باشد
  const password = page.getByRole('dialog').getByLabel('رمز عبور')
  await Promise.race([saved, password.waitFor().catch(() => undefined)])
  if (await password.isVisible()) {
    await password.fill('password')
    await page.getByRole('button', { name: 'تأیید', exact: true }).click()
  }
  await saved

  // ── مدیرِ مجتمعِ تجاری همان قیمت را می‌بیند و با همان می‌خرد ──
  const manager = await signedIn(browser, '09120000151')
  await manager.goto('/account')
  await manager.getByRole('button', { name: 'تمدیدِ پلنِ فعلی' }).click()
  await manager.getByRole('button', { name: /^اشتراکِ ۱ ماهه/ }).click()
  await manager.getByRole('button', { name: 'پرداخت', exact: true }).click()
  await manager.waitForURL(/\/account\?checkout=/, { timeout: 20_000 })
  expect(new URL(manager.url()).searchParams.get('checkout')).toBe('success')
  await manager.context().close()

  // ── «خریدها»: همان خرید در ماهِ جاری، در سال، و با جست‌وجو؛ بی دکمه‌ی پاک‌کردن ──
  await page.goto('/system/purchases')
  await expect(page.getByRole('heading', { name: 'خریدها', exact: true })).toBeVisible()
  await page.getByPlaceholder(/نام یا موبایل خریدار/).fill('09120000151')
  const row = page.getByRole('listitem').filter({ hasText: 'تمدید · مجتمع اسناد سرتاسری' }).first()
  await expect(row).toContainText('موفق')
  await expect(row).toContainText('پیشرفته')
  await expect(row).toContainText('تجاری')
  // دو واحدِ ثبت‌شده × قیمتِ تازه × یک ماه
  await expect(row).toContainText(price === 210_000 ? '۴۲۰,۰۰۰ تومان' : '۴۴۰,۰۰۰ تومان')
  await page.getByRole('button', { name: /^کل سال/ }).click()
  await expect(page.getByText(/^جمع خرید سال/)).toBeVisible()
  await expect(page.getByRole('main').getByRole('button', { name: /حذف|پاک/ })).toHaveCount(0)

  expect(errors, 'خطای JavaScript').toEqual([])
})
