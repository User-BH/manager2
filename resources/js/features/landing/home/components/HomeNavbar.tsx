import { type CSSProperties, type ReactNode, useEffect, useState } from 'react'
import { Link } from '@/shared/lib/mpaNav'
import { motion } from 'framer-motion'
import { X } from 'lucide-react'
import { useToggle } from '@/shared/hooks'
import { ThemeToggle } from '@/shared/layout/ThemeToggle'
import { Logo } from '@/shared/common/Logo'
import { scrollToSection } from '@/shared/lib/scroll'
import { isBlogEnabled, isViewerAuthenticated } from '@/shared/lib/viewer'
import { PANEL_TOUR } from '@/features/landing/content/sections'

/** به‌جای href لنگری، شناسه‌ی بخش؛ حرکت با اسکرول نرم انجام می‌شود و آدرس
    سایت دست‌نخورده می‌ماند. */
const sectionLinks = [
  { label: 'ویژگی‌ها', section: 'features' },
  // نامِ بخش از یک جا — همان در عنوانِ خودِ بخش و فوتر (مرحلهٔ ۷ · فاز ۵)
  { label: PANEL_TOUR.name, section: PANEL_TOUR.id },
  { label: 'نظرات', section: 'testimonials' },
]

export type NavbarPage = 'home' | 'demo' | 'support' | 'blog'

/**
 * مقصدهایی که در **هر سه** صفحه دیده می‌شوند (R31).
 *
 * «سوالات متداول» یک بخش از صفحه‌ی پشتیبانی است و نه صفحه‌ی جدا، پس با
 * `?topic=faq` می‌رود — همان قراردادی که فوتر از قبل استفاده می‌کند و
 * خودِ `SupportPage` بلد است بازش کند و به آن اسکرول کند.
 */
const pageLinks: Array<{ id: NavbarPage; label: string; to: string }> = [
  { id: 'demo', label: 'دمو', to: '/demo' },
  { id: 'blog', label: 'بلاگ', to: '/blog' },
  { id: 'support', label: 'سوالات متداول', to: '/support?topic=faq' },
]

/**
 * هدرِ صفحه‌های عمومی.
 *
 * ─── چرا `page` جای `minimal` نشست (R31) ───────────────────────────────────
 * `minimal` یک بولی بود با معنای «این صفحه بخش‌های صفحه‌ی فرود را ندارد».
 * حالا هدر باید بداند **کدام** صفحه است، نه فقط «فرود نیست»: در `/demo`
 * آیتمِ «دمو» و در `/support` آیتمِ «سوالات متداول» باید حذف شوند، چون
 * لینکی که به صفحه‌ی فعلی برمی‌گردد فقط جای مفید را اشغال می‌کند.
 */
export function HomeNavbar({ page = 'home' }: { page?: NavbarPage } = {}) {
  const [scrolled, setScrolled] = useState(false)
  const [mobileOpen, toggleMobileOpen, setMobileOpen] = useToggle(false)

  /*
   * سرور این را در `<head>` گذاشته، پس همان اولین رندر درست است و کاربرِ
   * واردشده هیچ‌وقت دکمه‌ی «ورود» را نمی‌بیند تا بعد عوض شود. مقدارش در طولِ
   * عمرِ صفحه ثابت است، پس state لازم ندارد.
   */
  const authenticated = isViewerAuthenticated()

  // لینکِ صفحه‌ی جاری حذف می‌شود؛ بقیه می‌مانند
  // بلاگ فقط وقتی پرچمش روشن است (فاز ۱۱)
  const links = pageLinks.filter(
    (link) => link.id !== page && (link.id !== 'blog' || isBlogEnabled()),
  )

  useEffect(() => {
    function handleScroll() {
      setScrolled(window.scrollY > 24)
    }
    handleScroll()
    window.addEventListener('scroll', handleScroll, { passive: true })
    return () => window.removeEventListener('scroll', handleScroll)
  }, [])

  function jump(section: string) {
    setMobileOpen(false)
    scrollToSection(section)
  }

  return (
    <motion.header
      initial={{ y: -80, opacity: 0 }}
      animate={{ y: 0, opacity: 1 }}
      transition={{ duration: 0.6, ease: [0.22, 1, 0.36, 1] }}
      className="fixed inset-x-0 top-0 z-50 transition-all duration-300"
      style={{
        backgroundColor: scrolled
          ? 'color-mix(in srgb, var(--surface-base) 85%, transparent)'
          : 'transparent',
        boxShadow: scrolled ? '0 1px 0 var(--border-subtle)' : 'none',
        backdropFilter: scrolled ? 'blur(14px)' : 'none',
      }}
    >
      <div
        className="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-6"
        dir="rtl"
      >
        {page === 'home' ? (
          <Logo size={34} />
        ) : (
          <Link
            to="/"
            aria-label="بازگشت به صفحه اصلی"
            className="transition-opacity hover:opacity-80"
          >
            <Logo size={34} />
          </Link>
        )}

        <nav className="hidden items-center gap-7 md:flex">
          {/* بخش‌های صفحه‌ی فرود فقط در خودِ صفحه‌ی فرود معنا دارند */}
          {page === 'home' &&
            sectionLinks.map((link) => (
              <NavItem
                key={link.section}
                label={link.label}
                onClick={() => scrollToSection(link.section)}
              />
            ))}

          {/* «دمو» و «سوالات متداول» در هر سه صفحه (منهای صفحه‌ی خودشان) */}
          {links.map((link) => (
            <NavItem key={link.id} label={link.label} to={link.to} />
          ))}
        </nav>

        {/*
          تم و دکمه‌های ورود/ثبت‌نام از ۶۰۰ به بالا به‌صورت خطی دیده می‌شوند.

          🔴 باگِ ‎۶۰۰–۷۶۸ (مرحلهٔ ۷ · فاز ۵): پیوندهای بالا از ‎۷۶۸ (`md`)
          دیده می‌شوند ولی برگر فقط زیرِ ‎۶۰۰ بود. در این فاصله «ویژگی‌ها»،
          «گالری»، «نظرات»، «دمو»، «بلاگ» و «سوالات متداول» در هیچ‌جای هدر
          نبودند — در هر چهار صفحه‌ی عمومی. حالا برگر تا ‎۷۶۸ می‌ماند و
          آستانه‌اش با پیوندها یکی است؛ این ردیف کنارش می‌نشیند.
        */}
        <div className="hidden items-center gap-3 min-[600px]:flex">
          <ThemeToggle />
          {authenticated ? (
            <Link
              to="/dashboard"
              className="rounded-xl px-4 py-2 text-[13.5px] font-semibold text-white shadow-sm transition-transform duration-200 hover:scale-105"
              style={{ backgroundColor: 'var(--color-brand-500)' }}
            >
              ورود به داشبورد
            </Link>
          ) : (
            <>
              <Link
                to="/auth"
                className="rounded-xl px-4 py-2 text-[13.5px] font-semibold transition-colors hover:opacity-90"
                style={{ color: 'var(--text-secondary)' }}
              >
                ورود
              </Link>
              <Link
                to="/auth/register"
                className="rounded-xl px-4 py-2 text-[13.5px] font-semibold text-white shadow-sm transition-transform duration-200 hover:scale-105"
                style={{ backgroundColor: 'var(--color-brand-500)' }}
              >
                ثبت‌نام رایگان
              </Link>
            </>
          )}
        </div>

        {/*
          تم **بیرون** از منوی برگر و کنارِ خودش (R31).

          پیش از این تنها راهِ تغییرِ تم در موبایل، بازکردنِ منو بود — یعنی
          کاری که کاربر روزی چند بار می‌کند پشتِ دو کلیک بود، در حالی که
          دکمه‌اش جا داشت کنارِ برگر بنشیند.
        */}
        <div className="flex items-center gap-2 md:hidden">
          {/* از ‎۶۰۰ به بالا تم در ردیفِ بالاست؛ دو کلیدِ تم کنارِ هم نمی‌آیند */}
          <span className="min-[600px]:hidden">
            <ThemeToggle />
          </span>

          <motion.button
            onClick={toggleMobileOpen}
            whileHover={{ scale: 1.06 }}
            whileTap={{ scale: 0.92 }}
            className="group flex h-10 w-10 flex-col items-center justify-center gap-[3.5px] rounded-xl border transition-colors hover:bg-(--surface-sunken)"
            style={{ borderColor: 'var(--border-subtle)', color: 'var(--text-primary)' }}
            aria-label="منو"
            aria-expanded={mobileOpen}
          >
            {mobileOpen ? (
              <X size={20} />
            ) : (
              <>
                <span className="h-0.5 w-4 rounded-full bg-current transition-all duration-300 group-hover:w-5" />
                <span className="h-0.5 w-5 rounded-full bg-current transition-all duration-300 group-hover:w-3" />
                <span className="h-0.5 w-4 rounded-full bg-current transition-all duration-300 group-hover:w-5" />
              </>
            )}
          </motion.button>
        </div>
      </div>

      {/*
        منوی برگر: فقط مقصدها (R31).

        ─── دو تغییر ────────────────────────────────────────────────────────
        ۱. تمِ سایت از اینجا بیرون رفت و کنارِ خودِ برگر نشست.
        ۲. پس‌زمینه دیگر `var(--surface-base)` نیست.

        دومی یک باگِ تأییدشده بود: آن متغیر در تمِ روشن دقیقاً `#ffffff` است
        و پنل هیچ blur نداشت، پس منو مثل یک ورقه‌ی سفیدِ چسبیده روی صفحه
        دیده می‌شد — در حالی که خودِ هدر پس از اسکرول شفاف و مات است. حالا
        همان فرمولِ هدر را می‌گیرد و با صفحه یکی می‌شود.
      */}
      {mobileOpen && (
        <motion.div
          initial={{ opacity: 0, height: 0 }}
          animate={{ opacity: 1, height: 'auto' }}
          exit={{ opacity: 0, height: 0 }}
          className="overflow-hidden border-t px-4 pb-5 pt-3 md:hidden"
          style={{
            backgroundColor: 'color-mix(in srgb, var(--surface-base) 88%, transparent)',
            backdropFilter: 'blur(16px)',
            borderColor: 'var(--border-subtle)',
          }}
          dir="rtl"
        >
          <div className="flex flex-col gap-2">
            {/* از ‎۶۰۰ تا ‎۷۶۸ ورود و ثبت‌نام در ردیفِ بالا هستند؛ تکرار نمی‌شوند */}
            <div className="flex flex-col gap-2 min-[600px]:hidden">
              {authenticated ? (
                <MenuButton primary label="ورود به داشبورد" to="/dashboard" />
              ) : (
                <>
                  <MenuButton label="ورود" to="/auth" />
                  <MenuButton primary label="ثبت‌نام رایگان" to="/auth/register" />
                </>
              )}
            </div>

            {/*
              بخش‌های صفحه‌ی فرود در منو (فاز ۵): پیش از این روی موبایل هیچ
              راهی به آن‌ها جز اسکرولِ دستی نبود.
            */}
            {page === 'home' &&
              sectionLinks.map((link) => (
                <MenuButton
                  key={link.section}
                  label={link.label}
                  onClick={() => jump(link.section)}
                />
              ))}

            {links.map((link) => (
              <MenuButton
                key={link.id}
                label={link.label}
                to={link.to}
                onClick={() => setMobileOpen(false)}
              />
            ))}
          </div>
        </motion.div>
      )}
    </motion.header>
  )
}

/** یا به صفحه‌ای می‌رود (`to`: پیوندِ واقعی، تا خزنده و «باز کردن در زبانه‌ی تازه» هم کار کنند) یا کاری در همین صفحه می‌کند */
type NavTarget = { to?: string; onClick?: () => void }

function NavTargetElement({
  to,
  onClick,
  ...rest
}: NavTarget & { className: string; style: CSSProperties; children: ReactNode }) {
  return to ? <Link to={to} onClick={onClick} {...rest} /> : <button onClick={onClick} {...rest} />
}

/** آیتمِ نوارِ بالا، با خطِ زیرین که از وسط باز می‌شود. */
function NavItem({ label, ...target }: { label: string } & NavTarget) {
  return (
    <NavTargetElement
      {...target}
      className="group relative text-[13.5px] font-medium transition-colors hover:opacity-80"
      style={{ color: 'var(--text-secondary)' }}
    >
      {label}
      <span
        className="absolute -bottom-1 left-1/2 h-0.5 w-0 -translate-x-1/2 rounded-full transition-all duration-300 group-hover:w-full"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      />
    </NavTargetElement>
  )
}

/** آیتمِ منوی برگر: تمام‌عرض و بلند، تا هدفِ لمس تنگ نشود. */
function MenuButton({
  label,
  primary = false,
  ...target
}: { label: string; primary?: boolean } & NavTarget) {
  return (
    <NavTargetElement
      {...target}
      className="w-full rounded-xl border py-2.5 text-center text-sm font-semibold transition-transform active:scale-[0.98]"
      style={
        primary
          ? {
              backgroundColor: 'var(--color-brand-500)',
              borderColor: 'transparent',
              color: '#fff',
            }
          : { borderColor: 'var(--border-subtle)', color: 'var(--text-primary)' }
      }
    >
      {label}
    </NavTargetElement>
  )
}
