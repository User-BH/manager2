<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * تسهیمِ وجوه با درگاهِ سامان (۲۰۲۶-۱۰-۳۱).
 *
 * ─── حسابِ تسویه‌ی مجتمع ─────────────────────────────────────────────────
 * پرداختِ اینترنتیِ قبض از ترمینالِ **سکو** می‌رود و سامان سهمِ مجتمع را مستقیم به شبای مدیر می‌ریزد
 * (`SettlementIbanInfo`). پس هر مجتمع یک حسابِ تسویه دارد که تا تأیید (`active`) درگاه را باز نمی‌کند. فرایندِ
 * تأییدِ نهایی (استعلامِ کدِ ملی و شبا، سندِ امضاشده، نهادِ تسهیم) بعداً اعلام می‌شود؛ تا آن زمان سوپر ادمین پس از
 * بررسیِ بیرون از سامانه تأیید می‌کند.
 *
 * ─── رسیدِ بانک روی هر سفارش ─────────────────────────────────────────────
 * سامان «تأیید» را فقط با `RefNum` ِ بازگشتِ مرورگر می‌پذیرد و می‌گوید اگر پاسخِ تأیید نرسید، تا ۳۰ دقیقه دوباره
 * بپرس. `gateway_receipt` همان `RefNum` است که **پیش از** تأیید ذخیره می‌شود تا `payments:reconcile` بتواند بپرسد.
 *
 * `payments.settlement_iban` شبای مقصدِ همان پرداخت است — تغییرِ بعدیِ حسابِ مجتمع تاریخچه را بازنویسی نمی‌کند
 * (سندِ مدیر ۵.۴).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settlement_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('iban', 26);
            $table->string('holder_name', 150);
            $table->string('status', 12)->default('pending');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();

            $table->index('status');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('gateway_receipt', 100)->nullable()->after('tracking_code');
            $table->string('settlement_iban', 26)->nullable()->after('gateway_receipt');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->string('gateway_receipt', 100)->nullable()->after('tracking_code');
        });

        Schema::table('checkout_intents', function (Blueprint $table) {
            $table->string('gateway_receipt', 100)->nullable()->after('tracking_code');
        });

        /*
         * ترمینالِ اختصاصیِ مجتمع (ملت/سامان) دیگر نیست: قبض با تسهیم از ترمینالِ سکو. اعتبارنامه‌ی بانکیِ بی‌استفاده
         * نگه داشته نمی‌شود — رمزِ درگاه که دیگر به کاری نمی‌آید فقط ریسکِ نشت است.
         */
        DB::table('complexes')->whereIn('payment_gateway', ['mellat', 'saman'])->update(['payment_gateway' => 'none']);
        DB::table('complexes')->whereNotNull('gateway_config')->update(['gateway_config' => null]);
    }

    public function down(): void
    {
        Schema::table('checkout_intents', fn (Blueprint $table) => $table->dropColumn('gateway_receipt'));
        Schema::table('subscriptions', fn (Blueprint $table) => $table->dropColumn('gateway_receipt'));
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn(['gateway_receipt', 'settlement_iban']));
        Schema::dropIfExists('settlement_accounts');
    }
};
