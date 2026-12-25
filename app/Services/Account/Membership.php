<?php

namespace App\Services\Account;

use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\Complex;
use App\Models\ComplexInvitation;
use App\Models\ComplexMembership;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\CapacityFullNotification;
use App\Notifications\InvitationReceivedNotification;
use App\Services\Dashboard\CapacityCheck;
use App\Services\Subscription\PlanGate;
use App\Services\Units\TenureService;
use App\Services\Units\UnitDeclarations;
use App\Support\Phone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * مسیرِ عضویت در مجتمعِ موجود — مرحلهٔ ۹ · فاز ۶.
 *
 * تنها جایی که حساب به مجتمع وصل یا از آن جدا می‌شود (جز `ComplexPurchase` که
 * مدیرِ مجتمعِ تازه را می‌سازد). از ۱۰/۲ نوشتنِ خودِ عضویت با `MembershipLedger` است.
 *
 * ─── سه قاعده ──────────────────────────────────────────────────────────────
 * • **حساب ساخته نمی‌شود (F5).** مدیر به شماره دعوت می‌فرستد؛ صاحبِ شماره
 *   خودش با OTP ثبت‌نام می‌کند و نام و رمزش مالِ خودش است.
 * • **ساکن بی‌واحد نیست (F6).** مالک و مستأجر فقط با واحدی از همان مجتمع
 *   می‌پیوندند؛ دوره از `TenureService` باز می‌شود، نه بازنویسیِ جدولِ واسط.
 * • **پایانِ عضویت حساب را پاک نمی‌کند (F4).** دوره‌ها بسته می‌شوند و حساب به
 *   حالتِ اولیه برمی‌گردد؛ پرداخت، قبض، پیام و سابقه‌ی واحد همه می‌مانند.
 */
class Membership
{
    /** نقش‌هایی که فقط با واحد معنا دارند */
    private const UNIT_ROLES = [UserRole::Owner, UserRole::Tenant];

    public function __construct(
        private readonly TenureService $tenures,
        private readonly UnitDeclarations $declarations,
        private readonly MembershipLedger $ledger,
        private readonly CapacityCheck $capacity,
        private readonly PublicJoinLink $links,
    ) {}

    /**
     * دعوتِ امن به یک شماره. توکنِ خام فقط در خروجیِ همین متد است.
     *
     * دعوتِ زنده‌ی قبلیِ همان (مجتمع، شماره) باطل می‌شود: «دوباره بفرست»
     * یعنی توکنِ تازه، و توکنِ قبلی دیگر کار نمی‌کند.
     *
     * @return array{0: ComplexInvitation, 1: string}
     */
    public function invite(Complex $complex, string $phone, UserRole $role, ?Unit $unit, ?User $inviter): array
    {
        $phone = Phone::normalize($phone);

        $this->guardPlacement($complex, $role, $unit);

        $account = User::withoutGlobalScopes()->where('phone', $phone)->first();

        if ($account?->role === UserRole::SuperAdmin) {
            throw $this->phoneError('این شماره متعلق به ادمین سامانه است.', 'invitation.platform_account');
        }

        if ($account && ComplexMembers::has($account, $complex->id, ComplexMembership::ROLES, withSuspended: true)) {
            throw $this->phoneError('این شماره از قبل عضو همین مجتمع است.', 'invitation.already_member');
        }

        $this->guardInvitationSeat($complex, $role, $phone);

        if ($unit && $role === UserRole::Owner) {
            // زودتر از پذیرش هم گفته می‌شود؛ قاعده‌ی قطعی همان `open` در پذیرش است
            $this->tenures->ensureOwnerShare($unit, 100);
        }

        try {
            $issued = DB::transaction(function () use ($complex, $phone, $role, $unit, $inviter): array {
                // `live_key` یکتاست: حداکثر یک دعوتِ زنده، که زیرِ قفل باطل می‌شود
                $old = ComplexInvitation::where('live_key', ComplexInvitation::liveKey($complex->id, $phone))->lockForUpdate()->first();
                $old?->close(ComplexInvitation::REVOKED);

                return ComplexInvitation::issue([
                    'complex_id' => $complex->id,
                    'phone' => $phone,
                    'unit_id' => $unit?->id,
                    'role' => $role,
                    'invited_by' => $inviter?->id,
                ]);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            /*
             * دو درخواستِ هم‌زمان برای همان شماره (دوبار-کلیک): هر دو «دعوتی نیست»
             * دیدند و دومی به یکتاییِ `live_key` خورد. نتیجه همان یک دعوت است.
             */
            throw DomainException::conflict('برای این شماره همین حالا دعوتی ساخته شد.', 'invitation.concurrent');
        }

        /*
         * اعلانِ حسابی برای گیرنده‌ای که حساب دارد (مرحلهٔ ۱۳ · فاز ۵؛ ایرادات ۱۱، بندِ ۳.۳) — پس از ثبتِ دعوت، به همان
         * حسابِ صاحبِ شماره و نه کسِ دیگر. شماره‌ی بی‌حساب اعلانی نمی‌گیرد: دعوتش با پیوند و پس از ثبت‌نام در
         * داشبوردِ اولیه دیده می‌شود. اعلان فقط خبر است؛ پذیرش همچنان کد و دعوتِ زنده می‌خواهد.
         */
        $account?->notify(new InvitationReceivedNotification($issued[0]));

        return $issued;
    }

    /** ابطال؛ فقط دعوتِ زنده. */
    public function revoke(ComplexInvitation $invitation): void
    {
        DB::transaction(function () use ($invitation): void {
            $fresh = ComplexInvitation::lockForUpdate()->find($invitation->id);

            if (! $fresh || $fresh->direction !== ComplexInvitation::INVITE || ! $fresh->isLive()) {
                throw DomainException::invalid('این دعوت دیگر در انتظار نیست.', 'invitation.not_pending');
            }

            $fresh->close(ComplexInvitation::REVOKED);
        }, attempts: 3);
    }

    /**
     * پذیرشِ دعوت. کدِ OTP پیش از این در کنترلر سنجیده شده است.
     *
     * همه‌ی شرط‌ها **زیرِ قفل** دوباره خوانده می‌شوند: دو پذیرشِ هم‌زمان، یا
     * پذیرش هم‌زمان با ابطال، فقط یک نتیجه دارند.
     */
    public function accept(ComplexInvitation $invitation, User $user): void
    {
        DB::transaction(function () use ($invitation, $user): void {
            $fresh = ComplexInvitation::lockForUpdate()->find($invitation->id);

            if (! $fresh || $fresh->direction !== ComplexInvitation::INVITE || ! $fresh->isLive()) {
                throw DomainException::invalid('این دعوت دیگر معتبر نیست.', 'invitation.not_pending');
            }

            $account = User::withoutGlobalScopes()->lockForUpdate()->find($user->id);

            // دعوت به شماره بسته است؛ کنترلر هم فقط دعوتِ همین شماره را نشان می‌دهد
            if (! $account || $fresh->phone === null || $account->phone !== $fresh->phone) {
                throw DomainException::invalid('این دعوت برای شماره‌ی شما نیست.', 'invitation.wrong_phone');
            }

            // از ۱۰/۴ عضوِ مجتمعِ دیگر هم می‌پذیرد؛ فقط عضویتِ دوم در **همین** مجتمع رد می‌شود
            if (ComplexMembers::has($account, $fresh->complex_id, ComplexMembership::ROLES, withSuspended: true)) {
                throw DomainException::invalid('شما از قبل عضو همین مجتمع هستید.', 'account.already_member');
            }

            $unit = $fresh->unit_id ? Unit::withoutGlobalScopes()->find($fresh->unit_id) : null;
            $complex = Complex::findOrFail($fresh->complex_id);

            $this->join($account, $complex, $fresh->role, $unit, ComplexMembership::SOURCE_INVITATION, $fresh);

            $fresh->close(ComplexInvitation::ACCEPTED, $account->id);
            $this->closeOthers($account, $fresh->id, $fresh->complex_id);
        }, attempts: 3);
    }

    /**
     * عضویتِ مستقیم با «لینک دعوت» (۱۶/۶) — بی تأییدِ مدیر، بی کدِ دوباره: حساب همین حالا با OTP یا رمز وارد شده است.
     *
     * ⚠️ کد **زیرِ قفلِ ردیفِ مجتمع** دوباره خوانده می‌شود: «لینکِ تازه» که هم‌زمان ثبت شود، لینکِ قبلی را همان لحظه می‌بندد.
     */
    public function joinByLink(User $user, string $code): Complex
    {
        return DB::transaction(function () use ($user, $code): Complex {
            $complex = $this->links->resolve($code, PublicJoinLink::DIRECT);
            $locked = $complex !== null ? Complex::lockForUpdate()->find($complex->id) : null;

            if ($locked === null || ! hash_equals((string) $locked->invite_code, $code) || ! $locked->is_active) {
                throw DomainException::invalid('این لینک دعوت معتبر نیست؛ شاید مدیر آن را عوض کرده است.', 'join_link.invalid');
            }
            if (ComplexMembers::has($user, $locked->id, ComplexMembership::ROLES, withSuspended: true)) {
                throw DomainException::invalid('شما از قبل عضو همین مجتمع هستید.', 'account.already_member');
            }

            $this->join($user, $locked, UserRole::Owner, null, ComplexMembership::SOURCE_INVITE_LINK);
            // خودش آمد: دعوت و درخواستِ بازش در همین مجتمع دیگر معنا ندارد
            $this->closeOthers($user, 0, $locked->id);

            return $locked;
        }, attempts: 3);
    }

    public function decline(ComplexInvitation $invitation, User $user): void
    {
        DB::transaction(function () use ($invitation, $user): void {
            $fresh = ComplexInvitation::lockForUpdate()->find($invitation->id);

            if (! $fresh || ! $fresh->isLive()) {
                throw DomainException::invalid('این دعوت دیگر معتبر نیست.', 'invitation.not_pending');
            }

            $fresh->close(ComplexInvitation::DECLINED, $user->id);
        }, attempts: 3);
    }

    /**
     * تأییدِ درخواستِ پیوستن. از ۱۶/۶ بی واحد هم: عضو شماره‌ی واحد و نسبتش را خودش در «اطلاعات واحد» می‌نویسد
     * (`UnitDeclarations`) و تا آن وقت داشبوردش قفل است. مدیر اگر واحد را بدهد، همان می‌ماند.
     */
    public function approveRequest(ComplexInvitation $request, UserRole $role, ?Unit $unit, ?Complex $destination = null): void
    {
        DB::transaction(function () use ($request, $role, $unit, $destination): void {
            $fresh = ComplexInvitation::lockForUpdate()->find($request->id);

            if (! $fresh || $fresh->direction !== ComplexInvitation::REQUEST || $fresh->status !== ComplexInvitation::PENDING) {
                throw DomainException::invalid('این درخواست دیگر معتبر نیست.', 'invitation.not_pending');
            }

            // درخواست با شماره‌ی مدیر: مجتمع را خودِ مدیر هنگامِ تأیید انتخاب می‌کند
            if ($destination !== null) {
                $fresh->complex_id = $destination->id;
            }
            $applicant = User::withoutGlobalScopes()->lockForUpdate()->find($fresh->user_id);

            /*
             * ممکن است بینِ ارسال و تایید، خودش از راهِ دیگری عضوِ **همین** مجتمع شده باشد.
             * عضویت در مجتمعِ دیگر مانع نیست (۱۰/۴): عضویتِ تازه کنارِ آن ساخته می‌شود و
             * عضویتِ قبلی دست نمی‌خورد.
             */
            if (! $applicant || ComplexMembers::has($applicant, $fresh->complex_id, ComplexMembership::ROLES, withSuspended: true)) {
                throw DomainException::invalid('این کاربر دیگر در انتظار پیوستن نیست.', 'join_request.user_unavailable');
            }

            $complex = Complex::findOrFail($fresh->complex_id);
            // تصمیمِ مدیر است، نه کارِ متقاضی: اگر در مجتمعِ دیگری کار می‌کند همان‌جا می‌ماند (۱۰/۵)
            $this->join($applicant, $complex, $role, $unit, ComplexMembership::SOURCE_JOIN_REQUEST, $fresh, activate: false);

            $fresh->forceFill(['role' => $role, 'unit_id' => $unit?->id])->save();
            $fresh->close(ComplexInvitation::ACCEPTED);
            $this->closeOthers($applicant, $fresh->id, $fresh->complex_id);
        }, attempts: 3);
    }

    /**
     * ردِ درخواستِ پیوستن — زیرِ قفل و فقط وقتی هنوز در انتظار است.
     *
     * 🔴 ۱۲/۳: کنترلر پیش از این بی قفل و بی سنجش `close` می‌زد؛ ردِ درخواستِ پذیرفته‌شده سابقه‌اش را «ردشده»
     * می‌کرد در حالی که عضویت فعال بود، و رد هم‌زمان با تأیید نتیجه‌ی تأیید را می‌پوشاند.
     */
    public function rejectRequest(ComplexInvitation $request): void
    {
        DB::transaction(function () use ($request): void {
            $fresh = ComplexInvitation::lockForUpdate()->find($request->id);

            if (! $fresh || $fresh->direction !== ComplexInvitation::REQUEST || $fresh->status !== ComplexInvitation::PENDING) {
                throw DomainException::invalid('این درخواست دیگر معتبر نیست.', 'invitation.not_pending');
            }

            $fresh->close(ComplexInvitation::DECLINED);
        }, attempts: 3);
    }

    /**
     * پایانِ عضویت (F4) — به‌جای حذفِ حساب.
     *
     * دوره‌های جاری بسته می‌شوند (`end_date` امروز)، حساب به حالتِ اولیه
     * برمی‌گردد و چیزی حذف نمی‌شود. ساکنِ رفته دیگر داده‌ی مجتمع را نمی‌بیند
     * (دامنه‌ی مستأجر از `complex_id` است) و ساکنِ بعدی دوره‌ی خودش را دارد.
     *
     * از ۱۰/۳: پایان در **یک** مجتمع — همان که مدیرش عضو را برمی‌دارد. عضویت و دوره‌های
     * واحدِ همان حساب در مجتمع‌های دیگر دست نمی‌خورند.
     */
    public function end(User $member, ?User $by = null, ?int $complexId = null): void
    {
        DB::transaction(function () use ($member, $by, $complexId): void {
            $account = User::withoutGlobalScopes()->lockForUpdate()->find($member->id);
            $target = $complexId ?? $account?->complex_id;

            // عضوِ معلق هم پایان‌پذیر است (۱۰/۶)
            if (! $account || $target === null || ! ComplexMembers::has($account, $target, ComplexMembership::ROLES, withSuspended: true)) {
                throw DomainException::invalid('این کاربر عضو این مجتمع نیست.', 'membership.not_member');
            }

            // آخرین مدیرِ اصلی عضویتش را نمی‌بندد؛ مجتمع بی صاحبِ تنظیمات می‌ماند (۱۶/۷). بی `$by` کارِ خودِ سامانه است
            if ($by !== null && ComplexMembers::has($account, $target, [UserRole::ComplexAdmin])) {
                Complex::withoutGlobalScopes()->whereKey($target)->lockForUpdate()->first();
                app(ManagerAuthority::class)->assertNotLast($account, $target);
            }

            $number = $this->declarations->numberOf($account, $target);

            // پیش از بستنِ دوره: داده‌ی شخصیِ او (کسب‌وکار، تعدادِ ساکنان، …) از ردیفِ واحد پاک شود، مشخصاتِ واحد بماند (۱۶/۵)
            $this->declarations->forget($account, $target);
            $this->tenures->endAllFor($account, null, $target);

            // عضویت با زمانِ پایان، پایان‌دهنده و دلیل بسته می‌شود؛ زمینه‌ی حساب جابه‌جا یا اولیه
            $this->ledger->end($account, ComplexMembership::END_REMOVED, $by, $target, $number);

            // جایش باز شد: کسی که همین شماره را نوشته بود و جا نداشت، حالا وصل می‌شود
            $this->declarations->reconcile(Complex::findOrFail($target));
        }, attempts: 3);
    }

    /** نقش و واحد با هم جور باشند و واحد مالِ همین مجتمع (F6). */
    private function guardPlacement(Complex $complex, UserRole $role, ?Unit $unit): void
    {
        if (! in_array($role, [...self::UNIT_ROLES, UserRole::ComplexAdmin], true)) {
            throw DomainException::invalid('این نقش با دعوت داده نمی‌شود.', 'invitation.invalid_role');
        }

        if ($role === UserRole::ComplexAdmin && $unit !== null) {
            throw DomainException::invalid('مدیر به واحد بسته نمی‌شود.', 'membership.unit_not_allowed');
        }

        if ($unit && ($unit->complex_id !== $complex->id || $unit->trashed())) {
            throw DomainException::invalid('این واحد در این مجتمع نیست.', 'membership.unit_mismatch');
        }
    }

    /** آخرین جای خالی را دو نفرِ هم‌زمان نمی‌گیرند: شمارش زیرِ قفلِ ردیفِ مجتمع */
    private function guardSeat(Complex $complex, UserRole $role): void
    {
        if (! in_array($role, self::UNIT_ROLES, true)) {
            return;
        }

        Complex::withoutGlobalScopes()->lockForUpdate()->findOrFail($complex->id);
        $left = $this->capacity->seatsLeft($complex);
        if ($left !== null && $left <= 0) {
            throw DomainException::conflict('ظرفیت اعضای این مجتمع تکمیل است (دو نفر برای هر واحد)؛ تا آزاد شدن جا عضو جدیدی اضافه نمی‌شود.', 'membership.capacity_full');
        }
    }

    /** آخرین جا همین حالا گرفته شد: مدیرانِ اصلی یک بار خبر می‌شوند — پس از ثبتِ عضویت، نه پیش از آن */
    private function announceFull(Complex $complex, UserRole $role): void
    {
        if (! in_array($role, self::UNIT_ROLES, true) || $this->capacity->seatsLeft($complex) !== 0) {
            return;
        }

        $units = (int) app(PlanGate::class)->purchasedUnits($complex);
        DB::afterCommit(fn () => rescue(fn () => Notification::send(
            ComplexMembers::query($complex->id, [UserRole::ComplexAdmin])->get(),
            new CapacityFullNotification($complex->id, $complex->name, $units),
        )));
    }

    /** دعوت‌های زنده هم جا می‌گیرند؛ دعوتِ دوباره‌ی همان شماره یکی شمرده می‌شود چون قبلی باطل می‌شود */
    private function guardInvitationSeat(Complex $complex, UserRole $role, string $phone): void
    {
        $left = in_array($role, self::UNIT_ROLES, true) ? $this->capacity->seatsLeft($complex) : null;
        if ($left === null) {
            return;
        }

        $waiting = ComplexInvitation::query()->where('complex_id', $complex->id)->invites()->live()
            ->whereIn('role', self::UNIT_ROLES)->where('phone', '!=', $phone)->count();
        if ($left - $waiting <= 0) {
            throw DomainException::conflict('ظرفیت اعضا و دعوت‌های در انتظار تکمیل است (دو نفر برای هر واحد). کسی را حذف یا دعوتی را لغو کنید.', 'invitation.capacity_full');
        }
    }

    private function phoneError(string $message, string $code): DomainException
    {
        return DomainException::invalid($message, $code, ['phone' => [$message]]);
    }

    private function join(User $user, Complex $complex, UserRole $role, ?Unit $unit, string $source, ?ComplexInvitation $via = null, bool $activate = true): void
    {
        $this->guardPlacement($complex, $role, $unit);
        $this->guardSeat($complex, $role);

        // عضویت و زمینه‌ی فعالِ حساب با هم، از دفترِ عضویت (مرحلهٔ ۱۰ · فاز ۲)
        $this->ledger->start($user, $complex, $role, $source, $via, $activate);
        $this->announceFull($complex, $role);

        if ($unit !== null) {
            $this->tenures->open(
                $unit,
                $user,
                $role === UserRole::Owner ? ResidentRelation::Owner : ResidentRelation::Tenant,
            );
        }
    }

    /**
     * کاربر حالا عضو است: دعوت‌های زنده‌ی دیگرِ همین شماره و درخواست‌هایش
     * باطل می‌شوند، وگرنه پذیرفتنِ دومی یعنی جابه‌جا شدنِ بی‌سروصدا.
     */
    private function closeOthers(User $user, int $except, int $complexId): void
    {
        ComplexInvitation::query()
            ->whereKeyNot($except)
            // فقط همین مجتمع (۱۰/۴): دعوتِ مجتمعِ دیگر زنده می‌ماند و پذیرفتنش عضویتِ دوم است
            ->where('complex_id', $complexId)
            ->where('status', ComplexInvitation::PENDING)
            ->where(fn ($q) => $q->where('phone', $user->phone)->orWhere('user_id', $user->id))
            ->lockForUpdate()
            ->get()
            ->each(fn (ComplexInvitation $other) => $other->close(ComplexInvitation::DECLINED));
    }
}
