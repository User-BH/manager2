<?php

namespace App\Services\Messenger;

use App\Exceptions\DomainException;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageReport;
use App\Models\User;
use App\Support\Audit;
use App\Support\PrivateFiles;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * پاک کردنِ چند پیام، کلِ تاریخچه یا خودِ گروه («جزئیات ۶»، بندِ ۲).
 *
 * هر سه محتوا را واقعاً پاک می‌کنند، نه فقط از صفحه: متن خالی و فایل از دیسک برداشته می‌شود. فایل‌ها همیشه **پس از** ثبتِ
 * تراکنش می‌روند؛ اگر تراکنش برمی‌گشت، پیوستِ پیامِ زنده گم می‌شد.
 */
final class ThreadCleanup
{
    /** سقفِ انتخاب در یک درخواست */
    public const MAX_SELECTED = 100;

    public function __construct(private readonly MessageActions $actions) {}

    /**
     * حذفِ پیام‌های انتخاب‌شده: یا همه یا هیچ. اگر یکی مجاز نباشد، چیزی حذف نمی‌شود تا کاربر نیمه‌کاره نماند.
     *
     * @param  Collection<int, Message>  $messages
     */
    public function deleteMany(Conversation $conversation, Collection $messages, User $user): void
    {
        $paths = DB::transaction(fn () => $messages
            ->map(fn (Message $message) => $this->actions->erase($conversation, $message, $user))
            ->filter()->values()->all());

        $this->dropFiles($paths);
    }

    /** همه‌ی پیام‌های این گفت‌وگو، برای همه‌ی طرف‌ها */
    public function clear(Conversation $conversation, User $user): int
    {
        if (! ConversationRights::for($conversation, $user)->canClear) {
            throw new DomainException('پاک کردن تاریخچه فقط با مدیر اصلی یا ناظر همین گروه است.', 'messenger.clear_forbidden', 403);
        }

        [$count, $paths] = DB::transaction(function () use ($conversation, $user): array {
            // پیامی که هم‌زمان می‌رسد یا پیش از این قفل است و پاک می‌شود، یا پس از آن و می‌ماند
            Conversation::withoutGlobalScopes()->whereKey($conversation->id)->lockForUpdate()->first();
            $rows = DB::table('messages')->where('conversation_id', $conversation->id)->whereNull('cleared_at')->get(['id', 'attachment_path']);
            $now = now();

            foreach ($rows->pluck('id')->chunk(500) as $ids) {
                DB::table('message_reactions')->whereIn('message_id', $ids)->delete();
                DB::table('message_reports')->whereIn('message_id', $ids)->whereNull('resolved_at')
                    ->update(['resolution' => MessageReport::DISMISS, 'resolved_by' => $user->id, 'resolved_at' => $now]);
                DB::table('messages')->whereIn('id', $ids)->whereNull('deleted_at')->update(['deleted_at' => $now, 'deleted_by' => $user->id]);
                DB::table('messages')->whereIn('id', $ids)->update([
                    'body' => '', 'attachment_path' => null, 'attachment_name' => null, 'attachment_kind' => null,
                    'cleared_at' => $now, 'updated_at' => $now,
                ]);
            }
            DB::table('conversation_pins')->where('conversation_id', $conversation->id)->delete();

            return [$rows->count(), $rows->pluck('attachment_path')->filter()->values()->all()];
        }, attempts: 3);

        if ($count > 0) {
            Audit::log('messenger.history_cleared', 'پاک کردن تاریخچه گفت‌وگو', $conversation, ['messages' => $count]);
            LiveSignal::bump($conversation->id, $conversation->complex_id);
        }
        $this->dropFiles($paths);

        return $count;
    }

    /**
     * حذفِ کاملِ گروهی که مدیر ساخته — با همه‌ی پیام‌ها، نظرسنجی‌ها و فایل‌هایش. گروهِ مجتمع، «ذخیره‌شده» و گفت‌وگوی اعضا
     * هرگز.
     */
    public function dissolve(Conversation $conversation): void
    {
        if ($conversation->type !== Conversation::GROUP) {
            throw DomainException::conflict('فقط گروه‌هایی که مدیر ساخته حذف می‌شوند.', 'messenger.not_removable');
        }

        $paths = DB::transaction(function () use ($conversation): array {
            Conversation::withoutGlobalScopes()->whereKey($conversation->id)->lockForUpdate()->first();
            $rows = DB::table('messages')->where('conversation_id', $conversation->id)->get(['id', 'attachment_path']);
            foreach ($rows->pluck('id')->chunk(500) as $ids) {
                DB::table('messages')->whereIn('id', $ids)->delete();
            }
            // واحدها، افراد، ناظرها و سنجاق‌ها جزءِ خودِ گروه‌اند و با آن می‌روند
            DB::table('conversations')->where('id', $conversation->id)->delete();
            Audit::log('messenger.group_deleted', 'حذف گروه پیام‌رسان: '.$conversation->title, null, [
                'conversation_id' => $conversation->id, 'title' => $conversation->title, 'messages' => $rows->count(),
            ]);

            return $rows->pluck('attachment_path')->filter()->values()->all();
        }, attempts: 3);

        LiveSignal::bump($conversation->id, $conversation->complex_id);
        $this->dropFiles($paths);
    }

    /** @param  list<string>  $paths */
    private function dropFiles(array $paths): void
    {
        foreach (array_chunk($paths, 200) as $chunk) {
            Storage::disk(PrivateFiles::name())->delete($chunk);
        }
    }
}
