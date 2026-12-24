<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** تغییرِ نقشِ مدیریتیِ یک عضو (۱۶/۷) — به خودِ او؛ مجتمعی: در زمینه‌ی همان مجتمع دیده می‌شود (`complexId`). */
class ManagerRoleNotification extends Notification
{
    public const PROMOTED = 'promoted';

    public const DEMOTED = 'demoted';

    public const PERMISSIONS = 'permissions';

    public const REVOKED = 'revoked';

    private const TEXTS = [
        self::PROMOTED => ['مدیر اصلی شدید', 'از این پس داشبورد مدیر و همه‌ی اختیارات مدیریت این مجتمع را دارید.'],
        self::DEMOTED => ['از مدیریت اصلی خارج شدید', 'داشبورد شما در این مجتمع دوباره داشبورد واحد است.'],
        self::PERMISSIONS => ['دسترسی‌های مدیریتی شما تغییر کرد', 'بخش‌هایی که مدیر به شما سپرده در منوی داشبوردتان باز است.'],
        self::REVOKED => ['دسترسی‌های مدیریتی شما برداشته شد', 'دیگر مدیر فرعی این مجتمع نیستید؛ داشبورد واحدتان همچنان در دسترس است.'],
    ];

    public function __construct(
        private readonly string $event,
        private readonly int $complexId,
        private readonly string $complexName,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        [$title, $body] = self::TEXTS[$this->event];

        return [
            'type' => 'manager.'.$this->event,
            'title' => $title.' · '.$this->complexName,
            'body' => $body,
            'complexId' => $this->complexId,
            'url' => $this->event === self::PROMOTED ? '/managers' : '/community-managers',
        ];
    }
}
