import { expect, test, type Page } from '@playwright/test'
import { signedIn, pageErrors } from './accounts'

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

test('نمای کلی، جزئیات مجتمع و حساب، گزارش و رویدادها', async ({ page }) => {
  test.setTimeout(120_000)
  const errors = pageErrors(page)
  await signIn(page)

  // ── نمای کلی: کارت‌های پیش‌فرض («جزئیات ۳»)؛ بازه درخواستِ تازه می‌زند ──
  await page.goto('/dashboard')
  const cards = page.locator('[data-card]')
  await expect(cards).toHaveCount(9)
  const refreshed = page.waitForResponse((r) => r.url().includes('/system/overview?range=7d'))
  await page.getByRole('button', { name: '۷ روز' }).click()
  expect((await refreshed).status()).toBe(200)

  // ── «تنظیمات داشبورد»: آوردنِ یک کارت در نمای کلی دیده می‌شود، و پنهان‌کردنش هم؛ آخرش همان پیش‌فرض است تا تلاشِ دوباره هم ۹ کارت ببیند ──
  for (const visible of [true, false]) {
    await page.goto('/settings/dashboard')
    await page.getByRole('checkbox', { name: 'کل واحدها' }).setChecked(visible)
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
  await page.getByPlaceholder(/نام مجتمع/).fill('مجتمع اسناد')
  await page.getByRole('link', { name: 'نمای کلی مجتمع اسناد سرتاسری' }).click()
  await expect(page).toHaveURL(/\/system\/complexes\/\d+$/)
  await expect(page.getByRole('heading', { name: 'مجتمع اسناد سرتاسری' })).toBeVisible()

  // ── دو کارتِ «نمای کلی»: فرمِ مدیر فقط خواندنی است و واحدها با سمتشان می‌آیند («جزئیات ۷»، بندِ ۲) ──
  await page.getByRole('link', { name: /^اطلاعات مجتمع/ }).click()
  await expect(page).toHaveURL(/\/information$/)
  await expect(page.getByLabel('شهر')).toBeVisible()
  await expect(page.getByRole('button', { name: /ذخیره/ })).toHaveCount(0)
  await page.getByRole('link', { name: 'بازگشت' }).click()
  await page.getByRole('link', { name: /^اطلاعات واحدها/ }).click()
  await expect(page).toHaveURL(/\/people$/)
  await expect(page.getByRole('row').filter({ hasText: 'اسناد مدیر' })).toContainText('مدیر')
  await expect(page.getByRole('row').filter({ hasText: '۷۱' }).first()).toBeVisible()

  // ── کاربران: مشخصات و مجتمع‌ها؛ از رمز فقط «ثبت شده / نشده» (بندِ ۳) ──
  await page.goto('/system/members')
  await page.getByPlaceholder(/نام یا شماره موبایل/).fill('09120000151')
  await expect(page.getByRole('link', { name: /^نمای کلی/ })).toHaveCount(1)
  await page.getByRole('link', { name: /^نمای کلی/ }).click()
  await expect(page).toHaveURL(/\/system\/members\/\d+$/)
  await expect(page.getByRole('cell', { name: /مجتمع اسناد سرتاسری/ })).toBeVisible()
  await expect(page.getByLabel('رمز عبور')).toHaveValue(/^ثبت (شده|نشده)$/)

  // ── «تنظیمات حساب»: هر مجتمع دکمه‌ی فعال‌سازیِ دستیِ خودش را دارد (بندِ ۱) ──
  await page.goto('/system/plans')
  const manual = page.getByRole('region', { name: 'فعال‌سازی دستی پلن برای یک مجتمع' })
  await manual.getByRole('textbox').first().fill('مجتمع اسناد')
  await manual.getByRole('button', { name: 'فعال‌سازی دستی پلن مجتمع اسناد سرتاسری' }).click()
  await expect(page.getByRole('dialog').getByLabel('پلن')).toBeVisible()
  await expect(page.getByRole('dialog').getByLabel('مدت')).toBeVisible()
  await page.keyboard.press('Escape')

  // ── گزارش: هر عدد واقعی است (بازدیدِ همین اجرا هم شمرده شده؛ «جزئیات ۷»، بندِ ۶)، و پیوندِ خروجی ──
  await page.goto('/system/stats')
  await expect(page.getByText('بازدیدکننده یکتا')).toBeVisible()
  await expect(page.getByRole('region', { name: 'بازدید در بازه' })).toContainText(
    /بازدید صفحه\s*[۱-۹]/,
  )
  await expect(page.getByText('اندازه‌گیری نشده')).toHaveCount(0)
  await expect(page.getByRole('link', { name: 'خروجی Excel' })).toHaveAttribute(
    'href',
    /format=xlsx/,
  )

  // ── «اعلان‌ها» ِ سوپر ادمین: «همه را خواندم» شمارِ زنگوله را هم صفر می‌کند (بندهای ۴ و ۸) ──
  await page.goto('/system/events')
  await expect(page.getByRole('heading', { name: 'اعلان‌ها', level: 1 })).toBeVisible()
  await page.getByRole('button', { name: 'همه را خواندم' }).click()
  await expect(
    page.getByRole('banner').getByRole('button', { name: /اعلان خوانده‌نشده/ }),
  ).toHaveCount(0)

  expect(errors, 'خطای JavaScript').toEqual([])
})

test('قیمت جدید به خریدار می‌رسد و خریدش در «خریدها» جمع می‌شود', async ({ page, browser }) => {
  test.slow()
  const errors = pageErrors(page)
  await signIn(page)

  // ── «تنظیمات حساب»: قیمتِ هر واحدِ پیشرفته‌ی تجاری. تلاشِ دوباره عددِ دیگری می‌نویسد تا فرم واقعاً عوض شود ──
  await page.goto('/system/plans')
  const commercial = page
    .locator('section')
    .filter({ has: page.getByRole('heading', { name: 'قیمت هر واحد — تجاری' }) })
  const field = commercial.getByLabel('پیشرفته')
  const price = (await field.inputValue()) === '2100000' ? 2_200_000 : 2_100_000
  const faPrice = price === 2_100_000 ? '۲,۱۰۰,۰۰۰' : '۲,۲۰۰,۰۰۰'
  await field.fill(String(price))
  await expect(commercial.getByText(`${faPrice} ریال`)).toBeVisible()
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
  await manager.getByRole('button', { name: 'تمدید پلن فعلی' }).click()
  await manager.getByRole('button', { name: /^اشتراک ۱ ماهه/ }).click()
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
  await expect(row).toContainText(price === 2_100_000 ? '۴,۲۰۰,۰۰۰ ریال' : '۴,۴۰۰,۰۰۰ ریال')
  await page.getByRole('button', { name: /^کل سال/ }).click()
  await expect(page.getByText(/^جمع خرید سال/)).toBeVisible()
  await expect(page.getByRole('main').getByRole('button', { name: /حذف|پاک/ })).toHaveCount(0)

  expect(errors, 'خطای JavaScript').toEqual([])
})
