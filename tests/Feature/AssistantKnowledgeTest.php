<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\User;
use App\Services\Assistant\Dashboard\Catalog;
use App\Services\Assistant\Dashboard\Section;
use App\Support\Dashboard\DashboardMenu;
use Database\Seeders\PreviewSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\LivelyComplex;
use Tests\TestCase;

/**
 * دستیار همه‌ی داشبورد را می‌شناسد («جزئیات ۵»، بندِ ۱۵).
 *
 * ستونِ اولِ این آزمون فهرست‌هاست: آیتم یا صفحه‌ی تازه‌ای که کسی به رابط اضافه کند و به `resources/assistant/catalog.php` نه، همین‌جا
 * می‌افتد. بقیه پرسش‌های واقعی است روی داده‌ی Preview، با همان مسیرِ HTTP ِ پنجره‌ی دستیار.
 */
class AssistantKnowledgeTest extends TestCase
{
    use RefreshDatabase;

    /** داشبوردهایی که Preview دارد: حساب، مجتمع */
    private const DASHBOARDS = [
        'مدیرِ تجاری' => ['demo.multi', 'demo-com-advanced'],
        'مدیرِ مسکونی' => [null, 'demo-res-advanced'],
        'واحدِ تجاری' => ['demo.single', 'demo-com-advanced'],
        'واحدِ مسکونی' => ['demo.multi', 'demo-res-advanced'],
        'سکو' => ['demo.admin', null],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    /* ── فهرست‌ها ──────────────────────────────────────────────────────────────── */

    public function test_every_menu_item_and_every_page_of_the_interface_is_in_the_catalog(): void
    {
        $sections = Catalog::sections();
        $this->assertSame([], array_values(array_diff(DashboardMenu::keys(), array_keys($sections))), 'آیتمِ منو بی توصیف در catalog.php');

        /** @var list<array{path: string}> $index */
        $index = json_decode((string) file_get_contents(resource_path('assistant/ui.json')), true);
        $routes = array_values(array_unique(array_column($index, 'path')));
        $known = [];
        foreach ($sections as $section) {
            $known = [...$known, ...array_keys($section['pages'])];
        }
        $this->assertSame([], array_values(array_diff($routes, $known)), 'صفحه‌ای از رابط در هیچ بخشِ catalog.php نیست');
        $this->assertSame([], array_values(array_diff($known, $routes)), 'صفحه‌ی catalog.php در رابط نیست');

        foreach ($known as $path) {
            $reachable = Section::reachable($path);
            $this->assertStringNotContainsString(':', $reachable);
            $this->assertTrue(in_array($reachable, $routes, true) || in_array($reachable.'/*', $routes, true), "دکمه‌ی «باز کردن» ِ $path به صفحه‌ای نمی‌رسد که هست: $reachable");
        }
        foreach ($sections as $key => $section) {
            $this->assertNotSame('', trim($section['about']), $key);
            foreach (array_keys($section['how'] ?? []) as $path) {
                $this->assertArrayHasKey($path, $section['pages'], "گام‌های $key برای صفحه‌ای که ندارد");
            }
        }
    }

    /** نامِ یک کلیدِ پاسخ که عوض شود، ستونِ دستیار بی‌صدا خالی می‌شود — پس همان پاسخ‌ها این‌جا سنجیده می‌شوند. */
    public function test_every_described_column_is_really_in_the_response_of_its_page(): void
    {
        $this->seed(PreviewSeeder::class);
        $seen = [];
        foreach (self::DASHBOARDS as $name => [$username, $slug]) {
            $kind = match (true) {
                $slug === null => 'platform',
                str_contains($name, 'مدیر') => 'manager',
                default => 'unit',
            };
            $menu = $this->menuOf($username, $slug);
            foreach (Catalog::sections() as $key => $section) {
                if (($menu[$key]['state'] ?? null) !== 'open' && ! ($section['top'] ?? false)) {
                    continue;
                }
                foreach ($section['reads'] ?? [] as $read) {
                    if ((isset($read['for']) && ! in_array($kind, $read['for'], true)) || (isset($read['needs']) && ($menu[$read['needs']]['state'] ?? null) !== 'open')) {
                        continue;
                    }
                    $response = $this->getJson('/api/v1/'.$read['get']);
                    $this->assertSame(200, $response->status(), "$name · $key · {$read['get']}");
                    $data = $response->json();
                    foreach (array_keys($read['facts'] ?? []) as $spec) {
                        $this->assertHasPath($data, $spec, "$name · $key · {$read['get']}");
                    }
                    if (isset($read['list'])) {
                        // ساعتِ کاری تا ثبت نشده تهی است
                        $this->assertHasPath($data, $read['list'], "$name · $key · {$read['get']}");
                        $row = array_values((array) data_get($data, $read['list']))[0] ?? null;
                        foreach ($row === null ? [] : array_keys($read['columns']) as $spec) {
                            // ستونی که فقط مدیر می‌بیند («گزارش‌دهنده») در پاسخِ واحد نیست؛ باید دست‌کم در یک داشبورد باشد
                            $seen["$key · {$read['get']} · $spec"] = ($seen["$key · {$read['get']} · $spec"] ?? false) || $this->hasPath($row, $spec);
                        }
                    }
                }
            }
        }
        $this->assertSame([], array_keys(array_filter($seen, fn (bool $found): bool => ! $found)), 'ستونی که در هیچ پاسخی نیست');
        $this->assertGreaterThan(120, count($seen), 'داده‌ی Preview آن‌قدر نیست که ستون‌ها سنجیده شوند');
    }

    /* ── همه‌ی آیتم‌های همه‌ی داشبوردها ──────────────────────────────────────────── */

    public function test_the_name_of_every_menu_item_is_answered_in_every_dashboard(): void
    {
        $this->seed(PreviewSeeder::class);
        $problems = [];
        foreach (self::DASHBOARDS as $name => [$username, $slug]) {
            foreach ($this->menuOf($username, $slug) as $key => $item) {
                $answer = $this->ask($item['label']);
                $expected = $item['state'] === 'locked' ? ['forbidden'] : ['found', 'not_found'];
                if (! in_array($answer['status'], $expected, true) || ($item['state'] === 'open' && $answer['links'] === [])) {
                    $problems[] = "$name · {$item['label']} ({$key}، {$item['state']}): {$answer['status']} — {$answer['headline']}";
                }

                $explained = $this->ask('بخش «'.$item['label'].'» به چه دردی می‌خورد؟');
                if (! in_array($explained['status'], $item['state'] === 'locked' ? ['forbidden'] : ['found'], true) || ($item['state'] === 'open' && ! str_contains($explained['text'], $item['label']))) {
                    $problems[] = "$name · توضیحِ {$item['label']}: {$explained['status']} — {$explained['headline']}";
                }
            }
        }
        $this->assertSame([], $problems);
    }

    /** هر کارِ نوشته‌شده در کاتالوگ با «چطور» به همان صفحه می‌رسد */
    public function test_every_task_leads_to_its_own_page(): void
    {
        $this->seed(PreviewSeeder::class);
        $problems = [];
        foreach (self::DASHBOARDS as $name => [$username, $slug]) {
            $menu = $this->menuOf($username, $slug);
            $manager = str_contains($name, 'مدیر');
            foreach (Catalog::sections() as $key => $section) {
                if (($menu[$key]['state'] ?? null) !== 'open' && ! ($section['top'] ?? false)) {
                    continue;
                }
                foreach ($section['pages'] as $path => [$title, $phrases]) {
                    $area = Catalog::area($path);
                    if ($area !== 'shared' && $area !== ($slug === null ? 'platform' : ($manager ? 'manager' : '-')) || (! $manager && preg_match('#/(manage|received)(/|$)|^/units/#', $path))) {
                        continue;
                    }
                    $task = explode('، ', $phrases)[0];
                    $answer = $this->ask('چطور '.$task.' انجام بدهم؟');
                    $paths = array_column($answer['links'], 'path');
                    // ریشه‌ی بخش می‌تواند به صفحه‌ی دقیق‌ترِ درونِ خودش برسد
                    $home = Section::reachable($path);
                    if ($answer['status'] !== 'found' || array_filter($paths, fn (string $p): bool => $p === $home || ($title === ($menu[$key]['label'] ?? null) && str_starts_with($p, $home.'/'))) === []) {
                        $problems[] = "$name · $path · «{$task}» → ".implode(',', $paths).' '.$answer['headline'];
                    }
                }
            }
        }
        $this->assertSame([], $problems);
    }

    /* ── پرسش‌های واقعی ─────────────────────────────────────────────────────────── */

    /** @return iterable<string, array{string, list<array{0: string, 1: string, 2?: string, 3?: string}>}> [پرسش، وضعیت، بخشی از متن، مسیرِ دکمه] */
    public static function questions(): iterable
    {
        yield 'مدیر' => ['مدیرِ تجاری', [
            ['اشتراک ما کی تمام می‌شود؟', 'found', 'روز باقی‌مانده', '/account'],
            ['تمدید ۶ ماهه چقدر می‌شود؟', 'found', 'قابل پرداخت', '/account'],
            ['چطور پلنم را ارتقا بدهم؟', 'found', 'خرید پلن جدید', '/account'],
            ['کد پستی مجتمع', 'not_found', '«کد پستی» هنوز ثبت نشده', '/settings/information'],
            ['شماره کارت مجتمع چیست؟', 'found', 'شماره کارت: ثبت نشده'],
            ['چطور همسایه‌ها را دعوت کنم؟', 'found', 'ساخت لینک دعوت', '/invitations'],
            ['فرق لینک دعوت و QR چیست؟', 'found', 'بدون تأیید شما', '/invitations'],
            ['چند مالک داریم؟', 'found', 'مجتمع ۴ مالک دارد', '/residents'],
            ['لیست مستأجرها', 'found', '۳ مستأجر', '/residents'],
            ['مستأجر واحد ۲ کیست؟', 'found', 'مستأجر واحد ۲: مستأجر نمونه‌ی واحد ۲'],
            ['شماره نگهبان چیست؟', 'found', '۰۲۱۰۰۰۰۰۱۰۴', '/guards'],
            ['شماره تعمیرکار آسانسور', 'found', 'آسانسور نمونه', '/phone-book'],
            ['اجاره واحد ۱ چقدر است؟', 'found', 'واحد ۱ — اجاره‌ی ماهانه', '/rent'],
            ['چطور قبض صادر کنم؟', 'found', 'مهلت پرداخت', '/bills/new'],
            ['جریمه دیرکرد یعنی چه؟', 'found', 'تا مهلت قبض پرداخت نکند'],
            ['مهلت قبض شارژ کی است؟', 'found', '— مهلت ۱۴', '/bills'],
            ['چه کسانی پرداخت نکرده‌اند؟', 'found', '۴ واحد پرداخت‌نکرده', '/payments'],
            ['چطور رسید را تأیید کنم؟', 'found', 'تایید', '/payments'],
            ['بیشترین هزینه این ماه چه بود؟', 'found', 'سرویس نمونه‌ی آسانسور', '/expenses'],
            ['چطور خروجی اکسل بگیرم؟', 'found', 'ساخت فایل', '/reports'],
            ['مدیر فرعی چه فرقی با مدیر اصلی دارد؟', 'found', 'هم‌رده‌ی شماست'],
            ['چطور از مدیریت خارج شوم؟', 'found', 'مدیر اصلی دیگری هم باشد', '/managers/assign/primary'],
            ['سرویس بعدی آسانسور کی است؟', 'found', 'نوبت بعدی', '/services'],
            ['چند سرویس دوره‌ای داریم؟', 'found', '۱ سرویس دوره‌ای'],
            ['فضاهای تبلیغاتی خالی', 'found', 'بیلبورد ورودی'],
            ['بیلبورد ورودی چند است؟', 'found', '۱۲۰,۰۰۰,۰۰۰ ریال'],
            ['درآمد تبلیغات امسال', 'found', 'دریافت‌شده', '/ad-spaces/report'],
            ['نگهبان امشب کیست؟', 'found', 'رحیم نمونه', '/guards'],
            ['سهمیه پیامک چقدر مانده؟', 'found', 'باقی‌مانده', '/sms-campaign'],
            ['چطور پیام صوتی بفرستم؟', 'found', 'میکروفون', '/messenger'],
            ['نشتی لوله در چه وضعیتی است؟', 'found', 'در حال بررسی'],
            ['نوع رزرو با لینک یعنی چه؟', 'found', 'سایت دیگری', '/amenities/manage/new'],
            ['چطور به پشتیبانی پیام بدهم؟', 'found', 'تیکت جدید', '/tickets'],
            ['چطور یادآور بسازم؟', 'found', 'ثبت یادآور', '/calendar'],
            ['۱۲۵۰۰۰۰ ضربدر ۴', 'found', '۵,۰۰۰,۰۰۰', '/calculator'],
            ['دکمه پیش‌نمایش سهم‌ها چه کار می‌کند؟', 'found', 'پیش‌نمایش سهم‌ها'],
            ['ستون نوع و نام کسب و کار', 'found', 'ستون «نوع و نام کسب و کار»', '/residents'],
            ['صفحه قراردادها را باز کن', 'found', 'قراردادها', '/contracts'],
            ['اطلاعات بانکی', 'found', 'هنوز آماده نیست'],
            ['خلاصه وضعیت', 'found', 'خلاصه‌ی داشبورد شما', '/dashboard'],
            ['چطور گزارش مشکل نگهبانی را ببینم؟', 'found', 'نگهبان'],
            ['سلام', 'found', 'بخش‌ها:'],
            ['هوای تهران فردا چطور است؟', 'unsupported', 'مربوط نشد'],
        ]];
        yield 'واحد' => ['واحدِ تجاری', [
            ['مهلت پرداخت قبض من کی است؟', 'found', '— مهلت ۱۴'],
            ['چطور قبض را پرداخت کنم؟', 'found', 'پرداخت یا ارسال رسید', '/my-bills'],
            ['متراژ واحد من چقدر است؟', 'found', '۸۰', '/my-unit'],
            ['پارکینگ دارم؟', 'found', 'تعداد پارکینگ: ۱'],
            ['هزینه‌های من', 'not_found', 'هیچ هزینه‌ای در', '/my-expenses'],
            ['جای تبلیغ خالی هست؟', 'found', 'نمایشگر لابی'],
            ['پیامک', 'found', 'هنوز آماده نیست'],
            ['لیست ساکنین', 'forbidden', 'فقط در داشبورد مدیر'],
            ['اشتراک مجتمع کی تمام می‌شود؟', 'forbidden', 'فقط در داشبورد مدیر'],
            ['چطور قبض صادر کنم؟', 'forbidden', 'فقط در داشبورد مدیر'],
            ['دکمه ثبت رسید', 'found', 'ثبت رسید', '/my-bills'],
        ]];
        yield 'سکو' => ['سکو', [
            ['آمار پلتفرم', 'found', 'مجتمع فعال', '/system/stats'],
            ['همه کاربران', 'not_found', 'کاربری'],
            ['فروش این ماه', 'not_found', 'هیچ خریدی در', '/system/purchases'],
            ['چطور قیمت پلن را عوض کنم؟', 'found', 'ذخیره‌ی قیمت‌ها', '/system/plans'],
            ['تخفیف یک‌ساله چقدر است؟', 'found', '۵۰٪', '/system/plans'],
            ['لینک اینستاگرام سایت', 'found', 'instagram.com', '/system/site'],
            ['حساب‌های تسهیم در انتظار', 'not_found', 'تسهیم', '/system/settlement-accounts'],
            ['تیکت‌های بی‌پاسخ', 'not_found', 'تیکت بی‌پاسخ وجود ندارد', '/system/tickets'],
            ['آخرین بکاپ', 'not_found', 'بکاپ', '/system/backup'],
            ['چطور بکاپ بگیرم؟', 'found', 'بکاپ', '/system/backup'],
            ['ساکنین', 'forbidden', 'اول مجتمع را'],
        ]];
    }

    public function test_real_questions_get_the_right_answer_and_the_right_button(): void
    {
        // نگهبانِ نمونه روزهای فرد شیفت دارد؛ با ساعتِ واقعی این آزمون یک روز در میان می‌افتاد
        Carbon::setTestNow(LivelyComplex::TODAY);
        $this->seed(PreviewSeeder::class);
        $problems = [];
        foreach (self::questions() as [$dashboard, $set]) {
            $this->menuOf(...self::DASHBOARDS[$dashboard]);
            foreach ($set as [$question, $status, $contains]) {
                $path = null;
                $row = array_values(array_filter($set, fn (array $r): bool => $r[0] === $question))[0];
                $path = $row[3] ?? null;
                $answer = $this->ask($question);
                if ($answer['status'] !== $status || ! str_contains($answer['text'], $contains) || ($path !== null && ! in_array($path, array_column($answer['links'], 'path'), true))) {
                    $problems[] = "$dashboard · $question → {$answer['status']} · ".mb_substr($answer['text'], 0, 160).' · '.implode(',', array_column($answer['links'], 'path'));
                }
            }
        }
        $this->assertSame([], $problems);
    }

    /* ── مرزها ─────────────────────────────────────────────────────────────────── */

    /** صفحه با باز شدن «دیده شد» می‌زند؛ پرسیدن از دستیار نه */
    public function test_reading_a_page_for_an_answer_writes_nothing(): void
    {
        $this->seed(PreviewSeeder::class);
        $this->menuOf(...self::DASHBOARDS['واحدِ تجاری']);
        $this->ask('سلام');
        $before = $this->fingerprint();
        foreach (['اعلان‌های خوانده نشده', 'آخرین اطلاعیه', 'پیام خوانده نشده دارم؟', 'خسارات و حوادث', 'صورت‌حساب‌های من', 'اطلاعات واحد', 'نگهبانی', 'رزروهای من'] as $question) {
            $this->ask($question);
        }
        $this->assertSame([], array_keys(array_diff_assoc($this->fingerprint(), $before)));
    }

    /** پاسخِ بخشِ حساس مثلِ بقیه‌ی داده‌ی حساس در تاریخچه نمی‌ماند */
    public function test_a_sensitive_section_is_not_kept_in_history(): void
    {
        $this->seed(PreviewSeeder::class);
        $this->menuOf(...self::DASHBOARDS['مدیرِ تجاری']);
        $this->assertStringContainsString('مالک نمونه', $this->ask('لیست ساکنین')['text']);
        $last = $this->getJson('/api/v1/assistant/history')->assertOk()->json('messages');
        $last = end($last);
        $this->assertTrue($last['redacted']);
        $this->assertStringNotContainsString('مالک نمونه', $last['text']);
    }

    /* ── ابزار ─────────────────────────────────────────────────────────────────── */

    /** @return array<string, array{label: string, state: string}> ورود، انتخابِ مجتمع و منوی همان داشبورد */
    private function menuOf(?string $username, ?string $slug): array
    {
        $this->flushSession();
        // نامِ کاربری که نباشد، مدیرِ همان مجتمع
        $user = User::withoutGlobalScopes()
            ->when($username, fn ($q) => $q->where('username', $username), fn ($q) => $q->where('role', UserRole::ComplexAdmin)->where('complex_id', Complex::where('slug', $slug)->value('id')))
            ->firstOrFail();
        $this->actingAs($user);
        if ($slug !== null) {
            $id = Complex::where('slug', $slug)->value('id');
            if ($user->complex_id !== $id) {
                $this->postJson('/api/v1/account/context', ['complex_id' => $id])->assertOk();
                $this->actingAs($user->fresh());
            }
        }
        $items = [];
        foreach ($this->getJson('/api/v1/me')->assertOk()->json('user.menu.sections') as $group) {
            foreach ($group['items'] as $item) {
                $items[$item['key']] = $item;
            }
        }

        return $items;
    }

    /** @return array<string, mixed> */
    private function ask(string $question): array
    {
        return $this->postJson('/api/v1/assistant/ask', ['question' => $question])->assertOk()->json('answer');
    }

    /** @param  array<string, mixed>  $data */
    private function assertHasPath(array $data, string $spec, string $where): void
    {
        $this->assertTrue($this->hasPath($data, $spec), "«{$spec}» در پاسخ نیست: $where");
    }

    /** @param  array<string, mixed>  $data */
    private function hasPath(array $data, string $spec): bool
    {
        $key = explode('|', $spec)[0];
        // «primaryManager.name» وقتی خودِ مدیر تهی است هم درست است
        $parent = str_contains($key, '.') ? data_get($data, substr($key, 0, (int) strrpos($key, '.')), false) : $data;

        return $parent === null || (is_array($parent) && array_key_exists((string) preg_replace('/^.*\./', '', $key), $parent));
    }

    /** @return array<string, string> */
    private function fingerprint(): array
    {
        $tables = array_diff(array_column(Schema::getTables(), 'name'), ['assistant_messages', 'sessions', 'cache', 'cache_locks']);

        return array_map(fn (string $t): string => md5((string) json_encode(DB::table($t)->get(), JSON_PARTIAL_OUTPUT_ON_ERROR)), array_combine($tables, $tables));
    }
}
