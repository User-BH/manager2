import { expect, test, type Browser, type Page } from '@playwright/test'
import { pickDate } from './accounts'

/**
 * عملیاتِ مجتمع در مرورگرِ واقعی — ۱۴/۶ (سندِ مدیر ۱۸–۲۰، سندِ واحد ۵۹–۷۷).
 *
 * قواعدِ دسترسی، تداخل و سیاستِ نمایش در PHPUnit سنجیده می‌شوند (`ComplexOperationsTest`)؛ این‌جا این‌که صفحه‌ها باز می‌شوند و
 * یک سفرِ کامل کار می‌کند: مدیر سرویس و نگهبان می‌گذارد، ساکن می‌بیند و امتیاز می‌دهد، تقویم نشان می‌دهد، ساکن حادثه ثبت می‌کند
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
  await manager.goto('/services/manage')
  await manager.getByRole('link', { name: 'ایجاد', exact: true }).click()
  const serviceForm = manager.locator('main form')
  await serviceForm.getByLabel('عنوان').fill(service)
  await serviceForm.getByLabel('نوع', { exact: true }).selectOption('elevator')
  await serviceForm.getByLabel('تکرار').selectOption('once')
  await serviceForm.getByLabel('شماره موبایل یا شماره دفتر', { exact: true }).fill('02155512345')
  await serviceForm.getByLabel('شرکت (اختیاری)').fill('آسانبر نمونه')
  await serviceForm.getByLabel('واحدها نام شرکت را ببینند').uncheck()
  await serviceForm.getByRole('button', { name: 'ذخیره' }).click()
  await expect(serviceForm).toBeHidden()
  await expect(manager.getByText(service)).toBeVisible()

  // ── مدیر: دو نگهبان با هم، هر روزِ هفته ──
  await manager.goto('/guards/manage')
  await manager.getByRole('link', { name: 'ایجاد', exact: true }).click()
  const guardForm = manager.locator('main form')
  await guardForm.getByRole('button', { name: 'افزودن نگهبان دیگر' }).click()
  for (const [index, name] of [guard, `همکار ${engine}`].entries()) {
    await guardForm.getByLabel('نام و نام خانوادگی').nth(index).fill(name)
    await guardForm.getByLabel('شماره موبایل یا شماره دفتر').nth(index).fill(`0912000070${index}`)
  }
  // شماره‌ی نفرِ دوم به ساکنان نشان داده نمی‌شود
  await guardForm.getByLabel('اعضا این شماره را ببینند').nth(1).uncheck()
  await pickDate(manager, 'تا تاریخ')
  await guardForm.getByLabel('روزهای شیفت').selectOption('weekdays')
  await guardForm.getByText('روزهای هفته را انتخاب کنید').click()
  for (const day of ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'])
    await guardForm.getByRole('checkbox', { name: day, exact: true }).check()
  await guardForm.getByLabel('از ساعت').fill('00:01')
  await guardForm.getByLabel('تا ساعت').fill('23:59')
  await expect(guardForm.getByRole('status')).toContainText('شیفت‌های پیش رو')
  await guardForm.getByRole('button', { name: 'ذخیره' }).click()
  await expect(guardForm).toBeHidden()
  const card = manager.getByRole('listitem', { name: new RegExp(guard) })
  await expect(card.getByText(/الان شیفت است/)).toBeVisible()
  await expect(card.getByRole('button', { name: /^شیفت/ })).toHaveCount(0)

  // ── ویرایش همان فرم است ──
  await card.getByRole('button', { name: /^ویرایش/ }).click()
  await expect(guardForm.getByLabel('نام و نام خانوادگی').first()).toHaveValue(guard)
  await guardForm.getByLabel('سمت (اختیاری)').fill('نگهبان در اصلی')
  await guardForm.getByRole('button', { name: 'ذخیره' }).click()
  await expect(guardForm).toBeHidden()
  await expect(card.getByText('نگهبان در اصلی')).toBeVisible()

  // ── ساکن: می‌بیند، امتیاز می‌دهد؛ دکمه‌ی مدیریتی ندارد ──
  const tenant = await signedIn(browser, TENANT)
  await tenant.goto('/services/list')
  await expect(tenant.getByText(service)).toBeVisible()
  const seen = tenant.getByRole('listitem').filter({ hasText: service })
  await expect(seen).toContainText('۰۲۱۵۵۵۱۲۳۴۵')
  await expect(seen).not.toContainText('آسانبر نمونه')
  await expect(tenant.getByRole('link', { name: 'ایجاد', exact: true })).toHaveCount(0)
  await tenant.getByRole('button', { name: `امتیاز ۵ به ${service}` }).click()
  await tenant.getByRole('button', { name: 'ثبت امتیاز' }).click()
  await expect(tenant.getByText('امتیاز شما ثبت شد.')).toBeVisible()

  // ── مدیر: جزئیاتِ سرویس؛ امتیاز و تاریخچه ──
  await manager.goto('/services/manage')
  await manager.getByRole('button', { name: `جزئیات ${service}` }).click()
  const details = manager.getByRole('dialog')
  await expect(details.getByRole('list', { name: 'امتیازها' }).getByRole('listitem')).toHaveCount(1)
  await expect(details.getByRole('list', { name: 'تاریخچه' })).toContainText('ثبت سرویس')

  await tenant.goto('/guards/list')
  const today = tenant.getByRole('list', { name: 'نگهبان‌های این روز' })
  await expect(today.getByText(guard)).toBeVisible()
  await expect(today.getByText('۰۹۱۲۰۰۰۰۷۰۰')).toBeVisible()
  await expect(tenant.getByText('۰۹۱۲۰۰۰۰۷۰۱')).toHaveCount(0)
  await expect(tenant.getByRole('link', { name: 'ایجاد', exact: true })).toHaveCount(0)

  // ── تقویم: برنامه‌ی امروزِ مجتمع ──
  await tenant.goto('/calendar')
  const plan = tenant.getByRole('list', { name: 'برنامه‌ی مجتمع' })
  await expect(plan.getByText(service)).toBeVisible()
  await expect(plan.getByText(new RegExp(guard))).toBeVisible()

  // ── ساکن حادثه ثبت می‌کند، مدیر رسیدگی ──
  await tenant.goto('/incidents/list')
  await tenant.getByRole('link', { name: 'ثبت خسارت یا حادثه' }).click()
  await tenant.getByLabel('عنوان').fill(incident)
  await tenant.getByLabel('دسته').selectOption('water')
  await tenant.getByLabel('شرح').fill('آب از سقف پارکینگ می‌چکد')
  await tenant.getByRole('button', { name: 'ثبت', exact: true }).click()
  await expect(tenant).toHaveURL(/\/incidents\/list$/)

  // نشانیِ قدیمیِ مدیر همان «دریافتی» است
  await manager.goto('/incidents/list')
  await expect(manager).toHaveURL(/\/incidents\/received/)
  await manager.getByRole('link', { name: new RegExp(incident) }).click()
  await expect(manager).toHaveURL(/\/incidents\/\d+$/)
  // فهرست هم انتخابگرِ «وضعیت» دارد و تا بار شدنِ صفحه‌ی جزئیات همان روی صفحه است
  await expect(manager.getByRole('heading', { name: incident })).toBeVisible()
  await manager.getByLabel('وضعیت').selectOption('resolved')
  await manager.getByRole('button', { name: 'ثبت', exact: true }).click()
  await expect(manager.getByText('تغییر ثبت شد.')).toBeVisible()

  await tenant.goto('/incidents/list')
  await expect(tenant.getByRole('link', { name: new RegExp(incident) })).toContainText('حل‌شده')

  // داشبوردِ باز تا پایانِ اجرا درخواست می‌زند و به سرورِ تک‌نخی‌ِ آزمون و سفرهای بعدی فشار می‌آورد
  await Promise.all([manager, tenant].map((page) => page.context().close()))
})
