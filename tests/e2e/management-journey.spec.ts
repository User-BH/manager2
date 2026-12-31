import { expect, test, type Locator, type Page } from '@playwright/test'
import { pickDate } from './accounts'
import { completePersonalInfo } from './personal-info'

/**
 * سفرِ مدیریت در مرورگرِ واقعی — از ثبت‌نام تا خروج (مرحلهٔ ۵ · فاز ۸ · بندِ ۶۴).
 *
 * ─── 🔴 شکافی که اندازه‌گیری نشان داد ─────────────────────────────────────
 * از نُه سفرِ حیاتیِ بند (ثبت‌نام، ورود، پرداخت، کیف، اشتراک، ساختِ مجتمع،
 * ساختِ واحد، صدورِ شارژ، خروج)، فقط پرداخت و خروج در مرورگر طی می‌شدند.
 * ثبت‌نام و ساختِ مجتمع و واحد و صدورِ شارژ و اشتراک هیچ آزمونِ مرورگری
 * نداشتند.
 *
 * ─── چه چیزی واقعی است و چه چیزی نه ────────────────────────────────────────
 * - ثبت‌نام، ساختِ مجتمع، ساختِ واحد، صدورِ شارژ، اشتراک و خروج **با
 *   کلیک و تایپ در رابط** طی می‌شوند.
 * - ورود با `fetch` از داخلِ صفحه است، همان دلیلِ `financial-journey`:
 *   پازلِ کشویی در سه موتور شکننده است و پوششِ جدا دارد.
 * - قانونِ شارژ پیش‌شرط است و با API از داخلِ صفحه ساخته می‌شود؛ موضوعِ این
 *   آزمون صدورِ قبض است، نه فرمِ قانون.
 *
 * ─── پیش‌نیازِ محیط (CI همه را می‌سازد) ────────────────────────────────────
 * `DemoSeeder` (سوپرادمین)، `APP_ENV=local` و `SMS_DRIVER=log`
 * (تا کدِ ثبت‌نام در پاسخ بیاید)، و برای اشتراک:
 * `SUBSCRIPTION_GATEWAY=sandbox` و `PAYMENT_SANDBOX_ENABLED=true`.
 *
 * ⚠️ هر موتور و هر اجرا شماره و مجتمعِ خودش را دارد: دیتابیسِ محلی بینِ
 * اجراها می‌ماند و شماره‌ی تکراری ثبت‌نام را رد می‌کند.
 */

const ENGINE: Record<string, string> = { chromium: '1', firefox: '2', webkit: '3' }
const RUN = String(Date.now()).slice(-6)

function phoneFor(prefix: '0935' | '0936', project: string): string {
  return `${prefix}${RUN}${ENGINE[project] ?? '9'}`
}

/** فرمِ ورود و ثبت‌نام دو بار رسم می‌شود (دسکتاپ/موبایل)؛ فقط نسخه‌ی دیدنی. */
function visible(locator: Locator): Locator {
  return locator.filter({ visible: true }).first()
}

/**
 * ورودِ بی‌رمز (۲۰۲۶-۱۰-۳۰): شماره، سپس کدِ پیامکی (با درایورِ log کد در همان پاسخ است)؛ سوپر ادمینِ دمو از درِ مدیران
 * با نام کاربری و رمز.
 *
 * ⚠️ هر ورود حالا یک بار هم `login/verify` می‌زند و سقفِ آن پنج در دقیقه برای هر شماره است (کنترلِ امنیتیِ واقعی که دست
 * نمی‌خورد). شماره‌ی مدیرِ این فایل در یک دقیقه هم وارد می‌شود و هم کدِ پذیرشِ دعوت را تأیید می‌کند؛ پس اگر سرور ۴۲۹ بدهد،
 * آزمون مثلِ کاربر همان `Retry-After` را صبر می‌کند و همان کد را دوباره می‌فرستد — سقف دور زده نمی‌شود.
 */
async function signIn(page: Page, phone: string): Promise<number> {
  await page.goto('/auth')

  const post = (url: string, data: object) =>
    page.evaluate(
      async ({ url, data }) => {
        await fetch('/api/csrf-token', { credentials: 'include' })
        const xsrf = decodeURIComponent(
          (document.cookie.match(/XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '',
        )
        const res = await fetch(url, {
          method: 'POST',
          credentials: 'include',
          headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-XSRF-TOKEN': xsrf,
          },
          body: JSON.stringify(data),
        })
        return {
          status: res.status,
          retryAfter: Number(res.headers.get('Retry-After') ?? 0),
          code: ((await res.json().catch(() => ({}))) as { dev_code?: string }).dev_code,
        }
      },
      { url, data },
    )

  if (phone === '09120000001') {
    return (await post('/api/admin/login', { username: 'sakena.admin', password: 'password' }))
      .status
  }

  const start = await post('/api/login', { phone })
  if (start.status !== 200) return start.status

  let verified = await post('/api/login/verify', { code: start.code })
  if (verified.status === 429) {
    const wait = (verified.retryAfter || 60) * 1000 + 1_000
    test.setTimeout(test.info().timeout + wait)
    await page.waitForTimeout(wait)
    verified = await post('/api/login/verify', { code: start.code })
  }
  return verified.status
}

async function signedInPhone(page: Page): Promise<string | undefined> {
  return page.evaluate(
    async () =>
      (await (await fetch('/api/me', { credentials: 'include' })).json())?.user?.phone as
        string | undefined,
  )
}

// ⚠️ ترتیب مهم است: مجتمعِ گامِ دوم، مدیرِ گامِ سوم را می‌سازد

/**
 * «پیوستن» ← کدِ پیامکی ← «تأیید و پیوستن». پذیرشِ دعوت از ۱۲/۳ (بندِ ۱۵) همیشه کد می‌خواهد؛
 * ورود هم کد می‌خواهد (بی‌رمز، ۲۰۲۶-۱۰-۳۰)؛ کد از پاسخِ همان درخواست است (`devCode`، فقط محیطِ محلی با درایورِ log).
 */
async function acceptWithCode(page: Page) {
  const sent = page.waitForResponse(
    (r) =>
      /\/invitations\/\d+\/code$/.test(new URL(r.url()).pathname) &&
      r.request().method() === 'POST',
  )
  await page.getByRole('button', { name: 'پیوستن' }).click()
  const step = (await (await sent).json()) as { otpRequired?: boolean; devCode?: string | null }
  expect(step.otpRequired).toBe(true)
  expect(step.devCode, 'کد آزمایشی در این محیط برنگشت').toMatch(/^\d{6}$/)
  await page.getByLabel('کد تأیید').fill(step.devCode!)
  await page.getByRole('button', { name: 'تأیید و پیوستن' }).click()
}

test.describe.configure({ mode: 'serial' })

/**
 * پیوندِ دعوتِ مستقیمِ گامِ «واحد» برای گامِ «ثبت‌نام از پیوند» (مرحلهٔ ۱۰ · فاز ۵).
 *
 * ⚠️ دعوت در همان نشستِ مدیرِ گامِ واحد ساخته می‌شود، نه با ورودِ تازه: سقفِ ورودِ هر شماره پنج در دقیقه است
 * و شماره‌ی مدیر در این فایل همین حالا پنج بار وارد می‌شود — ورودِ ششم در اجرای محلی ۴۲۹ گرفت و آزمونِ خروج
 * را انداخت.
 */
let directInviteLink = ''

test.describe('سفر مدیریت', () => {
  test('ثبت‌نام با کد تأیید، و ورود با حساب جدید', async ({ page }, testInfo) => {
    const phone = phoneFor('0935', testInfo.project.name)

    await page.goto('/auth/register')

    // نام و نام خانوادگیِ جدا (مرحلهٔ ۹ · فاز ۳)
    await visible(page.getByPlaceholder('مثلاً علی')).fill('ساکن')
    await visible(page.getByPlaceholder('مثلاً محمدی')).fill('سرتاسری')
    await visible(page.getByPlaceholder('۰۹xxxxxxxxx')).fill(phone)
    await visible(page.getByRole('checkbox')).check()

    const sent = page.waitForResponse(
      (r) => /\/register$/.test(new URL(r.url()).pathname) && r.request().method() === 'POST',
    )
    await visible(page.getByRole('button', { name: /دریافت کد تایید/ })).click()

    const response = await sent
    expect(response.status(), await response.text()).toBe(200)
    const { dev_code: code } = (await response.json()) as { dev_code: string | null }

    expect(code, 'کد آزمایشی نیامد؛ APP_ENV=local و SMS_DRIVER=log لازم است.').toBeTruthy()

    // 🔴 کد با تایپِ واقعی در خانه‌ها وارد می‌شود، نه با فراخوانیِ مستقیمِ API
    const verified = page.waitForResponse((r) =>
      /\/register\/verify$/.test(new URL(r.url()).pathname),
    )
    await visible(page.getByLabel('رقم 1 کد')).click()
    await page.keyboard.type(String(code))

    expect((await verified).status()).toBeLessThan(300)

    // حسابِ تازه واقعاً ساخته شده و ثبت‌نام خودش واردش کرده (بی رمز، ۲۰۲۶-۱۰-۳۰)
    await page.waitForURL(/\/dashboard/)
    expect(await signedInPhone(page)).toBe(phone)

    // نام و شماره از ثبت‌نام آمده‌اند؛ تا تاریخِ تولد و کدِ ملی هم پر نشوند داشبورد بسته است (۱۶/۴)
    const lock = page.getByRole('alert').filter({ hasText: 'ابتدا اطلاعات شخصی را تکمیل کنید' })
    await expect(lock).toContainText('تاریخ تولد، کد ملی')
    await completePersonalInfo(page)

    // و به داشبوردِ اولیه با نامِ ساخته‌شده از دو بخش و راهنما می‌رسد — بی درخواستِ تکمیلِ نام
    await page.goto('/dashboard')
    await expect(lock).toHaveCount(0)
    await expect(
      page.getByRole('heading', { level: 1, name: 'ساکن سرتاسری، خوش آمدید' }),
    ).toBeVisible()
    await expect(page.getByRole('region', { name: 'راهنما' })).toBeVisible()
    await expect(page.getByText('نام و نام خانوادگی‌تان را جدا ثبت کنید.')).toHaveCount(0)
  })

  /*
   * مرحلهٔ ۹ · فاز ۶ (تصمیمِ کارفرما): ادمینِ کل دیگر حسابِ مدیر نمی‌سازد و
   * رمزش را نمی‌داند. مجتمع + دعوتِ امن؛ صاحبِ شماره با حسابِ خودش (همان که
   * گامِ اول با کدِ تأیید ساخت) دعوت را می‌پذیرد. پیوند پس از `#` است و فقط همین
   * یک بار دیده می‌شود.
   *
   * ⚠️ چرا مدیر همان ثبت‌نام‌کننده‌ی گامِ اول است، نه ثبت‌نامِ دوم: سقفِ نرخِ
   * `register` پنج در ساعت برای هر IP است و CI سه موتور را از یک IP می‌راند؛
   * ثبت‌نامِ دوم در هر موتور یعنی ۶ و شکستِ موتورِ سوم. مسیرِ مهمانِ پیوند
   * (پیش‌نمایش ← فرمِ ثبت‌نام) همین‌جا سنجیده می‌شود؛ خودِ ثبت‌نام در گامِ اول.
   */
  test('سوپرادمین مجتمع جدید می‌سازد و مدیرش با لینک دعوت می‌پیوندد', async ({
    page,
  }, testInfo) => {
    expect(await signIn(page, '09120000001')).toBe(200)
    const managerPhone = phoneFor('0935', testInfo.project.name)

    /*
     * دکمه‌ی «مجتمع جدید» با «جزئیات ۷» از پنل برداشته شد (هر ردیف فقط تعلیق، حذف و نمای کلی)؛ مجتمع و دعوتِ مدیر با همان API
     * ساخته می‌شود و پنل باید مجتمعِ تازه را نشان بدهد.
     */
    const name = `مجتمع سرتاسری ${RUN}-${ENGINE[testInfo.project.name] ?? '9'}`
    const made = await page.evaluate(
      async (body) => {
        const xsrf = decodeURIComponent(
          (document.cookie.match(/XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '',
        )
        const res = await fetch('/api/v1/system/complexes', {
          method: 'POST',
          credentials: 'include',
          headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': xsrf,
          },
          body: JSON.stringify(body),
        })
        return { status: res.status, link: ((await res.json()) as { link: string }).link }
      },
      { name, type: 'residential', admin_phone: managerPhone },
    )
    expect(made.status).toBe(201)
    const { link } = made
    expect(link).toMatch(/\/invite#[A-Za-z0-9_-]{43}$/)

    await page.goto('/system/complexes')
    await page.getByPlaceholder(/نام مجتمع/).fill(name)
    await expect(page.getByRole('row').filter({ hasText: name })).toContainText('بدون مدیر')

    // ── دارنده‌ی پیوند، بی‌نشست: پیوند فقط پیش‌نمایش است ──
    await page.context().clearCookies()
    await page.goto(link)
    await expect(page.getByRole('heading', { name: 'شما به یک مجتمع دعوت شده‌اید' })).toBeVisible()
    await expect(page.getByText(name)).toBeVisible()
    // توکن از نوارِ نشانی پاک شده است
    expect(new URL(page.url()).hash).toBe('')

    // دعوت‌شده‌ی بی‌حساب از همین‌جا به فرمِ ثبت‌نام می‌رسد
    await page.getByRole('link', { name: 'ثبت‌نام با همین شماره' }).click()
    await expect(page).toHaveURL(/\/auth\/register$/)
    await expect(visible(page.getByPlaceholder('مثلاً علی'))).toBeVisible()

    // ── ورود با حسابی که صاحبِ شماره خودش ساخت؛ دعوت منتظر است (OTP ِ ورود در این محیط خاموش است) ──
    expect(await signIn(page, managerPhone)).toBe(200)
    // دعوت‌های دریافتی در «درخواست عضویت» ِ داشبوردِ اولیه است (۱۵/۱)
    await page.goto('/membership')
    await expect(page.getByText(name)).toBeVisible()
    // پذیرش ولی همیشه کدِ پیامکی می‌خواهد (۱۲/۳، بندِ ۱۵)
    await acceptWithCode(page)

    // حالا مدیرِ همان مجتمع است: پوسته‌ی داشبورد با سایدبار
    await expect(page.locator('aside').first()).toBeAttached({ timeout: 15_000 })
    await expect(page.locator('[data-experience="registrant"]')).toHaveCount(0)
  })

  test('مدیر جدید واحد می‌سازد و شارژ دوره را صادر می‌کند', async ({ page }, testInfo) => {
    expect(await signIn(page, phoneFor('0935', testInfo.project.name))).toBe(200)

    // ── مدیرِ مجتمعِ تازه: یادآوریِ «اطلاعات مجتمع» تا نخستین تکمیل (مرحلهٔ ۱۰ · فاز ۷؛ بندِ ۷) ──
    await page.goto('/dashboard')
    const prompt = page.getByRole('status', { name: 'اطلاعات مجتمع خود را تکمیل کنید' })
    await expect(prompt).toBeVisible({ timeout: 15_000 })
    await prompt.getByRole('link', { name: /تکمیل/ }).click()
    await expect(page).toHaveURL(/\/settings\/information$/)
    // ۱۶/۵: الزامی و اختیاری در دو کادرِ جدا
    const required = page.getByRole('group', { name: 'اطلاعات الزامی' })
    await required.getByLabel('نوع ساختمان').selectOption({ index: 1 })
    await required.getByLabel('استان').selectOption('تهران')
    await required.getByLabel('شهر').fill('تهران')
    await required.getByLabel('آدرس کامل').fill('خیابان آزمون سرتاسری')
    await required.getByLabel('تعداد طبقات').fill('۵')
    await required.getByLabel('تعداد بلوک').fill('۱')
    await page.getByRole('button', { name: /^امکانات و تأسیسات/ }).click()
    await page.getByLabel('آسانسور', { exact: true }).check()
    await page.getByRole('button', { name: /ذخیره اطلاعات مجتمع/ }).click()
    await expect(page.getByText('اطلاعات مجتمع ذخیره شد.')).toBeVisible()
    await page.goto('/dashboard')
    await expect(page.locator('aside').first()).toBeAttached({ timeout: 15_000 })
    await expect(page.getByRole('status', { name: 'اطلاعات مجتمع خود را تکمیل کنید' })).toHaveCount(
      0,
    )

    // ── واحد: صفحه‌ی «واحدها» برداشته شده («جزئیات ۱»، بندِ ۱۲) و واحد معمولاً با عضویت ساخته می‌شود؛ همان API ──
    const made = await page.evaluate(async () => {
      const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '')
      const res = await fetch('/api/v1/units', {
        method: 'POST',
        credentials: 'include',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-XSRF-TOKEN': xsrf,
        },
        body: JSON.stringify({
          unit_number: '101',
          floor: 1,
          area: 90,
          residents_count: 3,
          coefficient: 1,
          occupancy_status: 'vacant',
        }),
      })
      return res.status
    })
    expect(made).toBe(201)

    // ── صدورِ قبض در رابط (۱۶/۸): مبلغِ کل، مهلت و تقسیم ──
    await page.goto('/bills')
    await page.getByRole('link', { name: 'صدور قبض' }).first().click()
    await page.getByLabel(/مبلغ کل/).fill('2500000')
    await pickDate(page, 'مهلت پرداخت')
    await page.getByRole('button', { name: 'پیش‌نمایش سهم‌ها' }).click()
    await expect(page.getByText(/سهم‌ها را پایین ببینید/)).toBeVisible()
    await page.getByRole('button', { name: 'صدور قبض' }).click()

    await expect(page.getByText(/صادر شد/).first()).toBeVisible()
    await expect(page).toHaveURL(/\/bills$/)
    await expect(
      page.getByText(/۲[,٬]۵۰۰[,٬]۰۰۰/).first(),
      'قبض واحد جدید با همان مبلغ دیده نشد.',
    ).toBeVisible()

    // ── دعوتِ مستقیم برای همین واحد، برای گامِ بعد (فقط Chromium؛ آن‌جا توضیح داده شده) ──
    if (testInfo.project.name === 'chromium') {
      // پیوندِ شخصی دیگر دکمه‌ی جدا ندارد (۱۶/۶: «ارسال دعوت» آن را داخلی می‌رساند)؛ همان API ِ دعوت آن را می‌دهد
      directInviteLink = await page.evaluate(
        async (phone) => {
          const xsrf = decodeURIComponent(
            (document.cookie.match(/XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '',
          )
          const headers = {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': xsrf,
          }
          const units = (await (
            await fetch('/api/v1/units', { credentials: 'include', headers })
          ).json()) as { data: { id: number }[] }
          const res = await fetch('/api/v1/residents', {
            method: 'POST',
            credentials: 'include',
            headers,
            body: JSON.stringify({ phone, role: 'tenant', unit_id: units.data[0].id }),
          })
          return ((await res.json()) as { link: string }).link
        },
        phoneFor('0936', testInfo.project.name),
      )
      expect(directInviteLink).toMatch(/\/invite#[A-Za-z0-9_-]{43}$/)
    }
  })

  /*
   * مرحلهٔ ۱۰ · فاز ۵ (بندِ ۹۰): دعوت‌شده‌ای که از پیوندِ دعوت ثبت‌نام می‌کند به داشبوردِ اولیه برنمی‌گردد.
   * سرور توکن را همراهِ کدِ ثبت‌نام می‌سنجد و عضویت را همان‌جا برقرار می‌کند؛ ورودِ بعدی داشبوردِ واحد است.
   *
   * ⚠️ فقط Chromium: سقفِ `register` پنج در ساعت برای هر IP است و CI سه موتور را از یک IP می‌راند — گامِ
   * اول سه ثبت‌نام می‌خورد، این یکی چهارمی است. قاعده‌ی سرور در `DirectInvitationRoutingTest` و فرستادنِ
   * توکن در `tests/js/publicJoin.test.tsx` برای همه سنجیده شده است.
   */
  test('دعوت‌شده از لینک ثبت‌نام می‌کند و مستقیم به داشبورد واحد می‌رسد', async ({
    page,
  }, testInfo) => {
    test.skip(testInfo.project.name !== 'chromium', 'سقف ثبت‌نام هر IP؛ قاعده در PHPUnit و Vitest')
    const invitee = phoneFor('0936', testInfo.project.name)

    // پیوند را مدیر در گامِ واحد ساخت (همان نشست؛ بی ورودِ تازه)
    const link = directInviteLink
    expect(link).toMatch(/\/invite#[A-Za-z0-9_-]{43}$/)

    // ── دارنده‌ی پیوند، بی‌حساب: ثبت‌نام از همان پیوند ──
    await page.context().clearCookies()
    await page.goto(link)
    await page.getByRole('link', { name: 'ثبت‌نام با همین شماره' }).click()
    await visible(page.getByPlaceholder('مثلاً علی')).fill('دعوت')
    await visible(page.getByPlaceholder('مثلاً محمدی')).fill('شده')
    await visible(page.getByPlaceholder('۰۹xxxxxxxxx')).fill(invitee)
    await visible(page.getByRole('checkbox')).check()

    const sent = page.waitForResponse(
      (r) => /\/register$/.test(new URL(r.url()).pathname) && r.request().method() === 'POST',
    )
    await visible(page.getByRole('button', { name: /دریافت کد تایید/ })).click()
    const { dev_code: code } = (await (await sent).json()) as { dev_code: string | null }
    expect(code).toBeTruthy()

    const verified = page.waitForResponse((r) =>
      /\/register\/verify$/.test(new URL(r.url()).pathname),
    )
    await visible(page.getByLabel('رقم 1 کد')).click()
    await page.keyboard.type(String(code))
    const response = await verified
    expect(response.status()).toBe(201)
    // توکن همراهِ کد رفت؛ عضویت را خودِ داشبوردِ واحدِ پایین ثابت می‌کند (بدنه‌ی پاسخ پس از ناوبریِ بی‌درنگِ ثبت‌نام دیگر
    // خواندنی نیست — ثبت‌نام از ۲۰۲۶-۱۰-۳۰ خودش وارد می‌کند و صفحه را عوض می‌کند)
    expect(response.request().postDataJSON()).toMatchObject({
      invitation_token: expect.any(String),
    })

    // ── ورود (خودِ ثبت‌نام واردش کرد): داشبوردِ واحد، بی داشبوردِ اولیه و بی «پیوستن» ──
    await page.waitForURL(/\/dashboard/)
    expect(await signedInPhone(page)).toBe(invitee)
    await page.goto('/dashboard')
    await expect(page.locator('aside').first()).toBeAttached({ timeout: 15_000 })
    await expect(page.locator('[data-experience="registrant"]')).toHaveCount(0)
    await expect(page.getByRole('button', { name: 'پیوستن' })).toHaveCount(0)

    // ── عضوِ تازه نخست اطلاعاتِ شخصی را کامل می‌کند (۱۶/۴)؛ تا آن موقع داشبوردِ واحد بسته است ──
    await expect(
      page.getByRole('alert').filter({ hasText: 'ابتدا اطلاعات شخصی را تکمیل کنید' }),
    ).toBeVisible({ timeout: 15_000 })
    await completePersonalInfo(page)
    await page.goto('/dashboard')

    // ── عضوِ تازه: یادآوریِ «اطلاعات واحد» تا نخستین تکمیل (مرحلهٔ ۱۰ · فاز ۷؛ بندِ ۹) ──
    const unitPrompt = page.getByRole('status', { name: 'اطلاعات واحد خود را تکمیل کنید' })
    await expect(unitPrompt).toBeVisible({ timeout: 15_000 })
    await unitPrompt.getByRole('link', { name: /تکمیل/ }).click()
    await expect(page).toHaveURL(/\/my-unit$/)
    // واحد و نسبت را مدیر با دعوت داده؛ پر دیده می‌شوند و خودِ عضو هم اصلاحشان می‌کند («جزئیات ۲»، بندِ ۳)
    await expect(page.getByLabel('شماره واحد')).not.toHaveValue('')
    await expect(page.getByLabel('شماره واحد')).toBeEnabled()
    // الزامی‌ها: تا پر نشوند بقیه‌ی داشبوردِ واحد بسته است
    const required = page.getByRole('group', { name: 'اطلاعات الزامی' })
    await required.getByLabel('طبقه').fill('1')
    await required.getByLabel('متراژ (متر مربع)').fill('90')
    await required.getByLabel('تعداد اتاق').fill('3')
    await required.getByLabel('بلوک').fill('1')
    await required.getByLabel('تعداد ساکنان').fill('2')
    await page.getByRole('button', { name: /ذخیره اطلاعات واحد/ }).click()
    await expect(page.getByText('اطلاعات واحد ذخیره شد.')).toBeVisible()
    await page.goto('/dashboard')
    await expect(page.locator('aside').first()).toBeAttached({ timeout: 15_000 })
    await expect(page.getByRole('status', { name: 'اطلاعات واحد خود را تکمیل کنید' })).toHaveCount(
      0,
    )
  })

  /*
   * 🔴 ۲۰۲۶-۱۲-۲۴: آزمونِ اشتراک در WebKit ِ CI یک بار لغزید و ردِ مرورگر نقصِ خودِ سایت را نشان داد. `/me` ِ نیمه‌کاره
   * (ترکِ صفحه یا پلک‌زدنِ شبکه) «خارج شده» خوانده می‌شد و کاربرِ واردشده از راهِ `/auth` سر از داشبورد درمی‌آورد.
   */
  test('قطعی کوتاه شبکه هنگام بازشدن صفحه کاربر را به ورود نمی‌فرستد', async ({
    page,
  }, testInfo) => {
    expect(await signIn(page, phoneFor('0935', testInfo.project.name))).toBe(200)

    // بیش از سه تلاشِ پیاپیِ لایه‌ی `api`، تا شکست واقعاً به وضعیتِ ورود برسد
    let failures = 4
    await page.route('**/api/v1/me', (route) =>
      failures-- > 0 ? route.abort('connectionreset') : route.continue(),
    )
    const documents: string[] = []
    page.on('request', (request) => {
      if (request.isNavigationRequest()) documents.push(new URL(request.url()).pathname)
    })

    await page.goto('/account')
    await expect(page.getByRole('button', { name: 'خرید پلن جدید' })).toBeVisible({
      timeout: 15_000,
    })
    expect(documents).toEqual(['/account'])
  })

  test('مدیر اشتراک را با درگاه آزمایشی می‌خرد', async ({ page }, testInfo) => {
    expect(await signIn(page, phoneFor('0935', testInfo.project.name))).toBe(200)

    await page.goto('/account')

    // ۱۶/۳: «تنظیماتِ اشتراک» — «خریدِ پلنِ جدید» ← کارتِ پلن ← مدت ← پرداخت (تأییدِ تغییر را صفحه خودش می‌فرستد)
    await page.getByRole('button', { name: 'خرید پلن جدید' }).click()
    await page
      .getByRole('button', { name: /^انتخاب پلن/ })
      .first()
      .click()
    await page.getByRole('button', { name: /^اشتراک ۱ ماهه/ }).click()
    const pay = page.getByRole('button', { name: 'پرداخت', exact: true })
    await expect(
      pay,
      'دکمه‌ی پرداخت آنلاین نیست؛ SUBSCRIPTION_GATEWAY=sandbox و PAYMENT_SANDBOX_ENABLED=true لازم است.',
    ).toBeEnabled()
    await pay.click()

    // فرمِ واقعیِ مرورگر → درگاهِ آزمایشی → بازگشت
    await page.waitForURL(/\/account\?checkout=/, { timeout: 20_000 })
    expect(new URL(page.url()).searchParams.get('checkout')).toBe('success')

    // ویرایشِ تعدادِ واحد: یک واحد بیشتر ← توضیحِ دقیق ← پرداخت ← داشبورد با تعدادِ تازه
    await page.goto('/account')
    await page.getByRole('button', { name: 'ویرایش تعداد واحدها' }).click()
    const units = page.getByRole('textbox', { name: /تعداد کل واحدها بعد از تغییر/ })
    const before = Number(await units.inputValue())
    await units.fill(String(before + 1))
    await page.getByRole('button', { name: 'محاسبه‌ی مبلغ' }).click()
    // پوسته‌ی داشبورد هم یادداشتِ «مجتمعِ فعال» دارد — توضیحِ محاسبه درونِ همین بخش است
    const settings = page.getByRole('region', { name: 'تنظیمات اشتراک' })
    await expect(settings.getByRole('note')).toContainText('فقط هزینه‌ی همین واحدهای جدید')
    await page.getByRole('button', { name: 'پرداخت', exact: true }).click()
    await page.waitForURL(/\/account\?checkout=/, { timeout: 20_000 })
    expect(new URL(page.url()).searchParams.get('kind')).toBe('units')
    // پیامِ موفقیت تا بسته نشود بقیه‌ی صفحه را از درختِ دسترسی پنهان می‌کند
    const done = page.getByRole('dialog', { name: 'تعداد واحدهای اشتراک به‌روز شد.' })
    await expect(done).toBeVisible()
    await done.getByRole('button', { name: 'باشه' }).click()
    await expect(page.getByRole('article', { name: 'پلن فعلی', exact: true })).toContainText(
      `برای ${(before + 1).toLocaleString('fa-IR', { useGrouping: false })} واحد`,
    )
  })

  test('خروج از منوی کاربر، و بسته‌شدن نشست سرور', async ({ page }, testInfo) => {
    expect(await signIn(page, phoneFor('0935', testInfo.project.name))).toBe(200)

    /*
     * 🔴 بارشدن‌های سند شمرده می‌شوند. اجرای اولِ این تست در CI روی Firefox
     * با `NS_BINDING_ABORTED` شکست: خروج دو ناوبری به `/auth` می‌ساخت
     * (ProtectedRoute و UserMenu) و Firefox اولی را لغو می‌کرد. شمارش در
     * Chromium دو نقص نشان داد: `/auth` دو بار، و `/dashboard` هم دو بار —
     * نصبِ اولِ service worker صفحه را خودبه‌خود دوباره بار می‌کرد.
     */
    const documents: string[] = []
    page.on('request', (request) => {
      if (request.resourceType() === 'document') documents.push(new URL(request.url()).pathname)
    })

    await page.goto('/dashboard')
    // فرصتِ نصبِ service worker؛ نسخه‌ی خراب همین‌جا دوباره بار می‌کرد
    await page.waitForTimeout(2_000)
    // همان حسابِ گامِ اول، حالا مدیرِ مجتمع (مرحلهٔ ۹ · فاز ۶)
    await page.getByRole('button', { name: /ساکن سرتاسری/ }).click()
    await page.getByText('خروج از حساب').click()

    await expect(page).toHaveURL(/\/auth/, { timeout: 15_000 })
    await page.waitForLoadState('load')
    await page.waitForTimeout(1_000)

    expect(
      documents.filter((path) => path === '/dashboard'),
      'داشبورد دوباره بار شد',
    ).toHaveLength(1)
    expect(
      documents.filter((path) => path === '/auth'),
      'خروج بیش از یک ناوبری ساخت',
    ).toHaveLength(1)

    /*
     * ⚠️ `/me` عمداً عمومی است و برای مهمان ۲۰۰ با `user: null` می‌دهد (SPA با
     * همان می‌فهمد واردشده است یا نه). نسخه‌ی اولِ این تست ۴۰۱ می‌خواست و
     * قرمز شد — خطای تست بود، نه خروج. ادعای درست: کاربر تهی است و مسیرِ
     * محافظت‌شده بسته.
     */
    const after = await page.evaluate(async () => {
      const me = await fetch('/api/v1/me', {
        credentials: 'include',
        headers: { Accept: 'application/json' },
      })
      const units = await fetch('/api/v1/units', {
        credentials: 'include',
        headers: { Accept: 'application/json' },
      })
      return { user: ((await me.json()) as { user: unknown }).user, units: units.status }
    })

    expect(after.user).toBeNull()
    expect(after.units).toBe(401)
  })
})
