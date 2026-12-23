<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Completion\CompletionPolicy;
use App\Services\Dashboard\DashboardPreferences;
use App\Services\Dashboard\ManagerOverview;
use App\Services\Dashboard\UnitOverview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * کارت‌های نمای کلی (۱۴/۱۱). جدا از `/dashboard` تا خطا یا کندیِ یک کارت نمودارها و آمارِ اصلی را نبرد.
 *
 * واحدِ ناقص برای ساکن فقط `locked` می‌گیرد: تا تکمیل، بقیه‌ی داشبوردِ واحد بسته است (`EnsureDashboardUnlocked`) و این
 * مسیر چون باید باز بماند، داده‌ی پشتِ قفل را خودش هم نمی‌دهد. پیامِ تکمیل با درصدش از `/dashboard` می‌آید.
 */
class DashboardOverviewController extends Controller
{
    public function index(Request $request, ManagerOverview $manager, UnitOverview $unit, CompletionPolicy $completion, DashboardPreferences $preferences): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        // نمایی که کاربر پنهان کرده اصلاً ساخته نمی‌شود (۱۶/۵)
        $visible = $preferences->visibleHere($user, $complex);

        if ($user->isAdmin()) {
            return response()->json(['locked' => false, 'cards' => $manager->only($visible)->cards($complex, $user)]);
        }

        if ($completion->memberMissing($user, $complex) !== null) {
            return response()->json(['locked' => true, 'cards' => []]);
        }

        return response()->json(['locked' => false, 'cards' => $unit->only($visible)->cards($complex->refresh(), $user)]);
    }
}
