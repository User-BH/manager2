<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * دفترچه‌ی تلفن (۱۴/۵؛ سندِ مدیر ۷، سندِ واحد ۱۹–۲۴).
 *
 * - `phone_book_contacts`: فقط کسانی که عضوِ مجتمع نیستند (نگهبان، سرویس‌دهنده، نظافت، تعمیرات، شماره‌ی ضروری). اعضا از
 *   `complex_memberships` خوانده می‌شوند و این‌جا نسخه‌ی دومی ندارند. مخاطب حذف نمی‌شود، غیرفعال می‌شود (واحد ۲۴).
 * - `ended_name` و `ended_phone` روی عضویت: هویتِ لحظه‌ی پایانِ عضویت (مدیر ۷.۵) — اگر صاحبِ حساب بعداً شماره‌اش را عوض
 *   کند، سابقه به شماره‌ی تازه نسبت داده نمی‌شود. عضویت‌های پایان‌یافته‌ی قبلی با بهترین داده‌ی موجود، یعنی حسابِ امروز، پر می‌شوند.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('phone_book_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            // `App\Enums\ContactCategory`
            $table->string('category', 20);
            $table->string('name', 120);
            $table->string('phone', 20);
            // سمت یا نوعِ سرویس
            $table->string('title', 120)->nullable();
            // زمانِ فعالیت یا شیفت
            $table->string('hours', 60)->nullable();
            $table->string('note', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('deactivated_at')->nullable();
            $table->foreignId('deactivated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['complex_id', 'is_active', 'category']);
        });

        Schema::table('complex_memberships', function (Blueprint $table) {
            $table->string('ended_name', 150)->nullable();
            $table->string('ended_phone', 20)->nullable();
        });

        DB::table('complex_memberships')->where('status', 'ended')->orderBy('id')->chunkById(500, function ($rows): void {
            $users = DB::table('users')->whereIn('id', $rows->pluck('user_id'))->get(['id', 'name', 'phone'])->keyBy('id');
            foreach ($rows as $row) {
                DB::table('complex_memberships')->where('id', $row->id)->update([
                    'ended_name' => $users[$row->user_id]->name ?? null,
                    'ended_phone' => $users[$row->user_id]->phone ?? null,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('complex_memberships', function (Blueprint $table) {
            $table->dropColumn(['ended_name', 'ended_phone']);
        });

        Schema::dropIfExists('phone_book_contacts');
    }
};
