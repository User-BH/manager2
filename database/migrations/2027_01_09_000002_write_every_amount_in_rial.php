<?php

use App\Services\Finance\RialTexts;
use App\Support\Audit;
use Illuminate\Database\Migrations\Migration;

/** «جزئیات ۵»، بندِ ۸: الگوهای پیامک و مقاله‌های همراهِ کد ریالی می‌شوند (`RialTexts`) */
return new class extends Migration
{
    public function up(): void
    {
        $texts = app(RialTexts::class);
        $patterns = $texts->forgetTomanPatterns();
        if ($patterns !== []) {
            Audit::log('system.sms_patterns_reset', 'کد پترن پیامک‌های مبلغ‌دار برداشته شد؛ متنشان ریالی شد و باید دوباره در پنل پیامک ثبت شوند', null, ['templates' => $patterns]);
        }
        $texts->convertArticles();
    }

    public function down(): void {}
};
