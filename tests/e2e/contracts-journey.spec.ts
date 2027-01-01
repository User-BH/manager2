import { expect, test } from '@playwright/test'
import { signedIn } from './accounts'

/**
 * قراردادها و فضاهای تبلیغاتیِ مجتمعِ تجاری — ۱۶/۱۱ (سندهای «تجاری - مدیر»، مدیریت ۲ و ۴، و «تجاری - واحد»).
 *
 * مرزِ دسترسی، تداخل و هشدارها در `ContractsTest` و `AdSpacesTest`؛ این‌جا همان راهی که آدم‌ها می‌روند: اجاره‌ی قرارداد خودش در
 * «تعیین اجاره‌بها» با دکمه‌ی «اعمال» می‌نشیند، پوشه‌ی واحد را مدیر نمی‌بیند، و برندِ رزروشده در دفترچه تلفن می‌آید.
 *
 * پیش‌نیاز: `E2eSeeder::DOCUMENTS`. یک مجتمع برای همه‌ی موتورها؛ پس نام‌ها یکتا و مبلغ‌ها برای هر موتور جداست.
 */
const MANAGER = '09120000151'
const TENANT = '09120000153'

const PDF = {
  name: 'contract.pdf',
  mimeType: 'application/pdf',
  buffer: Buffer.from('%PDF-1.4\n%sakena\n1 0 obj\n<<>>\nendobj\n%%EOF\n'),
}

test('قرارداد یک نفر، پوشه‌های خصوصی واحد، و فضای تبلیغاتی', async ({ browser }, testInfo) => {
  test.setTimeout(180_000)
  const engine = `${testInfo.project.name} ${testInfo.retry + testInfo.repeatEachIndex * 10}`
  const rent = 60_000_000 + (Date.now() % 9_000) * 1_000
  const manager = await signedIn(browser, MANAGER)
  const tenant = await signedIn(browser, TENANT)

  // ── جدولِ افراد ← قراردادِ مستأجر ──
  await manager.goto('/contracts')
  await manager.getByPlaceholder('نام، موبایل یا شماره واحد…').fill('مستأجر')
  await expect(manager.getByRole('row')).toHaveCount(2)
  await manager.getByRole('link', { name: 'اسناد مستأجر' }).click()
  await manager.getByLabel('اجاره‌بهای ماهانه (ریال)').fill(String(rent))
  await manager.getByRole('button', { name: 'ذخیره‌ی مبالغ' }).click()
  await expect(manager.getByText('مبالغ قرارداد ثبت شد.')).toBeVisible()

  // ── پوشه در پوشه، با فایل و توضیح ──
  const folder = `اجاره‌نامه ${engine}`
  await manager.getByRole('button', { name: 'پوشه‌ی جدید' }).click()
  await manager.getByPlaceholder('نام پوشه').fill(folder)
  await manager.getByRole('button', { name: 'ساختن' }).click()
  await manager.getByRole('button', { name: `بازکردن پوشه‌ی ${folder}` }).click()
  await expect(manager.getByText('این پوشه خالی است.')).toBeVisible()
  await manager.getByRole('main').locator('input[type=file]').setInputFiles(PDF)
  await manager.getByLabel('توضیح contract.pdf').fill('نسخه‌ی امضاشده')
  await manager.getByRole('button', { name: 'بارگذاری ۱ فایل' }).click()
  const files = manager.getByRole('list', { name: 'فایل‌ها' })
  await expect(files.getByText('نسخه‌ی امضاشده')).toBeVisible()
  const url = await files.getByRole('link', { name: 'دانلود contract.pdf' }).getAttribute('href')
  expect((await manager.request.get(url ?? '')).status()).toBe(200)
  expect((await tenant.request.get(url ?? '')).status()).toBe(403)
  // بازگشتِ مرورگر یک پوشه بالا می‌رود
  await manager.goBack()
  await expect(manager.getByRole('button', { name: `بازکردن پوشه‌ی ${folder}` })).toBeVisible()
  // آیکون‌های کنارِ مسیر همان تاریخچه را می‌پیمایند («جزئیات ۸»، بندِ ۸)
  await manager.getByRole('button', { name: 'رفتن به پوشه‌ی بعدی' }).click()
  await expect(files.getByText('نسخه‌ی امضاشده')).toBeVisible()
  await manager.getByRole('button', { name: 'بازگشت به پوشه‌ی قبلی' }).click()
  await expect(manager.getByRole('button', { name: 'بازگشت به پوشه‌ی قبلی' })).toBeDisabled()
  // از ابتدای مسیر، بازگشتِ گوشی از خودِ صفحه بیرون می‌رود
  await manager.goBack()
  await expect(manager).toHaveURL(/\/contracts(\?.*)?$/)
  await manager.goForward()
  await expect(manager.getByRole('button', { name: `بازکردن پوشه‌ی ${folder}` })).toBeVisible()

  // ── همان مبلغ در «تعیین اجاره‌بها» ──
  await manager.goto('/rent/amounts')
  await manager.getByRole('button', { name: 'ویرایش اجاره‌ی واحد ۷۱' }).click()
  const amount = manager.getByLabel('اجاره ماهانه (ریال)')
  await amount.fill('۱۲ab')
  await expect(amount).toHaveValue('12')
  await manager
    .getByRole('dialog')
    .getByRole('button', { name: /^اعمال اجاره‌بها مستأجر/ })
    .click()
  await expect(amount).toHaveValue(String(rent))
  await manager.keyboard.press('Escape')
  await expect(manager.getByRole('dialog')).toBeHidden()
  // همه‌ی واحدها با یک دکمه، پس از تأیید
  await manager.getByRole('button', { name: 'اعمال اجاره‌بها مستأجر' }).click()
  await manager.getByRole('button', { name: 'بله، اعمال شود' }).click()
  await expect(manager.getByText(/از قراردادها اعمال شد|با قراردادها یکی است/)).toBeVisible()
  // واحدهای بی قرارداد نام برده می‌شوند
  await expect(manager.getByText(/برای این واحدها اجاره‌بهایی نبود/)).toBeVisible()
  await manager.getByRole('button', { name: 'باشه' }).click()
  await expect(
    manager
      .getByRole('row', { name: /^۷۱ / })
      .getByText(rent.toLocaleString('fa-IR').replace(/٬/g, ',')),
  ).toBeVisible()

  // ── واحد: پوشه‌ی خودش، نادیدنی برای مدیر ──
  const own = `مدارک من ${engine}`
  await tenant.goto('/contracts')
  await expect(tenant.getByText(folder)).toHaveCount(0)
  await tenant.getByRole('button', { name: 'پوشه‌ی جدید' }).click()
  await tenant.getByPlaceholder('نام پوشه').fill(own)
  await tenant.getByRole('button', { name: 'ساختن' }).click()
  await expect(tenant.getByRole('button', { name: `بازکردن پوشه‌ی ${own}` })).toBeVisible()
  await manager.goto('/contracts/general')
  await expect(manager.getByRole('button', { name: 'پوشه‌ی جدید' })).toBeVisible()
  await expect(manager.getByText(own)).toHaveCount(0)
  await tenant.getByRole('button', { name: `حذف پوشه‌ی ${own}` }).click()
  await tenant.getByRole('button', { name: 'حذف کن' }).click()
  await expect(tenant.getByRole('button', { name: `بازکردن پوشه‌ی ${own}` })).toHaveCount(0)

  // ── فضای تبلیغاتی: ایجاد، قراردادِ سه‌ماهه و دفترچه تلفن ──
  const board = `بیلبورد ${engine}`
  const brand = `برند ${engine}`
  await manager.goto('/ad-spaces')
  await manager.getByRole('link', { name: /ایجاد فضای تبلیغاتی/ }).click()
  await manager.getByRole('link', { name: 'ایجاد', exact: true }).click()
  await manager.getByLabel('نام فضا').fill(board)
  await manager.getByLabel('نوع فضا').selectOption('billboard')
  // دو جا: یکی برای واحدها، یکی برای بیرون («جزئیات ۴»، بندِ ۱۰)
  await manager.getByLabel('تعداد کل جاها').fill('2')
  await manager.getByLabel('چند جا برای واحدهای مجتمع').fill('1')
  await manager.getByLabel('قیمت هر جا به ریال').fill('20000000')
  await manager.getByLabel(/بعد از ایجاد، فرم قرارداد/).check()
  await manager.getByRole('button', { name: 'ایجاد فضا' }).click()
  const booking = manager.getByRole('dialog')
  await booking.getByLabel('نام برند').fill(brand)
  await booking.getByLabel('شماره موبایل یا شماره دفتر').fill('02155667788')
  await booking.getByRole('button', { name: 'سه ماه' }).click()
  await expect(booking.getByText(/^۶۰.۰۰۰.۰۰۰ ریال$/)).toBeVisible()
  await booking.getByRole('button', { name: 'ثبت قرارداد' }).click()
  await expect(booking).toBeHidden()
  const deals = manager.getByRole('list', { name: 'قراردادها' })
  await expect(deals.getByText('در حال نمایش')).toBeVisible()

  // ── دریافتی، زمان‌بندی و گزارش («جزئیات ۳»، بندِ ۱۹) ──
  await deals.getByRole('button', { name: `ثبت دریافتی ${brand}` }).click()
  await booking.getByLabel('مبلغ به ریال').fill('20000000')
  await booking.getByRole('button', { name: 'ثبت دریافتی' }).click()
  await expect(booking).toBeHidden()
  await expect(deals.getByText(/مانده ۴۰.۰۰۰.۰۰۰ ریال/)).toBeVisible()
  await manager.goto('/ad-spaces/schedule')
  await expect(
    manager.getByRole('list', { name: 'تبلیغ‌های این روز' }).getByText(brand),
  ).toBeVisible()
  await manager.goto('/ad-spaces/report')
  await expect(manager.getByRole('row', { name: new RegExp(board) })).toContainText('۲۰')
  await manager.goto('/ad-spaces/contracts')
  await manager.getByPlaceholder(/برند، شماره قرارداد/).fill(brand)
  await expect(manager.getByRole('listitem', { name: brand })).toBeVisible()
  await manager.goto('/phone-book')
  await manager
    .getByPlaceholder(/جستجو|نام/)
    .first()
    .fill(brand)
  await expect(manager.getByText(new RegExp(`تبلیغات ${brand}`)).first()).toBeVisible()

  // ── واحد: انتخابِ جا، برگشت (جا آزاد می‌شود)، انتخابِ دوباره و رسید؛ مدیر تایید می‌کند («جزئیات ۴»، بندِ ۱۰) ──
  await tenant.goto('/ad-spaces')
  await tenant.getByRole('link', { name: new RegExp(board) }).click()
  await tenant.getByRole('button', { name: /جای ۱، خالی/ }).click()
  await expect(tenant.getByRole('timer', { name: 'مهلت پرداخت' })).toBeVisible()
  await tenant.getByRole('link', { name: 'بازگشت' }).click()
  await tenant.getByRole('link', { name: new RegExp(board) }).click()
  await tenant.getByRole('button', { name: /جای ۱، خالی/ }).click()
  await tenant.getByRole('button', { name: /کارت‌به‌کارت و رسید/ }).click()
  await tenant.getByLabel('فایل رسید').setInputFiles({
    name: 'resid.png',
    mimeType: 'image/png',
    buffer: Buffer.from(
      'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
      'base64',
    ),
  })
  await tenant.getByRole('button', { name: 'فرستادن رسید برای مدیر' }).click()
  await expect(tenant.getByText('منتظر تایید رسید').first()).toBeVisible()

  await manager.goto('/ad-spaces/list')
  await manager.getByRole('link', { name: new RegExp(`${board}.*رسید منتظر تایید`) }).click()
  await manager.getByRole('link', { name: 'مشاهده کل جاهای واحدها و خریدارها' }).click()
  await manager.getByRole('button', { name: /^تایید رسید/ }).click()
  await expect(
    manager.getByRole('list', { name: 'رزروهای واحدها' }).getByText('خریداری شده').first(),
  ).toBeVisible()
  await tenant.getByRole('link', { name: 'تاریخچه' }).click()
  await expect(tenant.getByRole('list', { name: 'تاریخچه' }).getByText(board)).toBeVisible()

  // ── حذفِ فضا قرارداد و رزروش را هم می‌بندد ──
  await manager.goto('/ad-spaces/list')
  await manager.getByRole('link', { name: new RegExp(board) }).click()
  await manager.getByRole('button', { name: 'حذف فضا' }).click()
  await manager.getByRole('button', { name: 'حذف کن' }).click()
  await expect(manager).toHaveURL(/\/ad-spaces\/list$/)
  await expect(manager.getByRole('link', { name: new RegExp(board) })).toHaveCount(0)

  await Promise.all([manager, tenant].map((page) => page.context().close()))
})
