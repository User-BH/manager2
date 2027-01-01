<?php

namespace App\Support;

use App\Models\Announcement;
use App\Models\AnnouncementRead;
use App\Models\ComplexInvitation;
use App\Models\Message;
use App\Models\PlatformAnnouncement;
use App\Models\PlatformAnnouncementRead;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * منطق مشترک اعلان‌ها.
 *
 * زنگوله‌ی هدر، دراپ‌داون آن و صفحه‌ی اطلاعیه‌ها هر سه از اینجا می‌خوانند تا
 * تعریف «نخوانده» در هر سه یکی بماند؛ اگر هر کدام قید خودش را داشت،
 * شمارنده می‌توانست عددی نشان بدهد که کاربر راهی برای صفر کردنش نداشت.
 *
 * ─── دو منبع، یک فهرست (R12) ───────────────────────────────────────────────
 * از R12 علاوه بر اطلاعیه‌ها، اعلان‌های شخصیِ لاراول هم داریم (مثل «رسید شما
 * تایید شد»). تصمیمِ اولیه این بود که جدولِ جدا ساخته نشود «تا دو فهرستِ
 * موازی که از هم جدا می‌افتند به وجود نیاید» — و آن نگرانی درست بود.
 *
 * پس دو فهرست نساختیم: همین کلاس هر دو منبع را در **یک** خروجی ادغام
 * می‌کند. کاربر یک زنگوله و یک شمارنده می‌بیند، و «همه را خواندم» هر دو را
 * با هم صفر می‌کند.
 *
 * تفاوتِ ذاتی‌شان همچنان محفوظ است: اطلاعیه همگانی است و وضعیتِ خواندنش در
 * `announcement_reads` است؛ اعلانِ شخصی مالِ یک کاربر است و در ستونِ
 * `read_at` خودش.
 */
class Notifications
{
    /**
     * مجموعِ نخوانده‌ها از هر سه منبع — همان عددی که روی زنگوله می‌نشیند.
     *
     * ⚠️ `$messenger` برای وقتی است که فراخواننده همین عدد را **همین حالا**
     * حساب کرده باشد (R65).
     *
     * ─── چرا لازم شد ───────────────────────────────────────────────────────
     * اندازه‌گیریِ R65 نشان داد `GET /notifications` — پرترافیک‌ترین مسیرِ
     * احراز هویت‌شده، چون هر کاربرِ واردشده هر شصت ثانیه می‌زندش — همان
     * کوئریِ شمارشِ پیام‌رسان را **دو بار** اجرا می‌کند: یک بار برای ساختنِ
     * سطرِ فهرست و یک بار همین‌جا. دو کوئریِ کاملاً یکسان، در یک درخواست.
     *
     * پارامتر اختیاری است تا هفت فراخوانیِ دیگر دست‌نخورده بمانند.
     */
    public static function unreadCount(User $user, ?int $messenger = null): int
    {
        /*
         * ۱۴/۸: سه شمارش در یک کوئری. این مسیر هر دقیقه زده می‌شود و بودجه‌ی کوئری دارد؛ منبعِ سوم (اطلاعیه‌ی پلتفرم) رفت‌وبرگشتِ تازه نمی‌سازد.
         */
        $counts = DB::query()
            ->selectSub(self::sinceMark(self::unreadAnnouncements($user), $user)->selectRaw('count(*)'), 'announcements')
            ->selectSub(self::unreadPlatform($user)->selectRaw('count(*)'), 'platform')
            ->selectSub(self::inContext($user->unreadNotifications()->getQuery(), $user)->selectRaw('count(*)'), 'personal')
            ->first();

        return (int) $counts->announcements + (int) $counts->platform + (int) $counts->personal
            + ($messenger ?? self::bellMessages($user));
    }

    /** پیام‌های نخوانده‌ای که پس از آخرین «خواندن همه» رسیده‌اند؛ عددِ خودِ پیام‌رسان `messengerUnread` است */
    public static function bellMessages(User $user): int
    {
        return $user->complex_id === null ? 0 : self::unreadMessages($user)
            ->whereNotExists(self::mark($user)->selectRaw('1')->whereColumn('message_id', '>=', 'messages.id'))
            ->count();
    }

    /**
     * فقط اطلاعیه‌های پس از آخرین «خواندن همه» ِ زنگوله.
     *
     * @param  Builder<Announcement>  $query
     * @return Builder<Announcement>
     */
    private static function sinceMark(Builder $query, User $user): Builder
    {
        return $query->whereNotExists(self::mark($user)->selectRaw('1')->whereColumn('read_until', '>=', 'announcements.published_at'));
    }

    private static function mark(User $user): \Illuminate\Database\Query\Builder
    {
        return DB::table('notification_marks')->where('user_id', $user->id)->where('complex_id', (int) $user->complex_id);
    }

    /**
     * «خواندن همه» ِ زنگوله («جزئیات ۵»، بندِ ۷): همه‌ی اعلان‌ها خوانده می‌شوند، ولی پیام‌رسان، اطلاعیه‌ها و پشتیبانی عددِ خودشان را
     * نگه می‌دارند — آن‌ها در بخشِ خودشان خوانده می‌شوند.
     */
    public static function readAll(User $user): int
    {
        $before = self::unreadCount($user);
        foreach (self::unreadPlatform($user)->limit(500)->get(['id']) as $row) {
            self::markPlatform($user, $row, 'read_at');
        }
        self::markAllPersonalRead($user);
        if ($user->complex_id !== null) {
            DB::table('notification_marks')->upsert([
                'user_id' => $user->id, 'complex_id' => $user->complex_id, 'read_until' => now(),
                'message_id' => (int) Message::where('complex_id', $user->complex_id)->max('id'),
            ], ['user_id', 'complex_id'], ['read_until', 'message_id']);
        }

        return $before;
    }

    /** @return Builder<Announcement> */
    private static function unreadAnnouncements(User $user): Builder
    {
        return Announcement::query()->visibleTo($user)->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->id));
    }

    /** @return Builder<PlatformAnnouncement> */
    private static function unreadPlatform(User $user): Builder
    {
        return PlatformAnnouncement::query()->visibleTo($user)
            ->withoutRead($user);
    }

    /**
     * اعلان‌های شخصیِ **همین زمینه** (مرحلهٔ ۱۲ · فاز ۴؛ بندهای ۱۹ و ۲۰ ِ سندِ هسته).
     *
     * اعلانِ لاراول مالِ حساب است، نه مجتمع. تا ۱۲/۴ کسی که مدیرِ الف و ساکنِ ب است در داشبوردِ واحدِ ب درخواستِ
     * عضویت و درخواستِ خدماتِ الف را می‌دید (نام و واحدِ ساکنانِ الف)، و برعکس قبضِ ب را در داشبوردِ مدیرِ الف.
     * اعلانِ مجتمعی `complexId` دارد و فقط در زمینه‌ی همان مجتمع دیده، شمرده و خوانده می‌شود. «داشبورد اولیه» هم داشبوردی جداست و
     * `complexId` ِ صفر دارد: دعوت، درخواستِ رسیده با شماره‌ی خودِ شخص و حذفِ مجتمع فقط همان‌جا می‌آیند («جزئیات ۷»، بندِ ۸)؛ نشانِ آدمک
     * در هر داشبورد عددشان را دارد. فقط هشدارِ امنیتِ خودِ حساب (ورود از دستگاهِ تازه، تغییرِ شماره یا رمز) و پاسخِ بازخورد بی
     * `complexId` است و همه‌جا، چون مالِ هیچ داشبوردی نیست.
     *
     * @template TQuery of \Illuminate\Database\Eloquent\Builder<\Illuminate\Notifications\DatabaseNotification>|\Illuminate\Database\Eloquent\Relations\MorphMany<\Illuminate\Notifications\DatabaseNotification, User>
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public static function inContext($query, User $user)
    {
        return $query->whereNull('hidden_at')->where(fn ($q) => $q->whereNull('data->complexId')
            ->orWhere('data->complexId', (int) $user->complex_id));
    }

    /**
     * پیام‌های خوانده‌نشده‌ی پیام‌رسان (R23b).
     *
     * عمداً **مشتق** است و نه ردیفِ اعلان به ازای هر پیام: در یک گفت‌وگو،
     * ساختنِ یک اعلان برای هر گیرنده هم جدول را به اندازه‌ی پیام×کاربر بزرگ
     * می‌کند و هم زنگوله را چنان پر می‌کند که دیگر چیزی در آن دیده نشود.
     * این‌طور کاربر یک سطر می‌بیند: «۳ پیامِ خوانده‌نشده».
     *
     * پیامِ خودِ فرستنده نخوانده حساب نمی‌شود.
     */
    public static function messengerUnread(User $user): int
    {
        return $user->complex_id === null ? 0 : self::unreadMessages($user)->count();
    }

    /** @return Builder<Message> */
    private static function unreadMessages(User $user): Builder
    {
        return Message::where('complex_id', $user->complex_id)
            ->visibleTo($user)
            ->where('user_id', '!=', $user->id)
            ->where('is_hidden', false)
            // حذف‌شده «پیامِ خوانده‌نشده» نیست (فاز ۱۴)
            ->whereNull('deleted_at')
            ->whereDoesntHave('readers', fn ($q) => $q->where('users.id', $user->id));
    }

    /** فقط اطلاعیه‌های همگانیِ نخوانده. */
    public static function unreadAnnouncementCount(User $user): int
    {
        return self::unreadAnnouncements($user)->count();
    }

    /**
     * اعلان‌های شخصیِ اخیر، به شکلِ یکسان با اطلاعیه‌ها.
     *
     * خروجی عمداً همان کلیدهای اطلاعیه را دارد تا فرانت یک نوعِ داده ببیند و
     * لازم نباشد دو مسیرِ رندرِ جدا داشته باشد.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function personal(User $user, int $limit = 5): array
    {
        return self::inContext($user->notifications(), $user)
            ->latest()
            ->limit($limit)
            ->get()
            ->map(fn ($notification) => [
                'id' => 'n:'.$notification->id,
                'kind' => 'personal',
                'title' => $notification->data['title'] ?? 'اعلان',
                'excerpt' => $notification->data['body'] ?? '',
                'isPinned' => false,
                'isRead' => $notification->read_at !== null,
                'publishedAt' => Jalali::date($notification->created_at),
                'link' => self::linkFor($notification->data ?? []),
            ])
            ->all();
    }

    /**
     * اعلان‌های شخصی برای **تاریخچه** (R27).
     *
     * جدا از `personal()` است چون مصرفش فرق دارد: دراپ‌داون خلاصه می‌خواهد
     * و تاریخچه متنِ کامل و کلیدِ مرتب‌سازی. با یک متدِ مشترک، یکی از دو
     * مصرف‌کننده همیشه چیزی اضافه یا کم داشت.
     *
     * @param  array{0: \DateTimeInterface, 1: \DateTimeInterface}|null  $range
     * @return array<int, array<string, mixed>>
     */
    public static function personalHistory(User $user, int $limit, ?array $range = null): array
    {
        return self::inContext($user->notifications(), $user)
            ->when($range, fn ($q, array $between) => $q->whereBetween('created_at', $between))
            ->latest()
            ->limit($limit)
            ->get()
            ->map(fn ($notification) => [
                'id' => 'n:'.$notification->id,
                'kind' => 'personal',
                'title' => $notification->data['title'] ?? 'اعلان',
                'excerpt' => $notification->data['body'] ?? '',
                'isRead' => $notification->read_at !== null,
                'publishedAt' => Jalali::dateTime($notification->created_at),
                'sortAt' => $notification->created_at->timestamp,
                'link' => self::linkFor($notification->data ?? []),
            ])
            ->all();
    }

    /**
     * مقصدِ کلیک روی یک اعلانِ شخصی.
     *
     * یک‌جا جمع شده تا افزودنِ نوعِ تازه فقط همین‌جا باشد؛ پیش از این در
     * `personal()` درجا نوشته شده بود و نوعِ درخواست‌ها (R25) از قلم افتاده
     * بود — اعلان می‌آمد ولی کلیکش هیچ‌جا نمی‌برد.
     *
     * @param  array<string, mixed>  $data
     */
    public static function linkFor(array $data): ?string
    {
        return match (true) {
            isset($data['billId']) => '/my-bills',
            // پاسخ به بازخورد، ورود از دستگاهِ تازه و تغییرِ شماره یا رمز صفحه‌ای ندارند: متنشان همان‌جا کامل است و کلیک جایی
            // نمی‌برد («جزئیات ۵»، بندِ ۷)
            isset($data['feedbackReplyId']) => null,
            // تیکتِ پشتیبانی (۱۴/۴؛ سندِ اولیه ۱۱.۶): کاربر به همان تیکت، سوپر ادمین به همان تیکت در صفِ خودش
            // عملیاتِ مجتمع (۱۴/۶): سرویس، نگهبانی یا همان حادثه
            isset($data['operationUrl']) => (string) $data['operationUrl'],
            isset($data['ticketId']) => '/tickets/'.$data['ticketId'],
            isset($data['adminTicketId']) => '/system/tickets/'.$data['adminTicketId'],
            // درخواست با شماره‌ی مدیر: داشبوردِ اولیه‌ی خودِ او، همان صفحه‌ی دعوت‌ها («جزئیات ۱»، بندِ ۱۰)
            isset($data['receivedRequestId']) => '/invitations',
            // درخواستِ عضویت برای مدیر: صندوقِ درخواست‌ها در صفحه‌ی ساکنین (مرحلهٔ ۹ · اصلاحاتِ پس از فاز ۶)
            isset($data['joinRequestId']) => '/invitations/received',
            // دعوتِ مدیرِ مجتمعِ دیگر: جزئیات و پذیرش در داشبوردِ اولیه (مرحلهٔ ۱۳ · فاز ۵؛ ایرادات ۱۱، بندِ ۳.۴)
            isset($data['invitationId']) => '/invitations',
            // یادآورِ تقویم: همان روزِ رویداد در تقویم (مرحلهٔ ۱۳ · فاز ۷)
            isset($data['reminderId']) => '/calendar?date='.($data['occurrence'] ?? ''),
            // یادآورِ تمدیدِ اشتراک (۱۶/۳): «تنظیماتِ اشتراک»
            isset($data['subscriptionReminderId']) => '/account',
            in_array($data['type'] ?? null, ['security.new_device', 'account.credentials_changed', 'account.email_login_changed', 'account.phone_changed'], true) => null,
            ($data['type'] ?? null) === 'system_health' => '/system/observability',
            // ظرفیتِ پر و تغییرِ نقشِ مدیر نشانیِ خودشان را دارند؛ فقط مسیرِ درونِ سایت
            isset($data['url']) && preg_match('~^/(?!/)~', (string) $data['url']) === 1 => (string) $data['url'],
            // نتیجه‌ی بررسیِ رسیدی که قبضش دیگر نیست
            isset($data['paymentId']) => '/my-bills',
            default => null,
        };
    }

    /**
     * نشانِ آدمک و «داشبورد اولیه»: دعوت‌ها و درخواست‌هایی که هنوز **پاسخ** نگرفته‌اند («جزئیات ۱»، بندهای ۱۰ و ۲۲).
     *
     * تا پیش از این اعلانِ خوانده‌نشده را می‌شمرد و با باز کردنِ زنگوله صفر می‌شد، در حالی که درخواست هنوز منتظر بود. دعوتِ
     * پذیرفته، ردشده، باطل یا منقضی شمرده نمی‌شود. حسابی است و در هر داشبوردی همان عدد.
     */
    public static function waitingInvitationCount(User $user): int
    {
        if ($user->isSuperAdmin()) {
            return 0;
        }

        return ComplexInvitation::query()->withoutGlobalScopes()
            ->where(fn ($q) => $q->where(fn ($r) => $r->receivedBy($user))
                ->when($user->phone !== null, fn ($q) => $q->orWhere(fn ($i) => $i->invites()->live()->where('phone', $user->phone))))
            ->count();
    }

    /**
     * همان عدد برای پاسخ‌ها. `unreadInvitations` نامِ پیشین است و برای تبِ بازِ نسخه‌ی قبل یک چرخه می‌ماند (`API_COMPATIBILITY.md`).
     *
     * @return array{pendingInvitations: int, unreadInvitations: int}
     */
    public static function invitationCounts(User $user): array
    {
        $waiting = self::waitingInvitationCount($user);

        return ['pendingInvitations' => $waiting, 'unreadInvitations' => $waiting];
    }

    /** اطلاعیه‌های پلتفرمِ نخوانده و حذف‌نشده‌ی این حساب (۱۴/۸) */
    public static function unreadPlatformCount(User $user): int
    {
        return self::unreadPlatform($user)->count();
    }

    /**
     * اطلاعیه‌ی پلتفرم به شکلِ یکسان با بقیه‌ی اعلان‌ها؛ نامِ «تیم ساکنا» همیشه با خودش است (سوپر ادمین ۲۸). کلیک به همان اطلاعیه در
     * بخشِ «اطلاعیه‌ها» ِ این داشبورد می‌برد؛ داشبوردِ اولیه چنین بخشی ندارد و متنِ کامل همین‌جاست.
     *
     * @param  array{0: \DateTimeInterface, 1: \DateTimeInterface}|null  $range
     * @return array<int, array<string, mixed>>
     */
    public static function platform(User $user, int $limit, int $excerpt, ?array $range = null): array
    {
        return PlatformAnnouncement::query()->visibleTo($user)
            ->when($range, fn ($q, array $between) => $q->whereBetween('publish_at', $between))
            ->withoutRead($user, onlyHidden: true)
            ->withExists(['reads as is_read' => fn ($q) => $q->where('user_id', $user->id)->where('complex_id', (int) $user->complex_id)->whereNotNull('read_at')])
            ->latest('publish_at')->limit($limit)->get()
            ->map(fn (PlatformAnnouncement $a) => [
                'id' => 'p:'.$a->id,
                'kind' => 'platform',
                'title' => $a->publicTitle(),
                'excerpt' => Str::limit(preg_replace('/\s+/u', ' ', $a->body) ?? '', $excerpt),
                'isPinned' => false,
                'isRead' => (bool) $a->getAttribute('is_read'),
                'publishedAt' => $a->publish_at ? Jalali::dateTime($a->publish_at) : null,
                'sortAt' => $a->publish_at ? $a->publish_at->timestamp : 0,
                'link' => $user->complex_id === null ? null : '/announcements/list?focus=p'.$a->id,
            ])->all();
    }

    public static function markPlatform(User $user, PlatformAnnouncement $announcement, string $column): void
    {
        $row = PlatformAnnouncementRead::query()->firstOrNew(['platform_announcement_id' => $announcement->id, 'user_id' => $user->id, 'complex_id' => (int) $user->complex_id]);
        $row->forceFill([$column => now(), 'read_at' => $row->read_at ?? now()])->save();
    }

    /**
     * پاک‌کردنِ تاریخچه‌ی قابلِ مشاهده‌ی همین زمینه (اولیه ۱۰.۴–۱۰.۵): فقط نمایش برای همین حساب؛ قبض، دعوت یا اطلاعیه‌ی منبع دست نمی‌خورد.
     */
    public static function clearAll(User $user): int
    {
        $count = self::inContext($user->notifications(), $user)->update(['hidden_at' => now(), 'read_at' => now()]);

        foreach (Announcement::query()->visibleTo($user)->notHiddenFor($user)->limit(500)->get(['id', 'complex_id']) as $announcement) {
            AnnouncementRead::updateOrCreate(['announcement_id' => $announcement->id, 'user_id' => $user->id], ['read_at' => now(), 'hidden_at' => now()]);
            $count++;
        }

        foreach (PlatformAnnouncement::query()->visibleTo($user)->withoutRead($user, onlyHidden: true)->limit(500)->get(['id']) as $platform) {
            self::markPlatform($user, $platform, 'hidden_at');
            $count++;
        }

        return $count;
    }

    /** خواندنِ همه‌ی اعلان‌های شخصی. */
    public static function markAllPersonalRead(User $user): int
    {
        // فقط آن‌چه همین زمینه نشان می‌دهد: «همه را خواندم» در ب اعلانِ دیده‌نشده‌ی الف را نمی‌بلعد
        $unread = self::inContext($user->unreadNotifications(), $user)->get();
        $unread->markAsRead();

        return $unread->count();
    }

    /**
     * آخرین اطلاعیه‌ها برای دراپ‌داون: نخوانده‌ها اول، بعد بقیه به ترتیب
     * تاریخ، تا کاربر با هاور کردن دقیقاً همان‌هایی را ببیند که شمارنده
     * می‌شمارد.
     *
     * @return Collection<int,Announcement>
     */
    public static function recent(User $user, int $limit = 3): Collection
    {
        $unreadIds = self::sinceMark(Announcement::query(), $user)
            ->visibleTo($user)
            ->notHiddenFor($user)
            ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->id))
            ->orderByDesc('is_pinned')
            ->orderByDesc('published_at')
            ->limit($limit)
            ->pluck('id');

        if ($unreadIds->count() >= $limit) {
            return Announcement::whereIn('id', $unreadIds)
                ->orderByDesc('is_pinned')
                ->orderByDesc('published_at')
                ->get();
        }

        /*
         * شناسه‌ها با بایندینگ می‌روند، نه با چسباندن به رشته‌ی SQL.
         *
         * مقدارها اینجا کلیدهای اصلیِ خودِ دیتابیس‌اند و ورودیِ کاربر نیستند،
         * پس این تزریقِ فعال **نبود**. ولی الگوی «رشته را به SQL بچسبان» همان
         * چیزی است که روزی کسی منبعش را عوض می‌کند و آن‌وقت تزریق می‌شود.
         */
        $placeholders = $unreadIds->isEmpty() ? '0' : $unreadIds->map(fn () => '?')->implode(',');

        return Announcement::query()
            ->visibleTo($user)
            ->notHiddenFor($user)
            ->orderByRaw(
                "CASE WHEN id IN ({$placeholders}) THEN 0 ELSE 1 END",
                $unreadIds->isEmpty() ? [] : $unreadIds->all(),
            )
            ->orderByDesc('is_pinned')
            ->orderByDesc('published_at')
            ->limit($limit)
            ->get();
    }

    /** شناسه‌ی اطلاعیه‌هایی که کاربر از میان این مجموعه خوانده است. */
    public static function readIds(User $user, iterable $announcementIds): array
    {
        $ids = collect($announcementIds)->all();

        /*
         * ⚠️ فهرستِ خالی نباید به دیتابیس برود (R65).
         *
         * `whereIn('id', [])` کوئریِ معتبری می‌سازد که به `and 0 = 1` ترجمه
         * می‌شود: یک رفت‌وبرگشتِ کامل که **قطعاً** خالی برمی‌گردد. در
         * اندازه‌گیریِ R65 همین کوئری در `GET /notifications` دیده شد —
         * مسیری که هر کاربرِ واردشده هر شصت ثانیه می‌زندش.
         */
        if ($ids === []) {
            return [];
        }

        return AnnouncementRead::where('user_id', $user->id)
            ->whereIn('announcement_id', $ids)
            ->pluck('announcement_id')
            ->all();
    }

    /** همان برای زنگوله: آنچه پیش از آخرین «خواندن همه» منتشر شده هم خوانده است. */
    public static function bellReadIds(User $user, iterable $announcementIds): array
    {
        $ids = collect($announcementIds)->all();

        return $ids === [] ? [] : Announcement::query()->whereIn('announcements.id', $ids)
            ->where(fn ($q) => $q->whereHas('reads', fn ($r) => $r->where('user_id', $user->id))
                ->orWhereExists(self::mark($user)->selectRaw('1')->whereColumn('read_until', '>=', 'announcements.published_at')))
            ->pluck('announcements.id')->all();
    }

    public static function markRead(Announcement $announcement, User $user): void
    {
        AnnouncementRead::firstOrCreate(
            ['announcement_id' => $announcement->id, 'user_id' => $user->id],
            ['read_at' => now()],
        );
    }

    /** اطلاعیه‌های مجتمع و تیم ساکنا در همین داشبورد */
    public static function markAnnouncementsRead(User $user): int
    {
        $platform = self::unreadPlatform($user)->limit(500)->get(['id']);
        $platform->each(fn (PlatformAnnouncement $a) => self::markPlatform($user, $a, 'read_at'));
        $unread = self::unreadAnnouncements($user)->pluck('id');
        if ($unread->isNotEmpty()) {
            // دو «خواندن همه» ِ هم‌زمان خطای کلیدِ یکتا نمی‌دهد
            AnnouncementRead::query()->insertOrIgnore($unread->map(fn ($id) => ['announcement_id' => $id, 'user_id' => $user->id, 'read_at' => now()])->all());
        }

        return $unread->count() + $platform->count();
    }
}
