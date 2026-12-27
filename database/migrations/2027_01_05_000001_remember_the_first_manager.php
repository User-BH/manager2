<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * نخستین مدیرِ اصلیِ مجتمع («جزئیات ۳»، بندِ ۱۱): کسی که پلن را خرید و مجتمع را ساخت. هیچ مدیرِ دیگری نمی‌تواند از مدیریت
 * خارجش کند. از این پس `MembershipLedger::start` آن را می‌نویسد؛ برای مجتمع‌های موجود قدیمی‌ترین عضویتِ مدیرِ اصلی است.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complexes', function (Blueprint $table) {
            $table->foreignId('founder_id')->nullable()->constrained('users')->nullOnDelete();
        });

        DB::table('complexes')->select('id')->orderBy('id')->each(function (stdClass $complex): void {
            $first = DB::table('complex_memberships')->where('complex_id', $complex->id)->where('role', 'complex_admin')
                // خریدِ پلن بر هر راهِ دیگری مقدم است
                ->orderByRaw("case when source = 'purchase' then 0 else 1 end")->orderBy('started_at')->orderBy('id')->value('user_id');
            if ($first !== null) {
                DB::table('complexes')->where('id', $complex->id)->update(['founder_id' => $first]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('complexes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('founder_id');
        });
    }
};
