<?php

namespace App\Services\Charge;

use App\Enums\ComplexType;
use App\Enums\SplitMethod;
use App\Models\Unit;
use App\Support\Information\InformationForms;
use App\Support\Jalali;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * تقسیمِ مبلغِ کلِ قبض بین واحدها (۱۶/۸؛ سندِ «مدیر»، مالی ۱) — مدیر فقط مبلغِ کل را می‌نویسد.
 *
 * قاعده‌ها:
 *   • مجموعِ سهم‌ها **دقیقاً** مبلغِ کل است: سهم‌ها عددِ صحیح‌اند و باقیمانده‌ی گردکردن یکی‌یکی به بزرگ‌ترین کسرها می‌رسد.
 *   • متراژ، نفرات، موقعیت و نبش از «اطلاعات واحد» می‌آیند. واحدی که آن را ندارد بی‌صدا صفر نمی‌شود: صدور رد می‌شود و
 *     شماره‌ی همان واحدها گفته می‌شود.
 *   • بی دیتابیس و بی اثرِ جانبی؛ پیش‌نمایش و صدور همین یک محاسبه را می‌خوانند.
 */
final class BillSplit
{
    /**
     * @param  Collection<int, Unit>  $units
     * @param  array{coefficients?: array<string, int|float|string>, shares?: array<int, int|float|string>}  $config
     * @return array<int, array{amount: int, basis: string}> شناسه‌ی واحد ← سهم و مبنای آن
     */
    public function shares(int $total, SplitMethod $method, Collection $units, array $config = []): array
    {
        if ($units->isEmpty()) {
            throw ValidationException::withMessages(['unit_ids' => 'حداقل یک واحد انتخاب کنید.']);
        }

        if ($method === SplitMethod::Custom) {
            return $this->custom($total, $units, $config['shares'] ?? []);
        }

        [$weights, $basis] = $this->weights($method, $units, $config['coefficients'] ?? []);
        $amounts = self::distribute($total, $weights);

        if (min($amounts) < 1) {
            throw ValidationException::withMessages(['total_amount' => 'مبلغ کل برای این تعداد واحد کم است.']);
        }

        $shares = [];
        foreach ($amounts as $id => $amount) {
            $shares[$id] = ['amount' => $amount, 'basis' => $basis[$id]];
        }

        return $shares;
    }

    /**
     * بزرگ‌ترین باقیمانده: وزن‌ها عددِ صحیح‌اند تا هیچ خطای ممیزِ شناوری واردِ پول نشود.
     *
     * @param  array<int, int>  $weights
     * @return array<int, int>
     */
    public static function distribute(int $total, array $weights): array
    {
        $sum = array_sum($weights);
        $amounts = $rest = [];

        foreach ($weights as $id => $weight) {
            // خارج‌قسمت جدا ضرب می‌شود تا مبلغِ بزرگ × متراژ از عددِ ۶۴ بیتی بیرون نزند
            $product = ($total % $sum) * $weight;
            $amounts[$id] = intdiv($total, $sum) * $weight + intdiv($product, $sum);
            $rest[$id] = $product % $sum;
        }

        // ترتیبِ پایدار: کسرِ بزرگ‌تر، و در تساوی واحدِ جلوتر
        arsort($rest);

        foreach (array_slice(array_keys($rest), 0, $total - array_sum($amounts)) as $id) {
            $amounts[$id]++;
        }

        return $amounts;
    }

    /** @return list<array{value: string, label: string}> گزینه‌های فرمِ «اطلاعات واحد» که ضریب می‌گیرند */
    public static function coefficientOptions(SplitMethod $method): array
    {
        $field = collect(InformationForms::unit(ComplexType::Commercial))->firstWhere('name', self::field($method));

        return collect($field['options'] ?? [])->map(fn (string $label, int|string $value) => ['value' => (string) $value, 'label' => $label])->values()->all();
    }

    private static function field(SplitMethod $method): string
    {
        return $method === SplitMethod::Corners ? 'corners_count' : 'position';
    }

    /**
     * @param  Collection<int, Unit>  $units
     * @param  array<string, int|float|string>  $coefficients
     * @return array{0: array<int, int>, 1: array<int, string>}
     */
    private function weights(SplitMethod $method, Collection $units, array $coefficients): array
    {
        $weights = $basis = $missing = [];
        $labels = $method->usesCoefficients() ? array_column(self::coefficientOptions($method), 'label', 'value') : [];

        foreach ($units as $unit) {
            $option = $method->usesCoefficients() ? (string) ($unit->details[self::field($method)] ?? '') : '';
            $weight = match ($method) {
                SplitMethod::Area => (int) round((float) $unit->area * 100),
                SplitMethod::Persons => (int) $unit->residents_count,
                SplitMethod::Position, SplitMethod::Corners => isset($labels[$option]) ? $this->coefficient($coefficients, $option, $labels[$option]) : 0,
                default => 1,
            };

            if ($weight < 1) {
                $missing[] = Jalali::digits($unit->unit_number);
            }
            $weights[$unit->id] = $weight;
            $basis[$unit->id] = match ($method) {
                SplitMethod::Area => Jalali::digits(rtrim(rtrim((string) $unit->area, '0'), '.')).' متر',
                SplitMethod::Persons => Jalali::digits((int) $unit->residents_count).' نفر',
                SplitMethod::Position, SplitMethod::Corners => ($labels[$option] ?? '—').' × '.Jalali::digits((string) ($coefficients[$option] ?? '—')),
                default => 'مساوی',
            };
        }

        if ($missing !== []) {
            $what = match ($method) {
                SplitMethod::Area => 'متراژ',
                SplitMethod::Persons => 'تعداد ساکنان',
                SplitMethod::Position => 'موقعیت',
                default => 'تعداد نبش',
            };
            throw ValidationException::withMessages(['split_method' => $what.' این واحدها در «اطلاعات واحد» ثبت نشده است: '.self::unitList($missing).'. از «ساکنین»، «نمای کلی» تکمیل کنید یا روش دیگری انتخاب کنید.']);
        }

        return [$weights, $basis];
    }

    /** @param  list<string>  $numbers */
    public static function unitList(array $numbers): string
    {
        $more = count($numbers) - 20;

        return implode('، ', array_slice($numbers, 0, 20)).($more > 0 ? ' و '.Jalali::digits($more).' واحد دیگر' : '');
    }

    /** @param  array<string, int|float|string>  $coefficients */
    private function coefficient(array $coefficients, string $option, string $label): int
    {
        $value = $coefficients[$option] ?? null;

        if (! is_numeric($value) || (float) $value < 0.01 || (float) $value > 100) {
            throw ValidationException::withMessages(['coefficients.'.$option => "ضریب «{$label}» را بنویسید (بزرگ‌تر از صفر تا ۱۰۰)."]);
        }

        return (int) round((float) $value * 100);
    }

    /**
     * @param  Collection<int, Unit>  $units
     * @param  array<int, int|float|string>  $given
     * @return array<int, array{amount: int, basis: string}>
     */
    private function custom(int $total, Collection $units, array $given): array
    {
        $shares = [];
        foreach ($units as $unit) {
            $amount = $given[$unit->id] ?? null;
            if (! is_numeric($amount) || (int) $amount < 1) {
                throw ValidationException::withMessages(['shares.'.$unit->id => 'سهم واحد '.Jalali::digits($unit->unit_number).' را بنویسید.']);
            }
            $shares[$unit->id] = ['amount' => (int) $amount, 'basis' => 'دلخواه'];
        }

        $sum = array_sum(array_column($shares, 'amount'));
        if ($sum !== $total) {
            throw ValidationException::withMessages(['shares' => 'جمع سهم‌ها '.Jalali::digits(number_format($sum)).' است و باید برابر مبلغ کل ('.Jalali::digits(number_format($total)).') باشد.']);
        }

        return $shares;
    }
}
