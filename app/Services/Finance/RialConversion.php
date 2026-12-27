<?php

namespace App\Services\Finance;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use stdClass;

/**
 * مبلغ‌های یک مجتمعِ تومانی را به ریال برمی‌گرداند («جزئیات ۳»، بندِ ۹: همه‌جای سامانه ریال).
 *
 * 🔴 هر مجتمع در یک تراکنش و زیرِ قفلِ ردیفِ خودش: یا همه‌ی مبلغ‌ها ده برابر می‌شوند **و** `currency` ریال می‌شود، یا هیچ‌کدام. پس
 * اجرای دوباره (استقرارِ نیمه‌کاره، بازیابیِ بکاپِ قبلی) هیچ عددی را دو بار عوض نمی‌کند: مجتمعی که ریالی است کنار گذاشته می‌شود.
 *
 * ستون‌هایی که از اول ریال بودند (`unit_rents`، `contract_terms`، `ad_spaces`، `ad_bookings`، `ad_payments`) و پولِ خودِ سامانه (پلن و اشتراک که در
 * دیتابیس تومان است و هنگامِ نمایش ریال می‌شود) این‌جا نیستند. پرداختِ آنلاینِ نیمه‌کاره سالم می‌ماند: درگاه پیش از این همان مبلغ را
 * ضربدر ۱۰ می‌گرفت و حالا خودِ مبلغ را.
 */
final class RialConversion
{
    /** جدول ← ستون‌های مبلغ؛ هر جدول `complex_id` دارد */
    public const COLUMNS = [
        'units' => ['balance'],
        'charge_rules' => ['pool_amount'],
        'expenses' => ['amount'],
        'incomes' => ['amount'],
        'unit_ledger_entries' => ['amount'],
        'bill_batches' => ['total_amount'],
        'bills' => ['owner_amount', 'tenant_amount', 'base_amount', 'penalty_amount', 'discount_amount', 'total_amount', 'paid_amount', 'void_total'],
        'bill_events' => ['old_total', 'new_total'],
        'payments' => ['amount'],
        'payment_allocations' => ['amount'],
        'refunds' => ['amount'],
        'discounts' => ['amount'],
        'wallet_transactions' => ['amount', 'balance_after'],
        'fund_entries' => ['amount'],
        'periodic_services' => ['estimated_cost'],
        'contracts' => ['amount'],
    ];

    /** جریمه‌ی «مبلغ ثابت» پول است و «درصد» نه */
    private const FIXED_PENALTY = ['bill_batches', 'rent_schedules'];

    /** تاریخچه‌ی ردیف‌ها واحدِ پول نداشت؛ عددِ همان روز با واحدِ همان روز می‌ماند */
    private const REVISIONS = ['expenses', 'incomes', 'unit_ledger_entries'];

    /** @return int شمارِ مجتمع‌هایی که همین حالا ریالی شدند */
    public function run(): int
    {
        $converted = 0;
        foreach (DB::table('complexes')->where('currency', '!=', 'rial')->orderBy('id')->pluck('id') as $id) {
            $converted += (int) $this->convert((int) $id);
        }

        return $converted;
    }

    private function convert(int $complexId): bool
    {
        return DB::transaction(function () use ($complexId): bool {
            $complex = DB::table('complexes')->where('id', $complexId)->lockForUpdate()->first();
            if (! $complex instanceof stdClass || $complex->currency === 'rial') {
                return false;
            }

            foreach (self::COLUMNS as $table => $columns) {
                $this->timesTen($table, $columns, $complexId);
            }
            foreach (self::FIXED_PENALTY as $table) {
                $this->timesTen($table, ['penalty_value'], $complexId, ['penalty_type' => 'fixed']);
            }
            $this->breakdowns($complexId);
            $this->labelRevisions($complexId);
            $this->labelNotifications($complexId);

            $settings = json_decode((string) ($complex->settings ?? ''), true);
            DB::table('complexes')->where('id', $complexId)->update([
                'currency' => 'rial',
                'fund_balance' => DB::raw('fund_balance * 10'),
                ...($complex->penalty_type === 'fixed' ? ['penalty_value' => DB::raw('penalty_value * 10')] : []),
                // تاریخچه‌ی قبض پیش از این لحظه بی واحد نوشته شده و تومان است (`BillBatchController::show`)
                'settings' => json_encode([...(is_array($settings) ? $settings : []), 'rial_since' => now()->toIso8601String()], JSON_UNESCAPED_UNICODE),
            ]);

            return true;
        }, attempts: 3);
    }

    /**
     * @param  list<string>  $columns
     * @param  array<string, string>  $only
     */
    private function timesTen(string $table, array $columns, int $complexId, array $only = []): void
    {
        DB::table($table)->where('complex_id', $complexId)->where($only)
            ->update(array_map(fn (string $column) => DB::raw($column.' * 10'), array_combine($columns, $columns)));
    }

    /** ریزِ سهم در خودِ قبض (`breakdown`) */
    private function breakdowns(int $complexId): void
    {
        DB::table('bills')->where('complex_id', $complexId)->whereNotNull('breakdown')->select(['id', 'breakdown'])
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    $items = json_decode((string) $row->breakdown, true);
                    if (! is_array($items) || $items === []) {
                        continue;
                    }
                    $items = array_map(fn (mixed $item): mixed => is_array($item) && is_numeric($item['amount'] ?? null) ? [...$item, 'amount' => $item['amount'] * 10] : $item, $items);
                    DB::table('bills')->where('id', $row->id)->update(['breakdown' => json_encode($items, JSON_UNESCAPED_UNICODE)]);
                }
            });
    }

    private function labelRevisions(int $complexId): void
    {
        foreach (self::REVISIONS as $table) {
            DB::table($table)->where('complex_id', $complexId)->whereNotNull('revisions')->select(['id', 'revisions'])
                ->chunkById(500, function ($rows) use ($table): void {
                    foreach ($rows as $row) {
                        $items = json_decode((string) $row->revisions, true);
                        if (! is_array($items) || $items === []) {
                            continue;
                        }
                        $items = array_map(fn (mixed $item): mixed => is_array($item) && is_string($item['text'] ?? null) ? [...$item, 'text' => self::withToman($item['text'])] : $item, $items);
                        DB::table($table)->where('id', $row->id)->update(['revisions' => json_encode($items, JSON_UNESCAPED_UNICODE)]);
                    }
                });
        }
    }

    /** «سهم شما ۷۰۰٬۰۰۰ است» در اعلان‌های قبضِ پیش از این */
    private function labelNotifications(int $complexId): void
    {
        if (! Schema::hasTable('notifications')) {
            return;
        }

        DB::table('notifications')->where('type', 'like', '%BillChangedNotification')->select(['id', 'data'])->orderBy('id')
            ->chunk(500, function ($rows) use ($complexId): void {
                foreach ($rows as $row) {
                    $data = json_decode((string) $row->data, true);
                    if (! is_array($data) || ($data['complexId'] ?? null) !== $complexId || ! is_string($data['body'] ?? null)) {
                        continue;
                    }
                    $data['body'] = preg_replace('/^(سهم شما (?:اکنون )?[۰-۹,٬]+)(?= (?:است|و))/u', '$1 تومان', $data['body']);
                    DB::table('notifications')->where('id', $row->id)->update(['data' => json_encode($data, JSON_UNESCAPED_UNICODE)]);
                }
            });
    }

    /** «مبلغ: ۷۰ ← ۹۰» ← «مبلغ: ۷۰ ← ۹۰ تومان»؛ متنی که واحد دارد دست نمی‌خورد */
    public static function withToman(string $text): string
    {
        return (string) preg_replace('/(مبلغ(?: کل)?: [۰-۹,٬]+ ← [۰-۹,٬]+)(?=؛|$)/u', '$1 تومان', $text);
    }
}
