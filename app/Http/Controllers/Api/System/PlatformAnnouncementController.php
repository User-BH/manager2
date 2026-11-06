<?php

namespace App\Http\Controllers\Api\System;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CancelWithReasonRequest;
use App\Http\Requests\PlatformAudienceRequest;
use App\Http\Requests\SavePlatformAnnouncementRequest;
use App\Models\Complex;
use App\Models\PlatformAnnouncement;
use App\Services\Platform\PlatformAudience;
use App\Support\Audit;
use App\Support\Jalali;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * اطلاعیه‌ی رسمیِ تیم ساکنا (۱۴/۸؛ سندِ سوپر ادمین ۲۷–۳۰). تاریخچه با نویسنده، زمان، ویرایش و علتِ لغو؛ «دیده‌شده» شمارِ واقعیِ خوانده‌هاست و ادعای
 * تحویل نیست. لغو از اعلانِ همه بیرون می‌برد و ردیف می‌ماند.
 */
class PlatformAnnouncementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $page = PlatformAnnouncement::query()->with(['author:id,name', 'complex:id,name'])->withCount(['reads as seen_count' => fn ($q) => $q->whereNotNull('read_at')])
            ->latest('id')->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map(fn (PlatformAnnouncement $a) => [
                'id' => $a->id,
                'title' => $a->title,
                'body' => $a->body,
                'kind' => $a->kind,
                'kindLabel' => PlatformAnnouncement::KINDS[$a->kind] ?? $a->kind,
                'audience' => $a->audience,
                'complexId' => $a->complex_id,
                'audienceLabel' => PlatformAudience::label($a->audience, $a->complex?->name),
                'link' => $a->link,
                'status' => $a->status,
                'statusLabel' => $a->statusLabel(),
                'publishAt' => $a->publish_at ? Jalali::dateTime($a->publish_at) : null,
                'expiresAt' => $a->expires_at ? Jalali::dateTime($a->expires_at) : null,
                'editedAt' => $a->edited_at ? Jalali::dateTime($a->edited_at) : null,
                'cancelledAt' => $a->cancelled_at ? Jalali::dateTime($a->cancelled_at) : null,
                'cancelReason' => $a->cancel_reason,
                'author' => $a->author?->name,
                'seenCount' => (int) $a->getAttribute('seen_count'),
            ])->values(),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
            'kinds' => collect(PlatformAnnouncement::KINDS)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values(),
            'complexes' => Complex::query()->orderBy('name')->limit(500)->get(['id', 'name'])->map(fn (Complex $c) => ['value' => $c->id, 'label' => $c->name])->values(),
        ]);
    }

    /** تعدادِ حساب‌های هدف، پیش از انتشار (سند ۲۷) */
    public function preview(PlatformAudienceRequest $request): JsonResponse
    {
        $data = $request->validated();

        return response()->json(['count' => PlatformAudience::users($data['audience'], self::complexOf($data))->count()]);
    }

    public function store(SavePlatformAnnouncementRequest $request): JsonResponse
    {
        $data = $request->validated();
        $row = new PlatformAnnouncement([...$data, 'complex_id' => self::complexOf($data)]);
        $row->forceFill(['status' => PlatformAnnouncement::DRAFT, 'created_by' => $request->user()->id])->save();
        Audit::log('platform_announcement.created', 'ثبتِ پیش‌نویسِ اطلاعیه‌ی پلتفرم', $row);

        return response()->json(['message' => 'پیش‌نویس ثبت شد و هنوز کسی آن را نمی‌بیند.', 'id' => $row->id], 201);
    }

    public function update(SavePlatformAnnouncementRequest $request, PlatformAnnouncement $announcement): JsonResponse
    {
        if ($announcement->status === PlatformAnnouncement::CANCELLED) {
            throw DomainException::conflict('اطلاعیه‌ی لغوشده ویرایش نمی‌شود.', 'platform_announcement.cancelled');
        }

        $data = $request->validated();
        $announcement->fill([...$data, 'complex_id' => self::complexOf($data)]);
        if ($announcement->status === PlatformAnnouncement::PUBLISHED) {
            $announcement->edited_at = now();
        }
        $announcement->save();
        Audit::log('platform_announcement.updated', 'ویرایشِ اطلاعیه‌ی پلتفرم', $announcement);

        return response()->json(['message' => 'اطلاعیه به‌روز شد.']);
    }

    public function publish(PlatformAnnouncement $announcement): JsonResponse
    {
        if ($announcement->status !== PlatformAnnouncement::DRAFT) {
            throw DomainException::conflict('فقط پیش‌نویس منتشر می‌شود.', 'platform_announcement.not_draft');
        }

        $announcement->forceFill(['status' => PlatformAnnouncement::PUBLISHED, 'publish_at' => $announcement->publish_at ?? now()])->save();
        Audit::log('platform_announcement.published', 'انتشارِ اطلاعیه‌ی پلتفرم', $announcement);

        return response()->json(['message' => 'اطلاعیه منتشر شد و در اعلانِ مخاطبان می‌آید.']);
    }

    public function cancel(CancelWithReasonRequest $request, PlatformAnnouncement $announcement): JsonResponse
    {
        if ($announcement->status === PlatformAnnouncement::CANCELLED) {
            throw DomainException::conflict('این اطلاعیه پیش‌تر لغو شده است.', 'platform_announcement.cancelled');
        }

        $announcement->forceFill(['status' => PlatformAnnouncement::CANCELLED, 'cancelled_at' => now(), 'cancel_reason' => $request->validated('reason')])->save();
        Audit::log('platform_announcement.cancelled', 'لغوِ اطلاعیه‌ی پلتفرم', $announcement);

        return response()->json(['message' => 'اطلاعیه لغو شد و از اعلانِ مخاطبان بیرون رفت.']);
    }

    /** @param  array<string, mixed>  $data */
    private static function complexOf(array $data): ?int
    {
        return $data['audience'] === PlatformAudience::COMPLEX ? (int) $data['complex_id'] : null;
    }
}
