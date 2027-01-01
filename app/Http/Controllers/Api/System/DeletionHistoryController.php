<?php

namespace App\Http\Controllers\Api\System;

use App\Http\Controllers\Controller;
use App\Http\Requests\NotificationHistoryRequest;
use App\Models\DeletionRecord;
use App\Services\Account\DeletionHistory;
use Illuminate\Http\JsonResponse;

/** «حذف شده‌ها» ِ «مجتمع‌ها» و «کاربران» («جزئیات ۸»، بندِ ۱): فقط خواندنی، با جستجو و فیلترِ ماه و سالِ شمسی */
class DeletionHistoryController extends Controller
{
    public function __construct(private readonly DeletionHistory $history) {}

    public function complexes(NotificationHistoryRequest $request): JsonResponse
    {
        return $this->answer(DeletionRecord::COMPLEX, $request);
    }

    public function members(NotificationHistoryRequest $request): JsonResponse
    {
        return $this->answer(DeletionRecord::USER, $request);
    }

    private function answer(string $kind, NotificationHistoryRequest $request): JsonResponse
    {
        $page = $this->history->page($kind, $request->user(), (string) $request->validated('q'), $request->range());

        return response()->json([
            'data' => collect($page->items())->map(fn (DeletionRecord $row): array => $this->history->present($row))->values(),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }
}
