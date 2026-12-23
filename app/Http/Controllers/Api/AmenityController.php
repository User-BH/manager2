<?php

namespace App\Http\Controllers\Api;

use App\Enums\AmenityKind;
use App\Enums\ManagerPermission;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\AmenityWeekRequest;
use App\Http\Requests\BookAmenityRequest;
use App\Http\Requests\CancelBookingRequest;
use App\Http\Requests\ComplexFileRequest;
use App\Http\Requests\SaveAmenityRequest;
use App\Models\Amenity;
use App\Models\AmenityBooking;
use App\Models\Complex;
use App\Models\ComplexFile;
use App\Services\Operations\AmenityDesk;
use App\Services\Operations\ComplexFiles;
use App\Services\Operations\OperationsDesk;
use App\Services\Operations\ServiceSchedule;
use App\Support\Audit;
use App\Support\Jalali;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/**
 * رزروِ مشاعات (۱۶/۱۰؛ سندهای مدیر و واحد). دیدن و رزرو برای هر عضو؛ ساختن، ویرایش، حذف و دیدنِ رزروکننده‌ها با مدیرِ اصلی یا
 * مدیرِ فرعیِ دارای مجوزِ «رزروِ مشاعات». قاعده‌های رزرو در `AmenityDesk`.
 */
class AmenityController extends Controller
{
    public function __construct(private readonly AmenityDesk $amenities, private readonly OperationsDesk $desk) {}

    public function index(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $manage = $this->desk->canManage($complex, $request->user(), ManagerPermission::Amenities);
        $rows = Amenity::query()->where('complex_id', $complex->id)->whereNull('removed_at')
            ->when(! $manage, fn ($q) => $q->where('is_active', true))
            ->withCount(['bookings as upcoming_count' => fn ($q) => $q->where('status', AmenityBooking::BOOKED)->where('starts_at', '>', now())])
            ->orderByDesc('is_active')->orderBy('name')->limit(100)->get();
        $files = ComplexFiles::of($complex, ComplexFile::AMENITY, $rows->modelKeys());

        return response()->json([
            'data' => $rows->map(fn (Amenity $a) => $this->present($a, $files, $manage))->values(),
            'can' => ['manage' => $manage],
            'kinds' => AmenityKind::options(),
        ]);
    }

    /** یک مشاع با هفت روز نوبت */
    public function show(AmenityWeekRequest $request, int $amenity): JsonResponse
    {
        $complex = $this->requireComplex();
        $manage = $this->desk->canManage($complex, $request->user(), ManagerPermission::Amenities);
        $row = $this->find($complex, $amenity, $manage);

        $today = ServiceSchedule::today();
        $last = $this->amenities->lastDay($row);
        $from = CarbonImmutable::parse($request->validated('from') ?? $today->toDateString(), Jalali::zone())->startOfDay();
        $from = $from->lt($today) ? $today : ($from->gt($last) ? $last : $from);

        return response()->json([
            'amenity' => $this->present($row, ComplexFiles::of($complex, ComplexFile::AMENITY, [$row->id]), $manage),
            'days' => $row->external_url === null && $row->is_active ? $this->amenities->week($row, $request->user(), $from) : [],
            'from' => $from->toDateString(),
            'previous' => $from->gt($today) ? $from->subDays(7)->max($today)->toDateString() : null,
            'next' => $from->addDays(7)->lte($last) ? $from->addDays(7)->toDateString() : null,
            'can' => ['manage' => $manage],
        ]);
    }

    public function store(SaveAmenityRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $amenity = new Amenity($request->fields());
        $amenity->forceFill(['complex_id' => $complex->id, 'created_by' => $request->user()->id])->save();
        $this->desk->log($complex, 'amenity', $amenity->id, $request->user(), 'ایجادِ مشاع');
        Audit::log('amenity.created', 'ایجادِ مشاع', $amenity);

        return response()->json(['message' => 'مشاع ایجاد شد.', 'id' => $amenity->id], 201);
    }

    /** رزروهای پیشین سرِ جای خودشان می‌مانند؛ برنامه‌ی تازه فقط نوبت‌های بعدی را می‌سازد */
    public function update(SaveAmenityRequest $request, int $amenity): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->find($complex, $amenity, true);
        $row->update($request->fields());
        $this->desk->log($complex, 'amenity', $row->id, $request->user(), 'ویرایشِ مشاع');
        Audit::log('amenity.updated', 'ویرایشِ مشاع', $row);

        return response()->json(['message' => 'مشاع به‌روز شد. رزروهای ثبت‌شده تغییری نکردند.']);
    }

    public function destroy(Request $request, int $amenity): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->find($complex, $amenity, true);
        $cancelled = $this->amenities->remove($complex, $row, $request->user());
        Audit::log('amenity.removed', 'حذفِ مشاع', $row, ['cancelled' => $cancelled]);

        return response()->json(['message' => $cancelled > 0 ? 'مشاع حذف شد و '.Jalali::digits((string) $cancelled).' رزروِ پیشِ رو لغو و به رزروکننده‌ها خبر داده شد.' : 'مشاع حذف شد.']);
    }

    public function book(BookAmenityRequest $request, int $amenity): JsonResponse
    {
        $complex = $this->requireComplex();
        $booking = $this->amenities->book($complex, $this->find($complex, $amenity, false), $request->user(), $request->validated('date'), $request->validated('time'));

        return response()->json(['message' => 'رزرو شد: '.Jalali::dateTime($booking->starts_at), 'id' => $booking->id], 201);
    }

    /** رزروهای خودِ حساب با وضعیت */
    public function mine(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $page = AmenityBooking::query()->where('complex_id', $complex->id)->where('user_id', $request->user()->id)
            ->with('amenity')->orderByDesc('starts_at')->orderByDesc('id')->paginate(15);

        return response()->json([
            'data' => collect($page->items())->map(fn (AmenityBooking $b) => $this->booking($b))->values(),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** «مدیر باید ببیند که چه افرادی مشاعاتِ ایجادشده را رزرو کرده‌اند» */
    public function bookings(Request $request, int $amenity): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->find($complex, $amenity, true);
        $past = $request->boolean('past');
        $page = $row->bookings()->with(['user:id,name,phone', 'unit:id,unit_number', 'amenity'])
            ->where('ends_at', $past ? '<=' : '>', now())
            ->orderBy('starts_at', $past ? 'desc' : 'asc')->orderBy('id')->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map(fn (AmenityBooking $b) => [
                ...$this->booking($b),
                'person' => $b->user->name ?? 'حسابِ حذف‌شده',
                'phone' => $b->user?->phone,
                'unit' => $b->unit ? 'واحد '.$b->unit->unit_number : 'مدیریت',
            ])->values(),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** رزروکننده مالِ خودش را، مدیر هر رزروی را؛ رزروِ دیگری برای عضو «نیست» */
    public function cancel(CancelBookingRequest $request, int $booking): JsonResponse
    {
        $complex = $this->requireComplex();
        $manage = $this->desk->canManage($complex, $request->user(), ManagerPermission::Amenities);
        $row = AmenityBooking::query()->where('complex_id', $complex->id)
            ->when(! $manage, fn ($q) => $q->where('user_id', $request->user()->id))->findOrFail($booking);
        $this->amenities->cancel($complex, $row, $request->user(), $manage, $request->validated('reason'));

        return response()->json(['message' => 'رزرو لغو شد و نوبت آزاد است.']);
    }

    public function addFile(ComplexFileRequest $request, int $amenity): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->find($complex, $amenity, true);
        if (ComplexFile::query()->where('owner_type', ComplexFile::AMENITY)->where('owner_id', $row->id)->whereNull('removed_at')->count() >= ComplexFiles::PER_RECORD) {
            throw DomainException::invalid('هر مشاع حداکثر '.Jalali::digits((string) ComplexFiles::PER_RECORD).' فایل دارد.', 'files.limit');
        }
        ComplexFiles::add($complex, ComplexFile::AMENITY, $row->id, $request->file('file'), $request->validated('description'), $request->user());

        return response()->json(['message' => 'فایل اضافه شد.'], 201);
    }

    public function removeFile(int $file): JsonResponse
    {
        ComplexFiles::remove(ComplexFiles::find($this->requireComplex(), ComplexFile::AMENITY, $file));

        return response()->json(['message' => 'فایل حذف شد.']);
    }

    public function file(Request $request, int $file): Response
    {
        $complex = $this->requireComplex();
        $row = ComplexFiles::find($complex, ComplexFile::AMENITY, $file);
        $this->find($complex, $row->owner_id, $this->desk->canManage($complex, $request->user(), ManagerPermission::Amenities));

        return ComplexFiles::serve($row);
    }

    private function find(Complex $complex, int $id, bool $manage): Amenity
    {
        return Amenity::query()->where('complex_id', $complex->id)->whereNull('removed_at')
            ->when(! $manage, fn ($q) => $q->where('is_active', true))->findOrFail($id);
    }

    /**
     * @param  Collection<int, \Illuminate\Database\Eloquent\Collection<int, ComplexFile>>  $files
     * @return array<string, mixed>
     */
    private function present(Amenity $a, Collection $files, bool $manage): array
    {
        $own = ($files[$a->id] ?? collect())->map(fn (ComplexFile $f) => ComplexFiles::present($f, '/api/v1/amenities/files'))->values();

        return [
            'id' => $a->id,
            'name' => $a->name,
            'kind' => $a->kind->value,
            'kindLabel' => $a->kind->label(),
            'description' => $a->description,
            'location' => $a->location,
            'cover' => $own->firstWhere('kind', 'image')['url'] ?? null,
            'files' => $own,
            'schedule' => (object) $a->schedule,
            'days' => array_values(array_map(fn (int $day) => ServiceSchedule::WEEKDAYS[$day], array_filter(array_keys(ServiceSchedule::WEEKDAYS), fn (int $day) => isset($a->schedule[$day])))),
            'slotMinutes' => $a->slot_minutes,
            'gapMinutes' => $a->gap_minutes,
            'capacity' => $a->capacity,
            'slotsPerDay' => $a->slots_per_day,
            'limitDays' => $a->limit_days,
            'limitPeriod' => $a->limit_period,
            'advanceDays' => $a->advance_days,
            'cancelHours' => $a->cancel_hours,
            'externalUrl' => $a->external_url,
            'isActive' => $a->is_active,
            ...($manage ? ['upcomingCount' => (int) ($a->getAttribute('upcoming_count') ?? 0)] : []),
        ];
    }

    /** @return array<string, mixed> */
    private function booking(AmenityBooking $b): array
    {
        $start = ServiceSchedule::local($b->starts_at);
        $open = $b->status === AmenityBooking::BOOKED && $b->starts_at->isFuture();

        return [
            'id' => $b->id,
            'amenity' => $b->amenity->name ?? '—',
            'date' => Jalali::date($start->toDateString()),
            'weekday' => ServiceSchedule::WEEKDAYS[$start->dayOfWeek],
            'time' => $start->format('H:i').' تا '.ServiceSchedule::local($b->ends_at)->format('H:i'),
            'status' => $b->status === AmenityBooking::CANCELLED ? 'cancelled' : ($open ? 'booked' : 'done'),
            'statusLabel' => $b->status === AmenityBooking::CANCELLED ? 'لغو شد' : ($open ? 'رزرو شده' : 'گذشته'),
            'reason' => $b->cancel_reason,
            'canCancel' => $open,
        ];
    }
}
