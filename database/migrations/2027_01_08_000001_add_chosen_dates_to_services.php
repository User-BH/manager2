<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** «جزئیات ۴»، بندِ ۹: تکرارِ «روزهای انتخابی» — خودِ روزها، به میلادی و مرتب. ستون تهی‌پذیر است و ردیفِ موجود دست نمی‌خورد. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('periodic_services', fn (Blueprint $table) => $table->json('dates')->nullable());
    }

    public function down(): void
    {
        Schema::table('periodic_services', fn (Blueprint $table) => $table->dropColumn('dates'));
    }
};
