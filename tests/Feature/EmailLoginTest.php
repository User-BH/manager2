<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Mail\EmailCodeMail;
use App\Models\AuditLog;
use App\Models\Complex;
use App\Models\EmailCode;
use App\Models\EmailLoginRequest;
use App\Models\LoginEvent;
use App\Models\User;
use App\Services\Auth\EmailCodes;
use App\Services\Auth\OtpService;
use App\Support\EmailAddress;
use App\Support\StrongPassword;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * «ورود با ایمیل» (سندهای «فرم های ورود و ثبت نام» و «اطلاعات کاربری»؛ مرحلهٔ ۱۶ · فاز ۴): ثبتِ ایمیل و رمز با کدِ همان
 * ایمیل، ورود با ایمیل + رمز ← کدِ ایمیلی، و سناریوهای سوءاستفاده — شمارشِ حساب، کدِ مقصودِ دیگر، ربودنِ ایمیل، نشستِ
 * دزدیده.
 */
class EmailLoginTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'ali@example.com';

    private const PASSWORD = 'Sakena#2026';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->user = User::factory()->create([
            'complex_id' => Complex::factory()->create()->id, 'role' => UserRole::Owner, 'is_active' => true,
            'phone' => '09125550001', 'email' => null, 'email_verified_at' => null,
        ]);
    }

    protected function tearDown(): void
    {
        // `TrustHosts` در محیطِ «production» ِ یک آزمون فهرست را روی خودِ کلاس می‌گذارد و به آزمون‌های بعدی نشت می‌کند
        Request::setTrustedHosts([]);

        parent::tearDown();
    }

    /* ── ثبت در «اطلاعات کاربری» ──────────────────────────────────────────── */

    public function test_the_email_and_password_are_saved_only_after_the_emailed_code(): void
    {
        $oldHash = $this->user->password;

        $code = $this->register()->assertOk()->json('devCode');

        $fresh = $this->user->fresh();
        $this->assertNull($fresh->email);
        $this->assertSame($oldHash, $fresh->password);
        Mail::assertSent(EmailCodeMail::class, fn (EmailCodeMail $m) => $m->hasTo(self::EMAIL) && $m->code === $code && $m->purpose === EmailCodes::REGISTER);

        $this->asUser()->postJson('/api/v1/profile/email-login/verify', ['code' => $code])
            ->assertOk()->assertJsonPath('email', self::EMAIL);

        $fresh = $this->user->fresh();
        $this->assertTrue($fresh->hasEmailLogin());
        $this->assertTrue(Hash::check(self::PASSWORD, $fresh->password));
        $this->assertSame(0, EmailLoginRequest::count());
        $this->assertSame(1, $fresh->notifications()->where('data->type', 'account.email_login_changed')->count());

        // حسابرسی ایمیلِ کامل، رمز یا کد ندارد
        $audit = AuditLog::where('action', 'account.email_login_changed')->sole();
        $this->assertStringNotContainsString(self::EMAIL, (string) json_encode($audit->toArray()));
        $this->assertStringContainsString('al***@example.com', (string) json_encode($audit->toArray(), JSON_UNESCAPED_SLASHES));
    }

    public function test_a_later_change_runs_the_same_confirmation_and_retires_the_old_password(): void
    {
        $this->enable();
        $this->travel(2)->minutes();

        $code = $this->register('new@example.com', 'Another#77x')->assertOk()->json('devCode');
        $this->assertSame(self::EMAIL, $this->user->fresh()->email, 'پیش از کد عوض شد');
        $this->asUser()->postJson('/api/v1/profile/email-login/verify', ['code' => $code])->assertOk();

        $this->guest();
        $this->attempt(self::EMAIL, self::PASSWORD)->assertStatus(422);
        $this->attempt('new@example.com', self::PASSWORD)->assertStatus(422);
        $this->attempt('new@example.com', 'Another#77x')->assertOk();
    }

    /** نشستِ دزدیده بی تأییدِ دوباره راهِ ورودِ ماندگار نمی‌سازد */
    public function test_registering_an_email_needs_a_recent_confirmation(): void
    {
        $this->actingAs($this->user)->withSession([])->postJson('/api/v1/profile/email-login', ['email' => self::EMAIL, 'password' => self::PASSWORD])
            ->assertStatus(403)->assertJsonPath('code', 'auth.reauth_required');
        Mail::assertNothingSent();
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function badInput(): array
    {
        return [
            'ایمیلِ بی دامنه' => [['email' => 'ali@example'], 'email'],
            'ایمیلِ فارسی' => [['email' => 'علی@example.com'], 'email'],
            'ایمیلِ خالی' => [['email' => ''], 'email'],
            'رمزِ کوتاه' => [['password' => 'Sa#2026'], 'password'],
            'بی حرفِ بزرگ' => [['password' => 'sakena#2026'], 'password'],
            'بی حرفِ کوچک' => [['password' => 'SAKENA#2026'], 'password'],
            'بی رقم' => [['password' => 'Sakena#Sakena'], 'password'],
            'بی نماد' => [['password' => 'Sakena2026'], 'password'],
            'رمز با حرفِ فارسی' => [['password' => 'Sakena#2026رمز'], 'password'],
            'رمزِ بلندتر از bcrypt' => [['password' => 'Aa1#'.str_repeat('x', 69)], 'password'],
            'شناسه‌ی حسابِ دیگر' => [['user_id' => 1], 'user_id'],
        ];
    }

    /** @param  array<string, mixed>  $bad */
    #[DataProvider('badInput')]
    public function test_weak_or_invalid_input_never_reaches_the_mailer(array $bad, string $field): void
    {
        $this->asUser()->postJson('/api/v1/profile/email-login', ['email' => self::EMAIL, 'password' => self::PASSWORD, ...$bad])
            ->assertStatus(422)->assertJsonValidationErrors($field);
        Mail::assertNothingSent();
    }

    /** پاسخ نمی‌گوید ایمیل مالِ کیست؛ کدی هم نمی‌رود و با هیچ کدی گرفته نمی‌شود */
    public function test_another_accounts_verified_email_cannot_be_taken_and_is_not_revealed(): void
    {
        $owner = User::factory()->create(['email' => self::EMAIL, 'email_verified_at' => now()]);

        $taken = $this->register()->assertOk();
        $free = $this->register('free@example.com')->assertOk();
        $this->assertSame($free->json('message'), $taken->json('message'));
        $this->assertNull($taken->json('devCode'));
        Mail::assertNotSent(EmailCodeMail::class, fn (EmailCodeMail $m) => $m->hasTo(self::EMAIL));

        // حتی با کدِ درست (مثلاً ایمیل پس از گامِ اول مالِ دیگری شد)
        $code = $this->register('late@example.com')->assertOk()->json('devCode');
        $owner->forceFill(['email' => 'late@example.com'])->save();
        $this->asUser()->postJson('/api/v1/profile/email-login/verify', ['code' => $code])
            ->assertStatus(422)->assertJsonPath('code', 'email_login.unavailable');
        $this->assertNull($this->user->fresh()->email);
        $this->assertSame('late@example.com', $owner->fresh()->email);
    }

    /** ایمیلی که کسی بی تأیید نوشته بود مالکیت نمی‌سازد؛ صاحبِ صندوق آن را می‌گیرد */
    public function test_an_unverified_email_on_another_account_does_not_block_its_real_owner(): void
    {
        $squatter = User::factory()->create(['email' => self::EMAIL, 'email_verified_at' => null]);

        $this->enable();

        $this->assertSame(self::EMAIL, $this->user->fresh()->email);
        $this->assertNull($squatter->fresh()->email);
    }

    public function test_the_code_expires_and_dies_after_five_wrong_tries(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $code = $this->register()->json('devCode');
        $wrong = $code === '111111' ? '222222' : '111111';

        foreach (range(1, EmailCodes::MAX_ATTEMPTS) as $ignored) {
            $this->asUser()->postJson('/api/v1/profile/email-login/verify', ['code' => $wrong])->assertStatus(422);
        }
        $this->asUser()->postJson('/api/v1/profile/email-login/verify', ['code' => $code])->assertStatus(422);

        $this->travel(2)->minutes();
        $code = $this->register()->json('devCode');
        $this->travel(EmailCodes::TTL_SECONDS + 1)->seconds();
        $this->asUser()->postJson('/api/v1/profile/email-login/verify', ['code' => $code])->assertStatus(422);
        $this->assertNull($this->user->fresh()->email);
    }

    /** ع-۱۳: مدیرِ سامانه و حسابِ نمونه با ایمیل وارد نمی‌شوند و راهش را هم ثبت نمی‌کنند */
    public function test_password_accounts_have_no_email_login(): void
    {
        $admin = User::factory()->create(['role' => UserRole::SuperAdmin, 'complex_id' => null, 'is_active' => true, 'email' => 'admin@example.com', 'email_verified_at' => now(), 'password' => Hash::make(self::PASSWORD)]);
        $demo = User::factory()->create(['is_active' => true, 'email' => 'demo@example.com', 'email_verified_at' => now(), 'password' => Hash::make(self::PASSWORD)]);
        $demo->forceFill(['is_demo' => true])->save();

        foreach ([$admin, $demo] as $account) {
            $this->assertFalse($account->hasEmailLogin());
            $this->guest();
            $this->attempt($account->email, self::PASSWORD)->assertStatus(422);
        }
        $this->actingAs($admin)->withConfirmedPassword()->postJson('/api/v1/profile/email-login', ['email' => self::EMAIL, 'password' => self::PASSWORD])->assertForbidden();
        Mail::assertNothingSent();
    }

    /* ── ورود ─────────────────────────────────────────────────────────────── */

    public function test_the_right_email_and_password_send_a_code_and_the_code_signs_in(): void
    {
        $this->enable();
        $this->guest();

        // حروفِ بزرگ و فاصله همان ایمیل است
        $step = $this->attempt(' Ali@Example.com ', self::PASSWORD)->assertOk()
            ->assertJsonPath('otpRequired', true)->assertJsonPath('email', self::EMAIL)
            ->assertJsonPath('expiresInSeconds', 300)->assertJsonPath('resendInSeconds', 60);
        $this->assertGuest();
        Mail::assertSent(EmailCodeMail::class, fn (EmailCodeMail $m) => $m->purpose === EmailCodes::LOGIN && $m->code === $step->json('dev_code'));

        $this->postJson('/api/v1/login/verify', ['code' => $step->json('dev_code')])->assertOk()
            ->assertJsonPath('user.id', $this->user->id)->assertJsonPath('user.emailLogin', true);
        $this->assertAuthenticatedAs($this->user);
        $this->assertSame(1, LoginEvent::where('user_id', $this->user->id)->where('event', LoginEvent::SUCCESS)->count());
    }

    /** پیامِ «نیست»، «رمز غلط»، «تأییدنشده» و «غیرفعال» یکی است و هیچ‌کدام ایمیلی نمی‌فرستد */
    public function test_every_failure_reads_the_same_and_sends_nothing(): void
    {
        $this->enable();
        User::factory()->create(['email' => 'unverified@example.com', 'email_verified_at' => null, 'is_active' => true, 'password' => Hash::make(self::PASSWORD)]);
        User::factory()->create(['email' => 'off@example.com', 'email_verified_at' => now(), 'is_active' => false, 'password' => Hash::make(self::PASSWORD)]);
        Mail::fake();
        $this->guest();

        $messages = [];
        foreach ([[self::EMAIL, 'Wrong#2026'], ['nobody@example.com', self::PASSWORD], ['unverified@example.com', self::PASSWORD], ['off@example.com', self::PASSWORD]] as [$email, $password]) {
            $messages[] = $this->attempt($email, $password)->assertStatus(422)->json('errors.email.0');
        }
        $this->assertSame(['ایمیل یا رمز عبور نادرست است.'], array_values(array_unique($messages)));
        Mail::assertNothingSent();
        $this->assertSame(1, LoginEvent::where('user_id', $this->user->id)->where('event', LoginEvent::FAILED_PASSWORD)->count());
    }

    /** رمزِ درست به‌تنهایی ورود نیست، و کدِ یک مقصود یا یک کانال در دیگری کار نمی‌کند */
    public function test_codes_do_not_cross_purposes_or_channels(): void
    {
        $this->enable();
        $this->travel(2)->minutes();
        $register = $this->register('other@example.com')->json('devCode');
        $this->guest();

        $login = $this->attempt()->assertOk()->json('dev_code');
        if ($register !== $login) {
            $this->postJson('/api/v1/login/verify', ['code' => $register])->assertStatus(422);
        }
        $sms = app(OtpService::class)->request((string) $this->user->phone)['dev_code'];
        if ($sms !== $login) {
            $this->postJson('/api/v1/login/verify', ['code' => $sms])->assertStatus(422);
        }
        $this->assertGuest();
        $this->postJson('/api/v1/login/verify', ['code' => $login])->assertOk();

        // همان کد دوباره نه
        $this->guest();
        $this->postJson('/api/v1/login/verify', ['code' => $login])->assertStatus(422);
    }

    public function test_resend_keeps_the_minute_gap_and_retires_the_previous_code(): void
    {
        $this->enable();
        $this->guest();
        $first = $this->attempt()->json('dev_code');

        $this->postJson('/api/v1/login/resend')->assertStatus(422)->assertJsonPath('errors.code.0', 'برای ارسال مجدد کد کمی صبر کنید.');
        $this->travel(EmailCodes::RESEND_COOLDOWN + 1)->seconds();
        $second = $this->postJson('/api/v1/login/resend')->assertOk()->json('dev_code');

        if ($first !== $second) {
            $this->postJson('/api/v1/login/verify', ['code' => $first])->assertStatus(422);
        }
        $this->postJson('/api/v1/login/verify', ['code' => $second])->assertOk();
    }

    public function test_the_second_step_dies_when_the_account_changes_or_time_runs_out(): void
    {
        $this->enable();
        $this->guest();
        $code = $this->attempt()->json('dev_code');
        $this->user->fresh()->forceFill(['is_active' => false])->save();
        $this->postJson('/api/v1/login/verify', ['code' => $code])->assertStatus(422);
        $this->assertGuest();

        $this->user->fresh()->forceFill(['is_active' => true])->save();
        $this->travel(2)->minutes();
        $this->attempt()->assertOk();
        $this->travel(16)->minutes();
        $this->postJson('/api/v1/login/resend')->assertStatus(422)
            ->assertJsonPath('errors.code.0', 'مهلت ورود تمام شده است. ایمیل و رمز را دوباره وارد کنید.');
    }

    public function test_guessing_is_throttled_per_email_across_addresses(): void
    {
        $this->enable();
        $this->guest();
        foreach (range(1, 30) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])->attempt(self::EMAIL, 'Wrong#2026')->assertStatus(422);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])->attempt()->assertStatus(429);

        // ورود با شماره از این سقف جداست: صاحبِ حساب بیرون نمی‌ماند
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.2'])->signInByPhone('09125550001')->assertOk();
    }

    /** صاحبِ حسابی که شماره‌ی قبلی را ندارد: ورود با ایمیل ← تأییدِ دوباره با رمز ← تغییرِ شماره */
    public function test_someone_without_the_old_phone_can_confirm_with_the_email_password(): void
    {
        $this->enable();

        $this->actingAs($this->user->fresh())->withSession([])->postJson('/api/v1/profile/confirm-password', ['password' => 'Wrong#2026'])->assertStatus(422);
        $this->postJson('/api/v1/profile/confirm-password', ['password' => self::PASSWORD])->assertOk();
        $this->postJson('/api/v1/profile/phone', ['phone' => '09125550099'])->assertOk();
    }

    /** کاربرِ بی «ورود با ایمیل» همچنان با رمز تأیید نمی‌گیرد — رمزش تصادفی و دورریختنی است */
    public function test_an_account_without_email_login_cannot_confirm_with_a_password(): void
    {
        $this->user->forceFill(['password' => Hash::make(self::PASSWORD)])->save();
        $this->actingAs($this->user)->withSession([])->postJson('/api/v1/profile/confirm-password', ['password' => self::PASSWORD])
            ->assertStatus(422)->assertJsonValidationErrors('code');
    }

    /* ── ارسال ────────────────────────────────────────────────────────────── */

    /** روی Production بی سرویسِ ایمیل، کد نه در لاگ می‌نشیند نه کاربر بی‌پایان منتظر می‌ماند */
    public function test_production_without_a_real_mailer_refuses_instead_of_logging_the_code(): void
    {
        $this->enable();
        $this->guest();
        EmailCode::query()->delete();
        config(['mail.default' => 'log']);
        $this->app['env'] = 'production';
        // بیرون از محیطِ آزمون CSRF فعال می‌شود؛ موضوعِ این آزمون نیست
        $this->withoutMiddleware(PreventRequestForgery::class);

        try {
            $this->attempt()->assertStatus(422)->assertJsonPath('errors.email.0', EmailCodes::NOT_CONFIGURED);
            config(['mail.default' => 'smtp']);
            $this->assertNull($this->attempt()->assertOk()->json('dev_code'), '🔴 کد از API ِ Production بیرون رفت');
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    public function test_a_failed_delivery_is_reported_and_does_not_start_the_cooldown(): void
    {
        $this->enable();
        $this->guest();
        EmailCode::query()->delete();
        Mail::shouldReceive('to->send')->once()->andThrow(new RuntimeException('smtp down'));

        $this->attempt()->assertStatus(422)->assertJsonPath('errors.email.0', 'ارسال ایمیل ناموفق بود. چند دقیقه‌ی دیگر دوباره تلاش کنید.');
        $this->assertSame(0, EmailCode::count());
    }

    /** سند: «شیک و حرفه‌ای با کدِ ورود» و فایلِ اجرایی ۵۱: «کدِ ورود و زمانِ اعتبار» */
    public function test_the_email_carries_the_code_and_its_validity_and_nothing_external(): void
    {
        $mail = new EmailCodeMail('482913', EmailCodes::LOGIN);

        $mail->assertHasSubject('کد ورود به ساکنا');
        $mail->assertSeeInHtml('482913');
        $mail->assertSeeInHtml('۵ دقیقه');
        $mail->assertSeeInHtml('dir="rtl"', false);
        $mail->assertSeeInText('482913');
        $mail->assertSeeInText('۵ دقیقه');
        // بی تصویر، پیوند و ردیابِ بیرونی
        $this->assertDoesNotMatchRegularExpression('/https?:|<img|<a /i', $mail->render());
    }

    /** قاعده‌ی کلاینت و سرور یکی است: الگوی ایمیل، نویسه‌های مجاز و سقفِ رمز — وگرنه کاربر رمزِ «قوی» می‌بیند و رد می‌شود */
    public function test_the_client_rules_mirror_the_server_rules(): void
    {
        $client = (string) file_get_contents(resource_path('js/features/profile/emailLoginSchema.ts'));

        $this->assertStringContainsString(str_replace('\\-', '-', EmailAddress::PATTERN), $client);
        $this->assertStringContainsString('.max('.EmailAddress::MAX.',', $client);
        $this->assertStringContainsString('.max('.StrongPassword::MAX.',', $client);
        $this->assertStringContainsString('value.length >= '.StrongPassword::MIN, $client);
        // بازه‌ی ASCII ِ چاپی: `\x21-\x7E` همان `!-~` است
        $this->assertSame('/^[\x21-\x7E]+$/', StrongPassword::PATTERN);
        $this->assertStringContainsString('/^[!-~]*$/', $client);
    }

    /* ── کمکی ─────────────────────────────────────────────────────────────── */

    private function asUser(): static
    {
        return $this->actingAs($this->user->fresh())->withConfirmedPassword();
    }

    private function register(string $email = self::EMAIL, string $password = self::PASSWORD): TestResponse
    {
        return $this->asUser()->postJson('/api/v1/profile/email-login', ['email' => $email, 'password' => $password]);
    }

    private function enable(): void
    {
        $code = $this->register()->assertOk()->json('devCode');
        $this->asUser()->postJson('/api/v1/profile/email-login/verify', ['code' => $code])->assertOk();
        $this->assertTrue($this->user->fresh()->hasEmailLogin());
    }

    private function guest(): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
    }

    private function attempt(string $email = self::EMAIL, string $password = self::PASSWORD): TestResponse
    {
        return $this->postJson('/api/v1/login/email', ['email' => $email, 'password' => $password]);
    }
}
