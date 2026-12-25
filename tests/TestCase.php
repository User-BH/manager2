<?php

namespace Tests;

use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\Unit;
use App\Models\UnitDeclaration;
use App\Models\User;
use App\Services\Auth\PasswordConfirmation;
use App\Support\SystemSettings;
use Database\Factories\UnitFactory;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        // پیش از ساختِ برنامه: ستونِ ناموجود روی SQLite ِ آزمون هم باید خطا بدهد، نه صفرِ بی‌صدا
        Connection::resolverFor('sqlite', fn (...$arguments) => new StrictSqliteConnection(...$arguments));

        parent::setUp();

        /*
         * پاک‌کردنِ حافظه‌ی ایستا بینِ تست‌ها.
         *
         * `SystemSettings` از R13 تنظیمات را در یک ویژگیِ `static` نگه می‌دارد
         * تا در هر درخواست فقط یک کوئری بزند. ویژگیِ ایستا با ساختِ دوباره‌ی
         * اپلیکیشن پاک **نمی‌شود**، پس بدونِ این خط تنظیماتِ یک تست به تستِ
         * بعدی نشت می‌کرد — و بدتر، نتیجه به ترتیبِ اجرای تست‌ها وابسته می‌شد.
         */
        SystemSettings::forget();

        /*
         * ۱۶/۱: حسابِ آزمون — با کارخانه یا `create` ِ خام — اطلاعاتِ شخصیِ کامل دارد، وگرنه هر داشبورد قفل است
         * (`DashboardLock::PERSONAL`). ⚠️ در `creating`، یعنی **پس از** `User::saving`: نام و نام‌خانوادگی از همان `name`
         * ساخته می‌شوند و `name` ِ آزمون دست نمی‌خورد (حتی تک‌کلمه‌ای). فقط وقتی هیچ‌کدام **نیامده**؛ آزمونِ حسابِ ناقص یا
         * قدیمی یکی را صریحاً null می‌دهد (`PersonNameTest`، `DashboardLockTest`).
         */
        if ($this->personalInfoByDefault) {
            User::creating(function (User $user): void {
                $attributes = $user->getAttributes();
                if (! array_key_exists('first_name', $attributes) && ! array_key_exists('last_name', $attributes)) {
                    $parts = preg_split('/\s+/u', trim((string) $user->name), 2) ?: [];
                    $user->forceFill(['first_name' => ($parts[0] ?? '') ?: 'کاربر', 'last_name' => $parts[1] ?? 'آزمایشی']);
                }
                // ۱۶/۴: تاریخِ تولد و کدِ ملی هم لازم‌اند؛ موبایلِ نیامده یکتا ساخته می‌شود
                if (! array_key_exists('birth_date', $attributes)) {
                    $user->forceFill(['birth_date' => '1990-05-04']);
                }
                if (! array_key_exists('national_id', $attributes)) {
                    $user->forceFill(['national_id' => '0012345679']);
                }
                if (! array_key_exists('phone', $attributes) && ! $user->is_demo) {
                    $user->forceFill(['phone' => sprintf('0998%07d', ++self::$phoneSequence)]);
                }
            });
        }

        /*
         * ۱۴/۱ (د-۵): واحد و مجتمعی که آزمون می‌سازد — با کارخانه یا با `create` ِ خام — اطلاعاتِ لازمِ کامل دارد، همان
         * پیش‌فرضِ `UnitFactory` و `ComplexFactory`. موضوعِ این آزمون‌ها قفلِ تکمیل نیست و بی این، هر ساکنِ آزمون ۴۲۳ می‌گرفت.
         * فقط فیلدِ **نیامده** پر می‌شود؛ آزمونی که قفل را می‌سنجد (`CompletionLockTest`، اطلاعاتِ مجتمع و واحد) فیلد را
         * صریحاً خالی می‌کند یا با `completeByDefault = false` این را خاموش می‌کند.
         */
        if ($this->membersDeclareUnits) {
            ComplexMembership::created(function (ComplexMembership $membership): void {
                if (in_array($membership->role, [UserRole::Owner, UserRole::Tenant], true)) {
                    UnitDeclaration::withoutGlobalScopes()->firstOrCreate(
                        ['complex_id' => $membership->complex_id, 'user_id' => $membership->user_id],
                        ['relation' => $membership->role === UserRole::Owner ? 'owner' : 'tenant', 'unit_number' => '9000',
                            'details' => ['floor' => 1, 'area' => 80, 'rooms_count' => 2, 'block' => '1', ...UnitFactory::COMMERCIAL]],
                    );
                }
            });
        }

        if ($this->completeByDefault) {
            Unit::creating(function (Unit $unit): void {
                if (! $unit->isDirty('unit_type') && ! $unit->isDirty('rooms_count')) {
                    $unit->forceFill(['unit_type' => 'residential', 'rooms_count' => 3, 'bedrooms_count' => 2, 'bathrooms_count' => 1]);
                }
                // ۱۶/۵: مساحت و فیلدهای تجاری هم لازم‌اند
                $unit->forceFill([
                    'area' => $unit->isDirty('area') ? $unit->area : 80,
                    'block' => $unit->isDirty('block') ? $unit->block : '1',
                    'details' => $unit->isDirty('details') ? $unit->details : UnitFactory::COMMERCIAL,
                ]);
            });
            Complex::creating(function (Complex $complex): void {
                $complex->forceFill([
                    'province' => $complex->province ?? 'تهران',
                    'city' => $complex->city ?? 'تهران',
                    'address' => $complex->address ?? 'آدرس آزمون',
                    'details' => $complex->isDirty('details') ? $complex->details : ['building_type' => 'apartment', 'floors_count' => 5, 'blocks_count' => 1],
                ]);
            });
        }
    }

    /** واحد و مجتمعِ آزمون به‌طورِ پیش‌فرض کامل‌اند (۱۴/۱)؛ آزمونِ قفلِ تکمیل خاموشش می‌کند */
    protected bool $completeByDefault = true;

    /**
     * ۱۶/۵: عضوِ بی‌واحد تا نوشتنِ «اطلاعات واحد» قفل است. آزمونی که موضوعش قفل نیست ولی عضوِ بی‌واحد دارد این را روشن
     * می‌کند: فرم نوشته شده و هنوز به واحدی وصل نیست — حالتِ واقعیِ کسی که جایش پر است.
     */
    protected bool $membersDeclareUnits = false;

    /** شماره‌ی یکتای حسابی که آزمونش شماره نداده؛ پیش‌شماره‌ی ۰۹۹۸ در هیچ آزمونی دستی نوشته نشده */
    private static int $phoneSequence = 0;

    /** حسابِ آزمون به‌طورِ پیش‌فرض اطلاعاتِ شخصیِ کامل دارد (۱۶/۱) */
    protected bool $personalInfoByDefault = true;

    /**
     * رمز «همین حالا» تأیید شده است (مرحلهٔ ۵ · فاز ۱۰).
     *
     * ⚠️ فقط برای تست‌هایی که موضوعشان **خودِ** آن عملیات است (بازیابی،
     * پرچم، مدیر) و نه نگهبانِ تأییدِ دوباره. خودِ نگهبان در
     * `ReauthenticationTest` بدونِ این سنجیده می‌شود.
     */
    protected function withConfirmedPassword(): static
    {
        return $this->withSession([PasswordConfirmation::KEY => now()->timestamp]);
    }

    /**
     * ورودِ کاربرِ سایت از همان مسیرِ واقعی (۲۰۲۶-۱۰-۳۰): شماره ← کدِ پیامکی ← ورود. درایورِ `log` در محیطِ آزمون کد را
     * در پاسخِ گامِ اول برمی‌گرداند؛ کدِ دیگری جز کدِ واقعیِ همان درخواست به کار نمی‌رود.
     */
    protected function signInByPhone(string $phone): TestResponse
    {
        $code = $this->postJson('/api/v1/login', ['phone' => $phone])->assertOk()->json('dev_code');
        $this->assertNotNull($code, "برای {$phone} کدی فرستاده نشد.");

        return $this->postJson('/api/v1/login/verify', ['code' => (string) $code]);
    }
}
