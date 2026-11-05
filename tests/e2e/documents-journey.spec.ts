import { expect, test, type Browser, type Page } from '@playwright/test'

/**
 * اسنادِ مجتمع در مرورگرِ واقعی — ۱۴/۷ (سندِ مدیر ۲۱ و ۲۲، سندِ واحد ۷۸–۸۸).
 *
 * قواعدِ دسترسی و نسخه در PHPUnit سنجیده می‌شوند (`ComplexDocumentsTest`)؛ این‌جا یک سفرِ کامل: مدیر صورت‌جلسه می‌سازد و منتشر می‌کند،
 * تأییدکننده با کدِ پیامکی تأیید می‌کند، نسخه‌ی تازه تأییدِ قبلی را نگه می‌دارد؛ مستأجر قراردادِ خصوصی می‌سازد، مالک می‌بیند و مدیر نه.
 *
 * پیش‌نیاز: `E2eSeeder::DOCUMENTS`. یک ورود برای هر نقش: کدِ ورود سقفِ نرخ دارد.
 */

const MANAGER = '09120000151'
const OWNER = '09120000152'
const TENANT = '09120000153'

const PDF = {
  name: 'contract.pdf',
  mimeType: 'application/pdf',
  buffer: Buffer.from('%PDF-1.4\n%sakena\n'),
}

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

test('صورت‌جلسه با تأیید و نسخه، و قراردادِ خصوصی که مدیر نمی‌بیند', async ({
  browser,
}, testInfo) => {
  test.setTimeout(180_000)
  const engine = `${testInfo.project.name} ${testInfo.retry + testInfo.repeatEachIndex * 10}`
  const title = `جلسه ${engine}`
  const lease = `اجاره‌نامه ${engine}`
  const insurance = `بیمه ${engine}`
  const manager = await signedIn(browser, MANAGER)

  // ── مدیر: پیش‌نویس و انتشار ──
  await manager.goto('/minutes')
  await manager.getByRole('button', { name: 'صورت‌جلسه‌ی تازه' }).click()
  const form = manager.getByRole('dialog')
  await form.getByLabel('عنوان').fill(title)
  await form.getByLabel('متنِ صورت‌جلسه').fill('متنِ نخستِ جلسه')
  await form.getByLabel('چه کسانی ببینند').selectOption('all')
  await form.getByRole('checkbox', { name: 'اسناد مستأجر' }).check()
  await form.getByRole('button', { name: 'ذخیره' }).click()
  await expect(manager.getByRole('heading', { name: title })).toBeVisible()
  await manager.getByRole('button', { name: 'انتشار' }).click()
  await expect(manager.getByText('صورت‌جلسه منتشر شد')).toBeVisible()

  // ── مستأجر: تأیید با کدِ پیامکی ──
  const tenant = await signedIn(browser, TENANT)
  await tenant.goto('/minutes')
  await tenant.getByRole('link', { name: new RegExp(title) }).click()
  await expect(tenant.getByRole('heading', { name: title })).toBeVisible()
  await expect(tenant.getByText('تأییدِ داخلی، نه امضای الکترونیکیِ قانونی').first()).toBeVisible()
  const coded = tenant.waitForResponse((r) => r.url().includes('/confirmation-code'))
  await tenant.getByRole('button', { name: 'دریافتِ کدِ تأیید' }).click()
  const { dev_code: code } = (await (await coded).json()) as { dev_code: string }
  await tenant.getByLabel('کدِ پیامک‌شده').fill(code)
  await tenant.getByRole('button', { name: 'ثبتِ تأیید' }).click()
  await expect(tenant.getByRole('list', { name: 'تأییدها' })).toContainText('اسناد مستأجر')
  await expect(tenant.getByRole('button', { name: 'دریافتِ کدِ تأیید' })).toHaveCount(0)

  // ── مدیر: نسخه‌ی تازه؛ تأییدِ نسخه‌ی قبلی می‌ماند ──
  await manager.reload()
  await manager.getByRole('button', { name: 'ویرایش' }).click()
  const edit = manager.getByRole('dialog')
  await edit.getByLabel('متنِ صورت‌جلسه').fill('متنِ اصلاح‌شده')
  await edit.getByLabel('دلیلِ تغییر').fill('اصلاحِ بندِ دوم')
  await edit.getByRole('button', { name: 'ذخیره' }).click()
  await expect(edit).toBeHidden()
  await expect(manager.getByText('متنِ اصلاح‌شده')).toBeVisible()
  await expect(manager.getByText('برای این نسخه تأییدی ثبت نشده است.')).toBeVisible()
  await manager.getByLabel('نسخه', { exact: true }).selectOption('1')
  await expect(manager.getByText('متنِ نخستِ جلسه')).toBeVisible()
  await expect(manager.getByRole('list', { name: 'تأییدها' })).toContainText('اسناد مستأجر')

  // ── مدیر: قراردادِ محدود با فایل ──
  await manager.goto('/contracts')
  await manager.getByRole('button', { name: 'قراردادِ تازه' }).click()
  const contract = manager.getByRole('dialog')
  await contract.getByLabel('عنوان').fill(insurance)
  await contract.getByLabel('نوع', { exact: true }).selectOption('insurance')
  await contract.locator('input[type="file"]').setInputFiles(PDF)
  await contract.getByRole('button', { name: 'ذخیره' }).click()
  await expect(manager.getByRole('heading', { name: insurance })).toBeVisible()
  await expect(manager.getByRole('link', { name: 'contract.pdf' })).toBeVisible()

  // ── مستأجر: قراردادِ خصوصی با مالکِ همان واحد ──
  await tenant.goto('/contracts')
  await expect(tenant.getByRole('link', { name: new RegExp(insurance) })).toHaveCount(0)
  await tenant.getByRole('button', { name: 'قراردادِ مالک و مستأجر' }).click()
  const privateForm = tenant.getByRole('dialog')
  await privateForm.getByLabel('عنوان').fill(lease)
  await privateForm.getByLabel('واحد').selectOption({ label: 'واحد 71' })
  await privateForm.getByLabel('طرفِ مقابل').selectOption({ label: 'اسناد مالک' })
  await privateForm.locator('input[type="file"]').setInputFiles(PDF)
  await privateForm.getByRole('button', { name: 'ثبتِ قرارداد' }).click()
  await expect(tenant.getByRole('heading', { name: lease })).toBeVisible()
  const leaseUrl = new URL(tenant.url()).pathname

  // ── مالک می‌بیند و فایل باز می‌شود ──
  const owner = await signedIn(browser, OWNER)
  await owner.goto(leaseUrl)
  await expect(owner.getByRole('heading', { name: lease })).toBeVisible()
  const file = await owner.request.get(`/api/v1${leaseUrl}/versions/1/file`)
  expect(file.status()).toBe(200)

  // ── مدیر نه در فهرست، نه با نشانیِ مستقیم، نه فایل ──
  await manager.goto('/contracts')
  await expect(manager.getByRole('link', { name: new RegExp(insurance) })).toBeVisible()
  await expect(manager.getByRole('link', { name: new RegExp(lease) })).toHaveCount(0)
  await manager.goto(leaseUrl)
  await expect(manager.getByRole('heading', { name: lease })).toHaveCount(0)
  expect((await manager.request.get(`/api/v1${leaseUrl}/versions/1/file`)).status()).toBe(404)

  // داشبوردِ باز تا پایانِ اجرا درخواست می‌زند و به سرورِ تک‌نخی‌ِ آزمون و سفرهای بعدی فشار می‌آورد
  await Promise.all([manager, tenant, owner].map((page) => page.context().close()))
})
