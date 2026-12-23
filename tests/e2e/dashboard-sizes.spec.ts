import { expect, test, type Page } from '@playwright/test'
import { signedIn } from './accounts'

/**
 * همه‌ی صفحه‌های منوی هر پنج داشبورد در شش اندازه — ۱۶/۱۳ (فایلِ اجرایی، بندِ ۶۶).
 *
 * مسیرها از منوی واقعیِ هر نقش خوانده می‌شوند، پس صفحه‌ی تازه خودبه‌خود زیرِ همین آزمون است. سنجه: هیچ عنصری از لبه‌ی صفحه
 * بیرون نزند مگر درونِ قابی که خودش اسکرول می‌شود (جدولِ پهن)، راست‌به‌چپ باشد و خطای جاوااسکریپت ندهد.
 *
 * 🔴 `scrollWidth` ِ سند این‌جا کور است: پوسته‌ی داشبورد `overflow-hidden` دارد و محتوای پهن را می‌بُرد، نه اینکه صفحه را
 * اسکرول‌پذیر کند. نسخه‌ی اول با `main{min-width:700px}` هم سبز ماند؛ برای همین خودِ عناصر اندازه گرفته می‌شوند.
 * چیدمان به موتور بستگی کمی دارد و
 * این گشت سنگین است؛ فقط در Chromium اجرا می‌شود و صفحه‌های عمومی در هر سه موتور سنجیده می‌شوند (`responsive.spec.ts`).
 */
const SIZES = [
  { name: 'موبایل کوچک', width: 320, height: 640 },
  { name: 'موبایل بزرگ', width: 430, height: 932 },
  { name: 'تبلت', width: 768, height: 1024 },
  { name: 'لپ‌تاپ', width: 1280, height: 800 },
  { name: 'دسکتاپ', width: 1536, height: 864 },
  { name: 'نمایشگر بزرگ', width: 2560, height: 1440 },
]

async function admin(page: Page) {
  await page.goto('/auth')
  const status = await page.evaluate(async () => {
    await fetch('/api/csrf-token', { credentials: 'include' })
    const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '')
    const answer = await fetch('/api/admin/login', {
      method: 'POST',
      credentials: 'include',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-XSRF-TOKEN': xsrf,
      },
      body: JSON.stringify({ username: 'sakena.admin', password: 'password' }),
    })
    return answer.status
  })
  expect(status).toBe(200)
}

async function inspect(page: Page, minimum: number) {
  const errors: string[] = []
  page.on('pageerror', (error) => errors.push(`${page.url()}: ${error.message}`))
  await page.setViewportSize({ width: 1536, height: 864 })
  await page.goto('/dashboard')
  await expect(page.locator('aside a[href^="/"], nav a[href^="/"]').first()).toBeVisible()
  const paths = await page
    .locator('aside a[href^="/"], nav a[href^="/"]')
    .evaluateAll((links) => [...new Set(links.map((a) => a.getAttribute('href') ?? ''))])
  expect(paths.length, 'منو خوانده نشد').toBeGreaterThanOrEqual(minimum)

  const broken: string[] = []
  for (const path of paths) {
    await page.goto(path)
    await page.waitForLoadState('networkidle')
    for (const size of SIZES) {
      await page.setViewportSize({ width: size.width, height: size.height })
      // چیدمانِ تازه (و کشویی‌شدنِ منو) پیش از اندازه‌گیری
      await page.waitForTimeout(60)
      const state = await page.evaluate(() => {
        const wide = document.documentElement.clientWidth
        const main = document.querySelector('main')
        const contained = (element: Element) => {
          for (let box = element.parentElement; box && box !== main; box = box.parentElement)
            if (getComputedStyle(box).overflowX !== 'visible') return true
          return false
        }
        const outside = main
          ? [main, ...main.querySelectorAll('*')].filter((element) => {
              const rect = element.getBoundingClientRect()
              if (rect.width < 2 || rect.height < 2) return false
              return (rect.right > wide + 1 || rect.left < -1) && !contained(element)
            })
          : []
        return {
          missing: !main,
          outside: outside
            .slice(0, 2)
            .map(
              (e) => `${e.tagName.toLowerCase()} «${(e.textContent ?? '').trim().slice(0, 30)}»`,
            ),
          rtl: getComputedStyle(document.documentElement).direction === 'rtl',
        }
      })
      if (state.missing) broken.push(`${path}: بدنه‌ی صفحه نیامد`)
      if (state.outside.length > 0)
        broken.push(`${path} در ${size.name} (${size.width}): ${state.outside.join('، ')}`)
      if (!state.rtl) broken.push(`${path}: راست‌به‌چپ نیست`)
    }
  }
  expect(broken, 'بیرون‌زدن از لبه‌ی صفحه').toEqual([])
  expect(errors, 'خطای JavaScript').toEqual([])
}

test.describe('داشبوردها در شش اندازه', () => {
  test.skip(({ browserName }) => browserName !== 'chromium', 'گشتِ چیدمان فقط در Chromium')
  test.beforeEach(() => {
    test.setTimeout(300_000)
  })

  const DASHBOARDS = [
    { name: 'مدیرِ مسکونی', phone: '09120000191', minimum: 15 },
    { name: 'واحدِ مسکونی', phone: '09120000194', minimum: 12 },
    { name: 'مدیرِ تجاری', phone: '09120000151', minimum: 20 },
    { name: 'واحدِ تجاری', phone: '09120000152', minimum: 12 },
  ]
  for (const { name, phone, minimum } of DASHBOARDS) {
    test(name, async ({ browser }) => {
      const page = await signedIn(browser, phone)
      await inspect(page, minimum)
      await page.context().close()
    })
  }

  test('سوپر ادمین', async ({ page }) => {
    await admin(page)
    await inspect(page, 18)
  })
})
