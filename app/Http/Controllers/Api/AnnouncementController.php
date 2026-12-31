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
use App\Models\PlatformAnnouncement;
use App\Services\Account\ManagerAuthority;
use App\Services\Messenger\AttachmentPolicy;
use App\Services\Operations\Audience;
use App\Services\Operations\ComplexFiles;
use App\Services\Platform\PlatformAudience;
use App\Support\Audit;
use App\Support\Jalali;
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
    /**
     * اطلاعیه‌های مجتمع و، در صفحه‌ی دیدن، اطلاعیه‌های تیم ساکنا برای همین داشبورد («جزئیات ۷»، بندِ ۵) در یک فهرست به ترتیبِ زمان.
     */
    public function index(Request $request): JsonResponse
    {
        $user = Auth::user();
        // از زنگوله یا جستجو آمده: همان اطلاعیه اول می‌آید، حتی اگر در صفحه‌های بعد باشد؛ «p12» اطلاعیه‌ی تیم ساکناست
        $focus = (string) $request->query('focus', '');

        // مدیر و مدیرِ فرعیِ دارای همین مجوز همه را می‌بینند تا پیگیری کنند (۱۶/۷)
        $manage = app(ManagerAuthority::class)->allows($user, ManagerPermission::Announcements);
        $own = Announcement::query()->when(! $manage, fn ($q) => $q->visibleTo($user))
            ->selectRaw("'own' as source, announcements.id as id, is_pinned, published_at")->toBase();
        $team = PlatformAnnouncement::query()->visibleTo($user)->withoutRead($user, onlyHidden: true)
            ->when($request->query('scope') === 'own', fn ($q) => $q->whereRaw('0 = 1'))
            ->selectRaw("'team' as source, platform_announcements.id as id, 0 as is_pinned, publish_at as published_at")->toBase();

        $page = DB::query()->fromSub($own->unionAll($team), 'listed')
            ->when(preg_match('/^(p?)(\d{1,18})$/', $focus, $target) === 1, fn ($q) => $q->orderByRaw('case when source = ? and id = ? then 0 else 1 end', [$target[1] === 'p' ? 'team' : 'own', (int) $target[2]]))
            ->orderByDesc('is_pinned')->orderByDesc('published_at')->orderByDesc('id')->paginate(15);
        $rows = collect($page->items());
        $ids = $rows->where('source', 'own')->pluck('id')->all();

        $announcements = Announcement::query()->with(['visibleUnits:units.id,unit_number', 'people:users.id,name'])->findMany($ids)->keyBy('id');
        // کدام‌یک از همین صفحه را کاربر خوانده است (یک کوئری، نه N کوئری)
        $readIds = Notifications::readIds($user, $ids);
        $files = $this->files($ids);
        $fromTeam = PlatformAnnouncement::query()->withExists(['reads as is_read' => fn ($q) => $q->where('user_id', $user->id)->where('complex_id', (int) $user->complex_id)->whereNotNull('read_at')])
            ->findMany($rows->where('source', 'team')->pluck('id'))->keyBy('id');

        return response()->json([
            'data' => $rows->map(fn (object $row): array => $row->source === 'team'
                ? self::presentTeam($fromTeam[$row->id])
                : $this->present($announcements[$row->id], in_array((int) $row->id, $readIds, true), $files))->values(),
            // فقط اطلاعیه‌ها؛ عددِ زنگوله پیام و اعلانِ شخصی هم دارد («جزئیات ۴»، بندِ ۱۲)
            'unreadCount' => Notifications::unreadAnnouncementCount($user) + Notifications::unreadPlatformCount($user),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
            'canManage' => $manage,
            'audienceOptions' => $this->audienceOptions(),
        ]);
    }

    /**
     * همان شکلِ اطلاعیه‌ی مجتمع، بی چیزی برای ویرایش؛ شناسه‌اش از جدولِ دیگری است و `fromTeam` مسیرِ خواندنش را جدا می‌کند.
     *
     * @return array<string, mixed>
     */
    private static function presentTeam(PlatformAnnouncement $a): array
    {
        return [
            'id' => $a->id, 'fromTeam' => true, 'title' => $a->publicTitle(), 'body' => $a->body, 'audience' => $a->audience, 'audienceLabel' => $a->kindLabel(),
            'isPinned' => false, 'isActive' => true, 'isRead' => (bool) $a->getAttribute('is_read'),
            'publishedAt' => $a->publish_at ? Jalali::dateTime($a->publish_at) : null, 'expiresOn' => null, 'expiresOnLabel' => null, 'isExpired' => false, 'editedAt' => null,
            'files' => [], 'recipients' => match ($a->audience) {
                PlatformAudience::MANAGERS, PlatformAudience::MANAGER => 'مدیر مجتمع',
                PlatformAudience::RESIDENTS => 'اعضای واحدها',
                PlatformAudience::COMPLEX => 'اعضای مجتمع',
                default => 'همه‌ی کاربران ساکنا',
            }, 'userIds' => [], 'unitIds' => [],
        ];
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
