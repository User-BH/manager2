<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CancelBookingRequest;
use App\Http\Requests\ComplexFileRequest;
use App\Http\Requests\SaveAdBookingRequest;
use App\Http\Requests\SaveAdSpaceRequest;
use App\Models\AdBooking;
use App\Models\AdSpace;
use App\Models\Complex;
use App\Models\ComplexFile;
use App\Services\Operations\AdSpaceDesk;
use App\Services\Operations\ComplexFiles;
use App\Services\Operations\OperationsDesk;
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
    public function __construct(private readonly AdSpaceDesk $ads, private readonly OperationsDesk $desk) {}

    public function index(): JsonResponse
    {
        $complex = $this->requireComplex();
        $spaces = AdSpace::query()->where('complex_id', $complex->id)->whereNull('removed_at')->orderByDesc('is_active')->orderBy('name')->limit(200)->get();
        $next = AdSpaceDesk::live($complex)->whereIn('ad_space_id', $spaces->modelKeys())->get()->groupBy('ad_space_id');
        $files = ComplexFiles::of($complex, ComplexFile::AD_SPACE, $spaces->modelKeys());

        return response()->json(['data' => $spaces->map(fn (AdSpace $s) => $this->present($s, $next->get($s->id)?->first(), $files))->values()]);
    }

    /** یک فضا با همه‌ی رزروها، فایل‌ها و تاریخچه‌ی فعالیت */
    public function show(int $space): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->find($complex, $space);
        $bookings = AdBooking::query()->where('ad_space_id', $row->id)->orderByDesc('starts_on')->orderByDesc('id')->limit(200)->get();
        $contracts = ComplexFiles::of($complex, ComplexFile::AD_BOOKING, $bookings->modelKeys());

        return response()->json([
            'space' => $this->present($row, AdSpaceDesk::live($complex)->where('ad_space_id', $row->id)->first(), ComplexFiles::of($complex, ComplexFile::AD_SPACE, [$row->id])),
            'bookings' => $bookings->map(fn (AdBooking $b) => [
                ...$this->booking($b),
                'files' => $contracts->get($b->id, collect())->map(fn (ComplexFile $f) => ComplexFiles::present($f, '/api/v1/ad-spaces/files'))->values(),
            ])->values(),
            'history' => $this->desk->history('ad_space', $row->id, true),
        ]);
    }

    public function store(SaveAdSpaceRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $space = new AdSpace($request->validated());
        $space->forceFill(['complex_id' => $complex->id, 'created_by' => $request->user()->id])->save();
        $this->desk->log($complex, 'ad_space', $space->id, $request->user(), 'ایجادِ فضا');
        Audit::log('ad_space.created', 'ایجادِ فضای تبلیغاتی', $space);

        return response()->json(['message' => 'فضای تبلیغاتی ایجاد شد.', 'id' => $space->id], 201);
    }

    public function update(SaveAdSpaceRequest $request, int $space): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->find($complex, $space);
        $row->update($request->validated());
        $this->desk->log($complex, 'ad_space', $row->id, $request->user(), 'ویرایشِ مشخصات');
        Audit::log('ad_space.updated', 'ویرایشِ فضای تبلیغاتی', $row);

        return response()->json(['message' => 'تغییرات ذخیره شد.']);
    }

    public function destroy(Request $request, int $space): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->find($complex, $space);
        $cancelled = $this->ads->remove($row);
        $this->desk->log($complex, 'ad_space', $row->id, $request->user(), 'حذفِ فضا');
        Audit::log('ad_space.removed', 'حذفِ فضای تبلیغاتی', $row, ['cancelled' => $cancelled]);

        return response()->json(['message' => $cancelled > 0 ? 'فضا حذف شد و '.Jalali::digits((string) $cancelled).' رزروش لغو شد.' : 'فضا حذف شد.']);
    }

    public function book(SaveAdBookingRequest $request, int $space): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->find($complex, $space);
        $booking = $this->ads->book($row, $request->validated(), $request->user());
        $this->desk->log($complex, 'ad_space', $row->id, $request->user(), 'رزرو برای «'.$booking->brand.'»', $this->range($booking));
        Audit::log('ad_space.booked', 'رزروِ فضای تبلیغاتی', $row, ['booking' => $booking->id]);

        return response()->json(['message' => 'فضا رزرو شد: '.$this->range($booking), 'id' => $booking->id], 201);
    }

    public function updateBooking(SaveAdBookingRequest $request, int $booking): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->findBooking($complex, $booking);
        $before = $row->brand.' · '.$this->range($row);
        $saved = $this->ads->book($this->find($complex, $row->ad_space_id), $request->validated(), $request->user(), $row->id);
        $this->desk->log($complex, 'ad_space', $row->ad_space_id, $request->user(), 'ویرایشِ رزروِ «'.$saved->brand.'»', 'پیش از این: '.$before);

        return response()->json(['message' => 'رزرو به‌روز شد.']);
    }

    public function cancelBooking(CancelBookingRequest $request, int $booking): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->findBooking($complex, $booking);
        $reason = trim((string) $request->validated('reason'));
        if ($reason === '') {
            throw DomainException::invalid('دلیلِ لغو را بنویسید.', 'ads.reason', ['reason' => ['دلیلِ لغو را بنویسید.']]);
        }
        $this->ads->cancel($row, $reason);
        $this->desk->log($complex, 'ad_space', $row->ad_space_id, $request->user(), 'لغوِ رزروِ «'.$row->brand.'»', $reason);
        Audit::log('ad_space.cancelled', 'لغوِ رزروِ فضای تبلیغاتی', $row);

        return response()->json(['message' => 'رزرو لغو شد.']);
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
        $this->desk->log($complex, 'ad_space', $space, $request->user(), 'حذفِ فایلِ «'.$row->name.'»');

        return response()->json(['message' => 'فایل حذف شد.']);
    }

    public function file(int $file): Response
    {
        return ComplexFiles::serve($this->findFile($this->requireComplex(), $file));
    }

    private function attach(ComplexFileRequest $request, Complex $complex, string $type, int $owner, int $space): JsonResponse
    {
        if (ComplexFiles::of($complex, $type, [$owner])->flatten()->count() >= ComplexFiles::PER_RECORD) {
            throw DomainException::invalid('هر مورد حداکثر '.Jalali::digits((string) ComplexFiles::PER_RECORD).' فایل دارد.', 'files.limit');
        }
        $file = ComplexFiles::add($complex, $type, $owner, $request->file('file'), $request->validated('description'), $request->user());
        $this->desk->log($complex, 'ad_space', $space, $request->user(), 'افزودنِ فایلِ «'.$file->name.'»');

        return response()->json(['message' => 'فایل اضافه شد.'], 201);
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

    private function findFile(Complex $complex, int $id): ComplexFile
    {
        return ComplexFile::query()->where('complex_id', $complex->id)->whereIn('owner_type', [ComplexFile::AD_SPACE, ComplexFile::AD_BOOKING])->whereNull('removed_at')->findOrFail($id);
    }

    private function range(AdBooking $booking): string
    {
        return Jalali::date($booking->starts_on->toDateString()).' تا '.Jalali::date($booking->ends_on->toDateString());
    }

    /**
     * @param  Collection<int, \Illuminate\Database\Eloquent\Collection<int, ComplexFile>>  $files
     * @return array<string, mixed>
     */
    private function present(AdSpace $space, ?AdBooking $next, Collection $files): array
    {
        $status = AdSpaceDesk::status($space, $next);
        $own = $files->get($space->id, collect())->map(fn (ComplexFile $f) => ComplexFiles::present($f, '/api/v1/ad-spaces/files'))->values();

        return [
            'id' => $space->id,
            'name' => $space->name,
            'location' => $space->location,
            'description' => $space->description,
            'monthlyRial' => $space->monthly_rial,
            'isActive' => $space->is_active,
            'status' => $status,
            'statusLabel' => AdSpaceDesk::LABELS[$status][0],
            'statusColor' => AdSpaceDesk::LABELS[$status][1],
            'cover' => $own->firstWhere('kind', 'image')['url'] ?? null,
            'files' => $own,
            'booking' => $next ? $this->booking($next) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function booking(AdBooking $booking): array
    {
        [$label, $color] = AdSpaceDesk::bookingStatus($booking);

        return [
            'id' => $booking->id,
            'brand' => $booking->brand,
            'contactName' => $booking->contact_name,
            'contactPhone' => $booking->contact_phone,
            'amountRial' => $booking->amount_rial,
            'startsOn' => $booking->starts_on->toDateString(),
            'endsOn' => $booking->ends_on->toDateString(),
            'startLabel' => Jalali::date($booking->starts_on->toDateString()),
            'endLabel' => Jalali::date($booking->ends_on->toDateString()),
            'days' => (int) $booking->starts_on->diffInDays($booking->ends_on) + 1,
            'note' => $booking->note,
            'statusLabel' => $label,
            'statusColor' => $color,
            'canEdit' => $booking->cancelled_at === null,
            'cancelReason' => $booking->cancel_reason,
        ];
    }
}
