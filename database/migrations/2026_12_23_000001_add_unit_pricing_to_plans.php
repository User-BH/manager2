<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * قیمتِ واحدمحور (مرحلهٔ ۱۶ · فاز ۲؛ سندِ «اولیه»).
 *
 *   plans.unit_price   تومان، به ازای هر واحد برای هر ماه — مبلغِ خرید = واحد × ماه × این، منهای تخفیفِ مدت (`UnitPricing`)
 *
 * شش پلن، سه سطح برای هر نوع: مسکونی ۵۰٬۰۰۰ / ۸۰٬۰۰۰ / ۱۰۰٬۰۰۰ و تجاری ۱۰۰٬۰۰۰ / ۱۶۰٬۰۰۰ / ۲۰۰٬۰۰۰. سه پلنِ پیش‌فرضِ
 * «هر دو نوع» (basic، plus، business) مسکونی می‌شوند و سه پلنِ تجاری ساخته می‌شود؛ `Plan::catalogFor` پلنِ مخصوصِ نوع را
 * بر پلنِ مشترک مقدم می‌دارد. سقفِ واحدِ پلن (`unit_limit`) دیگر معنا ندارد — ظرفیت همان واحدِ خریداری‌شده است.
 *
 * ⚠️ قیمتِ خریدهای پیشین بازنویسی نمی‌شود: هر قصد و اشتراک واحد، مبلغِ اصلی و درصدِ تخفیفِ خودش را دارد (۱۶/۱).
 */
return new class extends Migration
{
    private const RESIDENTIAL = ['basic' => 50_000, 'plus' => 80_000, 'business' => 100_000];

    private const COMMERCIAL = [
        'commercial-basic' => ['پایه', 'basic', 100_000, false, false, 10],
        'commercial-professional' => ['حرفه‌ای', 'professional', 160_000, true, true, 20],
        'commercial-advanced' => ['پیشرفته', 'advanced', 200_000, true, true, 30],
    ];

    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedBigInteger('unit_price')->nullable()->after('price');
        });

        foreach (self::RESIDENTIAL as $slug => $price) {
            DB::table('plans')->where('slug', $slug)->whereNull('complex_type')
                ->update(['complex_type' => 'residential', 'unit_price' => $price, 'unit_limit' => null, 'updated_at' => now()]);
        }

        foreach (self::COMMERCIAL as $slug => [$name, $tier, $price, $gateway, $excel, $sort]) {
            if (DB::table('plans')->where('slug', $slug)->exists()) {
                continue;
            }
            DB::table('plans')->insert([
                'name' => $name, 'slug' => $slug, 'complex_type' => 'commercial', 'tier' => $tier,
                'price' => 0, 'months' => 1, 'unit_price' => $price, 'unit_limit' => null,
                'real_gateway' => $gateway, 'excel_export' => $excel, 'is_active' => true, 'sort_order' => $sort,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // پلنِ تجاری‌ای که خریدی به آن بسته است می‌ماند (ردیفِ مالی بی پلن نمی‌ماند)
        DB::table('plans')->whereIn('slug', array_keys(self::COMMERCIAL))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('subscriptions')->whereColumn('subscriptions.plan_id', 'plans.id'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('checkout_intents')->whereColumn('checkout_intents.plan_id', 'plans.id'))
            ->delete();
        DB::table('plans')->whereIn('slug', array_keys(self::RESIDENTIAL))->update(['complex_type' => null]);

        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn('unit_price');
        });
    }
};
