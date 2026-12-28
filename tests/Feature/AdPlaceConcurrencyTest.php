<?php

namespace Tests\Feature;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * انتخابِ هم‌زمانِ یک جای تبلیغ («جزئیات ۴»، بندِ ۱۰)، با پردازه‌های واقعاً هم‌زمان (`race:ad-place`)؛ همان الگوی
 * `AmenityConcurrencyTest`.
 */
class AdPlaceConcurrencyTest extends TestCase
{
    private const WORKERS = 6;

    private ?string $file = null;

    /** @var array<string, string> */
    private array $env = [];

    /** @var array{complex: int, space: int, users: list<int>}|null */
    private ?array $world = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->env = ['CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync'];
        if (config('database.default') === 'sqlite') {
            $this->file = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sakena-race-ad-'.bin2hex(random_bytes(6)).'.sqlite';
            touch($this->file);
            $this->env += ['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $this->file];
        }

        $migrate = $this->runArtisan(['migrate', '--force']);
        $this->assertTrue($migrate->successful(), 'مهاجرت پایگاه‌داده‌ی آزمون نشد: '.$migrate->errorOutput());
    }

    protected function tearDown(): void
    {
        if ($this->world !== null) {
            $cleanup = $this->runArtisan(['race:ad-place', 'cleanup', '--complex='.$this->world['complex']]);
            $this->assertTrue($cleanup->successful(), 'داده‌ی آزمون پاک نشد: '.$cleanup->output());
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

    public function test_one_place_goes_to_exactly_one_unit(): void
    {
        $setup = $this->runArtisan(['race:ad-place', 'setup', '--people='.self::WORKERS]);
        $this->assertTrue($setup->successful(), $setup->output().$setup->errorOutput());
        $this->world = json_decode(trim($setup->output()), true);
        ['space' => $space, 'users' => $users] = $this->world;

        $at = (int) floor(microtime(true) * 1000) + 4000;
        $pool = Process::pool(function ($pool) use ($space, $users, $at) {
            foreach ($users as $user) {
                $pool->path(base_path())->env($this->env)->timeout(180)->command([
                    PHP_BINARY, 'artisan', 'race:ad-place', 'hold', '--space='.$space, '--user='.$user, '--at='.$at,
                ]);
            }
        })->start();
        $outputs = collect($pool->wait()->collect())->map(fn ($r) => trim($r->output().' '.$r->errorOutput()))->values()->all();

        $state = json_decode(trim($this->runArtisan(['race:ad-place', 'verify', '--space='.$space])->output()), true);
        $context = "\nخروجی پردازه‌ها:\n  ".implode("\n  ", $outputs)."\nوضعیت: ".json_encode($state);
        $held = count(array_filter($outputs, fn (string $o) => str_contains($o, 'RESULT:held')));

        $this->assertSame(['rows' => 1, 'slots' => 1], $state, $context);
        $this->assertSame(1, $held, $context);
        foreach ($outputs as $output) {
            // قفلِ کلِ پایگاه‌داده فقط روی SQLite ِ فایلی است؛ روی MySQL هر پاسخ یا «گرفتم» است یا «دیگری گرفت»
            $this->assertTrue(str_contains($output, 'RESULT:') || (config('database.default') === 'sqlite' && str_contains($output, 'database is locked')), 'خروجی ناشناخته: '.$output.$context);
        }
    }
}
