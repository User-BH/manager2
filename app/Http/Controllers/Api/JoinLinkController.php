<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Complex;
use App\Services\Account\Membership;
use App\Services\Account\PublicJoinLink;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * QR ِ ورودِ عمومیِ مجتمع (مرحلهٔ ۱۰ · فاز ۵؛ بندهای ۲۲ و ۲۵ ِ فایلِ معماری).
 *
 * سمتِ مدیر: دیدن، ساختن، عوض‌کردن و خاموش‌کردنِ کد. سمتِ دارنده‌ی QR (مهمان هم): فقط نامِ مجتمع.
 * درخواستِ عضویت از همان `POST join-requests` می‌رود و تا تأییدِ مدیر عضویتی نمی‌سازد.
 *
 * از ۱۶/۶ همین چهار کار برای «لینک دعوت» هم هست (`invite-link`؛ `$channel = 'direct'`): کدی جدا که دارنده‌اش پس از ثبت‌نام
 * یا ورود با `enter` همان لحظه عضو می‌شود.
 */
class JoinLinkController extends Controller
{
    public function __construct(
        private readonly PublicJoinLink $links,
        private readonly Membership $membership,
    ) {}

    public function show(string $channel = 'qr'): JsonResponse
    {
        return response()->json($this->payload($this->complex(), $channel));
    }

    /** نمایش: کدِ موجود می‌ماند (QR ِ چاپ‌شده باطل نمی‌شود)؛ فقط اگر نیست ساخته می‌شود. */
    public function store(string $channel = 'qr'): JsonResponse
    {
        $complex = $this->complex();
        $kind = self::kind($channel);
        $created = $complex->getAttribute($kind) === null;

        $this->links->ensure($complex, $kind);

        if ($created) {
            Audit::log(self::event($channel, 'created'), 'ساختِ '.self::label($channel), $complex);
        }

        return response()->json($this->payload($complex, $channel), $created ? 201 : 200);
    }

    /** کدِ تازه؛ کدِ قبلی از همین لحظه «نامعتبر» است. */
    public function rotate(string $channel = 'qr'): JsonResponse
    {
        $complex = $this->complex();
        $this->links->rotate($complex, self::kind($channel));

        Audit::log(self::event($channel, 'rotated'), 'تعویضِ '.self::label($channel), $complex);

        return response()->json($this->payload($complex, $channel));
    }

    public function destroy(string $channel = 'qr'): JsonResponse
    {
        $complex = $this->complex();
        $this->links->disable($complex, self::kind($channel));

        Audit::log(self::event($channel, 'disabled'), 'خاموش‌کردنِ '.self::label($channel), $complex);

        return response()->json($this->payload($complex, $channel));
    }

    /**
     * ورودِ مستقیم با «لینک دعوت» — پس از ثبت‌نام یا ورود. مجتمع به مجتمع‌های دیگرِ حساب اضافه و زمینه‌ی فعالش می‌شود؛ واحد
     * و نسبتش را خودش در «اطلاعات واحد» می‌نویسد. کدِ QR این‌جا پذیرفته نیست: آن فقط درخواست می‌سازد.
     */
    public function enter(Request $request): JsonResponse
    {
        $code = $request->input('code');
        $complex = $this->membership->joinByLink($request->user(), is_string($code) ? $code : '');

        Audit::log('membership.joined_by_link', 'عضویت با لینکِ دعوت', $complex, ['complex_id' => $complex->id]);

        return response()->json(['message' => 'به مجتمع «'.$complex->name.'» خوش آمدید.', 'complexName' => $complex->name], 201);
    }

    /**
     * پیش‌نمایش برای دارنده‌ی QR — مهمان هم، چون اسکن‌کننده شاید هنوز حساب ندارد.
     *
     * فقط نامِ مجتمع؛ ۴۰۴ ِ یکسان برای کدِ بدشکل، باطل‌شده و مجتمعِ تعلیق‌شده.
     */
    public function preview(Request $request): JsonResponse
    {
        $code = $request->input('code');
        $byQr = is_string($code) ? $this->links->resolve($code) : null;
        $complex = $byQr ?? (is_string($code) ? $this->links->resolve($code, PublicJoinLink::DIRECT) : null);

        abort_if($complex === null, 404);

        // `direct`: با ورود همان لحظه عضو می‌شود؛ `request`: درخواست به مدیر می‌رود
        return response()->json(['complexName' => $complex->name, 'mode' => $byQr !== null ? 'request' : 'direct']);
    }

    /**
     * ردیفِ **تازه‌ی** مجتمعِ فعال.
     *
     * ⚠️ `requireComplex` نمونه را روی کنترلر نگه می‌دارد و لاراول کنترلر را روی خودِ Route؛ در فرایندِ
     * ماندگار (آزمون، Octane) `GET` همان مجتمعی را می‌دید که پیش از ساختِ کد خوانده بود و `link: null`
     * می‌داد. کد بارها عوض می‌شود، پس هر بار از پایگاه‌داده.
     */
    private function complex(): Complex
    {
        return Complex::query()->findOrFail($this->requireComplex()->id);
    }

    /** @return array{link: string|null, createdAt: string|null, complexName: string} نام برای طرحِ چاپی (۱۴/۵؛ سندِ مدیر ۸.۵) */
    private function payload(Complex $complex, string $channel): array
    {
        $kind = self::kind($channel);
        $code = $complex->getAttribute($kind);

        return [
            'link' => $code !== null ? PublicJoinLink::url((string) $code) : null,
            'createdAt' => $complex->getAttribute($kind.'_created_at')?->toIso8601String(),
            'complexName' => $complex->name,
        ];
    }

    private static function kind(string $channel): string
    {
        return $channel === 'direct' ? PublicJoinLink::DIRECT : PublicJoinLink::REQUEST;
    }

    private static function event(string $channel, string $verb): string
    {
        return ($channel === 'direct' ? 'invite_link.' : 'join_link.').$verb;
    }

    private static function label(string $channel): string
    {
        return $channel === 'direct' ? 'لینکِ دعوت' : 'QR ِ ورودِ عمومی';
    }
}
