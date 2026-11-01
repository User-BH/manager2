<?php

namespace App\Services\Support;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Notifications\SupportTicketAdminNotification;
use App\Notifications\SupportTicketNotification;
use App\Support\Audit;
use App\Support\Uploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * همه‌ی نوشتن‌های تیکتِ پشتیبانی (۱۴/۴؛ سندِ اولیه ۱۱، سندِ سوپر ادمین ۶۶–۶۹) — یک جا، تا قاعده‌ها در کنترلر پخش نشوند.
 *
 * - ثبت و پاسخ زیرِ قفلِ ردیفِ حسابِ کاربر: دو کلیک یا تلاشِ دوباره‌ی شبکه همان تیکت و همان پیام را برمی‌گرداند، نه
 *   دومی (۱۱.۲، «ثبتِ تکراری» و «درخواستِ هم‌زمان»).
 * - فایل فقط اگر ردیفش نوشته شد می‌ماند (`Uploads::keepIf`) — نه تیکتِ ناقص، نه فایلِ یتیم (۱۱.۳).
 * - اعلان **پس از** تراکنش و بی‌آن‌که شکستش پاسخ را برگرداند یا دوباره ثبت کند (۱۱.۶): پاسخ در دیتابیس است و کاربر در
 *   صفحه‌ی تیکت می‌بیندش؛ شکستِ اعلان فقط گزارش می‌شود.
 * - متن و پیوست هرگز در حسابرسی نمی‌نشیند (۱۱.۸) — فقط شناسه‌ها و تغییرِ وضعیت.
 */
final class TicketDesk
{
    /** همان متن از همان کس در این بازه «دوباره‌فرستادن» است، نه پیامِ تازه */
    private const DUPLICATE_SECONDS = 120;

    /**
     * @param  array{title: string, topic: string, body: string}  $data
     * @return array{0: SupportTicket, 1: bool} تیکت و این‌که تازه ساخته شد
     */
    public function open(User $user, ?int $complexId, array $data, ?UploadedFile $file): array
    {
        $write = fn (?string $path) => DB::transaction(function () use ($user, $complexId, $data, $file, $path): array {
            User::withoutGlobalScopes()->whereKey($user->id)->lockForUpdate()->first();

            $existing = SupportTicket::query()->ownedBy($user)
                ->where('title', $data['title'])->where('created_at', '>=', now()->subSeconds(self::DUPLICATE_SECONDS))
                ->whereHas('messages', fn ($q) => $q->where('kind', SupportTicketMessage::REPLY)->where('body', $data['body']))
                ->first();
            if ($existing !== null) {
                // فایلِ همین تلاشِ تکراری ردیفی ندارد؛ پاک می‌شود
                throw new DuplicateTicket($existing);
            }

            $ticket = SupportTicket::create([
                'user_id' => $user->id, 'complex_id' => $complexId, 'title' => $data['title'], 'topic' => $data['topic'],
                'status' => TicketStatus::New, 'priority' => TicketPriority::Normal, 'last_activity_at' => now(),
            ]);
            $this->message($ticket, $user, SupportTicketMessage::REPLY, SupportTicketMessage::PUBLIC, false, $data['body'], $path, $file);

            return [$ticket, true];
        }, attempts: 3);

        try {
            [$ticket] = $file ? Uploads::keepIf($file, 'tickets/'.$user->id, $write) : $write(null);
        } catch (DuplicateTicket $duplicate) {
            return [$duplicate->ticket, false];
        }

        Audit::log('ticket.opened', 'ثبتِ تیکتِ '.$ticket->number(), null, ['ticket' => $ticket->id, 'topic' => $ticket->topic->value]);
        $this->notifyStaff($ticket, SupportTicketAdminNotification::OPENED);

        return [$ticket, true];
    }

    /** پاسخِ مالک — تیکتِ بسته پاسخ نمی‌گیرد؛ تیکتِ پاسخ‌داده یا منتظرِ کاربر دوباره «در حال بررسی» می‌شود */
    public function ownerReply(SupportTicket $ticket, User $owner, string $body, ?UploadedFile $file): SupportTicketMessage
    {
        $message = $this->reply($ticket, $owner, $body, $file, false, function (SupportTicket $row): void {
            if (in_array($row->status, [TicketStatus::Answered, TicketStatus::WaitingUser], true)) {
                $row->status = TicketStatus::InProgress;
            }
        });

        $this->notifyStaff($ticket->refresh(), SupportTicketAdminNotification::REPLIED);

        return $message;
    }

    /** پاسخِ تیمِ پشتیبانی — تیکت «پاسخ داده‌شده» یا، اگر پرسشی از کاربر مانده، «منتظرِ پاسخِ کاربر» */
    public function staffReply(SupportTicket $ticket, User $staff, string $body, ?UploadedFile $file, bool $awaitUser): SupportTicketMessage
    {
        $message = $this->reply($ticket, $staff, $body, $file, true, function (SupportTicket $row) use ($awaitUser): void {
            $row->status = $awaitUser ? TicketStatus::WaitingUser : TicketStatus::Answered;
            $row->last_staff_reply_at = now();
        });

        Audit::log('ticket.replied', 'پاسخ به تیکتِ '.$ticket->number(), null, ['ticket' => $ticket->id, 'message' => $message->id]);
        $this->notifyOwner($ticket->refresh(), SupportTicketNotification::REPLIED);

        return $message;
    }

    /** یادداشتِ داخلی — هرگز به مالک نمی‌رسد، نه در API و نه در اعلان (۶۶) */
    public function note(SupportTicket $ticket, User $staff, string $body): SupportTicketMessage
    {
        $note = DB::transaction(function () use ($ticket, $staff, $body): SupportTicketMessage {
            $row = $this->locked($ticket);
            $row->forceFill(['last_activity_at' => now()])->save();

            return $this->message($row, $staff, SupportTicketMessage::NOTE, SupportTicketMessage::INTERNAL, true, $body);
        });

        Audit::log('ticket.noted', 'یادداشتِ داخلی روی تیکتِ '.$ticket->number(), null, ['ticket' => $ticket->id, 'message' => $note->id]);

        return $note;
    }

    /** بستنِ تیکت به دستِ مالک — تنها وضعیتی که کاربرِ عادی تعیین می‌کند */
    public function closeByOwner(SupportTicket $ticket, User $owner): SupportTicket
    {
        $row = DB::transaction(function () use ($ticket, $owner): SupportTicket {
            $row = $this->locked($ticket);
            if ($row->status === TicketStatus::Closed) {
                throw DomainException::conflict('این تیکت پیش‌تر بسته شده است.', 'ticket.closed');
            }
            $this->event($row, $owner, false, 'status', $row->status->value, TicketStatus::Closed->value);
            $row->forceFill(['status' => TicketStatus::Closed, 'closed_at' => now(), 'last_activity_at' => now()])->save();

            return $row;
        });

        Audit::log('ticket.closed', 'بستنِ تیکتِ '.$row->number().' به دستِ کاربر', null, ['ticket' => $row->id]);

        return $row;
    }

    /**
     * تغییرِ وضعیت، اولویت یا مسئول به دستِ تیم (۶۷) — وضعیت فقط طبقِ `TicketStatus::canMoveTo`؛ مسئول فقط سوپر ادمینِ
     * فعال. هر تغییر یک رویداد در تاریخچه می‌گذارد؛ هیچ پیامی پاک یا بازنویسی نمی‌شود.
     *
     * @param  array{status?: string|null, priority?: string|null, assignee_id?: int|null}  $changes
     */
    public function update(SupportTicket $ticket, User $staff, array $changes): SupportTicket
    {
        $statusChanged = false;
        $row = DB::transaction(function () use ($ticket, $staff, $changes, &$statusChanged): SupportTicket {
            $row = $this->locked($ticket);

            if (($changes['status'] ?? null) !== null && $changes['status'] !== $row->status->value) {
                $to = TicketStatus::from($changes['status']);
                if (! $row->status->canMoveTo($to)) {
                    throw DomainException::invalid('این تغییرِ وضعیت مجاز نیست.', 'ticket.transition', ['status' => ['از «'.$row->status->staffLabel().'» به «'.$to->staffLabel().'» نمی‌شود رفت.']]);
                }
                $this->event($row, $staff, true, 'status', $row->status->value, $to->value);
                $row->status = $to;
                $row->closed_at = $to === TicketStatus::Closed ? now() : null;
                $statusChanged = true;
            }

            if (($changes['priority'] ?? null) !== null && $changes['priority'] !== $row->priority->value) {
                $this->event($row, $staff, true, 'priority', $row->priority->value, $changes['priority'], SupportTicketMessage::INTERNAL);
                $row->priority = TicketPriority::from($changes['priority']);
            }

            if (array_key_exists('assignee_id', $changes) && $changes['assignee_id'] !== $row->assignee_id) {
                $assignee = $changes['assignee_id'] === null ? null
                    : User::query()->whereKey($changes['assignee_id'])->where('role', UserRole::SuperAdmin)->where('is_active', true)->first()
                        ?? throw DomainException::invalid('مسئولِ رسیدگی باید سوپر ادمینِ فعال باشد.', 'ticket.assignee', ['assignee_id' => ['این حساب نمی‌تواند مسئولِ تیکت باشد.']]);
                $this->event($row, $staff, true, 'assignee', (string) $row->assignee_id, (string) $assignee?->id, SupportTicketMessage::INTERNAL);
                $row->assignee_id = $assignee?->id;
            }

            if ($row->isDirty()) {
                $row->last_activity_at = now();
                $row->save();
            }

            return $row;
        });

        if ($row->wasChanged()) {
            Audit::log('ticket.updated', 'تغییرِ تیکتِ '.$row->number(), null, ['ticket' => $row->id, 'changes' => array_keys(array_filter($changes, fn ($v) => $v !== null))]);
        }
        if ($statusChanged) {
            $this->notifyOwner($row, SupportTicketNotification::STATUS);
        }

        return $row;
    }

    /** مالک تیکت را دید — نشانِ «پاسخِ تازه» خاموش */
    public function markRead(SupportTicket $ticket): void
    {
        if ($ticket->hasUnreadReply()) {
            $ticket->forceFill(['owner_read_at' => now()])->saveQuietly();
        }
    }

    /** @param  callable(SupportTicket): void  $transition */
    private function reply(SupportTicket $ticket, User $author, string $body, ?UploadedFile $file, bool $staff, callable $transition): SupportTicketMessage
    {
        $write = fn (?string $path) => DB::transaction(function () use ($ticket, $author, $body, $file, $staff, $transition, $path): SupportTicketMessage {
            $row = $this->locked($ticket);
            if ($row->status === TicketStatus::Closed) {
                throw DomainException::conflict($staff ? 'تیکتِ بسته پاسخ نمی‌گیرد؛ نخست دوباره بازش کنید.' : 'این تیکت بسته شده است؛ برای پرسشِ تازه تیکتِ تازه ثبت کنید.', 'ticket.closed');
            }

            $existing = $row->messages()->where('author_id', $author->id)->where('kind', SupportTicketMessage::REPLY)
                ->where('body', $body)->where('created_at', '>=', now()->subSeconds(self::DUPLICATE_SECONDS))->first();
            if ($existing !== null) {
                throw new DuplicateTicket($row, $existing);
            }

            $message = $this->message($row, $author, SupportTicketMessage::REPLY, SupportTicketMessage::PUBLIC, $staff, $body, $path, $file);
            $transition($row);
            $row->last_activity_at = now();
            $row->save();

            return $message;
        }, attempts: 3);

        try {
            return $file ? Uploads::keepIf($file, 'tickets/'.$ticket->user_id, $write) : $write(null);
        } catch (DuplicateTicket $duplicate) {
            return $duplicate->reply ?? throw $duplicate;
        }
    }

    private function locked(SupportTicket $ticket): SupportTicket
    {
        return SupportTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
    }

    private function message(SupportTicket $ticket, User $author, string $kind, string $visibility, bool $staff, ?string $body, ?string $path = null, ?UploadedFile $file = null): SupportTicketMessage
    {
        return $ticket->messages()->create([
            'author_id' => $author->id, 'kind' => $kind, 'visibility' => $visibility, 'from_staff' => $staff, 'body' => $body,
            'attachment_path' => $path, 'attachment_name' => $file && $path ? Uploads::safeOriginalName($file) : null,
        ]);
    }

    private function event(SupportTicket $ticket, User $author, bool $staff, string $field, string $from, string $to, string $visibility = SupportTicketMessage::PUBLIC): void
    {
        $ticket->messages()->create([
            'author_id' => $author->id, 'kind' => SupportTicketMessage::EVENT, 'visibility' => $visibility, 'from_staff' => $staff,
            'meta' => ['field' => $field, 'from' => $from, 'to' => $to],
        ]);
    }

    private function notifyOwner(SupportTicket $ticket, string $event): void
    {
        $owner = $ticket->owner;
        if ($owner === null) {
            return;
        }

        try {
            $owner->notify(new SupportTicketNotification($ticket, $event));
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function notifyStaff(SupportTicket $ticket, string $event): void
    {
        try {
            $staff = $ticket->assignee_id !== null
                ? User::query()->whereKey($ticket->assignee_id)->where('is_active', true)->get()
                : User::query()->where('role', UserRole::SuperAdmin)->where('is_active', true)->get();
            Notification::send($staff, new SupportTicketAdminNotification($ticket, $event));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
