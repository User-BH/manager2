<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateSettlementAccountRequest;
use App\Models\SettlementAccount;
use App\Services\Auth\PasswordConfirmation;
use App\Services\Payment\GatewayManager;
use App\Services\Payment\SettlementAccounts;
use App\Support\Jalali;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/**
 * حسابِ تسویه‌ی تسهیم از دیدِ مدیرِ مجتمع (۲۰۲۶-۱۰-۳۱): شبا و صاحبِ حساب، وضعیتِ بررسی، و اینکه درگاهِ قبض باز است
 * یا چرا بسته است.
 */
class SettlementAccountController extends Controller
{
    public function __construct(private readonly GatewayManager $gateways) {}

    public function show(): JsonResponse
    {
        $complex = $this->requireComplex();

        return response()->json([
            'account' => $complex->settlementAccount ? $this->present($complex->settlementAccount) : null,
            'onlineBills' => $this->gateways->onlineBillsState($complex),
        ]);
    }

    /**
     * 🔴 مقصدِ پولِ همه‌ی ساکنان: تأییدِ دوباره (همان قاعده‌ی شماره‌کارت در تنظیمات). کسی که نشستِ مدیر را دزدیده
     * با یک ذخیره شبای خودش را می‌گذاشت — که البته تا بررسیِ دوباره درگاه را می‌بندد، ولی همان بستن هم آسیب است.
     */
    public function update(UpdateSettlementAccountRequest $request, SettlementAccounts $accounts, PasswordConfirmation $confirmation): JsonResponse
    {
        $complex = $this->requireComplex();
        $confirmation->ensure($request);

        $account = $accounts->submit($complex, Auth::user(), $request->validated('iban'), $request->validated('holder_name'));

        return response()->json([
            'message' => $account->status === SettlementAccount::ACTIVE
                ? 'اطلاعات حساب تغییری نکرد.'
                : 'حساب بانکی برای بررسی ثبت شد. پرداخت اینترنتی قبض بعد از تأیید فعال می‌شود.',
            'account' => $this->present($account),
        ]);
    }

    /** @return array<string, mixed> */
    private function present(SettlementAccount $account): array
    {
        return [
            // مدیرِ خودِ مجتمع شبای کامل را می‌بیند تا بتواند درستی‌اش را بسنجد
            'iban' => $account->iban,
            'holderName' => $account->holder_name,
            'status' => $account->status,
            'statusLabel' => $account->statusLabel(),
            'submittedAt' => $account->submitted_at ? Jalali::dateTime($account->submitted_at) : null,
            'reviewedAt' => $account->reviewed_at ? Jalali::dateTime($account->reviewed_at) : null,
            'reviewNote' => $account->review_note,
        ];
    }
}
