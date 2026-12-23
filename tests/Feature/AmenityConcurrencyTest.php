<?php

namespace Tests\Feature;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * رزروِ هم‌زمانِ یک نوبتِ مشاع (۱۶/۱۳؛ فایلِ اجرایی ۷۰: «درخواستِ هم‌زمان برای یک رزرو»).
 *
 * `AmenityBookingTest` ظرفیت را با درخواست‌های پشتِ سرِ هم می‌سنجد؛ این‌جا هر رزرو پردازه‌ی مستقل با اتصالِ خودش است
 * (`race:amenity`) و همه از یک لحظه‌ی مشترک شروع می‌کنند — همان الگوی `JoinRequestConcurrencyTest`.
 */
class AmenityConcurrencyTest extends TestCase
{
    private const WORKERS = 6;

    private const CAPACITY = 2;

    private ?string $file = null;

    /** @var array<string, string> */
    private array $env = [];

    /** @var array{complex: int, amenity: int, users: list<int>}|null */
    private ?array $world = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->env = ['CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync'];
        if (config('database.default') === 'sqlite') {
            $this->file = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sakena-race-amenity-'.bin2hex(random_bytes(6)).'.sqlite';
            touch($this->file);
            $this->env += ['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $this->file];
        }

        $migrate = $this->runArtisan(['migrate', '--force']);
        $this->assertTrue($migrate->successful(), 'مهاجرتِ پایگاه‌داده‌ی آزمون نشد: '.$migrate->errorOutput());
    }

    protected function tearDown(): void
    {
        if ($this->world !== null) {
            $cleanup = $this->runArtisan(['race:amenity', 'cleanup', '--complex='.$this->world['complex']]);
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

    public function test_concurrent_bookings_of_one_slot_never_exceed_its_capacity(): void
    {
        $setup = $this->runArtisan(['race:amenity', 'setup', '--people='.self::WORKERS, '--capacity='.self::CAPACITY]);
        $this->assertTrue($setup->successful(), $setup->errorOutput());
        $this->world = json_decode(trim($setup->output()), true);
        ['amenity' => $amenity, 'users' => $users] = $this->world;

        $at = (int) floor(microtime(true) * 1000) + 4000;
        $pool = Process::pool(function ($pool) use ($amenity, $users, $at) {
            foreach ($users as $user) {
                $pool->path(base_path())->env($this->env)->timeout(180)->command([
                    PHP_BINARY, 'artisan', 'race:amenity', 'book', '--amenity='.$amenity, '--user='.$user, '--at='.$at,
                ]);
            }
        })->start();
        $outputs = collect($pool->wait()->collect())->map(fn ($r) => trim($r->output().' '.$r->errorOutput()))->values()->all();

        $state = json_decode(trim($this->runArtisan(['race:amenity', 'verify', '--amenity='.$amenity])->output()), true);
        $context = "\nخروجیِ پردازه‌ها:\n  ".implode("\n  ", $outputs)."\nوضعیت: ".json_encode($state);
        $booked = count(array_filter($outputs, fn (string $o) => str_contains($o, 'RESULT:booked')));

        $this->assertSame($state['rows'], $booked, 'پاسخِ «رزرو شد» با ردیف‌های ثبت‌شده برابر نیست.'.$context);
        $this->assertSame([$booked, $booked], [$state['people'], $state['seats']], $context);
        // روی SQLite ِ فایلی قفلِ کلِ پایگاه‌داده گاهی رزروی را پس می‌زند؛ بیش از ظرفیت هرگز، و روی MySQL دقیقاً ظرفیت
        $this->assertLessThanOrEqual(self::CAPACITY, $booked, $context);
        $this->assertGreaterThanOrEqual(1, $booked, $context);
        if (config('database.default') !== 'sqlite') {
            $this->assertSame(self::CAPACITY, $booked, $context);
        }
        foreach ($outputs as $output) {
            $this->assertTrue(
                str_contains($output, 'RESULT:') || str_contains($output, 'database is locked'),
                'خروجیِ ناشناخته: '.$output.$context,
            );
        }
    }
}
