import { defineConfig } from 'vite'
import laravel from 'laravel-vite-plugin'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'
import { fileURLToPath, URL } from 'node:url'

/** آیکون‌های صفحه‌های بارگذاریِ اول، و خودِ سازنده‌ی آیکون (`createLucideIcon`) */
const FIRST_LOAD_ICONS =
  /lucide-react(?!.*[\\/]icons[\\/])|lucide-react.+[\\/]icons[\\/](arrow-left|arrow-right|arrow-up|badge-percent|bell|building-2|chart-column|check|chevron-down|circle-alert|circle-check|circle-play|circle-question-mark|clipboard-list|cloud-off|download|external-link|eye|eye-off|file-text|image|layout-dashboard|life-buoy|link-2|loader-circle|lock|log-in|mail|map-pin|maximize|megaphone|message-circle|message-square|message-square-heart|minimize|moon|pause|phone|play|receipt|refresh-cw|rotate-ccw|send|share-2|shield-check|smartphone|sparkles|sun|triangle-alert|user|user-plus|users-round|volume-2|volume-x|wallet|wifi|x)\.\w+$/

export default defineConfig({
  plugins: [
    laravel({
      /*
       * چند entry:
       *  - main.tsx: داشبوردِ SPA (روت‌های محافظت‌شده با react-router).
       *  - entries/{home,demo,support,auth,blog}.tsx: صفحه‌های عمومیِ MPA؛ هر
       *    کدام یک island است که لاراول به‌صورت یک سندِ HTMLِ مستقل سرو
       *    می‌کند. جداکردنِ entryها یعنی هر صفحه فقط کدِ خودش را می‌گیرد و
       *    خزنده‌ها/هوش‌مصنوعی‌ها HTMLِ واقعیِ همان صفحه را با هدرِ مخصوصش می‌بینند.
       */
      input: [
        'resources/css/app.css',
        'resources/js/app/main.tsx',
        'resources/js/app/entries/home.tsx',
        'resources/js/app/entries/demo.tsx',
        'resources/js/app/entries/support.tsx',
        'resources/js/app/entries/auth.tsx',
        // بلاگ (فاز ۱۱): محتوا در HTMLِ سرور است؛ این فقط سرصفحه/پاصفحه و اشتراک
        'resources/js/app/entries/blog.tsx',
      ],
      refresh: true,
    }),
    react({
      /*
       * React Compiler: همه‌ی کامپوننت‌ها به‌صورت خودکار memoize می‌شوند
       * (بدون useMemo/useCallback/React.memoِ دستی). کامپایلر هر جا مطمئن
       * نباشد بی‌صدا از خیرِ همان کامپوننت می‌گذرد، پس امن است.
       */
      babel: {
        plugins: [['babel-plugin-react-compiler', { target: '19' }]],
      },
    }),
    tailwindcss(),
  ],
  resolve: {
    // `@/...` imports come straight from the original React project.
    alias: {
      '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
    },
  },
  build: {
    rollupOptions: {
      output: {
        /*
         * تفکیک کتابخانه‌های بزرگ از کد اپلیکیشن.
         *
         * کد ما هر استقرار عوض می‌شود ولی این‌ها ماه‌ها ثابت می‌مانند؛
         * جدا کردنشان یعنی کاربر بازگشتی فقط چانک تغییرکرده را دانلود
         * می‌کند نه ۶۵۰ کیلوبایت کامل را.
         */
        // rolldown فقط شکل تابعی را می‌پذیرد، نه نگاشت شیء‌ای
        /*
         * گروه‌ها به ترتیبِ `priority`: هر ماژول (با وابستگی‌هایش) مالِ نخستین گروهی است که بگیردش. با `manualChunks` این
         * ترتیب دستِ ما نبود و خودِ React واردِ چانکِ آیکون‌های داشبورد می‌شد.
         *
         * ─── آیکون‌ها (R36) ────────────────────────────────────────────────
         * tree-shaking هر آیکونِ lucide را چانکِ خودش می‌کرد: ۷۰ درخواستِ HTTP با میانگینِ ۳۲۲ بایت. حالا دو چانکِ مشترک:
         * `vendor-icons` فقط آیکون‌های صفحه‌های بارگذاریِ اول (فرود، ورود، پشتیبانی، وبلاگ) و `dashboard-icons` بقیه، تا صفحه‌ی
         * فرود آیکونِ داشبورد دانلود نکند. آیکونِ تازه‌ی آن صفحه‌ها را به `FIRST_LOAD_ICONS` بیفزایید.
         *
         * zod و react-hook-form عمداً این‌جا نیستند: چانکِ نام‌دار به وابستگیِ ثابتِ main تبدیل می‌شد و صفحه‌ی فرود — که هیچ فرمی
         * ندارد — صد کیلوبایت اعتبارسنجی دانلود می‌کرد.
         */
        codeSplitting: {
          groups: [
            {
              name: 'vendor-react',
              test: /\/node_modules\/(react|react-dom|react-router|react-router-dom|scheduler)\//,
              priority: 50,
            },
            {
              name: 'vendor-motion',
              test: /node_modules.+(framer-motion|motion-dom|motion-utils)/,
              priority: 40,
            },
            { name: 'vendor-swiper', test: /node_modules.+swiper/, priority: 30 },
            { name: 'vendor-icons', test: FIRST_LOAD_ICONS, priority: 20 },
            { name: 'dashboard-icons', test: /lucide-react.+[\\/]icons[\\/]/, priority: 10 },
            // دکمه‌ی تم و تولتیپش همیشه با هم می‌آیند؛ مصرفِ تولتیپ در ماشین‌حساب یک درخواستِ جدا به صفحه‌ی فرود می‌افزود
            {
              name: 'ThemeToggle',
              test: /shared[\\/](layout[\\/]ThemeToggle|ui[\\/]Tooltip)\.tsx/,
              priority: 5,
            },
            // دو فایلِ ۳۰۰ بایتی که همیشه با هم می‌آیند («جزئیات ۷»): یک درخواست کمتر
            { name: 'Logo', test: /[\\/]Logo(Mark)?\.tsx/, priority: 5 },
          ],
        },
      },
    },
  },

  server: {
    watch: {
      ignored: ['**/storage/framework/views/**'],
    },
  },
})
