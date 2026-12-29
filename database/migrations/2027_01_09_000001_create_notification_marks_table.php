<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «خواندن همه» ِ اعلان‌ها، جدا از خودِ بخش‌ها («جزئیات ۵»، بندِ ۷): زنگوله تا این لحظه و این پیام را خوانده می‌داند، ولی پیام در
 * پیام‌رسان و اطلاعیه در «اطلاعیه‌ها» نخوانده می‌ماند. هر حساب در هر مجتمع یک ردیف.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('complex_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_until');
            $table->unsignedBigInteger('message_id')->default(0);
            $table->unique(['user_id', 'complex_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_marks');
    }
};
