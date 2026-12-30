<?php

namespace App\Http\Controllers\Api;

use App\Enums\ManagerPermission;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ForwardMessageRequest;
use App\Http\Requests\KeepConversationOnTopRequest;
use App\Http\Requests\ReadConversationRequest;
use App\Http\Requests\SendConversationMessageRequest;
use App\Http\Requests\StoreConversationRequest;
use App\Http\Requests\UpdateConversationPostingRequest;
use App\Http\Requests\UpdateModeratorRequest;
use App\Http\Resources\MessageResource;
use App\Models\Complex;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Unit;
use App\Models\User;
use App\Services\Account\ComplexMembers;
use App\Services\Account\ManagerAuthority;
use App\Services\Account\ProfilePhoto;
use App\Services\Messenger\AttachmentPolicy;
use App\Services\Messenger\ConversationDirectory;
use App\Services\Messenger\ConversationParticipants;
use App\Services\Messenger\ConversationRights;
use App\Services\Messenger\GroupModeration;
use App\Services\Messenger\LiveSignal;
use App\Services\Messenger\MessageSender;
use App\Services\Messenger\MessagingAccess;
use App\Services\Messenger\Presence;
use App\Services\Messenger\ThreadCleanup;
use App\Support\Audit;
use App\Support\CursorPage;
use App\Support\Notifications;
use App\Support\SearchTerm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * پیام‌رسانِ گفت‌وگومحور (مرحلهٔ ۶ · فاز ۱۲).
 *
 * ─── قاعده‌ی دسترسی ─────────────────────────────────────────────────────────
 * گفت‌وگو با بایندینگِ مسیر خوانده می‌شود که دامنه‌ی مستأجر دارد — گفت‌وگوی
 * مجتمعِ دیگر اصلاً پیدا نمی‌شود. سپس `Conversation::visibleTo`؛ نادیدنی
 * ۴۰۴ است نه ۴۰۳، تا وجودِ یک گفت‌وگوی خصوصی هم لو نرود.
 *
 * ⚠️ بی‌درنگ نیست (تصمیمِ ۲): کلاینت با `since` پیام‌های تازه را می‌پرسد.
 */
class ConversationController extends Controller
{
    /** پیام در هر صفحه‌ی تاریخچه. */
    private const HISTORY_PAGE = 40;

    /** سقفِ پیام‌های تازه در یک پرسش. */
    private const SINCE_LIMIT = 100;

    /** عضو در هر صفحه‌ی اطلاعاتِ گروه — مجتمعِ ۵۰۰ واحدی یک‌جا فرستاده نمی‌شود. */
    private const MEMBER_PAGE = 50;

    public function __construct(private readonly ConversationDirectory $directory) {}

    public function index(Request $request): JsonResponse
    {
        $user = Auth::user();
        $complex = $this->messengerComplex($user);

        if (! $complex) {
            return response()->json([
                'data' => [], 'hasMore' => false, 'nextCursor' => null,
                'canSend' => false, 'reason' => 'ابتدا یک مجتمع را انتخاب کنید.', 'isAdmin' => $user->isAdmin(),
                'unreadTotal' => 0, 'units' => [],
            ]);
        }

        /*
         * گروهِ مجتمع، «ذخیره‌شده»، گفت‌وگوی خصوصی با مدیریت و «مالک ↔ مستأجر» از همان بارِ اول هستند — پیش از
         * اولین پیام، تا جایی برای نوشتن باشد (بندِ ۴۰). همه «یافتن یا ساختن»‌اند و تکرارشان چیزی نمی‌سازد.
         */
        if ($request->query('cursor') === null) {
            $this->directory->ensureFor($complex, $user);
        }

        // جست‌وجوی فهرست (۱۰/۸): کمتر از دو نویسه یعنی فهرستِ کامل، همان قاعده‌ی جست‌وجوی کلی
        $live = LiveSignal::complex($complex->id);
        $search = SearchTerm::parse(is_string($request->query('q')) ? $request->query('q') : '');

        return response()->json([
            'live' => $live,
            ...$this->directory->page(
                $user,
                $request->query('cursor') ? (string) $request->query('cursor') : null,
                $search->isSearchable() ? $search : null,
                $complex,
            ),
            'canSend' => MessagingAccess::allowed($user, $complex),
            'reason' => $this->blockReason($complex, $user),
            'isAdmin' => $user->isAdmin(),
            'unreadTotal' => Notifications::messengerUnread($user),
            // فهرستِ واحدها فقط برای مدیر، برای ساختِ گروه
            'units' => $user->role->isAdmin()
                ? Unit::orderByRaw('unit_number + 0, length(unit_number), unit_number')->get(['id', 'unit_number'])
                    ->map(fn (Unit $u) => ['id' => $u->id, 'label' => 'واحد '.$u->unit_number])->values()
                : [],
            // اعضای فعال، برای گفت‌وگوی خصوصی با یک نفر (۱۰/۹)
            'members' => $user->role->isAdmin() ? $this->members($complex) : [],
            // سقفِ پیوست‌ها و پسوندهای پذیرفته (۱۰/۱۲) — فقط برای پیش‌آگهیِ کلاینت؛ سرور خودش می‌سنجد
            'uploads' => ['limitsKb' => AttachmentPolicy::limits(), 'extensions' => AttachmentPolicy::extensions()],
            // ساعتِ سرور برای سنجیدنِ `peerOnlineUntil` («چند نکته»، بندِ ۳)
            'serverTime' => now()->getTimestamp(),
        ]);
    }

    /** رشته‌ی خصوصی با یک واحد (یافتن یا ساختن)، یا گروهِ تازه. فقط مدیریت. */
    public function store(StoreConversationRequest $request): JsonResponse
    {
        $user = Auth::user();
        $complex = $this->requireComplex();
        $data = $request->validated();

        $conversation = $data['type'] === Conversation::USER
            ? $this->directory->userThread($complex, User::findOrFail($data['user_id']))
            : $this->directory->createGroup(
                $complex,
                trim($data['title']),
                Unit::whereIn('id', $data['unit_ids'] ?? [])->pluck('id')->map(fn ($id) => (int) $id)->all(),
                $request->boolean('members_can_post', true),
                $user,
                array_map('intval', $data['user_ids'] ?? []),
            );

        return response()->json(['conversation' => $this->directory->present($conversation->fresh(), $user)], 201);
    }

    /**
     * پیام‌های یک گفت‌وگو.
     *
     * بدونِ پارامتر: تازه‌ترین صفحه. `before`: صفحه‌ی قدیمی‌ترِ پیش از آن شناسه
     * (نشانگر، نه OFFSET — پیامِ تازه صفحه‌ها را جابه‌جا نمی‌کند). `since`: فقط
     * پیام‌های تازه‌تر، برای پرسشِ دوره‌ای.
     */
    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        $user = Auth::user();
        $this->ensureVisible($conversation, $user);

        /*
         * `visibleTo` جز دیدنِ گفت‌وگو، مرزِ دوره‌ی سکونت را هم دارد: در رشته‌ی
         * واحد، پیامِ ساکنِ قبلی برای ساکنِ تازه نیست (مرحلهٔ ۹ · فاز ۶، F4).
         */
        // شماره‌ی خبر **پیش از** خواندنِ پیام‌ها: تغییرِ وسطِ همین درخواست در پرسشِ بعد دیده می‌شود، نه گم
        $live = LiveSignal::conversation($conversation);
        $base = Message::query()->where('conversation_id', $conversation->id)->visibleTo($user)->with(MessageResource::RELATIONS);
        // اختیارِ بیننده در همین گفت‌وگو، یک بار برای کلِ صفحه (۱۰/۱۰)
        $rights = ConversationRights::for($conversation, $user);
        $present = fn (Message $m) => $this->present($m, $user, $rights);

        if (($since = $request->integer('since')) > 0) {
            $messages = (clone $base)->where('id', '>', $since)->orderBy('id')->limit(self::SINCE_LIMIT)->get();
            $page = ['data' => $messages->map($present)->values()->all(), 'hasMore' => false, 'nextCursor' => null];
        } else {
            $before = $request->integer('before');
            $page = CursorPage::descending(clone $base, $before > 0 ? $before : null, self::HISTORY_PAGE, $present);
            // برای نمایش قدیمی‌ترین بالا
            $page['data'] = array_reverse($page['data']);
        }

        return response()->json([
            'live' => $live,
            'messages' => $page['data'],
            'hasOlder' => $page['hasMore'],
            'nextCursor' => $page['nextCursor'],
            // پیامی که پس از رسیدن به کلاینت پنهان شده، با پرسشِ `since` برنمی‌گشت
            'hiddenIds' => Message::where('conversation_id', $conversation->id)->visibleTo($user)->where('is_hidden', true)->pluck('id')->all(),
            /*
             * 🔴 وضعیتِ «خوانده شد» برای پیام‌هایی که **از قبل** در کلاینت‌اند.
             *
             * پرسشِ `since` فقط پیامِ تازه می‌آورد؛ آزمونِ مرورگر نشان داد پیامِ
             * خودِ ساکن پس از خواندنِ مدیر برای همیشه «ارسال شد» می‌ماند. رسیدِ
             * خواندن «تا این پیام» است، پس بزرگ‌ترین پیامِ من که کسِ دیگری
             * خوانده کافی است: هر پیامِ من تا آن‌جا خوانده شده.
             */
            'readUpTo' => (int) DB::table('message_reads')
                ->join('messages', 'messages.id', '=', 'message_reads.message_id')
                ->where('messages.conversation_id', $conversation->id)
                ->where('messages.user_id', $user->id)
                ->where('message_reads.user_id', '!=', $user->id)
                ->max('message_reads.message_id'),
            // تاریخچه‌ی پاک‌شده: پیام‌های تا این شماره از صفحه‌ی باز هم می‌روند («جزئیات ۶»، بندِ ۲)
            'clearedUpTo' => $since > 0 ? (int) Message::where('conversation_id', $conversation->id)->whereNotNull('cleared_at')->max('id') : 0,
            'conversation' => $this->directory->present($conversation, $user),
            // سنجاق‌ها (۱۰/۱۰: چند تا، تازه‌ترین اول) — همان قاعده‌ی دیدِ بقیه‌ی پیام‌ها؛ `pinned` برای کلاینتِ پیشین
            'pins' => $pins = $this->pins($conversation, $user, $rights),
            'pinned' => $pins[0] ?? null,
            'rights' => [
                'isModerator' => $rights->isModerator, 'canPin' => $rights->canPin, 'canDeleteOthers' => $rights->canDeleteOthers,
                'canHide' => $rights->canHide, 'canClear' => $rights->canClear,
            ],
            /*
             * 🔴 تغییرِ پیام‌هایی که از قبل در کلاینت‌اند (فاز ۱۴): ویرایش، حذف،
             * واکنش و پنهان‌شدن. `since` فقط پیامِ تازه می‌آورد؛ بی‌این، ویرایش یا
             * حذفِ طرفِ مقابل تا بارگذاریِ دوباره دیده نمی‌شد. کلاینت
             * `serverTime`ِ پاسخِ قبلی را (با دو ثانیه هم‌پوشانی) پس می‌فرستد.
             */
            'changed' => $this->changed($conversation, $user, $since, $request->integer('changed_after'), $rights),
            'serverTime' => now()->getTimestamp(),
            // شمارِ اعضای آنلاینِ گروه با همین پرسشِ ۸ ثانیه‌ای، نه پرسشِ تازه («چند نکته»، بندِ ۳)
            'onlineCount' => $conversation->isGroup()
                ? Presence::onlineCount($conversation)
                : null,
            'canSend' => $this->canSend($conversation, $user),
            'isAdmin' => $user->isAdmin(),
            // مدیر، یا مدیرِ فرعیِ دارای مجوزِ نظرسنجی (۱۶/۷)
            'canPoll' => app(ManagerAuthority::class)->allows($user, ManagerPermission::Polls),
            // سقف و پسوندهای پیوست برای کادرِ نوشتن (۱۰/۱۲)؛ سرور خودش دوباره می‌سنجد
            'uploads' => ['limitsKb' => AttachmentPolicy::limits(), 'extensions' => AttachmentPolicy::extensions()],
        ]);
    }

    public function send(SendConversationMessageRequest $request, Conversation $conversation, MessageSender $sender): JsonResponse
    {
        $user = Auth::user();
        $this->ensureVisible($conversation, $user);

        // پیامِ صوتی همان پیوست است با نوعِ `audio` (فاز ۱۴)؛ قاعده‌ی فایلش جداست
        $voice = $request->file('voice');
        $videoMessage = $request->file('video_message');

        [$message, $created] = $sender->send(
            $this->requireComplex(),
            $conversation,
            $user,
            [...$request->validated(), 'is_voice' => $voice !== null, 'is_video_message' => $videoMessage !== null],
            $voice ?? $videoMessage ?? $request->file('attachment'),
        );

        // تکراری ۲۰۰ است نه ۲۰۱: کلاینت می‌فهمد این همان پیامِ قبلی است
        return response()->json(
            ['message' => $this->present($message->fresh(MessageResource::RELATIONS), $user, ConversationRights::for($conversation, $user))],
            $created ? 201 : 200,
        );
    }

    /**
     * هدایتِ یک پیام به این گفت‌وگو (بندهای ۵۲ و ۵۳) — نسخه‌ی جدا در مقصد، نه ارجاع.
     *
     * دو دسترسی جدا سنجیده می‌شوند: پیامِ مبدأ باید برای فرستنده **دیدنی** باشد (همان `visibleTo`؛ نادیدنی ۴۰۴، نه
     * ۴۲۲ که وجودش را بگوید) و مقصد باید برای او **نوشتنی** باشد (همان قاعده‌های ارسال).
     */
    public function forward(ForwardMessageRequest $request, Conversation $conversation, MessageSender $sender): JsonResponse
    {
        $user = Auth::user();
        $this->ensureVisible($conversation, $user);

        if ($request->has('message_ids')) {
            return $this->forwardMany($request, $conversation, $user, $sender);
        }

        $source = Message::query()->visibleTo($user)->whereKey((int) $request->validated('message_id'))->first();
        abort_if($source === null, 404);

        [$message, $created] = $sender->forward($this->requireComplex(), $conversation, $user, $source, $request->validated('client_id'));

        return response()->json(
            ['message' => $this->present($message->fresh(MessageResource::RELATIONS), $user, ConversationRights::for($conversation, $user))],
            $created ? 201 : 200,
        );
    }

    /**
     * چند پیامِ انتخاب‌شده، به همان ترتیبی که فرستاده شده بودند. یا همه یا هیچ: پیامِ نادیدنی یا هدایت‌ناپذیر پیش از نوشتنِ
     * اولی رد می‌شود تا نیمی از گفت‌وگو به مقصد نرود.
     */
    private function forwardMany(ForwardMessageRequest $request, Conversation $conversation, User $user, MessageSender $sender): JsonResponse
    {
        $ids = array_map('intval', $request->validated('message_ids'));
        $sources = Message::query()->visibleTo($user)->whereIn('id', $ids)->with('poll')->orderBy('id')->get();
        abort_if($sources->count() !== count($ids), 404);

        foreach ($sources as $source) {
            $sender->ensureForwardable($source);
        }

        $complex = $this->requireComplex();
        $clientId = $request->validated('client_id');
        $rights = ConversationRights::for($conversation, $user);
        $sent = $sources->map(fn (Message $source, int $i) => $sender->forward($complex, $conversation, $user, $source, $clientId === null ? null : $clientId.':'.$i)[0]);

        return response()->json([
            'messages' => $sent->map(fn (Message $m) => $this->present($m->fresh(MessageResource::RELATIONS), $user, $rights))->values(),
        ], 201);
    }

    /** پاک کردنِ تاریخچه برای همه («جزئیات ۶»، بندِ ۲) — مدیرِ اصلی، یا ناظر در گروهِ خودش. */
    public function clear(Conversation $conversation, ThreadCleanup $cleanup): JsonResponse
    {
        $user = Auth::user();
        $this->ensureVisible($conversation, $user);

        return response()->json(['message' => 'تاریخچه گفت‌وگو پاک شد.', 'cleared' => $cleanup->clear($conversation, $user)]);
    }

    /** حذفِ کاملِ گروهی که مدیر ساخته؛ بقیه‌ی گفت‌وگوها حذف نمی‌شوند. */
    public function destroy(Conversation $conversation, ThreadCleanup $cleanup): JsonResponse
    {
        $this->ensureVisible($conversation, Auth::user());
        $cleanup->dissolve($conversation);

        return response()->json(['message' => 'گروه با همه‌ی پیام‌هایش حذف شد.']);
    }

    /** بالا نگه داشتنِ گفت‌وگو در فهرستِ همین مدیر. */
    public function top(KeepConversationOnTopRequest $request, Conversation $conversation): JsonResponse
    {
        $user = Auth::user();
        $this->ensureVisible($conversation, $user);
        $this->directory->keepOnTop($conversation, $user, $request->boolean('top'));

        return response()->json(['top' => $request->boolean('top')]);
    }

    /** تعیین یا برداشتنِ ناظرِ گروه (بندِ ۵۶) — فقط مدیر. */
    public function moderator(UpdateModeratorRequest $request, Conversation $conversation, GroupModeration $moderation): JsonResponse
    {
        $user = Auth::user();
        $this->ensureVisible($conversation, $user);
        $member = User::query()->findOrFail((int) $request->validated('user_id'));

        $request->boolean('moderator')
            ? $moderation->appoint($conversation, $member, $user)
            : $moderation->dismiss($conversation, $member);

        return response()->json(['moderators' => ConversationRights::moderatorIds($conversation)]);
    }

    /**
     * «تا این پیام خواندم»: همه‌ی پیام‌های دیگرانِ همین گفت‌وگو تا `up_to`.
     *
     * ⚠️ فقط در گفت‌وگویی که کاربر می‌بیند، و فقط شناسه‌های **همان** گفت‌وگو —
     * شناسه‌ی پیامِ گفت‌وگوی دیگر در `up_to` چیزی را علامت نمی‌زند.
     */
    /**
     * اطلاعاتِ گروه (بندهای ۳۵، ۳۶ و ۷۰): نام، شمار و فهرستِ اعضا — از عضویتِ فعال، هر بار.
     *
     * فقط گروهِ مجتمع و گروهِ مدیر؛ گفت‌وگوی دونفره «گروه» نیست و ۴۰۴ است. هر کس گروه را می‌بیند اعضایش را هم
     * می‌بیند — نام، تصویر، نقش و واحد، **نه** تلفن و ایمیل.
     */
    public function info(Request $request, Conversation $conversation): JsonResponse
    {
        $user = Auth::user();
        $this->ensureVisible($conversation, $user);
        abort_unless($conversation->isGroup(), 404);

        $page = max(1, min(1000, $request->integer('page', 1)));
        $rows = ConversationParticipants::query($conversation)
            ->with('currentUnits:id,unit_number')
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->offset(($page - 1) * self::MEMBER_PAGE)
            ->limit(self::MEMBER_PAGE + 1)
            ->get();

        $conversation->loadMissing('complex:id,name');
        $moderators = ConversationRights::moderatorIds($conversation);

        return response()->json([
            'conversation' => [
                'id' => $conversation->id,
                'type' => $conversation->type,
                'title' => $conversation->titleFor($user),
                'membersCanPost' => $conversation->members_can_post,
                'canManage' => $user->role->isAdmin(),
            ],
            // `online`: همان اعضای فعال در پنجره‌ی حضور («چند نکته»، بندِ ۳)
            'counts' => [...ConversationParticipants::counts($conversation), 'online' => Presence::onlineCount($conversation)],
            'serverTime' => now()->getTimestamp(),
            'members' => $rows->take(self::MEMBER_PAGE)->map(function (User $member) use ($moderators) {
                /** @var Unit|null $unit */
                $unit = $member->currentUnits->first();
                $role = ComplexMembers::displayedRole($member);

                return [
                    'id' => $member->id,
                    'name' => $member->name,
                    'avatarUrl' => ProfilePhoto::url($member),
                    'role' => $role->value,
                    'roleLabel' => $role->label(),
                    'unit' => $unit ? 'واحد '.$unit->unit_number : null,
                    'isModerator' => in_array($member->id, $moderators, true),
                    'onlineUntil' => Presence::until($member->last_seen_at),
                ];
            })->values(),
            'page' => $page,
            'hasMore' => $rows->count() > self::MEMBER_PAGE,
        ]);
    }

    /** «فقط مدیریت بنویسد» برای گروه — فقط مدیر، فقط گروهِ مجتمع یا گروهِ خودش. */
    public function posting(UpdateConversationPostingRequest $request, Conversation $conversation): JsonResponse
    {
        $user = Auth::user();
        $this->ensureVisible($conversation, $user);

        if (! $conversation->isGroup()) {
            throw DomainException::invalid('نوشتن اعضا فقط برای گروه‌ها تنظیم می‌شود.', 'messenger.not_a_group');
        }

        $conversation->update(['members_can_post' => $request->boolean('members_can_post')]);
        LiveSignal::bump($conversation->id, null);

        Audit::log(
            'messenger.posting_changed',
            $conversation->members_can_post ? 'نوشتن اعضا در گروه آزاد شد' : 'نوشتن در گروه فقط برای مدیریت شد',
            $conversation,
            ['members_can_post' => $conversation->members_can_post],
        );

        return response()->json(['conversation' => $this->directory->present($conversation->fresh(['complex:id,name']), $user)]);
    }

    public function read(ReadConversationRequest $request, Conversation $conversation): JsonResponse
    {
        $user = Auth::user();
        $this->ensureVisible($conversation, $user);

        $ids = Message::where('conversation_id', $conversation->id)
            ->where('id', '<=', $request->integer('up_to'))
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->id))
            ->whereDoesntHave('readers', fn ($q) => $q->where('users.id', $user->id))
            ->pluck('id');

        foreach ($ids->chunk(500) as $chunk) {
            // یکتاییِ (message_id, user_id): دو تبِ هم‌زمان رسیدِ تکراری نمی‌سازند
            DB::table('message_reads')->insertOrIgnore($chunk->map(fn ($id) => [
                'message_id' => $id, 'user_id' => $user->id, 'read_at' => now(),
            ])->values()->all());
        }

        // «خوانده شد» لحظه‌ای فقط در گفت‌وگوی دونفره؛ در گروه هر خواننده همه را به پرسیدن می‌انداخت
        if ($ids->isNotEmpty() && ! $conversation->isGroup()) {
            LiveSignal::bump($conversation->id, null);
        }

        return response()->json(['marked' => $ids->count(), 'unreadTotal' => Notifications::messengerUnread($user)]);
    }

    /** @return list<array<string, mixed>> */
    private function changed(Conversation $conversation, User $user, int $since, int $changedAfter, ConversationRights $rights): array
    {
        if ($since <= 0 || $changedAfter <= 0) {
            return [];
        }

        return Message::query()
            ->where('conversation_id', $conversation->id)
            ->visibleTo($user)
            ->where('id', '<=', $since)
            ->where('updated_at', '>=', Carbon::createFromTimestamp($changedAfter))
            ->with(MessageResource::RELATIONS)
            ->orderBy('id')
            ->limit(self::SINCE_LIMIT)
            ->get()
            ->map(fn (Message $m) => $this->present($m, $user, $rights))
            ->values()
            ->all();
    }

    /**
     * سنجاق‌های این گفت‌وگو، تازه‌ترین اول — فقط آنچه بیننده می‌بیند؛ پیامِ سنجاقی که بعداً پنهان شد برای ساکن نیست.
     *
     * @return list<array<string, mixed>>
     */
    private function pins(Conversation $conversation, User $user, ConversationRights $rights): array
    {
        $ids = DB::table('conversation_pins')->where('conversation_id', $conversation->id)->orderByDesc('id')->pluck('message_id');

        if ($ids->isEmpty()) {
            return [];
        }

        $messages = Message::query()->where('conversation_id', $conversation->id)
            ->visibleTo($user)
            ->whereIn('id', $ids)
            ->whereNull('deleted_at')
            ->with(MessageResource::RELATIONS)
            ->get()
            ->keyBy('id');

        return $ids->map(fn ($id) => $messages->get($id))
            ->filter(fn (?Message $m) => $m !== null && (! $m->is_hidden || $rights->canHide))
            ->map(fn (Message $m) => $this->present($m, $user, $rights))
            ->values()
            ->all();
    }

    private function ensureVisible(Conversation $conversation, User $user): void
    {
        abort_unless($conversation->isVisibleTo($user), 404);
    }

    private function canSend(Conversation $conversation, User $user): bool
    {
        $complex = Complex::find($conversation->complex_id);

        // «ذخیره‌شده» یادداشتِ خودِ اوست؛ بستنِ پیام‌رسان برای دیگران است، نه برای یادداشت (۱۰/۹)
        $open = $conversation->type === Conversation::SAVED
            ? (bool) $complex?->messenger_enabled
            : MessagingAccess::allowed($user, $complex);

        return $open && $conversation->allowsPostingBy($user);
    }

    /** @return array<string, mixed> */
    private function present(Message $message, User $viewer, ?ConversationRights $rights = null): array
    {
        return (new MessageResource($message, $viewer, $rights))->toArray(request());
    }

    /**
     * مالکان و مستأجرانِ فعالِ همین مجتمع، با نقشِ عضویت و واحدِ فعلی‌شان — از عضویت، نه از زمینه‌ی حساب.
     *
     * @return list<array{id: int, label: string}>
     */
    private function members(Complex $complex): array
    {
        return ComplexMembers::query($complex->id, [UserRole::Owner, UserRole::Tenant])
            ->with('currentUnits:id,unit_number')
            ->orderBy('users.name')
            ->get()
            ->map(function (User $member) {
                $units = $member->currentUnits->pluck('unit_number')->unique()->implode('، ');
                $role = ComplexMembers::displayedRole($member)->label();

                return [
                    'id' => $member->id,
                    'label' => $member->name.' · '.$role.($units !== '' ? ' واحد '.$units : ''),
                ];
            })
            ->values()
            ->all();
    }

    private function blockReason(Complex $complex, User $user): ?string
    {
        return match (true) {
            ! $complex->messenger_enabled => 'پیام‌رسان این مجتمع توسط مدیر بسته شده است.',
            MessagingAccess::blocked($user, $complex->id) => 'ارسال پیام برای شما در این مجتمع محدود شده است.',
            default => null,
        };
    }

    private function messengerComplex(User $user): ?Complex
    {
        return $user->isSuperAdmin()
            ? (session('active_complex_id') ? Complex::find(session('active_complex_id')) : null)
            : $user->complex;
    }
}
