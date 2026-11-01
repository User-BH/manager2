<?php

namespace Tests\Feature;

use App\Enums\AccountState;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexInvitation;
use App\Models\ComplexMembership;
use App\Models\Unit;
use App\Models\UnitTenure;
use App\Models\User;
use App\Services\Account\Membership;
use App\Services\Account\MembershipLedger;
use App\Services\Account\PublicJoinLink;
use Database\Seeders\DemoSeeder;
use Database\Seeders\E2eSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * پیش‌شرطِ سفرِ «پرداخت از کیف» در مرورگر (مرحلهٔ ۵ · فاز ۸ · بندِ ۶۴).
 *
 * 🔴 این seeder پول در کیف می‌گذارد؛ پس دو چیزش حیاتی است: روی محصول اجرا
 * نشود، و اجرای دوباره اعتبار را دوبرابر نکند.
 */
class E2eSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_refuses_to_run_in_production(): void
    {
        $this->seed(DemoSeeder::class);
        $users = User::withoutGlobalScopes()->count();
        $this->app['env'] = 'production';

        // ⚠️ مستقیم، نه `seed()`: فرمانِ db:seed روی محصول تأییدِ تعاملی می‌خواهد
        try {
            $this->app->call([new E2eSeeder, 'run']);
            $this->fail('E2eSeeder روی محصول اجرا شد.');
        } catch (RuntimeException) {
            // انتظار همین است
        } finally {
            $this->app['env'] = 'testing';
        }

        // هیچ حسابِ آزمونی ساخته نشد
        $this->assertSame($users, User::withoutGlobalScopes()->count());
    }

    /**
     * ثبت‌نام‌کننده‌های سفرِ مرورگر (مرحلهٔ ۸ · فاز ۱): بی‌مجتمع ساخته می‌شوند، و
     * اجرای دوباره — پس از آن‌که سفر عضوشان کرد — دوباره بی‌مجتمع و بی‌دعوتشان می‌کند.
     */
    public function test_registrants_start_and_restart_without_a_complex(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(E2eSeeder::class);

        $phone = E2eSeeder::REGISTRANTS[0];
        $user = User::withoutGlobalScopes()->where('phone', $phone)->firstOrFail();
        $this->assertSame(AccountState::Initial, AccountState::of($user));

        // همان چیزی که سفر انجام می‌دهد: دعوت، پذیرش، واحد
        $complex = Complex::query()->firstOrFail();
        $unit = $complex->units()->withoutGlobalScopes()->firstOrFail();
        ComplexInvitation::withoutGlobalScopes()->create([
            'complex_id' => $complex->id, 'user_id' => $user->id, 'unit_id' => $unit->id,
            'role' => 'tenant', 'status' => ComplexInvitation::ACCEPTED,
        ]);
        app(MembershipLedger::class)->start($user, $complex, UserRole::Tenant, ComplexMembership::SOURCE_INVITATION);
        $user->units()->withoutGlobalScopes()->attach($unit->id, ['relation' => 'tenant', 'complex_id' => $complex->id]);

        $this->seed(E2eSeeder::class);

        $user->refresh();
        $this->assertSame(AccountState::Initial, AccountState::of($user));
        $this->assertSame(0, $user->units()->withoutGlobalScopes()->count());
        $this->assertSame(0, ComplexInvitation::withoutGlobalScopes()->where('user_id', $user->id)->count());
    }

    /** نگاشتِ موتور ← شماره در سفرِ ثبت‌نام‌کننده همان `REGISTRANTS` است */
    public function test_the_registrants_match_the_browser_journey(): void
    {
        $spec = (string) file_get_contents(base_path('tests/e2e/registrant-journey.spec.ts'));

        $this->assertSame(1, preg_match('/const REGISTRANTS[^{]*\{([^}]*)\}/', $spec, $block), 'نگاشتِ REGISTRANTS در آزمونِ مرورگر پیدا نشد.');
        preg_match_all("/(chromium|firefox|webkit):\\s*'(\\d+)'/", $block[1], $pairs);

        $this->assertSame(['chromium', 'firefox', 'webkit'], $pairs[1]);
        $this->assertSame(E2eSeeder::REGISTRANTS, $pairs[2]);
    }

    /**
     * حساب‌های چندمجتمعی (مرحلهٔ ۱۰ · فاز ۴): مدیرِ مجتمعِ دوم و مستأجرِ آفتاب، با زمینه‌ی
     * آفتاب. اجرای دوباره همان را از نو می‌سازد و عضویت‌های قبلی تاریخچه می‌شوند، نه حذف.
     */
    public function test_multi_members_start_in_aftab_with_two_memberships_again_and_again(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(E2eSeeder::class);
        $this->seed(E2eSeeder::class);

        foreach (E2eSeeder::MULTI as $phone) {
            $user = User::withoutGlobalScopes()->where('phone', $phone)->sole();
            $active = ComplexMembership::withoutGlobalScopes()->active()->where('user_id', $user->id)->with('complex')->get();

            $this->assertEqualsCanonicalizing(['aftab', 'e2e-second'], $active->pluck('complex.slug')->all(), $phone);
            $this->assertSame(UserRole::ComplexAdmin, $active->firstWhere('complex.slug', 'e2e-second')->role);
            $this->assertSame([Complex::where('slug', 'aftab')->value('id'), UserRole::Tenant], [$user->complex_id, $user->role]);
            $this->assertSame(2, ComplexMembership::withoutGlobalScopes()->where('user_id', $user->id)->where('status', 'ended')->count(), 'اجرای دوباره عضویت‌ها را حذف کرد به‌جای پایان.');
        }
        $this->assertSame([], app(MembershipLedger::class)->violations());
    }

    /**
     * QR ِ ورودِ عمومی (مرحلهٔ ۱۰ · فاز ۵): هر موتور مجتمعِ خودش با QR ِ خاموش، مدیری که فقط همان را دارد،
     * و درخواست‌کننده‌ای که حسابِ اولیه است — و اجرای دوباره پس از یک سفرِ کامل همین را از نو می‌سازد.
     */
    public function test_qr_complexes_start_with_the_qr_off_and_a_fresh_joiner_again_and_again(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(E2eSeeder::class);

        // یک سفرِ کامل: کد روشن، درخواست، تأیید به‌عنوانِ مستأجرِ واحدِ QR
        $complex = Complex::where('slug', 'e2e-qr-1')->sole();
        app(PublicJoinLink::class)->ensure($complex);
        $joiner = User::withoutGlobalScopes()->where('phone', E2eSeeder::QR_JOINERS[0])->sole();
        $request = ComplexInvitation::create([
            'complex_id' => $complex->id, 'user_id' => $joiner->id, 'phone' => $joiner->phone,
            'direction' => ComplexInvitation::REQUEST, 'status' => ComplexInvitation::PENDING, 'role' => UserRole::Owner,
        ]);
        $unit = Unit::withoutGlobalScopes()->where('complex_id', $complex->id)->sole();
        app(Membership::class)->approveRequest($request, UserRole::Tenant, $unit);
        $this->assertSame($complex->id, $joiner->fresh()->complex_id);

        $this->seed(E2eSeeder::class);

        foreach (E2eSeeder::QR_MANAGERS as $i => $phone) {
            $complex = Complex::where('slug', 'e2e-qr-'.($i + 1))->sole();
            $this->assertNull($complex->join_code);

            $manager = User::withoutGlobalScopes()->where('phone', $phone)->sole();
            $this->assertSame([$complex->id, UserRole::ComplexAdmin], [$manager->complex_id, $manager->role]);
            $this->assertSame(1, ComplexMembership::withoutGlobalScopes()->active()->where('user_id', $manager->id)->count());

            $joiner = User::withoutGlobalScopes()->where('phone', E2eSeeder::QR_JOINERS[$i])->sole();
            $this->assertNull($joiner->complex_id);
            $this->assertSame(0, ComplexMembership::withoutGlobalScopes()->active()->where('user_id', $joiner->id)->count());
            $this->assertSame(0, ComplexInvitation::where('user_id', $joiner->id)->count());
            $this->assertSame(0, UnitTenure::withoutGlobalScopes()->where('user_id', $joiner->id)->where('is_current', true)->count());
        }
        $this->assertSame([], app(MembershipLedger::class)->violations());
    }

    /** نگاشتِ موتور ← شماره در سفرِ QR همان `QR_MANAGERS` و `QR_JOINERS` است */
    public function test_the_qr_accounts_match_the_browser_journey(): void
    {
        $spec = (string) file_get_contents(base_path('tests/e2e/public-join.spec.ts'));

        foreach (['MANAGERS' => E2eSeeder::QR_MANAGERS, 'JOINERS' => E2eSeeder::QR_JOINERS] as $name => $phones) {
            $this->assertSame(1, preg_match('/const '.$name.'[^{]*\{([^}]*)\}/', $spec, $block), $name);
            preg_match_all("/(chromium|firefox|webkit):\\s*'(\\d+)'/", $block[1], $pairs);
            $this->assertSame(['chromium', 'firefox', 'webkit'], $pairs[1]);
            $this->assertSame($phones, $pairs[2]);
        }
    }
}
