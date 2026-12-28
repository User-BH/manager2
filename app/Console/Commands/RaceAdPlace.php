<?php

namespace App\Console\Commands;

use App\Enums\ComplexType;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\AdSpace;
use App\Models\Complex;
use App\Models\Unit;
use App\Models\User;
use App\Services\Operations\AdReservations;
use App\Services\Units\TenureService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * انتخابِ هم‌زمانِ یک جای تبلیغ («جزئیات ۴»، بندِ ۱۰: «اولین واحدی که انتخاب می‌کند جا را می‌گیرد»). همان الگوی `race:amenity`.
 *
 *     php artisan race:ad-place setup --people=6                    → {"complex":…,"space":…,"users":[…]}
 *     php artisan race:ad-place hold --space= --user= --at=<ms>
 *     php artisan race:ad-place verify --space=                     → JSON
 *     php artisan race:ad-place cleanup --complex=
 *
 * ⚠️ داده می‌سازد و پاک می‌کند؛ روی Production اجرا نمی‌شود.
 */
class RaceAdPlace extends Command
{
    protected $signature = 'race:ad-place
                            {operation : setup | hold | verify | cleanup}
                            {--people=6 : تعداد واحدها}
                            {--complex= : مجتمع آزمون}
                            {--space= : فضا}
                            {--user= : واحد}
                            {--at= : لحظه‌ی شروع مشترک (میلی‌ثانیه‌ی یونیکس)}';

    protected $description = 'انتخاب هم‌زمان یک جای تبلیغ: دقیقاً یک واحد آن را می‌گیرد';

    public function handle(AdReservations $reservations, TenureService $tenures): int
    {
        if (app()->isProduction()) {
            $this->error('این دستور فقط برای آزمون است.');

            return self::FAILURE;
        }

        return match ($this->argument('operation')) {
            'setup' => $this->doSetup($tenures),
            'hold' => $this->doHold($reservations),
            'verify' => $this->doVerify(),
            'cleanup' => $this->doCleanup(),
            default => $this->fail('عملیات ناشناخته. یکی از: setup، hold، verify، cleanup'),
        };
    }

    private function doSetup(TenureService $tenures): int
    {
        $tag = Str::lower(Str::random(8));
        $complex = Complex::create(['name' => "مجتمع همزمانی {$tag}", 'slug' => "race-ad-{$tag}", 'type' => ComplexType::Commercial, 'payment_gateway' => 'none']);

        $space = new AdSpace(['name' => 'بیلبورد', 'kind' => 'billboard', 'capacity' => 1, 'unit_places' => 1, 'price_rial' => 1_000_000, 'period_days' => 30, 'unit_limit' => 1, 'is_active' => true]);
        $space->forceFill(['complex_id' => $complex->id])->save();

        $users = [];
        for ($i = 1; $i <= (int) $this->option('people'); $i++) {
            $unit = new Unit;
            $unit->forceFill(['complex_id' => $complex->id, 'unit_number' => (string) $i, 'floor' => 1, 'area' => 50])->save();
            $user = User::create([
                'first_name' => 'آزمون', 'last_name' => 'تبلیغ', 'name' => 'آزمون تبلیغ',
                'phone' => '0913'.random_int(1000000, 9999999), 'password' => Str::random(32),
                'role' => UserRole::Owner, 'complex_id' => $complex->id, 'is_active' => true,
            ]);
            $tenures->open($unit, $user, ResidentRelation::Owner, 100, now()->subDay());
            $users[] = $user->id;
        }

        $this->line((string) json_encode(['complex' => $complex->id, 'space' => $space->id, 'users' => $users]));

        return self::SUCCESS;
    }

    private function doHold(AdReservations $reservations): int
    {
        $space = AdSpace::withoutGlobalScopes()->findOrFail((int) $this->option('space'));
        $complex = Complex::withoutGlobalScopes()->findOrFail($space->complex_id);
        $user = User::withoutGlobalScopes()->findOrFail((int) $this->option('user'));

        $at = (int) $this->option('at');
        while ($at > 0 && (int) floor(microtime(true) * 1000) < $at) {
            usleep(500);
        }

        try {
            $reservations->hold($complex, $space, $user, ['place' => 1]);
            $this->line('RESULT:held');
        } catch (DomainException $e) {
            $this->line('RESULT:refused '.$e->getMessage());
        } catch (Throwable $e) {
            $this->line('ERROR:'.str_replace("\n", ' ', $e->getMessage()));
        }

        return self::SUCCESS;
    }

    private function doVerify(): int
    {
        $rows = DB::table('ad_reservations')->where('ad_space_id', (int) $this->option('space'));
        $this->line((string) json_encode(['rows' => (clone $rows)->count(), 'slots' => (clone $rows)->whereNotNull('slot')->count()]));

        return self::SUCCESS;
    }

    /** فقط داده‌ی همین آزمون، به ترتیبِ کلیدهای خارجی */
    private function doCleanup(): int
    {
        DB::transaction(function (): void {
            $complexId = Complex::whereKey((int) $this->option('complex'))->where('slug', 'like', 'race-ad-%')->value('id');
            if ($complexId === null) {
                return;
            }
            DB::table('unit_user')->whereIn('unit_id', DB::table('units')->where('complex_id', $complexId)->select('id'))->delete();
            foreach (['ad_reservations', 'ad_spaces', 'units', 'audit_logs', 'complex_memberships', 'users'] as $table) {
                DB::table($table)->where('complex_id', $complexId)->delete();
            }
            Complex::whereKey($complexId)->delete();
        }, attempts: 3);

        return self::SUCCESS;
    }
}
