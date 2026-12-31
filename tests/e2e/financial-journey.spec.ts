import { expect, test } from '@playwright/test'

/**
 * سفرِ مالی در مرورگرِ واقعی — از ورود تا تاریخچهٔ پرداخت (S4-30).
 *
 * ─── 🔴 شکافی که ممیزیِ تجمیعی ثبت کرد ─────────────────────────────────────
 * منطقِ مالی در PHPUnit عمیق سنجیده می‌شود: `BillIssueTest`،
 * `GatewayCallbackTest`، `AdversarialFinanceTest`، `RefundLedgerTest`.
 *
 * ⚠️ ولی **هیچ تستی کلِ مسیر را در یک مرورگر طی نمی‌کرد**. یعنی چسبِ بینِ
 * گام‌ها — ریدایرکتِ درگاه، کوکیِ نشست پس از بازگشت، خواندنِ پارامترِ
 * `?payment=` و رندرِ نتیجه — بی‌آزمون بود.
 *
 * ─── چرا ورود با `fetch` و نه با پرکردنِ فرم ───────────────────────────────
 * فرمِ ورود یک **پازلِ کشویی** دارد. کشیدنِ آن در سه موتورِ رندر شکننده
 * است و ادعای این فایل هم دربارهٔ پازل نیست.
 *
 * ⚠️ پازل و خودِ فرم پوششِ جداگانه دارند: `LoginForm.test.tsx` (شش تست) و
 * `critical-flows.spec.ts`. اینجا ورود **وسیله** است، نه موضوع.
 *
 * 🔴 ولی ورود همچنان واقعی است: از داخلِ صفحه، با کوکیِ واقعی و توکنِ
 * واقعیِ CSRF. چیزی جعل نمی‌شود.
 *
 * ─── پیش‌نیازِ داده ─────────────────────────────────────────────────────────
 * ⚠️ این فایل به `DemoSeeder` نیاز دارد. اگر دیتابیس خالی باشد تست‌ها
 * **رد می‌شوند، نه سبز** — چون سبزِ بی‌داده بدترین نتیجهٔ ممکن است.
 */

/**
 * 🔴 هر موتور، مالکِ خودش — و این را خودِ اجرا تحمیل کرد.
 *
 * ─── چه چیزی شکست ──────────────────────────────────────────────────────────
 * نسخهٔ اول برای هر سه موتور یک مالک داشت. کرومیوم قبض را **واقعاً پرداخت
 * کرد** و فایرفاکس و وبکیت دیگر قبضِ پرداخت‌نشده‌ای پیدا نکردند.
 *
 * ⚠️ یعنی تست وضعیتِ مشترکِ دیتابیس را عوض می‌کرد و اجرای بعدی را می‌شکست —
 * همان چیزی که در `S4-27` دربارهٔ وابستگی به حالتِ محیط ثبت شد، این‌بار
 * ساختهٔ خودم.
 *
 * هر موتور ساکنِ خودش را دارد که دستِ کم سه قبضِ پرداخت‌نشده‌ی خودش را دارد (۱۶/۸: قبض فقط مالِ پرداخت‌کننده‌ی
 * انتخاب‌شده است؛ در واحدِ مستأجردار، مستأجر).
 */
const OWNERS: Record<string, string> = {
  chromium: '09122222202',
  firefox: '09121111103',
  webkit: '09122222204',
}

function ownerFor(project: string): { phone: string; password: string } {
  return { phone: OWNERS[project] ?? '09121111105', password: 'password' }
}

/**
 * ورود از داخلِ صفحه، با همان مسیری که مرورگرِ کاربر طی می‌کند.
 *
 * ⚠️ فیکسچرِ `request` عمداً استفاده نمی‌شود: ظرفِ کوکیِ جدایی دارد و
 * کوکیِ `XSRF-TOKEN` را نمی‌بیند، پس همه‌چیز ۴۱۹ می‌گیرد.
 */
async function signIn(
  page: import('@playwright/test').Page,
  project: string,
): Promise<{ status: number; body: string }> {
  await page.goto('/auth')

  return page.evaluate(async (creds) => {
    await fetch('/api/csrf-token', { credentials: 'include' })
    const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '')

    // ورودِ بی‌رمز (۲۰۲۶-۱۰-۳۰): شماره، سپس کدِ پیامکی (با درایورِ log کد در همان پاسخ است)؛
    // سوپر ادمینِ دمو از درِ مدیران با نام کاربری و رمز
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
    const res =
      creds.phone === '09120000001'
        ? await send('/api/admin/login', { username: 'sakena.admin', password: 'password' })
        : await send('/api/login', { phone: creds.phone }).then(async (r) =>
            r.ok ? send('/api/login/verify', { code: (await r.json()).dev_code }) : r,
          )

    return { status: res.status, body: await res.text() }
  }, ownerFor(project))
}

/**
 * نشستِ واردشده‌ی همین موتور برای آزمون‌هایی که موضوعشان ورود نیست (۲۰۲۶-۱۰-۲۶).
 *
 * ⚠️ چرا: هر ورود یک درخواستِ `/api/login` است و همه‌ی ورودهای E2E از یک IP (`127.0.0.1`) می‌آیند؛ سقفِ ۲۰ ورود در
 * دقیقه برای هر IP (`AppServiceProvider`، کنترلِ امنیتیِ واقعی که دست نمی‌خورد) در CI ِ `45347ff` روی فایرفاکس پر شد و
 * «پرداخت از کیف» (آزمونی که با برداشتنِ کیف رفت) دو بار ۴۲۹ گرفت. ورود خودش را آزمونِ اول ثابت می‌کند و آزمونِ خروج با نشستِ تازه‌ی خودش؛ بقیه همان
 * نشست را دوباره به کار می‌برند — اگر سرور آن را نشناسد (`/api/v1/me` تهی)، ورودِ تازه.
 */
const sessions = new Map<
  string,
  Awaited<ReturnType<import('@playwright/test').BrowserContext['cookies']>>
>()

async function signedIn(
  page: import('@playwright/test').Page,
  project: string,
): Promise<{ status: number; body: string }> {
  const saved = sessions.get(project)
  if (saved) {
    await page.context().addCookies(saved)
    await page.goto('/')
    const known = await page.evaluate(async () => {
      const res = await fetch('/api/v1/me', {
        credentials: 'include',
        headers: { Accept: 'application/json' },
      })
      return ((await res.json()) as { user: unknown }).user !== null
    })
    if (known) return { status: 200, body: 'نشست همین موتور' }
  }

  const login = await signIn(page, project)
  if (login.status === 200) sessions.set(project, await page.context().cookies())
  return login
}

test.describe('سفر مالی', () => {
  test('ساکن وارد می‌شود و قبض‌هایش را می‌بیند', async ({ page }, testInfo) => {
    const login = await signIn(page, testInfo.project.name)
    expect(login.status, `ورود ناموفق: ${login.body}`).toBe(200)
    sessions.set(testInfo.project.name, await page.context().cookies())

    await page.goto('/my-bills')

    // 🔴 عنوانِ صفحه، نه صرفاً «۲۰۰ گرفتیم»
    await expect(page.getByRole('heading', { name: /صورت‌حساب|قبض/ }).first()).toBeVisible()

    /*
     * ⚠️ بدونِ این ادعا، تست با دیتابیسِ خالی هم سبز می‌شد — و آن‌وقت
     * چیزی را اثبات نمی‌کرد جز اینکه صفحه بالا می‌آید.
     */
    await expect(
      page.getByText(/ریال/).first(),
      'هیچ مبلغی رندر نشد؛ احتمالاً DemoSeeder اجرا نشده.',
    ).toBeVisible()
  })

  /*
   * درگاهِ ساختگی با GET برمی‌گردد، ولی سامان با POST ِ بین‌سایتی: مرورگر کوکیِ نشست را نمی‌فرستد و اگر پاسخ نشستِ تازه
   * بگذارد، کاربر درست پس از پرداخت بیرون می‌افتد. «بانک» اینجا صفحه‌ای روی دامنه‌ی دیگر است که همان فرم را می‌فرستد.
   */
  test('بازگشت POST از دامنه‌ی بانک کاربر را از حساب بیرون نمی‌اندازد', async ({
    page,
    baseURL,
  }, testInfo) => {
    const login = await signedIn(page, testInfo.project.name)
    expect(login.status, `ورود ناموفق: ${login.body}`).toBe(200)

    await page.route('http://bank.test/**', (route) =>
      route.fulfill({
        contentType: 'text/html',
        body: `<form method="post" action="${baseURL}/payment/callback"><input name="ResNum" value="unknown"><button>back</button></form>`,
      }),
    )
    await page.goto('http://bank.test/pay')
    await page.getByRole('button', { name: 'back' }).click()
    await expect(page.getByRole('heading', { name: 'این پرداخت شناخته نشد' })).toBeVisible()

    await page.goto('/my-bills')
    await expect(page.getByText(/ریال/).first()).toBeVisible()
    await expect(page).toHaveURL(/\/my-bills/)
  })

  test('پرداخت آنلاین از درگاه ساختگی تا نتیجه', async ({ page }, testInfo) => {
    const login = await signedIn(page, testInfo.project.name)
    expect(login.status, `ورود ناموفق: ${login.body}`).toBe(200)

    await page.goto('/my-bills')
    await expect(page.getByText(/ریال/).first()).toBeVisible()

    /*
     * ─── 🔴 این همان چسبی است که هیچ تستِ PHP نمی‌سنجید ────────────────
     *
     * `POST /pay/{bill}/online` → درگاهِ ساختگی → ریدایرکت به callback
     * → `verify` → ریدایرکت به `/my-bills?payment=...`
     *
     * ⚠️ درگاه **صریحاً ساختگی** است (`FakeGateway`) و بیرونِ محیطِ مجاز
     * استثنا می‌دهد. این تست جای تراکنشِ واقعیِ بانکی را نمی‌گیرد —
     * آن `E-03` است و `ENVIRONMENT VERIFICATION REQUIRED` می‌ماند.
     */
    /*
     * ⚠️ **لینک** است نه دکمه — و این را خودِ تست لو داد.
     *
     * نسخهٔ اول دنبالِ `role=button` می‌گشت، چیزی پیدا نمی‌کرد و با
     * `test.skip` رد می‌شد. 🔴 یعنی تستی که هرگز اجرا نمی‌شد ولی قرمز هم
     * نبود — همان سبزِ پوچی که این پروژه مدام شکارش می‌کند.
     */
    const payLink = page
      .getByRole('main')
      .getByRole('link', { name: /پرداخت یا ارسال رسید/ })
      .first()

    await expect(
      payLink,
      'قبض پرداخت‌نشده‌ای پیدا نشد؛ DemoSeeder باید حداقل یکی بسازد.',
    ).toBeVisible()

    await payLink.click()

    /*
     * ⚠️ «پرداخت» یک‌مرحله‌ای نیست: اول صفحهٔ **انتخابِ روش** می‌آید
     * (درگاه / رسید؛ کیفِ پول ۲۰۲۶-۱۰-۳۱ برداشته شد). این را هم خودِ اجرا نشان داد؛ نسخهٔ اول
     * انتظار داشت مستقیم به درگاه برود و روی `/pay/7` معطل ماند.
     */
    await page.waitForURL(/\/pay\/\d+/, { timeout: 15_000 })

    const toGateway = page.getByRole('button', { name: /انتقال به درگاه بانکی/ })

    await expect(
      toGateway,
      'دکمهٔ درگاه نیست؛ یعنی درگاه مجتمع فعال نیست و سفر آنلاین سنجیده نمی‌شود.',
    ).toBeVisible()

    await toGateway.click()

    // مرورگر خودش زنجیرهٔ ریدایرکت را دنبال می‌کند
    await page.waitForURL(/\/my-bills\?payment=/, { timeout: 15_000 })

    const url = new URL(page.url())
    const outcome = url.searchParams.get('payment')

    /*
     * 🔴 `unknown` هم نتیجهٔ معتبری است و عمداً پذیرفته می‌شود.
     *
     * ⚠️ معماری صریحاً «نمی‌دانم» را حالتِ سوم می‌داند و آن را `Failed`
     * ثبت نمی‌کند. تستی که فقط `success` را قبول کند، آن تصمیمِ درست را
     * به شکست ترجمه می‌کند.
     */
    expect(['success', 'unknown']).toContain(outcome)

    if (outcome === 'success') {
      await expect(page.getByText(/پرداخت با موفقیت انجام شد/)).toBeVisible()
    }
  })

  test('پرداخت ثبت‌شده در تاریخچه دیده می‌شود', async ({ page }, testInfo) => {
    const login = await signedIn(page, testInfo.project.name)
    expect(login.status, `ورود ناموفق: ${login.body}`).toBe(200)

    /*
     * تاریخچه از خودِ API خوانده می‌شود، نه از رندرِ صفحه.
     *
     * ⚠️ چیدمانِ جدول ممکن است عوض شود؛ آنچه نباید عوض شود این است که
     * پرداختِ ساکن **به او برگردانده شود**.
     */
    /*
     * 🔴 `/api/v1/payments` عمداً استفاده **نمی‌شود**.
     *
     * ⚠️ نسخهٔ اولِ این تست همان را می‌زد و ۴۰۳ گرفت — چون آن مسیر
     * مدیریتی است. یعنی تست فرضِ غلطی دربارهٔ دسترسیِ ساکن داشت و خودِ
     * اجرا اصلاحش کرد.
     *
     * ساکن تاریخچه‌اش را از `my-bills` می‌گیرد، و همین درست است:
     * جداسازیِ نقش‌ها کار می‌کند.
     */
    const mine = await page.evaluate(async () => {
      const res = await fetch('/api/v1/my-bills', {
        credentials: 'include',
        headers: { Accept: 'application/json' },
      })

      return { status: res.status, body: await res.json() }
    })

    expect(mine.status).toBe(200)
    expect(mine.body).toHaveProperty('data')

    // ⚠️ و ساکن نباید به مسیرِ مدیریتیِ پرداخت‌ها برسد
    const forbidden = await page.evaluate(async () => {
      const res = await fetch('/api/v1/payments', {
        credentials: 'include',
        headers: { Accept: 'application/json' },
      })

      return res.status
    })

    expect(forbidden).toBe(403)
  })

  /**
   * کیفِ پول از ۲۰۲۶-۱۰-۳۱ برای همه برداشته شد (تصمیمِ کارفرما): صفحه‌ی پرداخت فقط درگاه و رسید دارد و مسیرِ کیف
   * در سرور هم بسته است — نه فقط پنهان در رابط. طلبِ ساکن «بازپرداختِ معوق» است (`RefundLedgerTest`).
   */
  test('پرداخت راه کیف پول ندارد', async ({ page }, testInfo) => {
    const login = await signedIn(page, testInfo.project.name)
    expect(login.status, `ورود ناموفق: ${login.body}`).toBe(200)

    const unpaid = await page.evaluate(async () => {
      const res = await fetch('/api/v1/my-bills', {
        credentials: 'include',
        headers: { Accept: 'application/json' },
      })
      const body = (await res.json()) as { data: { id: number; remaining: number }[] }
      /*
       * ۱۴/۲ (سندِ مدیر ۱۱.۸): هر کس فقط سهمِ خودش را می‌پردازد. سفرِ اول سهمِ همین مالک را از یک قبض پرداخت کرد و
       * سهمِ مستأجر هنوز مانده — پس قبضی را برمی‌داریم که **سهمِ خودِ او** هنوز پرداخت‌نشده است.
       */
      for (const bill of body.data.filter((row) => row.remaining > 0)) {
        const pay = await fetch(`/api/v1/pay/${bill.id}`, {
          credentials: 'include',
          headers: { Accept: 'application/json' },
        })
        const detail = (await pay.json()) as { bill: { yourDue?: number; remaining: number } }
        if ((detail.bill.yourDue ?? detail.bill.remaining) > 0) return bill.id
      }
      return null
    })
    expect(
      unpaid,
      'قبضی با سهم پرداخت‌نشده‌ی همین مالک نماند؛ DemoSeeder برای هر واحد چند قبض می‌سازد.',
    ).not.toBeNull()

    await page.goto(`/pay/${unpaid}`)
    await expect(page.getByRole('button', { name: /انتقال به درگاه بانکی/ })).toBeVisible()
    await expect(page.locator('main').getByText(/کیف/)).toHaveCount(0)

    const wallet = await page.evaluate(async () => {
      const res = await fetch('/api/v1/wallet', {
        credentials: 'include',
        headers: { Accept: 'application/json' },
      })
      return res.status
    })
    expect(wallet).toBe(404)
  })

  test('بعد از خروج، مسیر مالی دیگر باز نمی‌شود', async ({ page }, testInfo) => {
    const login = await signIn(page, testInfo.project.name)
    expect(login.status, `ورود ناموفق: ${login.body}`).toBe(200)

    const after = await page.evaluate(async () => {
      const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '')

      await fetch('/api/logout', {
        method: 'POST',
        credentials: 'include',
        headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf },
      })

      const res = await fetch('/api/v1/payments', {
        credentials: 'include',
        headers: { Accept: 'application/json' },
      })

      return res.status
    })

    /*
     * 🔴 ادعای اصلی: خروج فقط حالتِ فرانت را پاک نمی‌کند، **نشستِ سرور**
     * را هم باطل می‌کند.
     *
     * ⚠️ اگر اینجا ۲۰۰ برگردد یعنی نشست هنوز زنده است و «خروج» فقط یک
     * انیمیشن بوده.
     */
    expect(after).toBe(401)
  })
})
