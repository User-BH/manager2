<?php

namespace App\Http\Controllers\Api;

use App\Enums\AnnouncementAudience;
use App\Enums\ManagerPermission;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnnouncementFilesRequest;
use App\Http\Requests\StoreAnnouncementRequest;
use App\Http\Resources\AnnouncementResource;
use App\Models\Announcement;
use App\Models\Complex;
use App\Models\ComplexFile;
use App\Services\Account\ManagerAuthority;
use App\Services\Messenger\AttachmentPolicy;
use App\Services\Operations\Audience;
use App\Services\Operations\ComplexFiles;
use App\Support\Audit;
use App\Support\Notifications;
use App\Support\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class AnnouncementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = Auth::user();
        // از زنگوله یا جستجو آمده: همان اطلاعیه اول می‌آید، حتی اگر در صفحه‌های بعد باشد
        $focus = max(0, $request->integer('focus'));

        // مدیر و مدیرِ فرعیِ دارای همین مجوز همه را می‌بینند تا پیگیری کنند (۱۶/۷)
        $manage = app(ManagerAuthority::class)->allows($user, ManagerPermission::Announcements);
        $announcements = Announcement::query()
            ->when(! $manage, fn ($q) => $q->visibleTo($user))
            ->with(['visibleUnits:units.id,unit_number', 'people:users.id,name'])
            ->when($focus > 0, fn ($q) => $q->orderByRaw('case when id = ? then 0 else 1 end', [$focus]))
            ->orderByDesc('is_pinned')
            ->orderByDesc('published_at')
            ->paginate(15);

        // کدام‌یک از همین صفحه را کاربر خوانده است (یک کوئری، نه N کوئری)
        $readIds = Notifications::readIds($user, collect($announcements->items())->pluck('id'));

        $files = $this->files(collect($announcements->items())->pluck('id')->all());

        return response()->json([
            'data' => collect($announcements->items())
                ->map(fn (Announcement $a) => $this->present($a, in_array($a->id, $readIds, true), $files))->values(),
            // فقط اطلاعیه‌ها؛ عددِ زنگوله پیام و اعلانِ شخصی هم دارد («جزئیات ۴»، بندِ ۱۲)
            'unreadCount' => Notifications::unreadAnnouncementCount($user),
            'meta' => [
                'currentPage' => $announcements->currentPage(),
                'lastPage' => $announcements->lastPage(),
                'total' => $announcements->total(),
            ],
            'canManage' => $manage,
            'audienceOptions' => $this->audienceOptions(),
        ]);
    }

    /** برای صفحه‌ی ویرایش؛ همان مرزِ نوشتن */
    public function show(Announcement $announcement): JsonResponse
    {
        $this->authorize('update', $announcement);

        return response()->json(['announcement' => $this->present($announcement), 'audienceOptions' => $this->audienceOptions()]);
    }

    public function store(StoreAnnouncementRequest $request): JsonResponse
    {
        $this->authorize('create', Announcement::class);
        $complex = $this->requireComplex();

        // قواعد در StoreAnnouncementRequest است؛ اینجا فقط داده‌ی معتبر می‌آید
        $data = $request->validated();
        [$units, $people] = $this->audience($data, $complex);

        $announcement = DB::transaction(function () use ($data, $request, $units, $people): Announcement {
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
            $row->people()->sync($people);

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
        [$units, $people] = $this->audience($data, $this->requireComplex());
        $before = $announcement->only(['title', 'body']);

        DB::transaction(function () use ($announcement, $data, $request, $units, $people): void {
            $announcement->update([
                'title' => $data['title'],
                'body' => $data['body'],
                'audience' => AnnouncementAudience::from($data['audience']),
                'is_pinned' => $request->boolean('is_pinned'),
                'is_active' => $request->boolean('is_active', true),
                'expires_on' => $data['expires_on'] ?? null,
            ]);
            $announcement->visibleUnits()->sync($units);
            $announcement->people()->sync($people);
        });

        // اصلاحِ متن برای خواننده نشان داده می‌شود (واحد ۹۸)؛ سنجاق‌کردن اصلاح نیست
        if ($before !== $announcement->only(['title', 'body'])) {
            $announcement->forceFill(['edited_at' => now()])->save();
            Audit::log('announcement.edited', 'اصلاح متن اطلاعیه', $announcement, ['before_title' => $before['title']]);
        }

        return response()->json(['announcement' => $this->present($announcement->fresh())]);
    }

    public function destroy(Announcement $announcement): JsonResponse
    {
        // پیش از این فقط نقش بررسی می‌شد و نه مالکیتِ مجتمع — Policy هر دو را دارد
        $this->authorize('delete', $announcement);

        DB::transaction(function () use ($announcement): void {
            ComplexFile::query()->where('owner_type', ComplexFile::ANNOUNCEMENT)->where('owner_id', $announcement->id)->whereNull('removed_at')->update(['removed_at' => now()]);
            $announcement->delete();
        });
        Audit::log('announcement.deleted', 'حذف اطلاعیه', null, ['title' => $announcement->title, 'complex_id' => $announcement->complex_id]);

        return response()->json(['message' => 'اطلاعیه حذف شد.']);
    }

    /** تا سه فایل برای هر اطلاعیه؛ شمارش زیرِ قفلِ همان اطلاعیه */
    public function addFiles(AnnouncementFilesRequest $request, Announcement $announcement): JsonResponse
    {
        $this->authorize('update', $announcement);
        $uploads = $request->uploads();
        $kinds = array_map(fn (UploadedFile $f): array => [(string) AttachmentPolicy::kindOf($f), $f->getSize() ?: 0], $uploads);

        Uploads::keepAll($uploads, 'operations/'.$announcement->complex_id, fn (array $stored) => DB::transaction(function () use ($announcement, $stored, $kinds): void {
            $row = Announcement::query()->lockForUpdate()->findOrFail($announcement->id);
            $have = ComplexFile::query()->where('owner_type', ComplexFile::ANNOUNCEMENT)->where('owner_id', $row->id)->whereNull('removed_at')->count();
            if ($have + count($stored) > AnnouncementFilesRequest::MAX_FILES) {
                throw DomainException::invalid('هر اطلاعیه حداکثر سه فایل دارد.', 'announcements.files', ['files' => ['هر اطلاعیه حداکثر سه فایل دارد.']]);
            }
            foreach ($stored as $index => $file) {
                (new ComplexFile)->forceFill([
                    'complex_id' => $row->complex_id, 'owner_type' => ComplexFile::ANNOUNCEMENT, 'owner_id' => $row->id, 'kind' => $kinds[$index][0], 'size' => $kinds[$index][1],
                    'path' => $file['path'], 'name' => $file['name'], 'uploaded_by' => Auth::id(),
                ])->save();
            }
        }, attempts: 3));

        return response()->json(['message' => 'فایل‌ها ذخیره شد.'], 201);
    }

    public function removeFile(int $file): JsonResponse
    {
        [$row, $announcement] = $this->fileOf($file);
        $this->authorize('update', $announcement);
        ComplexFiles::remove($row);

        return response()->json(['message' => 'فایل حذف شد.']);
    }

    /** همان مرزِ دیدنِ اطلاعیه؛ منقضی یا مخاطبِ دیگر ۴۰۳ */
    public function file(int $file): Response
    {
        [$row, $announcement] = $this->fileOf($file);
        $this->authorize('view', $announcement);

        return ComplexFiles::serve($row);
    }

    /** @return array{0: ComplexFile, 1: Announcement} */
    private function fileOf(int $id): array
    {
        $row = ComplexFiles::find($this->requireComplex(), ComplexFile::ANNOUNCEMENT, $id);

        return [$row, Announcement::query()->findOrFail($row->owner_id)];
    }

    /**
     * @param  array<int, int>  $ids
     * @return Collection<int, \Illuminate\Database\Eloquent\Collection<int, ComplexFile>>
     */
    private function files(array $ids): Collection
    {
        return ComplexFile::query()->where('owner_type', ComplexFile::ANNOUNCEMENT)->whereIn('owner_id', $ids)->whereNull('removed_at')->orderBy('id')->get()->groupBy('owner_id')->toBase();
    }

    /** @return list<array{value: string, label: string}> */
    private function audienceOptions(): array
    {
        return array_map(fn (AnnouncementAudience $c): array => ['value' => $c->value, 'label' => $c->label()], AnnouncementAudience::cases());
    }

    /**
     * مخاطبِ مشخص فقط از همین مجتمع (`Audience`).
     *
     * @param  array<string, mixed>  $data
     * @return array{0: list<int>, 1: list<int>} واحدها و افراد
     */
    private function audience(array $data, Complex $complex): array
    {
        return match ($data['audience']) {
            AnnouncementAudience::Units->value => [Audience::units($complex, $data['unit_ids'] ?? []), []],
            AnnouncementAudience::People->value => [[], Audience::people($complex, $data['user_ids'] ?? [])],
            default => [[], []],
        };
    }

    /**
     * شکلِ خروجی در `AnnouncementResource` است؛ اطلاعیه‌ی تازه‌ساخته‌شده برای خودِ نویسنده خوانده حساب می‌شود.
     *
     * @param  Collection<int, \Illuminate\Database\Eloquent\Collection<int, ComplexFile>>|null  $files
     * @return array<string, mixed>
     */
    private function present(Announcement $a, bool $isRead = true, ?Collection $files = null): array
    {
        $files ??= $this->files([$a->id]);

        return (new AnnouncementResource($a, $isRead, $files->get($a->id)?->all() ?? []))->toArray(request());
    }
}
