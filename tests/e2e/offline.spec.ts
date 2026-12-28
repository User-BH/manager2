import { expect, test } from '@playwright/test'
import { signedIn } from './accounts'

/**
 * PWA در قطعیِ واقعیِ شبکه — ۱۶/۱۳ (فایلِ اجرایی، بندِ ۶۷).
 *
 * سیاستِ کش در `serviceWorkerPolicy.test.ts` و هدرها در `CachePolicyTest` سنجیده می‌شوند؛ این‌جا خودِ مرورگر: پس از گشت در
 * داشبورد و گرفتنِ یک PDF ِ خصوصی چه چیزی روی دیسک نشسته، در قطعی چه دیده می‌شود، و آیا عملِ مدیر به‌دروغ «موفق» می‌گوید.
 *
 * فقط Chromium: `setOffline` در دو موتورِ دیگر درخواستِ خودِ service worker را قطع نمی‌کند. Safari و گوشیِ واقعی سنجیده نشده‌اند
 * (`docs/NOT_VERIFIED.md`).
 */
test('داده‌ی خصوصی روی دیسک نمی‌ماند و عمل آفلاین موفق نشان داده نمی‌شود', async ({
  browser,
  browserName,
}) => {
  test.skip(browserName !== 'chromium', 'قطعی service worker فقط در Chromium شبیه‌سازی می‌شود')
  test.slow()
  // مدیرِ مجتمعِ اسناد
  const page = await signedIn(browser, '09120000151')

  await page.goto('/dashboard')
  await page.evaluate(async () => {
    await navigator.serviceWorker.ready
    if (!navigator.serviceWorker.controller)
      await new Promise((resolve) =>
        navigator.serviceWorker.addEventListener('controllerchange', resolve, { once: true }),
      )
  })
  // گشت با کنترلِ service worker، و یک فایلِ خصوصی از راهِ پیوند (پیمایش، نه fetch)
  for (const path of ['/dashboard', '/bills', '/announcements/manage']) {
    await page.goto(path)
    await page.waitForLoadState('networkidle')
  }
  const file = await page.evaluate(async () => {
    const answer = await fetch('/api/v1/units?per_page=1', {
      headers: { Accept: 'application/json' },
    })
    const { data } = (await answer.json()) as { data: { id: number }[] }
    return `/units/${data[0].id}/statement.pdf`
  })
  const download = page.waitForEvent('download')
  await page.evaluate((href) => {
    const link = Object.assign(document.createElement('a'), { href, download: 'statement.pdf' })
    document.body.append(link)
    link.click()
  }, file)
  expect((await (await download).createReadStream()).readable).toBe(true)

  const stored = await page.evaluate(async () => {
    const urls: string[] = []
    for (const name of await caches.keys())
      for (const request of await (await caches.open(name)).keys())
        urls.push(new URL(request.url).pathname)
    return urls
  })
  expect(stored).toContain('/bills')
  const open = /^\/api\/(v1\/)?(features|site-settings|ads|support\/starters)$/
  expect(
    stored.filter(
      (url) => (url.startsWith('/api/') && !open.test(url)) || /\.(pdf|xlsx)$/.test(url),
    ),
    'داده‌ی خصوصی در کش مرورگر',
  ).toEqual([])

  // ── قطعی: وضعیت گفته می‌شود و انتشارِ اطلاعیه نه موفق نشان داده می‌شود نه در صف می‌ماند ──
  await page.getByRole('link', { name: 'ایجاد', exact: true }).click()
  const form = page.locator('form').filter({ has: page.getByLabel('عنوان') })
  await form.getByLabel('عنوان').fill('اطلاعیه‌ی آفلاین')
  await form.getByLabel(/متن/).fill('این متن نباید گم شود.')
  await page.context().setOffline(true)
  await expect(page.getByText('اتصال اینترنت برقرار نیست').first()).toBeVisible()
  await form.locator('button[type="submit"]').click()
  await expect(page.getByText(/همین‌جا می‌ماند/).first()).toBeVisible()
  await expect(page.getByText(/منتشر شد|ثبت شد/)).toHaveCount(0)
  await expect(form.getByLabel('عنوان')).toHaveValue('اطلاعیه‌ی آفلاین')

  // ── وصل‌شدن: چیزی خودش فرستاده نمی‌شود ──
  const sent: string[] = []
  page.on('request', (r) => {
    if (r.method() === 'POST' && r.url().includes('/announcements')) sent.push(r.url())
  })
  await page.context().setOffline(false)
  await page.waitForTimeout(3_000)
  expect(sent).toEqual([])
  await page.context().close()
})
