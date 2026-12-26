<?php

namespace App\Services\Completion;

use App\Enums\ComplexType;
use App\Models\Complex;
use App\Models\Unit;
use App\Models\UnitDeclaration;
use App\Models\User;
use App\Support\Information\InformationForms;
use App\Support\NationalId;

/**
 * «اطلاعاتِ لازم تکمیل شده؟» — سمتِ سرور، از خودِ داده (مرحلهٔ ۱۴/۱؛ تصمیمِ د-۵؛ سندِ مدیر ۴.۳ تا ۴.۵ و سندِ واحد ۱۴).
 *
 * نه از شمارِ فیلدهای پرشده در رابط و نه از زمانِ «نخستین ذخیره» (`information_completed_at`): اگر فیلدِ لازم بعداً
 * خالی شود، همین حالا دوباره ناقص است (۴.۳، بندِ آخر). فهرستِ کمبود با نامِ فارسیِ هر فیلد برمی‌گردد تا پیامِ قفل
 * دقیقاً بگوید چه چیزی مانده.
 *
 * فیلدهای لازم:
 *   - شخص (۱۶/۴؛ سندِ «اطلاعات کاربری»): نام، نام خانوادگی، موبایل، تاریخِ تولد و کدِ ملیِ معتبر — شرطِ هر داشبوردی.
 *   - مجتمع و واحد: فیلدهای «لازم» ِ `InformationForms` برای همان نوع (۱۶/۵) — مسکونی و تجاری فهرستِ جدا دارند. «۰» پاسخِ
 *     معتبر است («ندارد»)؛ فقط «پر نشده» کمبود است (سندِ واحد ۱۳.۲: کاربر به واردکردنِ اطلاعاتِ جعلی مجبور نشود).
 *
 * @phpstan-import-type Field from InformationForms
 */
final class CompletionPolicy
{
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
        return $this->missing($this->settled(InformationForms::complex($complex->type), $complex->information_completed_at !== null), fn (string $name): mixed => in_array($name, InformationForms::COMPLEX_COLUMNS, true)
            ? $complex->getAttribute($name)
            : ($complex->details[$name] ?? null));
    }

    /** @return list<string> کمبودِ خودِ ردیفِ واحد؛ مساحت و ساکنِ صفر یعنی «نوشته نشده» */
    public function unitMissing(Unit $unit, ComplexType $type): array
    {
        return $this->missing($this->settled(InformationForms::unit($type), $unit->information_completed_at !== null), function (string $name) use ($unit): mixed {
            $value = in_array($name, InformationForms::UNIT_COLUMNS, true) ? $unit->getAttribute($name) : ($unit->details[$name] ?? null);

            return in_array($name, ['area', 'residents_count'], true) && (float) $value === 0.0 ? null : $value;
        });
    }

    /**
     * کمبودِ «اطلاعات واحد» ِ یک عضو (۱۶/۵)، یا null اگر کامل است.
     *
     * کامل یعنی فرمِ خودش را کامل نوشته، یا مدیر واحدی با اطلاعاتِ کامل به او داده. عضوی که با لینک یا QR آمده هیچ‌کدام را
     * ندارد: باید شماره‌ی واحدش را بنویسد. بیش از یک کوئری فقط وقتی لازم است که ردیفِ واحد کافی نباشد.
     *
     * @return array{unitId: int|null, missing: list<string>, percent: int}|null
     */
    public function memberMissing(User $user, Complex $complex): ?array
    {
        $unit = Unit::withoutGlobalScopes()
            ->join('unit_user', 'unit_user.unit_id', '=', 'units.id')
            ->where('unit_user.complex_id', $complex->id)->where('unit_user.user_id', $user->id)->where('unit_user.is_current', true)
            ->orderBy('units.id')->first('units.*');
        $missing = $unit !== null ? $this->unitMissing($unit, $complex->type) : null;
        if ($missing === []) {
            return null;
        }

        $declaration = UnitDeclaration::withoutGlobalScopes()->where('complex_id', $complex->id)->where('user_id', $user->id)->first();
        $fields = InformationForms::unit($complex->type);
        if ($declaration !== null) {
            // نوشته‌ی ذخیره‌شده در روزِ خودش کامل سنجیده شده است
            $missing = $this->missing($this->settled($fields, $declaration->details !== []), fn (string $name): mixed => $declaration->details[$name] ?? null);
            if ($missing === []) {
                return null;
            }
        }
        $missing ??= ['شماره واحد', 'مالک یا مستأجر', ...array_values(InformationForms::labels($fields, requiredOnly: true))];
        $total = count(InformationForms::labels($fields, requiredOnly: true)) + ($unit === null ? 2 : 0);

        return ['unitId' => $unit?->id, 'missing' => $missing, 'percent' => (int) round(100 * max(0, $total - count($missing)) / $total)];
    }

    /**
     * @param  list<Field>  $fields
     * @param  callable(string): mixed  $value
     * @return list<string>
     */
    private function missing(array $fields, callable $value): array
    {
        $missing = [];
        foreach (InformationForms::labels($fields, requiredOnly: true) as $name => $label) {
            if ($this->blank($value($name))) {
                $missing[] = $label;
            }
        }

        return $missing;
    }

    /**
     * فرمی که پیش‌تر کامل شده به‌خاطرِ فیلدی که بعداً الزامی شد (`REQUIRED_LATER`) ناقص نمی‌شود.
     *
     * @param  list<array<string, mixed>>  $fields
     * @return list<array<string, mixed>>
     */
    private function settled(array $fields, bool $completedBefore): array
    {
        return $completedBefore
            ? array_values(array_filter($fields, fn (array $f): bool => ! in_array($f['name'], InformationForms::REQUIRED_LATER, true)))
            : $fields;
    }

    private function blank(mixed $value): bool
    {
        if ($value instanceof \BackedEnum) {
            return false;
        }

        return $value === null || (is_string($value) && trim($value) === '');
    }
}
