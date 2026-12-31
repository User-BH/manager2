<?php

namespace App\Http\Controllers;

use App\Services\Blog\PublicBlog;
use App\Services\Features\FeatureFlags;
use App\Support\Preview;
use App\Support\PublicContent;
use App\Support\SiteLinks;
use Illuminate\Http\Response;

/**
 * فایل‌های متنیِ سئو: robots.txt ، sitemap.xml و llms.txt.
 *
 * چرا روت به‌جای فایلِ ثابت در public: آدرسِ دامنه (APP_URL) بین محیط‌ها فرق
 * می‌کند و این فایل‌ها باید آدرسِ مطلقِ درست بدهند. با روت، دامنه از پیکربندی
 * خوانده می‌شود و نیازی به دست‌بردن در فایل‌ها هنگام استقرار نیست.
 */
class SeoController extends Controller
{
    /**
     * آدرس‌های عمومیِ قابلِ ایندکس. ورود و ثبت‌نام از «جزئیات ۷» (بندِ ۱۰) هستند تا زیرِ نتیجه‌ی «ساکنا» دیده شوند؛
     * کد، دعوت و QR نیستند.
     *
     * ⚠️ این فهرست **تنها** منبعِ «قابلِ ایندکس» است: هم نقشه‌ی سایت از آن
     * ساخته می‌شود و هم `SecurityHeaders` هر پاسخِ بیرون از آن را
     * `X-Robots-Tag: noindex` می‌کند. صفحه‌ی عمومیِ تازه تا این‌جا نیاید،
     * ایندکس نمی‌شود — پیش‌فرضِ امن همین است، نه برعکس.
     */
    public const PUBLIC_PATHS = [
        ['loc' => '/', 'priority' => '1.0', 'changefreq' => 'weekly'],
        ['loc' => '/demo', 'priority' => '0.8', 'changefreq' => 'monthly'],
        ['loc' => '/support', 'priority' => '0.7', 'changefreq' => 'monthly'],
        ['loc' => '/auth', 'priority' => '0.9', 'changefreq' => 'monthly'],
        ['loc' => '/auth/register', 'priority' => '0.9', 'changefreq' => 'monthly'],
    ];

    /** فایل‌های متنیِ خودِ سئو؛ خزنده باید بخواندشان و noindex رویشان بی‌معناست. */
    public const CRAWLER_FILES = ['/robots.txt', '/sitemap.xml', '/llms.txt'];

    /** آیا این مسیر اجازه‌ی ایندکس‌شدن دارد؟ */
    public static function isIndexable(string $path): bool
    {
        $path = '/'.trim($path, '/');

        return in_array($path, array_column(self::PUBLIC_PATHS, 'loc'), true)
            || in_array($path, self::CRAWLER_FILES, true)
            /*
             * بلاگ (مرحلهٔ ۶ · فاز ۱۱): پیشوندی، چون هر مقاله نامکِ خودش را
             * دارد. پیش‌نویس و نتیجه‌ی جست‌وجو استثنا را خودشان می‌گذارند
             * (`X-Robots-Tag` و `<meta robots>`)، نه این فهرست.
             */
            || $path === '/blog' || str_starts_with($path, '/blog/');
    }

    /** ضبطِ جلسه (Clarity) روی صفحه‌های عمومی مجاز است، نه روی ورود و ثبت‌نام که شماره و کد در آن نوشته می‌شود. */
    public static function allowsRecording(string $path): bool
    {
        return self::isIndexable($path) && ! str_starts_with('/'.trim($path, '/').'/', '/auth/');
    }

    public function robots(): Response
    {
        // Preview (مرحلهٔ ۹ · فاز ۸): هیچ خزنده‌ای، هیچ نقشه‌ی سایتی
        if (Preview::active()) {
            return response("User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        $sitemap = rtrim(config('app.url'), '/').'/sitemap.xml';

        /*
         * 🔴 `/dashboard` و مسیرهای خصوصیِ دیگر عمداً Disallow **نیستند** (مرحلهٔ ۵ · فاز ۷).
         *
         * صفحه‌ای که در robots.txt بسته باشد، خزنده اصلاً بازش نمی‌کند و پس
         * noindexِ آن را هم نمی‌بیند؛ گوگل آدرسِ لخت را اگر جایی لینک شده
         * باشد باز هم ایندکس می‌کند.
         *
         * حالا محافظ خودِ پاسخ است: هر مسیرِ بیرون از
         * `SeoController::PUBLIC_PATHS` هدرِ `X-Robots-Tag: noindex` می‌گیرد.
         * `/api/` بسته می‌ماند چون JSON است و خزیدنش فقط بارِ بیهوده است.
         */
        $lines = [
            'User-agent: *',
            'Allow: /',
            'Disallow: /api/',
            '',
            '# خزنده‌های هوش مصنوعی صراحتاً مجازند',
            'User-agent: GPTBot',
            'Allow: /',
            'User-agent: OAI-SearchBot',
            'Allow: /',
            'User-agent: ChatGPT-User',
            'Allow: /',
            'User-agent: ClaudeBot',
            'Allow: /',
            'User-agent: Claude-Web',
            'Allow: /',
            'User-agent: PerplexityBot',
            'Allow: /',
            'User-agent: Google-Extended',
            'Allow: /',
            '',
            'Sitemap: '.$sitemap,
        ];

        return response(implode("\n", $lines)."\n", 200)
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function sitemap(): Response
    {
        $base = rtrim(config('app.url'), '/');
        $today = now()->toDateString();

        // تصویرهای «تور پنل» با عنوانشان، برای جستجوی تصویرِ گوگل («جزئیات ۷»، بندِ ۱۰)
        $tour = array_map(fn (array $item) => "/images/tour/{$item['image']}.webp", PublicContent::tour());

        $urls = '';
        foreach (self::PUBLIC_PATHS as $p) {
            $changed = match ($p['loc']) {
                '/' => PublicContent::changedOn('pages/features.json', 'pages/panel-tour.json'),
                '/demo' => PublicContent::changedOn('pages/demo.json', 'pages/panel-tour.json'),
                '/support' => PublicContent::changedOn('support-topics.json'),
                default => null,
            };
            $urls .= "  <url>\n"
                ."    <loc>{$base}{$p['loc']}</loc>\n"
                .($changed ? "    <lastmod>{$changed}</lastmod>\n" : '')
                ."    <changefreq>{$p['changefreq']}</changefreq>\n"
                ."    <priority>{$p['priority']}</priority>\n"
                .($p['loc'] === '/demo' ? $this->images($base, $tour) : '')
                ."  </url>\n";
        }

        /*
         * بلاگ (مرحلهٔ ۶ · فاز ۱۱): فقط اگر پرچمش روشن است، و فقط مقاله‌های
         * **منتشرشده‌ی زمان‌رسیده** — پیش‌نویس از نقشه‌ی سایت هم لو نمی‌رود.
         */
        if (app(FeatureFlags::class)->enabled('blog')) {
            $blog = app(PublicBlog::class);
            $posts = $blog->sitemap();
            // «امروز» برای /blog دروغ بود: آخرین تغییرِ واقعی، تازه‌ترین مقاله است (مرحلهٔ ۸ · فاز ۴)
            $blogLastmod = $posts === [] ? $today : max(array_column($posts, 'lastmod'));
            $urls .= "  <url>\n    <loc>{$base}/blog</loc>\n    <lastmod>{$blogLastmod}</lastmod>\n    <changefreq>daily</changefreq>\n    <priority>0.8</priority>\n  </url>\n";

            // صفحه‌ی هر دسته‌ی دارای مقاله — برچسب‌ها و صفحه‌های ۲ به بعد نه (کم‌محتوا/تکراری)
            foreach ($blog->categories() as $category) {
                $urls .= "  <url>\n    <loc>{$base}/blog/category/".rawurlencode($category['slug'])."</loc>\n    <changefreq>weekly</changefreq>\n    <priority>0.5</priority>\n  </url>\n";
            }

            foreach ($posts as $post) {
                $urls .= "  <url>\n    <loc>{$base}{$post['loc']}</loc>\n    <lastmod>{$post['lastmod']}</lastmod>\n    <changefreq>monthly</changefreq>\n    <priority>0.6</priority>\n".$this->images($base, $post['images'])."  </url>\n";
            }
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">'."\n"
            .$urls
            .'</urlset>'."\n";

        return response($xml, 200)->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    /** @param  list<string>  $paths */
    private function images(string $base, array $paths): string
    {
        return implode('', array_map(
            fn (string $path) => "    <image:image><image:loc>{$base}".e($path)."</image:loc></image:image>\n",
            array_values(array_unique($paths)),
        ));
    }

    /**
     * llms.txt — قراردادِ نوظهور برای معرفیِ سایت به دستیارهای هوش مصنوعی
     * (ChatGPT، Claude و…). یک صفحه‌ی مارک‌داونِ فشرده که می‌گوید این سایت
     * چیست، چه می‌کند و مهم‌ترین لینک‌هایش کدام‌اند تا هنگام پرسشِ کاربران
     * درباره‌ی مدیریت ساختمان، این سایت را درست معرفی کنند.
     */
    public function llms(): Response
    {
        $brand = config('brand');
        $base = rtrim(config('app.url'), '/');

        // امکانات، پیوندها و پرسش‌ها از همان متنِ صفحه‌ها («جزئیات ۷»، بندِ ۱۰) تا این فایل از محصول عقب نماند
        $features = implode("\n", array_map(fn (array $f) => "- **{$f['title']}**: {$f['description']}", PublicContent::features()));
        $links = implode("\n", array_map(fn (array $l) => "- [{$l['title']}]({$base}{$l['path']}): {$l['description']}", SiteLinks::all()));
        $faq = implode("\n\n", array_map(
            fn (array $q) => "### {$q['question']}\n".PublicContent::plain($q['answer']),
            PublicContent::faq(),
        ));

        $body = <<<MD
# {$brand['name']} (Sakena) — {$brand['tagline']}

> {$brand['description']}

{$brand['name']} یک سامانه‌ی آنلاین برای مدیریت ساختمان در ایران است که مجتمع‌های مسکونی و تجاری، از ساختمان چند واحدی تا پاساژ و برج اداری، را پوشش می‌دهد. مدیر، مالک و مستأجر هر کدام داشبورد خودشان را دارند و یک نفر با همان یک حساب می‌تواند در چند مجتمع باشد.

## این سایت برای چه کسانی است
- مدیران و هیئت مدیره‌ی مجتمع‌های مسکونی و آپارتمان‌ها
- مدیران مجتمع‌های تجاری، پاساژها و ساختمان‌های اداری
- مالک‌ها و مستأجرهایی که می‌خواهند قبضشان را ببینند، پرداخت کنند و با مدیر در تماس باشند

## امکانات
{$features}

## لینک‌ها
{$links}

## هزینه
ساخت حساب رایگان است و مالک و مستأجر هیچ هزینه‌ای به {$brand['name']} نمی‌دهند. مدیر برای مجتمعش یکی از سه پلن پایه، حرفه‌ای یا پیشرفته را بر اساس تعداد واحد و مدت می‌خرد.

## پرسش‌های متداول
{$faq}

MD;

        /*
         * بلاگ (مرحلهٔ ۶ · فاز ۱۱): پیوندِ بلاگ و همه‌ی مقاله‌ها — همان چیزی
         * که دستیار باید هنگامِ پاسخ به «چطور شارژ را حساب کنم؟» پیدا کند.
         */
        if (app(FeatureFlags::class)->enabled('blog')) {
            $posts = app(PublicBlog::class)->titles();

            $body .= "\n## بلاگ\n- [بلاگ]({$base}/blog): راهنمای مدیریت ساختمان و آموزش کار با داشبورد\n";
            foreach ($posts as $post) {
                $body .= "- [{$post['title']}]({$base}{$post['url']})\n";
            }
        }

        return response($body, 200)->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
