<?php

namespace App\Services\Account;

use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\Bill;
use App\Models\Complex;
use App\Models\ComplexFile;
use App\Models\ComplexMembership;
use App\Models\User;
use App\Services\Assistant\AssistantCache;
use App\Services\Units\TenureService;
use App\Support\Audit;
use App\Support\Jalali;
use App\Support\PrivateFiles;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * حذفِ کاملِ یک کاربر از ساکنا به دستِ سوپر ادمین («جزئیات ۶»، بندِ ۴).
 *
 * خواستِ صریحِ کارفرما و تنها استثنای بندِ ۷۹ (`KeepsHistory`): حساب و هر چه مالِ خودِ اوست — عضویت، سکونت، پرداخت و رسید،
 * پیام، خسارت و شکایت، رأی، رزرو، تیکت — در همه‌ی مجتمع‌هایش **واقعاً** پاک می‌شود و برنمی‌گردد. برای بستنِ برگشت‌پذیر همان
 * «فعال» ِ فهرستِ کاربران است.
 *
 * آنچه مالِ مجتمع است می‌ماند و فقط نامِ او از آن می‌افتد (کلیدهای `nullOnDelete`): قبضِ واحد با وضعیتِ پرداختش، هزینه و
 * اطلاعیه‌ای که به‌عنوانِ مدیر ثبت کرده، و اشتراکی که برای مجتمع خریده — وگرنه داشبوردِ دیگران هم بسته می‌شد.
 *
 * ⚠️ `DB::table` عمدی است: سدِ Eloquent برای کارِ روزمره می‌ماند و این تنها راهِ دورزدنش است. جدولِ تازه‌ای که با
 * `restrictOnDelete` به کاربر وصل شود باید این‌جا هم بیاید؛ `AccountErasureTest` کلیدهای پایگاه‌داده را می‌شمارد.
 */
final class AccountErasure
{
    /** ردیف‌هایی که بی فرزندِ محدودکننده‌اند: جدول ← ستونِ صاحب */
    public const OWNED = [
        'amenity_bookings' => 'user_id', 'announcement_people' => 'user_id', 'contract_terms' => 'user_id', 'incident_assignees' => 'user_id',
        'incident_people' => 'user_id', 'poll_votes' => 'user_id', 'guard_ratings' => 'user_id', 'service_ratings' => 'user_id',
        'meeting_minute_confirmations' => 'user_id', 'meeting_minute_signers' => 'user_id', 'unit_ledger_entries' => 'user_id',
        'feedback' => 'user_id', 'account_recovery_requests' => 'user_id', 'checkout_intents' => 'user_id',
        'platform_sms_recipients' => 'user_id', 'sessions' => 'user_id', 'unit_user' => 'user_id', 'complex_memberships' => 'user_id',
    ];

    /** فایل‌هایی که پس از کامیت از دیسک پاک می‌شوند @var list<string> */
    private array $files = [];

    public function __construct(
        private readonly MembershipLedger $ledger,
        private readonly TenureService $tenures,
        private readonly DeletionHistory $history,
    ) {}

    /**
     * آنچه پیش از تأیید به سوپر ادمین نشان داده می‌شود.
     *
     * @return array{name: string, phone: string|null, complexes: list<array{name: string, role: string, leavesWithoutManager: bool}>, payments: int, paymentsTotal: string, messages: int, cases: int}
     */
    public function preview(User $user): array
    {
        $live = ComplexMembership::withoutGlobalScopes()->live()->where('user_id', $user->id)->orderBy('id')->get();
        $names = Complex::withoutGlobalScopes()->whereKey($live->pluck('complex_id'))->pluck('name', 'id');
        $payments = DB::table('payments')->where('user_id', $user->id);

        return [
            'name' => $user->name,
            'phone' => $user->phone,
            'complexes' => array_values($live->map(fn (ComplexMembership $m): array => [
                'name' => (string) ($names[$m->complex_id] ?? ''),
                'role' => $m->role->label(),
                'leavesWithoutManager' => $m->role === UserRole::ComplexAdmin && ComplexMembership::withoutGlobalScopes()->active()
                    ->where('complex_id', $m->complex_id)->where('role', UserRole::ComplexAdmin->value)->where('user_id', '!=', $user->id)->doesntExist(),
            ])->all()),
            'payments' => (clone $payments)->count(),
            'paymentsTotal' => Jalali::money((float) (clone $payments)->where('status', 'success')->sum('amount')),
            'messages' => DB::table('messages')->where('user_id', $user->id)->count(),
            'cases' => DB::table('incidents')->where('reporter_id', $user->id)->where('from_manager', false)->count(),
        ];
    }

    public function erase(User $by, User $user): void
    {
        if ($by->id === $user->id) {
            throw DomainException::invalid('نمی‌توانید حساب خودتان را حذف کنید.', 'member.self');
        }

        $this->files = [];
        DB::transaction(function () use ($by, $user): void {
            $target = User::withoutGlobalScopes()->lockForUpdate()->findOrFail($user->id);
            if ($target->role === UserRole::SuperAdmin) {
                throw DomainException::invalid('حساب ادمین کل حذف نمی‌شود؛ اول نقشش را عوض کنید.', 'member.super_admin');
            }

            // پیش از پاک شدن: نام و شماره تنها این‌جا می‌ماند تا بعداً معلوم باشد چه کسی، کی و به دستِ چه کسی حذف شد
            Audit::log('member.erased', 'حذف کامل کاربر «'.$target->name.'»', null, [
                'user_id' => $target->id, 'name' => $target->name, 'phone' => $target->phone, 'role' => $target->role->value, 'by' => $by->id,
            ]);

            $this->history->user($by, $target);
            $this->leaveComplexes($by, $target);
            $this->erasePayments($target->id);
            $this->eraseMessages($target->id);
            $this->eraseCases($target->id);
            $this->eraseAds($target->id);
            $this->eraseTickets($target->id);
            $this->erasePersonal($target);

            DB::table('users')->where('id', $target->id)->delete();
        }, attempts: 3);

        AssistantCache::forget($user);
        foreach (array_unique($this->files) as $path) {
            // ردیفش رفته است؛ فایلی که پاک نشد نباید حذفِ انجام‌شده را خطا نشان دهد
            rescue(fn () => PrivateFiles::disk()->delete($path));
        }
    }

    /** از همان راهِ همیشگی بیرون می‌رود تا نخستین مدیر، نوبتِ مشاع و جای واحد هم درست شوند */
    private function leaveComplexes(User $by, User $target): void
    {
        $complexes = ComplexMembership::withoutGlobalScopes()->live()->where('user_id', $target->id)->pluck('complex_id');
        foreach ($complexes as $id) {
            $this->tenures->endAllFor($target, null, (int) $id);
            $this->ledger->end($target, ComplexMembership::END_REMOVED, $by, (int) $id);
        }
    }

    private function erasePayments(int $user): void
    {
        $payments = DB::table('payments')->where('user_id', $user)->get(['id', 'bill_id', 'receipt_path', 'target_bill_ids']);
        $ids = $payments->pluck('id');
        $this->collect($payments->pluck('receipt_path'));
        $this->collect(DB::table('payment_files')->whereIn('payment_id', $ids)->pluck('path'));

        DB::table('payment_files')->whereIn('payment_id', $ids)->delete();
        DB::table('payment_allocations')->whereIn('payment_id', $ids)->delete();
        DB::table('refunds')->where('user_id', $user)->orWhereIn('payment_id', $ids)->delete();
        DB::table('wallet_transactions')->where('user_id', $user)->orWhereIn('payment_id', $ids)->delete();
        DB::table('payments')->whereIn('id', $ids)->delete();

        // قبضی که رسیدِ در انتظارش رفت دیگر «در انتظار تأیید» نیست
        $bills = $payments->flatMap(fn (\stdClass $p): array => [$p->bill_id, ...(array) json_decode((string) $p->target_bill_ids, true)])->filter()->unique();
        Bill::withoutGlobalScopes()->whereKey($bills)->where('status', 'pending')->get()->each(fn (Bill $bill) => $bill->syncStatus());
    }

    private function eraseMessages(int $user): void
    {
        // «پیام‌های ذخیره‌شده»، گفت‌وگو با مدیریت و گفت‌وگوی دونفره بی او معنا ندارند
        $private = DB::table('conversations')->whereIn('type', ['user', 'pair', 'saved', 'direct'])
            ->where(fn (Builder $q) => $q->where('user_id', $user)->orWhere('peer_id', $user))->pluck('id');
        $rows = DB::table('messages')->where('user_id', $user)->orWhereIn('conversation_id', $private)->get(['id', 'conversation_id', 'attachment_path']);
        $ids = $rows->pluck('id');
        $this->collect($rows->pluck('attachment_path'));

        foreach ($ids->chunk(500) as $chunk) {
            DB::table('messages')->whereIn('forwarded_from_id', $chunk)->update(['forwarded_author_name' => null]);
            DB::table('messages')->whereIn('id', $chunk)->delete();
        }
        DB::table('conversations')->whereIn('id', $private)->delete();

        foreach ($rows->pluck('conversation_id')->filter()->unique()->diff($private) as $conversation) {
            $last = DB::table('messages')->where('conversation_id', $conversation)->orderByDesc('id')->first(['id', 'created_at']);
            DB::table('conversations')->where('id', $conversation)->update(['last_message_id' => $last->id ?? 0, 'last_message_at' => $last?->created_at]);
        }
    }

    private function eraseCases(int $user): void
    {
        $cases = DB::table('incidents')->where('reporter_id', $user)->where('from_manager', false)->pluck('id');
        $this->collect(DB::table('incident_attachments')->whereIn('incident_id', $cases)->pluck('attachment_path'));
        foreach (['incident_attachments', 'incident_messages', 'incident_assignees', 'incident_people', 'incident_related_units', 'incident_units'] as $table) {
            DB::table($table)->whereIn('incident_id', $cases)->delete();
        }
        DB::table('operation_events')->where('subject_type', 'incident')->whereIn('subject_id', $cases)->delete();
        DB::table('incidents')->whereIn('id', $cases)->delete();
        // گفت‌وگویش زیرِ موردی که مدیر فرستاده بود
        DB::table('incident_messages')->where('author_id', $user)->orWhere('member_id', $user)->delete();

        $reports = DB::table('operation_reports')->where('user_id', $user);
        $this->collect((clone $reports)->pluck('attachment_path'));
        $reports->delete();
    }

    /** رزروِ فضای تبلیغاتی و پرداختش؛ جا همان لحظه خالی می‌شود */
    private function eraseAds(int $user): void
    {
        $reservations = DB::table('ad_reservations')->where('user_id', $user)->pluck('id');
        $orders = DB::table('ad_orders')->where('user_id', $user)->orWhereIn('ad_reservation_id', $reservations)->pluck('id');
        $bookings = DB::table('ad_bookings')->whereIn('ad_reservation_id', $reservations)->pluck('id');
        foreach ([ComplexFile::AD_RECEIPT => $orders, ComplexFile::AD_BOOKING => $bookings] as $type => $owners) {
            $files = DB::table('complex_files')->where('owner_type', $type)->whereIn('owner_id', $owners);
            $this->collect((clone $files)->pluck('path'));
            $files->delete();
        }
        DB::table('ad_orders')->whereIn('id', $orders)->delete();
        DB::table('ad_payments')->whereIn('ad_booking_id', $bookings)->delete();
        DB::table('ad_bookings')->whereIn('id', $bookings)->delete();
        DB::table('ad_reservations')->whereIn('id', $reservations)->delete();
    }

    private function eraseTickets(int $user): void
    {
        $tickets = DB::table('support_tickets')->where('user_id', $user)->pluck('id');
        $messages = DB::table('support_ticket_messages')->whereIn('support_ticket_id', $tickets)->get(['id', 'attachment_path']);
        $files = DB::table('support_ticket_files')->whereIn('support_ticket_message_id', $messages->pluck('id'));
        $this->collect($messages->pluck('attachment_path'));
        $this->collect((clone $files)->pluck('path'));

        $files->delete();
        DB::table('support_ticket_messages')->whereIn('id', $messages->pluck('id'))->delete();
        DB::table('support_tickets')->whereIn('id', $tickets)->delete();
    }

    private function erasePersonal(User $target): void
    {
        $id = $target->id;
        foreach (['generated_documents' => 'path', 'unit_exports' => 'path', 'service_requests' => 'attachment_path'] as $table => $path) {
            $rows = DB::table($table)->where('user_id', $id);
            $this->collect((clone $rows)->pluck($path));
            $rows->delete();
        }
        $this->collect(collect([$target->avatar_path]));

        foreach (self::OWNED as $table => $column) {
            DB::table($table)->where($column, $id)->delete();
        }

        // قرارداد مالِ مجتمع هم هست؛ فقط هویتِ او از آن می‌افتد
        DB::table('contract_parties')->where('user_id', $id)->update(['name' => 'کاربر حذف‌شده', 'user_id' => null]);
        DB::table('notifications')->where('notifiable_type', $target->getMorphClass())->where('notifiable_id', $id)->delete();
        DB::table('complex_invitations')->where('recipient_id', $id)->when($target->phone !== null, fn (Builder $q) => $q->orWhere('phone', $target->phone))->delete();
        if ($target->phone !== null) {
            DB::table('otp_codes')->where('phone', $target->phone)->delete();
        }
    }

    /** @param  Collection<int, mixed>  $paths */
    private function collect(Collection $paths): void
    {
        array_push($this->files, ...$paths->filter()->map(fn (mixed $path): string => (string) $path)->values()->all());
    }
}
