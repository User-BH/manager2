<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «حذف شده‌ها» ِ سوپر ادمین («جزئیات ۸»، بندِ ۱): تاریخچه‌ی مجتمع‌ها و کاربرانِ حذف‌شده با زمانِ دقیق.
 *
 * ردیفِ کاربر پس از حذف دیگر نیست و گزارشِ فعالیت هم روزی هرس می‌شود؛ پس همان لحظه‌ی حذف یک نسخه‌ی کوتاه این‌جا می‌ماند. حذف‌های
 * پیش از این مهاجرت از گزارشِ فعالیت و `complexes.closed_at` خوانده می‌شوند.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deletion_records', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 12);
            $table->unsignedBigInteger('subject_id');
            $table->string('name');
            $table->string('phone', 20)->nullable();
            $table->json('details')->nullable();
            $table->string('reason', 500)->nullable();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('deleted_by_name')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->dateTime('deleted_at');
            $table->index(['kind', 'is_demo', 'deleted_at']);
        });

        $this->pastUsers();
        $this->pastComplexes();
    }

    public function down(): void
    {
        Schema::dropIfExists('deletion_records');
    }

    private function pastUsers(): void
    {
        foreach (DB::table('audit_logs')->where('action', 'member.erased')->orderBy('id')->get() as $log) {
            $was = (array) json_decode((string) $log->properties, true);
            $by = $log->user_id === null ? null : DB::table('users')->where('id', $log->user_id)->first(['id', 'name', 'is_demo']);

            DB::table('deletion_records')->insert([
                'kind' => 'user',
                'subject_id' => (int) ($was['user_id'] ?? 0),
                'name' => (string) ($was['name'] ?? ''),
                'phone' => $was['phone'] ?? null,
                'details' => json_encode(['role' => $was['role'] ?? null], JSON_UNESCAPED_UNICODE),
                'deleted_by' => $by?->id,
                'deleted_by_name' => $by?->name,
                // ادمینِ آزمایشی فقط کاربرِ آزمایشی را می‌بیند و حذف می‌کند
                'is_demo' => (bool) ($by->is_demo ?? false),
                'deleted_at' => $log->created_at,
            ]);
        }
    }

    private function pastComplexes(): void
    {
        foreach (DB::table('complexes')->whereNotNull('closed_at')->orderBy('id')->get() as $complex) {
            $log = DB::table('audit_logs')->where('action', 'complex.closed')->where('subject_id', $complex->id)->orderByDesc('id')->first(['user_id', 'properties']);
            $by = $log?->user_id === null ? null : DB::table('users')->where('id', $log->user_id)->first(['id', 'name']);
            $was = (array) json_decode((string) ($log->properties ?? ''), true);
            $manager = DB::table('complex_memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')
                ->where('m.complex_id', $complex->id)->where('m.role', 'complex_admin')->orderByDesc('m.id')->first(['u.name', 'u.phone']);

            DB::table('deletion_records')->insert([
                'kind' => 'complex',
                'subject_id' => $complex->id,
                'name' => $complex->name,
                'details' => json_encode([
                    'type' => $complex->type,
                    'units' => DB::table('units')->where('complex_id', $complex->id)->count(),
                    'members' => $was['members'] ?? null,
                    'manager' => $manager?->name,
                    'managerPhone' => $manager?->phone,
                ], JSON_UNESCAPED_UNICODE),
                'reason' => $complex->suspension_reason,
                'deleted_by' => $by?->id,
                'deleted_by_name' => $by?->name,
                'is_demo' => $complex->is_demo,
                'deleted_at' => $complex->closed_at,
            ]);
        }
    }
};
