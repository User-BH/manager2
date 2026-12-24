import { Suspense, lazy, useState } from 'react'
import { useLocation, useNavigate, useSearchParams } from 'react-router-dom'
import { AnimatePresence, motion } from 'framer-motion'
import { ArrowRight, Mail, ShieldCheck, Smartphone } from 'lucide-react'
import { LoginForm } from './components/LoginForm'
import { RegisterForm } from './components/RegisterForm'
import { AuthTabs } from './components/AuthTabs'
import { ThemeToggle } from '@/shared/layout/ThemeToggle'
import { LogoMark } from '@/shared/common/LogoMark'
import { authBackgroundImage } from '@/shared/constants/images'
import { useAuth } from '@/shared/stores/authStore'
import { safeInternalPath } from '@/shared/lib/safeRedirect'
import { useDocumentTitle } from '@/shared/hooks'
import { BRAND_NAME } from '@/shared/config/brand'
import { authLeaveMessage } from '@/shared/lib/leaveToAuth'
import { afterSignIn, joiningComplex } from './joinCode'

type AuthTab = 'login' | 'register'

const TermsDialog = lazy(() => import('./components/TermsDialog'))
const EmailLoginForm = lazy(() =>
  import('./rarePages').then((m) => ({ default: m.EmailLoginForm })),
)

const SLIDE = { type: 'spring', stiffness: 260, damping: 30 } as const

/**
 * صفحه‌ی ورود/ثبت‌نام با انیمیشنِ کشویی.
 *
 * روی دسکتاپ دو پنل کنار هم‌اند: تصویرِ برند و فرم. با تعویض بین ورود و
 * ثبت‌نام، تصویر و فرم هم‌زمان به سمت مخالف سُر می‌خورند و محتوای فرم عوض
 * می‌شود. روی موبایل، جایی برای دو پنل نیست، پس فقط فرم با یک تعویضِ ملایم
 * نشان داده می‌شود.
 */
export function AuthPage() {
  const [searchParams, setSearchParams] = useSearchParams()
  const { isAuthenticated, isLoading } = useAuth()
  const [joining] = useState(joiningComplex)
  const location = useLocation()
  const navigate = useNavigate()

  /*
   * ⚠️ زبانه‌ی فعال از **آدرس** خوانده می‌شود، نه از یک حالتِ موازی.
   *
   * پیش از این هم `useState` بود و هم افکتی که با هر تغییرِ آدرس
   * دوباره رویش می‌نوشت — یعنی دو منبعِ حقیقت برای یک چیز، و یک رندرِ
   * اضافه با زبانه‌ی **قبلی** هر بار که آدرس عوض می‌شد.
   *
   * حالا آدرس تنها منبع است. `replace` عمدی است: عوض‌کردنِ زبانه یک
   * گامِ تازه در تاریخچه نمی‌سازد، پس دکمه‌ی بازگشتِ مرورگر کاربر را به
   * صفحه‌ی قبلی می‌برد نه به زبانه‌ی قبلی — همان رفتارِ پیشین.
   */
  const tab: AuthTab = searchParams.get('tab') === 'register' ? 'register' : 'login'

  function setTab(next: AuthTab) {
    setSearchParams(
      (params) => {
        params.set('tab', next)
        params.delete('method')
        return params
      },
      { replace: true },
    )
  }

  /*
   * «ورود با ایمیل» زیرِ همان فرم (مرحلهٔ ۱۶ · فاز ۴) — مثلِ زبانه، در آدرس: بارگذاریِ دوباره همان فرم را نشان می‌دهد و
   * گامِ تازه‌ای در تاریخچه نمی‌سازد.
   */
  const byEmail = tab === 'login' && searchParams.get('method') === 'email'

  function setByEmail(next: boolean) {
    setSearchParams(
      (params) => {
        if (next) params.set('method', 'email')
        else params.delete('method')
        return params
      },
      { replace: true },
    )
  }

  useDocumentTitle(tab === 'login' ? 'ورود به پنل' : 'ثبت‌نام')

  /*
   * ─── پنجره‌ی قوانین (مرحلهٔ ۷ · فاز ۶) ─────────────────────────────────
   * باز بودنش هم در **آدرس** است (`terms=1`)، مثلِ زبانه:
   *   • آدرسِ مستقیم و بارگذاریِ دوباره همان پنجره را باز نشان می‌دهند
   *   • بازکردن یک گام در تاریخچه می‌سازد؛ «بازگشت» پنجره را می‌بندد و از
   *     صفحه بیرون نمی‌برد، «جلو» دوباره بازش می‌کند
   *   • بستن با دکمه، اگر خودمان آن گام را ساخته بودیم، همان گام را برمی‌دارد؛
   *     اگر پنجره با آدرسِ مستقیم باز شده بود، فقط پارامتر را پاک می‌کند —
   *     وگرنه «بازگشت» کاربر را از سایت بیرون می‌برد
   * یک بار و همین‌جا سوار می‌شود: فرم دو نسخه دارد (دسکتاپ و موبایل) و هر
   * کدام پنجره‌ی خودش را باز می‌کرد.
   */
  const termsOpen = tab === 'register' && searchParams.get('terms') === '1'
  const [termsLoaded, setTermsLoaded] = useState(termsOpen)
  if (termsOpen && !termsLoaded) setTermsLoaded(true)

  function openTerms() {
    setSearchParams(
      (params) => {
        params.set('terms', '1')
        return params
      },
      { state: { termsPushed: true } },
    )
  }

  function closeTerms() {
    if ((location.state as { termsPushed?: boolean } | null)?.termsPushed) {
      void navigate(-1)
      return
    }
    setSearchParams(
      (params) => {
        params.delete('terms')
        return params
      },
      { replace: true },
    )
  }

  if (!isLoading && isAuthenticated) {
    // داشبورد یک سندِ SPAِ جداست؛ پس رفتن به آن ناوبریِ واقعیِ مرورگر است نه
    // مسیریابیِ داخلِ همین island.
    const from = (location.state as { from?: { pathname: string; search?: string } } | null)?.from
    window.location.replace(safeInternalPath(from) ?? afterSignIn())
    return null
  }

  const isLogin = tab === 'login'
  // ⚠️ فقط کدِ شناخته؛ متنِ دلخواه در آدرس نمایش داده نمی‌شود (فاز ۱۰)
  const reason = authLeaveMessage(searchParams.get('reason'))

  const heading = (
    <div className="mb-2 text-center">
      <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
        {isLogin ? 'ورود به پنل مدیریت' : 'ساخت حساب مجتمع جدید'}
      </h1>
      <p className="mt-1.5 text-[13px]" style={{ color: 'var(--text-tertiary)' }}>
        {isLogin
          ? byEmail
            ? 'ایمیل و رمزی را که قبلاً در «اطلاعات کاربری» ثبت کرده‌اید وارد کنید'
            : 'شماره موبایلتان را وارد کنید تا کد ورود پیامک شود؛ رمز لازم نیست'
          : 'در کمتر از ۵ دقیقه پنل مجتمع خود را راه‌اندازی کنید'}
      </p>
    </div>
  )

  const reasonBanner = reason && (
    <div
      className="mb-5 flex items-start gap-2 rounded-xl border px-3.5 py-3 text-[12.5px] leading-6"
      style={{
        borderColor: 'var(--color-danger)',
        backgroundColor: 'color-mix(in srgb, var(--color-danger) 10%, transparent)',
        color: 'var(--text-primary)',
      }}
    >
      <ShieldCheck size={16} className="mt-0.5 shrink-0" style={{ color: 'var(--color-danger)' }} />
      <span>{reason}</span>
    </div>
  )

  const switcher = (
    <p className="mt-3 text-center text-xs" style={{ color: 'var(--text-tertiary)' }}>
      {isLogin ? 'هنوز حساب مجتمع نساخته‌اید؟ ' : 'حساب مجتمع دارید؟ '}
      <button
        onClick={() => setTab(isLogin ? 'register' : 'login')}
        className="font-semibold"
        style={{ color: 'var(--color-brand-600)' }}
      >
        {isLogin ? 'ثبت‌نام کنید' : 'وارد شوید'}
      </button>
    </p>
  )

  /*
   * فرم دو نسخه دارد (دسکتاپ و موبایل) که هم‌زمان در DOM‌اند. `pillId` را جدا
   * می‌دهیم تا انیمیشنِ قرصِ تبِ هر نسخه مستقل باشد؛ وگرنه framer-motion سرِ یک
   * layoutId مشترک گیج می‌شد و بعد از سوئیچ، پس‌زمینه‌ی سبزِ قرص گم می‌شد.
   */
  const renderForm = (pillId: string) => (
    <div className="w-full max-w-sm" dir="rtl">
      {heading}

      {/* دو دکمه‌ی بالای فرم — لینکِ تعویضِ پایین صفحه هم سرِ جایش می‌ماند */}
      <div className="mb-3">
        <AuthTabs active={tab} onChange={setTab} layoutId={pillId} />
      </div>

      {reasonBanner}
      {/* از QR یا لینکِ دعوت آمده (۱۶/۶): بداند برای کدام مجتمع ثبت‌نام می‌کند و با حسابِ قبلی هم می‌شود */}
      {joining && (
        <p
          role="note"
          className="mb-4 rounded-xl px-3.5 py-3 text-[12.5px] leading-6"
          style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-primary)' }}
        >
          برای پیوستن به «{joining}» ثبت‌نام کنید؛ اگر حساب دارید، «ورود» را بزنید.
        </p>
      )}
      {/*
        بدون AnimatePresence با mode="wait": آن حالت منتظر پایانِ انیمیشنِ
        خروجِ فرم قبلی می‌ماند و اگر انیمیشن اجرا نشود (مثلاً تبِ پس‌زمینه که
        requestAnimationFrame در آن معلق است) فرمِ تازه هرگز سوار نمی‌شود.
        هر فرم خودش انیمیشن ورود دارد؛ تعویض مستقیم امن‌تر است.
      */}
      {!isLogin ? (
        <RegisterForm key="register" onOpenTerms={openTerms} />
      ) : byEmail ? (
        <Suspense fallback={<div className="h-72" aria-busy="true" />}>
          <EmailLoginForm key="email" />
        </Suspense>
      ) : (
        <LoginForm key="login" />
      )}
      {isLogin && (
        <button
          type="button"
          onClick={() => setByEmail(!byEmail)}
          className="mt-3 flex w-full items-center justify-center gap-2 rounded-xl border py-3 text-[13px] font-semibold"
          style={{ borderColor: 'var(--border-default)', color: 'var(--text-secondary)' }}
        >
          {byEmail ? <Smartphone size={16} /> : <Mail size={16} />}
          {byEmail ? 'ورود با شماره موبایل' : 'ورود با ایمیل'}
        </button>
      )}
      {switcher}
    </div>
  )

  const brandPanel = (
    <>
      {/*
        ⚠️ تصویرِ بزرگِ بالای صفحه (LCP) در دسکتاپ — مرحلهٔ ۷ · فاز ۳.

        پیش از این `loading="lazy"` بود: مرورگر تا چیدمان تمام نشود سراغش
        نمی‌رفت و پنلِ سبز چند لحظه بی‌تصویر می‌ماند. حالا فوری و با اولویتِ
        بالا، و `routes/web.php` همان را از `<head>` پیش‌بار می‌کند.

        `<picture>` با `media` چون این پنل فقط از `lg` دیده می‌شود: تصویرِ
        فوری در ظرفِ پنهانِ موبایل هم دانلود می‌شد (‎~۱۲۰KB بی‌مصرف). زیرِ `lg`
        همان GIFِ یک‌پیکسلیِ درون‌خطی می‌آید و هیچ درخواستی نمی‌رود.
      */}
      <picture>
        <source media="(min-width: 1024px)" srcSet={authBackgroundImage} />
        <img
          src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw=="
          alt="نمای یک مجتمع مدرن"
          width={1100}
          height={733}
          loading="eager"
          fetchPriority="high"
          decoding="async"
          className="h-full w-full object-cover"
          draggable={false}
        />
      </picture>
      <div
        className="absolute inset-0"
        style={{
          background:
            'linear-gradient(135deg, color-mix(in srgb, var(--color-brand-700) 88%, transparent), color-mix(in srgb, var(--color-brand-400) 70%, transparent))',
        }}
      />
      <div className="relative flex h-full flex-col justify-between p-10 text-white" dir="rtl">
        <div className="flex items-center gap-2.5">
          <LogoMark size={34} monochrome />
          <span className="text-sm font-bold">{BRAND_NAME}</span>
        </div>

        <AnimatePresence mode="wait">
          <motion.div
            key={tab}
            initial={{ opacity: 0, y: 18 }}
            animate={{ opacity: 1, y: 0 }}
            exit={{ opacity: 0, y: -18 }}
            transition={{ duration: 0.4 }}
          >
            <h2 className="text-2xl font-extrabold leading-relaxed">
              {isLogin
                ? `با ${BRAND_NAME}، مدیریت مجتمع را به ساده‌ترین شکل ممکن تجربه کنید`
                : 'همین حالا مجتمع خود را بسازید و مدیریتش را ساده کنید'}
            </h2>
            <div className="mt-5 flex items-center gap-2 text-sm text-white/85">
              <ShieldCheck size={16} />
              {isLogin
                ? 'ورود بی‌رمز با کد یک‌بارمصرف پیامکی'
                : 'اطلاعات شما با بالاترین استاندارد امنیتی محافظت می‌شود'}
            </div>
          </motion.div>
        </AnimatePresence>
      </div>
    </>
  )

  return (
    <div className="min-h-screen" style={{ backgroundColor: 'var(--surface-canvas)' }}>
      {/* نوار بالا */}
      <header className="flex items-center justify-between px-5 py-4 sm:px-8" dir="rtl">
        <a
          href="/"
          className="flex items-center gap-1.5 text-sm font-medium"
          style={{ color: 'var(--text-secondary)' }}
        >
          <ArrowRight size={16} />
          بازگشت به صفحه اصلی
        </a>
        <ThemeToggle />
      </header>

      {/*
        ⚠️ این صفحه نشانه‌ی «محتوای اصلی» نداشت.

        `AuthPage` از `AuthScreen` استفاده نمی‌کند (برخلافِ صفحه‌های بازیابی
        رمز و کدِ یک‌بارمصرف)، پس تغییرِ آن فایل اینجا اثری نداشت و پیوندِ
        «پرش به محتوا» جایی برای رفتن نداشت — که در مرورگر هم دیده شد.
      */}
      <main id="main-content" tabIndex={-1}>
        {/* --- دسکتاپ: دو پنلِ کشویی --- */}
        <div
          className="relative mx-4 mb-6 hidden overflow-hidden rounded-3xl border lg:block"
          style={{ height: 'calc(100vh - 6rem)', borderColor: 'var(--border-subtle)' }}
        >
          {/* پنل فرم — زیرِ پنل تصویر */}
          <motion.div
            className="scrollbar-thin absolute top-0 h-full w-1/2 overflow-y-auto"
            style={{ left: 0, zIndex: 10, backgroundColor: 'var(--surface-canvas)' }}
            animate={{ x: isLogin ? '100%' : '0%' }}
            transition={SLIDE}
          >
            {/*
            مرکزچینیِ امن: اگر فرم کوتاه‌تر از پنل باشد وسط می‌نشیند، و اگر
            بلندتر شد (مثلاً با ظاهرشدن خطاهای زیر ورودی‌ها) از بالا اسکرول
            می‌شود و سرتیترش بریده نمی‌شود.
          */}
            <div className="flex min-h-full items-center justify-center px-10 py-4">
              {renderForm('auth-tab-pill-desktop')}
            </div>
          </motion.div>

          {/* پنل تصویر — رویِ پنل فرم می‌لغزد */}
          <motion.div
            className="absolute top-0 h-full w-1/2 overflow-hidden"
            style={{ left: 0, zIndex: 20 }}
            animate={{ x: isLogin ? '0%' : '100%' }}
            transition={SLIDE}
          >
            {brandPanel}
          </motion.div>
        </div>

        {/* --- موبایل: فقط فرم --- */}
        <div className="flex items-start justify-center px-5 pb-12 pt-4 lg:hidden">
          {renderForm('auth-tab-pill-mobile')}
        </div>
      </main>

      {/* بیرونِ پنل‌های کشویی: `fixed` درونِ والدِ transformدار به آن والد می‌چسبد */}
      {termsLoaded && (
        <Suspense fallback={null}>
          <TermsDialog open={termsOpen} onClose={closeTerms} />
        </Suspense>
      )}
    </div>
  )
}
