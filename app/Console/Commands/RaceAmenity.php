<?php

namespace App\Console\Commands;

use App\Enums\AmenityKind;
use App\Enums\ComplexType;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\Amenity;
use App\Models\Complex;
use App\Models\User;
use App\Services\Operations\AmenityDesk;
use App\Services\Operations\ServiceSchedule;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * رزروِ هم‌زمانِ یک نوبتِ مشاع (۱۶/۱۳؛ فایلِ اجرایی ۷۰: «درخواستِ هم‌زمان برای یک رزرو»). همان الگوی `race:join-request`: هر
 * رزرو در پردازه‌ی مستقل با اتصالِ خودش، همه از یک لحظه‌ی مشترک.
 *
 *     php artisan race:amenity setup --people=6 --capacity=2        → {"complex":…,"amenity":…,"users":[…]}
 *     php artisan race:amenity book --amenity= --user= --at=<ms>
 *     php artisan race:amenity verify --amenity=                    → JSON
 *     php artisan race:amenity cleanup --complex=
 *
 * ⚠️ داده می‌سازد و پاک می‌کند؛ روی Production اجرا نمی‌شود.
 */
class RaceAmenity extends Command
{
    protected $signature = 'race:amenity
                            {operation : setup | book | verify | cleanup}
                            {--people=6 : شمارِ رزروکننده‌ها}
                            {--capacity=2 : ظرفیتِ هر نوبت}
                            {--complex= : مجتمعِ آزمون}
                            {--amenity= : مشاع}
                            {--user= : رزروکننده}
                            {--at= : لحظه‌ی شروعِ مشترک (میلی‌ثانیه‌ی یونیکس)}';

    protected $description = 'رزروِ هم‌زمانِ یک نوبت: دقیقاً به اندازه‌ی ظرفیت ثبت می‌شود';

    public function handle(AmenityDesk $desk): int
    {
        if (app()->isProduction()) {
            $this->error('این دستور فقط برای آزمون است.');

            return self::FAILURE;
        }

        return match ($this->argument('operation')) {
            'setup' => $this->doSetup(),
            'book' => $this->doBook($desk),
            'verify' => $this->doVerify(),
            'cleanup' => $this->doCleanup(),
            default => $this->fail('عملیاتِ ناشناخته. یکی از: setup، book، verify، cleanup'),
        };
    }

    private function doSetup(): int
    {
        $tag = Str::lower(Str::random(8));
        $complex = Complex::create(['name' => "مجتمع همزمانی {$tag}", 'slug' => "race-amenity-{$tag}", 'type' => ComplexType::Residential, 'payment_gateway' => 'none']);

        $amenity = new Amenity;
        $amenity->forceFill([
            'complex_id' => $complex->id, 'name' => 'استخر', 'kind' => AmenityKind::cases()[0], 'capacity' => (int) $this->option('capacity'),
            'schedule' => array_fill_keys(range(0, 6), ['from' => '08:00', 'to' => '12:00']), 'slot_minutes' => 60, 'is_active' => true,
            'slots_per_day' => 1, 'advance_days' => 14,
        ])->save();

        $users = [];
        for ($i = 0; $i < (int) $this->option('people'); $i++) {
            $users[] = User::create([
                'first_name' => 'آزمون', 'last_name' => 'رزرو', 'name' => 'آزمون رزرو',
                'phone' => '0913'.random_int(1000000, 9999999), 'password' => Str::random(32),
                'role' => UserRole::Owner, 'complex_id' => $complex->id, 'is_active' => true,
            ])->id;
        }

        $this->line((string) json_encode(['complex' => $complex->id, 'amenity' => $amenity->id, 'users' => $users]));

        return self::SUCCESS;
    }

    private function doBook(AmenityDesk $desk): int
    {
        $amenity = Amenity::withoutGlobalScopes()->findOrFail((int) $this->option('amenity'));
        $complex = Complex::withoutGlobalScopes()->findOrFail($amenity->complex_id);
        $user = User::withoutGlobalScopes()->findOrFail((int) $this->option('user'));

        $at = (int) $this->option('at');
        while ($at > 0 && (int) floor(microtime(true) * 1000) < $at) {
            usleep(500);
        }

        try {
            $desk->book($complex, $amenity, $user, ServiceSchedule::today()->addDays(2)->toDateString(), '09:00');
            $this->line('RESULT:booked');
        } catch (DomainException $e) {
            $this->line('RESULT:refused '.$e->getMessage());
        } catch (Throwable $e) {
            $this->line('ERROR:'.str_replace("\n", ' ', $e->getMessage()));
        }

        return self::SUCCESS;
    }

    private function doVerify(): int
    {
        $rows = DB::table('amenity_bookings')->where('amenity_id', (int) $this->option('amenity'));
        $this->line((string) json_encode([
            'rows' => (clone $rows)->count(),
            'people' => (clone $rows)->distinct()->count('user_id'),
            'seats' => (clone $rows)->distinct()->count('seat_key'),
        ]));

        return self::SUCCESS;
    }

    /** فقط داده‌ی همین آزمون، به ترتیبِ کلیدهای خارجی */
    private function doCleanup(): int
    {
        DB::transaction(function (): void {
            $complexId = Complex::whereKey((int) $this->option('complex'))->where('slug', 'like', 'race-amenity-%')->value('id');
            if ($complexId === null) {
                return;
            }
            foreach (['amenity_bookings', 'amenities', 'audit_logs', 'complex_memberships', 'users'] as $table) {
                DB::table($table)->where('complex_id', $complexId)->delete();
            }
            Complex::whereKey($complexId)->delete();
        }, attempts: 3);

        return self::SUCCESS;
    }
}
