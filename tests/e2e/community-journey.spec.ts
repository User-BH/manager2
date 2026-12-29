import { expect, test } from '@playwright/test'
import { signedIn } from './accounts'

/**
 * امورِ عمومی در مرورگرِ واقعی — ۱۶/۱۰ (سندهای مدیر و واحد).
 *
 * قاعده‌های دسترسی، ظرفیت، سقف و هم‌زمانی در PHPUnit‌اند (`RulesBoardTest`، `CommunityCasesTest`، `AmenityBookingTest`)؛ این‌جا سه سفر:
 * قانون با PDF در تابلوی واحد دیده و دانلود می‌شود، شکایت با پاسخِ آماده جواب می‌گیرد، و نوبتِ مشاع رزرو، پر، و با دلیل لغو می‌شود.
 *
 * پیش‌نیاز: `E2eSeeder::COMMUNITY_*`، برای هر موتور یک مجتمع.
 */
const ACCOUNTS: Record<string, [string, string]> = {
  chromium: ['09120000191', '09120000194'],
  firefox: ['09120000192', '09120000195'],
  webkit: ['09120000193', '09120000196'],
}

test('آیین‌نامه، شکایت و رزرو مشاع از دو سو', async ({ browser }, testInfo) => {
  test.setTimeout(180_000)
  const run = `${testInfo.retry + testInfo.repeatEachIndex * 10}`
  const [managerPhone, tenantPhone] = ACCOUNTS[testInfo.project.name] ?? ACCOUNTS.chromium
  const manager = await signedIn(browser, managerPhone)
  const tenant = await signedIn(browser, tenantPhone)

  // ── آیین‌نامه: دو کارت برای مدیر، خودِ تابلو برای واحد ──
  const rule = `سکوت شبانه ${run}`
  await manager.goto('/rules')
  await manager.getByRole('link', { name: /ایجاد آیین‌نامه و مقررات/ }).click()
  await manager
    .getByRole('main')
    .getByRole('link', { name: /^قوانین/ })
    .click()
  await manager.getByRole('button', { name: 'قانون جدید' }).click()
  const entry = manager.getByRole('dialog')
  await entry.getByLabel('عنوان').fill(rule)
  await entry.getByLabel('متن قانون').fill('از ساعت ۲۳ تا ۷ صبح سکوت را رعایت کنیم.')
  await entry.locator('input[type="file"]').setInputFiles({
    name: 'rules.pdf',
    mimeType: 'application/pdf',
    buffer: Buffer.from('%PDF-1.4\n%sakena\n'),
  })
  await entry.getByRole('button', { name: 'انتشار' }).click()
  await expect(entry).toBeHidden()

  await tenant.goto('/rules')
  const billboard = tenant.getByRole('listitem').filter({ hasText: rule })
  await expect(billboard.getByRole('heading', { name: rule })).toBeVisible()
  await expect(tenant.getByRole('link', { name: /ایجاد/ })).toHaveCount(0)
  // کارت با کلیک تمام‌صفحه باز می‌شود، با متن و فایل («جزئیات ۲»، بندِ ۶)
  await billboard.getByRole('button', { name: new RegExp(rule) }).click()
  const reader = tenant.getByRole('dialog', { name: rule })
  await expect(reader.getByText('سکوت را رعایت کنیم')).toBeVisible()
  const download = tenant.waitForEvent('download')
  await reader.getByRole('link', { name: 'دانلود' }).click()
  expect((await download).suggestedFilename()).toBe('rules.pdf')
  await reader.getByRole('button', { name: 'بستن' }).click()
  await expect(reader).toBeHidden()

  // ── شکایت: کارتِ «ایجاد» برای واحد بسته است؛ پاسخِ آماده به او می‌رسد ──
  const complaint = `سر و صدای کارگاه ${run}`
  await tenant.goto('/complaints')
  await expect(tenant.getByRole('link', { name: /ایجاد شکایات/ })).toHaveCount(0)
  await expect(tenant.getByRole('link', { name: /شکایات دریافتی/ })).toHaveCount(0)
  await tenant
    .getByRole('main')
    .getByRole('link', { name: /ثبت شکایات/ })
    .click()
  // فرم در صفحه‌ی خودش، با واحدهای کنارِ هم و چند فایل («جزئیات ۵»، بندِ ۱۰)
  await tenant.getByRole('link', { name: 'ثبت شکایت' }).click()
  await expect(tenant).toHaveURL(/\/complaints\/list\/new$/)
  await tenant.getByLabel('عنوان').fill(complaint)
  await tenant.getByLabel('دسته').selectOption({ index: 1 })
  await tenant.getByLabel('شرح').fill('هر روز قبل از ۸ صبح شروع می‌شود.')
  await tenant.getByLabel('واحد مرتبط').selectOption({ label: 'واحدهای انتخابی' })
  await tenant.getByRole('group', { name: 'واحدهای مرتبط' }).getByRole('checkbox').first().check()
  const pdf = (name: string) => ({
    name,
    mimeType: 'application/pdf',
    buffer: Buffer.from('%PDF-1.4\n%sakena\n'),
  })
  await tenant.locator('input[type="file"]').setInputFiles([pdf('a.pdf'), pdf('b.pdf')])
  await tenant.getByRole('button', { name: 'ثبت', exact: true }).click()
  await expect(tenant).toHaveURL(/\/complaints\/list$/)
  await tenant.getByRole('link', { name: new RegExp(complaint) }).click()
  await expect(tenant.getByRole('heading', { name: complaint })).toBeVisible()
  await expect(tenant.getByRole('list', { name: 'پیوست‌ها' }).getByRole('listitem')).toHaveCount(2)
  await tenant.locator('input[aria-label="افزودن فایل جدید"]').setInputFiles([pdf('c.pdf')])
  await tenant.getByRole('button', { name: 'بارگذاری' }).click()
  await expect(tenant.getByRole('list', { name: 'پیوست‌ها' }).getByRole('listitem')).toHaveCount(3)

  await manager.goto('/complaints')
  await manager
    .getByRole('main')
    .getByRole('link', { name: /شکایات دریافتی/ })
    .click()
  const row = manager.getByRole('link', { name: new RegExp(complaint) })
  await expect(row).toContainText('پروانه')
  await row.click()
  const quick = manager.getByRole('group', { name: 'پاسخ‌های آماده' }).getByRole('button').first()
  const reply = (await quick.innerText()).trim()
  await quick.click()
  await manager.getByRole('button', { name: 'ارسال', exact: true }).click()
  await expect(manager.getByRole('list', { name: 'گفت‌وگو' })).toContainText(reply)
  await tenant.reload()
  await expect(tenant.getByRole('list', { name: 'گفت‌وگو' })).toContainText(reply)

  // ── مشاع: مدیر تعریف می‌کند، واحد نوبت می‌گیرد، مدیر رزروکننده را می‌بیند و با دلیل لغو می‌کند ──
  const amenity = `استخر ${run}`
  await manager.goto('/amenities/manage')
  await manager.getByRole('link', { name: 'ایجاد', exact: true }).click()
  await manager.getByLabel('نام مشاع').fill(amenity)
  // تا «بدون لینک» انتخاب نشود روز و ساعت بسته است
  await expect(manager.getByRole('checkbox', { name: 'شنبه', exact: true })).toBeDisabled()
  await manager.getByLabel('نوع رزرو').selectOption({ label: 'بدون لینک' })
  for (const day of ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه']) {
    await manager.getByRole('checkbox', { name: day, exact: true }).check()
  }
  await manager.getByRole('button', { name: 'ایجاد مشاع' }).click()
  await expect(manager).toHaveURL(/\/amenities\/manage$/)

  await tenant.goto('/amenities/list')
  // تصویری داده نشد؛ سیستم خودش منظره‌ی استخر را گذاشته است
  const card = tenant.getByRole('link', { name: new RegExp(amenity) })
  await expect(card.locator('[data-default-cover="pool"]')).toBeVisible()
  await card.click()
  await tenant.getByRole('tab').nth(1).click()
  await tenant
    .getByRole('button', { name: /، خالی$/ })
    .first()
    .click()
  await tenant.getByRole('button', { name: 'رزرو کن' }).click()
  await expect(tenant.getByRole('button', { name: /، نوبت شما$/ })).toBeVisible()

  await manager
    .getByRole('listitem')
    .filter({ hasText: amenity })
    .getByRole('link', { name: /رزروها/ })
    .click()
  const booking = manager.getByRole('list', { name: 'رزروها' }).getByRole('listitem')
  await expect(booking).toContainText('پروانه')
  await booking.getByRole('button', { name: /لغو نوبت/ }).click()
  await manager.getByPlaceholder('دلیل لغو').fill('تعمیر تصفیه‌خانه')
  await manager.getByRole('button', { name: 'لغو کن' }).click()
  await expect(booking).toContainText('دلیل: تعمیر تصفیه‌خانه')

  await tenant.goto('/amenities/mine')
  await expect(
    tenant.getByRole('list', { name: 'رزروهای من' }).getByRole('listitem').first(),
  ).toContainText('تعمیر تصفیه‌خانه')

  await Promise.all([manager, tenant].map((page) => page.context().close()))
})
