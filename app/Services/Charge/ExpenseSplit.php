<?php

namespace App\Services\Charge;

use App\Enums\ChargeRuleType;
use App\Exceptions\DomainException;
use App\Models\Unit;

/**
 * سنجشِ سمتِ سرورِ تقسیمِ یک هزینه بینِ واحدها (۱۴/۲؛ سندِ مدیر ۱۱.۲ تا ۱۱.۶) — پیش از ثبت، نه هنگامِ صدورِ قبض.
 *
 * - واحدهای انتخابی، معاف و سفارشی همه از **همین مجتمع** (دامنه‌ی مستأجر)، بی تکرار.
 * - معاف دلیل دارد و فقط از همین هزینه معاف است.
 * - سفارشی: سهم‌ها نامنفی و جمعشان دقیقاً برابرِ مبلغِ کل — اختلافِ گردکردن بی‌صدا گم نمی‌شود.
 * - متراژ: واحدِ مشمولِ بی متراژِ معتبر خطای مشخص با شماره‌ی واحد، نه صفرِ بی‌صدا.
 *
 * @phpstan-type Split array{target_units: list<int>|null, split_config: array<string, mixed>}
 */
final class ExpenseSplit
{
    /**
     * @param  array<string, mixed>  $data  ورودیِ سنجیده‌ی `StoreExpenseRequest`
     * @return array{target_units: list<int>|null, split_config: array<string, mixed>}
     */
    public function build(array $data, float $amount): array
    {
        $method = ChargeRuleType::tryFrom((string) ($data['split_method'] ?? ''));
        $targets = $this->ids($data['target_units'] ?? [], 'target_units');
        $exempt = collect($data['exempt'] ?? [])->map(fn (array $row) => ['unit_id' => (int) $row['unit_id'], 'reason' => trim((string) $row['reason'])])->values()->all();
        $exemptIds = $this->ids(array_column($exempt, 'unit_id'), 'exempt');

        $config = ['exempt_ground_floor' => true];
        if ($exempt !== []) {
            $config['exempt'] = $exempt;
        }

        $included = Unit::query()->where('is_active', true)
            ->when($targets !== [], fn ($q) => $q->whereIn('id', $targets))
            ->whereNotIn('id', $exemptIds)
            ->get(['id', 'unit_number', 'area']);

        if ($method !== null && $method->isPoolBased() && $included->isEmpty()) {
            throw DomainException::invalid('هیچ واحدی مشمولِ این هزینه نمانده است.', 'expense.no_units', ['target_units' => ['دست‌کم یک واحد باید مشمول باشد.']]);
        }

        if ($method === ChargeRuleType::ByArea) {
            $missing = $included->filter(fn (Unit $u) => (float) $u->area <= 0)->pluck('unit_number')->all();
            if ($missing !== []) {
                throw DomainException::invalid(
                    'متراژِ این واحدها ثبت نشده است: '.implode('، ', $missing).'. متراژ را تکمیل کنید یا روشِ دیگری برگزینید.',
                    'expense.area_missing',
                    ['split_method' => ['متراژِ واحدهای '.implode('، ', $missing).' ثبت نشده است.']],
                );
            }
        }

        if ($method === ChargeRuleType::Custom) {
            $shares = collect($data['shares'] ?? [])->map(fn (array $row) => ['unit_id' => (int) $row['unit_id'], 'amount' => round((float) $row['amount'], 2)])->values()->all();
            $shareIds = $this->ids(array_column($shares, 'unit_id'), 'shares');
            if (array_diff($shareIds, $included->pluck('id')->all()) !== []) {
                throw DomainException::invalid('سهمِ سفارشی فقط برای واحدهای مشمولِ همین مجتمع.', 'expense.share_unit', ['shares' => ['واحدِ نامعتبر.']]);
            }
            $sum = round(array_sum(array_column($shares, 'amount')), 2);
            if (abs($sum - round($amount, 2)) > 0.009) {
                throw DomainException::invalid(
                    'جمعِ سهم‌ها ('.number_format($sum).') با مبلغِ کل ('.number_format($amount).') برابر نیست.',
                    'expense.share_sum',
                    ['shares' => ['جمعِ سهم‌ها باید دقیقاً برابرِ مبلغِ کل باشد.']],
                );
            }
            $config['shares'] = $shares;
        }

        return ['target_units' => $targets === [] ? null : $targets, 'split_config' => $config];
    }

    /**
     * شناسه‌های یکتا و همه از همین مجتمع (`Unit::query()` دامنه‌ی مستأجر دارد)
     *
     * @param  array<int, mixed>  $ids
     * @return list<int>
     */
    private function ids(array $ids, string $field): array
    {
        $ids = array_map('intval', $ids);
        if (count($ids) !== count(array_unique($ids))) {
            throw DomainException::invalid('یک واحد دو بار آمده است.', 'expense.duplicate_unit', [$field => ['واحدِ تکراری.']]);
        }
        if ($ids !== [] && Unit::query()->whereIn('id', $ids)->count() !== count($ids)) {
            throw DomainException::invalid('واحدی که از این مجتمع نیست پذیرفته نمی‌شود.', 'expense.foreign_unit', [$field => ['واحدِ نامعتبر.']]);
        }

        return array_values($ids);
    }
}
