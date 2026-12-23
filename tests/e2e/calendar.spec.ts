import { expect, test, type Page } from '@playwright/test'

/**
 * تقویم و یادآور در مرورگرِ واقعی — مرحلهٔ ۱۳ · فاز ۷ (ایرادات ۱۰، بندهای ۶۷، ۷۰، ۷۷ تا ۸۰، ۸۸، ۹۶ و ۱۰۲).
 *
 * حسابِ `E2eSeeder::CALENDAR` مستأجرِ «آفتاب» و مدیرِ «مجتمع دوم سرتاسری» است (seeder یادآورهایش را پاک می‌کند).
 * از ۱۶/۱ تقویم مالِ پلنِ پیشرفته است: مجتمعِ دوم پیشرفته، آفتاب حرفه‌ای.
 * سفر: تعویض به مجتمعِ دوم ← آیکونِ همیشگیِ تقویم در نوار ← تقویمِ شمسی در محتوای اصلی ← روزی در ماهِ بعد ← فرم ←
 * پیش‌نمایش ← ثبت ← نشانگرِ روز و تاریخچه ← تعویض به آفتاب: یادآور نیست و پیشنهادِ پلنِ پیشرفته هست (بندِ ۱۰۲).
 * و در ۳۷۵: بی سرریزِ افقی.
 *
 * پیش‌نیاز: `DemoSeeder`، `E2eSeeder`.
 */

const ACCOUNTS: Record<string, string> = {
  chromium: '09120000131',
  firefox: '09120000132',
  webkit: '09120000133',
}
const SECOND = 'مجتمع دوم سرتاسری'

async function signIn(page: Page, phone: string) {
  await page.goto('/auth')
  const status = await page.evaluate(async (phone) => {
    await fetch('/api/csrf-token', { credentials: 'include' })
    const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '')
    // ورودِ بی‌رمز (۲۰۲۶-۱۰-۳۰): شماره، سپس کدِ پیامکی (با درایورِ log کد در همان پاسخ است)؛
    // سوپر ادمینِ دمو از درِ مدیران با نام کاربری و رمز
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
    const res =
      phone === '09120000001'
        ? await send('/api/admin/login', { username: 'sakena.admin', password: 'password' })
        : await send('/api/login', { phone: phone }).then(async (r) =>
            r.ok ? send('/api/login/verify', { code: (await r.json()).dev_code }) : r,
          )
    return res.status
  }, phone)
  expect(status, `ورودِ ${phone}`).toBe(200)
}

/** حسابِ چندمجتمعی پس از ورود صفحه‌ی انتخاب می‌بیند (۱۳/۳)؛ «آفتاب» را برمی‌گزیند */
async function enterAftab(page: Page) {
  await page.goto('/dashboard')
  await page.getByRole('button', { name: /^مجتمع مسکونی آفتاب/ }).click()
  await expect(page.getByRole('banner')).toBeVisible()
}

/** تعویضِ زمینه از همان مسیرِ واقعیِ سرور (`POST account/context`) */
async function switchTo(page: Page, complexName: string) {
  const status = await page.evaluate(async (name) => {
    const me = (await (
      await fetch('/api/v1/me', { credentials: 'include', headers: { Accept: 'application/json' } })
    ).json()) as {
      user: { memberships: { complexId: number; complexName: string }[] }
    }
    const target = me.user.memberships.find((m) => m.complexName === name)
    const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '')
    const res = await fetch('/api/v1/account/context', {
      method: 'POST',
      credentials: 'include',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-XSRF-TOKEN': xsrf,
      },
      body: JSON.stringify({ complex_id: target?.complexId }),
    })
    return res.status
  }, complexName)
  expect(status, `تعویض به ${complexName}`).toBe(200)
}

test.describe.configure({ mode: 'serial' })

test.describe('تقویم و یادآور', () => {
  test('یادآور از تقویمِ شمسی ساخته می‌شود و فقط در همان مجتمع دیده می‌شود', async ({
    page,
  }, testInfo) => {
    // چند صفحه و سه تعویضِ مجتمع؛ در WebKit ِ CI از ۳۰ ثانیه می‌گذشت. تلاشِ دوباره عنوانِ خودش را دارد
    test.slow()
    const title = `یادآور سرتاسری ${testInfo.project.name} ${testInfo.retry}`
    await signIn(page, ACCOUNTS[testInfo.project.name] ?? ACCOUNTS.chromium)
    await enterAftab(page)
    await switchTo(page, SECOND)
    await page.goto('/dashboard')

    // بندِ ۶۷: آیکونِ همیشگی در نوار؛ تقویم در محتوای اصلی
    await page.getByRole('banner').getByRole('link', { name: 'تقویم' }).click()
    await expect(page).toHaveURL(/\/calendar$/)
    const grid = page.getByRole('grid')
    await expect(grid.locator('[aria-current="date"]')).toHaveCount(1)

    // روزِ دهمِ ماهِ بعد — همیشه آینده
    await page.getByRole('button', { name: 'ماه بعد' }).click()
    await grid.getByRole('gridcell', { name: /^۱۰ / }).click()
    await page.getByRole('button', { name: 'یادآورِ تازه برای این روز' }).click()
    await page.getByLabel('موضوع').fill(title)
    await page.getByLabel('زمانِ یادآوری').selectOption('3')
    await page.getByRole('button', { name: 'پیش‌نمایش' }).click()
    await expect(page.getByText('۳ روز قبل')).toBeVisible()
    await page.getByRole('button', { name: 'ثبت یادآور' }).click()

    // نشانگرِ روز و فهرستِ همان روز
    await expect(grid.getByRole('gridcell', { name: /^۱۰ .*، [۰-۹]+ یادآور/ })).toBeVisible()
    await expect(page.getByRole('button', { name: new RegExp(title) })).toBeVisible()

    await page.getByRole('link', { name: 'تاریخچه یادآورها' }).click()
    await expect(page.getByText(title)).toBeVisible()

    // بندِ ۱۰۲: مجتمعِ دیگرِ همان حساب یادآورِ مجتمعِ دوم را ندارد — و آفتاب (حرفه‌ای) تقویم را با پیشنهادِ ارتقا نشان می‌دهد
    await switchTo(page, 'مجتمع مسکونی آفتاب')
    await page.goto('/calendar')
    await expect(page.getByText('از امکاناتِ پلنِ پیشرفته است').first()).toBeVisible()
    await expect(page.getByText(title)).toHaveCount(0)
  })

  test('در ۳۷۵ پیکسل: تقویم بی سرریزِ افقی و روزها قابلِ لمس', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 375, height: 812 })
    await signIn(page, ACCOUNTS[testInfo.project.name] ?? ACCOUNTS.chromium)
    await enterAftab(page)
    await switchTo(page, SECOND)
    await page.goto('/calendar')
    await expect(page.getByRole('grid')).toBeVisible()

    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    )
    expect(overflow, 'تقویم صفحه را افقی سرریز کرد').toBeLessThanOrEqual(0)
    const box = await page.getByRole('grid').locator('[aria-current="date"]').boundingBox()
    expect(box?.width ?? 0, 'خانه‌ی روز برای لمس کوچک است').toBeGreaterThanOrEqual(36)
    await expect(page.getByRole('banner').getByRole('link', { name: 'تقویم' })).toBeVisible()
  })
})
