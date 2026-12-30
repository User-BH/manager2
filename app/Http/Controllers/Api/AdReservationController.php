<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\AdHistoryRequest;
use App\Http\Requests\CancelBookingRequest;
use App\Models\AdOrder;
use App\Models\AdReservation;
use App\Services\Operations\AdReservationHistory;
use App\Services\Operations\AdReservations;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** رزروِ واحدها از نگاهِ مدیرِ اصلی: تاریخچه، تأیید یا ردِ رسید، لغو و ثبتِ برگرداندنِ پول («جزئیات ۴»، بندِ ۱۰) */
class AdReservationController extends Controller
{
    public function __construct(private readonly AdReservations $reservations) {}

    public function history(AdHistoryRequest $request, AdReservationHistory $history): JsonResponse
    {
        return response()->json($history->page($this->requireComplex(), $request->filters(), '/api/v1/ad-spaces/files'));
    }

    public function approve(Request $request, int $reservation): JsonResponse
    {
        $row = $this->reservations->approve($this->find($reservation), $request->user());
        Audit::log('ad_space.reservation_approved', 'تایید رسید رزرو فضای تبلیغاتی', $row);

        return response()->json(['message' => 'رسید تایید شد و جا برای این واحد رزرو شد.']);
    }

    public function reject(CancelBookingRequest $request, int $reservation): JsonResponse
    {
        $row = $this->find($reservation);
        $this->reservations->reject($row, $request->user(), $this->reason($request));
        Audit::log('ad_space.reservation_rejected', 'رد رسید رزرو فضای تبلیغاتی', $row);

        return response()->json(['message' => 'رسید رد شد و جا برای همه‌ی واحدها آزاد شد.']);
    }

    public function cancel(CancelBookingRequest $request, int $reservation): JsonResponse
    {
        $row = $this->find($reservation);
        $this->reservations->cancel($row, $request->user(), $this->reason($request));
        Audit::log('ad_space.reservation_cancelled', 'لغو رزرو فضای تبلیغاتی', $row);

        return response()->json(['message' => 'رزرو لغو شد. اگر مبلغی دریافت کرده‌اید، آن را به واحد برگردانید و همین‌جا ثبت کنید.']);
    }

    /** کارتِ رزروِ تمام‌شده از صفحه برداشته می‌شود؛ تاریخچه می‌ماند («جزئیات ۶»، بندِ ۱) */
    public function removeCard(int $reservation): JsonResponse
    {
        $this->reservations->removeCard($this->find($reservation));

        return response()->json(['message' => 'کارت حذف شد؛ رزرو در تاریخچه می‌ماند.']);
    }

    public function refund(CancelBookingRequest $request, string $order): JsonResponse
    {
        $row = AdOrder::query()->where('complex_id', $this->requireComplex()->id)->where('public_id', $order)->firstOrFail();
        $this->reservations->refunded($row, $request->user(), $request->validated('reason'));
        Audit::log('ad_space.refunded', 'ثبت برگرداندن وجه رزرو فضای تبلیغاتی', $row);

        return response()->json(['message' => 'برگرداندن مبلغ ثبت شد.']);
    }

    private function find(int $id): AdReservation
    {
        return AdReservation::query()->where('complex_id', $this->requireComplex()->id)->findOrFail($id);
    }

    private function reason(CancelBookingRequest $request): string
    {
        $reason = trim((string) $request->validated('reason'));

        return $reason !== '' ? $reason : throw DomainException::invalid('دلیل را بنویسید.', 'ads.reason', ['reason' => ['دلیل را بنویسید.']]);
    }
}
