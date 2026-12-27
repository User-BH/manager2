<?php

namespace App\Http\Controllers\Api;

use App\Enums\ManagerPermission;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReminderRangeRequest;
use App\Services\Operations\OperationsDesk;
use App\Services\Operations\ServiceSchedule;
use App\Support\Jalali;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * برنامه‌ی مشترکِ مجتمع روی تقویم (۱۴/۶؛ سندِ مدیر ۱۸.۳، سندِ واحد ۶۳ و ۶۹): سرویس‌ها و شیفت‌های برقرار، برای هر عضو و هر پلن —
 * جدا از یادآورهای شخصی که قابلیتِ پلنِ حرفه‌ای‌اند. فقط خواندن است و ردیفی نمی‌سازد.
 */
class CommunityCalendarController extends Controller
{
    public function index(ReminderRangeRequest $request, ServiceSchedule $schedule, OperationsDesk $desk): JsonResponse
    {
        $data = $request->validated();
        $complex = $this->requireComplex();

        return response()->json(['data' => $schedule->events(
            $complex,
            CarbonImmutable::parse($data['from'], Jalali::zone()),
            CarbonImmutable::parse($data['to'], Jalali::zone()),
            $desk->canManage($complex, $request->user(), ManagerPermission::PeriodicServices),
        )]);
    }
}
