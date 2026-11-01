<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ManagerTransfer;
use App\Models\User;
use App\Services\Account\ManagerTransferService;
use App\Support\Jalali;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * دو طرفِ انتقالِ مدیریتِ اصلی (۱۴/۱، پ۵) — بیرون از گروهِ مدیر، چون گیرنده ممکن است هنوز ساکن باشد.
 *
 * فقط دو طرفِ همان درخواست به آن می‌رسند (دیگران ۴۰۴)؛ اتصالِ مدلِ مسیر درخواست را به مجتمعِ فعال محدود می‌کند.
 * کد همیشه به شماره‌ی **حسابِ خودِ** درخواست‌کننده می‌رود.
 */
class ManagerTransferController extends Controller
{
    public function __construct(private readonly ManagerTransferService $transfers) {}

    public function show(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $transfer = $this->transfers->openFor($request->user(), $complex->id);

        return response()->json(['transfer' => $transfer ? self::present($transfer, $request->user()) : null]);
    }

    public function code(Request $request, ManagerTransfer $transfer): JsonResponse
    {
        $result = $this->transfers->requestCode($transfer, $request->user());

        if (! $result['ok']) {
            throw ValidationException::withMessages(['code' => $result['error'] ?? 'ارسالِ کد ناموفق بود.']);
        }

        return response()->json([
            'message' => 'کدِ تأیید به شماره‌ی '.$request->user()->phone.' فرستاده شد.',
            'devCode' => $result['dev_code'],
        ]);
    }

    public function confirm(Request $request, ManagerTransfer $transfer): JsonResponse
    {
        $code = $request->input('code');
        $role = $request->input('previous_role');

        $row = $this->transfers->confirm(
            $transfer,
            $request->user(),
            is_string($code) ? $code : '',
            is_string($role) ? $role : null,
        );

        return response()->json([
            'message' => $row->status === ManagerTransfer::COMPLETED
                ? 'هر دو طرف تأیید کردند؛ مدیریتِ اصلی جابه‌جا شد.'
                : 'تأییدِ شما ثبت شد؛ منتظرِ تأییدِ طرفِ دیگر.',
            'transfer' => self::present($row->load(['from:id,name', 'to:id,name']), $request->user()),
        ]);
    }

    public function cancel(Request $request, ManagerTransfer $transfer): JsonResponse
    {
        $this->transfers->cancel($transfer, $request->user());

        return response()->json(['message' => 'درخواستِ واگذاری لغو شد.']);
    }

    /** @return array<string, mixed> */
    public static function present(ManagerTransfer $t, User $viewer): array
    {
        return [
            'id' => $t->id,
            'status' => $t->status,
            'from' => $t->from?->name,
            'to' => $t->to?->name,
            'role' => $viewer->id === $t->to_user_id ? 'recipient' : 'sender',
            'fromConfirmed' => $t->from_confirmed_at !== null,
            'toConfirmed' => $t->to_confirmed_at !== null,
            'expiresAt' => Jalali::dateTime($t->expires_at),
        ];
    }
}
