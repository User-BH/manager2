<?php

namespace App\Services\System;

use App\Models\Backup;
use App\Models\Complex;
use App\Models\Feedback;
use App\Models\PlatformEvent;
use App\Models\Subscription;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\Notifications;
use App\Support\RequestId;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Throwable;

/**
 * ثبتِ رویدادهای واقعیِ پلتفرم (۱۴/۹؛ سند ۳۱–۳۳). از یک‌جا به مدل‌ها وصل است تا نقطه‌ی تازه‌ی ساختِ مجتمع یا تیکت از قلم نیفتد. شکستش عملیاتِ اصلی را
 * برنمی‌گرداند. کلیدِ یکتا تکرارِ همان رخداد را بی‌اثر می‌کند. رویدادِ دادهٔ آزمایشی نشان می‌گیرد و فقط ادمینِ آزمایشی می‌بیندش («جزئیات ۷»).
 */
final class PlatformEvents
{
    public static function record(
        string $type,
        string $severity,
        string $title,
        ?string $summary = null,
        ?string $url = null,
        ?string $subjectType = null,
        ?int $subjectId = null,
        ?string $dedupe = null,
        bool $demo = false,
        ?int $for = null,
    ): void {
        try {
            PlatformEvent::query()->insertOrIgnore([
                'type' => $type,
                'severity' => $severity,
                'title' => mb_substr($title, 0, 200),
                'summary' => $summary === null ? null : mb_substr($summary, 0, 255),
                'url' => $url,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'request_id' => RequestId::current(),
                'dedupe_key' => $dedupe,
                'occurred_at' => now(),
                'is_demo' => $demo,
                'user_id' => $for,
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function boot(): void
    {
        Complex::created(fn (Complex $c) => self::complexCreated($c));
        User::created(fn (User $u) => self::userRegistered($u));
        // نشانِ آزمایشی گاهی پس از ساخت می‌نشیند (`Complex::markDemoIf`)
        Complex::updated(fn (Complex $c) => $c->wasChanged('is_demo') ? self::follow('complex', $c->id, (bool) $c->is_demo) : null);
        User::updated(fn (User $u) => $u->wasChanged('is_demo') ? self::follow('user', $u->id, (bool) $u->is_demo) : null);
        Feedback::created(fn (Feedback $f) => self::record('feedback.received', PlatformEvent::INFO, 'بازخورد جدید', null, '/system/feedback', 'feedback', $f->id, 'feedback.received:'.$f->id, self::demoUser($f->user_id)));
        SupportTicket::created(fn (SupportTicket $t) => self::record('ticket.created', PlatformEvent::INFO, 'تیکت جدید: '.$t->title, null, '/system/tickets/'.$t->id, 'ticket', $t->id, 'ticket.created:'.$t->id, self::demoUser($t->user_id)));
        Subscription::saved(function (Subscription $s): void {
            if ($s->wasChanged('status') || $s->wasRecentlyCreated) {
                $failed = $s->status === 'failed';
                self::record('subscription.changed', $failed ? PlatformEvent::WARNING : PlatformEvent::INFO, 'اشتراک: '.$s->statusLabel(), null, $s->complex_id ? '/system/complexes/'.$s->complex_id : '/system/purchases', 'subscription', $s->id, 'subscription.changed:'.$s->id.':'.$s->status, self::demoComplex($s->complex_id));
            }
        });
        Backup::saved(function (Backup $b): void {
            if ($b->status === 'failed' && $b->wasChanged('status')) {
                self::record('backup.failed', PlatformEvent::CRITICAL, 'شکست بکاپ', null, '/system/backup', 'backup', $b->id, 'backup.failed:'.$b->id);
            }
        });
        Event::listen(NotificationSent::class, function (NotificationSent $sent): void {
            if ($sent->response instanceof DatabaseNotification && $sent->notifiable instanceof User && $sent->notifiable->isSuperAdmin()) {
                self::personal($sent->notifiable, $sent->response->data);
            }
        });
    }

    private static function complexCreated(Complex $c): void
    {
        self::record('complex.created', PlatformEvent::INFO, 'مجتمع جدید: '.$c->name, null, '/system/complexes/'.$c->id, 'complex', $c->id, 'complex.created:'.$c->id, (bool) $c->is_demo);
    }

    private static function userRegistered(User $u): void
    {
        if (! $u->isSuperAdmin()) {
            self::record('user.registered', PlatformEvent::INFO, 'ثبت‌نام کاربر جدید'.($u->name ? ': '.$u->name : ''), null, '/system/members/'.$u->id, 'user', $u->id, 'user.registered:'.$u->id, (bool) $u->is_demo);
        }
    }

    /**
     * اعلانِ شخصیِ یک مدیرِ سامانه در همان صندوقِ رویدادها، فقط برای خودِ او. تیکتِ تازه از قبل رویدادِ خودش را دارد.
     *
     * @param  array<string, mixed>  $data
     */
    private static function personal(User $admin, array $data): void
    {
        $type = (string) ($data['type'] ?? '');
        if ($type === 'support.admin_ticket_opened') {
            return;
        }

        self::record(
            match (true) {
                isset($data['adminTicketId']) => 'ticket.replied',
                $type === 'system_health' => 'system.health',
                default => 'account.notice',
            },
            match (true) {
                $type === 'system_health' && ($data['status'] ?? null) === 'down' => PlatformEvent::CRITICAL,
                $type === 'system_health' => PlatformEvent::WARNING,
                default => PlatformEvent::INFO,
            },
            (string) ($data['title'] ?? 'اعلان'),
            isset($data['body']) ? (string) $data['body'] : null,
            Notifications::linkFor($data),
            demo: (bool) $admin->is_demo,
            for: $admin->id,
        );
    }

    private static function follow(string $type, int $id, bool $demo): void
    {
        PlatformEvent::query()->where('subject_type', $type)->where('subject_id', $id)->update(['is_demo' => $demo]);
    }

    private static function demoUser(?int $id): bool
    {
        return $id !== null && User::withoutGlobalScopes()->whereKey($id)->where('is_demo', true)->exists();
    }

    private static function demoComplex(?int $id): bool
    {
        return $id !== null && Complex::withoutGlobalScopes()->whereKey($id)->where('is_demo', true)->exists();
    }
}
