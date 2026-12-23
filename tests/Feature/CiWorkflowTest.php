<?php

namespace Tests\Feature;

use Illuminate\Contracts\Console\Kernel;
use Tests\TestCase;

/**
 * قراردادهای CI/CD (R42).
 *
 * ─── چرا تستِ PHP برای فایلِ YAML ──────────────────────────────────────────
 * ⚠️ خطای workflow فقط **روی GitHub** دیده می‌شود، آن هم پس از push. یعنی
 * حلقه‌ی بازخورد چند دقیقه‌ای است و هر اشتباه یک کامیتِ اصلاحی می‌خواهد.
 * بدتر: خطای `deploy.yml` تا روزِ استقرار پنهان می‌ماند — دقیقاً بدترین
 * لحظه برای فهمیدنش.
 *
 * این تست‌ها همان‌جایی اجرا می‌شوند که بقیه‌ی دروازه‌ها هستند و پیش از
 * کامیت جواب می‌دهند.
 */
class CiWorkflowTest extends TestCase
{
    /**
     * متنِ workflow، **بدونِ کامنت**.
     *
     * ⚠️ پاک‌سازیِ کامنت اجباری است، نه احتیاط. خودِ همین فایل‌ها در
     * توضیحشان می‌نویسند «`php artisan backup:run` وجود ندارد» و «سقفِ
     * هشدار `--max-warnings=0` است» — و بدونِ حذفِ کامنت، تست روی کدِ
     * کاملاً درست قرمز می‌شود. این تله از R37 تا R41 شش بار تکرار شده.
     */
    private function source(string $name): string
    {
        $path = base_path(".github/workflows/{$name}.yml");

        $this->assertFileExists($path);

        // پایانِ خط یکدست می‌شود: با CRLF، لنگرِ $ در حالتِ /m پیش از

        // نمی‌ایستد و هیچ الگوی خط‌محوری نمی‌خورد
        $raw = str_replace(chr(13).chr(10), chr(10), (string) file_get_contents($path));

        return (string) preg_replace('/^\s*#.*$/m', '', $raw);
    }

    /**
     * بلوکِ یک jobِ مشخص.
     *
     * ⚠️ اینجا عمداً YAML تجزیه **نمی‌شود**: کتابخانه‌ی YAML جزو
     * وابستگی‌های پروژه نیست و پروژه قیدِ «پکیجِ بی‌دلیل نصب نکن» دارد.
     * چیزهایی که این تست‌ها می‌سنجند (نامِ job، `needs`، محرک‌ها) ساختارِ
     * تخت و قابلِ‌اتکایی دارند.
     */
    private function jobBlock(string $workflow, string $job): string
    {
        $source = $this->source($workflow);

        $this->assertSame(
            1,
            preg_match('/^  '.preg_quote($job, '/').':$(.*?)(?=^  \w|\z)/ms', $source, $match),
            "jobِ «{$job}» در «{$workflow}.yml» پیدا نشد.",
        );

        return $match[1];
    }

    /**
     * هر دو فایل باید YAMLِ معتبر باشند.
     *
     * GitHub برای YAMLِ خراب workflow را **بی‌صدا نادیده می‌گیرد** — نه
     * خطایی، نه اجرایی. یعنی فکر می‌کنی دروازه داری و نداری.
     */
    public function test_both_workflows_declare_jobs(): void
    {
        foreach (['ci', 'deploy'] as $name) {
            $this->assertMatchesRegularExpression(
                '/^jobs:$/m',
                $this->source($name),
                "«{$name}.yml» بخشِ jobs ندارد.",
            );
        }
    }

    /**
     * ⚠️ استقرار هرگز نباید با push اجرا شود.
     *
     * ─── چرا این مهم‌ترین تستِ این فایل است ────────────────────────────────
     * وصل‌کردنِ استقرار به `push` یعنی هر merge به `main` — حتی اصلاحِ یک
     * غلطِ تایپی در README — روی دیتابیسِ محصول `migrate` می‌زند. آن تصمیم
     * مالِ کارفرماست، نه مالِ یک قاعده‌ی خودکار؛ و اگر کسی روزی این خط را
     * اضافه کند، باید همین‌جا متوقف شود.
     */
    public function test_deployment_is_manual_only(): void
    {
        $source = $this->source('deploy');

        // بخشِ محرک‌ها: از `on:` تا اولین کلیدِ سطحِ ریشه‌ی بعدی
        $this->assertSame(
            1,
            preg_match('/^on:$(.*?)(?=^\w)/ms', $source, $match),
            'بخشِ محرک‌ها در deploy.yml پیدا نشد.',
        );

        $triggers = $match[1];

        $this->assertMatchesRegularExpression('/^  workflow_dispatch:$/m', $triggers);

        foreach (['push', 'pull_request', 'schedule', 'release'] as $automatic) {
            $this->assertDoesNotMatchRegularExpression(
                '/^  '.$automatic.':/m',
                $triggers,
                "استقرار با «{$automatic}» خودکار می‌شود؛ باید فقط دستی باشد.",
            );
        }
    }

    /**
     * ⚠️ تستِ بک‌اند باید **پس از** بیلدِ فرانت بیاید.
     *
     * ─── اندازه‌گیری، نه حدس ───────────────────────────────────────────────
     * با پاک‌کردنِ `public/build` و اجرای `php artisan test`، خطای
     * `Illuminate\Foundation\Vite::asset("resources/images/hero-building.webp")`
     * گرفته شد: صفحه‌ی فرود از R38 تصویرِ LCP را preload می‌کند و
     * `Vite::asset()` بدونِ manifest می‌ترکد.
     *
     * اگر کسی `needs` را بردارد تا CI موازی و سریع‌تر شود، کلِ تست‌های
     * Feature می‌افتند — و علتش هیچ ربطی به تغییرِ او ندارد.
     */
    public function test_backend_waits_for_the_frontend_build(): void
    {
        $this->assertMatchesRegularExpression(
            '/^    needs: build$/m',
            $this->jobBlock('ci', 'backend'),
            'jobِ بک‌اند منتظرِ بیلدِ فرانت نمی‌ماند.',
        );
        $this->assertStringContainsString('npm run build', $this->jobBlock('ci', 'build'));
    }

    /**
     * هر کاری که `public/build` را بازیابی می‌کند باید منتظرِ سازنده‌اش بماند؛ وگرنه بودجه‌ی باندل بی‌صدا رد می‌شود
     * (`describe.skipIf`) یا سرتاسری روی صفحه‌ی بی‌دارایی می‌دود.
     */
    public function test_every_consumer_of_the_build_waits_for_it(): void
    {
        foreach (['frontend', 'backend', 'e2e'] as $job) {
            $block = $this->jobBlock('ci', $job);
            $this->assertStringContainsString('download-artifact', $block, "کارِ «{$job}» بیلد را برنمی‌دارد.");
            $this->assertMatchesRegularExpression('/^    needs: build$/m', $block, "کارِ «{$job}» منتظرِ بیلد نمی‌ماند.");
        }
    }

    /**
     * 🔴 سرتاسری میانِ موتورها پخش شده (۲۰۲۶-۱۲-۲۳) و هر کار فقط پروژه‌های نام‌برده را می‌دواند. پروژه‌ای که به
     * `playwright.config.ts` اضافه شود و در ماتریس نیاید، هرگز اجرا نمی‌شد و CI سبز می‌ماند.
     */
    public function test_every_playwright_project_runs_in_the_matrix_exactly_once(): void
    {
        preg_match_all("/^\s*(?:\{ )?name: '([^']+)'/mu", (string) file_get_contents(base_path('playwright.config.ts')), $declared);
        preg_match_all('/^\s*projects: (.+)\n\s*shard: (\d+)\/(\d+)$/mu', $this->jobBlock('ci', 'e2e'), $entries, PREG_SET_ORDER);

        $shards = [];
        foreach ($entries as [, $projects, $index, $total]) {
            preg_match_all('/--project="?([^"\n]+?)"?(?=\s+--project|\s*$)/u', $projects, $names);
            foreach ($names[1] as $name) {
                $shards[$name][(int) $total][] = (int) $index;
            }
        }

        $this->assertGreaterThanOrEqual(7, count($declared[1]));
        $this->assertEqualsCanonicalizing($declared[1], array_keys($shards), 'پروژه‌های Playwright و ماتریسِ سرتاسری یکی نیستند.');

        // بخشی که جا بماند یعنی نیمی از آزمون‌های آن موتور هرگز اجرا نمی‌شود
        foreach ($shards as $name => $byTotal) {
            $this->assertCount(1, $byTotal, "«{$name}» با دو تقسیمِ ناهمخوان اجرا می‌شود.");
            $total = array_key_first($byTotal);
            $this->assertEqualsCanonicalizing(range(1, $total), $byTotal[$total], "همه‌ی بخش‌های «{$name}» اجرا نمی‌شوند.");
        }
        $this->assertStringContainsString('--shard=${{ matrix.shard }}', $this->jobBlock('ci', 'e2e'));
    }

    /**
     * 🔴 رد کردنِ سرتاسری فقط برای تغییرِ سند، و نسبت به آخرین اجرای **سبز** — نه کامیتِ قبلی، که می‌توانست قرمز باشد.
     * هر حالتِ نامعلوم باید اجرای کامل بدهد (`!= 'false'`، نه `== 'true'`).
     */
    public function test_end_to_end_is_skipped_only_for_documents_since_the_last_green_run(): void
    {
        $scope = $this->jobBlock('ci', 'build');

        $this->assertStringContainsString('status=success', $scope);
        $this->assertStringNotContainsString('github.event.before', $scope);
        $this->assertStringContainsString("grep -qvE '^(docs/.*|README\.md)$'", $scope);
        $this->assertStringContainsString("if: \${{ needs.build.outputs.e2e != 'false' }}", $this->jobBlock('ci', 'e2e'));
        // آزمون‌های PHP خودِ سندها را می‌سنجند؛ هرگز رد نمی‌شوند
        $this->assertStringNotContainsString('outputs.e2e', $this->jobBlock('ci', 'backend'));
    }

    /**
     * بک‌اند باید خروجیِ بیلد را **بردارد**، نه دوباره بسازد.
     *
     * دو بیلدِ جدا می‌توانند نتیجه‌ی متفاوت بدهند؛ آن‌وقت تست چیزی را
     * می‌سنجد که مستقر نمی‌شود.
     */
    public function test_backend_reuses_the_built_assets(): void
    {
        $this->assertStringContainsString('download-artifact', $this->source('ci'));
        $this->assertStringContainsString('upload-artifact', $this->source('ci'));
    }

    /**
     * ⚠️ هر دستورِ artisan در workflowها باید واقعاً وجود داشته باشد.
     *
     * ─── باگی که همین تست گرفت ─────────────────────────────────────────────
     * نسخه‌ی اولِ `deploy.yml` بکاپ را با `php artisan backup:run` می‌گرفت و
     * بازگشت را با `backup:restore` — **هیچ‌کدام وجود ندارند**. بکاپِ برنامه
     * از پنلِ ادمین و با `BuildBackupJob` ساخته می‌شود و رابطِ خطِ فرمان
     * ندارد. اگر این تست نبود، اولین استقرار دقیقاً در مرحله‌ی بکاپ
     * می‌افتاد — یعنی بدترین لحظه‌ی ممکن برای فهمیدنش.
     */
    public function test_every_artisan_command_in_the_workflows_exists(): void
    {
        $available = array_keys(app(Kernel::class)->all());

        foreach (['ci', 'deploy'] as $name) {
            preg_match_all('/artisan ([a-z][a-z0-9:_-]*)/', $this->source($name), $matches);

            foreach (array_unique($matches[1]) as $command) {
                $this->assertContains(
                    $command,
                    $available,
                    "دستورِ «php artisan {$command}» در «{$name}.yml» هست ولی وجود ندارد.",
                );
            }
        }
    }

    /**
     * ⚠️ `rsync` نباید `--delete` داشته باشد.
     *
     * با آن، هر چیزی که روی سرور هست و در بسته نیست پاک می‌شود — از جمله
     * `storage/app` که رسیدهای اشتراک و پیوست‌های پیام‌رسانِ کاربران در آن
     * است. آن فایل‌ها هیچ‌جای دیگری نیستند.
     */
    public function test_the_deploy_never_deletes_server_side_files(): void
    {
        $code = $this->source('deploy');

        $this->assertStringNotContainsString('--delete', $code);

        // و صریحاً از انتقالِ این دو جلوگیری می‌شود
        $this->assertStringContainsString("--exclude='.env'", $code);
        $this->assertStringContainsString("--exclude='storage/'", $code);
    }

    /**
     * ⚠️ کلیدِ میزبان باید بررسی شود.
     *
     * `StrictHostKeyChecking=no` هر میزبانی را می‌پذیرد — یعنی اگر کسی
     * بینِ runner و سرور بنشیند، کلیدِ خصوصیِ استقرار و کلِ کد به او
     * می‌رسد و هیچ هشداری هم داده نمی‌شود.
     */
    public function test_the_deploy_verifies_the_host_key(): void
    {
        $code = $this->source('deploy');

        $this->assertStringContainsString('ssh-keyscan', $code);
        $this->assertStringNotContainsString('StrictHostKeyChecking=no', $code);
    }

    /**
     * کلیدِ خصوصی باید در پایان پاک شود، حتی اگر استقرار بشکند.
     */
    public function test_the_private_key_is_always_removed(): void
    {
        $this->assertMatchesRegularExpression(
            '/if:\s*always\(\)\s*\n\s*run:\s*rm -f ~\/\.ssh\/id_deploy/',
            $this->source('deploy'),
            'کلیدِ خصوصی پس از استقرار پاک نمی‌شود.',
        );
    }

    /**
     * ⚠️ سقفِ هشدارِ لینت باید **یک جا** تعریف شود.
     *
     * اگر CI عددِ خودش را بنویسد، با `package.json` از هم جدا می‌افتند و
     * یکی سخت‌گیرتر از دیگری می‌شود — آن‌وقت یا توسعه‌دهنده محلی سبز
     * می‌بیند و CI قرمز، یا برعکس که بدتر است.
     */
    public function test_the_lint_ceiling_lives_only_in_package_json(): void
    {
        $ci = $this->source('ci');

        $this->assertStringContainsString('npm run lint', $ci);
        $this->assertStringNotContainsString('--max-warnings', $ci);

        $package = json_decode((string) file_get_contents(base_path('package.json')), true);

        $this->assertStringContainsString('--max-warnings', $package['scripts']['lint']);

        /*
         * ⚠️ و سقف باید **صفر** باشد (R49).
         *
         * سقفِ پیشین ۱۵ بود، دقیقاً به‌اندازه‌ی هشدارهای موجود — یعنی
         * دروازه‌ای که هیچ‌چیز را جلو نمی‌گرفت و فقط وضعِ موجود را
         * تثبیت می‌کرد. حالا که آن ۱۵ تا رفع شده‌اند، هر هشدارِ تازه
         * باید همان‌جا بایستد، وگرنه بدهی دوباره جمع می‌شود و نفرِ بعدی
         * سقف را کمی بالاتر می‌برد.
         */
        $this->assertStringContainsString(
            '--max-warnings=0',
            $package['scripts']['lint'],
            'سقفِ هشدارِ لینت باید صفر بماند؛ بالا بردنش یعنی بازکردنِ درِ بدهیِ تازه.',
        );
    }

    /**
     * بررسیِ امنیتی باید موازیِ بقیه باشد، نه وابسته به آن‌ها.
     *
     * اگر پشتِ لینت یا تست بود، یک خطای قالب‌بندی جلوی دیدنِ آسیب‌پذیری را
     * می‌گرفت.
     */
    /**
     * ⚠️ فایلِ مسیرها نباید به بیلدِ فرانت وابسته باشد.
     *
     * ─── این را CIِ واقعی پیدا کرد، نه حدس ──────────────────────────────
     * در R42 نوشته شد که `ci.yml` هرگز روی GitHub اجرا نشده. اولین اجرای
     * واقعی‌اش قرمز شد، در جایی که هیچ‌کدام از تست‌ها نگاه نمی‌کردند:
     *
     *     نصب وابستگی‌ها › composer install
     *     > @php artisan package:discover --ansi
     *     Illuminate\Foundation\ViteManifestNotFoundException
     *     Vite manifest not found at: .../public/build/manifest.json
     *     at routes/web.php:43
     *
     * ─── چرا این فقط مشکلِ CI نبود ───────────────────────────────────────
     * فایلِ مسیرها هنگامِ **بوت** اجرا می‌شود، یعنی در هر دستورِ artisan —
     * و `composer install` خودش `package:discover` را صدا می‌زند. پس روی
     * هر سرورِ تازه ترتیب اجباراً این است:
     *
     *     composer install  →  npm ci  →  npm run build
     *
     * و اولین قدم می‌شکست، چون به خروجیِ قدمِ سوم نیاز داشت. یعنی نه
     * `key:generate` اجرا می‌شد، نه `migrate`، نه `config:cache`. استقرارِ
     * تازه **از پایه** ممکن نبود و هیچ تستی این را نمی‌دید، چون در محیطِ
     * توسعه `public/build` همیشه از قبل وجود دارد.
     *
     * ─── چرا ساختاری و نه رفتاری ────────────────────────────────────────
     * سنجشِ واقعی یعنی جابه‌جا کردنِ `public/build` وسطِ اجرای تست — که
     * هم روی تست‌های موازی اثر می‌گذارد و هم اگر تست وسطش بشکند، پروژه را
     * خراب رها می‌کند. خودِ ناوردایی ساختاری است: در فایلِ مسیرها نباید
     * `Vite::` باشد.
     */
    public function test_no_route_file_needs_the_frontend_build(): void
    {
        $files = glob(base_path('routes/*.php'));

        $this->assertNotEmpty($files, 'هیچ فایلِ مسیری پیدا نشد.');

        foreach ($files as $file) {
            /*
             * ⚠️ کامنت‌ها با **دو الگوی جدا** پاک می‌شوند.
             *
             * یکی‌کردنشان با پرچمِ `s` باعث می‌شود `//.*` تا آخرِ فایل را
             * ببلعد. و همین فایلِ مسیرها در توضیحش دقیقاً از
             * `Vite::asset()` نام می‌برد، پس بدونِ پاک‌سازی تست روی کدِ
             * درست قرمز می‌شود — همان تله‌ای که از R37 بارها تکرار شده.
             */
            $code = (string) file_get_contents($file);
            $code = (string) preg_replace('#/\*.*?\*/#s', '', $code);
            $code = (string) preg_replace('#^\s*//.*$#m', '', $code);

            $this->assertStringNotContainsString(
                'Vite::',
                $code,
                basename($file).' هنگامِ بوت به manifestِ Vite نیاز پیدا می‌کند؛ '
                .'این یعنی `composer install` روی سرورِ تازه — پیش از بیلد — می‌شکند. '
                .'مسیرِ منبع را به view بدهید و تبدیلش را هنگامِ رندر انجام دهید.',
            );
        }
    }

    public function test_the_security_scan_does_not_hide_behind_other_jobs(): void
    {
        $this->assertDoesNotMatchRegularExpression(
            '/^    needs:/m',
            $this->jobBlock('ci', 'security'),
            'بررسیِ امنیتی پشتِ jobِ دیگری منتظر می‌ماند.',
        );
    }
}
