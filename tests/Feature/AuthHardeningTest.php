<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\TrustedDevice;
use App\Models\User;
use App\Services\Auth\TrustedDeviceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * سخت‌سازی احراز هویت (R18).
 *
 * تمرکز روی چیزهایی است که «کار می‌کنند» ولی در لحظه‌ی بد کوتاه می‌آیند:
 * تغییرِ رمزی که مهاجم را بیرون نمی‌کند، و پنجره‌ی اعتمادی که هیچ‌وقت
 * آزموده نشده بود.
 */
class AuthHardeningTest extends TestCase
{
    use RefreshDatabase;

    private Complex $complex;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->complex = Complex::factory()->create();
        $this->user = User::create([
            'complex_id' => $this->complex->id,
            // نامِ متمایز: «ساکن» زیررشته‌ی نامِ برند («ساکنا») است و تستِ نشت را بی‌معنا می‌کرد
            'name' => 'بهرام‌زاده‌فرد',
            'phone' => '09120000010',
            'role' => UserRole::Owner,
            'password' => Hash::make('secret123'),
            'is_active' => true,
        ]);
    }

    /* ── تغییر رمز باید اعتماد را باطل کند ──────────────────────────────── */

    /**
     * رایج‌ترین واکنش به «رمزم لو رفته» تغییر رمز است — از ۲۰۲۶-۱۰-۳۰ فقط برای حسابِ رمزدار (مدیرِ سامانه و حسابِ نمونه).
     * اگر آن کار دستگاه‌های مورداعتماد را باطل نکند، مهاجمی که کوکی دارد تا ۱۰ روز واردشده می‌ماند.
     */
    public function test_changing_the_password_revokes_every_trusted_device(): void
    {
        $admin = $this->passwordAccount();
        TrustedDevice::create([
            'user_id' => $admin->id,
            'token_hash' => hash('sha256', Str::random(48)),
            'expires_at' => now()->addDays(10),
        ]);

        $this->actingAs($admin)
            ->putJson('/api/v1/profile/password', [
                'current_password' => 'secret123',
                'password' => 'brandnew123',
                'password_confirmation' => 'brandnew123',
            ])
            ->assertOk();

        $this->assertSame(0, TrustedDevice::count());
    }

    /**
     * کاربرِ سایت رمز ندارد؛ واکنشِ او به «دستگاهم دستِ کسِ دیگری است» حذفِ همان دستگاه از «امنیت» است — و پس از آن همان
     * کوکی دیگر گامِ کد را رد نمی‌کند (اثباتِ رفتاری، نه فقط شمارشِ ردیف‌ها).
     */
    public function test_a_revoked_device_can_no_longer_skip_the_code(): void
    {
        $plain = 'k'.Str::random(47);
        $device = TrustedDevice::create([
            'user_id' => $this->user->id,
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addDays(10),
        ]);
        $cookie = $device->id.':'.$plain;

        $this->actingAs($this->user)->withConfirmedPassword()->deleteJson("/api/v1/profile/devices/{$device->id}")->assertOk();
        $this->app['auth']->forgetGuards();

        $this->loginWithDevice($cookie)
            ->assertOk()
            ->assertJsonPath('otpRequired', true);
    }

    public function test_a_wrong_current_password_changes_nothing(): void
    {
        $admin = $this->passwordAccount();
        TrustedDevice::create([
            'user_id' => $admin->id,
            'token_hash' => hash('sha256', Str::random(48)),
            'expires_at' => now()->addDays(10),
        ]);

        $this->actingAs($admin)
            ->putJson('/api/v1/profile/password', [
                'current_password' => 'wrong-one',
                'password' => 'brandnew123',
                'password_confirmation' => 'brandnew123',
            ])
            ->assertStatus(422);

        // نه رمز عوض شد نه دستگاهی باطل — شکست نباید عوارض جانبی داشته باشد
        $this->assertSame(1, TrustedDevice::count());
        $this->assertTrue(Hash::check('secret123', $admin->fresh()->password));
    }

    /** کاربرِ سایت (بی رمز) اصلاً مسیرِ تغییرِ رمز ندارد */
    public function test_a_site_user_cannot_set_a_password(): void
    {
        $this->actingAs($this->user)->putJson('/api/v1/profile/password', [
            'current_password' => 'secret123', 'password' => 'brandnew123', 'password_confirmation' => 'brandnew123',
        ])->assertForbidden();
    }

    private function passwordAccount(): User
    {
        return User::create([
            'name' => 'مدیرِ سامانه', 'phone' => '09120000011', 'role' => UserRole::SuperAdmin,
            'password' => Hash::make('secret123'), 'is_active' => true,
        ]);
    }

    /* ── پنجره‌ی ۱۰ روزه ────────────────────────────────────────────────── */

    /**
     * «۱۰ روز بدون ورود دوباره» تا امروز فقط ادعا بود.
     *
     * تستِ قبلی می‌سنجید که `expires_at` حدودِ ۱۰ روز بعد است، ولی هیچ‌وقت
     * جلو نمی‌رفت تا ببیند در روزِ نهم واقعاً کار می‌کند و در یازدهم نه.
     */
    public function test_the_device_still_skips_the_code_on_day_nine(): void
    {
        $cookie = $this->issueDeviceCookie();

        $this->travel(9)->days();

        $this->loginWithDevice($cookie)
            ->assertOk()
            ->assertJsonPath('user.phone', '09120000010');
    }

    public function test_the_device_stops_skipping_after_day_eleven(): void
    {
        $cookie = $this->issueDeviceCookie();

        $this->travel(11)->days();

        $this->loginWithDevice($cookie)
            ->assertOk()
            ->assertJsonPath('otpRequired', true);
    }

    /**
     * استفاده‌ی مکرر نباید پنجره را تمدید کند.
     *
     * وگرنه «۱۰ روز» عملاً می‌شد «برای همیشه، تا وقتی هر ده روز یک بار سر
     * بزنی» — که تعهدِ متفاوتی است.
     */
    public function test_using_the_device_does_not_extend_the_window(): void
    {
        $cookie = $this->issueDeviceCookie();
        $expiry = TrustedDevice::first()->expires_at;

        $this->travel(5)->days();
        $this->loginWithDevice($cookie)->assertOk();

        $this->assertEquals($expiry, TrustedDevice::first()->fresh()->expires_at);
    }

    /* ── ورودِ مستقیم به داشبورد ────────────────────────────────────────── */

    /**
     * کاربرِ واردشده‌ای که آدرسِ داشبورد را مستقیم می‌زند نباید به صفحه‌ی
     * ورود پرت شود (فنی-55a).
     */
    public function test_a_signed_in_user_can_open_the_dashboard_url_directly(): void
    {
        $this->actingAs($this->user)->get('/dashboard')->assertOk();
    }

    public function test_a_trusted_device_alone_authenticates_without_a_session(): void
    {
        /*
         * هیچ نشستی وجود ندارد — فقط کوکیِ دستگاه. این همان معنای عملیِ
         * «۱۰ روز بدون ورود دوباره» است: میان‌افزار پیش از رسیدن به کنترلر
         * کاربر را وارد می‌کند.
         */
        $cookie = $this->issueDeviceCookie();

        $this->callWithDevice('GET', '/api/v1/me', [], $cookie)
            ->assertOk()
            ->assertJsonPath('user.phone', '09120000010');
    }

    /* ── وضعیتِ بازدیدکننده روی صفحاتِ عمومی ────────────────────────────── */

    public function test_a_guest_page_carries_no_viewer_tag(): void
    {
        /*
         * نبودنِ تگ برای مهمان یعنی پاسخ بایت‌به‌بایت همان چیزی است که قبلاً
         * بود، پس کش‌پذیریِ صفحه‌ی فرود دست‌نخورده می‌ماند.
         */
        $this->get('/')->assertOk()->assertDontSee('viewer-state');
    }

    public function test_a_signed_in_visitor_gets_the_viewer_tag(): void
    {
        $this->actingAs($this->user)->get('/')->assertOk()->assertSee('viewer-state');
    }

    public function test_the_viewer_tag_leaks_no_personal_data(): void
    {
        /*
         * فقط یک بولین. اگر روزی CDN جلوی صفحه بنشیند، بدترین حالت این است که
         * مهمانی دکمه‌ی «داشبورد» ببیند — نه اینکه نام و شماره‌ی کسی را.
         */
        $html = $this->actingAs($this->user)->get('/')->getContent();

        $this->assertStringNotContainsString('09120000010', $html);
        $this->assertStringNotContainsString('بهرام‌زاده‌فرد', $html);
    }

    /* ── سیاستِ رمز ─────────────────────────────────────────────────────── */

    /**
     * 🔴 مرحلهٔ ۹ · فاز ۶: ادمینِ کل دیگر **رمزِ مدیر را تعیین نمی‌کند**.
     *
     * تا R18 اینجا سیاستِ رمز سنجیده می‌شد (پیش از آن `min:6`). حالا اصلاً
     * رمزی پذیرفته نمی‌شود — نه ضعیف و نه قوی: مدیر با دعوتِ امن می‌آید و رمزش
     * را خودش هنگامِ ثبت‌نام با OTP می‌گذارد. قوی‌ترین رمزی که کسِ دیگری
     * انتخاب کرده باشد، رمزِ کسِ دیگری است.
     */
    public function test_a_complex_admin_password_is_never_accepted(): void
    {
        foreach (['123456', 'goodpass99'] as $password) {
            $this->actingAs($this->superAdmin())
                ->postJson('/api/v1/system/complexes', [
                    'name' => 'مجتمع نو',
                    'type' => 'residential',
                    'admin_name' => 'مدیر',
                    'admin_phone' => '09121112233',
                    'admin_password' => $password,
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['admin_password', 'admin_name']);
        }

        $this->assertDatabaseMissing('users', ['phone' => '09121112233']);
        $this->assertDatabaseMissing('complexes', ['name' => 'مجتمع نو']);
    }

    /* ── ایمیل: فقط ایمیلِ تأییدشده، و فقط از درِ خودش ─────────────────────────────── */

    /**
     * تا ۱۶/۳ ایمیل اصلاً عاملِ ورود نبود و این آزمون همین را قفل می‌کرد، با این قرار که «اگر کسی ایمیل را به ورود وصل کند،
     * همین‌جا می‌شکند و آن‌وقت تأییدِ ایمیل لازم می‌شود». کارفرما در مرحلهٔ ۱۶ «ورود با ایمیل» را خواست؛ پس قاعده‌ی تازه:
     * ایمیل فقط وقتی راهِ ورود است که با کد **تأیید** شده باشد، و فقط از `login/email` (سناریوها: `EmailLoginTest`).
     */
    public function test_only_a_verified_email_is_an_authentication_factor(): void
    {
        $authSource = File::get(app_path('Http/Controllers/Api/AuthController.php'));

        $this->assertSame(1, substr_count($authSource, "where('email'"), 'جست‌وجوی حساب با ایمیل فقط در یک درِ ورود');
        $this->assertStringNotContainsString('Auth::attempt', $authSource);

        // همان ایمیل و رمزِ درست، بی تأیید: نه
        $this->user->forceFill(['email' => 'someone@example.com', 'email_verified_at' => null, 'password' => Hash::make('Sakena#2026')])->save();
        $this->assertFalse($this->user->hasEmailLogin());
        $this->postJson('/api/login/email', ['email' => 'someone@example.com', 'password' => 'Sakena#2026'])->assertStatus(422);
    }

    public function test_the_phone_door_does_not_accept_an_email(): void
    {
        $this->user->update(['email' => 'someone@example.com']);

        // اثباتِ رفتاری: ایمیل به‌جای شماره پذیرفته نمی‌شود
        $this->postJson('/api/login', [
            'phone' => 'someone@example.com',
            'password' => 'secret123',
        ])->assertStatus(422);
    }

    /* ── سقفِ روزانه‌ی پیامک ────────────────────────────────────────────── */

    public function test_the_otp_request_limiter_has_a_daily_ceiling(): void
    {
        /*
         * ۳ پیامک در هر ۱۰ دقیقه یعنی ۴۳۲ در شبانه‌روز برای یک شماره، و هر
         * کدام پول واقعی است. پنجره‌ی کوتاه «تندی» را می‌گیرد نه «مجموع» را.
         */
        $source = File::get(app_path('Providers/AppServiceProvider.php'));

        $this->assertStringContainsString('perDay', $source, 'محدودکننده‌ی OTP باید سقف روزانه داشته باشد');
    }

    /* ── کمکی ──────────────────────────────────────────────────────────── */

    /**
     * کوکیِ دستگاه باید **خام** فرستاده شود.
     *
     * این کوکی از رمزنگاریِ کوکی‌ها مستثناست، پس `withCookie` (که مقدارِ
     * رمزشده انتظار دارد) اینجا کار نمی‌کند و بی‌صدا نادیده گرفته می‌شود —
     * که یعنی تست سبز می‌ماند بی‌آنکه چیزی را سنجیده باشد.
     */
    private function callWithDevice(string $method, string $uri, array $body, string $cookie): TestResponse
    {
        return $this->call(
            $method, $uri, [],
            [TrustedDeviceService::COOKIE => $cookie],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            $body ? json_encode($body) : null,
        );
    }

    private function loginWithDevice(string $cookie): TestResponse
    {
        return $this->callWithDevice('POST', '/api/login', ['phone' => '09120000010'], $cookie);
    }

    private function issueDeviceCookie(): string
    {
        $plain = 'd'.Str::random(47);
        $device = TrustedDevice::create([
            'user_id' => $this->user->id,
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addDays(10),
        ]);

        return $device->id.':'.$plain;
    }

    private function superAdmin(): User
    {
        return User::factory()->create([
            'role' => UserRole::SuperAdmin,
            'complex_id' => $this->complex->id,
            'is_active' => true,
        ]);
    }
}
