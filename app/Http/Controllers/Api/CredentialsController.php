<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateCredentialsRequest;
use App\Models\User;
use App\Services\Account\PasswordLogin;
use App\Services\Auth\SessionRegistry;
use App\Services\Auth\TrustedDeviceService;
use Illuminate\Http\JsonResponse;

/** «نام کاربری و رمز عبور» در «اطلاعات کاربری» («جزئیات ۸»، بندِ ۶). خودِ ورود در `AuthController::login`. */
class CredentialsController extends Controller
{
    public function __construct(
        private readonly PasswordLogin $credentials,
        private readonly SessionRegistry $sessions,
        private readonly TrustedDeviceService $devices,
    ) {}

    public function update(UpdateCredentialsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();
        $fresh = $this->credentials->save($user, $data['username'], $data['password']);

        // مثلِ تغییرِ شماره: نشست‌های دیگر بسته و شناسه‌ی همین نشست عوض می‌شود
        $this->devices->forget($request);
        $this->sessions->endOthers($fresh, $request->session()->getId());
        $request->session()->regenerate(true);

        return response()->json([
            'message' => 'نام کاربری و رمز عبور ثبت شد. دستگاه‌های دیگر خارج شدند.',
            'username' => $fresh->username,
        ]);
    }
}
