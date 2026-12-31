<?php

namespace App\Services\Blog;

use App\Models\BlogPost;
use App\Models\BlogPostView;
use App\Support\Jalali;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * بازدیدِ مقاله (۱۴/۹؛ سند ۴۶). تعریف: بازشدنِ صفحه‌ی مقاله با مرورگر؛ ربات‌ها، پیش‌نمایش و تکرارِ همان IP و مرورگر تا ۳۰ دقیقه شمرده نمی‌شوند. IP ذخیره نمی‌شود و فقط هشِ
 * کوتاه‌عمرش در کش است. این بازدیدکننده‌ی یکتا نیست و شکستش صفحه را نمی‌شکند.
 */
final class BlogViews
{
    private const BOTS = '/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|telegram|headless|curl|wget|python|httpclient/i';

    public static function isBot(string $agent): bool
    {
        return preg_match(self::BOTS, $agent) === 1;
    }

    public function record(Request $request, string $slug): void
    {
        try {
            $agent = (string) $request->userAgent();
            if ($agent === '' || self::isBot($agent)) {
                return;
            }

            $id = BlogPost::query()->where('slug', $slug)->value('id');
            if ($id === null || ! Cache::add('blog-view:'.$id.':'.sha1($request->ip().'|'.$agent), 1, now()->addMinutes(30))) {
                return;
            }

            $day = now(Jalali::zone())->toDateString();
            BlogPostView::query()->insertOrIgnore(['blog_post_id' => $id, 'day' => $day, 'views' => 0]);
            BlogPostView::query()->where('blog_post_id', $id)->where('day', $day)->increment('views');
        } catch (Throwable $e) {
            report($e);
        }
    }
}
