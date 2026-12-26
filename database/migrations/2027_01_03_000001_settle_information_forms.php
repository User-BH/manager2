<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «جزئیات ۲»، بندهای ۱، ۲ و ۱۴:
 *
 *   - امکانات و مشاعات دو فهرستِ جدا شدند؛ انتخاب‌های ثبت‌شده به فهرستِ درستِ خودشان می‌روند و چیزی پاک نمی‌شود.
 *   - `units.residents_count` ِ صفر یعنی «نوشته نشده». پیش‌فرضِ «۱» با «یک نفر» یکی بود و تقسیمِ قبض بر اساسِ نفرات برای واحدی
 *     که چیزی ننوشته عدد می‌ساخت؛ «۱» ِ بی‌پشتوانه (کسی در فرمش ننوشته) صفر می‌شود تا پرسیده شود.
 */
return new class extends Migration
{
    /** کلیدِ امکانات ← کلیدِ همان فضا در مشاعات */
    private const TO_COMMONS = [
        'parking' => 'parking_area', 'storage' => 'shared_storage', 'lobby' => 'entrance', 'hall' => 'hall', 'pool' => 'pool', 'gym' => 'gym',
        'green_space' => 'green_space', 'guest_parking' => 'guest_parking', 'playground' => 'playground', 'sauna' => 'sauna', 'roof_garden' => 'roof_garden',
        'barbecue' => 'barbecue', 'car_wash' => 'car_wash', 'laundry' => 'laundry', 'customer_parking' => 'customer_parking', 'loading_dock' => 'loading_dock',
        'food_court' => 'food_court', 'prayer_room' => 'prayer_room', 'public_restroom' => 'public_restroom', 'information_desk' => 'information_desk',
        'kids_area' => 'kids_area',
    ];

    /** کلیدهایی که از مشاعات به امکانات و تأسیسات رفتند */
    private const TO_FACILITIES = ['elevator', 'escalator', 'boiler_room', 'meter_room'];

    /** کلیدهایی که پیش از این فقط در امکانات بودند؛ برگشت همین‌ها را پس می‌برد */
    private const ONLY_FACILITIES = [
        'guest_parking', 'sauna', 'roof_garden', 'barbecue', 'car_wash', 'laundry', 'customer_parking', 'information_desk',
    ];

    public function up(): void
    {
        $this->eachComplex(function (array $facilities, array $commons): array {
            foreach ($facilities as $key) {
                if (isset(self::TO_COMMONS[$key])) {
                    $commons[] = self::TO_COMMONS[$key];
                }
            }

            return [
                [...array_filter($facilities, fn (string $k): bool => ! isset(self::TO_COMMONS[$k])), ...array_intersect(self::TO_FACILITIES, $commons)],
                array_diff($commons, self::TO_FACILITIES),
            ];
        });

        $written = [];
        foreach (DB::table('unit_declarations')->whereNotNull('unit_id')->orderBy('id')->select(['id', 'unit_id', 'details'])->lazyById() as $row) {
            if ((int) (json_decode((string) $row->details, true)['residents_count'] ?? 0) === 1) {
                $written[(int) $row->unit_id] = true;
            }
        }
        DB::table('units')->where('residents_count', 1)->orderBy('id')->select('id')->chunkById(500, function ($units) use ($written): void {
            DB::table('units')->whereIn('id', $units->pluck('id')->reject(fn ($id) => isset($written[(int) $id])))->update(['residents_count' => 0]);
        });
    }

    public function down(): void
    {
        DB::table('units')->where('residents_count', 0)->update(['residents_count' => 1]);

        $this->eachComplex(fn (array $facilities, array $commons): array => [
            [...array_diff($facilities, ['boiler_room', 'meter_room']), ...array_intersect(self::ONLY_FACILITIES, $commons)],
            [...array_diff($commons, self::ONLY_FACILITIES), ...array_intersect(['boiler_room', 'meter_room'], $facilities)],
        ]);
    }

    /** @param  Closure(list<string>, list<string>): array{0: array<string>, 1: array<string>}  $sort */
    private function eachComplex(Closure $sort): void
    {
        foreach (DB::table('complexes')->select(['id', 'facilities', 'details'])->lazyById(200) as $row) {
            $details = json_decode((string) $row->details, true) ?: [];
            $facilities = json_decode((string) $row->facilities, true) ?: [];
            $commons = $details['shared_areas'] ?? [];
            if ($facilities === [] && $commons === []) {
                continue;
            }

            [$facilities, $commons] = array_map(fn (array $keys): array => array_values(array_unique($keys)), $sort($facilities, $commons));
            unset($details['shared_areas']);
            $details = $commons === [] ? $details : [...$details, 'shared_areas' => $commons];
            DB::table('complexes')->where('id', $row->id)->update([
                'facilities' => json_encode($facilities),
                'details' => $details === [] ? null : json_encode($details, JSON_UNESCAPED_UNICODE),
            ]);
        }
    }
};
