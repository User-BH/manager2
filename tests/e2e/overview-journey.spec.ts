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

test('مدیرِ مسکونی سیزده کارت می‌بیند و کارت به همان صفحه می‌برد', async ({ browser }) => {
  const page = await signedIn(browser, MANAGER)
  await page.goto('/dashboard')

  const overview = page.getByRole('region', { name: 'نمای کلی' })
  // ۱۶/۱: صندوق بازنشسته و هزینه/درآمد مالِ تجاری است — مسکونی سیزده کارت (`DashboardOverviewTest`)
  await expect(overview.getByRole('article')).toHaveCount(13)
  await expect(overview.getByRole('heading', { name: 'بررسی پرداخت‌ها' })).toBeVisible()
  await expect(overview.getByText('سهمیه‌ی پیامک')).toBeVisible()

  await overview.getByRole('link', { name: 'بررسی پرداخت‌ها' }).click()
  await expect(page).toHaveURL(/\/payments$/)

  await page.context().close()
})

test('واحد: منوی شش‌بخشیِ سند، کارت‌های بی کیف، اطلاعات واحد و بکاپ', async ({ browser }) => {
  const page = await signedIn(browser, TENANT)
  await page.goto('/dashboard')

  const overview = page.getByRole('region', { name: 'نمای کلی' })
  await expect(overview.getByRole('heading', { name: 'صورت‌حساب‌ها' })).toBeVisible({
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
  await expect(page).toHaveURL(/\/units\/\d+\/information$/)

  await page.goto('/unit-export')
  await expect(page.getByText(/چه چیزی نمی‌آید/)).toBeVisible()
  await expect(page.getByText(/پیام‌های پیام‌رسان/)).toBeVisible()
  await expect(page.getByText(/Backup نیست/)).toBeVisible()
  await expect(page.getByText(/لینکِ دانلود ۷ روز/)).toBeVisible()
  await expect(page.getByRole('button', { name: 'ساختِ خروجی' })).toBeEnabled()

  await page.context().close()
})
