import { expect, test, type Browser, type Page } from '@playwright/test'

/**
 * عملیاتِ مجتمع در مرورگرِ واقعی — ۱۴/۶ (سندِ مدیر ۱۸–۲۰، سندِ واحد ۵۹–۷۷).
 *
 * قواعدِ دسترسی، تداخل و سیاستِ نمایش در PHPUnit سنجیده می‌شوند (`ComplexOperationsTest`)؛ این‌جا این‌که صفحه‌ها باز می‌شوند و
 * یک سفرِ کامل کار می‌کند: مدیر سرویس و شیفت می‌گذارد، ساکن می‌بیند و امتیاز می‌دهد، تقویم نشان می‌دهد، ساکن حادثه ثبت می‌کند
 * و مدیر رسیدگی.
 *
 * پیش‌نیاز: `DemoSeeder` (مدیر 09120000000؛ مستأجرِ واحدِ ۴: 09122222204). یک ورود برای هر نقش: کدِ ورود سقفِ نرخ دارد.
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

test('سرویس، شیفت، تقویم، امتیاز و حادثه', async ({ browser }, testInfo) => {
  test.setTimeout(180_000)
  const engine = `${testInfo.project.name} ${testInfo.retry + testInfo.repeatEachIndex * 10}`
  const service = `سرویس آسانسور ${engine}`
  const guard = `نگهبان ${engine}`
  const incident = `نشتی لوله ${engine}`
  const manager = await signedIn(browser, MANAGER)

  // ── مدیر: سرویس ──
  await manager.goto('/services')
  await manager.getByRole('button', { name: 'سرویسِ تازه' }).click()
  const serviceForm = manager.getByRole('dialog')
  await serviceForm.getByLabel('عنوان').fill(service)
  await serviceForm.getByLabel('نوع', { exact: true }).selectOption('elevator')
  await serviceForm.getByLabel('تکرار').selectOption('once')
  await serviceForm.getByRole('button', { name: 'ذخیره' }).click()
  await expect(serviceForm).toBeHidden()
  await expect(manager.getByText(service)).toBeVisible()

  // ── مدیر: نگهبان و شیفت ──
  await manager.goto('/guards')
  await manager.getByRole('button', { name: 'نگهبانِ تازه' }).click()
  const guardForm = manager.getByRole('dialog')
  await guardForm.getByLabel('نام', { exact: true }).fill(guard)
  await guardForm.getByRole('button', { name: 'ذخیره' }).click()
  await expect(guardForm).toBeHidden()
  await manager.getByRole('button', { name: `شیفت برای ${guard}` }).click()
  await manager.getByRole('dialog').getByRole('button', { name: 'ثبتِ شیفت‌ها' }).click()
  await expect(manager.getByRole('dialog')).toBeHidden()
  await expect(manager.getByText(guard).nth(1)).toBeVisible()

  // ── مدیر: تغییرِ شیفت ──
  await manager.getByRole('button', { name: new RegExp(`تغییر شیفت ${guard}`) }).click()
  const shiftForm = manager.getByRole('dialog')
  await shiftForm.getByLabel('ساعتِ پایان').fill('21:30')
  await shiftForm.getByRole('button', { name: 'ذخیره‌ی تغییر' }).click()
  await expect(shiftForm).toBeHidden()
  await expect(manager.getByText(/تا 21:30/).first()).toBeVisible()

  // ── ساکن: می‌بیند، امتیاز می‌دهد؛ دکمه‌ی مدیریتی ندارد ──
  const tenant = await signedIn(browser, TENANT)
  await tenant.goto('/services')
  await expect(tenant.getByText(service)).toBeVisible()
  await expect(tenant.getByRole('button', { name: 'سرویسِ تازه' })).toHaveCount(0)
  await tenant.getByRole('button', { name: `امتیاز 5 به ${service}` }).click()
  await tenant.getByRole('button', { name: 'ثبتِ امتیاز' }).click()
  await expect(tenant.getByText('امتیاز شما ثبت شد.')).toBeVisible()

  // ── مدیر: جزئیاتِ سرویس؛ امتیاز، تاریخچه و پیوند به هزینه‌ی ثبت‌شده ──
  await manager.goto('/services')
  await manager.getByRole('button', { name: `جزئیات ${service}` }).click()
  const details = manager.getByRole('dialog')
  await expect(details.getByRole('list', { name: 'امتیازها' }).getByRole('listitem')).toHaveCount(1)
  await expect(details.getByRole('list', { name: 'تاریخچه' })).toContainText('ثبتِ سرویس')
  await details.getByLabel('هزینه‌ی ثبت‌شده').selectOption({ index: 1 })
  await details.getByRole('button', { name: 'پیوند به این سرویس' }).click()
  await expect(
    details.getByRole('list', { name: 'هزینه‌های پیوندشده' }).getByRole('listitem'),
  ).toHaveCount(1)
  await expect(details.getByRole('list', { name: 'تاریخچه' })).toContainText('پیوند به هزینه')

  await tenant.goto('/guards')
  await expect(tenant.getByText(guard).first()).toBeVisible()
  await expect(tenant.getByRole('button', { name: 'نگهبانِ تازه' })).toHaveCount(0)

  // ── تقویم: برنامه‌ی امروزِ مجتمع ──
  await tenant.goto('/calendar')
  const plan = tenant.getByRole('list', { name: 'برنامه‌ی مجتمع' })
  await expect(plan.getByText(service)).toBeVisible()
  await expect(plan.getByText(`نگهبانی: ${guard}`)).toBeVisible()

  // ── ساکن حادثه ثبت می‌کند، مدیر رسیدگی ──
  await tenant.goto('/incidents')
  await tenant.getByRole('button', { name: 'ثبتِ حادثه' }).click()
  const incidentForm = tenant.getByRole('dialog')
  await incidentForm.getByLabel('عنوان').fill(incident)
  await incidentForm.getByLabel('دسته').selectOption('water')
  await incidentForm.getByLabel('شرح').fill('آب از سقفِ پارکینگ می‌چکد')
  await incidentForm.getByRole('button', { name: 'ثبت', exact: true }).click()
  await expect(incidentForm).toBeHidden()

  await manager.goto('/incidents')
  await manager.getByRole('link', { name: new RegExp(incident) }).click()
  await expect(manager).toHaveURL(/\/incidents\/\d+$/)
  // فهرست هم انتخابگرِ «وضعیت» دارد و تا بار شدنِ صفحه‌ی جزئیات همان روی صفحه است
  await expect(manager.getByRole('heading', { name: incident })).toBeVisible()
  await manager.getByLabel('وضعیت').selectOption('resolved')
  await manager.getByRole('button', { name: 'ثبت', exact: true }).click()
  await expect(manager.getByText('حادثه به‌روز شد.')).toBeVisible()

  await tenant.goto('/incidents')
  await expect(tenant.getByRole('link', { name: new RegExp(incident) })).toContainText('حل‌شده')

  // داشبوردِ باز تا پایانِ اجرا درخواست می‌زند و به سرورِ تک‌نخی‌ِ آزمون و سفرهای بعدی فشار می‌آورد
  await Promise.all([manager, tenant].map((page) => page.context().close()))
})
