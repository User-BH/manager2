<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * شرایطِ خریدِ واحدمحور (مرحلهٔ ۱۶ · فاز ۱؛ سندِ «اولیه» و تنظیماتِ اشتراکِ مدیر؛ تصمیمِ ت-۲).
 *
 * قیمت از این پس «هر واحد در ماه» است: مبلغِ پرداختی = تعدادِ واحد × قیمتِ واحد × ماه × (۱ − تخفیفِ مدت). پس هر خرید
 * باید بگوید برای **چند واحد** و با **کدام تخفیف** بوده — بی این، گزارشِ «خریدها» ِ سوپر ادمین و محاسبه‌ی افزایشِ واحد
 * (فقط روزهای مانده با همان تخفیفِ خریدِ اصلی، ت-۲) از روی مبلغ حدس زده می‌شد.
 *
 *   complexes.units_purchased   ظرفیتِ **امروزِ** مجتمع: مبنای قفلِ ناسازگاریِ ظرفیت (۲× واحد عضو، یک مالک و یک مستأجر
 *                               برای هر واحد) و تمدیدِ بعدی. افزایش پس از پرداخت و کاهش فوراً (ت-۲). null فقط برای
 *                               مجتمعی که پیش از این مرحله ساخته شده — ظرفیتش سنجیده نمی‌شود تا مدیر تعداد را بگوید.
 *   subscriptions / checkout_intents
 *       units              تعدادِ واحدی که همین خرید پوشش داد (سابقه؛ با ویرایشِ بعدی عوض نمی‌شود)
 *       list_amount        مبلغِ پیش از تخفیف
 *       discount_percent   درصدِ تخفیفِ مدت در لحظه‌ی خرید
 *       (amount ِ موجود همان مبلغِ پرداختی است)
 *
 * هیچ‌کدام fillable نیستند: فقط سرویسِ خرید می‌نویسدشان، از قیمتِ سرور — نه از عددی که کلاینت بفرستد.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complexes', function (Blueprint $table) {
            $table->unsignedInteger('units_purchased')->nullable()->after('type');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->unsignedInteger('units')->nullable()->after('months');
            $table->decimal('list_amount', 14, 2)->nullable()->after('amount');
            $table->unsignedTinyInteger('discount_percent')->default(0)->after('list_amount');
        });

        Schema::table('checkout_intents', function (Blueprint $table) {
            $table->unsignedInteger('units')->nullable()->after('months');
            $table->unsignedBigInteger('list_amount')->nullable()->after('amount');
            $table->unsignedTinyInteger('discount_percent')->default(0)->after('list_amount');
        });
    }

    public function down(): void
    {
        Schema::table('checkout_intents', fn (Blueprint $table) => $table->dropColumn(['units', 'list_amount', 'discount_percent']));
        Schema::table('subscriptions', fn (Blueprint $table) => $table->dropColumn(['units', 'list_amount', 'discount_percent']));
        Schema::table('complexes', fn (Blueprint $table) => $table->dropColumn('units_purchased'));
    }
};
