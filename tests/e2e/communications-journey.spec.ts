import { expect, test, type Browser, type Page } from '@playwright/test'

/**
 * اطلاع‌رسانی در مرورگرِ واقعی — ۱۴/۸ (سندِ مدیر ۲۴–۲۶، سندِ واحد ۹۵–۱۰۳، سندِ سوپر ادمین ۲۷–۳۰).
 *
 * قواعدِ مخاطب، سهمیه و تکرارنشدن در PHPUnit سنجیده می‌شوند (`ComplexCommunicationsTest`)؛ این‌جا یک سفر: مدیر اطلاعیه برای یک واحد می‌فرستد،
 * فقط همان واحد می‌بیند، پیامکِ الگویی پیش‌نمایش و ارسال می‌شود، سوپر ادمین اطلاعیه‌ی رسمی منتشر می‌کند و کاربر آن را با برچسبِ تیم ساکنا می‌بیند
 * و از فهرستش برمی‌دارد.
 *
 * پیش‌نیاز: `E2eSeeder::DOCUMENTS` و سوپر ادمینِ دمو. پیامک فقط تا پیش‌نمایش می‌رود تا سهمیه‌ی مجتمعِ مشترکِ موتورها نسوزد؛ ارسال در PHPUnit است.
 */

const MANAGER = '09120000151'
const TENANT = '09120000153'
const NEIGHBOR = '09120000154'
const ADMIN = '09120000001'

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
    const res =
      number === '09120000001'
        ? await send('/api/admin/login', { username: 'sakena.admin', password: 'password' })
        : await send('/api/login', { phone: number }).then(async (r) =>
            r.ok
              ? send('/api/login/verify', {
                  code: ((await r.json()) as { dev_code: string }).dev_code,
                })
              : r,
          )
    return res.status
  }, phone)

  expect(status).toBe(200)
  return page
}

test('اطلاعیه‌ی واحدی، پیامک الگویی و اطلاعیه‌ی تیم ساکنا', async ({ browser }, testInfo) => {
  test.setTimeout(180_000)
  const engine = `${testInfo.project.name} ${testInfo.retry + testInfo.repeatEachIndex * 10}`
  const notice = `قطعی آب ${engine}`
  const official = `به‌روزرسانی ${engine}`
  const manager = await signedIn(browser, MANAGER)

  // ── مدیر: اطلاعیه برای واحد ۷۱، با انقضا و پیوست ──
  await manager.goto('/announcements/manage')
  await manager.getByRole('link', { name: 'ایجاد', exact: true }).click()
  const form = manager.locator('main form')
  await form.getByLabel('عنوان').fill(notice)
  await form.getByLabel('متن اطلاعیه').fill('فردا آب قطع است')
  await form.getByLabel('مخاطب').selectOption('units')
  await form.getByRole('checkbox', { name: 'واحد ۷۱' }).check()
  await form.locator('input[type="file"]').setInputFiles({
    name: 'notice.pdf',
    mimeType: 'application/pdf',
    buffer: Buffer.from('%PDF-1.4\n%sakena\n'),
  })
  await form.getByRole('button', { name: 'انتشار اطلاعیه' }).click()
  await expect(manager).toHaveURL(/\/announcements\/manage$/)
  await expect(manager.getByText(notice)).toBeVisible()

  // ── مستأجرِ واحد می‌بیند؛ همسایه نه ──
  const tenant = await signedIn(browser, TENANT)
  await tenant.goto('/announcements/list')
  await expect(tenant.getByText(notice)).toBeVisible()
  // اطلاعیه‌ی موتورِ قبلی هم همین پیوست را دارد
  await expect(tenant.getByRole('link', { name: /notice\.pdf/ }).first()).toBeVisible()

  // ── خبرش در اعلان‌ها هم آمده و کارتش همان اطلاعیه را باز می‌کند («جزئیات ۴»، بندهای ۱۲ تا ۱۴) ──
  await tenant.getByRole('banner').getByRole('button', { name: /اعلان/ }).first().hover()
  await tenant.getByRole('button', { name: /نمایش همه/ }).click()
  await expect(tenant).toHaveURL(/\/notifications$/)
  await tenant.getByPlaceholder('جستجوی اعلان…').fill(notice)
  await tenant
    .getByRole('list', { name: 'اعلان‌ها' })
    .getByRole('button', { name: new RegExp(`^${notice}`) })
    .click()
  await expect(tenant).toHaveURL(/\/announcements\/list\?focus=\d+$/)
  await expect(tenant.getByText(notice)).toBeVisible()

  const neighbor = await signedIn(browser, NEIGHBOR)
  await neighbor.goto('/announcements/list')
  await expect(neighbor.getByRole('heading', { name: 'اطلاعیه‌ها' })).toBeVisible()
  await expect(neighbor.getByText(notice)).toHaveCount(0)

  // ── مدیر: پیش‌نمایشِ پیامکِ الگویی؛ متنِ آزاد نیست ──
  await manager.goto('/sms-campaign')
  await manager.getByLabel('الگو').selectOption('outage')
  await manager.getByLabel('آب، برق یا گاز').fill('آب')
  await manager.getByLabel('تاریخ').fill('فردا')
  await manager.getByLabel('از ساعت / فرستنده').fill('۹')
  await manager.getByLabel('تا ساعت').fill('۱۲')
  await manager.getByLabel('گیرندگان').selectOption('tenants')
  await manager.getByRole('button', { name: 'پیش‌نمایش' }).click()
  await expect(manager.getByText('مصرف سهمیه')).toBeVisible()
  await expect(manager.getByText(/آب ساختمان روز فردا/)).toBeVisible()

  // ── سوپر ادمین: پیش‌نویس، انتشار ──
  const admin = await signedIn(browser, ADMIN)
  await admin.goto('/system/communications')
  await admin.getByRole('button', { name: 'اطلاعیه‌ی جدید' }).click()
  const officialForm = admin.getByRole('dialog')
  await officialForm.getByLabel('عنوان').fill(official)
  await officialForm.getByLabel('متن', { exact: true }).fill('امکانات جدید اضافه شد')
  await officialForm.getByLabel('مخاطب').selectOption('residents')
  await officialForm.getByRole('button', { name: 'ذخیره' }).click()
  await expect(officialForm).toBeHidden()
  await admin.getByRole('button', { name: `انتشار ${official}` }).click()
  await expect(admin.getByText('اطلاعیه منتشر شد')).toBeVisible()

  // ── کاربر با برچسبِ تیم ساکنا می‌بیند و از فهرستش برمی‌دارد؛ مدیرِ بی واحد این مخاطب نیست ──
  await tenant.goto('/notifications')
  const item = tenant.getByRole('listitem').filter({ hasText: official })
  await expect(item).toContainText('این اطلاعیه از طرف تیم ساکنا ارسال شده است')
  await item.getByRole('button', { name: `حذف اعلان ${official}` }).click()
  await expect(tenant.getByRole('listitem').filter({ hasText: official })).toHaveCount(0)
  await manager.goto('/notifications')
  await expect(manager.getByRole('heading', { name: 'اعلان‌ها' })).toBeVisible()
  await expect(manager.getByText(official)).toHaveCount(0)

  // ── لغو با دلیل: از اعلانِ همه بیرون می‌رود و سفرهای بعدی را شلوغ نمی‌کند ──
  await admin.getByRole('button', { name: `لغو ${official}` }).click()
  await admin.getByPlaceholder('دلیل').fill('پایان آزمون')
  await admin.getByRole('button', { name: 'لغو کن' }).click()
  await expect(admin.getByRole('button', { name: `لغو ${official}` })).toHaveCount(0)

  // داشبوردِ باز تا پایانِ اجرا درخواست می‌زند و به سرورِ تک‌نخی‌ِ آزمون و سفرهای بعدی فشار می‌آورد
  await Promise.all([manager, tenant, neighbor, admin].map((page) => page.context().close()))
})
