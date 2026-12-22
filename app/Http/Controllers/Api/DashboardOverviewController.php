<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Completion\CompletionPolicy;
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
    public function index(Request $request, ManagerOverview $manager, UnitOverview $unit, CompletionPolicy $completion): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();

        if ($user->isAdmin()) {
            return response()->json(['locked' => false, 'cards' => $manager->cards($complex, $user)]);
        }

        if ($completion->incompleteUnitsOf($user, $complex->id)->isNotEmpty()) {
            return response()->json(['locked' => true, 'cards' => []]);
        }

        return response()->json(['locked' => false, 'cards' => $unit->cards($complex->refresh(), $user)]);
    }
}
