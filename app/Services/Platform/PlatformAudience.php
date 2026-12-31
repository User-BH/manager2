<?php

namespace App\Services\Platform;

use App\Enums\NotificationChannelKey;
use App\Enums\UserRole;
use App\Models\ComplexMembership;
use App\Models\NotificationSetting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * مخاطبانِ پیام‌های پلتفرم (۱۴/۸؛ سندِ سوپر ادمین ۲۷ و ۳۴): همه‌ی حساب‌ها، مدیران، اعضای واحدها، اعضای یک مجتمع یا فقط مدیرِ یک مجتمع. پیش‌نمایش و ارسال از
 * همین یک تعریف می‌خوانند.
 */
final class PlatformAudience
{
    public const ALL = 'all';

    public const MANAGERS = 'managers';

    public const RESIDENTS = 'residents';

    public const COMPLEX = 'complex';

    /** مدیرِ یک مجتمع («جزئیات ۷»، بندِ ۵) */
    public const MANAGER = 'manager';

    public const VALUES = [self::ALL, self::MANAGERS, self::RESIDENTS, self::MANAGER, self::COMPLEX];

    /** مخاطب‌هایی که مجتمع می‌خواهند */
    public const ONE_COMPLEX = [self::MANAGER, self::COMPLEX];

    public static function label(string $audience, ?string $complexName = null): string
    {
        return match ($audience) {
            self::MANAGERS => 'همه‌ی مدیران مجتمع‌ها',
            self::RESIDENTS => 'همه‌ی اعضای واحدها',
            self::COMPLEX => 'اعضای '.($complexName ?? 'یک مجتمع'),
            self::MANAGER => 'مدیر '.($complexName ?? 'یک مجتمع'),
            default => 'همه‌ی کاربران',
        };
    }

    /** @return Builder<User> */
    public static function users(string $audience, ?int $complexId, bool $demo = false): Builder
    {
        $query = User::query()->where('is_active', true)->where('is_demo', $demo)->where('role', '!=', UserRole::SuperAdmin->value);

        if ($audience === self::ALL) {
            return $query;
        }

        return $query->whereExists(function ($sub) use ($audience, $complexId): void {
            $sub->selectRaw('1')->from('complex_memberships')->whereColumn('complex_memberships.user_id', 'users.id')
                ->where('complex_memberships.status', ComplexMembership::ACTIVE)
                ->when(in_array($audience, [self::MANAGERS, self::MANAGER], true), fn ($q) => $q->where('complex_memberships.role', UserRole::ComplexAdmin->value))
                ->when($audience === self::RESIDENTS, fn ($q) => $q->whereIn('complex_memberships.role', [UserRole::Owner->value, UserRole::Tenant->value]))
                ->when(in_array($audience, self::ONE_COMPLEX, true), fn ($q) => $q->where('complex_memberships.complex_id', $complexId));
        });
    }

    /**
     * گیرندگانِ پیامک: شماره‌دار و بی کسی که پیامکِ اطلاع‌رسانی را خودش خاموش کرده (سند ۳۷).
     *
     * @return Builder<User>
     */
    public static function smsRecipients(string $audience, ?int $complexId, bool $demo = false): Builder
    {
        return self::users($audience, $complexId, $demo)->whereNotNull('phone')
            ->whereNotIn('id', NotificationSetting::query()->where('channel_key', NotificationChannelKey::SmsReminder->value)->where('enabled', false)->select('user_id'));
    }
}
