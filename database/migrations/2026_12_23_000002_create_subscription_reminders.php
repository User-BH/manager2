<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * یادآورِ تمدید (مرحلهٔ ۱۶ · فاز ۳؛ سندِ مدیر و فایلِ اجرایی، «یادآوری تمدید»): از پنج روز مانده، روزی یک بار.
 *
 * ردیفِ یکتای (اشتراک، روز) اجرای دوباره‌ی کارِ روزانه یا دو اجرای هم‌زمان را بی‌اثر می‌کند — همان الگوی
 * `contract_notices`. اشتراک همان دوره‌ای است که پایانِ پرداخت‌شده‌ی مجتمع را می‌سازد؛ تمدید یا پلنِ تازه دوره‌ی دیگری
 * با پایانِ دورتر می‌سازد، پس یادآور خودش متوقف می‌شود.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->date('sent_on');
            $table->unsignedSmallInteger('days_left');
            $table->timestamps();
            $table->unique(['subscription_id', 'sent_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_reminders');
    }
};
