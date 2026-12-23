import { expect, test, type Page } from '@playwright/test'
import { confirmed, pickDate, signedIn } from './accounts'

/**
 * قبض از صدور تا تأییدِ پرداخت، در دو داشبوردِ باز — ۱۶/۸ (سندِ «مدیر» و «واحد»، مالی).
 *
 * محاسبه‌ها و مرزها در PHPUnit سنجیده می‌شوند (`BillIssueTest`، `BillPaymentTest`)؛ این‌جا همان راهی که آدم‌ها می‌روند:
 * مدیر صادر می‌کند، مستأجر رسید می‌فرستد، مدیر تأیید می‌کند، و ویرایش و حذف همان لحظه در داشبوردِ واحد دیده می‌شود.
 *
 * پیش‌نیاز: `E2eSeeder::BILLING_*`؛ برای هر موتور یک مجتمعِ جدا.
 */
const ACCOUNTS: Record<string, [manager: string, tenant: string]> = {
  chromium: ['09120000171', '09120000174'],
  firefox: ['09120000172', '09120000175'],
  webkit: ['09120000173', '09120000176'],
}

const PNG = Buffer.from(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
  'base64',
)

async function issue(page: Page, name: string, total: string) {
  await page.goto('/bills')
  await page.getByRole('link', { name: 'صدور قبض' }).first().click()
  await page.getByLabel('نوع قبض').selectOption('other')
  await page.getByLabel('نام قبض').fill(name)
  await page.getByLabel(/مبلغ کل/).fill(total)
  await pickDate(page, 'مهلت پرداخت')
  await page.getByLabel('روش تقسیم').selectOption('area')
}

test('قبض: صدور، رسید، تأیید، ویرایش و حذف در هر دو داشبورد', async ({ browser }, testInfo) => {
  test.setTimeout(180_000)
  const [managerPhone, tenantPhone] = ACCOUNTS[testInfo.project.name] ?? ACCOUNTS.chromium
  const manager = await signedIn(browser, managerPhone)
  const tenant = await signedIn(browser, tenantPhone)

  // ── صدور با پیش‌نمایش: ۱۰۰ متر و ۵۰ متر ──
  await issue(manager, 'لایروبی چاه', '300000')
  await manager
    .locator('input[type=file]')
    .setInputFiles({ name: 'bill.png', mimeType: 'image/png', buffer: PNG })
  await manager.getByRole('button', { name: 'پیش‌نمایش سهم‌ها' }).click()
  const preview = manager.getByRole('table', { name: 'پیش‌نمایش سهم‌ها' })
  await expect(preview.getByRole('row').nth(1)).toContainText('پروانه سرتاسری')
  await expect(preview.getByRole('row').nth(1)).toContainText(/۲۰۰[,٬]۰۰۰/)
  await expect(preview.getByRole('row').nth(2)).toContainText(/۱۰۰[,٬]۰۰۰/)
  await manager.getByRole('button', { name: 'صدور قبض' }).click()
  await expect(manager).toHaveURL(/\/bills$/)
  await expect(manager.getByText('لایروبی چاه')).toBeVisible()

  // ── واحد: همان سهم، تصویرِ قبض و رسیدِ کارت‌به‌کارت ──
  await tenant.goto('/my-bills')
  await expect(tenant.getByRole('heading', { name: 'لایروبی چاه' })).toBeVisible()
  await tenant.getByRole('button', { name: 'جزئیات' }).click()
  await expect(tenant.getByRole('dialog').getByRole('link', { name: 'bill.png' })).toBeVisible()
  await tenant.keyboard.press('Escape')
  await tenant.getByRole('link', { name: 'پرداخت یا ارسال رسید' }).click()
  await tenant
    .getByLabel('فایل رسید')
    .setInputFiles({ name: 'receipt.png', mimeType: 'image/png', buffer: PNG })
  await tenant.getByRole('button', { name: 'ثبت رسید' }).click()
  await tenant.getByRole('link', { name: 'بازگشت به صورت‌حساب‌ها' }).last().click()
  await expect(tenant.getByText('رسید در انتظار تایید مدیر')).toBeVisible()

  // ── مدیر: کارتِ قبض ← پرداخت‌نشده ← همان شخص ← تأیید ──
  await manager.goto('/payments')
  // همان نام در فهرستِ رسیدهای منتظر هم هست و گاهی زودتر از کارت‌ها می‌رسد؛ کارت با نشانیِ خودش پیدا می‌شود
  await manager
    .locator('a[href^="/payments/"]:not([href*="/bills/"])', { hasText: 'لایروبی چاه' })
    .click()
  await manager.getByRole('link', { name: /پرداخت‌نشده/ }).click()
  const unpaid = manager.getByRole('table', { name: 'پرداخت‌نشده' })
  await expect(unpaid.getByRole('row')).toHaveCount(3)
  await unpaid.getByText('پروانه سرتاسری').click()
  await expect(manager.getByRole('img', { name: 'رسید پرداخت' })).toBeVisible()
  await manager.getByRole('button', { name: 'تایید', exact: true }).click()
  await manager.getByRole('button', { name: 'تایید پرداخت' }).click()
  await expect(manager.getByText('پرداخت تایید شد.')).toBeVisible()
  // مقصدِ «بازگشت» از وضعیتِ تازه‌ی قبض می‌آید؛ پیش از رسیدنش به فهرستِ «پرداخت‌نشده» می‌رفت (CI ِ 37c6299)
  const back = manager.getByRole('link', { name: 'بازگشت' })
  await expect(back).toHaveAttribute('href', /\/paid$/)
  await back.click()
  await expect(manager.getByRole('table', { name: 'پرداخت‌شده' }).getByRole('row')).toHaveCount(2)
  await manager.getByRole('link', { name: 'بازگشت' }).click()
  await expect(manager.getByRole('link', { name: /پرداخت‌نشده/ })).toContainText('۱ نفر')

  // ── تاریخچه با زمانِ پرداخت، در هر دو داشبورد ──
  await manager.goto('/payments')
  await manager.getByRole('link', { name: 'تاریخچه', exact: true }).click()
  await expect(manager.getByRole('cell', { name: 'لایروبی چاه' })).toBeVisible()
  await tenant.goto('/my-bills?view=history')
  await expect(tenant.getByText('لایروبی چاه').first()).toBeVisible()

  // ── ویرایش: واحد همان لحظه مبلغِ تازه را می‌بیند ──
  await issue(manager, 'سم‌پاشی', '150000')
  await manager.getByRole('button', { name: 'صدور قبض' }).click()
  await manager.getByRole('link', { name: 'ویرایش سم‌پاشی' }).click()
  await expect(manager.getByLabel('نام قبض')).toHaveValue('سم‌پاشی')
  await manager.getByLabel(/مبلغ کل/).fill('240000')
  await manager.getByRole('button', { name: 'ذخیره‌ی تغییرات' }).click()
  await expect(manager).toHaveURL(/\/bills$/)
  await tenant.goto('/my-bills')
  await expect(tenant.getByRole('listitem').filter({ hasText: 'سم‌پاشی' })).toContainText(
    /۱۶۰[,٬]۰۰۰/,
  )

  // ── پرداختِ یک‌جای دو قبض از درگاهِ آزمایشی ──
  await issue(manager, 'روشنایی حیاط', '30000')
  await manager.getByRole('button', { name: 'صدور قبض' }).click()
  await expect(manager.getByText('روشنایی حیاط')).toBeVisible()
  await tenant.goto('/my-bills')
  await tenant.getByLabel('انتخاب همه').check()
  await expect(tenant.getByRole('status').filter({ hasText: 'صورت‌حساب، جمعاً' })).toContainText(
    /۱۸۰[,٬]۰۰۰/,
  )
  await tenant.getByRole('button', { name: 'پرداخت آنلاین' }).click()
  await tenant.waitForURL(/\/my-bills/, { timeout: 15_000 })
  await expect(tenant.getByText('پرداخت با موفقیت انجام شد.')).toBeVisible()
  await tenant.getByRole('button', { name: 'باشه' }).click()
  await expect(tenant.getByText('صورت‌حساب پرداخت‌نشده‌ای ندارید.')).toBeVisible()

  // ── حذف با دلیل و تأییدِ دوباره؛ پولِ پرداخت‌شده بازپرداختِ معوق است ──
  await manager.goto('/bills')
  await manager.getByRole('button', { name: 'حذف روشنایی حیاط' }).click()
  await manager.getByPlaceholder('دلیل حذف').fill('اشتباه صادر شد')
  await manager.getByRole('button', { name: 'حذف قبض' }).click()
  await confirmed(manager, manager.getByText('قبض حذف شد.'))
  await expect(manager.getByText('روشنایی حیاط')).toHaveCount(0)
  await tenant.goto('/my-bills')
  await expect(tenant.getByText(/به شما برگرداند/)).toBeVisible()

  // ── گزارشِ هر دو داشبورد ──
  await manager.goto('/reports')
  await expect(manager.getByRole('heading', { name: 'سهم هر واحد' })).toBeVisible()
  await expect(manager.getByRole('link', { name: 'Excel' })).toHaveAttribute(
    'href',
    /^\/reports\/bills\.xlsx\?from=/,
  )
  await tenant.goto('/my-reports')
  await expect(tenant.getByRole('cell', { name: 'سم‌پاشی' })).toBeVisible()
  await expect(tenant.getByRole('cell', { name: 'نادر سرتاسری' })).toHaveCount(0)
})
