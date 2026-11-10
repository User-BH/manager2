<?php

namespace Tests\Feature;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * همزمانیِ واقعیِ محدودیتِ ۷۲ ساعته (۱۵/۷؛ سندِ داشبوردِ اولیه ۱۰.۳ و ۲۰.۳ «درخواستِ هم‌زمان»).
 *
 * چند ارسالِ هم‌زمان به یک شماره از یک حساب باید دقیقاً یک درخواست بسازند و بقیه «محدودیت» بگیرند. هر ارسال در پردازه‌ی
 * مستقل با اتصالِ دیتابیسِ خودش (`race:join-request`)، همه از یک لحظه‌ی مشترک؛ همان الگوی `CheckoutConcurrencyTest`.
 * بی قفلِ ردیفِ حساب در `JoinRequests` این آزمون قرمز می‌شود (جهشِ P3 ِ ۱۵/۷).
 */
class JoinRequestConcurrencyTest extends TestCase
{
    private const WORKERS = 4;

    private ?string $file = null;

    /** @var array<string, string> */
    private array $env = [];

    /** @var array{user: int, complex: int, phone: string}|null */
    private ?array $world = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->env = ['CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync'];
        if (config('database.default') === 'sqlite') {
            $this->file = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sakena-race-join-'.bin2hex(random_bytes(6)).'.sqlite';
            touch($this->file);
            $this->env += ['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $this->file];
        }

        $migrate = $this->runArtisan(['migrate', '--force']);
        $this->assertTrue($migrate->successful(), 'مهاجرتِ پایگاه‌داده‌ی آزمون نشد: '.$migrate->errorOutput());
    }

    protected function tearDown(): void
    {
        if ($this->world !== null) {
            $this->runArtisan(['race:join-request', 'cleanup', '--user='.$this->world['user'], '--complex='.$this->world['complex']]);
        }
        if ($this->file !== null && is_file($this->file)) {
            @unlink($this->file);
        }

        parent::tearDown();
    }

    /** @param  list<string>  $arguments */
    private function runArtisan(array $arguments): ProcessResult
    {
        return Process::path(base_path())->env($this->env)->timeout(180)->run([PHP_BINARY, 'artisan', ...$arguments]);
    }

    public function test_concurrent_sends_to_one_number_make_exactly_one_request(): void
    {
        $setup = $this->runArtisan(['race:join-request', 'setup']);
        $this->assertTrue($setup->successful(), $setup->errorOutput());
        $this->world = json_decode(trim($setup->output()), true);
        ['user' => $user, 'complex' => $complex, 'phone' => $phone] = $this->world;

        $at = (int) floor(microtime(true) * 1000) + 4000;
        $pool = Process::pool(function ($pool) use ($user, $complex, $phone, $at) {
            foreach (range(1, self::WORKERS) as $ignored) {
                $pool->path(base_path())->env($this->env)->timeout(180)->command([
                    PHP_BINARY, 'artisan', 'race:join-request', 'send',
                    '--user='.$user, '--complex='.$complex, '--phone='.$phone, '--at='.$at,
                ]);
            }
        })->start();
        $outputs = collect($pool->wait()->collect())->map(fn ($r) => trim($r->output().' '.$r->errorOutput()))->values()->all();

        $verify = $this->runArtisan(['race:join-request', 'verify', '--user='.$user, '--phone='.$phone]);
        $state = json_decode(trim($verify->output()), true);
        $context = "\nخروجیِ پردازه‌ها:\n  ".implode("\n  ", $outputs)."\nوضعیت: ".json_encode($state);

        $this->assertSame(1, $state['rows'], 'بیش از یک درخواست (یا هیچ) برای یک شماره ثبت شد.'.$context);
        $this->assertSame(1, $state['pending'], $context);
        $this->assertSame(1, count(array_filter($outputs, fn (string $o) => str_contains($o, 'RESULT:sent'))), $context);
        /*
         * بقیه «محدودیت» می‌گیرند — یا روی SQLite ِ فایلی گاهی «database is locked»، که قفلِ کلِ پایگاه‌داده است و چیزی
         * نمی‌نویسد. همان قاعده‌ی `CheckoutConcurrencyTest`: ناوردایی (هرگز دو درخواست) سنجیده می‌شود، نه خروجیِ هر پردازه.
         */
        foreach ($outputs as $output) {
            $this->assertTrue(
                str_contains($output, 'RESULT:sent') || str_contains($output, 'RESULT:cooldown') || str_contains($output, 'database is locked'),
                'خروجیِ ناشناخته: '.$output.$context,
            );
        }
    }
}
