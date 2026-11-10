<?php

namespace App\Console\Commands;

use App\Enums\ComplexType;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexInvitation;
use App\Models\User;
use App\Services\Account\JoinRequests;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * همزمانیِ واقعیِ ارسالِ درخواستِ عضویت (۱۵/۷؛ سندِ داشبوردِ اولیه ۱۰.۳: «محدودیت باید در برابرِ درخواست‌های هم‌زمان مقاوم
 * باشد»). همان الگوی `race:checkout`: هر `send` در پردازه‌ی مستقل با اتصالِ خودش، همه از یک لحظه‌ی مشترک.
 *
 *     php artisan race:join-request setup                              → {"user":…,"complex":…,"phone":…}
 *     php artisan race:join-request send --user= --complex= --phone= --at=<ms>
 *     php artisan race:join-request verify --user= --phone=            → JSON
 *     php artisan race:join-request cleanup --user= --complex=
 *
 * ⚠️ داده می‌سازد و پاک می‌کند؛ روی Production اجرا نمی‌شود.
 */
class RaceJoinRequest extends Command
{
    protected $signature = 'race:join-request
                            {operation : setup | send | verify | cleanup}
                            {--user= : حسابِ متقاضی}
                            {--complex= : مجتمعِ مقصد}
                            {--phone= : شماره‌ی نرمال‌شده‌ی مدیر}
                            {--at= : لحظه‌ی شروعِ مشترک (میلی‌ثانیه‌ی یونیکس)}';

    protected $description = 'ارسالِ هم‌زمانِ درخواستِ عضویت به یک شماره: فقط یکی ثبت می‌شود';

    public function handle(JoinRequests $requests): int
    {
        if (app()->isProduction()) {
            $this->error('این دستور فقط برای آزمون است.');

            return self::FAILURE;
        }

        return match ($this->argument('operation')) {
            'setup' => $this->doSetup(),
            'send' => $this->doSend($requests),
            'verify' => $this->doVerify(),
            'cleanup' => $this->doCleanup(),
            default => $this->fail('عملیاتِ ناشناخته. یکی از: setup، send، verify، cleanup'),
        };
    }

    private function doSetup(): int
    {
        $tag = Str::lower(Str::random(8));
        $complex = Complex::create(['name' => "مجتمع همزمانی {$tag}", 'slug' => "race-join-{$tag}", 'type' => ComplexType::Residential, 'payment_gateway' => 'none']);
        $user = User::create([
            'first_name' => 'آزمون', 'last_name' => 'درخواست', 'name' => 'آزمون درخواست',
            'phone' => '0913'.random_int(1000000, 9999999), 'password' => Str::random(32),
            'role' => UserRole::Owner, 'complex_id' => null, 'is_active' => true,
        ]);

        $this->line((string) json_encode(['user' => $user->id, 'complex' => $complex->id, 'phone' => '0914'.random_int(1000000, 9999999)]));

        return self::SUCCESS;
    }

    private function doSend(JoinRequests $requests): int
    {
        $user = User::withoutGlobalScopes()->findOrFail((int) $this->option('user'));
        $complex = Complex::withoutGlobalScopes()->findOrFail((int) $this->option('complex'));

        $at = (int) $this->option('at');
        while ($at > 0 && (int) floor(microtime(true) * 1000) < $at) {
            usleep(500);
        }

        try {
            $requests->sendByManagerPhone($user, $complex, (string) $this->option('phone'));
            $this->line('RESULT:sent');

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->line(str_contains($e->getMessage(), 'قبلاً درخواست ارسال شده') ? 'RESULT:cooldown' : 'ERROR:'.str_replace("\n", ' ', $e->getMessage()));

            return self::SUCCESS;
        }
    }

    private function doVerify(): int
    {
        $rows = ComplexInvitation::query()->withoutGlobalScopes()->where('user_id', (int) $this->option('user'))
            ->where('requested_phone', (string) $this->option('phone'));

        $this->line((string) json_encode([
            'rows' => (clone $rows)->count(),
            'pending' => (clone $rows)->where('status', ComplexInvitation::PENDING)->count(),
        ]));

        return self::SUCCESS;
    }

    /** فقط داده‌ی همین آزمون، به ترتیبِ کلیدهای خارجی */
    private function doCleanup(): int
    {
        DB::transaction(function (): void {
            $userId = (int) $this->option('user');
            $complexId = (int) $this->option('complex');
            DB::table('complex_invitations')->where('user_id', $userId)->delete();
            DB::table('audit_logs')->where('complex_id', $complexId)->delete();
            Complex::whereKey($complexId)->where('slug', 'like', 'race-join-%')->delete();
            User::withoutGlobalScopes()->whereKey($userId)->delete();
        }, attempts: 3);

        return self::SUCCESS;
    }
}
