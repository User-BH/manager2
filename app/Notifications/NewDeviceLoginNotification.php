<?php

namespace App\Notifications;

use App\Support\Jalali;
use Illuminate\Notifications\Notification;

/**
 * «با حسابِ شما از دستگاهی تازه وارد شدند» (مرحلهٔ ۵ · فاز ۱۰).
 *
 * متن عمداً می‌گوید اگر خودتان نبودید چه کنید: هشداری که راهِ واکنش
 * نمی‌دهد فقط نگرانی می‌سازد.
 */
class NewDeviceLoginNotification extends Notification
{
    public function __construct(
        private readonly string $device,
        private readonly ?string $ip,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'security.new_device',
            'title' => 'ورود از دستگاهی تازه',
            'body' => sprintf(
                '%s، %s%s. اگر خودتان نبودید، همین اعلان را باز کنید و از همه‌ی دستگاه‌های دیگر خارج شوید؛ اگر «ورود با ایمیل» دارید رمزش را هم عوض کنید.',
                Jalali::dateTime(now()),
                $this->device,
                $this->ip ? ' · IP '.$this->ip : '',
            ),
            // صفحه‌ی نشست‌ها؛ «اطلاعات کاربری» طبقِ سند فقط سه بخش دارد (۱۶/۴)
            'url' => '/profile/security',
        ];
    }
}
