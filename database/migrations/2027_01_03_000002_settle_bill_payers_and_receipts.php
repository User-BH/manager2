<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «جزئیات ۲»، بندهای ۱۴ و ۱۶:
 *
 *   - پرداخت‌کننده‌ی قبض چهار حالت شد. «مستأجر» ِ پیشین در نبودِ مستأجر گردنِ مالک می‌افتاد؛ همان معنا حالا `tenant_first`
 *     نام دارد و `tenant` یعنی فقط مستأجر. قبض‌های موجود معنای خودشان را نگه می‌دارند. اجاره‌بها همیشه دقیق بود و عوض نمی‌شود.
 *   - رسیدِ پرداخت تا پنج فایل دارد: نخستین همان `payments.receipt_path` می‌ماند و بقیه این‌جا.
 *
 * @destructive ستون فقط بلندتر می‌شود و چیزی از دست نمی‌رود؛ برگشت، حالت‌های تازه را به «مالک» و «مستأجر» ِ پیشین برمی‌گرداند.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bill_batches', fn (Blueprint $table) => $table->string('payer', 16)->change());
        DB::table('bill_batches')->where('kind', 'bill')->where('payer', 'tenant')->update(['payer' => 'tenant_first']);

        Schema::create('payment_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->string('path');
            $table->string('name', 160);
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_files');

        DB::table('bill_batches')->where('payer', 'tenant_first')->update(['payer' => 'tenant']);
        DB::table('bill_batches')->where('payer', 'owner_first')->update(['payer' => 'owner']);
        Schema::table('bill_batches', fn (Blueprint $table) => $table->string('payer', 8)->change());
    }
};
