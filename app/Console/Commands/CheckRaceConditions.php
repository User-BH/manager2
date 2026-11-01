<?php

namespace App\Console\Commands;

use App\Enums\ComplexType;
use App\Enums\OccupancyStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Bill;
use App\Models\Complex;
use App\Models\ComplexInvitation;
use App\Models\OtpCode;
use App\Models\Payment;
use App\Models\PhoneChangeRequest;
use App\Models\Unit;
use App\Models\UnitTenure;
use App\Models\User;
use App\Services\Account\Membership;
use App\Services\Account\PhoneChange;
use App\Services\Payment\PaymentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

/**
 * اجرای یک عملیاتِ مالیِ تکی، برای آزمونِ همزمانی (R50).
 *
 * ─── چرا این یک دستورِ artisan است و نه یک تست ──────────────────────────────
 * ⚠️ همزمانیِ واقعی در PHPUnit این پروژه **ممکن نیست**. تست‌ها روی
 * SQLiteِ درون‌حافظه‌ای اجرا می‌شوند که تک‌اتصال است، و `RefreshDatabase`
 * همه‌چیز را در یک تراکنشِ باز می‌پیچد. یعنی دو «درخواستِ هم‌زمان» در تست،
 * در واقع دو فراخوانیِ پشتِ‌سرِهم روی یک اتصال‌اند — و رقابتی که باید
 * سنجیده شود اصلاً ساخته نمی‌شود.
 *
 * این دستور همان عملیات را در یک **پردازه‌ی مستقل** اجرا می‌کند. با
 * اجرای هم‌زمانِ چند نسخه‌ی آن، هر کدام اتصالِ دیتابیسِ خودش را دارد و
 * همزمانی واقعی می‌شود.
 *
 * ─── چرا اجرایش روی MySQL اهمیت دارد ───────────────────────────────────────
 * ⚠️ اندازه‌گیری شد که `lockForUpdate()` روی SQLite **هیچ SQLی تولید
 * نمی‌کند** — بندِ `for update` بی‌صدا حذف می‌شود. پس هر آزمونی روی SQLite،
 * کد را **بدونِ قفل** اجرا می‌کند.
 *
 * این بد نیست؛ در واقع سخت‌گیرانه‌تر است: اگر منطق روی SQLite هم درست
 * بماند، یعنی دفاعی فراتر از قفل دارد. ولی **درستیِ خودِ قفل** فقط روی
 * MySQL قابلِ اثبات است، و تا آن اجرا انجام نشود وضعیتش
 * **NOT VERIFIED** می‌ماند.
 *
 * ─── نحوه‌ی استفاده ────────────────────────────────────────────────────────
 * چند نسخه را هم‌زمان اجرا کنید (مثلاً با `xargs -P` یا اسکریپت):
 *
 *     php artisan race:check settle --payment=7
 *
 * سپس با `verify` مطمئن شوید هیچ‌چیز خراب نشده:
 *
 *     php artisan race:check verify
 */
class CheckRaceConditions extends Command
{
    protected $signature = 'race:check
                            {operation : settle | verify | invite-setup | accept | invite-verify | invite-cleanup | phone-setup | phone-confirm | phone-verify | phone-cleanup}
                            {--unit= : شناسه‌ی واحد (فقط «کجا»)}
                            {--user= : شناسه‌ی کاربر}
                            {--payment= : شناسه‌ی پرداخت}
                            {--complex= : شناسه‌ی مجتمع}
                            {--amount=10000 : مبلغ}
                            {--invitation= : شناسه‌ی دعوت (accept)}
                            {--phone= : شماره‌ی هدفِ تغییرِ شماره (phone-verify، phone-cleanup)}
                            {--at=0 : لحظه‌ی شروعِ مشترک به میلی‌ثانیه (برای هم‌زمانیِ واقعی)}';

    protected $description = 'اجرای یک عملیاتِ مالیِ تکی برای آزمونِ همزمانی (چند پردازه‌ای)';

    public function handle(PaymentService $payments): int
    {
        return match ($this->argument('operation')) {
            'settle' => $this->settle($payments),
            'verify' => $this->verify(),
            'invite-setup' => $this->inviteSetup(),
            'accept' => $this->accept(),
            'invite-verify' => $this->inviteVerify(),
            'invite-cleanup' => $this->inviteCleanup(),
            'phone-setup' => $this->phoneSetup(),
            'phone-confirm' => $this->phoneConfirm(),
            'phone-verify' => $this->phoneVerify(),
            'phone-cleanup' => $this->phoneCleanup(),
            default => $this->fail('عملیاتِ ناشناخته. یکی از: settle، verify، invite-setup، accept، invite-verify، invite-cleanup، phone-setup، phone-confirm، phone-verify، phone-cleanup'),
        };
    }

    /**
     * دادهٔ یک‌بارمصرف برای `InvitationConcurrencyTest` (مرحلهٔ ۹ · اصلاحاتِ پس از
     * فاز ۶): دو مجتمع، هر کدام با مدیر و یک واحد، یک حسابِ اولیه و دو دعوتِ زنده
     * به شماره‌اش — از همان `Membership::invite`. خروجی JSON.
     */
    private function inviteSetup(): int
    {
        $tag = Str::lower(Str::random(8));
        $phone = '0912'.random_int(1000000, 9999999);

        $complexes = [];
        $invitations = [];
        foreach (['a', 'b'] as $side) {
            $complex = Complex::create([
                'name' => "مجتمعِ همزمانیِ دعوت {$tag}-{$side}", 'slug' => "race-invite-{$tag}-{$side}",
                'type' => ComplexType::Residential, 'payment_gateway' => 'none',
            ]);
            $unit = Unit::withoutGlobalScopes()->create([
                'complex_id' => $complex->id, 'unit_number' => '1', 'floor' => 1, 'area' => 80,
                'residents_count' => 1, 'coefficient' => 1, 'occupancy_status' => OccupancyStatus::Vacant,
            ]);
            $manager = User::create([
                'first_name' => 'مدیر', 'last_name' => $side, 'name' => "مدیر {$side}",
                'phone' => '0913'.random_int(1000000, 9999999), 'password' => Str::random(32),
                'role' => UserRole::ComplexAdmin, 'complex_id' => $complex->id, 'is_active' => true,
            ]);
            [$invitation] = app(Membership::class)->invite($complex, $phone, UserRole::Tenant, $unit, $manager);

            $complexes[] = $complex->id;
            $invitations[] = $invitation->id;
        }

        $user = User::create([
            'first_name' => 'آزمون', 'last_name' => 'دعوت', 'name' => 'آزمون دعوت',
            'phone' => $phone, 'password' => Str::random(32),
            'role' => UserRole::Owner, 'complex_id' => null, 'is_active' => true,
        ]);

        $this->line((string) json_encode(['user' => $user->id, 'complexes' => $complexes, 'invitations' => $invitations]));

        return self::SUCCESS;
    }

    /** پذیرشِ یک دعوت — دو پذیرشِ هم‌زمان نباید دو عضویت بسازند. */
    private function accept(): int
    {
        $invitation = ComplexInvitation::find((int) $this->option('invitation'));
        $user = User::withoutGlobalScopes()->find((int) $this->option('user'));

        if (! $invitation || ! $user) {
            $this->error('دعوت یا کاربر پیدا نشد. با --invitation و --user شناسه بدهید.');

            return self::FAILURE;
        }

        $at = (int) $this->option('at');
        while ($at > 0 && (int) floor(microtime(true) * 1000) < $at) {
            usleep(500);
        }

        try {
            app(Membership::class)->accept($invitation, $user);
            $this->line('OK');

            return self::SUCCESS;
        } catch (Throwable $e) {
            // ⚠️ شکست این‌جا **موفقیت** است: پذیرشِ دوم جلویش گرفته شد
            $this->line('BLOCKED: '.str_replace("\n", ' ', $e->getMessage()));

            return self::FAILURE;
        }
    }

    /** وضعیتِ عضویتِ حسابِ آزمون پس از هجوم — خروجی JSON. */
    private function inviteVerify(): int
    {
        $user = User::withoutGlobalScopes()->findOrFail((int) $this->option('user'));

        $this->line((string) json_encode([
            'complex' => $user->complex_id,
            'tenures' => UnitTenure::withoutGlobalScopes()->where('user_id', $user->id)->count(),
            'openTenures' => UnitTenure::withoutGlobalScopes()->where('user_id', $user->id)->whereNull('end_date')->count(),
            'tenureComplexes' => Unit::withoutGlobalScopes()
                ->whereIn('id', UnitTenure::withoutGlobalScopes()->where('user_id', $user->id)->select('unit_id'))
                ->distinct()->pluck('complex_id')->all(),
            'accepted' => ComplexInvitation::where('phone', $user->phone)->where('status', ComplexInvitation::ACCEPTED)->pluck('complex_id')->all(),
            'live' => ComplexInvitation::where('phone', $user->phone)->whereNotNull('live_key')->count(),
            // مرحلهٔ ۱۰ · فاز ۲: یک پذیرش، یک عضویتِ فعال
            'activeMemberships' => DB::table('complex_memberships')->where('user_id', $user->id)->where('status', 'active')->pluck('complex_id')->all(),
        ]));

        return self::SUCCESS;
    }

    /** پاک‌کردنِ دادهٔ آزمونِ دعوت — فقط ردیف‌های همین مجتمع‌ها و همین حساب. */
    private function inviteCleanup(): int
    {
        $userId = (int) $this->option('user');
        $complexIds = array_map('intval', explode(',', (string) $this->option('complex')));

        DB::transaction(function () use ($userId, $complexIds): void {
            DB::table((new UnitTenure)->getTable())->where('user_id', $userId)->orWhereIn('complex_id', $complexIds)->delete();
            DB::table('complex_invitations')->whereIn('complex_id', $complexIds)->delete();
            DB::table('complex_memberships')->where('user_id', $userId)->orWhereIn('complex_id', $complexIds)->delete();
            DB::table('users')->where('id', $userId)->orWhereIn('complex_id', $complexIds)->delete();
            DB::table('units')->whereIn('complex_id', $complexIds)->delete();
            DB::table('audit_logs')->whereIn('complex_id', $complexIds)->delete();
            DB::table('complexes')->whereIn('id', $complexIds)->delete();
        }, attempts: 3);

        return self::SUCCESS;
    }

    /**
     * دادهٔ `PhoneChangeConcurrencyTest` (مرحلهٔ ۹): دو حساب که هر دو درخواستِ تغییر
     * به **یک** شماره دارند، و برای آن شماره دو کدِ معتبر با مقدارِ `123456` — یعنی
     * بدترین حالت: هر دو از سدِ کد می‌گذرند و فقط قفل و ایندکسِ یکتا می‌مانند.
     */
    private function phoneSetup(): int
    {
        $target = '0915'.random_int(1000000, 9999999);
        $users = [];

        foreach (['الف', 'ب'] as $side) {
            $user = User::create([
                'first_name' => 'آزمون', 'last_name' => "شماره {$side}", 'name' => "آزمون شماره {$side}",
                'phone' => '0914'.random_int(1000000, 9999999), 'password' => Str::random(32),
                'role' => UserRole::Owner, 'complex_id' => null, 'is_active' => true,
            ]);
            PhoneChangeRequest::create(['user_id' => $user->id, 'new_phone' => $target, 'expires_at' => now()->addMinutes(10)]);
            OtpCode::create(['phone' => $target, 'code_hash' => Hash::make('123456'), 'attempts' => 0, 'expires_at' => now()->addMinutes(5)]);
            $users[] = $user->id;
        }

        $this->line((string) json_encode(['users' => $users, 'phone' => $target]));

        return self::SUCCESS;
    }

    /** تأییدِ تغییرِ شماره برای یک حساب — دو تأییدِ هم‌زمانِ یک شماره، یک برنده. */
    private function phoneConfirm(): int
    {
        $user = User::withoutGlobalScopes()->find((int) $this->option('user'));

        if (! $user) {
            $this->error('حساب پیدا نشد. با --user شناسه بدهید.');

            return self::FAILURE;
        }

        $at = (int) $this->option('at');
        while ($at > 0 && (int) floor(microtime(true) * 1000) < $at) {
            usleep(500);
        }

        try {
            app(PhoneChange::class)->confirm($user, '123456');
            $this->line('OK');

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->line('BLOCKED: '.str_replace("\n", ' ', $e->getMessage()));

            return self::FAILURE;
        }
    }

    /** چند حساب این شماره را دارند — خروجی JSON. */
    private function phoneVerify(): int
    {
        $phone = (string) $this->option('phone');

        $this->line((string) json_encode([
            'owners' => User::withoutGlobalScopes()->where('phone', $phone)->pluck('id')->all(),
            'changedAudits' => DB::table('audit_logs')->where('action', 'account.phone_changed')->count(),
        ]));

        return self::SUCCESS;
    }

    private function phoneCleanup(): int
    {
        $users = array_map('intval', explode(',', (string) $this->option('user')));

        DB::transaction(function () use ($users): void {
            DB::table('phone_change_requests')->whereIn('user_id', $users)->delete();
            DB::table('otp_codes')->where('phone', (string) $this->option('phone'))->delete();
            DB::table('notifications')->where('notifiable_type', User::class)->whereIn('notifiable_id', $users)->delete();
            DB::table('audit_logs')->whereIn('user_id', $users)->orWhere(fn ($q) => $q->where('subject_type', User::class)->whereIn('subject_id', $users))->delete();
            DB::table('trusted_devices')->whereIn('user_id', $users)->delete();
            DB::table('users')->whereIn('id', $users)->delete();
        }, attempts: 3);

        return self::SUCCESS;
    }

    /** تسویه‌ی پرداخت — چند بازگشتِ هم‌زمانِ درگاه نباید دوبار بنشیند. */
    private function settle(PaymentService $payments): int
    {
        $payment = Payment::withoutGlobalScopes()->find((int) $this->option('payment'));

        if (! $payment) {
            $this->error('پرداخت پیدا نشد. با --payment شناسه بدهید.');

            return self::FAILURE;
        }

        try {
            /*
             * ⚠️ همان الگوی `GatewayController` بازسازی می‌شود: تراکنشِ
             * بیرونی + قفل + بازخوانیِ وضعیت. `attempts` روی تراکنشِ
             * **بیرونی** است، چون در تراکنشِ تودرتو لاراول اصلاً تلاشِ
             * دوباره نمی‌کند.
             */
            $done = DB::transaction(function () use ($payment, $payments): bool {
                $fresh = Payment::withoutGlobalScopes()->lockForUpdate()->find($payment->id);

                if (! $fresh || $fresh->status !== PaymentStatus::Pending) {
                    return false;
                }

                $payments->settle($fresh);

                return true;
            }, attempts: 3);

            $this->line($done ? 'SETTLED' : 'SKIPPED');

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->line('FAILED: '.str_replace("\n", ' ', $e->getMessage()));

            return self::FAILURE;
        }
    }

    /**
     * ⚠️ مهم‌ترین بخش: پس از هجومِ هم‌زمان، ناوردایی‌ها هنوز برقرارند؟
     *
     * این‌ها چیزهایی‌اند که اگر رقابتی رخ داده باشد، حتماً می‌شکنند — حتی
     * اگر هیچ خطایی در لاگ نباشد.
     */
    private function verify(): int
    {
        $problems = [];

        // ① هیچ قبضی نباید بیش از مبلغِ کل پرداخت شده باشد
        foreach (Bill::withoutGlobalScopes()->get() as $bill) {
            if ((float) $bill->paid_amount > (float) $bill->total_amount + 0.01) {
                $problems[] = "قبض #{$bill->id}: پرداخت‌شده {$bill->paid_amount} > کل {$bill->total_amount}";
            }
        }

        // ② هیچ قبضی نباید بیش از یک رسیدِ در انتظار داشته باشد
        $duplicates = Payment::withoutGlobalScopes()
            ->where('status', PaymentStatus::Pending)
            ->whereNotNull('bill_id')
            ->selectRaw('bill_id, count(*) as total')
            ->groupBy('bill_id')
            ->having('total', '>', 1)
            ->pluck('total', 'bill_id');

        foreach ($duplicates as $billId => $total) {
            $problems[] = "قبض #{$billId}: {$total} پرداختِ در انتظار (باید یکی باشد)";
        }

        if ($problems === []) {
            $this->info('همه‌ی ناوردایی‌ها برقرارند.');
            $this->line('  درایور: '.DB::getDriverName().
                (DB::getDriverName() === 'sqlite' ? '  ⚠️ روی SQLite قفلِ ردیفی اعمال نمی‌شود' : ''));

            return self::SUCCESS;
        }

        $this->error('یکپارچگیِ داده شکسته است:');

        foreach ($problems as $problem) {
            $this->line('  • '.$problem);
        }

        return self::FAILURE;
    }
}
