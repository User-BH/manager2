<?php

namespace App\Services\Messenger;

use App\Enums\ManagerPermission;
use App\Enums\MessageAudience;
use App\Enums\PollVoterScope;
use App\Enums\PollWeightMode;
use App\Exceptions\DomainException;
use App\Models\Complex;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Unit;
use App\Models\User;
use App\Services\Account\ManagerAuthority;
use App\Support\PrivateFiles;
use App\Support\PublicIdentity;
use App\Support\Uploads;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * فرستادنِ یک پیام در یک گفت‌وگو (مرحلهٔ ۶ · فاز ۱۲) — **تنها** راهِ نوشتنِ
 * پیام، چه از API تازه چه از API قدیم.
 *
 * ─── سه تضمین ───────────────────────────────────────────────────────────────
 * ۱. **یکپارچگی:** پیام، پیوست، نظرسنجی و «آخرین پیامِ گفت‌وگو» در یک تراکنش؛
 *    شکستِ هرکدام هیچ‌کدام را باقی نمی‌گذارد (پیوست با `Uploads::keepIf`).
 * ۲. **بی‌تکرار:** `client_id` که کلاینت پیش از ارسال می‌سازد. ارسالِ دوباره
 *    پس از قطعی همان پیام را برمی‌گرداند؛ حتی دو درخواستِ هم‌زمان، چون
 *    یکتاییِ `(user_id, client_id)` در دیتابیس است.
 * ۳. **سازگاری در دوره‌ی گذار:** ستون‌های قدیم (`audience`، `unit_id`،
 *    `message_units`) هم نوشته می‌شوند — نسخه‌ی قبل و `PollService` همان‌ها را
 *    می‌خوانند و برگشت بی‌خطر می‌ماند.
 *
 * ترتیب: شناسه‌ی پیام. `last_message_id` فقط رو به جلو می‌رود
 * (`where last_message_id < id`)، پس دو ارسالِ هم‌زمان ترتیب را وارونه نمی‌کنند.
 */
class MessageSender
{
    /**
     * @param  array<string, mixed>  $data  داده‌ی اعتبارسنجی‌شده (`body`، `client_id`، `poll_*`)
     * @return array{0: Message, 1: bool} پیام، و اینکه تازه ساخته شد یا تکراری بود
     */
    public function send(Complex $complex, Conversation $conversation, User $user, array $data, ?UploadedFile $attachment = null): array
    {
        // بستنِ پیام‌رسان روی عضویتِ همین مجتمع است (۱۰/۹)؛ «ذخیره‌شده» یادداشتِ خودِ اوست و بسته نمی‌شود
        if (! $complex->messenger_enabled || ($conversation->type !== Conversation::SAVED && MessagingAccess::blocked($user, $complex->id))) {
            abort(403, 'امکان ارسال پیام برای شما فعال نیست.');
        }

        if (! $conversation->allowsPostingBy($user)) {
            throw new DomainException($conversation->readOnlyReason(), 'messenger.read_only', 403);
        }

        /*
         * بندِ ۶۱ (مرحلهٔ ۱۰ · فاز ۱۱): نظرسنجی فقط در گروه — گروهِ مجتمع یا گروهِ مدیر — نه در گفت‌وگوی خصوصی، و نه
         * بی‌صدا به پیامِ ساده تبدیل‌شده. (فیلدهای نظرسنجی از کسی که اجازه ندارد نادیده‌اند: ساختن کارِ مدیر و مدیرِ فرعیِ دارای همین مجوز است، ۱۶/۷.)
         */
        if (! empty($data['poll_question']) && app(ManagerAuthority::class)->allows($user, ManagerPermission::Polls)
            && ! in_array($conversation->type, [Conversation::CHANNEL, Conversation::GROUP], true)) {
            throw DomainException::invalid('نظرسنجی فقط در گروه ساخته می‌شود.', 'messenger.poll_only_in_groups');
        }

        $clientId = $data['client_id'] ?? null;

        if ($clientId !== null && ($existing = $this->existing($user, $clientId, $conversation))) {
            return [$existing, false];
        }

        // پاسخ فقط به پیامی از **همین** گفت‌وگو که هنوز دیده می‌شود (فاز ۱۴)
        $data['reply_to_id'] = $this->replyTarget($conversation, $user, $data['reply_to_id'] ?? null);

        try {
            return [$this->write($complex, $conversation, $user, $data, $attachment), true];
        } catch (UniqueConstraintViolationException $e) {
            // ارسالِ هم‌زمانِ همان `client_id` — دیگری زودتر نوشت
            $existing = $clientId !== null ? $this->existing($user, $clientId, $conversation) : null;

            if ($existing === null) {
                throw $e;
            }

            return [$existing, false];
        }
    }

    /**
     * پیامِ پیشینِ همین کاربر با همین شناسه‌ی کلاینت.
     *
     * ⚠️ شناسه در گفت‌وگوی دیگری مصرف شده باشد، ۴۰۹ — نه برگرداندنِ آن پیام،
     * که از گفت‌وگوی دیگر خبر می‌داد.
     */
    private function existing(User $user, string $clientId, Conversation $conversation): ?Message
    {
        $message = Message::withoutGlobalScopes()->where('user_id', $user->id)->where('client_id', $clientId)->first();

        if ($message !== null && $message->conversation_id !== $conversation->id) {
            throw DomainException::conflict('این شناسه‌ی ارسال پیش‌تر به کار رفته است.', 'messenger.client_id_reused');
        }

        return $message;
    }

    /**
     * هدایتِ پیامی که فرستنده می‌بیند به گفت‌وگویی که در آن می‌نویسد (مرحلهٔ ۱۰ · فاز ۱۰؛ بندهای ۵۲ و ۵۳).
     *
     * نسخه‌ی جدا، نه ارجاع: متن و پیوست **کپی** می‌شوند، پس حذفِ مبدأ نسخه را پاک نمی‌کند و حذفِ نسخه فایلِ مبدأ را. نامِ
     * نویسنده‌ی مبدأ همان لحظه ثبت می‌شود. همان دروازه‌های ارسال: پیام‌رسانِ روشن، عضوِ بازنشده، و مقصدی که این شخص در
     * آن می‌نویسد. پیامِ حذف‌شده، پنهان‌شده و نظرسنجی هدایت نمی‌شوند. `client_id` همان تکرارناپذیریِ ارسال است.
     *
     * ⚠️ دیدنِ مبدأ را فراخواننده با `Message::visibleTo` سنجیده است (۴۰۴ برای نادیدنی).
     *
     * @return array{0: Message, 1: bool}
     */
    public function forward(Complex $complex, Conversation $target, User $user, Message $source, ?string $clientId = null): array
    {
        if (! $complex->messenger_enabled || ($target->type !== Conversation::SAVED && MessagingAccess::blocked($user, $complex->id))) {
            abort(403, 'امکان ارسال پیام برای شما فعال نیست.');
        }

        if (! $target->allowsPostingBy($user)) {
            throw new DomainException($target->readOnlyReason(), 'messenger.read_only', 403);
        }

        $this->ensureForwardable($source);

        if ($clientId !== null && ($existing = $this->existing($user, $clientId, $target))) {
            return [$existing, false];
        }

        [$audience, $unitId] = $this->legacyAudience($target);
        $disk = Storage::disk(PrivateFiles::name());
        $copy = null;

        if ($source->attachment_path !== null) {
            $extension = pathinfo($source->attachment_path, PATHINFO_EXTENSION);
            $copy = 'messages/'.$complex->id.'/'.Str::random(40).($extension !== '' ? '.'.$extension : '');
            $disk->copy($source->attachment_path, $copy);
        }

        try {
            $message = DB::transaction(function () use ($complex, $target, $user, $source, $clientId, $audience, $unitId, $copy): Message {
                $message = Message::create([
                    'complex_id' => $complex->id,
                    'conversation_id' => $target->id,
                    'user_id' => $user->id,
                    'client_id' => $clientId,
                    'body' => $source->body,
                    'audience' => $audience,
                    'unit_id' => $unitId,
                    'attachment_path' => $copy,
                    'attachment_name' => $copy !== null ? $source->attachment_name : null,
                    'attachment_kind' => $copy !== null ? $source->attachment_kind : null,
                    'author_name' => PublicIdentity::nameOf($user),
                    'author_role' => $user->role->value,
                    'unit_label' => $this->unitLabel($user),
                    'forwarded_from_id' => $source->id,
                    'forwarded_author_name' => $source->author_name,
                ]);

                if ($audience === MessageAudience::Units) {
                    $message->recipientUnits()->sync($target->units()->pluck('units.id'));
                }

                Conversation::withoutGlobalScopes()
                    ->whereKey($target->id)
                    ->where('last_message_id', '<', $message->id)
                    ->update(['last_message_id' => $message->id, 'last_message_at' => $message->created_at]);

                return $message;
            }, attempts: 3);
        } catch (\Throwable $e) {
            if ($copy !== null) {
                $disk->delete($copy);
            }

            throw $e;
        }

        return [$message, true];
    }

    /** پیامِ حذف‌شده، پنهان‌شده و نظرسنجی هدایت نمی‌شوند. */
    public function ensureForwardable(Message $source): void
    {
        if ($source->isDeleted() || $source->is_hidden || $source->poll !== null) {
            throw DomainException::invalid('این پیام هدایت نمی‌شود.', 'messenger.not_forwardable');
        }
    }

    /** @param  array<string, mixed>  $data */
    private function write(Complex $complex, Conversation $conversation, User $user, array $data, ?UploadedFile $attachment): Message
    {
        [$audience, $unitId] = $this->legacyAudience($conversation);

        $create = function (?string $path) use ($complex, $conversation, $user, $data, $attachment, $audience, $unitId): Message {
            $message = Message::create([
                'complex_id' => $complex->id,
                'conversation_id' => $conversation->id,
                'user_id' => $user->id,
                'client_id' => $data['client_id'] ?? null,
                'reply_to_id' => $data['reply_to_id'],
                'body' => $data['body'] ?? '',
                'audience' => $audience,
                'unit_id' => $unitId,
                'attachment_path' => $path,
                'attachment_name' => $attachment ? Uploads::safeOriginalName($attachment) : null,
                'attachment_kind' => $attachment ? $this->attachmentKind($attachment, $data) : null,
                'author_name' => PublicIdentity::nameOf($user),
                'author_role' => $user->role->value,
                'unit_label' => $this->unitLabel($user),
            ]);

            if ($audience === MessageAudience::Units) {
                $message->recipientUnits()->sync($conversation->units()->pluck('units.id'));
            }

            // نظرسنجی تصمیمِ ساختمان است؛ مدیر، یا مدیرِ فرعیِ دارای همین مجوز (۱۶/۷)
            if (! empty($data['poll_question']) && app(ManagerAuthority::class)->allows($user, ManagerPermission::Polls)) {
                $this->createPoll($message, $data);
            }

            Conversation::withoutGlobalScopes()
                ->whereKey($conversation->id)
                ->where('last_message_id', '<', $message->id)
                ->update(['last_message_id' => $message->id, 'last_message_at' => $message->created_at]);

            return $message;
        };

        return DB::transaction(
            fn () => $attachment
                // پیوستِ عادی با پسوندِ سنجیده‌اش؛ ضبط‌شده‌ها با حدسِ محتوا، مثلِ پیش
                ? Uploads::keepIf($attachment, 'messages/'.$complex->id, $create, null, ($data['is_voice'] ?? false) || ($data['is_video_message'] ?? false)
                    ? null
                    : strtolower($attachment->getClientOriginalExtension()))
                : $create(null),
            attempts: 3,
        );
    }

    /**
     * ستون‌های قدیم برای این گفت‌وگو — همان معنای دیدِ پیش از فاز ۱۲.
     *
     * @return array{0: MessageAudience, 1: int|null}
     */
    private function legacyAudience(Conversation $conversation): array
    {
        return match ($conversation->type) {
            Conversation::CHANNEL => [MessageAudience::All, null],
            Conversation::UNIT => [MessageAudience::Management, $conversation->unit_id],
            Conversation::GROUP => [MessageAudience::Units, null],
            default => [MessageAudience::Management, null],
        };
    }

    /** @param  array<string, mixed>  $data */
    private function createPoll(Message $message, array $data): void
    {
        $poll = $message->poll()->create([
            'question' => trim((string) $data['poll_question']),
            'voter_scope' => $data['poll_voter_scope'] ?? PollVoterScope::Residents->value,
            'weight_mode' => $data['poll_weight_mode'] ?? PollWeightMode::PerPerson->value,
            'quorum_percent' => $data['poll_quorum_percent'] ?? null,
            'allow_change' => (bool) ($data['poll_allow_change'] ?? true),
            'closes_at' => $data['poll_closes_at'] ?? null,
            // چندگزینه‌ای (بندِ ۶۴): سقف از شمارِ گزینه‌ها نمی‌گذرد
            'max_selections' => min(max(1, (int) ($data['poll_max_selections'] ?? 1)), count($data['poll_options'] ?? [])),
        ]);

        foreach (array_values($data['poll_options'] ?? []) as $index => $label) {
            $poll->options()->create(['label' => (string) $label, 'sort_order' => $index]);
        }
    }

    /**
     * `image` درون‌خطی نشان داده می‌شود و `audio` با پخش‌کننده (پیامِ صوتی، فاز ۱۴)؛
     * بقیه دانلود می‌شوند. نوعِ صوتی فقط از فیلدِ `voice` می‌آید که قاعده‌ی خودش را
     * دارد — نه از حدسِ نوعِ فایلی که به‌عنوانِ پیوستِ عادی آمده.
     */
    /** @param  array<string, mixed>  $data */
    private function attachmentKind(UploadedFile $file, array $data): string
    {
        return match (true) {
            (bool) ($data['is_voice'] ?? false) => 'audio',
            // پیامِ ویدیوییِ ضبط‌شده (بندِ ۴۵)
            (bool) ($data['is_video_message'] ?? false) => 'video_message',
            default => AttachmentPolicy::kindOf($file) ?? 'file',
        };
    }

    /**
     * ⚠️ شناسه‌ی پیامِ گفت‌وگوی دیگر یا پیامِ پنهان‌شده (برای ساکن) به‌عنوانِ
     * «پاسخ به» پذیرفته نمی‌شود: پاسخ تکه‌ای از متنِ هدف را نشان می‌دهد، پس
     * راهی می‌شد برای دیدنِ پیامی که کاربر حقِ دیدنش را ندارد.
     */
    private function replyTarget(Conversation $conversation, User $user, mixed $replyToId): ?int
    {
        if ($replyToId === null || $replyToId === '') {
            return null;
        }

        // پاسخ به پیامی که برایش دیدنی نیست (ساکنِ قبلیِ واحد) پیش‌نمایشش را لو می‌داد (F4)
        $target = Message::query()->where('conversation_id', $conversation->id)->visibleTo($user)->whereKey((int) $replyToId)->first();

        if ($target === null || $target->isDeleted() || ($target->is_hidden && ! ConversationRights::for($conversation, $user)->canHide)) {
            throw DomainException::invalid('پیامی که به آن پاسخ می‌دهید در دسترس نیست.', 'messenger.reply_unavailable');
        }

        return $target->id;
    }

    private function unitLabel(User $user): string
    {
        if ($user->isAdmin()) {
            return 'مدیریت';
        }

        /** @var Unit|null $unit */
        $unit = $user->currentUnits()->first();

        return $unit?->label() ?? '-';
    }
}
