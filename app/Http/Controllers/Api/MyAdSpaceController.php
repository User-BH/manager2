<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdHistoryRequest;
use App\Http\Requests\AdReceiptRequest;
use App\Http\Requests\HoldAdPlaceRequest;
use App\Models\AdOrder;
use App\Models\AdReservation;
use App\Models\AdSpace;
use App\Models\Complex;
use App\Models\ComplexFile;
use App\Models\Unit;
use App\Models\User;
use App\Services\Operations\AdReservationHistory;
use App\Services\Operations\AdReservationPresenter;
use App\Services\Operations\AdReservations;
use App\Services\Operations\ComplexFiles;
use App\Services\Payment\GatewayManager;
use App\Support\Jalali;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/**
 * فضاهای تبلیغاتی برای واحدِ تجاری («جزئیات ۴»، بندِ ۱۰): دیدنِ کارت‌ها، انتخابِ جا، پرداخت یا رسید، و تاریخچه‌ی خودش. نامِ واحدِ
 * دیگر، قراردادِ بیرونی و تعرفه‌اش هیچ‌وقت در این پاسخ‌ها نیست.
 */
class MyAdSpaceController extends Controller
{
    private const FILES = '/api/v1/my-ad-spaces/files';

    public function __construct(private readonly AdReservations $reservations, private readonly GatewayManager $gateways) {}

    public function index(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $spaces = $this->open($complex)->orderBy('name')->get();
        $live = AdReservation::query()->whereIn('ad_space_id', $spaces->modelKeys())->occupying()->get()->groupBy('ad_space_id');
        $files = ComplexFiles::of($complex, ComplexFile::AD_SPACE, $spaces->modelKeys());

        return response()->json([
            'data' => $spaces->map(fn (AdSpace $s): array => $this->space($s, $live->get($s->id, collect()), $files, $request->user()))->values(),
        ]);
    }

    public function show(Request $request, int $space): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->open($complex)->findOrFail($space);
        $user = $request->user();
        $live = AdReservation::query()->where('ad_space_id', $row->id)->occupying()->get();
        $units = $this->units($user, $complex);
        $mine = AdReservation::query()->where('ad_space_id', $row->id)->where('user_id', $user->id)->occupying()->with(['space', 'unit', 'user', 'orders'])->latest('id')->get();
        $held = $mine->firstWhere('status', AdReservation::HELD);

        return response()->json([
            'space' => $this->space($row, $live, ComplexFiles::of($complex, ComplexFile::AD_SPACE, [$row->id]), $user),
            'units' => $units->map(fn (Unit $u): array => [
                'id' => $u->id,
                'label' => AdReservations::unitLabel($u),
                'left' => max(0, $row->unit_limit - $live->where('unit_id', $u->id)->where('id', '!=', $held?->id)->count()),
            ])->values(),
            // انتخابِ نیمه‌تمامِ خودش؛ مهلت با ثانیه‌ی مانده می‌رود تا ساعتِ گوشی مهم نباشد
            'held' => $held === null ? null : [
                'id' => $held->id,
                'placeNo' => $held->place_no,
                'unitId' => $held->unit_id,
                'title' => $held->title,
                'secondsLeft' => max(0, (int) now()->diffInSeconds($held->held_until)),
                'onlineAction' => route('ad-orders.start', $held, false),
            ],
            'mine' => AdReservationPresenter::list($complex, $mine->reject(fn (AdReservation $r) => $r->status === AdReservation::HELD), self::FILES),
            'onlineEnabled' => $this->gateways->isOnlineEnabled($complex),
            'card' => array_filter([
                'number' => $complex->settings['card_number'] ?? null,
                'holder' => $complex->settings['card_holder'] ?? null,
                'bank' => $complex->settings['card_bank'] ?? null,
            ]) ?: null,
        ]);
    }

    public function hold(HoldAdPlaceRequest $request, int $space): JsonResponse
    {
        $complex = $this->requireComplex();
        $reservation = $this->reservations->hold($complex, $this->open($complex)->findOrFail($space), $request->user(), $request->validated());

        return response()->json(['message' => 'جا برای شما نگه داشته شد؛ در این مهلت پرداخت کنید.', 'id' => $reservation->id], 201);
    }

    public function release(Request $request, int $reservation): JsonResponse
    {
        $released = $this->reservations->release($this->own($request->user(), $reservation));

        return response()->json(['message' => $released ? 'جا آزاد شد.' : 'این رزرو دیگر در انتظار پرداخت نبود.', 'released' => $released]);
    }

    public function receipt(AdReceiptRequest $request, int $reservation): JsonResponse
    {
        $this->reservations->submitReceipt($this->own($request->user(), $reservation), $request->user(), $request->receipts(), $request->safe()->except('receipts'));

        return response()->json(['message' => 'رسید برای مدیر فرستاده شد. جا تا تایید او برای شما می‌ماند.'], 201);
    }

    public function history(AdHistoryRequest $request, AdReservationHistory $history): JsonResponse
    {
        return response()->json($history->page($this->requireComplex(), $request->filters(), self::FILES, $request->user()));
    }

    /** تصویرِ فضایی که کارتش را می‌بیند، یا رسیدِ خودش */
    public function file(Request $request, int $file): Response
    {
        $complex = $this->requireComplex();
        $row = ComplexFile::query()->where('complex_id', $complex->id)->whereIn('owner_type', [ComplexFile::AD_SPACE, ComplexFile::AD_RECEIPT])->whereNull('removed_at')->findOrFail($file);
        abort_unless($row->owner_type === ComplexFile::AD_SPACE
            ? $this->open($complex)->whereKey($row->owner_id)->exists()
            : AdOrder::query()->whereKey($row->owner_id)->where('user_id', $request->user()->id)->exists(), 404);

        return ComplexFiles::serve($row);
    }

    /** @return Builder<AdSpace> فقط فضایی که دستِ کم یک جایش مالِ واحدهاست */
    private function open(Complex $complex): Builder
    {
        return AdSpace::query()->where('complex_id', $complex->id)->whereNull('removed_at')->where('is_active', true)->where('unit_places', '>', 0)->whereNotNull('price_rial')->whereNotNull('period_days');
    }

    private function own(User $user, int $id): AdReservation
    {
        return AdReservation::query()->where('complex_id', $this->requireComplex()->id)->where('user_id', $user->id)->findOrFail($id);
    }

    /** @return Collection<int, Unit> */
    private function units(User $user, Complex $complex): Collection
    {
        return $user->currentUnits()->where('units.complex_id', $complex->id)->orderBy('units.id')->get()->toBase();
    }

    /**
     * @param  Collection<int, AdReservation>  $live
     * @param  Collection<int, \Illuminate\Database\Eloquent\Collection<int, ComplexFile>>  $files
     * @return array<string, mixed>
     */
    private function space(AdSpace $space, Collection $live, Collection $files, User $viewer): array
    {
        $own = $files->get($space->id, collect())->map(fn (ComplexFile $f): array => ComplexFiles::present($f, self::FILES))->values();
        $places = AdReservationPresenter::places($space, $live, $viewer);
        $ends = $live->filter(fn (AdReservation $r) => $r->ends_on !== null)->sortBy('ends_on')->first();

        return [
            'id' => $space->id,
            'name' => $space->name,
            'kindLabel' => AdSpace::KINDS[$space->kind] ?? AdSpace::KINDS['other'],
            'code' => $space->code,
            'location' => $space->location,
            'floor' => $space->floor,
            'widthCm' => $space->width_cm,
            'heightCm' => $space->height_cm,
            'isLit' => $space->is_lit,
            'description' => $space->description,
            'priceRial' => $space->price_rial,
            'periodDays' => $space->period_days,
            'unitLimit' => $space->unit_limit,
            'places' => $places,
            'freePlaces' => count(array_filter($places, fn (array $p): bool => $p['state'] === 'free')),
            'freeFromLabel' => $ends?->ends_on === null ? null : Jalali::date($ends->ends_on->toDateString()),
            'cover' => $own->firstWhere('kind', 'image')['url'] ?? null,
            'files' => $own,
        ];
    }
}
