<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\AdOverviewRequest;
use App\Http\Requests\AdPaymentRequest;
use App\Http\Requests\CancelBookingRequest;
use App\Models\AdBooking;
use App\Models\AdPayment;
use App\Models\AdSpace;
use App\Models\Complex;
use App\Services\Operations\AdInventory;
use App\Services\Operations\AdSpaceDesk;
use App\Services\Operations\AdSpacePresenter;
use App\Services\Operations\AdSpaceReport;
use App\Services\Operations\OperationsDesk;
use App\Services\Operations\ServiceSchedule;
use App\Support\Audit;
use App\Support\Jalali;
use App\Support\SearchTerm;
use Illuminate\Http\JsonResponse;

/**
 * نگاهِ همه‌ی فضاها با هم («جزئیات ۳»، بندِ ۱۹): قراردادها و دریافتی‌هایشان، زمان‌بندیِ نمایشِ یک ماه، و گزارشِ درآمد و عملکرد.
 * ساختنِ فضا و قرارداد در `AdSpaceController` است؛ این‌ها هم فقط برای مدیرِ اصلی‌اند.
 */
class AdContractController extends Controller
{
    public function __construct(private readonly AdSpaceDesk $ads, private readonly OperationsDesk $desk) {}

    public function index(AdOverviewRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $today = ServiceSchedule::today()->toDateString();
        $query = AdBooking::query()->where('complex_id', $complex->id)->with(['payments', 'space:id,name,removed_at'])->orderByDesc('starts_on')->orderByDesc('id');
        // تاریخچه‌ی یک فضا: فقط قراردادهای بیرون، با هر کارتی که از صفحه برداشته شده
        $query->when($request->validated('space'), fn ($q, $id) => $q->where('ad_space_id', (int) $id)->whereNull('ad_reservation_id'));
        if ($request->filled('q')) {
            SearchTerm::loose($query, ['brand', 'contract_no', 'contact_name', 'contact_phone', 'space' => ['name', 'code']], (string) $request->validated('q'));
        }
        match ($request->validated('status')) {
            'running' => $query->whereNull('cancelled_at')->whereDate('starts_on', '<=', $today)->whereDate('ends_on', '>=', $today),
            'reserved' => $query->whereNull('cancelled_at')->whereDate('starts_on', '>', $today),
            'ended' => $query->whereNull('cancelled_at')->whereDate('ends_on', '<', $today),
            'cancelled' => $query->whereNotNull('cancelled_at'),
            'owed' => $query->whereNull('cancelled_at')->where('amount_rial', '>', AdPayment::query()->toBase()
                ->selectRaw('coalesce(sum(amount_rial), 0)')->whereColumn('ad_booking_id', 'ad_bookings.id')->whereNull('voided_at')),
            default => null,
        };
        $page = $query->paginate(20);

        return response()->json([
            'data' => collect(AdSpacePresenter::contracts($complex, $page->getCollection()))->zip($page->getCollection())->map(fn ($pair): array => $pair[0] + [
                'spaceId' => $pair[1]->ad_space_id, 'spaceName' => $pair[1]->space?->name, 'spaceRemoved' => $pair[1]->space?->removed_at !== null,
            ])->values(),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** یک ماهِ شمسی: هر فضا با قراردادهایش و شمارِ پرشده‌ی هر روز */
    public function schedule(AdOverviewRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $period = $request->validated('month') ?? Jalali::currentPeriod();
        [$from, $to] = array_map(fn ($at) => $at->copy()->setTimezone(Jalali::zone())->toImmutable()->startOfDay(), Jalali::periodRange($period));
        $spaces = AdSpace::query()->where('complex_id', $complex->id)->whereNull('removed_at')->orderByDesc('is_active')->orderBy('name')->limit(AdSpaceDesk::LIMIT)->get();
        $bookings = AdBooking::query()->whereIn('ad_space_id', $spaces->modelKeys())->where('complex_id', $complex->id)->whereNull('cancelled_at')
            ->whereDate('starts_on', '<=', $to->toDateString())->whereDate('ends_on', '>=', $from->toDateString())->orderBy('starts_on')->orderBy('id')->get()->groupBy('ad_space_id');
        $dates = [];
        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $dates[] = $day->toDateString();
        }

        return response()->json([
            'month' => $period,
            'label' => Jalali::periodLabel($period),
            'dates' => $dates,
            'today' => ServiceSchedule::today()->toDateString(),
            'spaces' => $spaces->map(fn (AdSpace $s): array => [
                'id' => $s->id,
                'name' => $s->name,
                'kindLabel' => AdSpace::KINDS[$s->kind] ?? AdSpace::KINDS['other'],
                'capacity' => $s->capacity,
                'isActive' => $s->is_active,
                'outsidePlaces' => $s->outsidePlaces(),
                // قراردادِ بیرون فقط در جاهای بیرون می‌نشیند؛ جای خالیِ واحدها برایش جا نیست
                'outsideUsed' => array_map(fn (string $d): int => AdInventory::used($bookings->get($s->id, collect())->whereNull('ad_reservation_id'), $d), $dates),
                'used' => array_map(fn (string $d): int => AdInventory::used($bookings->get($s->id, collect()), $d), $dates),
                'bookings' => $bookings->get($s->id, collect())->map(fn (AdBooking $b): array => AdSpacePresenter::booking($b) + [
                    'shows' => array_values(array_filter($dates, fn (string $d) => AdInventory::showsOn($b, $d))),
                ])->values(),
            ])->values(),
        ]);
    }

    public function report(AdOverviewRequest $request, AdSpaceReport $report): JsonResponse
    {
        return response()->json($report->year($this->requireComplex(), (int) ($request->validated('year') ?? substr(Jalali::currentPeriod(), 0, 4))));
    }

    public function pay(AdPaymentRequest $request, int $booking): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = AdBooking::query()->where('complex_id', $complex->id)->findOrFail($booking);
        $payment = $this->ads->receive($row, $request->validated(), $request->user());
        $this->log($complex, $row, 'دریافت '.Jalali::money($payment->amount_rial).' ریال از «'.$row->brand.'»', $payment->note, $request);
        Audit::log('ad_space.paid', 'دریافت وجه قرارداد تبلیغ', $row, ['payment' => $payment->id]);

        return response()->json(['message' => 'دریافتی ثبت شد.', 'id' => $payment->id], 201);
    }

    public function voidPayment(CancelBookingRequest $request, int $payment): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = AdPayment::query()->where('complex_id', $complex->id)->with('booking')->findOrFail($payment);
        $reason = trim((string) $request->validated('reason'));
        if ($reason === '') {
            throw DomainException::invalid('دلیل را بنویسید.', 'ads.reason', ['reason' => ['دلیل را بنویسید.']]);
        }
        $this->ads->void($row, $reason);
        if ($row->booking !== null) {
            $this->log($complex, $row->booking, 'باطل کردن دریافتی '.Jalali::money($row->amount_rial).' ریال «'.$row->booking->brand.'»', $reason, $request);
        }
        Audit::log('ad_space.payment_voided', 'باطل کردن دریافتی قرارداد تبلیغ', $row);

        return response()->json(['message' => 'دریافتی باطل شد.']);
    }

    private function log(Complex $complex, AdBooking $booking, string $summary, ?string $note, AdPaymentRequest|CancelBookingRequest $request): void
    {
        $this->desk->log($complex, 'ad_space', $booking->ad_space_id, $request->user(), $summary, $note);
    }
}
