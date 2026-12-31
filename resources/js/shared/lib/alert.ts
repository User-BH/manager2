import type { SweetAlertOptions, SweetAlertResult } from 'sweetalert2'
import { toPersianDigits } from '@/shared/lib/format'
import { ApiError } from './api'
import { errorUx } from './errorUx'

/**
 * تمام هشدارهای سایت از اینجا رد می‌شوند.
 *
 * دلیل داشتن این لایه به‌جای صدا زدن مستقیم Swal: رنگ‌ها و جهت و فونت باید
 * با بقیه‌ی داشبورد یکی باشند و با تغییر تم هم عوض شوند. SweetAlert2 استایلش
 * را با متغیرهای CSS خودش می‌گیرد، پس در app.css به توکن‌های خودمان وصل شده
 * و اینجا فقط رفتار تنظیم می‌شود.
 */

const base: SweetAlertOptions = {
  // RTL بودن کل داشبورد باید در دیالوگ هم صدق کند وگرنه دکمه‌ها برعکس می‌شوند
  ...({ target: 'body' } as SweetAlertOptions),
  buttonsStyling: false,
  reverseButtons: true,
  customClass: {
    popup: 'swal-app',
    title: 'swal-app-title',
    htmlContainer: 'swal-app-text',
    confirmButton: 'swal-app-confirm',
    cancelButton: 'swal-app-cancel',
    actions: 'swal-app-actions',
    icon: 'swal-app-icon',
  },
}

/**
 * ─── چرا SweetAlert2 تنبل بار می‌شود (R36) ─────────────────────────────────
 * این ماژول ‎۲۱KB فشرده است و پیش از این **ایستا** وارد می‌شد، یعنی در
 * بارگذاریِ اولِ هر صفحه — از جمله صفحه‌ی ورود و صفحه‌ی فرود — دانلود
 * می‌شد. ولی هر ۷۴ نقطه‌ی استفاده‌اش **پس از کنشِ کاربر** است: توستِ بعد از
 * ذخیره، تاییدِ حذف، خطای فرم. هیچ‌کدام در اولین رنگ‌آمیزی لازم نیستند.
 *
 * ⚠️ امضای بیرونیِ این فایل دست‌نخورده ماند تا هیچ‌کدام از ۷۴ صداکننده لازم
 * نباشد عوض شود؛ فقط `fire` پشتِ پرده منتظرِ رسیدنِ ماژول می‌ماند.
 */
let swalReady: Promise<{ fire: (options: SweetAlertOptions) => Promise<SweetAlertResult> }> | null =
  null

/**
 * بارگذاریِ ماژول، یک بار.
 *
 * ⚠️ بارگذاریِ ناموفق (شبکه، یا ناوبریِ کاملِ صفحه که درست با همان کلیکِ پیش‌گرم رخ داد) کش نمی‌شود: پرامیسِ ردشده در
 * `swalReady` می‌ماند و همه‌ی هشدارهای بعدیِ همان صفحه بی‌صدا شکست می‌خوردند. WebKit همان ردِ بی‌گیرنده‌ی پیش‌گرم را
 * «Importing a module script failed» به‌عنوانِ خطای صفحه گزارش می‌کرد (`multi-community.spec.ts`).
 */
function loadSwal(): NonNullable<typeof swalReady> {
  swalReady ??= import('sweetalert2')
    .then((module) => module.default.mixin(base))
    .catch((error: unknown) => {
      swalReady = null
      throw error
    })

  return swalReady
}

function fire(options: SweetAlertOptions): Promise<SweetAlertResult> {
  return loadSwal().then((app) => app.fire(options))
}

/**
 * پیش‌گرم‌کردن با اولین نشانه‌ی تعامل.
 *
 * بدونِ این، اولین توستِ کاربر باید منتظرِ دانلودِ ماژول بماند — دقیقاً
 * لحظه‌ای که تازه دکمه‌ای زده و انتظارِ پاسخِ فوری دارد. `pointerdown` و
 * `keydown` **پیش از** کاملِ‌شدنِ آن کنش رخ می‌دهند، پس ماژول معمولاً
 * زودتر از نیاز آماده است.
 */
if (typeof window !== 'undefined') {
  // پیش‌گرم فقط فرصت است: شکستش (مثلاً ناوبریِ صفحه وسطِ دانلود) خطا نیست و `fire` دوباره تلاش می‌کند
  const warm = () => {
    loadSwal().catch(() => undefined)
  }

  window.addEventListener('pointerdown', warm, { once: true, passive: true })
  window.addEventListener('keydown', warm, { once: true, passive: true })
}

interface ConfirmOptions {
  title: string
  text?: string
  confirmLabel?: string
  cancelLabel?: string
  /** عملیات ویرانگر (حذف) دکمه‌ی قرمز می‌گیرد. */
  danger?: boolean
}

/**
 * جایگزین confirm() بومی.
 *
 * برخلاف confirm() مرورگر، این تابع رشته‌ی خالی و «لغو» را از هم جدا
 * می‌کند و همیشه boolean برمی‌گرداند، پس الگوی `if (!(await confirm(...))) return`
 * در همه‌ی صفحه‌ها یکسان می‌ماند.
 */
export async function confirmAction({
  title,
  text,
  confirmLabel = 'تایید',
  cancelLabel = 'انصراف',
  danger = false,
}: ConfirmOptions): Promise<boolean> {
  const result = await fire({
    title,
    text,
    icon: danger ? 'warning' : 'question',
    showCancelButton: true,
    confirmButtonText: confirmLabel,
    cancelButtonText: cancelLabel,
    customClass: {
      ...(base.customClass as object),
      confirmButton: danger ? 'swal-app-confirm swal-app-danger' : 'swal-app-confirm',
    },
  })

  return result.isConfirmed
}

interface PromptOptions {
  title: string
  text?: string
  placeholder?: string
  defaultValue?: string
  confirmLabel?: string
  /** اگر true باشد، کاربر نمی‌تواند مقدار خالی بفرستد. */
  required?: boolean
  /** کمترین طولِ متن؛ سرور کوتاه‌تر از این را نمی‌پذیرد */
  minLength?: number
  /** کارِ برگشت‌ناپذیر: تا دقیقاً همین نوشته نشود تأیید نمی‌شود */
  expect?: string
}

/**
 * جایگزین prompt() بومی.
 *
 * null یعنی «انصراف» و رشته (حتی خالی) یعنی «تایید»؛ همان تفکیکی که
 * prompt() داشت، تا صداکننده بتواند لغو را از پاسخِ خالی جدا کند.
 */
export async function promptText({
  title,
  text,
  placeholder,
  defaultValue = '',
  confirmLabel = 'ثبت',
  required = false,
  minLength,
  expect,
}: PromptOptions): Promise<string | null> {
  const result = await fire({
    title,
    text,
    input: 'text',
    inputValue: defaultValue,
    inputPlaceholder: placeholder,
    inputAttributes: { dir: 'rtl' },
    showCancelButton: true,
    confirmButtonText: confirmLabel,
    cancelButtonText: 'انصراف',
    ...(expect && {
      icon: 'warning',
      customClass: {
        ...(base.customClass as object),
        confirmButton: 'swal-app-confirm swal-app-danger',
      },
    }),
    inputValidator: expect
      ? (value) => (value.trim() === expect ? undefined : `برای ادامه «${expect}» را بنویسید.`)
      : minLength
        ? (value) =>
            value.trim().length >= minLength
              ? undefined
              : `حداقل ${toPersianDigits(String(minLength))} حرف بنویسید.`
        : required
          ? (value) => (value.trim() ? undefined : 'این فیلد را پر کنید.')
          : undefined,
  })

  return result.isConfirmed ? String(result.value ?? '') : null
}

type ToastPosition = 'top-start' | 'top'

const SHORT_TOAST = 46

/**
 * پیامِ بلند دو سطر می‌شود: جمله‌ی اول درشت و بقیه کوچک‌تر زیرش («جزئیات ۱»، بندِ ۲۱). پیامِ کوتاه و پیامِ یک‌جمله‌ای همان است.
 */
export function splitToast(message: string): { title: string; text?: string } {
  if (message.length <= SHORT_TOAST) return { title: message }
  const at = message.search(/[.؛؟!]\s/)
  if (at < 0) return { title: message }
  return {
    title: message.slice(0, at + 1).replace(/؛$/, '.'),
    text: message.slice(at + 1).trim(),
  }
}

function toast(
  icon: 'success' | 'error',
  message: string,
  position: ToastPosition,
  timer: number,
): void {
  const { title, text } = splitToast(message)
  void fire({
    toast: true,
    position,
    icon,
    title,
    text,
    showConfirmButton: false,
    // پیامِ بلندتر وقتِ بیشتری برای خواندن دارد
    timer: Math.max(timer, 1200 + message.length * 55),
    timerProgressBar: true,
    customClass: { ...(base.customClass as object), popup: 'swal-app swal-app-toast' },
  })
}

/** پیام موفقیت گوشه‌ی صفحه — جریان کار کاربر را قطع نمی‌کند. */
export function toastSuccess(title: string): void {
  toast('success', title, 'top-start', 2600)
}

export function toastError(title: string): void {
  toast('error', title, 'top-start', 4000)
}

/**
 * توست‌های بالا-وسطِ صفحه.
 *
 * برای پیام‌هایی که کاربر حتماً باید ببیند و «مرکز دید» او هستند: تاییدِ
 * ثبت‌نام، اخطارِ نبودِ پازل، و خطای «شماره/رمز نادرست». موقعیتِ ثابتِ بالا-وسط
 * یعنی هر جای فرم که باشد، پیام را می‌بیند.
 */
export function toastTopSuccess(title: string): void {
  toast('success', title, 'top', 3200)
}

export function toastTopError(title: string): void {
  toast('error', title, 'top', 4000)
}

export function alertSuccess(title: string, text?: string): Promise<unknown> {
  return fire({ title, text, icon: 'success', confirmButtonText: 'باشه' })
}

export function alertInfo(title: string, text?: string): Promise<unknown> {
  return fire({ title, text, icon: 'info', confirmButtonText: 'باشه' })
}

/**
 * خطای گرفته‌شده را به پیام فارسی تبدیل و نمایش می‌دهد.
 *
 * خطاهای اعتبارسنجی لاراول چند فیلدی‌اند؛ همه‌شان با هم نشان داده می‌شوند
 * تا کاربر مجبور نشود فرم را چند بار بفرستد تا همه‌ی ایرادها را ببیند.
 */
export function alertError(error: unknown, fallback = 'انجام این کار ممکن نشد.'): void {
  /*
   * ۴۰۲ یعنی محدودیت پلن، نه خطا. به‌جای پیام قرمزِ «خطا»، پیشنهاد ارتقا
   * با دکمه‌ی رفتن به صفحه‌ی اشتراک نشان داده می‌شود.
   */
  if (error instanceof ApiError && error.status === 402) {
    void fire({
      title: 'نیازمند اشتراک پرو',
      text: error.message,
      icon: 'info',
      showCancelButton: true,
      confirmButtonText: 'مشاهده پلن‌ها',
      cancelButtonText: 'بستن',
    }).then((result) => {
      if (result.isConfirmed) window.location.assign('/account')
    })
    return
  }

  /*
   * ⚠️ راهنمای «حالا چه کنم» از نگاشتِ کدِ وضعیت می‌آید (R69).
   *
   * پیش از این ۴۰۱، ۴۰۳، ۴۰۴، ۴۰۹، ۴۲۹ و همه‌ی ۵xx یک دیالوگِ یکسان
   * می‌گرفتند — کاربر می‌فهمید «نشد» ولی نمی‌فهمید چه کند، در حالی که
   * کارِ درست در هر کدام کاملاً متفاوت است.
   */
  const ux = errorUx(error, fallback)

  if (error instanceof ApiError) {
    const fields = Object.values(error.errors).flat()
    const trace = traceLine(error)
    const hint = ux.hint ? `<p class="swal-app-hint">${escapeHtml(ux.hint)}</p>` : ''

    void fire({
      title: ux.title,
      html:
        fields.length > 1
          ? `<ul class="swal-app-list">${fields.map(li).join('')}</ul>${hint}${trace}`
          : hint + trace || undefined,
      text: fields.length === 1 && !hint && !trace ? fields[0] : undefined,
      icon: ux.icon,
      confirmButtonText: 'باشه',
    })
    return
  }

  void fire({
    title: ux.title === fallback ? fallback : ux.title,
    text: ux.title === fallback && error instanceof Error ? error.message : undefined,
    icon: ux.icon,
    confirmButtonText: 'باشه',
  })
}

/**
 * کدِ پیگیریِ خطا، برای گفتن به پشتیبانی (R63).
 *
 * ─── ⚠️ چرا فقط برای خطای سمتِ سرور ────────────────────────────────────────
 * بدنه‌ی **هر** پاسخِ خطا این شناسه را دارد — ارزان است و پشتیبانی ممکن
 * است درباره‌ی هر کدی بپرسد. ولی **نشان‌دادنش** به کاربر فقط وقتی معنا
 * دارد که او خودش نتواند کاری بکند.
 *
 * «شماره‌ی موبایل تکراری است» پیامِ کاملی است؛ چسباندنِ یک کدِ ده‌نویسه‌ای
 * به آن فقط شلوغی است و باعث می‌شود کاربر کدها را جدی نگیرد — دقیقاً
 * وقتی که واقعاً لازم می‌شود.
 *
 * پس فقط ۵xx و قطعیِ شبکه (`status === 0`).
 */
function traceLine(error: ApiError): string {
  if (!error.requestId) return ''
  if (error.status !== 0 && error.status < 500) return ''

  const safe = error.requestId.replace(/[^A-Z0-9-]/g, '')

  if (!safe) return ''

  return `<p class="swal-app-trace">کد پیگیری: <code dir="ltr">${safe}</code></p>`
}

/**
 * جلوگیری از تزریق HTML وقتی پیام خطا از سرور می‌آید.
 *
 * ⚠️ راهنمای R69 از نگاشتِ ثابتِ خودمان می‌آید و ذاتاً امن است، ولی از
 * همین تابع رد می‌شود: تفکیکِ «این رشته امن است و آن یکی نه» همان چیزی
 * است که روزی اشتباه می‌شود.
 */
function escapeHtml(message: string): string {
  return message.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
}

function li(message: string): string {
  return `<li>${escapeHtml(message)}</li>`
}
