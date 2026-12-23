import { expect, test, type Browser, type Page } from '@playwright/test'

/**
 * ارتباط با اعضا در مرورگرِ واقعی — ۱۴/۵ (سندِ مدیر ۷ و ۸، سندِ واحد ۱۹–۲۸).
 *
 * قواعدِ دسترسی و نتیجه‌ی هر ردیف در PHPUnit سنجیده می‌شوند (`CommunityContactsTest`)؛ این‌جا فقط این‌که صفحه‌ها باز
 * می‌شوند و همان را نشان می‌دهند: دفترچه با لینکِ تماس، حریمِ ساکنان، صفحه‌ی مدیران، دعوتِ چندشماره با نتیجه‌ی هر شماره،
 * و این‌که در چاپ فقط پوسترِ QR می‌ماند.
 *
 * پیش‌نیاز: `DemoSeeder` (مدیر 09120000000؛ مستأجرِ واحدِ ۴: 09122222204).
 */

const MANAGER = '09120000000'
const TENANT = '09122222204'

async function signedIn(browser: Browser, phone: string): Promise<Page> {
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

test('دفترچه، مدیران، دعوتِ چندشماره و طرحِ چاپی', async ({ browser }, testInfo) => {
  test.setTimeout(150_000)
  const name = `نگهبان ${testInfo.project.name}`
  const manager = await signedIn(browser, MANAGER)

  await manager.goto('/phone-book')
  await expect(manager.getByRole('heading', { name: 'دفترچه تلفن' })).toBeVisible()
  await manager.getByRole('button', { name: 'اضافه کردن شماره تماس' }).click()
  const form = manager.getByRole('dialog')
  await form.getByLabel('نام و نام خانوادگی').fill(name)
  await form.getByLabel('شماره تماس').fill('۰۲۱۸۸۸۸۳۳۳۳')
  await form.getByLabel('سمت').fill('آسانسورچی')
  await form.getByRole('button', { name: 'ذخیره' }).click()
  await expect(form).toBeHidden()
  await manager.getByPlaceholder(/نام، شماره/).fill(name)
  await expect(manager.locator('a[href="tel:02188883333"]').first()).toBeVisible()

  // واحد شماره‌ی دستیِ مدیر را نمی‌بیند، ولی مدیر را می‌بیند و دفترِ خودش را دارد (۱۶/۶)
  const tenant = await signedIn(browser, TENANT)
  await tenant.goto('/phone-book')
  await expect(tenant.getByRole('heading', { name: 'دفترچه تلفن' })).toBeVisible()
  await expect(tenant.getByRole('cell', { name: /مدیر/ }).first()).toBeVisible()
  await expect(tenant.getByText(name)).toHaveCount(0)
  await expect(tenant.getByRole('button', { name: 'اضافه کردن شماره تماس' })).toBeVisible()

  // صفحه‌ی مدیران، از منوی ساکن
  await tenant.getByRole('link', { name: 'مدیران مجتمع' }).first().click()
  await expect(tenant).toHaveURL(/\/community-managers$/)
  await expect(tenant.getByText('مدیر اصلی').first()).toBeVisible()
  await expect(tenant.getByText('همه‌ی کارهای مدیریت مجتمع با اوست.').first()).toBeVisible()

  // ── جدولِ ساکنین و نمای کلیِ یک نفر ──

  await manager.goto('/residents')
  await expect(manager.getByRole('table')).toBeVisible()
  await manager.getByRole('link', { name: 'نمای کلی' }).first().click()
  await expect(manager).toHaveURL(/\/residents\/\d+$/)
  await expect(manager.getByRole('button', { name: 'اطلاعات ثبت شده' })).toBeVisible()

  // ── دعوت به چند شماره ──

  await manager.goto('/invitations/send')
  await manager.getByLabel('به چند نفر دعوت می‌فرستید؟').fill('2')
  await manager.getByRole('button', { name: 'تأیید', exact: true }).click()
  await manager
    .getByLabel(/موبایل نفر/)
    .first()
    .fill('09127770101')
  await manager
    .getByLabel(/موبایل نفر/)
    .nth(1)
    .fill('12345')
  await manager.getByRole('button', { name: 'ارسال دعوت', exact: true }).click()
  await expect(manager.getByRole('alert').filter({ hasText: 'یازده رقم' })).toBeVisible()
  await manager
    .getByLabel(/موبایل نفر/)
    .nth(1)
    .fill('')
  await manager.getByRole('button', { name: 'ارسال دعوت', exact: true }).click()
  await expect(manager.getByText(/دعوت ساخته شد/).first()).toBeVisible()

  // ── لینکِ مستقیم: ساخته می‌شود و مهمان را با نامِ مجتمع به ثبت‌نام می‌برد ──

  await manager.goto('/invitations/link')
  await expect(manager.getByRole('note').filter({ hasText: 'نچسبانید' })).toBeVisible()
  const makeLink = manager.getByRole('button', { name: 'ساخت لینک دعوت' })
  const field = manager.getByRole('textbox', { name: 'لینک دعوت' })
  await expect(makeLink.or(field)).toBeVisible()
  if (await makeLink.isVisible()) await makeLink.click()
  await expect(field).toHaveValue(/\/join#[A-Za-z0-9_-]{22}$/)
  const guest = await (await browser.newContext()).newPage()
  await guest.goto(await field.inputValue())
  await expect(guest).toHaveURL(/\/auth\?tab=register$/)
  await expect(guest.getByText(/^برای پیوستن به «/).filter({ visible: true })).toBeVisible()

  // ── طرحِ چاپی: در چاپ فقط پوستر ──

  await manager.goto('/invitations/qr')
  const create = manager.getByRole('button', { name: 'ساخت QR کد' })
  const poster = manager.locator('.print-poster')
  await expect(create.or(poster)).toBeVisible()
  if (await create.isVisible()) await create.click()
  await expect(poster.getByRole('img')).toBeVisible()
  await expect(manager.getByRole('banner')).toBeVisible()
  const saved = manager.waitForEvent('download')
  await manager.getByRole('button', { name: 'دانلود PDF' }).click()
  expect((await saved).suggestedFilename()).toMatch(/\.pdf$/)

  await manager.emulateMedia({ media: 'print' })
  await expect(poster.getByRole('img')).toBeVisible()
  await expect(manager.getByRole('banner')).toBeHidden()
  await expect(manager.getByRole('button', { name: 'چاپ' })).toBeHidden()
})
