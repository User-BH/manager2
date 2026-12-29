<?php

namespace Tests\Feature;

use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\Bill;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Unit;
use App\Models\UnitTenure;
use App\Models\User;
use App\Services\Units\TenureService;
use App\Support\Jalali;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\LegacyWallet;
use Tests\TestCase;

/**
 * معنای حذف برای داده‌ی تاریخی — مرحلهٔ ۱۰ · فاز ۱۴ (بندِ ۷۹ ِ فایلِ معماری).
 *
 * برای هر کلیدِ خارجیِ جدول‌های تاریخی (پیام، پرداخت، کیف، قبض، تاریخچه‌ی عضویت و سکونت، …) یکی از این‌ها صریح است:
 *
 * - **RESTRICT** — والدِ دارای تاریخچه حذفِ سخت نمی‌شود (مجتمع، واحد، صاحبِ کیف و دوره‌ی سکونت و رأی)؛
 * - **SET NULL** — پیوندِ ثانوی می‌رود، ردیف می‌ماند (تأییدکننده، سازنده، قبض/پرداختِ مرتبط، پاسخ‌به، …)؛
 * - **CASCADE** — فقط برای جزءِ خودِ ردیف (واکنش، گزینه و رأیِ نظرسنجی، سنجاق) که والدش هرگز حذفِ سخت نمی‌شود؛
 * - **Soft Delete** — واحد، درآمد، هزینه؛ **Historical Record** — قبض و پرداخت (`NeverDeleted`)، کیف (`Immutable`)،
 *   مجتمع، عضویت، دوره‌ی سکونت، گفت‌وگو و پیام (`KeepsHistory`).
 *
 * `REGISTER` همان تصمیم است؛ کلیدِ تازه روی این جدول‌ها بی تصمیمِ صریح این آزمون را قرمز می‌کند.
 */
class DeleteSemanticsTest extends TestCase
{
    use LegacyWallet;
    use RefreshDatabase;

    /** جدول.ستون ← [والد، قاعده] */
    private const REGISTER = [
        // ── مالی ──
        'bills.complex_id' => ['complexes', 'RESTRICT'],
        'bills.unit_id' => ['units', 'RESTRICT'],
        'bills.batch_id' => ['bill_batches', 'RESTRICT'],
        // قبضِ صادرشده و فایل‌هایش (۱۶/۸)
        'bill_batches.complex_id' => ['complexes', 'RESTRICT'],
        'bill_batches.created_by' => ['users', 'SET NULL'],
        'bill_batches.voided_by' => ['users', 'SET NULL'],
        'bill_files.complex_id' => ['complexes', 'RESTRICT'],
        'bill_files.batch_id' => ['bill_batches', 'RESTRICT'],
        // ۱۴/۲: مسئولانِ تاریخیِ پرداخت و ابطال‌کننده — حذفِ حساب قبض را نمی‌برد
        'bills.owner_payer_id' => ['users', 'SET NULL'],
        'bills.tenant_payer_id' => ['users', 'SET NULL'],
        'bills.voided_by' => ['users', 'SET NULL'],
        'payments.complex_id' => ['complexes', 'RESTRICT'],
        'payments.unit_id' => ['units', 'RESTRICT'],
        'payments.bill_id' => ['bills', 'SET NULL'],
        'payments.user_id' => ['users', 'SET NULL'],
        'payments.reviewed_by' => ['users', 'SET NULL'],
        'payment_allocations.complex_id' => ['complexes', 'RESTRICT'],
        'payment_allocations.payment_id' => ['payments', 'SET NULL'],
        'payment_allocations.bill_id' => ['bills', 'SET NULL'],
        'wallet_transactions.complex_id' => ['complexes', 'RESTRICT'],
        'wallet_transactions.unit_id' => ['units', 'RESTRICT'],
        'wallet_transactions.user_id' => ['users', 'RESTRICT'],
        'wallet_transactions.payment_id' => ['payments', 'SET NULL'],
        'wallet_transactions.bill_id' => ['bills', 'SET NULL'],
        'wallet_transactions.created_by' => ['users', 'SET NULL'],
        'incomes.complex_id' => ['complexes', 'RESTRICT'],
        'incomes.created_by' => ['users', 'SET NULL'],
        // ابطال به‌جای حذف (۱۴/۳): حذفِ حسابِ ابطال‌کننده ابطال را برنمی‌گرداند
        'incomes.voided_by' => ['users', 'SET NULL'],
        'expenses.voided_by' => ['users', 'SET NULL'],
        // عملیاتِ مجتمع (۱۴/۶): سابقه می‌ماند؛ حذفِ حساب نامِ انجام‌دهنده را می‌برد، نه ردیف را
        'expenses.periodic_service_id' => ['periodic_services', 'SET NULL'],
        'periodic_services.complex_id' => ['complexes', 'RESTRICT'],
        'periodic_services.created_by' => ['users', 'SET NULL'],
        'service_ratings.complex_id' => ['complexes', 'RESTRICT'],
        'service_ratings.periodic_service_id' => ['periodic_services', 'RESTRICT'],
        'service_ratings.user_id' => ['users', 'SET NULL'],
        // ۱۶/۱۰: امتیازِ نگهبان، آیین‌نامه، گیرنده‌ها، گفت‌وگو و رزرو
        'guard_ratings.complex_id' => ['complexes', 'RESTRICT'],
        'guard_ratings.complex_guard_id' => ['complex_guards', 'RESTRICT'],
        'guard_ratings.user_id' => ['users', 'SET NULL'],
        'rule_entries.complex_id' => ['complexes', 'RESTRICT'],
        'rule_entries.created_by' => ['users', 'SET NULL'],
        'complex_files.complex_id' => ['complexes', 'RESTRICT'],
        'complex_files.uploaded_by' => ['users', 'SET NULL'],
        'incident_related_units.incident_id' => ['incidents', 'RESTRICT'],
        'incident_related_units.unit_id' => ['units', 'RESTRICT'],
        'incident_assignees.incident_id' => ['incidents', 'RESTRICT'],
        'incident_assignees.user_id' => ['users', 'RESTRICT'],
        'incident_people.incident_id' => ['incidents', 'RESTRICT'],
        'incident_people.user_id' => ['users', 'RESTRICT'],
        'incident_messages.incident_id' => ['incidents', 'RESTRICT'],
        'incident_messages.member_id' => ['users', 'SET NULL'],
        'incident_messages.author_id' => ['users', 'SET NULL'],
        'announcement_people.announcement_id' => ['announcements', 'CASCADE'],
        'announcement_people.user_id' => ['users', 'RESTRICT'],
        'amenities.complex_id' => ['complexes', 'RESTRICT'],
        'amenities.created_by' => ['users', 'SET NULL'],
        'amenity_bookings.complex_id' => ['complexes', 'RESTRICT'],
        'amenity_bookings.amenity_id' => ['amenities', 'RESTRICT'],
        'amenity_bookings.user_id' => ['users', 'RESTRICT'],
        'amenity_bookings.unit_id' => ['units', 'SET NULL'],
        'amenity_bookings.cancelled_by' => ['users', 'SET NULL'],
        // قراردادها و فضاهای تبلیغاتی (۱۶/۱۱)
        'contract_terms.complex_id' => ['complexes', 'RESTRICT'],
        'contract_terms.user_id' => ['users', 'RESTRICT'],
        'contract_terms.unit_id' => ['units', 'RESTRICT'],
        'document_folders.complex_id' => ['complexes', 'RESTRICT'],
        'document_folders.parent_id' => ['document_folders', 'RESTRICT'],
        'document_folders.created_by' => ['users', 'SET NULL'],
        'complex_files.folder_id' => ['document_folders', 'RESTRICT'],
        'ad_spaces.complex_id' => ['complexes', 'RESTRICT'],
        'ad_spaces.created_by' => ['users', 'SET NULL'],
        'ad_bookings.complex_id' => ['complexes', 'RESTRICT'],
        'ad_bookings.ad_space_id' => ['ad_spaces', 'RESTRICT'],
        'ad_bookings.created_by' => ['users', 'SET NULL'],
        'ad_bookings.ad_reservation_id' => ['ad_reservations', 'RESTRICT'],
        'ad_reservations.complex_id' => ['complexes', 'RESTRICT'],
        'ad_reservations.ad_space_id' => ['ad_spaces', 'RESTRICT'],
        'ad_reservations.unit_id' => ['units', 'RESTRICT'],
        'ad_reservations.user_id' => ['users', 'SET NULL'],
        'ad_orders.complex_id' => ['complexes', 'RESTRICT'],
        'ad_orders.ad_reservation_id' => ['ad_reservations', 'RESTRICT'],
        'ad_orders.user_id' => ['users', 'SET NULL'],
        'ad_orders.reviewed_by' => ['users', 'SET NULL'],
        'ad_payments.complex_id' => ['complexes', 'RESTRICT'],
        'ad_payments.ad_booking_id' => ['ad_bookings', 'RESTRICT'],
        'ad_payments.created_by' => ['users', 'SET NULL'],
        'complex_guards.complex_id' => ['complexes', 'RESTRICT'],
        'complex_guards.created_by' => ['users', 'SET NULL'],
        'guard_people.complex_id' => ['complexes', 'RESTRICT'],
        'guard_people.complex_guard_id' => ['complex_guards', 'RESTRICT'],
        'complexes.founder_id' => ['users', 'SET NULL'],
        'guard_shifts.complex_id' => ['complexes', 'RESTRICT'],
        'guard_shifts.complex_guard_id' => ['complex_guards', 'RESTRICT'],
        'guard_shifts.created_by' => ['users', 'SET NULL'],
        'operation_reports.complex_id' => ['complexes', 'RESTRICT'],
        'operation_reports.user_id' => ['users', 'SET NULL'],
        'operation_reports.unit_id' => ['units', 'SET NULL'],
        'operation_reports.periodic_service_id' => ['periodic_services', 'RESTRICT'],
        'operation_reports.complex_guard_id' => ['complex_guards', 'RESTRICT'],
        'operation_reports.handled_by' => ['users', 'SET NULL'],
        'incidents.complex_id' => ['complexes', 'RESTRICT'],
        'incidents.reporter_id' => ['users', 'SET NULL'],
        'incidents.unit_id' => ['units', 'SET NULL'],
        'incidents.assignee_id' => ['users', 'SET NULL'],
        'incidents.expense_id' => ['expenses', 'SET NULL'],
        'incident_units.incident_id' => ['incidents', 'RESTRICT'],
        'incident_units.unit_id' => ['units', 'RESTRICT'],
        'incident_attachments.incident_id' => ['incidents', 'RESTRICT'],
        'incident_attachments.uploaded_by' => ['users', 'SET NULL'],
        'incident_attachments.hidden_by' => ['users', 'SET NULL'],
        'operation_events.complex_id' => ['complexes', 'RESTRICT'],
        'operation_events.actor_id' => ['users', 'SET NULL'],
        // اسنادِ مجتمع (۱۴/۷): سند و نسخه می‌مانند؛ حذفِ حساب نام را از ردیفِ عکس‌گرفته نمی‌برد
        'meeting_minutes.complex_id' => ['complexes', 'RESTRICT'],
        'meeting_minutes.message_poll_id' => ['message_polls', 'SET NULL'],
        'meeting_minutes.created_by' => ['users', 'SET NULL'],
        'meeting_minute_units.meeting_minute_id' => ['meeting_minutes', 'RESTRICT'],
        'meeting_minute_units.unit_id' => ['units', 'RESTRICT'],
        'meeting_minute_signers.meeting_minute_id' => ['meeting_minutes', 'RESTRICT'],
        'meeting_minute_signers.user_id' => ['users', 'SET NULL'],
        'meeting_minute_versions.meeting_minute_id' => ['meeting_minutes', 'RESTRICT'],
        'meeting_minute_versions.created_by' => ['users', 'SET NULL'],
        'meeting_minute_confirmations.meeting_minute_version_id' => ['meeting_minute_versions', 'RESTRICT'],
        'meeting_minute_confirmations.user_id' => ['users', 'SET NULL'],
        'contracts.complex_id' => ['complexes', 'RESTRICT'],
        'contracts.unit_id' => ['units', 'SET NULL'],
        'contracts.created_by' => ['users', 'SET NULL'],
        'contract_parties.contract_id' => ['contracts', 'RESTRICT'],
        'contract_parties.user_id' => ['users', 'SET NULL'],
        'contract_versions.contract_id' => ['contracts', 'RESTRICT'],
        'contract_versions.created_by' => ['users', 'SET NULL'],
        'contract_notices.contract_id' => ['contracts', 'RESTRICT'],
        'document_attachments.complex_id' => ['complexes', 'RESTRICT'],
        'document_attachments.uploaded_by' => ['users', 'SET NULL'],
        'document_attachments.hidden_by' => ['users', 'SET NULL'],
        // اطلاع‌رسانی (۱۴/۸): خواندن با اطلاعیه می‌رود؛ کمپین و سابقه می‌مانند
        'announcement_units.announcement_id' => ['announcements', 'CASCADE'],
        'announcement_units.unit_id' => ['units', 'RESTRICT'],
        'platform_announcements.complex_id' => ['complexes', 'RESTRICT'],
        'platform_announcements.created_by' => ['users', 'SET NULL'],
        'platform_announcement_reads.platform_announcement_id' => ['platform_announcements', 'CASCADE'],
        'platform_announcement_reads.user_id' => ['users', 'CASCADE'],
        'platform_sms_texts.updated_by' => ['users', 'SET NULL'],
        'platform_sms_campaigns.complex_id' => ['complexes', 'RESTRICT'],
        'platform_sms_campaigns.created_by' => ['users', 'SET NULL'],
        'platform_sms_recipients.platform_sms_campaign_id' => ['platform_sms_campaigns', 'RESTRICT'],
        'platform_sms_recipients.user_id' => ['users', 'SET NULL'],
        // پنلِ سوپر ادمین (۱۴/۹)
        'plan_card_versions.plan_id' => ['plans', 'RESTRICT'],
        'plan_card_versions.created_by' => ['users', 'SET NULL'],
        'plan_card_versions.published_by' => ['users', 'SET NULL'],
        'platform_event_reads.platform_event_id' => ['platform_events', 'CASCADE'],
        'platform_event_reads.user_id' => ['users', 'CASCADE'],
        'blog_post_views.blog_post_id' => ['blog_posts', 'CASCADE'],
        'platform_exports.created_by' => ['users', 'SET NULL'],
        // خروجیِ شخصیِ واحد (۱۴/۱۱): فایلِ هفت‌روزه با حساب یا مجتمع می‌رود
        'unit_exports.user_id' => ['users', 'CASCADE'],
        'unit_exports.complex_id' => ['complexes', 'CASCADE'],
        // مخاطبِ دفترچه‌ی تلفن (۱۴/۵): غیرفعال می‌شود، نه حذف
        'phone_book_contacts.complex_id' => ['complexes', 'RESTRICT'],
        'phone_book_contacts.created_by' => ['users', 'SET NULL'],
        'phone_book_contacts.deactivated_by' => ['users', 'SET NULL'],
        // دفترچه‌ی شخصیِ واحد (۱۶/۶) با خودِ حساب می‌رود؛ شماره‌ی مجتمع (`owner_user_id` خالی) می‌ماند
        'phone_book_contacts.owner_user_id' => ['users', 'CASCADE'],
        // دفترِ صندوق (۱۴/۳): هرگز حذف نمی‌شود؛ برگشت ردیفِ تازه است
        'fund_entries.complex_id' => ['complexes', 'RESTRICT'],
        'fund_entries.reverses_id' => ['fund_entries', 'RESTRICT'],
        'fund_entries.requested_by' => ['users', 'SET NULL'],
        'fund_entries.decided_by' => ['users', 'SET NULL'],
        'expenses.complex_id' => ['complexes', 'RESTRICT'],
        'expenses.created_by' => ['users', 'SET NULL'],
        // صفِ تأیید (۱۴/۱، د-۳): حذفِ حسابِ درخواست‌کننده یا تصمیم‌گیرنده تصمیم را نمی‌برد
        'expenses.requested_by' => ['users', 'SET NULL'],
        'expenses.decided_by' => ['users', 'SET NULL'],
        // واگذاریِ مدیریتِ اصلی (۱۴/۱، پ۵)
        'subscriptions.complex_id' => ['complexes', 'RESTRICT'],
        'subscriptions.user_id' => ['users', 'SET NULL'],
        'subscriptions.plan_id' => ['plans', 'SET NULL'],
        'subscriptions.reviewed_by' => ['users', 'SET NULL'],
        'checkout_intents.complex_id' => ['complexes', 'RESTRICT'],
        // ۱۲/۲: ادمینی که بازپرداخت را ثبت کرد — حذفِ حسابش سابقه‌ی بازپرداخت را نمی‌برد
        'checkout_intents.refunded_by' => ['users', 'SET NULL'],
        'checkout_intents.subscription_id' => ['subscriptions', 'RESTRICT'],
        'checkout_intents.plan_id' => ['plans', 'SET NULL'],
        'checkout_intents.user_id' => ['users', 'SET NULL'],
        // ── عضویت و سکونت ──
        'units.complex_id' => ['complexes', 'RESTRICT'],
        'units.building_id' => ['buildings', 'SET NULL'],
        'unit_user.complex_id' => ['complexes', 'RESTRICT'],
        'unit_user.unit_id' => ['units', 'RESTRICT'],
        'unit_user.user_id' => ['users', 'RESTRICT'],
        'complex_memberships.complex_id' => ['complexes', 'RESTRICT'],
        'complex_memberships.user_id' => ['users', 'RESTRICT'],
        'complex_memberships.invitation_id' => ['complex_invitations', 'SET NULL'],
        'complex_memberships.suspended_by' => ['users', 'SET NULL'],
        'complex_memberships.ended_by' => ['users', 'SET NULL'],
        // ── پیام‌رسان ──
        'conversations.complex_id' => ['complexes', 'RESTRICT'],
        'conversations.unit_id' => ['units', 'SET NULL'],
        'conversations.user_id' => ['users', 'SET NULL'],
        'conversations.peer_id' => ['users', 'SET NULL'],
        'conversations.created_by' => ['users', 'SET NULL'],
        'messages.complex_id' => ['complexes', 'RESTRICT'],
        'messages.conversation_id' => ['conversations', 'SET NULL'],
        'messages.unit_id' => ['units', 'SET NULL'],
        'messages.user_id' => ['users', 'SET NULL'],
        'messages.reply_to_id' => ['messages', 'SET NULL'],
        'messages.forwarded_from_id' => ['messages', 'SET NULL'],
        'messages.deleted_by' => ['users', 'SET NULL'],
        'messages.hidden_by' => ['users', 'SET NULL'],
        'message_polls.message_id' => ['messages', 'CASCADE'],
        'poll_options.message_poll_id' => ['message_polls', 'CASCADE'],
        'poll_votes.message_poll_id' => ['message_polls', 'CASCADE'],
        'poll_votes.poll_option_id' => ['poll_options', 'CASCADE'],
        'poll_votes.user_id' => ['users', 'RESTRICT'],
        'poll_votes.unit_id' => ['units', 'SET NULL'],
        'message_reactions.message_id' => ['messages', 'CASCADE'],
        'message_reactions.user_id' => ['users', 'CASCADE'],
        'conversation_pins.conversation_id' => ['conversations', 'CASCADE'],
        'conversation_pins.message_id' => ['messages', 'CASCADE'],
        'conversation_pins.pinned_by' => ['users', 'SET NULL'],
        // ── ردِ ممیزی ──
        'audit_logs.user_id' => ['users', 'SET NULL'],
        'audit_logs.complex_id' => ['complexes', 'SET NULL'],
    ];

    /** 🔴 هر کلیدِ جدول‌های تاریخی دقیقاً همان قاعده‌ای را دارد که ثبت شده — نه کمتر، نه کلیدِ بی‌تصمیم. */
    public function test_every_history_key_follows_the_register(): void
    {
        $tables = array_unique(array_map(fn (string $key) => explode('.', $key)[0], array_keys(self::REGISTER)));
        $actual = [];

        foreach ($tables as $table) {
            foreach (DB::select("PRAGMA foreign_key_list('{$table}')") as $key) {
                $actual["{$table}.{$key->from}"] = [$key->table, strtoupper($key->on_delete)];
            }
        }
        ksort($actual);
        $register = self::REGISTER;
        ksort($register);

        $this->assertSame($register, $actual);
    }

    /**
     * 🔴 حذفِ خامِ والد در پایگاه‌داده رد می‌شود و هیچ ردیفِ تاریخی نمی‌رود — حتی مجتمعی که دیگر ردیفِ عضویت ندارد
     * (پیش از ۱۰/۱۴ همان `DELETE` قبض‌ها، پرداخت‌ها، کیف، سکونت، گفت‌وگو و پیام را با خود می‌برد).
     */
    public function test_a_raw_parent_delete_never_erases_history(): void
    {
        [$complex, $unit, $resident] = $this->history();
        DB::table('complex_memberships')->delete();
        $before = $this->counts();

        foreach ([
            'واحد' => fn () => DB::table('units')->where('id', $unit->id)->delete(),
            'مجتمع' => fn () => DB::table('complexes')->where('id', $complex->id)->delete(),
            'حساب' => fn () => DB::table('users')->where('id', $resident->id)->delete(),
        ] as $parent => $delete) {
            try {
                $delete();
                $this->fail("حذف خام {$parent} پذیرفته شد.");
            } catch (QueryException $e) {
                $this->assertStringContainsStringIgnoringCase('constraint', $e->getMessage(), $parent);
            }
        }

        $this->assertSame($before, $this->counts());
    }

    /**
     * Eloquent هم: مجتمع، عضویت، دوره‌ی سکونت، گفت‌وگو و پیام حذف نمی‌شوند؛ واحد نرم حذف می‌شود و تاریخچه‌اش می‌ماند،
     * ولی `forceDelete` بسته است.
     */
    public function test_eloquent_never_hard_deletes_an_owner_of_history(): void
    {
        [$complex, $unit, $resident] = $this->history();
        $before = $this->counts();

        $owners = [
            'مجتمع' => $complex,
            'عضویت' => ComplexMembership::withoutGlobalScopes()->where('user_id', $resident->id)->firstOrFail(),
            'دوره‌ی سکونت' => UnitTenure::query()->where('user_id', $resident->id)->firstOrFail(),
            'گفت‌وگو' => Conversation::withoutGlobalScopes()->firstOrFail(),
            'پیام' => Message::withoutGlobalScopes()->firstOrFail(),
        ];
        foreach ($owners as $label => $model) {
            try {
                $model->delete();
                $this->fail("{$label} با Eloquent حذف شد.");
            } catch (DomainException $e) {
                $this->assertSame('history.not_deletable', $e->errorCode, $label);
            }
        }

        $unit->delete();
        $this->assertSoftDeleted('units', ['id' => $unit->id]);
        try {
            Unit::withTrashed()->withoutGlobalScopes()->findOrFail($unit->id)->forceDelete();
            $this->fail('forceDelete واحد پذیرفته شد.');
        } catch (DomainException) {
            // KeepsHistory
        }

        $this->assertSame($before, $this->counts());
    }

    /**
     * یک مجتمع با هر نوع تاریخچه.
     *
     * @return array{0: Complex, 1: Unit, 2: User}
     */
    private function history(): array
    {
        $complex = Complex::factory()->create();
        $unit = Unit::factory()->create(['complex_id' => $complex->id]);
        // کارخانه‌ی حساب عضویتِ فعال را از دفترِ عضویت می‌سازد (۱۰/۲)
        $resident = User::factory()->create(['complex_id' => $complex->id, 'role' => UserRole::Owner, 'is_active' => true]);
        app(TenureService::class)->open($unit, $resident, ResidentRelation::Owner, 100, now()->subYear());

        $bill = Bill::withoutGlobalScopes()->create([
            'complex_id' => $complex->id, 'unit_id' => $unit->id, 'period' => Jalali::currentPeriod(),
            'base_amount' => 100000, 'total_amount' => 100000, 'paid_amount' => 0, 'due_date' => now(),
        ]);
        $payment = Payment::withoutGlobalScopes()->create([
            'complex_id' => $complex->id, 'unit_id' => $unit->id, 'bill_id' => $bill->id, 'user_id' => $resident->id,
            'amount' => 100000, 'method' => 'online', 'status' => 'success', 'period' => $bill->period,
        ]);
        PaymentAllocation::withoutGlobalScopes()->create([
            'complex_id' => $complex->id, 'payment_id' => $payment->id, 'bill_id' => $bill->id, 'amount' => 100000,
        ]);
        $this->legacyWalletCredit($resident, $unit, 5000);

        $conversation = Conversation::withoutGlobalScopes()->create([
            'complex_id' => $complex->id, 'type' => 'channel', 'key' => 'channel', 'title' => 'گروه',
        ]);
        Message::withoutGlobalScopes()->create([
            'complex_id' => $complex->id, 'conversation_id' => $conversation->id, 'user_id' => $resident->id,
            'author_name' => $resident->name, 'body' => 'سلام', 'audience' => 'all',
        ]);

        return [$complex, $unit, $resident];
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        $tables = ['bills', 'payments', 'payment_allocations', 'wallet_transactions', 'unit_user', 'units', 'conversations', 'messages', 'complexes', 'users'];

        return array_combine($tables, array_map(fn (string $table) => DB::table($table)->count(), $tables));
    }
}
