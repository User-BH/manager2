import { ChevronDown } from 'lucide-react'
import { Card } from '@/shared/ui/Card'

interface Guide {
  id: string
  title: string
  use: string
  /** آنچه باید در فرمِ «شناسه‌ها» نوشته شود */
  needs: { name: string; example?: string; optional?: boolean; note: string }[]
  steps: string[]
  check: string
  iran: string
}

/**
 * «چه اطلاعاتی لازم است و از کجا بیاورم» («جزئیات ۷»، بندِ ۷). هیچ‌کدام رمزِ حسابِ خودِ شما را نمی‌خواهد؛ فقط شناسه‌هایی که سرویس برای سایت
 * می‌سازد. نامِ منوها همان نامِ انگلیسیِ خودِ سرویس است تا در صفحه پیدا شود.
 */
const GUIDES: Guide[] = [
  {
    id: 'sentry',
    title: 'Sentry',
    use: 'هر خطای سایت و سرور را با جزئیات فنی ثبت می‌کند تا پیش از شکایت کاربر آن را ببینید.',
    needs: [
      {
        name: 'DSN سرور',
        example: 'https://abc123@o456.ingest.sentry.io/789',
        note: 'نشانی پروژه‌ی Laravel؛ لازم است.',
      },
      {
        name: 'DSN مرورگر',
        optional: true,
        note: 'نشانی پروژه‌ی دوم از نوع React. اگر خالی بماند، خطای مرورگر هم به پروژه‌ی اول می‌رود.',
      },
      { name: 'محیط', example: 'production', note: 'برای سایت اصلی همین را بنویسید.' },
      {
        name: 'نرخ نمونه‌برداری کارایی',
        example: '0.1',
        optional: true,
        note: 'سهمی از درخواست‌ها که سرعتشان سنجیده می‌شود. با ۰ شروع کنید تا سهمیه‌ی رایگان تمام نشود.',
      },
      {
        name: 'توکن',
        optional: true,
        note: 'فقط وقتی لازم است که کد فشرده‌ی سایت را هم به Sentry بفرستید؛ فعلا خالی بگذارید.',
      },
    ],
    steps: [
      'در sentry.io با ایمیل حساب بسازید و یک سازمان (Organization) بسازید.',
      'از Projects دکمه‌ی Create Project را بزنید، Laravel را انتخاب کنید و نام پروژه را sakena بگذارید.',
      'در Settings، بخش Projects، پروژه را باز کنید و به Client Keys (DSN) بروید.',
      'نشانی کنار DSN را کپی کنید و در خانه‌ی «DSN سرور» همین صفحه بگذارید.',
      'برای خطای مرورگر همین مراحل را با نوع React تکرار کنید و نشانی‌اش را در «DSN مرورگر» بنویسید.',
      '«ذخیره‌ی تنظیمات» را بزنید.',
    ],
    check: 'در Sentry، بخش Issues را باز کنید؛ اولین خطای واقعی سایت آن‌جا دیده می‌شود.',
    iran: 'سایت sentry.io ممکن است از ایران باز نشود و سرور ایران هم به آن وصل نشود. راه جایگزین نصب GlitchTip روی یک سرور خودتان است که همین DSN را می‌سازد. تا آن وقت، فهرست «خطاها» در پایین همین صفحه مستقل از Sentry کار می‌کند.',
  },
  {
    id: 'ga4',
    title: 'Google Analytics 4',
    use: 'نشان می‌دهد بازدیدکننده‌ها از کجا آمده‌اند، کدام صفحه‌ها را دیده‌اند و کجا رفته‌اند.',
    needs: [
      {
        name: 'Measurement ID',
        example: 'G-AB12CD34EF',
        note: 'شناسه‌ی جریان وب؛ همیشه با G- شروع می‌شود و لازم است.',
      },
      {
        name: 'API Secret',
        optional: true,
        note: 'فقط برای فرستادن رویداد از سرور؛ خالی بماند هم آمار کامل است.',
      },
    ],
    steps: [
      'در analytics.google.com با حساب گوگل وارد شوید و Start measuring را بزنید.',
      'نام حساب و نام Property را «ساکنا»، منطقه‌ی زمانی را Iran و واحد پول را دلخواه بگذارید.',
      'در Data Streams گزینه‌ی Web را بزنید و نشانی https://sakena.ir را بنویسید.',
      'پس از ساخت جریان، Measurement ID بالای صفحه را کپی کنید و در همین صفحه بنویسید.',
      'اگر API Secret خواستید، در همان صفحه‌ی جریان به Measurement Protocol API secrets بروید و Create را بزنید.',
      '«ذخیره‌ی تنظیمات» را بزنید.',
    ],
    check:
      'سایت را در یک پنجره‌ی دیگر باز کنید و در Google Analytics به Reports و بعد Realtime بروید؛ خودتان باید دیده شوید.',
    iran: 'فایل آمار گوگل از googletagmanager.com می‌آید که از آبان ۱۴۰۲ در ایران مختل یا فیلتر گزارش شده است؛ پس بازدید کسی که فیلترشکن ندارد ممکن است شمرده نشود. عدد کامل بازدید را از «گزارش بازه» در «آمار پلتفرم» ببینید که روی سرور خود ساکنا شمرده می‌شود.',
  },
  {
    id: 'gtm',
    title: 'Google Tag Manager',
    use: 'جایی برای افزودن کد سرویس‌های تبلیغاتی و آماری، بدون تغییر سایت. اگر فقط آمار می‌خواهید به آن نیازی ندارید.',
    needs: [
      {
        name: 'Container ID',
        example: 'GTM-ABC1234',
        note: 'شناسه‌ی ظرف؛ همیشه با GTM- شروع می‌شود.',
      },
    ],
    steps: [
      'در tagmanager.google.com وارد شوید و Create Account را بزنید.',
      'نام حساب را «ساکنا»، نام Container را sakena.ir و نوع آن را Web بگذارید.',
      'شناسه‌ی GTM- که بالای صفحه نشان داده می‌شود را کپی کنید و در همین صفحه بنویسید.',
      'کد نمایش‌داده‌شده را جایی نچسبانید؛ ساکنا خودش آن را اضافه می‌کند.',
      'هر تغییری در Tag Manager بدهید، تا Submit و Publish را نزنید روی سایت نمی‌آید.',
    ],
    check: 'در Tag Manager دکمه‌ی Preview را بزنید و نشانی سایت را بدهید؛ باید Connected نشان دهد.',
    iran: 'همان محدودیت بالا را دارد. اگر GA4 را از داخل Tag Manager فعال می‌کنید، خانه‌ی Measurement ID این صفحه را خالی بگذارید تا هر بازدید دو بار شمرده نشود.',
  },
  {
    id: 'clarity',
    title: 'Microsoft Clarity',
    use: 'نقشه‌ی کلیک‌ها و فیلم رفتار بازدیدکننده را نشان می‌دهد؛ برای این‌که بفهمید کاربر کجای صفحه گیر می‌کند. رایگان است و سقف بازدید ندارد.',
    needs: [
      { name: 'Project ID', example: 'k3x9p2abcd', note: 'رشته‌ی کوتاه حرف و عدد؛ لازم است.' },
    ],
    steps: [
      'در clarity.microsoft.com با حساب مایکروسافت یا گوگل وارد شوید.',
      'New project را بزنید، نام را «ساکنا» و نشانی را https://sakena.ir بگذارید.',
      'به Settings و بعد Overview بروید و Project ID را کپی کنید.',
      'آن را در همین صفحه بنویسید و «ذخیره‌ی تنظیمات» را بزنید.',
      'در Settings، بخش Masking، حالت Strict را انتخاب کنید تا هیچ نوشته‌ای از صفحه‌ها ضبط نشود.',
    ],
    check: 'چند دقیقه در سایت بگردید؛ تا دو ساعت بعد اولین فیلم در Recordings دیده می‌شود.',
    iran: 'گزارشی از بسته بودنش در ایران پیدا نکردیم، ولی خودتان پیش از تکیه بر آن یک بار بدون فیلترشکن امتحانش کنید.',
  },
  {
    id: 'search',
    title: 'Google Search Console',
    use: 'به گوگل می‌گوید سایت مال شماست، نقشه‌ی سایت را به آن می‌دهد و نشان می‌دهد با چه جستجوهایی دیده شده‌اید. مهم‌ترین کار برای بالا آمدن نام «ساکنا» همین است.',
    needs: [
      {
        name: 'کد تأیید گوگل',
        example: 'xT3kQ9…',
        note: 'رشته‌ی داخل content در تگی که گوگل می‌دهد، نه خود تگ.',
      },
      {
        name: 'کد تأیید بینگ',
        optional: true,
        note: 'از bing.com/webmasters؛ نتیجه‌ی ChatGPT و Bing از همین نمایه می‌آید.',
      },
    ],
    steps: [
      'در search.google.com/search-console وارد شوید و Add property را بزنید.',
      'نوع URL prefix را انتخاب کنید و https://sakena.ir را بنویسید.',
      'از روش‌های تأیید، HTML tag را باز کنید و فقط رشته‌ی داخل content را کپی کنید.',
      'آن را در خانه‌ی «کد تأیید گوگل» همین صفحه بنویسید و ذخیره کنید؛ بعد در گوگل Verify را بزنید.',
      'از منوی Sitemaps نشانی sitemap.xml را بفرستید.',
      'در URL Inspection نشانی صفحه‌ی اصلی، ورود، ثبت‌نام، دمو، پشتیبانی و بلاگ را یکی‌یکی بدهید و Request indexing را بزنید.',
    ],
    check:
      'چند روز بعد در Pages تعداد صفحه‌های Indexed و در Performance جستجوهای «ساکنا» دیده می‌شود.',
    iran: 'صفحه‌ی Search Console معمولا از ایران باز می‌شود. جایگاه اول، پیوندهای زیر نتیجه (ورود، ثبت‌نام و …) و حذف پیشنهاد «سانکا» را فقط خود گوگل تعیین می‌کند و هیچ تنظیمی آن را تضمین نمی‌کند.',
  },
]

/** راهنمای گام‌به‌گامِ هر سرویس، کنارِ همان فرمی که شناسه‌ها در آن نوشته می‌شود */
export function ServiceGuide() {
  return (
    <Card
      title="راهنمای گرفتن شناسه‌ها"
      subtitle="برای هر سرویس: چه چیزی لازم است، از کجا می‌آید و چطور مطمئن شوید کار می‌کند"
    >
      <p className="mb-4 text-small leading-7" style={{ color: 'var(--text-secondary)' }}>
        هیچ‌وقت رمز حساب گوگل، مایکروسافت یا Sentry را به کسی ندهید؛ این صفحه هم آن را نمی‌خواهد.
        فقط شناسه‌های زیر را در فرم «شناسه‌ها» بنویسید و ذخیره کنید؛ همان لحظه روی سایت فعال
        می‌شوند. ساکنا بدون هیچ‌کدام از این سرویس‌ها هم کامل کار می‌کند.
      </p>
      <div className="flex flex-col gap-3">
        {GUIDES.map((guide) => (
          <details
            key={guide.id}
            className="group rounded-2xl border"
            style={{ borderColor: 'var(--border-subtle)' }}
          >
            <summary className="flex cursor-pointer list-none items-center justify-between gap-3 rounded-2xl px-4 py-3.5">
              <span className="min-w-0">
                <strong className="block text-body" style={{ color: 'var(--text-primary)' }}>
                  <bdi>{guide.title}</bdi>
                </strong>
                <span className="text-small" style={{ color: 'var(--text-tertiary)' }}>
                  {guide.use}
                </span>
              </span>
              <ChevronDown
                size={17}
                className="shrink-0 transition-transform group-open:rotate-180"
                style={{ color: 'var(--text-tertiary)' }}
              />
            </summary>
            <div
              className="flex flex-col gap-4 border-t px-4 py-4 text-small leading-7"
              style={{ borderColor: 'var(--border-subtle)', color: 'var(--text-secondary)' }}
            >
              <section>
                <h3 className="mb-1.5 font-bold" style={{ color: 'var(--text-primary)' }}>
                  چه اطلاعاتی لازم است
                </h3>
                <ul className="flex flex-col gap-2">
                  {guide.needs.map((need) => (
                    <li key={need.name}>
                      <strong style={{ color: 'var(--text-primary)' }}>{need.name}</strong>
                      {need.optional && ' (اختیاری)'}: {need.note}
                      {need.example && (
                        <>
                          {' '}
                          نمونه:{' '}
                          <code dir="ltr" className="text-tiny">
                            {need.example}
                          </code>
                        </>
                      )}
                    </li>
                  ))}
                </ul>
              </section>
              <section>
                <h3 className="mb-1.5 font-bold" style={{ color: 'var(--text-primary)' }}>
                  از کجا بیاورم
                </h3>
                <ol className="flex list-decimal flex-col gap-1.5 ps-5">
                  {guide.steps.map((step) => (
                    <li key={step}>{step}</li>
                  ))}
                </ol>
              </section>
              <p>
                <strong style={{ color: 'var(--text-primary)' }}>از کجا بفهمم کار می‌کند؟ </strong>
                {guide.check}
              </p>
              <p
                role="note"
                className="rounded-xl px-3.5 py-2.5"
                style={{
                  backgroundColor: 'var(--tone-warning-bg)',
                  color: 'var(--tone-warning-fg)',
                }}
              >
                <strong>دسترسی از ایران: </strong>
                {guide.iran}
              </p>
            </div>
          </details>
        ))}
      </div>
    </Card>
  )
}
