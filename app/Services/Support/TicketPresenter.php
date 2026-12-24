<?php

namespace App\Services\Support;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Support\Jalali;
use Illuminate\Support\Str;

/**
 * شکلِ پاسخِ تیکت برای دو مخاطب (۱۴/۴). مرزِ «کاربر چه می‌بیند» در کوئری است (`publicMessages`)؛ این‌جا فقط نمایش:
 * کاربر نامِ کارشناس، اولویت، مسئول و یادداشتِ داخلی را نمی‌بیند — پاسخِ تیم «پشتیبانیِ ساکنا» است.
 */
final class TicketPresenter
{
    /** @return array<string, mixed> */
    public static function summary(SupportTicket $ticket, bool $staff): array
    {
        return [
            'id' => $ticket->id,
            'number' => $ticket->number(),
            'title' => $ticket->title,
            'topic' => $ticket->topic->value,
            'topicLabel' => $ticket->topic->label(),
            'status' => $ticket->status->value,
            'statusLabel' => $staff ? $ticket->status->staffLabel() : $ticket->status->label(),
            'statusColor' => $ticket->status->color(),
            'createdAt' => Jalali::dateTime($ticket->created_at),
            'lastActivityAt' => $ticket->last_activity_at ? Jalali::dateTime($ticket->last_activity_at) : null,
            'repliesCount' => (int) ($ticket->replies_count ?? 0),
            ...($staff ? [
                'priority' => $ticket->priority->value,
                'priorityLabel' => $ticket->priority->label(),
                'sender' => $ticket->owner ? ['id' => $ticket->owner->id, 'name' => $ticket->owner->name, 'phone' => $ticket->owner->phone] : null,
                'complex' => $ticket->complex?->name,
                'assignee' => $ticket->assignee ? ['id' => $ticket->assignee->id, 'name' => $ticket->assignee->name] : null,
                'lastStaffReplyAt' => $ticket->last_staff_reply_at ? Jalali::dateTime($ticket->last_staff_reply_at) : null,
            ] : [
                'hasUnreadReply' => $ticket->hasUnreadReply(),
                // فقط وقتی بارگذاری شده (فهرست)؛ جزئیات خودِ گفت‌وگو را دارد
                ...($ticket->relationLoaded('latestPublicReply') ? ['lastMessage' => $ticket->latestPublicReply ? [
                    'fromStaff' => (bool) $ticket->latestPublicReply->from_staff,
                    'preview' => Str::limit((string) $ticket->latestPublicReply->body, 90),
                ] : null] : []),
            ]),
        ];
    }

    /**
     * @param  iterable<SupportTicketMessage>  $messages
     * @return list<array<string, mixed>>
     */
    public static function thread(SupportTicket $ticket, iterable $messages, bool $staff): array
    {
        $names = $staff ? User::query()->whereIn('id', collect($messages)->pluck('meta.to')->merge(collect($messages)->pluck('meta.from'))->filter(fn ($v) => is_numeric($v))->unique())->pluck('name', 'id') : collect();
        $base = $staff ? '/api/v1/system/tickets/' : '/api/v1/support/tickets/';

        $rows = [];
        foreach ($messages as $m) {
            $rows[] = [
                'id' => $m->id,
                'kind' => $m->kind,
                'internal' => $m->visibility === SupportTicketMessage::INTERNAL,
                'fromStaff' => $m->from_staff,
                'author' => $m->from_staff && ! $staff ? 'پشتیبانی ساکنا' : ($m->author->name ?? '—'),
                'body' => $m->body,
                'event' => $m->kind === SupportTicketMessage::EVENT ? self::eventLabel($m, $staff, $names->all()) : null,
                'attachment' => $m->attachment_path ? [
                    'name' => $m->attachment_name,
                    'url' => $base.$ticket->id.'/messages/'.$m->id.'/attachment',
                ] : null,
                'createdAt' => Jalali::dateTime($m->created_at),
            ];
        }

        return $rows;
    }

    /** @param  array<int|string, string>  $names */
    private static function eventLabel(SupportTicketMessage $m, bool $staff, array $names): string
    {
        $meta = $m->meta ?? [];
        $from = (string) ($meta['from'] ?? '');
        $to = (string) ($meta['to'] ?? '');

        return match ($meta['field'] ?? null) {
            'status' => 'وضعیت: «'.self::status($from, $staff).'» ← «'.self::status($to, $staff).'»',
            'priority' => 'اولویت: «'.(TicketPriority::tryFrom($from)?->label() ?? '—').'» ← «'.(TicketPriority::tryFrom($to)?->label() ?? '—').'»',
            'assignee' => 'مسئول رسیدگی: '.($to === '' ? 'بدون مسئول' : ($names[$to] ?? '—')),
            default => '—',
        };
    }

    private static function status(string $value, bool $staff): string
    {
        $status = TicketStatus::tryFrom($value);

        return $status === null ? '—' : ($staff ? $status->staffLabel() : $status->label());
    }
}
