<?php

namespace App\Http\Controllers\Api;

use App\Enums\AnnouncementAudience;
use App\Enums\ManagerPermission;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnnouncementAttachmentRequest;
use App\Http\Requests\StoreAnnouncementRequest;
use App\Http\Resources\AnnouncementResource;
use App\Models\Announcement;
use App\Models\Unit;
use App\Services\Account\ManagerAuthority;
use App\Support\Audit;
use App\Support\Notifications;
use App\Support\Uploads;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class AnnouncementController extends Controller
{
    public function index(): JsonResponse
    {
        $user = Auth::user();

        // مدیر و مدیرِ فرعیِ دارای همین مجوز همه را می‌بینند تا پیگیری کنند (۱۶/۷)
        $manage = app(ManagerAuthority::class)->allows($user, ManagerPermission::Announcements);
        $announcements = Announcement::query()
            ->when(! $manage, fn ($q) => $q->visibleTo($user))
            ->orderByDesc('is_pinned')
            ->orderByDesc('published_at')
            ->paginate(15);

        // واحدهای مخاطب فقط برای مدیر و فقط اگر چنین اطلاعیه‌ای در همین صفحه هست
        if ($manage) {
            collect($announcements->items())->filter(fn (Announcement $a) => $a->audience === AnnouncementAudience::Units)->pipe(fn ($rows) => $rows->isEmpty() ? null : (new EloquentCollection($rows->all()))->load('visibleUnits:units.id'));
        }

        // کدام‌یک از همین صفحه را کاربر خوانده است (یک کوئری، نه N کوئری)
        $readIds = Notifications::readIds($user, collect($announcements->items())->pluck('id'));

        return response()->json([
            'data' => collect($announcements->items())
                ->map(fn (Announcement $a) => $this->present($a, in_array($a->id, $readIds, true)))->values(),
            'unreadCount' => Notifications::unreadCount($user),
            'meta' => [
                'currentPage' => $announcements->currentPage(),
                'lastPage' => $announcements->lastPage(),
                'total' => $announcements->total(),
            ],
            'canManage' => $manage,
            'audienceOptions' => collect(AnnouncementAudience::cases())
                ->map(fn ($c) => ['value' => $c->value, 'label' => $c->label()])->values(),
        ]);
    }

    public function store(StoreAnnouncementRequest $request): JsonResponse
    {
        $this->authorize('create', Announcement::class);
        $complex = $this->requireComplex();

        // قواعد در StoreAnnouncementRequest است؛ اینجا فقط داده‌ی معتبر می‌آید
        $data = $request->validated();
        $units = $this->audienceUnits($data, $complex->id);

        $announcement = DB::transaction(function () use ($data, $request, $units): Announcement {
            $row = Announcement::create([
                'title' => $data['title'],
                'body' => $data['body'],
                'audience' => AnnouncementAudience::from($data['audience']),
                'is_pinned' => $request->boolean('is_pinned'),
                'is_active' => true,
                'published_at' => now(),
                'created_by' => Auth::id(),
                'expires_on' => $data['expires_on'] ?? null,
            ]);
            $row->visibleUnits()->sync($units);

            return $row;
        });

        // نویسنده نباید بابت اطلاعیه‌ی خودش اعلان نخوانده بگیرد
        Notifications::markRead($announcement, Auth::user());

        return response()->json(['announcement' => $this->present($announcement)], 201);
    }

    public function update(StoreAnnouncementRequest $request, Announcement $announcement): JsonResponse
    {
        // اطلاعیه‌ی مجتمع دیگری نباید از راه دستکاری شناسه ویرایش شود؛
        // ComplexScope فهرست را محدود می‌کند ولی route-model-binding آن را دور می‌زند.
        $this->authorize('update', $announcement);

        $data = $request->validated();
        $units = $this->audienceUnits($data, $announcement->complex_id);
        $before = $announcement->only(['title', 'body']);

        DB::transaction(function () use ($announcement, $data, $request, $units): void {
            $announcement->update([
                'title' => $data['title'],
                'body' => $data['body'],
                'audience' => AnnouncementAudience::from($data['audience']),
                'is_pinned' => $request->boolean('is_pinned'),
                'is_active' => $request->boolean('is_active', true),
                'expires_on' => $data['expires_on'] ?? null,
            ]);
            $announcement->visibleUnits()->sync($units);
        });

        // اصلاحِ متن برای خواننده نشان داده می‌شود (واحد ۹۸)؛ سنجاق‌کردن اصلاح نیست
        if ($before !== $announcement->only(['title', 'body'])) {
            $announcement->forceFill(['edited_at' => now()])->save();
            Audit::log('announcement.edited', 'اصلاحِ متنِ اطلاعیه', $announcement, ['before_title' => $before['title']]);
        }

        return response()->json(['announcement' => $this->present($announcement->fresh())]);
    }

    public function destroy(Announcement $announcement): JsonResponse
    {
        // پیش از این فقط نقش بررسی می‌شد و نه مالکیتِ مجتمع — Policy هر دو را دارد
        $this->authorize('delete', $announcement);

        $announcement->delete();

        return response()->json(['message' => 'اطلاعیه حذف شد.']);
    }

    /** واحدهای قابلِ انتخاب برای فرمِ مدیر؛ جدا از فهرست تا هر بار خوانده نشود */
    public function units(): JsonResponse
    {
        $complex = $this->requireComplex();

        return response()->json(['units' => Unit::query()->where('complex_id', $complex->id)->orderByRaw('length(unit_number), unit_number')->limit(500)->get(['id', 'unit_number'])
            ->map(fn (Unit $u) => ['value' => $u->id, 'label' => 'واحد '.$u->unit_number])->values()]);
    }

    public function attach(AnnouncementAttachmentRequest $request, Announcement $announcement): JsonResponse
    {
        $this->authorize('update', $announcement);
        $file = $request->file('attachment');
        Uploads::keepIf($file, 'announcements/'.$announcement->complex_id, function (string $path) use ($announcement, $file): void {
            $announcement->forceFill(['attachment_path' => $path, 'attachment_name' => Uploads::safeOriginalName($file)])->save();
        });

        return response()->json(['message' => 'پیوست ذخیره شد.'], 201);
    }

    /** همان مرزِ دیدنِ اطلاعیه؛ منقضی یا مخاطبِ دیگر ۴۰۳ */
    public function attachment(Announcement $announcement): Response
    {
        $this->authorize('view', $announcement);
        abort_if($announcement->attachment_path === null, 404);

        return Uploads::serveAttachment($announcement->attachment_path, 'image', $announcement->attachment_name);
    }

    /**
     * واحدهای مخاطب: فقط از همین مجتمع.
     *
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    private function audienceUnits(array $data, int $complexId): array
    {
        if ($data['audience'] !== AnnouncementAudience::Units->value) {
            return [];
        }
        $units = Unit::query()->where('complex_id', $complexId)->whereIn('id', $data['unit_ids'] ?? [])->pluck('id')->all();
        if ($units === []) {
            throw ValidationException::withMessages(['unit_ids' => 'دستِ کم یک واحد انتخاب کنید.']);
        }

        return array_values($units);
    }

    /** اطلاعیه‌ی تازه‌ساخته‌شده برای خودِ نویسنده خوانده حساب می‌شود. */
    /**
     * شکلِ خروجی حالا در `AnnouncementResource` است.
     *
     * این متد فقط یک پلِ کوتاه مانده تا فراخوانی‌های موجود دست‌نخورده بمانند؛
     * نقطه‌ی حقیقتِ ساختار یکی است و افزودنِ فیلدِ تازه فقط همان‌جا انجام
     * می‌شود.
     */
    private function present(Announcement $a, bool $isRead = true): array
    {
        return (new AnnouncementResource($a, $isRead))->toArray(request());
    }
}
