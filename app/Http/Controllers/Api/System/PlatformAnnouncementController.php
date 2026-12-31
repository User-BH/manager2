<?php

namespace App\Http\Controllers\Api\System;

use App\Http\Controllers\Controller;
use App\Http\Requests\NotificationHistoryRequest;
use App\Http\Requests\PlatformAudienceRequest;
use App\Http\Requests\SavePlatformAnnouncementRequest;
use App\Models\PlatformAnnouncement;
use App\Models\User;
use App\Services\Platform\PlatformAudience;
use App\Support\Audit;
use App\Support\DemoData;
use App\Support\Jalali;
use App\Support\SearchTerm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * اطلاعیه‌ی تیم ساکنا (۱۴/۸؛ «جزئیات ۷»، بندِ ۵): فرستادن به داشبوردها، تاریخچه با روز و ماه و سال، و حذف. حذف اطلاعیه را از داشبوردِ گیرنده‌ها هم
 * برمی‌دارد و فقط ردِ audit می‌ماند. ادمینِ آزمایشی فقط به داشبوردهای آزمایشی می‌فرستد.
 */
class PlatformAnnouncementController extends Controller
{
    public function index(NotificationHistoryRequest $request): JsonResponse
    {
        $page = $this->mine($request->user())->with(['author:id,name', 'complex:id,name'])
            ->when($request->range(), fn (Builder $q, array $between) => $q->whereBetween(DB::raw('coalesce(publish_at, created_at)'), $between))
            ->when(filled($request->validated('q')), fn (Builder $q) => SearchTerm::loose($q, ['title', 'body', 'kind_label'], (string) $request->validated('q')))
            // هر حساب یک بار، هر چند داشبورد که آن را خوانده باشد
            ->addSelect(['seen_count' => DB::table('platform_announcement_reads')->whereColumn('platform_announcement_id', 'platform_announcements.id')
                ->whereNotNull('read_at')->selectRaw('count(distinct user_id)')])
            ->latest('id')->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map(fn (PlatformAnnouncement $a) => [
                'id' => $a->id,
                'title' => $a->title,
                'body' => $a->body,
                'kindLabel' => $a->kindLabel(),
                'audienceLabel' => PlatformAudience::label($a->audience, $a->complex?->name),
                'status' => $a->status,
                'statusLabel' => $a->statusLabel(),
                'publishAt' => Jalali::dateTime($a->publish_at ?? $a->created_at),
                'author' => $a->author?->name,
                'seenCount' => (int) $a->getAttribute('seen_count'),
            ])->values(),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
            'kinds' => collect(PlatformAnnouncement::KINDS)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values(),
        ]);
    }

    /** تعدادِ حساب‌های هدف، پیش از فرستادن (سند ۲۷) */
    public function preview(PlatformAudienceRequest $request): JsonResponse
    {
        return response()->json(['count' => $this->receivers($request->validated(), $request->user())]);
    }

    public function store(SavePlatformAnnouncementRequest $request): JsonResponse
    {
        $data = $request->validated();
        $receivers = $this->receivers($data, $request->user());
        if ($receivers === 0) {
            throw ValidationException::withMessages(['audience' => 'این گروه هنوز گیرنده‌ای ندارد.']);
        }

        $row = new PlatformAnnouncement([
            ...$data,
            'kind_label' => $data['kind'] === PlatformAnnouncement::OTHER ? $data['kind_label'] : null,
            'complex_id' => self::complexOf($data),
        ]);
        $row->forceFill([
            'status' => PlatformAnnouncement::PUBLISHED, 'publish_at' => now(), 'created_by' => $request->user()->id, 'is_demo' => DemoData::seenBy($request->user()),
        ])->save();
        Audit::log('platform_announcement.published', 'ارسال اطلاعیه‌ی تیم ساکنا', $row, ['title' => $row->title, 'audience' => $row->audience, 'receivers' => $receivers]);

        return response()->json(['message' => 'اطلاعیه برای '.Jalali::digits((string) $receivers).' نفر فرستاده شد.', 'id' => $row->id], 201);
    }

    public function destroy(Request $request, int $announcement): JsonResponse
    {
        $row = $this->mine($request->user())->findOrFail($announcement);
        $row->delete();
        Audit::log('platform_announcement.deleted', 'حذف اطلاعیه‌ی تیم ساکنا', null, ['title' => $row->title, 'audience' => $row->audience]);

        return response()->json(['message' => 'اطلاعیه حذف شد.']);
    }

    /** حذفِ کاملِ تاریخچه */
    public function clear(Request $request): JsonResponse
    {
        $count = $this->mine($request->user())->delete();
        Audit::log('platform_announcement.cleared', 'حذف کامل تاریخچه‌ی اطلاعیه‌ها', null, ['count' => $count]);

        return response()->json(['message' => 'تاریخچه‌ی اطلاعیه‌ها پاک شد.', 'deleted' => $count]);
    }

    /** @return Builder<PlatformAnnouncement> */
    private function mine(User $viewer): Builder
    {
        return PlatformAnnouncement::query()->select('platform_announcements.*')->where('is_demo', DemoData::seenBy($viewer));
    }

    /** @param  array<string, mixed>  $data */
    private function receivers(array $data, User $sender): int
    {
        return PlatformAudience::users($data['audience'], self::complexOf($data), DemoData::seenBy($sender))->count();
    }

    /** @param  array<string, mixed>  $data */
    private static function complexOf(array $data): ?int
    {
        return in_array($data['audience'], PlatformAudience::ONE_COMPLEX, true) ? (int) $data['complex_id'] : null;
    }
}
