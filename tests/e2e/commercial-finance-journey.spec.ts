import { expect, test } from '@playwright/test'
import { pickDate, signedIn } from './accounts'

/**
 * مالیِ تجاری در دو داشبوردِ باز — ۱۶/۹ (سندهای «تجاری - مدیر» و «تجاری - واحد»، مالی): تعیین و صدورِ اجاره، اصلاح و
 * حذفی که همان لحظه به واحد می‌رسد، هزینه با تاریخچه، دفترِ خصوصیِ واحد، و گزارش‌ها با فایلِ واقعی.
 *
 * محاسبه‌ها و مرزها در `RentTest` و `LedgerTest`. پیش‌نیاز: `E2eSeeder::FINANCE_*`؛ برای هر موتور یک مجتمعِ جدا.
 */
const ACCOUNTS: Record<string, [manager: string, tenant: string]> = {
  chromium: ['09120000181', '09120000184'],
  firefox: ['09120000182', '09120000185'],
  webkit: ['09120000183', '09120000186'],
}

test('اجاره‌بها، هزینه و درآمد، و گزارش‌ها در هر دو داشبورد', async ({ browser }, testInfo) => {
  test.setTimeout(180_000)
  const [managerPhone, tenantPhone] = ACCOUNTS[testInfo.project.name] ?? ACCOUNTS.chromium
  const manager = await signedIn(browser, managerPhone)
  const tenant = await signedIn(browser, tenantPhone)

  // ── تعیین: مبلغ به ریال ──
  await manager.goto('/rent')
  await manager.getByRole('link', { name: /تعیین اجاره‌بها/ }).click()
  await manager.getByRole('button', { name: 'ویرایش اجاره‌ی واحد ۱' }).click()
  await manager.getByLabel('اجاره ماهانه (ریال)').fill('50000000')
  await manager.getByRole('button', { name: 'ذخیره', exact: true }).click()
  await expect(manager.getByRole('cell', { name: /۵۰[,٬]۰۰۰[,٬]۰۰۰/ })).toBeVisible()

  // ── صدور: واحدِ ۱ آماده، واحدِ ۲ با دلیل بیرون می‌ماند ──
  await manager.goto('/rent/issue')
  await manager.getByRole('link', { name: 'صدور اجاره‌ی ماه' }).click()
  await expect(manager.getByText('۱ واحد در این صدور نیست')).toBeVisible()
  await pickDate(manager, 'مهلت پرداخت')
  await manager.getByRole('button', { name: 'صدور اجاره‌بها' }).click()
  await expect(manager.getByText(/واحد 2: مبلغ اجاره تعیین نشده است/).last()).toBeVisible()
  await manager.getByRole('button', { name: 'باشه' }).click()
  await expect(manager.getByRole('link', { name: 'ویرایش اجاره‌بها' })).toBeVisible()

  // ── واحد: همان لحظه، به ریال ──
  await tenant.goto('/my-bills')
  await expect(tenant.getByRole('listitem').filter({ hasText: 'اجاره‌بها' })).toContainText(
    /۵۰[,٬]۰۰۰[,٬]۰۰۰/,
  )

  // ── اصلاح، به ریال ──
  await manager.getByRole('link', { name: 'ویرایش اجاره‌بها' }).click()
  await expect(manager.getByLabel('واحد ۱')).toHaveValue('50000000')
  await manager.getByLabel('واحد ۱').fill('45000000')
  await manager.getByRole('button', { name: 'ذخیره‌ی تغییرات' }).click()
  await expect(manager).toHaveURL(/\/rent\/issue$/)
  await tenant.goto('/my-bills')
  await expect(tenant.getByRole('listitem').filter({ hasText: 'اجاره‌بها' })).toContainText(
    /۴۵[,٬]۰۰۰[,٬]۰۰۰/,
  )

  // ── صدورِ خودکار ──
  await manager.getByRole('link', { name: 'صدور خودکار' }).click()
  await manager.getByLabel('روز صدور در هر ماه').selectOption('5')
  await manager.getByRole('button', { name: 'ذخیره', exact: true }).click()
  await expect(manager.getByText(/^صدور بعدی: ۵ /)).toBeVisible()

  // ── هزینه‌ی مدیر: ثبت، ویرایش با تاریخچه ──
  await manager.goto('/expenses')
  await manager.getByRole('link', { name: 'ثبت هزینه' }).click()
  await manager.getByLabel('نام هزینه').fill('تعمیر پله‌برقی')
  await manager.getByLabel('مبلغ (ریال)').fill('7000000')
  await manager.getByLabel('دسته‌بندی').selectOption({ label: 'تعمیرات' })
  await manager.getByRole('button', { name: 'ثبت هزینه' }).click()
  await expect(manager.getByRole('cell', { name: 'تعمیر پله‌برقی', exact: true })).toBeVisible()
  await manager.getByRole('link', { name: 'ویرایش تعمیر پله‌برقی' }).click()
  await manager.getByLabel('مبلغ (ریال)').fill('9000000')
  await manager.getByRole('button', { name: 'ذخیره‌ی تغییرات' }).click()
  await manager.getByRole('button', { name: 'تاریخچه‌ی تعمیر پله‌برقی' }).click()
  await expect(
    manager.getByRole('dialog').getByText(/مبلغ: .*۷[,٬]۰۰۰[,٬]۰۰۰.*۹[,٬]۰۰۰[,٬]۰۰۰/),
  ).toBeVisible()
  await manager.keyboard.press('Escape')

  // ── دفترِ واحد جداست: نه هزینه‌ی مدیر را می‌بیند، نه مدیر مالِ او را ──
  await tenant.goto('/my-expenses')
  await expect(tenant.getByText('هزینه‌ای با این فیلترها نیست.')).toBeVisible()
  await tenant.goto('/my-incomes')
  await tenant.getByRole('link', { name: 'ثبت درآمد' }).click()
  await tenant.getByLabel('نام درآمد').fill('فروش روز')
  await tenant.getByLabel('مبلغ (ریال)').fill('12000000')
  await tenant.getByLabel('دسته‌بندی').selectOption({ label: 'فروش حضوری' })
  await tenant.getByRole('button', { name: 'ثبت درآمد' }).click()
  await expect(tenant.getByRole('cell', { name: 'فروش روز', exact: true })).toBeVisible()
  await manager.goto('/incomes')
  await expect(manager.getByText('درآمدی با این فیلترها نیست.')).toBeVisible()

  // ── گزارش‌ها: مدیر چهار کارت، واحد سه کارت؛ فایل واقعاً می‌آید ──
  await manager.goto('/reports')
  await expect(manager.locator('main').getByRole('listitem')).toHaveCount(4)
  await manager.goto('/reports/rent')
  await expect(manager.getByRole('cell', { name: 'پروانه سرتاسری' })).toBeVisible()
  await manager.goto('/reports/expenses')
  await expect(manager.getByRole('cell', { name: 'تعمیر پله‌برقی', exact: true })).toBeVisible()
  const pdf = await manager.getByRole('link', { name: 'PDF' }).getAttribute('href')
  const file = await manager.request.get(pdf ?? '')
  expect(file.headers()['content-type']).toContain('application/pdf')
  await tenant.goto('/my-reports')
  await expect(tenant.locator('main').getByRole('listitem')).toHaveCount(3)
  await tenant
    .locator('main')
    .getByRole('link', { name: /درآمدها/ })
    .click()
  await expect(tenant.getByRole('cell', { name: 'فروش روز', exact: true })).toBeVisible()

  // ── حذفِ اجاره: از داشبوردِ واحد هم می‌رود ──
  await manager.goto('/rent/issue')
  await manager.getByRole('button', { name: 'حذف اجاره‌بها' }).click()
  await manager.getByPlaceholder('دلیل حذف (اختیاری)').fill('اشتباه صادر شد')
  await manager.getByRole('dialog').getByRole('button', { name: 'حذف اجاره‌بها' }).click()
  await expect(manager.getByText('اجاره‌بها حذف شد.')).toBeVisible()
  await expect(manager.getByText('دلیل حذف: اشتباه صادر شد')).toBeVisible()
  await tenant.goto('/my-bills')
  await expect(tenant.getByText('صورت‌حساب پرداخت‌نشده‌ای ندارید.')).toBeVisible()

  // ── همان ماه دوباره صادر می‌شود، برای واحدِ انتخابی ──
  await manager.getByRole('link', { name: 'صدور اجاره‌ی ماه' }).click()
  await pickDate(manager, 'مهلت پرداخت')
  await manager.getByLabel('واحدها', { exact: true }).selectOption('some')
  await manager.getByRole('checkbox', { name: /^واحد ۱ / }).check()
  await manager.getByRole('button', { name: 'صدور اجاره‌بها' }).click()
  await expect(manager.getByRole('link', { name: 'ویرایش اجاره‌بها' })).toBeVisible()
  await tenant.goto('/my-bills')
  await expect(tenant.getByRole('listitem').filter({ hasText: 'اجاره‌بها' })).toHaveCount(1)
})
