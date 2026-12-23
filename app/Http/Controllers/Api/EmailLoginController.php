<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmEmailLoginRequest;
use App\Http\Requests\StartEmailLoginRequest;
use App\Models\User;
use App\Services\Account\EmailLogin;
use App\Services\Auth\EmailCodes;
use App\Services\Auth\SessionRegistry;
use App\Services\Auth\TrustedDeviceService;
use Illuminate\Http\JsonResponse;

/**
 * فرمِ «ورود با ایمیل» در «اطلاعات کاربری» (مرحلهٔ ۱۶ · فاز ۴). صاحب همیشه کاربرِ واردشده است؛ خودِ ورود در
 * `AuthController::loginWithEmail`.
 */
class EmailLoginController extends Controller
{
    public function __construct(
        private readonly EmailLogin $emailLogin,
        private readonly SessionRegistry $sessions,
        private readonly TrustedDeviceService $devices,
    ) {}

    public function start(StartEmailLoginRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        $result = $this->emailLogin->start($user, $data['email'], $data['password']);

        return response()->json([
            // ⚠️ یکسان برای ایمیلِ آزاد و ایمیلِ حسابِ دیگر (شمارشِ حساب)
            'message' => 'اگر این ایمیل برای حسابِ شما قابلِ استفاده باشد، کدِ تأیید به آن فرستاده شد.',
            'expiresInSeconds' => EmailCodes::TTL_SECONDS,
            'resendInSeconds' => EmailCodes::RESEND_COOLDOWN,
            'devCode' => $result['devCode'],
        ]);
    }

    public function confirm(ConfirmEmailLoginRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $fresh = $this->emailLogin->confirm($user, $request->validated()['code']);

        // مثلِ تغییرِ شماره و رمز: نشست‌های دیگر بسته و شناسه‌ی همین نشست عوض می‌شود
        $this->devices->forget($request);
        $this->sessions->endOthers($fresh, $request->session()->getId());
        $request->session()->regenerate(true);

        return response()->json([
            'message' => 'ایمیل و رمزِ ورود ثبت شد. دستگاه‌های دیگر خارج شدند.',
            'email' => $fresh->email,
        ]);
    }
}
