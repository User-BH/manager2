<?php

use App\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «جزئیات ۵»، بندِ ۳: حذفِ مجتمع به دستِ نخستین مدیر (`closed_at`؛ سوابقِ مالی می‌ماند) و ترتیبِ مدیرانِ اصلی
 * (`primary_since`) — با کنار رفتنِ نخستین مدیر، دومین مدیر نخستین می‌شود.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complexes', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable();
        });
        Schema::table('complex_memberships', function (Blueprint $table) {
            $table->timestamp('primary_since')->nullable();
        });

        DB::table('complex_memberships')->where('role', UserRole::ComplexAdmin->value)->select(['id', 'user_id', 'complex_id', 'started_at'])
            ->chunkById(500, function ($rows): void {
                $promoted = DB::table('audit_logs')->where('action', 'manager.promoted')->whereIn('subject_id', $rows->pluck('user_id'))
                    ->groupBy('subject_id', 'complex_id')->selectRaw('subject_id, complex_id, max(created_at) as at')->get()
                    ->keyBy(fn ($log) => $log->subject_id.':'.$log->complex_id);
                foreach ($rows as $row) {
                    DB::table('complex_memberships')->where('id', $row->id)
                        ->update(['primary_since' => $promoted[$row->user_id.':'.$row->complex_id]->at ?? $row->started_at]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('complexes', fn (Blueprint $table) => $table->dropColumn('closed_at'));
        Schema::table('complex_memberships', fn (Blueprint $table) => $table->dropColumn('primary_since'));
    }
};
