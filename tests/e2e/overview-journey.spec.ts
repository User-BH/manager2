import { expect, test, type Browser, type Page } from '@playwright/test'

/**
 * نمای کلیِ مدیر و واحد و بسته‌ی خروجی در مرورگرِ واقعی — ۱۴/۱۱ (سندِ مدیر ۳، سندِ واحد ۶، ۹، ۱۱۴–۱۱۹).
 *
 * قواعدِ مجوز، پلن و محتوای بسته در PHPUnit سنجیده می‌شوند (`DashboardOverviewTest`). این‌جا کارت کلیک می‌شود، منوی
 * واحد چهار گروه دارد و راهِ ساختنِ خروجی از رابط باز است. پیش‌نیاز: `DemoSeeder`.
 */

const MANAGER = '09120000000'
const TENANT = '09122222204'

async function signedIn(browser: Browser, phone: string): Promise<Page> {
  const page = await (
    await browser.newContext({ viewport: { width: 1280, height: 900 } })
  ).newPage()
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

test('مدیر مسکونی چینش پیش‌فرض را می‌بیند و کارت به همان صفحه می‌برد', async ({ browser }) => {
  const page = await signedIn(browser, MANAGER)
  await page.goto('/dashboard')

  const overview = page.getByRole('region', { name: 'نمای کلی' })
  // ۱۶/۵: و ۱۶/۱۰ (شکایات و مشاعات): از پانزده کارتِ مسکونی ده‌تا پیش‌فرض دیده می‌شوند؛ بقیه در «تنظیمات داشبورد» (`DashboardWidgets`)
  await expect(overview.locator('article[data-state]')).toHaveCount(10)
  await expect(overview.getByRole('heading', { name: 'بررسی پرداخت‌ها' })).toBeVisible()
  await expect(overview.getByText('سهمیه‌ی پیامک')).toHaveCount(0)

  await overview.getByRole('link', { name: 'بررسی پرداخت‌ها' }).click()
  await expect(page).toHaveURL(/\/payments$/)

  await page.context().close()
})

test('واحد: منوی شش‌بخشی سند، کارت‌های بدون کیف، اطلاعات واحد و بکاپ', async ({ browser }) => {
  const page = await signedIn(browser, TENANT)
  await page.goto('/dashboard')

  const overview = page.getByRole('region', { name: 'نمای کلی' })
  await expect(overview.getByRole('heading', { name: 'صورت‌حساب‌ها', exact: true })).toBeVisible({
    timeout: 15_000,
  })
  await expect(overview.getByRole('heading', { name: 'نگهبانی' })).toBeVisible()
  await expect(overview.getByText(/کیف/)).toHaveCount(0)

  const menu = page.getByRole('navigation').first()
  // منوی سندِ «مسکونی - واحد» (۱۶/۱، `DashboardMenu`)
  await expect(menu.getByRole('link', { name: 'بکاپ واحد' })).toBeVisible()
  await expect(menu.getByRole('link', { name: 'اطلاعات واحد', exact: true })).toBeVisible()
  for (const title of ['نمای کلی', 'مشخصات', 'مالی', 'مدیریت', 'عمومی', 'تنظیمات']) {
    await expect(menu.getByText(title, { exact: true })).toBeVisible()
  }

  await menu.getByRole('link', { name: 'اطلاعات واحد', exact: true }).click()
  await expect(page).toHaveURL(/\/my-unit$/)
  await expect(page.getByRole('group', { name: 'اطلاعات الزامی' })).toBeVisible()

  // ۱۶/۵: «تنظیمات داشبورد» — چینش و تم ذخیره می‌شود و پس از بارگذاریِ دوباره می‌ماند
  await menu.getByRole('link', { name: 'تنظیمات داشبورد' }).click()
  await page.getByLabel('نگهبانی', { exact: true }).uncheck()
  await page
    .getByRole('radiogroup', { name: 'رنگ کل داشبورد' })
    .getByRole('radio', { name: 'آبی اقیانوس' })
    .click()
  await page.getByRole('button', { name: 'ذخیره تنظیمات' }).click()
  await expect(page.locator('html')).toHaveAttribute('data-accent', 'ocean')
  await page.goto('/dashboard')
  await expect(page.locator('html')).toHaveAttribute('data-accent', 'ocean')
  await expect(overview.getByRole('heading', { name: 'صورت‌حساب‌ها', exact: true })).toBeVisible()
  await expect(overview.getByRole('heading', { name: 'نگهبانی' })).toHaveCount(0)

  await page.goto('/unit-export')
  await expect(page.getByText(/چه چیزی نمی‌آید/)).toBeVisible()
  await expect(page.getByText(/پیام‌های پیام‌رسان/)).toBeVisible()
  await expect(page.getByText(/نسخه‌ی پشتیبان نیست/)).toBeVisible()
  await expect(page.getByText(/لینک دانلود ۷ روز/)).toBeVisible()
  await expect(page.getByRole('button', { name: 'ساخت خروجی' })).toBeEnabled()

  await page.context().close()
})
