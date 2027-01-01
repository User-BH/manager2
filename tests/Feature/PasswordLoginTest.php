<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Complex;
use App\Models\LoginEvent;
use App\Models\User;
use App\Support\StrongPassword;
use App\Support\Username;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * «ورود با رمز عبور» («جزئیات ۸»، بندِ ۶): ثبتِ نام کاربری و رمز در «اطلاعات کاربری»، ورود با آن دو، و سناریوهای سوءاستفاده — حدسِ
 * رمز، شمارشِ حساب، ربودنِ نامِ دیگری، نشستِ دزدیده. ایمیل دیگر نه ثبت می‌شود و نه راهِ ورود است.
 */
class PasswordLoginTest extends TestCase
{
    use RefreshDatabase;

    private const USERNAME = 'alirezaei';

    private const PASSWORD = 'Sakena#2026';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'complex_id' => Complex::factory()->create()->id, 'role' => UserRole::Owner, 'is_active' => true, 'phone' => '09125550001',
        ]);
    }

    protected function tearDown(): void
    {
        // `TrustHosts` در محیطِ «production» ِ یک آزمون فهرست را روی خودِ کلاس می‌گذارد و به آزمون‌های بعدی نشت می‌کند
        Request::setTrustedHosts([]);

        parent::tearDown();
    }

    /* ── ثبت در «اطلاعات کاربری» ──────────────────────────────────────────── */

    public function test_the_username_and_password_are_saved_and_open_the_second_way_in(): void
    {
        // حروفِ بزرگ همان نام است
        $this->register('AliRezaei')->assertOk()->assertJsonPath('username', self::USERNAME);

        $fresh = $this->user->fresh();
        $this->assertSame(self::USERNAME, $fresh->username);
        $this->assertTrue($fresh->hasPasswordLogin());
        $this->assertTrue(Hash::check(self::PASSWORD, $fresh->password));
        $this->assertSame(1, $fresh->notifications()->where('data->type', 'account.credentials_changed')->count());
        $this->asUser()->getJson('/api/v1/profile')->assertJsonPath('profile.username', self::USERNAME)->assertJsonPath('profile.passwordLogin', true)
            ->assertJsonMissingPath('profile.email');

        // رمز نه در حسابرسی می‌آید و نه در اعلان
        $trace = json_encode([AuditLog::where('action', 'account.credentials_changed')->sole()->toArray(), $fresh->notifications()->get()->toArray()]);
        $this->assertStringNotContainsString(self::PASSWORD, (string) $trace);
    }

    /** نشستِ بازمانده روی گوشیِ دیگری راهِ ورودِ همیشگی نمی‌سازد: کدِ پیامکیِ همان شماره لازم است */
    public function test_an_old_session_must_confirm_before_setting_a_password(): void
    {
        $body = ['username' => self::USERNAME, 'password' => self::PASSWORD];
        $this->actingAs($this->user)->withSession([])->putJson('/api/v1/profile/credentials', $body)
            ->assertStatus(403)->assertJsonPath('code', 'auth.reauth_required');
        $this->assertNull($this->user->fresh()->username);

        $code = $this->postJson('/api/v1/profile/confirm-code')->assertOk()->json('dev_code');
        $this->postJson('/api/v1/profile/confirm-password', ['code' => $code])->assertOk();
        $this->putJson('/api/v1/profile/credentials', $body)->assertOk();
    }

    public function test_a_later_change_retires_the_old_username_password_and_devices(): void
    {
        $this->register()->assertOk();
        $this->user->trustedDevices()->create(['token_hash' => hash('sha256', 'x'), 'label' => 'x', 'expires_at' => now()->addDay()]);
        $this->register('newname', 'Another#77x')->assertOk();
        $this->assertSame(0, $this->user->trustedDevices()->count());

        $this->guest();
        $this->attempt(self::USERNAME, self::PASSWORD)->assertStatus(422);
        $this->attempt('newname', self::PASSWORD)->assertStatus(422);
        $this->attempt('newname', 'Another#77x')->assertOk();
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function badInput(): array
    {
        return [
            'نام با عدد' => [['username' => 'ali123'], 'username'],
            'نام با نماد' => [['username' => 'ali_rezaei'], 'username'],
            'نام با نقطه' => [['username' => 'ali.rezaei'], 'username'],
            'نام با فاصله' => [['username' => 'ali rezaei'], 'username'],
            'نام فارسی' => [['username' => 'علیرضا'], 'username'],
            'نام کوتاه' => [['username' => 'ali'], 'username'],
            'نام بلند' => [['username' => str_repeat('a', 33)], 'username'],
            'نام خالی' => [['username' => ''], 'username'],
            'نام رزرو' => [['username' => 'Support'], 'username'],
            'نام آرایه' => [['username' => ['alirezaei']], 'username'],
            'رمز کوتاه' => [['password' => 'Sa#2026'], 'password'],
            'رمز با حرف فارسی' => [['password' => 'Sakena#2026رمز'], 'password'],
            'رمز بلندتر از bcrypt' => [['password' => 'Aa1#'.str_repeat('x', 69)], 'password'],
            'رمز همان نام' => [['password' => 'AliRezaei'], 'password'],
            'نام و شمارش' => [['password' => 'alirezaei1234'], 'password'],
            'شمارش' => [['password' => '12345678'], 'password'],
            'تکراری' => [['password' => 'aaaaaaaa'], 'password'],
            'معروف' => [['password' => 'Password123'], 'password'],
            'شناسه‌ی حساب دیگر' => [['user_id' => 1], 'user_id'],
        ];
    }

    /** @param  array<string, mixed>  $bad */
    #[DataProvider('badInput')]
    public function test_weak_or_invalid_input_changes_nothing(array $bad, string $field): void
    {
        $this->asUser()->putJson('/api/v1/profile/credentials', ['username' => self::USERNAME, 'password' => self::PASSWORD, ...$bad])
            ->assertStatus(422)->assertJsonValidationErrors($field);
        $this->assertNull($this->user->fresh()->username);
    }

    public function test_a_plain_but_unguessable_password_is_accepted(): void
    {
        foreach (['bahar-va-baran', 'khanemadar', 'x7kw93mq'] as $password) {
            $this->assertFalse(StrongPassword::guessable($password, self::USERNAME), $password);
        }
        $this->register(password: 'khanemadar')->assertOk();
    }

    public function test_another_accounts_username_cannot_be_taken(): void
    {
        $owner = User::factory()->create();
        $owner->forceFill(['username' => self::USERNAME])->save();

        $this->register('ALIREZAEI')->assertStatus(422)->assertJsonPath('errors.username.0', 'این نام کاربری قبلاً گرفته شده است؛ نام دیگری بنویسید.');
        $this->assertSame(self::USERNAME, $owner->fresh()->username);
    }

    /** نام کاربری و رمزِ مدیرِ سامانه فقط از شل؛ نامِ حساب‌های نمونه ثابت است چون seeder با همان پیدایشان می‌کند */
    public function test_the_platform_admin_and_demo_accounts_do_not_change_it_here(): void
    {
        $body = ['username' => self::USERNAME, 'password' => self::PASSWORD];
        $admin = User::factory()->create(['role' => UserRole::SuperAdmin, 'complex_id' => null, 'is_active' => true]);
        $this->actingAs($admin)->withConfirmedPassword()->putJson('/api/v1/profile/credentials', $body)->assertForbidden();

        $demo = User::factory()->create(['is_active' => true]);
        $demo->forceFill(['is_demo' => true, 'username' => 'demo.single'])->save();
        $this->actingAs($demo)->withConfirmedPassword()->putJson('/api/v1/profile/credentials', $body)->assertStatus(422)->assertJsonValidationErrors('username');
        $this->assertSame('demo.single', $demo->fresh()->username);
    }

    /* ── ورود ─────────────────────────────────────────────────────────────── */

    public function test_the_right_username_and_password_sign_in(): void
    {
        $this->enable();

        $this->attempt(' AliRezaei ', self::PASSWORD)->assertOk()->assertJsonPath('user.id', $this->user->id)->assertJsonPath('user.passwordLogin', true);
        $this->assertAuthenticatedAs($this->user);
        $this->assertSame(1, LoginEvent::where('user_id', $this->user->id)->where('event', LoginEvent::SUCCESS)->count());
    }

    /** در سایتِ اصلی هم همین است، نه فقط در توسعه */
    public function test_it_works_in_production(): void
    {
        $this->enable();
        $this->app['env'] = 'production';
        // بیرون از محیطِ آزمون CSRF فعال می‌شود؛ موضوعِ این آزمون نیست
        $this->withoutMiddleware(PreventRequestForgery::class);
        try {
            $this->attempt()->assertOk();
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    /** پیامِ «نیست»، «رمز غلط»، «غیرفعال» و «مدیرِ سامانه» یکی است */
    public function test_every_failure_reads_the_same(): void
    {
        $this->enable();
        $off = User::factory()->create(['is_active' => false, 'password' => Hash::make(self::PASSWORD)]);
        $off->forceFill(['username' => 'offuser'])->save();
        $admin = User::factory()->create(['role' => UserRole::SuperAdmin, 'complex_id' => null, 'is_active' => true, 'password' => Hash::make(self::PASSWORD)]);
        $admin->forceFill(['username' => 'bigboss'])->save();

        $messages = [];
        foreach ([[self::USERNAME, 'Wrong#2026'], ['nobody', self::PASSWORD], ['offuser', self::PASSWORD], ['bigboss', self::PASSWORD]] as [$username, $password]) {
            $messages[] = $this->attempt($username, $password)->assertStatus(422)->json('errors.username.0');
        }
        $this->assertSame(['نام کاربری یا رمز عبور نادرست است.'], array_values(array_unique($messages)));
        $this->assertGuest();
        $this->assertSame(1, LoginEvent::where('user_id', $this->user->id)->where('event', LoginEvent::FAILED_PASSWORD)->count());
    }

    /** ورودیِ بدشکل خطای سرور نمی‌سازد */
    public function test_malformed_input_is_a_validation_error(): void
    {
        foreach ([['username' => ['a'], 'password' => 'x'], ['username' => 'ali', 'password' => ['x']], []] as $body) {
            $this->postJson('/api/v1/login', ['identifier_type' => 'username', ...$body])->assertStatus(422);
        }
    }

    public function test_guessing_is_throttled_per_username_across_addresses(): void
    {
        $this->enable();
        foreach (range(1, 30) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])->attempt(self::USERNAME, 'Wrong#2026')->assertStatus(422);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])->attempt()->assertStatus(429);

        // ورود با شماره از این سقف جداست: صاحبِ حساب بیرون نمی‌ماند
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.2'])->signInByPhone('09125550001')->assertOk();
    }

    /** صاحبِ حسابی که شماره‌ی قبلی را ندارد: ورود با رمز ← تأییدِ دوباره با رمز ← تغییرِ شماره */
    public function test_someone_without_the_old_phone_can_confirm_with_the_password(): void
    {
        $this->register()->assertOk();

        $this->actingAs($this->user->fresh())->withSession([])->postJson('/api/v1/profile/confirm-password', ['password' => 'Wrong#2026'])->assertStatus(422);
        $this->postJson('/api/v1/profile/confirm-password', ['password' => self::PASSWORD])->assertOk();
        $this->postJson('/api/v1/profile/phone', ['phone' => '09125550099'])->assertOk();
    }

    /** کاربرِ بی نام کاربری با رمز تأیید نمی‌گیرد — رمزش تصادفی و دورریختنی است */
    public function test_an_account_without_a_username_cannot_confirm_with_a_password(): void
    {
        $this->user->forceFill(['password' => Hash::make(self::PASSWORD)])->save();
        $this->actingAs($this->user)->withSession([])->postJson('/api/v1/profile/confirm-password', ['password' => self::PASSWORD])
            ->assertStatus(422)->assertJsonValidationErrors('code');
    }

    /* ── ایمیل رفت ───────────────────────────────────────────────────────── */

    public function test_email_is_neither_a_way_in_nor_asked_for(): void
    {
        $this->user->forceFill(['email' => 'ali@example.com', 'email_verified_at' => now(), 'password' => Hash::make(self::PASSWORD)])->save();

        $this->postJson('/api/v1/login/email', ['email' => 'ali@example.com', 'password' => self::PASSWORD])->assertNotFound();
        $this->attempt('ali@example.com', self::PASSWORD)->assertStatus(422);
        $this->asUser()->postJson('/api/v1/profile/email-login', ['email' => 'a@b.co', 'password' => self::PASSWORD])->assertNotFound();
        $this->asUser()->putJson('/api/v1/profile', ['first_name' => 'علی', 'last_name' => 'رضایی', 'email' => 'a@b.co'])->assertStatus(422)->assertJsonValidationErrors('email');
        $this->assertFalse(Schema::hasTable('email_codes') || Schema::hasTable('email_login_requests'));
        // نوشته‌ی قبلیِ کاربر پاک نشده است
        $this->assertSame('ali@example.com', DB::table('users')->where('id', $this->user->id)->value('email'));
    }

    /** قاعده‌ی کلاینت و سرور یکی است — وگرنه کاربر فرمِ درست می‌بیند و سرور ردش می‌کند */
    public function test_the_client_rules_mirror_the_server_rules(): void
    {
        $client = (string) file_get_contents(resource_path('js/features/profile/credentialsSchema.ts'));

        $this->assertStringContainsString('USERNAME_PATTERN = '.Username::MEMBER_PATTERN, $client);
        $this->assertStringContainsString('.max('.StrongPassword::MAX.',', $client);
        $this->assertStringContainsString('PASSWORD_MIN = '.StrongPassword::MIN, $client);
        // بازه‌ی ASCII ِ چاپی: `\x21-\x7E` همان `!-~` است
        $this->assertSame('/^[\x21-\x7E]+$/', StrongPassword::PATTERN);
        $this->assertStringContainsString('/^[!-~]*$/', $client);
    }

    /* ── کمکی ─────────────────────────────────────────────────────────────── */

    private function asUser(): static
    {
        return $this->actingAs($this->user->fresh())->withConfirmedPassword();
    }

    private function register(string $username = self::USERNAME, string $password = self::PASSWORD): TestResponse
    {
        return $this->asUser()->putJson('/api/v1/profile/credentials', ['username' => $username, 'password' => $password]);
    }

    private function enable(): void
    {
        $this->register()->assertOk();
        $this->guest();
    }

    private function guest(): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
    }

    private function attempt(string $username = self::USERNAME, string $password = self::PASSWORD): TestResponse
    {
        return $this->postJson('/api/v1/login', ['identifier_type' => 'username', 'username' => $username, 'password' => $password]);
    }
}
