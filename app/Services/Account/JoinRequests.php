<?php

namespace App\Services\Account;

use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\Complex;
use App\Models\ComplexInvitation;
use App\Models\User;
use App\Support\Jalali;
use Illuminate\Support\Facades\DB;

/**
 * ثبتِ درخواستِ عضویت با شماره‌ی مدیر (۱۵/۵؛ سندِ داشبوردِ اولیه ۱۰ و تصمیمِ ت-۳).
 *
 * 🔴 به ازای (حساب، شماره‌ی نرمال‌شده‌ی مقصد) فقط یک ارسالِ موفق در هر ۷۲ ساعت؛ شماره‌ی دیگر آزاد است. مبنا ردیفِ درخواستِ
 * قبلی با همان `requested_phone` است، پس درخواستی که پیش از این سرویس رد شده (اعتبارسنجی، مقصدِ نامعتبر، عضوِ فعلی)
 * محدودیتی نمی‌سازد. قفلِ ردیفِ حساب دو ارسالِ هم‌زمان را پشتِ سرِ هم می‌گذارد تا دومی ردیفِ اولی را ببیند
 * (`JoinRequestConcurrencyTest` با پردازه‌های هم‌زمان).
 *
 * یک درخواستِ باز برای هر (حساب، مجتمع) می‌ماند (`live_key`): درخواستِ بازِ قدیمی‌تر از محدودیت «جایگزین‌شده» بسته
 * می‌شود و درخواستِ تازه ردیفِ تازه‌ی تاریخچه است.
 */
class JoinRequests
{
    public const COOLDOWN_HOURS = 72;

    public function sendByManagerPhone(User $user, Complex $complex, string $phone): ComplexInvitation
    {
        return DB::transaction(function () use ($user, $complex, $phone): ComplexInvitation {
            User::withoutGlobalScopes()->lockForUpdate()->find($user->id);

            $last = ComplexInvitation::query()->withoutGlobalScopes()->where('user_id', $user->id)
                ->where('direction', ComplexInvitation::REQUEST)->where('requested_phone', $phone)
                ->latest('created_at')->latest('id')->first();
            $retryAt = $last?->created_at?->copy()->addHours(self::COOLDOWN_HOURS);
            if ($retryAt !== null && $retryAt->isFuture()) {
                throw DomainException::conflict(
                    'برای این شماره قبلاً درخواست ارسال شده است. امکانِ ارسالِ دوباره از '.Jalali::dateTime($retryAt).' وجود دارد.',
                    'join_request.cooldown',
                );
            }

            $key = 'request:'.$complex->id.':'.$user->id;
            ComplexInvitation::query()->withoutGlobalScopes()->where('live_key', $key)->lockForUpdate()->first()
                ?->close(ComplexInvitation::REVOKED);

            $row = new ComplexInvitation([
                'complex_id' => $complex->id,
                'user_id' => $user->id,
                'phone' => $user->phone,
                'direction' => ComplexInvitation::REQUEST,
                'status' => ComplexInvitation::PENDING,
                'role' => UserRole::Owner,
                'invited_by' => $user->id,
            ]);
            $row->forceFill(['live_key' => $key, 'requested_phone' => $phone])->save();

            return $row;
        }, attempts: 3);
    }
}
