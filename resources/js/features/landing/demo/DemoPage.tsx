import { Suspense, lazy, useState } from 'react'
import { Link } from '@/shared/lib/mpaNav'
import { motion } from 'framer-motion'
import { ArrowRight } from 'lucide-react'
import { LazyVisible } from '@/shared/ui/LazyVisible'
import { heroImages } from '@/shared/constants/images'
import { HomeNavbar } from '../home/components/HomeNavbar'
import { FloatingActions } from '../home/components/FloatingActions'
import { DemoSignboard } from './DemoSignboard'
import { DemoTour } from './DemoTour'
import type { VideoChapter } from './VideoPlayer'
import { isViewerAuthenticated } from '@/shared/lib/viewer'

/** فصل‌های ویدیو — روی نوار پیشرفت هم نشانه می‌خورند. */
const chapters: VideoChapter[] = [
  { at: 0, label: 'داشبورد' },
  { at: 12, label: 'واحدها و ساکنین' },
  { at: 28, label: 'صدور قبض' },
  { at: 45, label: 'پرداخت آنلاین' },
  { at: 60, label: 'اطلاعیه و پیام‌رسان' },
  { at: 75, label: 'گزارش‌ها' },
]

/** پخش‌کننده فقط وقتی بار می‌شود که فایلِ ویدیو روی سرور هست (`demo.blade.php` می‌گوید)؛ تا آن روز تورِ تصویری می‌آید */
const VideoPlayer = lazy(() => import('./VideoPlayer').then((m) => ({ default: m.VideoPlayer })))
const hasDemoVideo = () => document.querySelector('meta[name="demo-video"]') !== null

/**
 * صفحه‌ی دمو — مقصد دکمه‌ی «مشاهده دمو» در صفحه‌ی اصلی.
 *
 * نوار بالا در حالت کمینه است — فقط لوگو و نامِ برند، که خودش لینکِ بازگشت به
 * صفحه‌ی اصلی است. فوتر اینجا نیست تا صفحه یک‌نفس تا پایان دیده شود؛ راه‌های
 * دسترسی هم در دو دکمه‌ی شناورِ گوشه‌ی صفحه هست.
 */
export function DemoPage() {
  const authenticated = isViewerAuthenticated()
  // فصل‌ها فقط وقتی معنا دارند که خودِ ویدیو باشد
  const [video, setVideo] = useState(hasDemoVideo)

  return (
    <div style={{ backgroundColor: 'var(--surface-canvas)' }}>
      <HomeNavbar page="demo" />

      <main
        id="main-content"
        tabIndex={-1}
        className="mx-auto max-w-5xl px-4 pb-20 pt-4 sm:px-6"
        dir="rtl"
      >
        {/* ---------- سرتیتر: تابلوی چراغانی روی دستِ شخصیت ساختمانی ---------- */}
        <DemoSignboard>
          <span
            className="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[11.5px] font-bold"
            style={{
              backgroundColor: 'color-mix(in srgb, var(--color-brand-500) 12%, transparent)',
              color: 'var(--color-brand-600)',
            }}
          >
            دمو
          </span>

          <h1
            className="mt-4 text-3xl font-extrabold sm:text-4xl"
            style={{ color: 'var(--text-primary)' }}
          >
            یک دور کامل داخل پنل
          </h1>
          <p
            className="mx-auto mt-4 max-w-xl text-[15px] leading-8"
            style={{ color: 'var(--text-secondary)' }}
          >
            همه‌ی بخش‌های داشبورد را با عکس واقعی ببینید؛ از صدور قبض و پرداخت آنلاین تا نگهبانی،
            رزرو مشاعات و دستیار هوش مصنوعی.
          </p>
        </DemoSignboard>

        {/* ---------- پخش‌کننده ---------- */}
        <motion.div
          initial={{ opacity: 0, y: 30 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.7, delay: 0.12, ease: [0.22, 1, 0.36, 1] }}
          className="mt-4"
        >
          {video ? (
            <Suspense fallback={<div className="aspect-video w-full" />}>
              <VideoPlayer
                src="/videos/demo.mp4"
                poster={heroImages.buildingNight}
                chapters={chapters}
                onMissing={() => setVideo(false)}
              />
            </Suspense>
          ) : (
            <DemoTour />
          )}
        </motion.div>

        {/* ---------- فصل‌ها ---------- */}
        {video && (
          <motion.div
            initial={{ opacity: 0 }}
            animate={{ opacity: 1 }}
            transition={{ duration: 0.5, delay: 0.3 }}
            className="mt-5 flex flex-wrap justify-center gap-2"
          >
            {chapters.map((chapter) => (
              <span
                key={chapter.at}
                className="rounded-full border px-3 py-1 text-[11.5px] font-medium"
                style={{ borderColor: 'var(--border-subtle)', color: 'var(--text-tertiary)' }}
              >
                {chapter.label}
              </span>
            ))}
          </motion.div>
        )}

        {/* ---------- توضیح امکانات ---------- */}
        <div className="mt-16">
          <h2
            className="text-center text-2xl font-extrabold"
            style={{ color: 'var(--text-primary)' }}
          >
            داخل ساکنا چه چیزهایی هست
          </h2>

          <LazyVisible
            load={() => import('./DemoCards')}
            height={4547}
            heightClass="mt-8 h-[4547px] sm:h-[2364px] lg:h-[1740px]"
          />
        </div>

        {/* ---------- فراخوان ---------- */}
        <motion.div
          initial={{ opacity: 0, y: 20 }}
          whileInView={{ opacity: 1, y: 0 }}
          viewport={{ once: true }}
          transition={{ duration: 0.5 }}
          className="mt-16 overflow-hidden rounded-3xl border p-8 text-center sm:p-10"
          style={{
            borderColor: 'var(--border-subtle)',
            background:
              'linear-gradient(130deg, color-mix(in srgb, var(--color-brand-500) 12%, transparent), transparent 65%)',
            backgroundColor: 'var(--surface-base)',
          }}
        >
          <h2
            className="text-xl font-extrabold sm:text-2xl"
            style={{ color: 'var(--text-primary)' }}
          >
            آماده‌اید خودتان امتحان کنید؟
          </h2>
          <p
            className="mx-auto mt-3 max-w-md text-[13.5px] leading-7"
            style={{ color: 'var(--text-secondary)' }}
          >
            {authenticated
              ? 'حساب شما آماده است؛ از داشبورد ادامه بدهید.'
              : 'ساخت حساب رایگان است و برای شروع فقط یک شماره موبایل لازم دارید.'}
          </p>

          <div className="mt-6 flex flex-wrap items-center justify-center gap-3">
            <Link
              to={authenticated ? '/dashboard' : '/auth/register'}
              className="group flex items-center gap-2 rounded-2xl px-6 py-3.5 text-sm font-bold text-white shadow-lg transition-transform duration-200 hover:scale-105"
              style={{ backgroundColor: 'var(--color-brand-500)' }}
            >
              {authenticated ? 'ورود به داشبورد' : 'شروع رایگان'}
              <ArrowRight
                size={16}
                className="rotate-180 transition-transform group-hover:-translate-x-1"
              />
            </Link>
            <Link
              to="/"
              className="rounded-2xl border px-6 py-3.5 text-sm font-semibold transition-colors hover:bg-(--surface-sunken)"
              style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
            >
              بازگشت به صفحه اصلی
            </Link>
          </div>
        </motion.div>
      </main>

      <FloatingActions />
    </div>
  )
}
