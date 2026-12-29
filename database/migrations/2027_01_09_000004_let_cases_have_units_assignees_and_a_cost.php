<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «جزئیات ۵»، بندِ ۱۰: خسارت و شکایت به چند واحد مربوط می‌شود، چند مسئولِ پیگیری دارد و هزینه‌اش یک مبلغ است، نه لینک به دفترِ
 * هزینه. ستون‌های پیشین (`unit_id`، `assignee_id`، `expense_id`) دیگر نوشته و خوانده نمی‌شوند؛ داده‌شان این‌جا منتقل می‌شود.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incident_related_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->unique(['incident_id', 'unit_id']);
        });
        Schema::create('incident_assignees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unique(['incident_id', 'user_id']);
        });
        Schema::table('incidents', function (Blueprint $table) {
            $table->decimal('cost', 15, 2)->nullable();
        });

        foreach (['incident_related_units' => 'unit_id', 'incident_assignees' => 'assignee_id'] as $table => $column) {
            DB::table($table)->insertUsing(['incident_id', $column === 'unit_id' ? 'unit_id' : 'user_id'],
                DB::table('incidents')->whereNotNull($column)->select(['id', $column]));
        }
        DB::table('incidents')->whereNotNull('expense_id')->update([
            'cost' => DB::raw('(select amount from expenses where expenses.id = incidents.expense_id)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('incidents', fn (Blueprint $table) => $table->dropColumn('cost'));
        Schema::dropIfExists('incident_assignees');
        Schema::dropIfExists('incident_related_units');
    }
};
