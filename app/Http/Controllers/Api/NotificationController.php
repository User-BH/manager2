<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\NotificationHistoryRequest;
use App\Http\Requests\NotificationSoundRequest;
use App\Models\Announcement;
use App\Models\AnnouncementRead;
use App\Models\PlatformAnnouncement;
use App\Services\System\PlatformInbox;
use App\Support\Jalali;
use App\Support\Notifications;
use App\Support\SearchTerm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * زنگوله‌ی هدر.
 *
 * دو منبع دارد و **یک** فهرست: اطلاعیه‌های همگانی، و اعلان‌های شخصیِ لاراول
 * (مثل نتیجه‌ی بررسیِ رسید، از R12). نگرانیِ اولیه «دو فهرستِ موازی که از هم
 * جدا می‌افتند» بود؛ به‌جای ساختنِ فهرستِ دوم، هر دو در `Notifications` ادغام
 * می‌شوند و کاربر یک زنگوله و یک شمارنده می‌بیند.
 *
 * هر آیتم `kind` دارد (`announcement` یا `personal`) تا فرانت بداند کلیک روی
 * آن کجا باید ببرد.
 */
class NotificationController extends Controller
{
    /** سقفِ ادغامِ در-حافظه‌ی تاریخچه، از هر منبع. */
    private const HISTORY_CAP = 200;

    /** با جستجو یا تاریخ عقب‌تر هم دیده می‌شود */
    private const SEARCH_CAP = 2000;

    public function index(Request $request): JsonResponse
    {
        $user = Auth::user();
        $limit = min(max((int) $request->integer('limit', 3), 1), 10);

        // زنگوله‌ی سوپر ادمین همان آیتمِ «اعلان‌ها» ِ خودش است، نه اعلان‌های داشبوردِ مجتمع («جزئیات ۷»، بندِ ۴)
        if ($user->isSuperAdmin()) {
            return response()->json([...PlatformInbox::counts($user), 'items' => PlatformInbox::recent($user, $limit)]);
        }

        $recent = Notifications::recent($user, $limit);
        $readIds = Notifications::bellReadIds($user, $recent->pluck('id'));

        $announcements = $recent->map(fn (Announcement $a) => [
            'id' => 'a:'.$a->id,
            'kind' => 'announcement',
            'title' => $a->title,
            // متن کامل در دراپ‌داون جا نمی‌شود؛ خلاصه‌ی کوتاه کافی است
            'excerpt' => Str::limit(preg_replace('/\s+/u', ' ', $a->body), 90),
            'isPinned' => (bool) $a->is_pinned,
            'isRead' => in_array($a->id, $readIds, true),
            'publishedAt' => $a->published_at ? Jalali::date($a->published_at) : null,
            'announcementId' => $a->id,
        ])->all();

        /*
         * نخوانده‌ها اول، بعد بقیه — همان قاعده‌ای که پیش‌تر فقط برای
         * اطلاعیه‌ها بود، حالا روی فهرستِ ادغام‌شده اعمال می‌شود تا کاربر
         * چیزی را که شمارنده می‌شمارد بالای فهرست ببیند.
         */
        /*
         * پیام‌رسان یک سطرِ تجمیعی می‌گیرد، نه یک سطر به ازای هر پیام (R23b).
         * وضعیتِ خوانده‌شدنش در خودِ پیام‌رسان عوض می‌شود، پس اینجا فقط
         * نمایش داده می‌شود.
         */
        $messenger = Notifications::bellMessages($user);
        $platform = Notifications::platform($user, $limit, 70);

        $items = collect([
            ...($messenger > 0 ? [[
                'id' => 'm:unread',
                'kind' => 'messenger',
                'title' => 'پیام‌رسان',
                'excerpt' => $messenger.' پیام خوانده‌نشده دارید.',
                'isPinned' => false,
                'isRead' => false,
                'publishedAt' => null,
                'link' => '/messenger',
            ]] : []),
            ...$announcements,
            ...Notifications::personal($user, $limit),
            // پیامِ همگانیِ پلتفرم آخر: دعوت یا نتیجه‌ی پرداختِ شخصی را از جای محدودِ زنگوله بیرون نمی‌کند
            ...$platform,
        ])
            ->sortBy(fn (array $item) => $item['isRead'] ? 1 : 0)
            ->take($limit)
            ->values()
            ->all();

        return response()->json([
            // ⚠️ `$messenger` بالاتر حساب شده؛ بدونِ پاس‌دادنش همان کوئری
            // دوباره اجرا می‌شد (اندازه‌گیریِ R65)
            'unreadCount' => Notifications::unreadCount($user, $messenger),
            // نشانِ آدمک (۱۳/۵) با همان پاسخ به‌روز می‌شود: نظرسنجیِ زنگوله و هر «خوانده شد»
            ...Notifications::invitationCounts($user),
            'items' => $items,
        ]);
    }

    /**
     * تاریخچه‌ی کاملِ اعلان‌ها (R27).
     *
     * ─── چرا جدا از `index()` ───────────────────────────────────────────────
     * `index()` دراپ‌داونِ زنگوله را می‌سازد و عمداً سه تا پنج آیتم
     * برمی‌گرداند. تا امروز راهی برای دیدنِ بقیه نبود: اعلانی که کاربر
     * یک بار از دستش می‌داد، برای همیشه از دسترس خارج می‌شد. اینجا همان
     * دو منبع با صفحه‌بندیِ واقعی می‌آیند.
     */
    public function history(NotificationHistoryRequest $request): JsonResponse
    {
        $user = Auth::user();
        $perPage = 20;
        $page = max(1, $request->integer('page', 1));
        $range = $request->range();
        $search = trim((string) $request->validated('q'));
        $cap = $range !== null || $search !== '' ? self::SEARCH_CAP : self::HISTORY_CAP;

        /*
         * دو منبعِ متفاوت با ساختارِ متفاوت را نمی‌شود با یک کوئریِ SQL
         * صفحه‌بندی کرد. تعدادشان در عمل کوچک است (اطلاعیه‌های یک مجتمع و
         * اعلان‌های یک کاربر)، پس ادغام در حافظه انجام می‌شود — با سقفِ
         * صریح تا اگر روزی بزرگ شد، بی‌سروصدا کند نشود. جستجو هم همین‌جاست: متنِ
         * اعلانِ شخصی در JSON با نویسه‌های گریزخورده ذخیره می‌شود و LIKE پیدایش نمی‌کند.
         */
        $announcements = Announcement::query()
            ->visibleTo($user)
            ->notHiddenFor($user)
            ->when($range, fn ($q, array $between) => $q->whereBetween('published_at', $between))
            ->orderByDesc('published_at')
            ->limit($cap)
            ->get();

        $readIds = Notifications::bellReadIds($user, $announcements->pluck('id'));

        // در متنِ کامل می‌گردد، نه فقط در خلاصه‌ی کارت
        if ($search !== '') {
            $announcements = $announcements->filter(fn (Announcement $a): bool => SearchTerm::matches($a->title.' '.$a->body, $search));
        }

        $items = collect([
            ...$announcements->map(fn (Announcement $a) => [
                'id' => 'a:'.$a->id,
                'kind' => 'announcement',
                'title' => $a->title,
                'excerpt' => Str::limit(preg_replace('/\s+/u', ' ', $a->body), 160),
                'isRead' => in_array($a->id, $readIds, true),
                'publishedAt' => $a->published_at ? Jalali::dateTime($a->published_at) : null,
                // اطلاعیه‌ی منتشرنشده ته فهرست می‌نشیند، نه بالای آن
                'sortAt' => $a->published_at === null ? 0 : $a->published_at->timestamp,
                'announcementId' => $a->id,
                'link' => '/announcements/list?focus='.$a->id,
            ]),
            ...Notifications::personalHistory($user, $cap, $range),
            ...Notifications::platform($user, $cap, 2000, $range),
        ])
            ->when($search !== '', fn ($all) => $all->filter(fn (array $item): bool => $item['kind'] === 'announcement' || SearchTerm::matches($item['title'].' '.$item['excerpt'].' '.$item['publishedAt'], $search)))
            ->sortByDesc('sortAt')
            ->values();

        return response()->json([
            'items' => $items->forPage($page, $perPage)->values()->all(),
            'total' => $items->count(),
            'currentPage' => $page,
            'lastPage' => max(1, (int) ceil($items->count() / $perPage)),
            // همان عددِ زنگوله، با پیام‌رسان: «خواندن همه» تا وقتی عددی هست فعال است («جزئیات ۵»، بندِ ۷)
            'unreadCount' => Notifications::unreadCount($user),
            // نشانِ آدمک (۱۳/۵) با همان پاسخ به‌روز می‌شود: نظرسنجیِ زنگوله و هر «خوانده شد»
            ...Notifications::invitationCounts($user),
        ]);
    }

    /** خواندنِ یک اطلاعیه (کلیک روی آن در دراپ‌داون یا در فهرست). */
    public function read(Announcement $announcement): JsonResponse
    {
        $user = Auth::user();

        // اگر کاربر اجازه‌ی دیدن این اطلاعیه را ندارد، نباید بتواند علامتش بزند
        $this->authorize('view', $announcement);

        Notifications::markRead($announcement, $user);

        return response()->json([
            'unreadCount' => Notifications::unreadCount($user),
            ...Notifications::invitationCounts($user),
        ]);
    }

    /**
     * خواندنِ یک اعلانِ شخصی.
     *
     * جست‌وجو روی رابطه‌ی خودِ کاربر انجام می‌شود و نه روی کلِ جدول؛ این‌طور
     * کسی نمی‌تواند با حدسِ شناسه، اعلانِ کاربرِ دیگری را خوانده علامت بزند.
     */
    public function readPersonal(string $id): JsonResponse
    {
        $user = Auth::user();

        // همان دامنه‌ی فهرست: اعلانِ مجتمعِ دیگر در این زمینه نه دیده می‌شود نه خوانده (۱۲/۴)
        $notification = Notifications::inContext($user->notifications(), $user)->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        return response()->json([
            'unreadCount' => Notifications::unreadCount($user),
            ...Notifications::invitationCounts($user),
        ]);
    }

    public function readPlatform(int $id): JsonResponse
    {
        $user = Auth::user();
        Notifications::markPlatform($user, PlatformAnnouncement::query()->visibleTo($user)->findOrFail($id), 'read_at');

        return $this->counters();
    }

    /** حذف از فهرستِ همین حساب؛ منبع می‌ماند (مدیر ۲۵.۲) */
    public function hidePersonal(string $id): JsonResponse
    {
        $user = Auth::user();
        $notification = Notifications::inContext($user->notifications(), $user)->whereKey($id)->firstOrFail();
        $notification->forceFill(['hidden_at' => now(), 'read_at' => $notification->read_at ?? now()])->save();

        return $this->counters();
    }

    public function hideAnnouncement(Announcement $announcement): JsonResponse
    {
        $user = Auth::user();
        $this->authorize('view', $announcement);
        AnnouncementRead::updateOrCreate(['announcement_id' => $announcement->id, 'user_id' => $user->id], ['read_at' => now(), 'hidden_at' => now()]);

        return $this->counters();
    }

    public function hidePlatform(int $id): JsonResponse
    {
        $user = Auth::user();
        Notifications::markPlatform($user, PlatformAnnouncement::query()->visibleTo($user)->findOrFail($id), 'hidden_at');

        return $this->counters();
    }

    public function clear(): JsonResponse
    {
        $user = Auth::user();

        return $this->counters(['cleared' => $user->isSuperAdmin() ? PlatformInbox::markAll($user, hide: true) : Notifications::clearAll($user)]);
    }

    /**
     * @param  array<string, int>  $extra
     */
    private function counters(array $extra = []): JsonResponse
    {
        $user = Auth::user();

        if ($user->isSuperAdmin()) {
            return response()->json([...$extra, ...PlatformInbox::counts($user)]);
        }

        return response()->json([...$extra, 'unreadCount' => Notifications::unreadCount($user), ...Notifications::invitationCounts($user)]);
    }

    /** قطع و وصلِ صدای اعلان («جزئیات ۸»، بندِ ۵)؛ روی خودِ حساب، پس در سایت و اپ و همه‌ی داشبوردها یکی است */
    public function sound(NotificationSoundRequest $request): JsonResponse
    {
        $on = $request->boolean('enabled');
        $request->user()->forceFill(['notification_sound' => $on])->saveQuietly();

        return response()->json(['enabled' => $on, 'message' => $on ? 'صدای اعلان روشن شد.' : 'صدای اعلان قطع شد.']);
    }

    public function readAll(Request $request): JsonResponse
    {
        $user = Auth::user();
        if ($user->isSuperAdmin()) {
            return $this->counters(['marked' => PlatformInbox::markAll($user)]);
        }

        // «خواندن همه» ِ صفحه‌ی اطلاعیه‌ها فقط اطلاعیه‌ها را می‌خواند، نه اعلان‌های شخصی را
        if ($request->string('scope')->toString() === 'announcements') {
            return $this->counters(['marked' => Notifications::markAnnouncementsRead($user)]);
        }

        return $this->counters(['marked' => Notifications::readAll($user)]);
    }
}
