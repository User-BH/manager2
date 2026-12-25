<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * گیرنده‌ی درخواستِ عضویت («جزئیات ۱»، بندِ ۱۰).
 *
 * درخواستی که با شماره‌ی مدیر فرستاده شده به داشبوردِ اولیه‌ی **خودِ آن مدیر** می‌رود و او هنگامِ تأیید مجتمع را انتخاب
 * می‌کند؛ درخواستِ QR گیرنده ندارد و در «دعوت‌های دریافتی» ِ همان مجتمع می‌ماند. ردیف‌های قبلی از `requested_phone` پر
 * می‌شوند؛ اگر حسابی با آن شماره نبود، بی گیرنده و در همان مجتمع می‌ماند تا گم نشود.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complex_invitations', function (Blueprint $table) {
            $table->foreignId('recipient_id')->nullable()->after('requested_phone')->constrained('users')->nullOnDelete();
            $table->index(['recipient_id', 'status']);
        });

        DB::table('complex_invitations')->where('direction', 'request')->whereNotNull('requested_phone')->orderBy('id')
            ->chunkById(500, function ($rows): void {
                $owners = DB::table('users')->whereIn('phone', $rows->pluck('requested_phone')->unique())->pluck('id', 'phone');
                foreach ($rows as $row) {
                    if (isset($owners[$row->requested_phone])) {
                        DB::table('complex_invitations')->where('id', $row->id)->update(['recipient_id' => $owners[$row->requested_phone]]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('complex_invitations', function (Blueprint $table) {
            $table->dropForeign(['recipient_id']);
            $table->dropIndex(['recipient_id', 'status']);
            $table->dropColumn('recipient_id');
        });
    }
};
