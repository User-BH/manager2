<?php

namespace App\Services\System;

use App\Models\AccountRecoveryRequest;
use App\Models\Backup;
use App\Models\Complex;
use App\Models\Feedback;
use App\Models\PlatformEvent;
use App\Models\Subscription;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\RequestId;
use Throwable;

/**
 * ثبتِ رویدادهای واقعیِ پلتفرم (۱۴/۹؛ سند ۳۱–۳۳). از یک‌جا به مدل‌ها وصل است تا نقطه‌ی تازه‌ی ساختِ مجتمع یا تیکت از قلم نیفتد. شکستش عملیاتِ اصلی را
 * برنمی‌گرداند. کلیدِ یکتا تکرارِ همان رخداد را بی‌اثر می‌کند. دادهٔ آزمایشی رویداد نمی‌سازد.
 */
final class PlatformEvents
{
    public static function record(string $type, string $severity, string $title, ?string $summary = null, ?string $url = null, ?string $subjectType = null, ?int $subjectId = null, ?string $dedupe = null): void
    {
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
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function boot(): void
    {
        Complex::created(function (Complex $c): void {
            if (! $c->is_demo) {
                self::record('complex.created', PlatformEvent::INFO, 'مجتمعِ تازه: '.$c->name, null, '/system/complexes/'.$c->id, 'complex', $c->id, 'complex.created:'.$c->id);
            }
        });
        User::created(function (User $u): void {
            if (! $u->isSuperAdmin() && ! $u->is_demo) {
                self::record('user.registered', PlatformEvent::INFO, 'ثبت‌نامِ کاربرِ تازه', null, '/system/members/'.$u->id, 'user', $u->id, 'user.registered:'.$u->id);
            }
        });
        Feedback::created(fn (Feedback $f) => self::record('feedback.received', PlatformEvent::INFO, 'بازخوردِ تازه', null, '/system/feedback', 'feedback', $f->id, 'feedback.received:'.$f->id));
        AccountRecoveryRequest::created(fn (AccountRecoveryRequest $r) => self::record('recovery.requested', PlatformEvent::WARNING, 'درخواستِ بازیابیِ حساب', null, '/system/account-recovery', 'recovery', $r->id, 'recovery.requested:'.$r->id));
        SupportTicket::created(fn (SupportTicket $t) => self::record('ticket.created', PlatformEvent::INFO, 'تیکتِ تازه: '.$t->title, null, '/system/tickets/'.$t->id, 'ticket', $t->id, 'ticket.created:'.$t->id));
        Subscription::saved(function (Subscription $s): void {
            if ($s->wasChanged('status') || $s->wasRecentlyCreated) {
                $failed = $s->status === 'failed';
                self::record('subscription.changed', $failed ? PlatformEvent::WARNING : PlatformEvent::INFO, 'اشتراک: '.$s->statusLabel(), null, $s->complex_id ? '/system/complexes/'.$s->complex_id : '/system/subscriptions', 'subscription', $s->id, 'subscription.changed:'.$s->id.':'.$s->status);
            }
        });
        Backup::saved(function (Backup $b): void {
            if ($b->status === 'failed' && $b->wasChanged('status')) {
                self::record('backup.failed', PlatformEvent::CRITICAL, 'شکستِ بکاپ', null, '/system/backup', 'backup', $b->id, 'backup.failed:'.$b->id);
            }
        });
    }
}
