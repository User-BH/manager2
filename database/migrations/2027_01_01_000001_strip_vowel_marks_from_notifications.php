<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * حرکت‌های فتحه، ضمه و کسره از متن اعلان‌های قبلی هم برداشته می‌شوند (۲۰۲۶-۱۲-۲۴)؛ متن‌های تازه از کد بی حرکت می‌آیند.
 *
 * فقط همین سه نشانه در `notifications.data`، چه خام چه به شکل `\u0650`؛ ردیفی کم یا زیاد نمی‌شود و نوشته‌ی کاربران
 * (پیام، اطلاعیه، تیکت) دست نمی‌خورد.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ([' \u0650 ' => ' ', '\u064e' => '', '\u064f' => '', '\u0650' => '', "\u{064E}" => '', "\u{064F}" => '', "\u{0650}" => ''] as $mark => $to) {
            DB::update('UPDATE notifications SET data = REPLACE(data, ?, ?)', [$mark, $to]);
        }
    }

    public function down(): void
    {
        // حرکت برداشته‌شده برنمی‌گردد و لازم هم نیست
    }
};
