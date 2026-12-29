<?php

namespace App\Services\Messenger;

use App\Models\Conversation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * خبرِ لحظه‌ایِ «در این گفت‌وگو چیزی عوض شد» («جزئیات ۵»، بندِ ۱۲).
 *
 * هر گفت‌وگو و هر مجتمع یک فایلِ کوچک در `storage/app/live` دارد که فقط شماره‌ی آخرین تغییر در آن است. کلاینتِ باز هر ثانیه همان
 * شماره را از `public/live.php` می‌پرسد — بی بالا آمدنِ لاراول، بی نشست و بی دیتابیس — و فقط وقتی عوض شد پیام‌ها را از API ِ
 * همیشگی می‌گیرد. پس نه سرویسِ تازه‌ای روی سرور لازم است و نه کانفیگِ nginx؛ و اگر در دسترس نبود، همان پرسشِ ۸ ثانیه‌ای می‌ماند.
 *
 * ⚠️ نامِ فایل HMAC ِ شناسه است: حدس‌زدنی نیست و فقط به کسی داده می‌شود که گفت‌وگو را می‌بیند. محتوا هم چیزی جز یک شماره نیست —
 * دسترسی به پیام‌ها همیشه با API ِ خودش سنجیده می‌شود.
 *
 * چند گره‌ی وب: `storage/app` باید مشترک باشد (همان شرطِ فایل‌های خصوصی). کلاینت فقط `{channel, version}` را می‌شناسد، پس رفتن به
 * وب‌سوکت هم فقط این کلاس و `liveSignal.ts` را عوض می‌کند.
 */
final class LiveSignal
{
    /** @return array{channel: string, version: string} نشانیِ خبرِ این گفت‌وگو و شماره‌ی فعلی‌اش */
    public static function conversation(Conversation $conversation): array
    {
        return self::state('conversation', $conversation->id);
    }

    /** @return array{channel: string, version: string} خبرِ کلِ مجتمع، برای فهرستِ گفت‌وگوها */
    public static function complex(int $complexId): array
    {
        return self::state('complex', $complexId);
    }

    /** پس از commit؛ وگرنه کلاینت پیش از دیده‌شدنِ پیام می‌پرسید و خبر می‌سوخت */
    public static function bump(?int $conversationId, ?int $complexId): void
    {
        DB::afterCommit(function () use ($conversationId, $complexId): void {
            foreach (array_filter(['conversation' => $conversationId, 'complex' => $complexId]) as $kind => $id) {
                self::write(self::path(self::channel($kind, $id)));
            }
        });
    }

    /** @return array{channel: string, version: string} */
    private static function state(string $kind, int $id): array
    {
        $channel = self::channel($kind, $id);
        $path = self::path($channel);
        // فایل باید باشد تا نبودش «هنوز تغییری نیست» معنا ندهد
        $version = is_file($path) ? (string) @file_get_contents($path) : self::write($path);

        return ['channel' => $channel, 'version' => $version];
    }

    private static function channel(string $kind, int $id): string
    {
        return substr(hash_hmac('sha256', 'live:'.$kind.':'.$id, (string) config('app.key')), 0, 40);
    }

    private static function path(string $channel): string
    {
        return storage_path('app/live/'.$channel);
    }

    /**
     * خطای دیسک نباید ارسالِ پیام را بشکند؛ پرسشِ دوره‌ای جایش را پر می‌کند.
     *
     * شماره همیشه از قبلی بزرگ‌تر است: ساعتِ سرور با هماهنگیِ خودکار گاهی عقب می‌رود و کلاینت شماره‌ی کوچک‌تر را خبرِ کهنه می‌داند.
     */
    private static function write(string $path): string
    {
        $version = (string) max((int) (microtime(true) * 1000), (int) (is_file($path) ? @file_get_contents($path) : 0) + 1);
        rescue(function () use ($path, $version): void {
            File::ensureDirectoryExists(dirname($path));
            File::replace($path, $version);
        });

        return $version;
    }
}
