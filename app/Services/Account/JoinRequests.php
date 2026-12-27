<?php

namespace App\Services\Account;

use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\Complex;
use App\Models\ComplexInvitation;
use App\Models\ComplexMembership;
use App\Models\User;
use App\Services\Completion\CompletionPolicy;
use App\Services\Dashboard\CapacityCheck;
use App\Support\Jalali;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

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

    public function __construct(
        private readonly Membership $membership,
        private readonly CompletionPolicy $completion,
        private readonly CapacityCheck $capacity,
    ) {}

    /**
     * مجتمع‌هایی که این مدیر همین حالا می‌تواند متقاضی را به آن‌ها ببرد، با دلیلِ بسته بودنِ بقیه.
     *
     * @return list<array{id: int, name: string, blocker: string|null}>
     */
    public function destinations(User $manager): array
    {
        return array_values($this->managedBy($manager)->map(fn (Complex $c): array => [
            'id' => $c->id, 'name' => $c->name, 'blocker' => $this->blocker($c),
        ])->all());
    }

    /** تأیید از داشبوردِ اولیه: مدیرِ یک مجتمع انتخابی ندارد؛ مدیرِ چند مجتمع باید یکی را بگوید */
    public function approveAsRecipient(User $manager, ComplexInvitation $request, ?int $complexId): Complex
    {
        $managed = $this->managedBy($manager);
        if ($complexId === null && $managed->count() > 1) {
            throw DomainException::invalid('مجتمعی را که این فرد به آن اضافه می‌شود انتخاب کنید.', 'join_request.choose_complex');
        }

        $complex = $complexId === null ? $managed->first() : $managed->firstWhere('id', $complexId);
        if ($complex === null) {
            throw DomainException::invalid('شما مدیر اصلی این مجتمع نیستید.', 'join_request.not_your_complex');
        }
        $blocker = $this->blocker($complex);
        if ($blocker !== null) {
            throw DomainException::conflict($blocker, 'join_request.complex_blocked');
        }

        $this->membership->approveRequest($request, UserRole::Owner, null, $complex);

        return $complex;
    }

    public function rejectAsRecipient(ComplexInvitation $request): void
    {
        $this->membership->rejectRequest($request);
    }

    /** @return Collection<int, Complex> */
    private function managedBy(User $manager): Collection
    {
        return Complex::withoutGlobalScopes()->where('is_active', true)
            ->whereIn('id', ComplexMembership::withoutGlobalScopes()->active()->where('user_id', $manager->id)
                ->where('role', UserRole::ComplexAdmin->value)->select('complex_id'))
            ->orderBy('id')->get();
    }

    /** همان شرط‌هایی که تأییدِ QR در داشبوردِ مجتمع دارد: اطلاعاتِ کاملِ مجتمع و جای خالی */
    private function blocker(Complex $complex): ?string
    {
        $seats = $this->capacity->seatsLeft($complex);

        return match (true) {
            $this->completion->complexMissing($complex) !== [] => 'اطلاعات «'.$complex->name.'» کامل نیست. ابتدا آن را کامل کنید.',
            $seats !== null && $seats <= 0 => 'ظرفیت «'.$complex->name.'» پر است.',
            default => null,
        };
    }

    /**
     * پاسخِ یکجا به چند درخواست («جزئیات ۳»، بندِ ۳). نتیجه‌ی هر کدام جداست؛ شکستِ یکی بقیه را برنمی‌گرداند. درخواستِ
     * دیگری همان «پیدا نشد» را دارد.
     *
     * @param  list<int>  $ids
     * @param  callable(ComplexInvitation): void  $act
     * @return array{results: list<array{id: int, name: string|null, ok: bool, message: string|null}>, succeeded: int, failed: int}
     */
    public function answerMany(User $manager, array $ids, callable $act): array
    {
        $rows = ComplexInvitation::query()->withoutGlobalScopes()->receivedBy($manager)->whereKey($ids)
            ->with(['user' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'name')])->get()->keyBy('id');

        $results = array_map(function (int $id) use ($rows, $act): array {
            $row = $rows->get($id);
            $result = ['id' => $id, 'name' => $row?->user?->name, 'ok' => false, 'message' => 'این درخواست پیدا نشد.'];
            if ($row === null) {
                return $result;
            }

            try {
                $act($row);

                return [...$result, 'ok' => true, 'message' => null];
            } catch (DomainException $e) {
                return [...$result, 'message' => $e->getMessage()];
            } catch (Throwable $e) {
                report($e);

                return [...$result, 'message' => 'انجام این مورد ممکن نشد.'];
            }
        }, $ids);
        $succeeded = count(array_filter($results, fn (array $r): bool => $r['ok']));

        return ['results' => $results, 'succeeded' => $succeeded, 'failed' => count($results) - $succeeded];
    }

    /**
     * 🔴 `$complex === null` یعنی این شماره مدیرِ هیچ مجتمعی نیست. درخواست به کسی نمی‌رسد، ولی ردیف، محدودیتِ ۷۲ ساعته و
     * پاسخ همان‌هاست: فرستنده از هیچ راهی نمی‌فهمد شماره‌ی چه کسی مدیر است («جزئیات ۳»، بندِ ۳).
     */
    public function sendByManagerPhone(User $user, ?Complex $complex, string $phone): ComplexInvitation
    {
        return DB::transaction(function () use ($user, $complex, $phone): ComplexInvitation {
            User::withoutGlobalScopes()->lockForUpdate()->find($user->id);

            $sent = fn () => ComplexInvitation::query()->withoutGlobalScopes()->where('user_id', $user->id)
                ->where('direction', ComplexInvitation::REQUEST)->where('requested_phone', $phone);
            $retryAt = $sent()->latest('created_at')->latest('id')->first()?->created_at?->copy()->addHours(self::COOLDOWN_HOURS);
            if ($retryAt !== null && $retryAt->isFuture()) {
                throw DomainException::conflict(
                    'برای این شماره قبلاً درخواست ارسال شده است. امکان ارسال دوباره از '.Jalali::dateTime($retryAt).' وجود دارد.',
                    'join_request.cooldown',
                );
            }

            // درخواستِ بازِ قبلی به همین شماره «جایگزین‌شده» بسته می‌شود؛ درخواستِ QR به همان مجتمع دست نمی‌خورد
            $recipient = $complex === null ? null : User::withoutGlobalScopes()->where('phone', $phone)->value('id');
            $key = $recipient === null ? 'request:phone:'.$phone.':'.$user->id : 'request:to:'.$recipient.':'.$user->id;
            ComplexInvitation::query()->withoutGlobalScopes()->where('live_key', $key)->lockForUpdate()->first()
                ?->close(ComplexInvitation::REVOKED);
            $sent()->whereIn('status', [ComplexInvitation::PENDING, ComplexInvitation::UNDELIVERED])->lockForUpdate()->get()
                ->each(fn (ComplexInvitation $old) => $old->close(ComplexInvitation::REVOKED));

            $row = new ComplexInvitation([
                'complex_id' => $complex?->id,
                'user_id' => $user->id,
                'phone' => $user->phone,
                'direction' => ComplexInvitation::REQUEST,
                'status' => $complex === null ? ComplexInvitation::UNDELIVERED : ComplexInvitation::PENDING,
                'role' => UserRole::Owner,
                'invited_by' => $user->id,
            ]);
            $row->forceFill(['live_key' => $key, 'requested_phone' => $phone, 'recipient_id' => $recipient])->save();

            return $row;
        }, attempts: 3);
    }
}
