import { expect, test, type Browser, type Locator, type Page } from '@playwright/test'

/**
 * «مدیران مجتمع» در مرورگرِ واقعی — ۱۶/۷ (سندِ مدیر، «مدیران مجتمع»).
 *
 * قاعده‌ها در PHPUnit سنجیده می‌شوند (`PrimaryManagerTest`)؛ این‌جا وعده‌ی «بلافاصله»: داشبوردِ **بازِ** عضو با دادن و گرفتنِ
 * دسترسی، و با اصلی شدن و برگشتن، خودش عوض می‌شود — بی خروج و ورود.
 *
 * پیش‌نیاز: `E2eSeeder::MANAGING_*`؛ برای هر موتور یک مجتمعِ جدا.
 */

const ACCOUNTS: Record<string, [primary: string, member: string]> = {
  chromium: ['09120000161', '09120000164'],
  firefox: ['09120000162', '09120000165'],
  webkit: ['09120000163', '09120000166'],
}

const MEMBER = 'کاوه سرتاسری'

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

/** تأییدِ دوباره‌ی هویت پیش از دادن و گرفتنِ اختیار، با رمزِ «ورود با ایمیل»؛ در تأییدِ تازه (چند ثانیه) پنجره نمی‌آید */
async function confirmed(page: Page, done: Locator) {
  const byPassword = page.getByRole('button', { name: /تأیید با رمزِ ورود با ایمیل/ })
  await expect(byPassword.or(done).first()).toBeVisible()
  if (await byPassword.isVisible()) {
    await byPassword.click()
    await page.getByLabel('رمز عبور').fill('password')
    await page.getByRole('button', { name: 'تأیید', exact: true }).click()
  }
  await expect(done.first()).toBeVisible()
}

/** رفتن از منوی همان داشبوردِ باز؛ نخستین درخواستِ پس از تغییر، زمینه‌ی تازه را می‌آورد */
async function follow(page: Page, link: string) {
  await page
    .getByRole('link', { name: link, exact: true })
    .filter({ visible: true })
    .first()
    .click()
}

test('دادن و گرفتنِ دسترسی، و مدیرِ اصلی شدن، در داشبوردِ باز بلافاصله دیده می‌شود', async ({
  browser,
}, testInfo) => {
  test.setTimeout(180_000)
  const [primaryPhone, memberPhone] = ACCOUNTS[testInfo.project.name] ?? ACCOUNTS.chromium
  const manager = await signedIn(browser, primaryPhone)
  const member = await signedIn(browser, memberPhone)
  const addGuard = member.getByRole('button', { name: /نگهبان/ })

  await member.goto('/guards')
  await expect(member.getByRole('heading', { name: 'نگهبانی' }).first()).toBeVisible()
  await expect(addGuard).toHaveCount(0)

  // ── مدیرِ فرعی: دو دسترسی ──
  await manager.goto('/managers')
  await manager.getByRole('link', { name: /تعیین مدیران مجتمع/ }).click()
  await manager.getByRole('link', { name: /ایجاد مدیر فرعی/ }).click()
  await manager.getByRole('button', { name: `دسترسی‌های ${MEMBER}` }).click()
  await manager.getByRole('checkbox', { name: /نگهبانی/ }).check()
  await manager.getByRole('checkbox', { name: /نظرسنجی/ }).check()
  await manager.getByRole('button', { name: 'ثبت دسترسی‌ها' }).click()
  await confirmed(manager, manager.getByText('مدیر فرعی، ۲ دسترسی'))

  // داشبوردِ باز خودش از نو بار می‌شود و همان منوی واحد می‌ماند
  await Promise.all([member.waitForEvent('load'), follow(member, 'مدیران مجتمع')])
  await member.goto('/guards')
  await expect(addGuard.first()).toBeVisible()

  // ── شرحِ وظایف: مدیر می‌نویسد، واحد همان را می‌بیند ──
  await manager.goto('/community-managers')
  await manager.getByRole('button', { name: 'نوشتن شرح وظایف' }).last().click()
  await manager.getByRole('dialog').getByRole('textbox').fill('برنامه‌ی شیفت شب')
  await manager.getByRole('dialog').getByRole('button', { name: 'ثبت' }).click()
  await member.goto('/community-managers')
  await expect(member.getByText('برنامه‌ی شیفت شب')).toBeVisible()
  await expect(member.getByRole('button', { name: /شرح وظایف/ })).toHaveCount(0)

  // ── گرفتنِ همه ──
  await manager.goto('/managers/assign/sub')
  await manager.getByRole('button', { name: `دسترسی‌های ${MEMBER}` }).click()
  await manager.getByRole('button', { name: 'خارج کردن از مدیریت فرعی' }).click()
  await manager.getByRole('button', { name: 'خارج کردن', exact: true }).click()
  const choose = manager.getByRole('button', { name: `دسترسی‌های ${MEMBER}` })
  await confirmed(manager, choose.filter({ hasText: 'انتخاب' }))
  await expect(manager.getByText(/مدیر فرعی، /)).toHaveCount(0)
  await member.goto('/guards')
  await expect(member.getByRole('heading', { name: 'نگهبانی' }).first()).toBeVisible()
  await expect(addGuard).toHaveCount(0)

  // ── مدیرِ اصلی و برگشت ──
  await manager.goto('/managers/assign/primary')
  const row = manager.getByRole('row', { name: new RegExp(MEMBER) })
  await row.getByRole('button', { name: 'انتخاب' }).click()
  await manager.getByRole('button', { name: 'مدیر اصلی شود' }).click()
  await confirmed(manager, row.getByText('مدیر اصلی', { exact: true }))
  await member.goto('/managers/assign/primary')
  await expect(member.getByText('شما، مدیر اصلی')).toBeVisible()

  await row.getByRole('button', { name: 'خارج کردن' }).click()
  await manager.getByRole('dialog').getByRole('button', { name: 'خارج کردن' }).click()
  await confirmed(manager, row.getByRole('button', { name: 'انتخاب' }))
  await member.goto('/managers/assign/primary')
  await expect(member).toHaveURL(/\/forbidden$/)
})
