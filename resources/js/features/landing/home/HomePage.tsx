import { ScrollProgressBar } from './components/ScrollProgressBar'
import { HomeNavbar } from './components/HomeNavbar'
import { HeroSection } from './components/HeroSection'
import { StatsSection } from './components/StatsSection'
import { CtaSection } from './components/CtaSection'
import { HomeFooter } from './components/HomeFooter'
import { FloatingActions } from './components/FloatingActions'
import { LazyVisible } from '@/shared/ui/LazyVisible'

export function HomePage() {
  // عنوان و متادیتا سمتِ سرور تنظیم می‌شوند (SEO)، پس اینجا document.title را
  // بازنویسی نمی‌کنیم.
  return (
    // overflow-x-clip تورِ ایمنی است: اگر عنصری (مثلاً انیمیشنِ ورودِ یک بخش
    // که هنوز اجرا نشده) کمی از لبه بیرون بزند، صفحه اسکرول افقی و قابلیت
    // zoom out پیدا نکند. عمداً clip است نه hidden، چون hidden یک کانتینر
    // اسکرول می‌سازد و position: sticky داخلش را خراب می‌کند.
    <div className="overflow-x-clip" style={{ backgroundColor: 'var(--surface-canvas)' }}>
      <ScrollProgressBar />
      <HomeNavbar />

      <main id="main-content" tabIndex={-1}>
        <HeroSection />
        <StatsSection />
        {/*
          ⚠️ هر دو بخشِ اسلایدری تنبل‌اند (R36).

          Swiper ‎۲۷٫۵KB فشرده است و پیش از این در بارگذاریِ **اولِ** صفحه‌ی
          فرود می‌آمد — همان صفحه‌ای که سرعتش برای SEO مهم است — در حالی که
          هر دو اسلایدر پایین‌تر از تا هستند و بازدیدکننده ممکن است اصلاً
          تا آن‌ها نرسد.
        */}
        {/*
          ارتفاع‌های جای‌گیر با سنجشِ واقعی در ‎۳۸۰، ‎۷۰۰ و ‎۱۲۸۰ (فاز ۵):
          تبلیغ ‎۲۰۰/۲۴۸/۲۸۰، تور ‎۶۸۶/۶۶۲ (مرحلهٔ ۹ · فاز ۱: قابِ ۳۵۰ به‌جای ۳۶۰)، نظرات ‎۶۰۲/۵۹۴.
        */}
        <LazyVisible
          load={() => import('./components/AdBannerSection')}
          height={200}
          heightClass="h-[200px] sm:h-[248px] lg:h-[280px]"
        />
        {/* «ویژگی‌ها» هم تنبل شد («جزئیات ۷»): دوازده کارت با متن و آیکون زیرِ تا؛ متنشان از اول در HTML ِ سرور هست */}
        <LazyVisible
          id="features"
          load={() => import('./components/FeaturesSection')}
          height={4770}
          // سنجیده در ۳۲۰ تا ۱۴۴۰ (`responsive.spec`)؛ متنِ کارت‌ها با هر عرض جورِ دیگری می‌شکند. مرزها با rem تا ترتیبشان با sm و lg درست بماند
          heightClass="h-[5157px] min-[21.875rem]:h-[4890px] min-[23.5rem]:h-[4770px] min-[25.3rem]:h-[4690px] min-[31.25rem]:h-[4330px] sm:h-[2674px] md:h-[2531px] min-[53.75rem]:h-[2459px] lg:h-[1913px] min-[71.875rem]:h-[1794px]"
        />
        <LazyVisible
          id="panel-tour"
          load={() => import('./components/GallerySwiperSection')}
          height={686}
          heightClass="h-[686px] sm:h-[662px]"
        />
        <LazyVisible
          id="testimonials"
          load={() => import('./components/TestimonialsSection')}
          height={602}
          heightClass="h-[602px] sm:h-[594px]"
        />
        <CtaSection />
      </main>

      <HomeFooter />

      <FloatingActions />
    </div>
  )
}
