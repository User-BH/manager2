<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * پیام‌رسان («جزئیات ۶»، بندِ ۲).
 *
 * - `conversation_people`: عضوهای «گروهی از افراد» — نام‌به‌نام، نه از راهِ واحد. دیدنِ گروه باز هم عضویتِ فعالِ همان مجتمع
 *   را می‌خواهد.
 * - `conversation_tops`: گفت‌وگویی که **همین مدیر** بالای فهرستِ خودش نگه داشته؛ فهرستِ دیگران عوض نمی‌شود.
 * - `messages.cleared_at`: پاک کردنِ تاریخچه. محتوا همان لحظه پاک می‌شود و ردیف دیگر به هیچ‌کس نشان داده نمی‌شود — نه حتی
 *   «این پیام حذف شد».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversation_people', function (Blueprint $table) {
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['conversation_id', 'user_id']);
        });

        Schema::create('conversation_tops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['user_id', 'conversation_id']);
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->timestamp('cleared_at')->nullable();
        });
    }

    public function down(): void
    {
        /*
         * گفت‌وگوی خصوصیِ دو عضو در نسخه‌ی قبل نوعِ شناخته‌ای نیست و همان‌جا جلوی مدیر می‌آمد؛ در برگشت، خودش و پیام‌هایش
         * می‌روند (همان قاعده‌ی `2026_10_15_000001`).
         */
        $private = DB::table('conversations')->where('type', 'direct')->pluck('id');
        DB::table('messages')->whereIn('conversation_id', $private)->delete();
        DB::table('conversations')->whereIn('id', $private)->delete();

        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn('cleared_at');
        });
        Schema::dropIfExists('conversation_tops');
        Schema::dropIfExists('conversation_people');
    }
};
