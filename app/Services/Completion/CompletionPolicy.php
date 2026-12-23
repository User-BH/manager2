<?php

namespace App\Services\Completion;

use App\Models\Complex;
use App\Models\Unit;
use App\Models\User;
use App\Support\NationalId;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * «اطلاعاتِ لازم تکمیل شده؟» — سمتِ سرور، از خودِ داده (مرحلهٔ ۱۴/۱؛ تصمیمِ د-۵؛ سندِ مدیر ۴.۳ تا ۴.۵ و سندِ واحد ۱۴).
 *
 * نه از شمارِ فیلدهای پرشده در رابط و نه از زمانِ «نخستین ذخیره» (`information_completed_at`): اگر فیلدِ لازم بعداً
 * خالی شود، همین حالا دوباره ناقص است (۴.۳، بندِ آخر). فهرستِ کمبود با نامِ فارسیِ هر فیلد برمی‌گردد تا پیامِ قفل
 * دقیقاً بگوید چه چیزی مانده.
 *
 * فیلدهای لازم:
 *   - شخص (۱۶/۴؛ سندِ «اطلاعات کاربری»): نام، نام خانوادگی، موبایل، تاریخِ تولد و کدِ ملیِ معتبر — شرطِ هر داشبوردی.
 *   - مجتمع: نام، نوع، استان، شهر، نشانی — بی این‌ها قبض، دعوت و پیامک نشانیِ معتبری ندارند.
 *   - واحد: نوع، تعدادِ اتاق و سرویس، و برای واحدِ مسکونی تعدادِ خواب. «۰» پاسخِ معتبر است («ندارد»)؛ فقط «پر نشده» کمبود
 *     است (سندِ واحد ۱۳.۲: کاربر به واردکردنِ اطلاعاتِ جعلی مجبور نشود).
 */
final class CompletionPolicy
{
    /** @var array<string, string> ستون ← نام */
    public const COMPLEX_REQUIRED = [
        'name' => 'نامِ مجتمع',
        'type' => 'نوعِ مجتمع',
        'province' => 'استان',
        'city' => 'شهر',
        'address' => 'نشانی',
    ];

    /** @var array<string, string> */
    public const UNIT_REQUIRED = [
        'unit_type' => 'نوعِ واحد',
        'rooms_count' => 'تعدادِ اتاق',
        'bathrooms_count' => 'تعدادِ سرویسِ بهداشتی',
    ];

    /** فقط برای واحدِ مسکونی */
    public const UNIT_RESIDENTIAL_REQUIRED = ['bedrooms_count' => 'تعدادِ اتاقِ خواب'];

    /** @var array<string, string> */
    public const PERSONAL_REQUIRED = [
        'first_name' => 'نام',
        'last_name' => 'نام خانوادگی',
        'phone' => 'شماره موبایل',
        'birth_date' => 'تاریخ تولد',
        'national_id' => 'کد ملی',
    ];

    /**
     * نامِ فیلدهای لازمِ مانده‌ی خودِ شخص. کدِ ملیِ نامعتبر (ثبتِ پیش از ۱۶/۴ که رقمِ کنترلی سنجیده نمی‌شد) هم «مانده» است.
     * حسابِ نمونه‌ی Preview ذاتاً شماره ندارد (۱۳/۱) و برای شماره قفل نمی‌شود.
     *
     * @return list<string>
     */
    public function personalMissing(User $user): array
    {
        $missing = [];
        foreach (self::PERSONAL_REQUIRED as $column => $label) {
            $value = $user->getAttribute($column);
            if (($column === 'phone' && $user->is_demo) || (! $this->blank($value) && ($column !== 'national_id' || NationalId::isValid($value)))) {
                continue;
            }
            $missing[] = $label;
        }

        return $missing;
    }

    /** @return list<string> نامِ فیلدهای لازمِ خالیِ مجتمع؛ خالی یعنی کامل */
    public function complexMissing(Complex $complex): array
    {
        $missing = [];
        foreach (self::COMPLEX_REQUIRED as $column => $label) {
            if ($this->blank($complex->getAttribute($column))) {
                $missing[] = $label;
            }
        }

        return $missing;
    }

    /** @return list<string> */
    public function unitMissing(Unit $unit): array
    {
        $required = self::UNIT_REQUIRED + ($unit->unit_type === 'residential' ? self::UNIT_RESIDENTIAL_REQUIRED : []);
        $missing = [];
        foreach ($required as $column => $label) {
            if ($this->blank($unit->getAttribute($column))) {
                $missing[] = $label;
            }
        }

        return $missing;
    }

    /** درصدِ فیلدهای لازمِ پرشده */
    public function unitPercent(Unit $unit): int
    {
        $required = count(self::UNIT_REQUIRED) + ($unit->unit_type === 'residential' ? count(self::UNIT_RESIDENTIAL_REQUIRED) : 0);

        return (int) round(100 * ($required - count($this->unitMissing($unit))) / $required);
    }

    public function unitComplete(Unit $unit): bool
    {
        return $this->unitMissing($unit) === [];
    }

    /**
     * واحدهای فعلیِ این حساب در این مجتمع که هنوز ناقص‌اند (مالک یا مستأجر — هر کدام پر کند برای هر دو کامل است).
     *
     * @return Collection<int, Unit>
     */
    public function incompleteUnitsOf(User $user, int $complexId): Collection
    {
        $ids = DB::table('unit_user')->where('complex_id', $complexId)->where('user_id', $user->id)
            ->where('is_current', true)->pluck('unit_id');

        return Unit::withoutGlobalScopes()->whereIn('id', $ids)->orderBy('id')->get()
            ->reject(fn (Unit $unit) => $this->unitComplete($unit))->values();
    }

    private function blank(mixed $value): bool
    {
        if ($value instanceof \BackedEnum) {
            return false;
        }

        return $value === null || (is_string($value) && trim($value) === '');
    }
}
