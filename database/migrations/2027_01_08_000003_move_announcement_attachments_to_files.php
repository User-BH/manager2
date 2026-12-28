<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * پیوستِ اطلاعیه تا سه فایل شد («جزئیات ۴»، بندِ ۱۲) و در همان `complex_files` می‌نشیند. پیوستِ تکیِ اطلاعیه‌های موجود همان‌جا
 * رونوشت می‌شود؛ ستون‌های قدیمی و خودِ فایل دست نمی‌خورند تا برگشت به نسخه‌ی قبل چیزی را گم نکند.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('announcements')->whereNotNull('attachment_path')->orderBy('id')->each(function (object $row): void {
            $kept = DB::table('complex_files')->where('owner_type', 'announcement')->where('owner_id', $row->id)->where('path', $row->attachment_path)->exists();
            if ($kept) {
                return;
            }
            $image = in_array(strtolower(pathinfo($row->attachment_path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true);
            DB::table('complex_files')->insert([
                'complex_id' => $row->complex_id, 'owner_type' => 'announcement', 'owner_id' => $row->id, 'kind' => $image ? 'image' : 'file', 'size' => 0,
                'path' => $row->attachment_path, 'name' => $row->attachment_name ?? 'پیوست', 'uploaded_by' => $row->created_by, 'created_at' => $row->created_at, 'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        DB::table('complex_files')->where('owner_type', 'announcement')->delete();
    }
};
