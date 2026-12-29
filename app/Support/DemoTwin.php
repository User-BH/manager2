<?php

namespace App\Support;

use App\Models\ComplexMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * جفتِ آزمایشیِ `demo.multi` («جزئیات ۵»، بندِ ۱۳): داشبوردِ مستأجر در همان مجتمعی که `demo.multi` مدیرش است.
 *
 * یک حساب در یک مجتمع فقط یک عضویتِ زنده دارد (`active_key`)، پس مدیر و مستأجرِ یک مجتمع دو حساب‌اند. در Preview این دو در **یک**
 * فهرستِ مجتمع‌ها دیده می‌شوند و انتخابِ کارتِ دیگری همان مرورگر را به آن حساب می‌برد، بی خروج و رمز.
 *
 * 🔴 فقط برای همین دو حسابِ `is_demo` و هرگز روی Production: `is_demo` را فقط seeder ِ Preview می‌نویسد، و هیچ حسابِ دیگری از این
 * راه جابه‌جا نمی‌شود.
 */
final class DemoTwin
{
    public const PRINCIPAL = 'demo.multi';

    /** نشانِ حسابِ دوم؛ دامنه‌ی `.invalid` هرگز نامه نمی‌گیرد، پس راهِ ورودِ جدایی ندارد */
    public const EMAIL = 'tenant@demo-multi.invalid';

    /** @return list<int> حساب‌هایی که عضویت‌هایشان در یک فهرست می‌آید — برای هر حسابِ واقعی فقط خودش */
    public static function ids(User $user): array
    {
        if (! $user->is_demo || ! DemoData::allowedHere() || ($user->username !== self::PRINCIPAL && $user->email !== self::EMAIL)) {
            return [$user->id];
        }

        return array_map('intval', self::pair()->pluck('id')->all());
    }

    /** حسابِ دیگرِ جفت، اگر این عضویتِ فعال مالِ اوست؛ وگرنه null و تعویض همان راهِ همیشگی است */
    public static function owner(User $user, ?int $membershipId): ?User
    {
        $others = array_diff(self::ids($user), [$user->id]);
        if ($membershipId === null || $others === []) {
            return null;
        }
        $id = ComplexMembership::withoutGlobalScopes()->active()->whereIn('user_id', $others)->whereKey($membershipId)->value('user_id');

        return $id === null ? null : self::pair()->whereKey($id)->first();
    }

    /** @return Builder<User> */
    private static function pair(): Builder
    {
        return User::withoutGlobalScopes()->where('is_demo', true)->where('is_active', true)
            ->where(fn ($q) => $q->where('username', self::PRINCIPAL)->orWhere('email', self::EMAIL));
    }
}
