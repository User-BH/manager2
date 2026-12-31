<?php

namespace App\Services\System;

use App\Models\PlatformEvent;
use App\Models\PlatformEventRead;
use App\Models\User;
use App\Support\DemoData;
use App\Support\Jalali;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * اعلان‌های سوپر ادمین («جزئیات ۷»، بندهای ۴ و ۸): زنگوله و آیتمِ «اعلان‌ها» از همین یک جا می‌خوانند، پس عدد و خوانده‌شدنشان همیشه یکی است.
 *
 * منبع فقط `platform_events` است. اعلانِ شخصیِ یک مدیر (پاسخِ تیکت، سلامتِ سامانه، ورود از دستگاهِ تازه) را `PlatformEvents::personal` همان‌جا
 * و فقط برای خودِ او می‌نویسد. حذف نمایشی است: رویداد برای مدیرِ دیگر می‌ماند.
 */
final class PlatformInbox
{
    /** @return Builder<PlatformEvent> */
    public static function visible(User $viewer): Builder
    {
        return PlatformEvent::query()
            ->where('is_demo', DemoData::seenBy($viewer))
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $viewer->id))
            ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $viewer->id)->whereNotNull('hidden_at'));
    }

    /** @return Builder<PlatformEvent> */
    public static function unread(User $viewer): Builder
    {
        return self::visible($viewer)->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $viewer->id)->whereNotNull('read_at'));
    }

    /** @return array<int, array<string, mixed>> همان شکلِ آیتم‌های زنگوله؛ نخوانده‌ها اول */
    public static function recent(User $viewer, int $limit): array
    {
        return self::visible($viewer)
            ->withExists(['reads as is_read' => fn ($q) => $q->where('user_id', $viewer->id)->whereNotNull('read_at')])
            ->orderBy('is_read')->latest('occurred_at')->latest('id')->limit($limit)->get()
            ->map(fn (PlatformEvent $e): array => [
                'id' => 'e:'.$e->id,
                'kind' => 'event',
                'title' => $e->title,
                'excerpt' => $e->summary ?? (PlatformEvent::TYPES[$e->type] ?? ''),
                'isPinned' => false,
                'isRead' => (bool) $e->getAttribute('is_read'),
                'publishedAt' => Jalali::dateTime($e->occurred_at),
                'link' => $e->url,
            ])->all();
    }

    /** @return array{unreadCount: int, pendingInvitations: int, unreadInvitations: int} */
    public static function counts(User $viewer): array
    {
        return ['unreadCount' => self::unread($viewer)->count(), 'pendingInvitations' => 0, 'unreadInvitations' => 0];
    }

    public static function mark(User $viewer, PlatformEvent $event, bool $hide = false): void
    {
        abort_unless(self::visible($viewer)->whereKey($event->id)->exists(), 404);
        PlatformEventRead::query()->updateOrCreate(
            ['platform_event_id' => $event->id, 'user_id' => $viewer->id],
            ['read_at' => now(), ...($hide ? ['hidden_at' => now()] : [])],
        );
    }

    /** خواندن یا پاک‌کردنِ همه، با دو پرسش؛ شمارِ رویدادها با ثبت‌نام‌ها بزرگ می‌شود */
    public static function markAll(User $viewer, bool $hide = false): int
    {
        $rows = $hide ? self::visible($viewer) : self::unread($viewer);
        $count = (clone $rows)->count();
        $now = now()->toDateTimeString();

        DB::transaction(function () use ($viewer, $rows, $hide, $now): void {
            if ($hide) {
                PlatformEventRead::query()->where('user_id', $viewer->id)->whereNull('hidden_at')
                    ->whereIn('platform_event_id', PlatformEvent::query()->where('is_demo', DemoData::seenBy($viewer))->select('id'))
                    ->update(['read_at' => $now, 'hidden_at' => $now]);
            }
            PlatformEventRead::query()->insertOrIgnoreUsing(
                ['platform_event_id', 'user_id', 'read_at', 'hidden_at'],
                $rows->selectRaw('platform_events.id, ?, ?, ?', [$viewer->id, $now, $hide ? $now : null]),
            );
        }, attempts: 3);

        return $count;
    }
}
