<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * مجوزهای مدیرِ فرعی به هفت کلیدِ مرحلهٔ ۱۶ (اسنادِ «مدیر»، بخشِ «مدیران مجتمع»؛ تصمیمِ ت-۳: نه دوره‌ی گذار، نه مجوزِ
 * قدیمی).
 *
 * از سیزده کلیدِ ۱۴/۱ فقط «اطلاعیه‌ها» با همان معنا مانده؛ «عملیات» سه کار بود (سرویس، نگهبانی، حادثه) و حالا سه مجوزِ
 * جداست — مدیرِ اصلی دوباره و صریحاً می‌دهد، نه این‌که از یک کلیدِ پهن سه کلید ساخته شود. بقیه (قبض، پرداخت، ساکنان،
 * دعوت، هزینه، گزارش، پیامک، پیام‌رسان، اسناد، درخواست‌ها) از این مرحله فقط کارِ مدیرِ اصلی‌اند.
 *
 * فقط کلیدهای قدیمی از `complex_memberships.permissions` برداشته می‌شوند (تغییرِ شِما نیست). ردیفِ عضویت، نقش و
 * اصلی‌بودن دست نمی‌خورد و `down()` چیزی برنمی‌گرداند چون کلیدِ قدیمی دیگر معنایی در کد ندارد؛ لاگِ ممیزیِ تغییرِ
 * مجوزها سرِ جایش است.
 */
return new class extends Migration
{
    private const KEEP = ['periodic_services', 'guards', 'announcements', 'polls', 'incidents', 'complaints', 'amenities'];

    public function up(): void
    {
        DB::table('complex_memberships')->whereNotNull('permissions')->orderBy('id')
            ->each(function (object $row): void {
                $stored = json_decode((string) $row->permissions, true);
                $kept = is_array($stored) ? array_values(array_intersect(self::KEEP, $stored)) : [];

                if ($kept !== $stored) {
                    DB::table('complex_memberships')->where('id', $row->id)->update(['permissions' => json_encode($kept)]);
                }
            });
    }

    public function down(): void
    {
        // عمداً خالی: کلیدِ قدیمی بازگرداندنی نیست (بالا)
    }
};
