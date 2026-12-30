<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CancelBookingRequest;
use App\Http\Requests\ComplexFileRequest;
use App\Http\Requests\SaveAdBookingRequest;
use App\Http\Requests\SaveAdSpaceRequest;
use App\Models\AdBooking;
use App\Models\AdOrder;
use App\Models\AdReservation;
use App\Models\AdSpace;
use App\Models\Complex;
use App\Models\ComplexFile;
use App\Services\Operations\AdReservationPresenter;
use App\Services\Operations\AdReservations;
use App\Services\Operations\AdSpaceDesk;
use App\Services\Operations\AdSpacePresenter;
use App\Services\Operations\ComplexFiles;
use App\Services\Operations\OperationsDesk;
use App\Services\Operations\ServiceSchedule;
use App\Support\Audit;
use App\Support\Jalali;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/**
 * فضاهای تبلیغاتیِ مجتمعِ تجاری (۱۶/۱۱؛ «تجاری - مدیر»، مدیریت ۴) — فقط مدیرِ اصلی. تصویر و فایلِ خودِ فضا و قراردادِ هر رزرو
 * خصوصی‌اند؛ تماسِ رزروهای زنده خودکار در دفترچه تلفنِ مدیر است (`PhoneBook`).
 */
class AdSpaceController extends Controller
{
    public function __construct(private readonly AdSpaceDesk $ads, private readonly OperationsDesk $desk, private readonly AdReservations $reservations) {}

    public function index(): JsonResponse
    {
        $complex = $this->requireComplex();
        $spaces = AdSpace::query()->where('complex_id', $complex->id)->whereNull('removed_at')->orderByDesc('is_active')->orderBy('name')->limit(AdSpaceDesk::LIMIT)->get();
        $live = AdSpaceDesk::live($complex)->whereIn('ad_space_id', $spaces->modelKeys())->get()->groupBy('ad_space_id');
        $files = ComplexFiles::of($complex, ComplexFile::AD_SPACE, $spaces->modelKeys());

        $taken = $this->taken($spaces->modelKeys())->groupBy('ad_space_id');

        return response()->json([
            'data' => $spaces->map(fn (AdSpace $s) => AdSpacePresenter::space($s, $live->get($s->id, collect()), $files, $taken->get($s->id, collect())) + [
                'places' => AdReservationPresenter::places($s, $taken->get($s->id, collect())),
                'waiting' => $taken->get($s->id, collect())->where('status', AdReservation::REVIEW)->count(),
            ])->values(),
            'kinds' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys(AdSpace::KINDS), AdSpace::KINDS),
        ]);
    }

    /** یک فضا با خلاصه‌ی دو بخشش؛ خودِ کارت‌ها در `contracts` و `reservations` است («جزئیات ۶»، بندِ ۱) */
    public function show(int $space): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->find($complex, $space);
        $today = ServiceSchedule::today()->toDateString();
        $contracts = AdBooking::query()->where('ad_space_id', $row->id)->whereNull('ad_reservation_id')->withPaid()->orderBy('ends_on')->get();
        $valid = $contracts->whereNull('cancelled_at');
        $current = $valid->filter(fn (AdBooking $b): bool => ! $b->isOver());
        $reservations = AdReservation::query()->where('ad_space_id', $row->id)->with(['unit', 'orders'])->get();
        $live = $reservations->filter(fn (AdReservation $r): bool => $r->occupies());
        $bought = $live->where('status', AdReservation::CONFIRMED)->sortBy('ends_on');

        return response()->json([
            'space' => $this->present($complex, $row),
            'outside' => [
                'total' => $contracts->count(),
                'running' => $current->filter(fn (AdBooking $b): bool => $b->starts_on->toDateString() <= $today)->count(),
                'upcoming' => $current->filter(fn (AdBooking $b): bool => $b->starts_on->toDateString() > $today)->count(),
                'amountRial' => (int) $valid->sum('amount_rial'),
                'owedRial' => (int) $valid->sum(fn (AdBooking $b): int => max(0, (int) $b->amount_rial - $b->paidRial())),
                'nextEnd' => $current->first() === null ? null : ['name' => $current->first()->brand, 'label' => Jalali::date($current->first()->ends_on->toDateString())],
            ],
            'units' => [
                'bought' => $bought->count(),
                'waiting' => $live->where('status', AdReservation::REVIEW)->count(),
                'total' => $reservations->filter(fn (AdReservation $r): bool => $r->orders->contains('status', AdOrder::SUCCESS))->count(),
                'paidRial' => (int) $reservations->flatMap->orders->where('status', AdOrder::SUCCESS)->whereNull('refund_state')->sum('amount_rial'),
                'refundRial' => (int) $reservations->flatMap->orders->where('refund_state', AdOrder::REFUND_DUE)->sum('amount_rial'),
                'nextEnd' => $bought->first() === null ? null : ['name' => AdReservations::unitLabel($bought->first()->unit), 'label' => Jalali::date($bought->first()->ends_on?->toDateString())],
            ],
            'history' => $this->desk->history('ad_space', $row->id, true),
        ]);
    }

    /** کارتِ قراردادهای بیرون از مجتمع؛ کارتی که مدیر برداشته فقط در تاریخچه (`ad-spaces/contracts`) است */
    public function contracts(int $space): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->find($complex, $space);

        return response()->json([
            'space' => $this->present($complex, $row),
            'data' => AdSpacePresenter::contracts($complex, AdBooking::query()->where('ad_space_id', $row->id)->whereNull('ad_reservation_id')->whereNull('card_removed_at')
                ->with('payments')->orderByRaw('cancelled_at is not null')->orderByDesc('ends_on')->orderByDesc('id')->get()),
        ]);
    }

    /** جاهای واحدها و کارتِ خریدارها؛ انتخابِ رهاشده‌ی بی‌پرداخت این‌جا نیست، در «تاریخچه» هست */
    public function reservations(int $space): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->find($complex, $space);
        $rows = AdReservation::query()->where('ad_space_id', $row->id)->whereNull('card_removed_at')
            ->where(fn ($q) => $q->where('status', '!=', AdReservation::RELEASED)->orWhereHas('orders', fn ($o) => $o->where('status', AdOrder::SUCCESS)))
            ->with(['space', 'unit', 'user', 'orders'])->orderByDesc('id')->get()->reject(fn (AdReservation $r): bool => $r->hasExpired());

        return response()->json([
            'space' => $this->present($complex, $row),
            'places' => AdReservationPresenter::places($row, $this->taken([$row->id])),
            // رسیدِ منتظرِ تایید اول می‌آید
            'data' => AdReservationPresenter::list($complex, $rows->sortBy(fn (AdReservation $r): int => $r->status === AdReservation::REVIEW ? 0 : ($r->occupies() ? 1 : 2)), '/api/v1/ad-spaces/files'),
        ]);
    }

    public function store(SaveAdSpaceRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $this->ads->ensureLimit(AdSpace::query()->where('complex_id', $complex->id)->whereNull('removed_at')->count() + 1);
        $space = new AdSpace($request->validated());
        $space->forceFill(['complex_id' => $complex->id, 'created_by' => $request->user()->id])->save();
        $this->desk->log($complex, 'ad_space', $space->id, $request->user(), 'ایجاد فضا');
        Audit::log('ad_space.created', 'ایجاد فضای تبلیغاتی', $space);
        if ($space->isForUnits()) {
            $this->reservations->announce($space);
        }

        return response()->json(['message' => 'فضای تبلیغاتی ایجاد شد.', 'id' => $space->id], 201);
    }

    public function update(SaveAdSpaceRequest $request, int $space): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->find($complex, $space);
        $before = $row->isForUnits();
        $this->ads->save($row, $request->validated());
        if (! $before && $row->isForUnits()) {
            $this->reservations->announce($row);
        }
        $this->desk->log($complex, 'ad_space', $row->id, $request->user(), 'ویرایش مشخصات');
        Audit::log('ad_space.updated', 'ویرایش فضای تبلیغاتی', $row);

        return response()->json(['message' => 'تغییرات ذخیره شد.']);
    }

    public function destroy(Request $request, int $space): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->find($complex, $space);
        $cancelled = $this->ads->remove($row, $this->reservations, $request->user());
        $this->desk->log($complex, 'ad_space', $row->id, $request->user(), 'حذف فضا');
        Audit::log('ad_space.removed', 'حذف فضای تبلیغاتی', $row, ['cancelled' => $cancelled]);

        return response()->json(['message' => $cancelled > 0 ? 'فضا حذف شد و '.Jalali::digits((string) $cancelled).' قراردادش لغو شد.' : 'فضا حذف شد.']);
    }

    public function book(SaveAdBookingRequest $request, int $space): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->find($complex, $space);
        $booking = $this->ads->book($row, $request->validated(), $request->user());
        $this->desk->log($complex, 'ad_space', $row->id, $request->user(), 'قرارداد با «'.$booking->brand.'»', $this->range($booking));
        Audit::log('ad_space.booked', 'رزرو فضای تبلیغاتی', $row, ['booking' => $booking->id]);

        return response()->json(['message' => 'قرارداد ثبت شد: '.$this->range($booking), 'id' => $booking->id], 201);
    }

    public function updateBooking(SaveAdBookingRequest $request, int $booking): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->findBooking($complex, $booking);
        $before = $row->brand.' · '.$this->range($row);
        $saved = $this->ads->book($this->find($complex, $row->ad_space_id), $request->validated(), $request->user(), $row->id);
        $this->desk->log($complex, 'ad_space', $row->ad_space_id, $request->user(), 'ویرایش قرارداد «'.$saved->brand.'»', 'قبل از این: '.$before);

        return response()->json(['message' => 'قرارداد به‌روز شد.']);
    }

    public function cancelBooking(CancelBookingRequest $request, int $booking): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->findBooking($complex, $booking);
        $reason = trim((string) $request->validated('reason'));
        if ($reason === '') {
            throw DomainException::invalid('دلیل لغو را بنویسید.', 'ads.reason', ['reason' => ['دلیل لغو را بنویسید.']]);
        }
        $this->ads->cancel($row, $reason);
        $this->desk->log($complex, 'ad_space', $row->ad_space_id, $request->user(), 'لغو قرارداد «'.$row->brand.'»', $reason);
        Audit::log('ad_space.cancelled', 'لغو رزرو فضای تبلیغاتی', $row);

        return response()->json(['message' => 'قرارداد لغو شد.']);
    }

    /** کارتِ قراردادِ لغوشده یا پایان‌یافته از صفحه برداشته می‌شود؛ تاریخچه می‌ماند */
    public function removeBookingCard(Request $request, int $booking): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->findBooking($complex, $booking);
        $this->ads->removeCard($row);
        $this->desk->log($complex, 'ad_space', $row->ad_space_id, $request->user(), 'برداشتن کارت قرارداد «'.$row->brand.'»', $this->range($row));

        return response()->json(['message' => 'کارت حذف شد؛ قرارداد در تاریخچه می‌ماند.']);
    }

    /** تصویر و سندِ خودِ فضا */
    public function addFile(ComplexFileRequest $request, int $space): JsonResponse
    {
        $complex = $this->requireComplex();

        return $this->attach($request, $complex, ComplexFile::AD_SPACE, $this->find($complex, $space)->id, $space);
    }

    /** قرارداد یا سندِ یک رزرو */
    public function addBookingFile(ComplexFileRequest $request, int $booking): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->findBooking($complex, $booking);

        return $this->attach($request, $complex, ComplexFile::AD_BOOKING, $row->id, $row->ad_space_id);
    }

    public function removeFile(Request $request, int $file): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->findFile($complex, $file);
        ComplexFiles::remove($row);
        $space = $row->owner_type === ComplexFile::AD_SPACE ? $row->owner_id : $this->findBooking($complex, $row->owner_id)->ad_space_id;
        $this->desk->log($complex, 'ad_space', $space, $request->user(), 'حذف فایل «'.$row->name.'»');

        return response()->json(['message' => 'فایل حذف شد.']);
    }

    public function file(int $file): Response
    {
        return ComplexFiles::serve($this->findFile($this->requireComplex(), $file, [ComplexFile::AD_RECEIPT]));
    }

    private function attach(ComplexFileRequest $request, Complex $complex, string $type, int $owner, int $space): JsonResponse
    {
        if (ComplexFiles::of($complex, $type, [$owner])->flatten()->count() >= AdSpaceDesk::FILES) {
            throw DomainException::invalid('هر مورد حداکثر '.Jalali::digits((string) AdSpaceDesk::FILES).' فایل دارد.', 'files.limit');
        }
        $file = ComplexFiles::add($complex, $type, $owner, $request->file('file'), $request->validated('description'), $request->user());
        $this->desk->log($complex, 'ad_space', $space, $request->user(), 'افزودن فایل «'.$file->name.'»');

        return response()->json(['message' => 'فایل اضافه شد.'], 201);
    }

    /** @return array<string, mixed> */
    private function present(Complex $complex, AdSpace $space): array
    {
        return AdSpacePresenter::space($space, AdSpaceDesk::live($complex)->where('ad_space_id', $space->id)->get(), ComplexFiles::of($complex, ComplexFile::AD_SPACE, [$space->id]), $this->taken([$space->id]));
    }

    /**
     * @param  list<int>  $spaces
     * @return Collection<int, AdReservation>
     */
    private function taken(array $spaces): Collection
    {
        return AdReservation::query()->whereIn('ad_space_id', $spaces)->occupying()->get()->toBase();
    }

    private function find(Complex $complex, int $id): AdSpace
    {
        return AdSpace::query()->where('complex_id', $complex->id)->whereNull('removed_at')->findOrFail($id);
    }

    /** رزروِ فضای حذف‌شده هم «نیست» */
    private function findBooking(Complex $complex, int $id): AdBooking
    {
        return AdBooking::query()->where('complex_id', $complex->id)->whereHas('space', fn ($q) => $q->whereNull('removed_at'))->findOrFail($id);
    }

    /** @param  list<string>  $also  رسیدِ واحد دیده می‌شود ولی حذف نه */
    private function findFile(Complex $complex, int $id, array $also = []): ComplexFile
    {
        return ComplexFile::query()->where('complex_id', $complex->id)->whereIn('owner_type', [ComplexFile::AD_SPACE, ComplexFile::AD_BOOKING, ...$also])->whereNull('removed_at')->findOrFail($id);
    }

    private function range(AdBooking $booking): string
    {
        return Jalali::date($booking->starts_on->toDateString()).' تا '.Jalali::date($booking->ends_on->toDateString());
    }
}
