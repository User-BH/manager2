import { expect, test, type Page } from '@playwright/test'
import { confirmed, signedIn } from './accounts'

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

/** رفتن از منوی همان داشبوردِ باز؛ نخستین درخواستِ پس از تغییر، زمینه‌ی تازه را می‌آورد */
async function follow(page: Page, link: string) {
  await page
    .getByRole('link', { name: link, exact: true })
    .filter({ visible: true })
    .first()
    .click()
}

test('دادن و گرفتن دسترسی، و مدیر اصلی شدن، در داشبورد باز بلافاصله دیده می‌شود', async ({
  browser,
}, testInfo) => {
  test.setTimeout(180_000)
  const [primaryPhone, memberPhone] = ACCOUNTS[testInfo.project.name] ?? ACCOUNTS.chromium
  const manager = await signedIn(browser, primaryPhone)
  const member = await signedIn(browser, memberPhone)
  const addGuard = member.getByRole('button', { name: 'ایجاد', exact: true })

  await member.goto('/guards/manage')
  await expect(member.getByText('این بخش برای شما باز نیست.')).toBeVisible()
  await expect(addGuard).toHaveCount(0)

  // ── مدیرِ فرعی: دو دسترسی ──
  await manager.goto('/managers')
  await manager.getByRole('link', { name: /تعیین مدیران مجتمع/ }).click()
  await manager.getByRole('link', { name: /ایجاد مدیر فرعی/ }).click()
  await manager.getByRole('button', { name: `دسترسی‌های ${MEMBER}` }).click()
  await manager.getByRole('checkbox', { name: /نگهبانی/ }).check()
  await manager.getByRole('checkbox', { name: /نظرسنجی/ }).check()
  // پنجره‌ی تأییدِ ورود (AUTH_PASSWORD_TIMEOUT=5) بسته شود؛ پس از کد، همان درخواستِ ردشده خودکار دوباره می‌رود
  await manager.waitForTimeout(6_000)
  await manager.getByRole('button', { name: 'ثبت دسترسی‌ها' }).click()
  const dialog = manager.getByRole('dialog', { name: 'تأیید دوباره' })
  await dialog.getByRole('button', { name: 'ارسال کد' }).click()
  const hint = await dialog.getByText(/کد محیط آزمایشی:/).innerText()
  await dialog.getByLabel('کد پیامک‌شده').fill((hint.match(/\d{6}/) ?? [''])[0])
  await dialog.getByRole('button', { name: 'تأیید', exact: true }).click()
  await expect(dialog).toBeHidden()
  await expect(manager.getByText('مدیر فرعی، ۲ دسترسی')).toBeVisible()

  // داشبوردِ باز خودش از نو بار می‌شود و همان منوی واحد می‌ماند
  await Promise.all([member.waitForEvent('load'), follow(member, 'مدیران مجتمع')])
  // بارِ دومِ همان داشبورد (زمینه‌ی تازه) گاهی در WebKit با این رفتن هم‌زمان می‌شود و آن را می‌بُرد
  await expect(async () => {
    await member.goto('/guards/manage')
    await expect(addGuard.first()).toBeVisible()
  }).toPass({ timeout: 45_000 })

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
  await member.goto('/guards/manage')
  await expect(member.getByText('این بخش برای شما باز نیست.')).toBeVisible()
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
