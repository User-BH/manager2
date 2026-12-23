import { expect, type Page } from '@playwright/test'

/**
 * تاریخِ تولد و کدِ ملی در «اطلاعات کاربری»، با کلیک و تایپِ واقعی (مرحلهٔ ۱۶ · فاز ۴). تا این‌ها پر نشوند هیچ داشبوردی باز
 * نیست؛ پس هر حسابی که در آزمون از صفر ساخته می‌شود از همین می‌گذرد. نام را خودِ آزمون پر می‌کند، اگر لازم باشد.
 */
export async function completePersonalInfo(page: Page) {
  if (!/\/profile$/.test(page.url())) await page.goto('/profile')

  // تقویم تایپ نمی‌پذیرد: سرآیندِ سال ← سالی گذشته ← روز
  await page.getByLabel('تاریخ تولد').click()
  await page.locator('.rmdp-header-values span').last().click()
  await page.locator('.rmdp-year-picker .rmdp-day:not(.rmdp-disabled)').first().click()
  await page
    .locator('.rmdp-day-picker .rmdp-day:not(.rmdp-disabled):not(.rmdp-day-hidden)')
    .first()
    .click()
  await page.getByLabel('کد ملی').fill('0012345679')

  const saved = page.waitForResponse(
    (r) => new URL(r.url()).pathname.endsWith('/profile') && r.request().method() === 'PUT',
  )
  await page.getByRole('button', { name: 'ذخیره اطلاعات شخصی' }).click()
  expect((await saved).status()).toBe(200)
}
