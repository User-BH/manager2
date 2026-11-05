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
  await manager.getByRole('button', { name: 'مخاطبِ تازه' }).click()
  const form = manager.getByRole('dialog')
  await form.getByLabel('دسته').selectOption('guard')
  await form.getByLabel('نام', { exact: true }).fill(name)
  await form.getByLabel('شماره').fill('۰۲۱۸۸۸۸۳۳۳۳')
  await form.getByRole('button', { name: 'ذخیره' }).click()
  await expect(form).toBeHidden()
  await manager.getByPlaceholder(/نام، شماره/).fill(name)
  await expect(manager.locator('a[href="tel:02188883333"]').first()).toBeVisible()

  const tenant = await signedIn(browser, TENANT)
  await tenant.goto('/phone-book')
  await expect(tenant.getByRole('heading', { name: 'دفترچه تلفن' })).toBeVisible()
  await expect(tenant.getByText(name).first()).toBeVisible()
  await expect(tenant.getByRole('button', { name: 'مخاطبِ تازه' })).toHaveCount(0)
  await expect(tenant.getByRole('option', { name: 'مالک' })).toHaveCount(0)

  // صفحه‌ی مدیران، از منوی ساکن
  await tenant.getByRole('link', { name: 'مدیران مجتمع' }).first().click()
  await expect(tenant).toHaveURL(/\/community-managers$/)
  await expect(tenant.getByText('مدیرِ اصلی').first()).toBeVisible()
  await expect(tenant.getByText('همه‌ی امکاناتِ مدیریت').first()).toBeVisible()

  // ── دعوت به چند شماره: نتیجه‌ی هر شماره جدا ──

  await manager.goto('/residents')
  await manager.getByRole('button', { name: 'دعوت به چند شماره' }).click()
  const invite = manager.getByRole('dialog')
  await invite.getByRole('textbox').first().fill('09127770101 12345')
  await invite.getByRole('button', { name: 'افزودن به فهرست' }).click()
  for (const row of [1, 2]) {
    await invite.getByLabel(`واحدِ ردیف ${row}`).selectOption({ index: 1 })
  }
  await invite.getByRole('button', { name: 'ساختِ دعوت‌ها' }).click()

  await expect(invite.getByText('دعوت ساخته شد.')).toBeVisible()
  await expect(invite.getByText('شماره‌ی موبایل معتبر نیست.')).toBeVisible()
  await expect(invite.getByRole('button', { name: 'کپیِ پیوند' })).toHaveCount(1)

  // ── طرحِ چاپی: در چاپ فقط پوستر ──

  await manager.goto('/residents')
  await manager.getByRole('button', { name: 'QR ِ عضویت' }).click()
  const dialog = manager.getByRole('dialog')
  const create = dialog.getByRole('button', { name: 'ساختِ QR ِ عمومی' })
  const print = dialog.getByRole('link', { name: 'طرحِ چاپی' })
  await expect(create.or(print)).toBeVisible()
  if (await create.isVisible()) await create.click()
  await print.click()

  await expect(manager).toHaveURL(/\/residents\/join-qr\/print$/)
  const poster = manager.locator('.print-poster')
  await expect(poster.getByRole('img')).toBeVisible()
  await expect(poster.getByText('به سامانه‌ی مجتمعِ ما بپیوندید')).toBeVisible()
  await expect(manager.getByRole('banner')).toBeVisible()

  await manager.emulateMedia({ media: 'print' })
  await expect(poster.getByText('به سامانه‌ی مجتمعِ ما بپیوندید')).toBeVisible()
  await expect(poster.getByRole('img')).toBeVisible()
  await expect(manager.getByRole('banner')).toBeHidden()
  await expect(manager.getByRole('button', { name: 'چاپ' })).toBeHidden()
})
