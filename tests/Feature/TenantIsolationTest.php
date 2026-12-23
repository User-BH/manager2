<?php

namespace Tests\Feature;

use App\Enums\BillStatus;
use App\Enums\OccupancyStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PlanTier;
use App\Enums\UserRole;
use App\Http\Middleware\SetCurrentComplex;
use App\Models\Announcement;
use App\Models\Bill;
use App\Models\ChargeRule;
use App\Models\Complex;
use App\Models\ComplexGuard;
use App\Models\Contract;
use App\Models\ContractVersion;
use App\Models\Conversation;
use App\Models\Discount;
use App\Models\DocumentAttachment;
use App\Models\Expense;
use App\Models\FundEntry;
use App\Models\GuardShift;
use App\Models\Incident;
use App\Models\IncidentAttachment;
use App\Models\Income;
use App\Models\ManagerTransfer;
use App\Models\MeetingMinute;
use App\Models\MeetingMinuteVersion;
use App\Models\Message;
use App\Models\MessageReport;
use App\Models\OperationReport;
use App\Models\Payment;
use App\Models\PeriodicService;
use App\Models\PhoneBookContact;
use App\Models\Refund;
use App\Models\ServiceRequest;
use App\Models\Unit;
use App\Models\User;
use App\Support\PrivateFiles;
use App\Support\TenantContext;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * جداسازی مجتمع‌ها روی مسیرهایی که مدل را از پارامتر URL می‌خوانند.
 *
 * این تست‌ها بازگشتِ یک نشتِ واقعی را می‌گیرند: چون SubstituteBindings پیش از
 * میدل‌ور مجتمع اجرا می‌شد، اسکوپ سراسری هنگام خواندن مدل خالی بود و مدیر یک
 * مجتمع می‌توانست با دست‌کاری شناسه در URL، واحد و اطلاعیه و هزینه‌ی مجتمع
 * دیگری را ویرایش یا حذف کند.
 */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string,mixed> */
    private array $a;

    /** @var array<string,mixed> */
    private array $b;

    protected function setUp(): void
    {
        parent::setUp();

        /*
         * 🔴 دیسکِ خصوصی fake می‌شود و رسیدها **واقعاً** نوشته می‌شوند.
         *
         * ⚠️ بدونِ این، مسیرِ دانلودِ رسید برای رکوردِ خودی هم ۴۰۴ می‌داد
         * (فایل نبود) و تستِ بینامجتمعی‌اش نمی‌توانست بینِ «دسترسی رد شد»
         * و «فایل وجود ندارد» تفاوت بگذارد — یعنی پوچ بود.
         *
         * این را `test_each_attacked_route_really_exists` لو داد.
         */
        Storage::fake(PrivateFiles::name());

        $this->a = $this->buildComplex('alpha', '09171110');
        $this->b = $this->buildComplex('beta', '09172220');
    }

    /**
     * یک مجتمع کامل با نمونه‌ای از هر موجودیتِ قابل بایند.
     *
     * @return array<string,mixed>
     */
    private function buildComplex(string $slug, string $phonePrefix): array
    {
        $complex = Complex::create(['type' => 'residential',
            'name' => 'مجتمع '.$slug, 'slug' => $slug.'-'.uniqid(), 'currency' => 'toman',
            'charge_due_day' => 10, 'payment_gateway' => 'fake', 'messenger_enabled' => true,
        ]);
        // پلنِ پیشرفته: مسیرهای پلن‌دار (صندوق، ۱۴/۳) با ۴۰۲ از ماتریسِ حمله بیرون نمانند
        TestPlans::subscribe($complex, PlanTier::Advanced);

        $admin = User::create([
            'complex_id' => $complex->id, 'name' => 'مدیر '.$slug, 'phone' => $phonePrefix.'01',
            'role' => UserRole::ComplexAdmin, 'password' => Hash::make('secret123'), 'is_active' => true,
        ]);

        $resident = User::create([
            'complex_id' => $complex->id, 'name' => 'ساکن '.$slug, 'phone' => $phonePrefix.'02',
            'role' => UserRole::Owner, 'password' => Hash::make('secret123'), 'is_active' => true,
        ]);

        $unit = Unit::withoutGlobalScopes()->create([
            'complex_id' => $complex->id, 'unit_number' => '1', 'floor' => 1, 'area' => 100,
            'residents_count' => 2, 'coefficient' => 1,
            'occupancy_status' => OccupancyStatus::OwnerOccupied, 'uses_elevator' => true,
        ]);

        $resident->units()->attach($unit->id, [
            'complex_id' => $complex->id, 'relation' => 'owner', 'share_percent' => 100, 'is_current' => true,
        ]);

        Storage::disk(PrivateFiles::name())->put("receipts/{$slug}.jpg", 'x');
        Storage::disk(PrivateFiles::name())->put("messenger/{$slug}.jpg", 'x');
        // سندِ قبض (۱۴/۲) — تا مسیرِ دانلودِ پیوست روی رکوردِ خودی واقعاً پاسخ دهد
        Storage::disk(PrivateFiles::name())->put("bills/{$slug}.jpg", 'x');
        Storage::disk(PrivateFiles::name())->put("operations/{$slug}.jpg", 'x');

        $records = [
            'complex' => $complex,
            'admin' => $admin,
            'resident' => $resident,
            'unit' => $unit,
            'bill' => tap(Bill::withoutGlobalScopes()->create([
                'complex_id' => $complex->id, 'unit_id' => $unit->id, 'period' => '1405-04',
                'total_amount' => 500000, 'paid_amount' => 0, 'status' => BillStatus::Unpaid, 'issued_at' => now(),
            ]), fn (Bill $bill) => $bill->forceFill(['attachment_path' => "bills/{$slug}.jpg", 'attachment_name' => 'bill.jpg'])->save()),
            'rule' => ChargeRule::withoutGlobalScopes()->create([
                'complex_id' => $complex->id, 'name' => 'شارژ ثابت', 'type' => 'fixed',
                'category' => 'owner', 'is_active' => true, 'sort_order' => 0,
            ]),
            'expense' => Expense::withoutGlobalScopes()->create([
                'complex_id' => $complex->id, 'title' => 'هزینه', 'amount' => 1000, 'category' => 'owner',
                'period' => '1405-04', 'spend_date' => now(), 'is_distributed' => false,
            ]),
            'income' => Income::withoutGlobalScopes()->create([
                'complex_id' => $complex->id, 'title' => 'درآمد', 'amount' => 1000,
                'period' => '1405-04', 'received_date' => now(),
            ]),
            // عملیاتِ مجتمع (۱۴/۶) — با پیوستِ واقعی، تا رکوردِ خودی پاسخ بدهد
            'periodic_service' => tap(new PeriodicService, fn (PeriodicService $s) => $s->forceFill([
                'complex_id' => $complex->id, 'title' => 'سرویس', 'category' => 'other', 'repeat' => 'once', 'start_date' => '2031-01-01',
                'start_time' => '09:00', 'status' => 'active', 'attachment_path' => "operations/{$slug}.jpg", 'attachment_name' => 'x.jpg',
            ])->save()),
            'complex_guard' => $guard = tap(new ComplexGuard, fn (ComplexGuard $g) => $g->forceFill(['complex_id' => $complex->id, 'name' => 'نگهبان'])->save()),
            'guard_shift' => tap(new GuardShift, fn (GuardShift $s) => $s->forceFill([
                'complex_id' => $complex->id, 'complex_guard_id' => $guard->id, 'starts_at' => '2031-01-02 08:00:00', 'ends_at' => '2031-01-02 16:00:00', 'status' => 'scheduled',
            ])->save()),
            'operation_report' => tap(new OperationReport, fn (OperationReport $r) => $r->forceFill([
                'complex_id' => $complex->id, 'user_id' => $resident->id, 'subject_type' => 'guard', 'topic' => 'موضوع', 'body' => 'شرح', 'occurred_on' => '2031-01-01',
                'status' => 'new', 'attachment_path' => "operations/{$slug}.jpg", 'attachment_name' => 'x.jpg',
            ])->save()),
            'incident' => $incident = tap(new Incident, fn (Incident $i) => $i->forceFill([
                'complex_id' => $complex->id, 'reporter_id' => $resident->id, 'title' => 'حادثه', 'category' => 'other', 'description' => 'شرح', 'occurred_on' => '2031-01-01',
                'severity' => 'normal', 'status' => 'registered', 'visibility' => 'managers',
            ])->save()),
            // اسنادِ مجتمع (۱۴/۷) — با فایلِ واقعی و همه برای اعضا باز، تا مسیرِ خودی پاسخ بدهد
            'minute' => $minute = tap(new MeetingMinute, fn (MeetingMinute $m) => $m->forceFill([
                'complex_id' => $complex->id, 'title' => 'جلسه', 'held_on' => '2031-01-01', 'status' => 'published', 'visibility' => 'all',
            ])->save()),
            'minute_version' => MeetingMinuteVersion::create(['meeting_minute_id' => $minute->id, 'number' => 1, 'title' => 'جلسه', 'held_on' => '2031-01-01', 'body' => 'متن', 'file_path' => "operations/{$slug}.jpg", 'file_name' => 'x.jpg']),
            'minute_attachment' => tap(new DocumentAttachment, fn (DocumentAttachment $a) => $a->forceFill([
                'complex_id' => $complex->id, 'subject_type' => 'minute', 'subject_id' => $minute->id, 'attachment_path' => "operations/{$slug}.jpg", 'attachment_name' => 'x.jpg',
            ])->save()),
            'contract' => $contract = tap(new Contract, fn (Contract $c) => $c->forceFill([
                'complex_id' => $complex->id, 'title' => 'قرارداد', 'category' => 'other', 'starts_on' => '2031-01-01', 'status' => 'active', 'visibility' => 'full',
            ])->save()),
            'contract_version' => ContractVersion::create(['contract_id' => $contract->id, 'number' => 1, 'file_path' => "operations/{$slug}.jpg", 'file_name' => 'x.jpg']),
            'contract_attachment' => tap(new DocumentAttachment, fn (DocumentAttachment $a) => $a->forceFill([
                'complex_id' => $complex->id, 'subject_type' => 'contract', 'subject_id' => $contract->id, 'attachment_path' => "operations/{$slug}.jpg", 'attachment_name' => 'x.jpg',
            ])->save()),
            'attachment' => IncidentAttachment::create(['incident_id' => $incident->id, 'attachment_path' => "operations/{$slug}.jpg", 'attachment_name' => 'x.jpg']),
            // مخاطبِ غیرِ عضوِ دفترچه‌ی تلفن (۱۴/۵)
            'phone_book_contact' => tap(new PhoneBookContact, fn (PhoneBookContact $c) => $c->forceFill([
                'complex_id' => $complex->id, 'category' => 'guard', 'name' => 'نگهبان', 'phone' => '02100000001',
            ])->save()),
            // برداشتِ در انتظارِ صندوق (۱۴/۳)
            'fund_entry' => tap(new FundEntry, fn (FundEntry $e) => $e->forceFill([
                'complex_id' => $complex->id, 'kind' => FundEntry::WITHDRAWAL, 'direction' => FundEntry::OUT, 'amount' => 100,
                'occurred_on' => now()->toDateString(), 'reason' => 'برداشت', 'status' => FundEntry::PENDING, 'requested_by' => $admin->id,
            ])->save()),
            'discount' => Discount::withoutGlobalScopes()->create([
                'complex_id' => $complex->id, 'unit_id' => $unit->id, 'amount' => 100,
                'period' => '1405-04', 'reason' => 'تخفیف',
            ]),
            'payment' => Payment::withoutGlobalScopes()->create([
                'complex_id' => $complex->id, 'unit_id' => $unit->id, 'user_id' => $resident->id,
                'amount' => 1000, 'method' => PaymentMethod::Receipt, 'status' => PaymentStatus::Pending,
                'receipt_path' => "receipts/{$slug}.jpg",
            ]),
            'refund' => tap(new Refund, fn (Refund $refund) => $refund->forceFill([
                'complex_id' => $complex->id, 'unit_id' => $unit->id, 'user_id' => $resident->id,
                'amount' => 1000, 'reason' => Refund::REASON_SURPLUS, 'status' => Refund::PENDING,
            ])->save()),
            // واگذاریِ بازِ مدیریتِ اصلی (۱۴/۱، پ۵) — دو طرفش در همان مجتمع
            'manager_transfer' => tap(new ManagerTransfer, fn (ManagerTransfer $t) => $t->forceFill([
                'complex_id' => $complex->id, 'from_user_id' => $admin->id, 'to_user_id' => $resident->id,
                'status' => ManagerTransfer::PENDING, 'pending_key' => (string) $complex->id, 'expires_at' => now()->addMinutes(30),
            ])->save()),
            'announcement' => tap(Announcement::withoutGlobalScopes()->create([
                'complex_id' => $complex->id, 'title' => 'اطلاعیه '.$slug, 'body' => 'متن',
                'audience' => 'all', 'is_active' => true, 'published_at' => now(), 'created_by' => $admin->id,
            ]), fn (Announcement $a) => $a->forceFill(['attachment_path' => "operations/{$slug}.jpg", 'attachment_name' => 'x.jpg'])->save()),
            /*
             * ⚠️ درخواستِ خدمات تا فاز ۲ اینجا نبود — و شش مسیرِ مدل‌بند
             * داشت که هیچ‌کدام تستِ بینامجتمعی نداشتند، از جمله دانلودِ
             * پیوست.
             */
            'serviceRequest' => ServiceRequest::withoutGlobalScopes()->create([
                'complex_id' => $complex->id, 'unit_id' => $unit->id, 'user_id' => $resident->id,
                'category' => 'facilities', 'priority' => 'normal', 'status' => 'new',
                'title' => 'خرابیِ آسانسور', 'description' => 'شرح',
                'attachment_path' => 'service-requests/x.jpg', 'attachment_name' => 'x.jpg',
            ]),
            // گفت‌وگوی خصوصیِ واحد با مدیریت (مرحلهٔ ۶ · فاز ۱۲)
            'conversation' => Conversation::withoutGlobalScopes()->create([
                'complex_id' => $complex->id, 'type' => 'unit', 'key' => 'unit:'.$unit->id, 'unit_id' => $unit->id,
            ]),
            // گروهِ مجتمع (۱۰/۹): «اطلاعاتِ گروه» فقط برای گروه است و رکوردِ خودی باید واقعاً پاسخ بدهد
            'group' => Conversation::withoutGlobalScopes()->create([
                'complex_id' => $complex->id, 'type' => 'channel', 'key' => 'channel', 'members_can_post' => true,
            ]),
            'message' => Message::withoutGlobalScopes()->create([
                'complex_id' => $complex->id, 'user_id' => $resident->id, 'body' => 'پیام',
                'author_name' => 'ساکن', 'author_role' => 'owner', 'unit_label' => '۱',
                // پیوستِ واقعی، وگرنه مسیرِ دانلود برای رکوردِ خودی هم ۴۰۴ می‌دهد و تست پوچ می‌شود
                'attachment_path' => "messenger/{$slug}.jpg", 'attachment_name' => 'x.jpg', 'attachment_kind' => 'image',
            ]),
        ];

        /*
         * پیام درونِ همان گفت‌وگو (فاز ۱۴): مسیرهای تودرتو پیام را فقط از
         * گفت‌وگوی خودش پیدا می‌کنند؛ بی‌این، مسیرِ خودی هم ۴۰۴ می‌داد و
         * ردیفِ حمله پوچ می‌شد.
         */
        $records['message']->update(['conversation_id' => $records['conversation']->id]);
        $records['report'] = MessageReport::withoutGlobalScopes()->create([
            'complex_id' => $complex->id, 'message_id' => $records['message']->id, 'user_id' => $resident->id,
        ]);

        return $records;
    }

    /**
     * آدرس با شناسه‌های رکورد. کلیدِ `conversation+message` یعنی دو شناسه به
     * ترتیب — مسیرِ تودرتو (فاز ۱۴).
     */
    private function uriFor(string $template, array $records, string $key): string
    {
        $ids = array_map(fn (string $k) => $records[$k]->id, explode('+', $key));

        return '/api/'.sprintf($template, ...$ids);
    }

    /**
     * درخواست از سوی مدیر مجتمع A، با شرایطی همانند تولید.
     *
     * TenantContext صفر می‌شود چون در تست، کانتینر بین درخواست‌ها زنده می‌ماند
     * و مقدارِ به‌جامانده از درخواست قبلی نتیجه را خوش‌بینانه می‌کند؛ در تولید
     * هر درخواست کانتینر تازه دارد.
     */
    private function asAdminOfA(string $method, string $uri, array $payload = [])
    {
        app(TenantContext::class)->set(null);

        return $this->actingAs($this->a['admin'])->json($method, $uri, $payload);
    }

    public static function crossTenantRoutes(): array
    {
        return [
            'ویرایش واحد' => ['PUT', 'units/%d', 'unit', [
                'unit_number' => '99', 'floor' => 1, 'area' => 100,
                'residents_count' => 1, 'coefficient' => 1, 'occupancy_status' => 'owner_occupied',
            ]],
            'حذف واحد' => ['DELETE', 'units/%d', 'unit', []],
            // «اطلاعاتِ واحد» (مرحلهٔ ۱۰ · فاز ۷)
            'خواندن اطلاعات واحد' => ['GET', 'units/%d/information', 'unit', []],
            'نوشتن اطلاعات واحد' => ['PUT', 'units/%d/information', 'unit', ['unit_type' => 'residential']],
            'تغییر وضعیت قانون شارژ' => ['PATCH', 'charge-rules/%d/toggle', 'rule', []],
            'حذف قانون شارژ' => ['DELETE', 'charge-rules/%d', 'rule', []],
            // ۱۴/۳: حذف جایش را به ابطال داد
            'ابطالِ هزینه' => ['POST', 'finance/expenses/%d/void', 'expense', ['reason' => 'حمله']],
            'ابطالِ درآمد' => ['POST', 'finance/incomes/%d/void', 'income', ['reason' => 'حمله']],
            'حذف تخفیف' => ['DELETE', 'discounts/%d', 'discount', []],
            'حذف اطلاعیه' => ['DELETE', 'announcements/%d', 'announcement', []],
            // ۱۴/۸: پیوست و حذفِ نمایشیِ اطلاعیه‌ی مجتمعِ دیگر
            'پیوستِ اطلاعیه‌ی مجتمعِ دیگر' => ['GET', 'announcements/%d/attachment', 'announcement', []],
            'افزودنِ پیوست به اطلاعیه‌ی مجتمعِ دیگر' => ['POST', 'announcements/%d/attachment', 'announcement', []],
            'حذفِ نمایشیِ اطلاعیه‌ی مجتمعِ دیگر' => ['POST', 'notifications/%d/hide', 'announcement', []],
            'ویرایش اطلاعیه' => ['PUT', 'announcements/%d', 'announcement', [
                'title' => 'ربوده شد', 'body' => 'متن', 'audience' => 'all',
            ]],
            'مخفی کردن پیام' => ['PATCH', 'messenger/%d/toggle-hide', 'message', []],
            'خواندن قبض' => ['GET', 'my-bills/%d', 'bill', []],
            'صفحه‌ی پرداخت قبض' => ['GET', 'pay/%d', 'bill', []],
            'دانلود رسید پرداخت' => ['GET', 'payments/%d/receipt', 'payment', []],
            'تایید پرداخت' => ['POST', 'payments/%d/approve', 'payment', []],
            'رد پرداخت' => ['POST', 'payments/%d/reject', 'payment', ['note' => 'x']],

            /* ── افزوده‌های فاز ۲: مسیرهایی که سیاهه لو داد ───────────── */

            'خواندنِ واحد' => ['GET', 'units/%d', 'unit', []],
            'ویرایشِ جزئیِ واحد' => ['PATCH', 'units/%d', 'unit', ['floor' => 9]],
            'انتقالِ مالکیتِ واحد' => ['POST', 'units/%d/transfer-ownership', 'unit', []],

            'خواندنِ درخواستِ خدمات' => ['GET', 'service-requests/%d', 'serviceRequest', []],
            // 🔴 دانلودِ پیوستِ درخواستِ مجتمعِ دیگر
            'پیوستِ درخواستِ خدمات' => ['GET', 'service-requests/%d/attachment', 'serviceRequest', []],
            'تغییرِ وضعیتِ درخواست' => ['PATCH', 'service-requests/%d/status', 'serviceRequest', ['status' => 'resolved']],
            'تغییرِ اولویتِ درخواست' => ['PATCH', 'service-requests/%d/priority', 'serviceRequest', ['priority' => 'urgent']],
            'ارجاعِ درخواست' => ['PATCH', 'service-requests/%d/assign', 'serviceRequest', []],
            'یادداشت روی درخواست' => ['POST', 'service-requests/%d/comments', 'serviceRequest', ['body' => 'متن']],

            /* ── چهار موردی که محافظِ پوششِ سیستمی لو داد ────────────────── */

            // 🔴 آپلودِ رسید روی قبضِ مجتمعِ دیگر
            'رسید روی قبضِ دیگری' => ['POST', 'pay/%d/receipt', 'bill', []],
            // 🔴 ثبتِ «بازپرداخت شد» برای طلبِ مجتمعِ دیگر (۲۰۲۶-۱۰-۳۱)
            'بازپرداختِ مجتمعِ دیگر' => ['POST', 'refunds/%d/paid', 'refund', ['reference' => 'TR-123']],
            // ۱۴/۲: جزئیات، ابطال و پیوستِ قبضِ مجتمعِ دیگر
            'جزئیاتِ قبضِ مجتمعِ دیگر' => ['GET', 'bills/%d', 'bill', []],
            'ابطالِ قبضِ مجتمعِ دیگر' => ['POST', 'bills/%d/void', 'bill', ['reason' => 'حمله']],
            'پیوست روی قبضِ مجتمعِ دیگر' => ['POST', 'bills/%d/attachment', 'bill', []],
            'دانلودِ پیوستِ قبضِ مجتمعِ دیگر' => ['GET', 'bills/%d/attachment', 'bill', []],
            'کدِ واگذاریِ مجتمعِ دیگر' => ['POST', 'manager-transfer/%d/code', 'manager_transfer', []],
            'تأییدِ واگذاریِ مجتمعِ دیگر' => ['POST', 'manager-transfer/%d/confirm', 'manager_transfer', ['code' => '123456']],
            'لغوِ واگذاریِ مجتمعِ دیگر' => ['DELETE', 'manager-transfer/%d', 'manager_transfer', []],
            'پیوستِ پیامِ مجتمعِ دیگر' => ['GET', 'messenger/%d/attachment', 'message', []],
            // پیام‌رسانِ گفت‌وگومحور (مرحلهٔ ۶ · فاز ۱۲)
            'خواندنِ گفت‌وگوی مجتمعِ دیگر' => ['GET', 'messenger/conversations/%d/messages', 'conversation', []],
            'نوشتن در گفت‌وگوی مجتمعِ دیگر' => ['POST', 'messenger/conversations/%d/messages', 'conversation', ['body' => 'نفوذ']],
            'رسیدِ خواندن در گفت‌وگوی مجتمعِ دیگر' => ['POST', 'messenger/conversations/%d/read', 'conversation', ['up_to' => 1]],
            // غنی‌سازیِ پیام‌رسان (مرحلهٔ ۶ · فاز ۱۴)
            'ویرایشِ پیامِ مجتمعِ دیگر' => ['PATCH', 'messenger/conversations/%d/messages/%d', 'conversation+message', ['body' => 'نفوذ']],
            'حذفِ پیامِ مجتمعِ دیگر' => ['DELETE', 'messenger/conversations/%d/messages/%d', 'conversation+message', []],
            'واکنش به پیامِ مجتمعِ دیگر' => ['POST', 'messenger/conversations/%d/messages/%d/reactions', 'conversation+message', ['emoji' => '👍']],
            'گزارشِ پیامِ مجتمعِ دیگر' => ['POST', 'messenger/conversations/%d/messages/%d/report', 'conversation+message', []],
            'سنجاق در گفت‌وگوی مجتمعِ دیگر' => ['POST', 'messenger/conversations/%d/pin', 'conversation', ['message_id' => null]],
            'جست‌وجو در گفت‌وگوی مجتمعِ دیگر' => ['GET', 'messenger/conversations/%d/search', 'conversation', []],
            // ۱۰/۹: اطلاعاتِ گروه و «فقط مدیریت بنویسد»
            'اطلاعاتِ گروهِ مجتمعِ دیگر' => ['GET', 'messenger/conversations/%d/info', 'group', []],
            'بستنِ گروهِ مجتمعِ دیگر' => ['POST', 'messenger/conversations/%d/posting', 'group', ['members_can_post' => false]],
            // ۱۰/۱۰: هدایت به گفت‌وگوی مجتمعِ دیگر و تعیینِ ناظر در آن
            'هدایت به گروهِ مجتمعِ دیگر' => ['POST', 'messenger/conversations/%d/forward', 'group', ['message_id' => 1]],
            'تعیینِ ناظر در گروهِ مجتمعِ دیگر' => ['POST', 'messenger/conversations/%d/moderators', 'group', ['user_id' => 1, 'moderator' => true]],
            'رسیدگی به گزارشِ مجتمعِ دیگر' => ['POST', 'messenger/reports/%d/resolve', 'report', ['resolution' => 'hidden']],
            'خواندنِ اطلاعیهٔ دیگری' => ['POST', 'notifications/%d/read', 'announcement', []],
            // ۱۴/۶: عملیاتِ مجتمعِ دیگر
            'پیوستِ سرویسِ مجتمعِ دیگر' => ['GET', 'services/%d/attachment', 'periodic_service', []],
            'جزئیاتِ سرویسِ مجتمعِ دیگر' => ['GET', 'services/%d/details', 'periodic_service', []],
            'ویرایشِ سرویسِ مجتمعِ دیگر' => ['POST', 'services/%d', 'periodic_service', ['title' => 'حمله', 'category' => 'other', 'repeat' => 'once', 'start_date' => '2031-01-01', 'start_time' => '09:00']],
            'وضعیتِ سرویسِ مجتمعِ دیگر' => ['POST', 'services/%d/status', 'periodic_service', ['status' => 'ended']],
            'پیوندِ هزینه به سرویسِ مجتمعِ دیگر' => ['POST', 'services/%d/expense', 'periodic_service', ['expense_id' => 1]],
            'امتیاز به سرویسِ مجتمعِ دیگر' => ['POST', 'services/%d/rate', 'periodic_service', ['score' => 1]],
            'ویرایشِ نگهبانِ مجتمعِ دیگر' => ['PUT', 'guards/%d', 'complex_guard', ['name' => 'حمله']],
            'غیرفعال‌کردنِ نگهبانِ مجتمعِ دیگر' => ['POST', 'guards/%d/active', 'complex_guard', ['active' => false]],
            'شیفت برای نگهبانِ مجتمعِ دیگر' => ['POST', 'guards/%d/shifts', 'complex_guard', ['from' => '2031-01-01', 'to' => '2031-01-01', 'start_time' => '08:00', 'end_time' => '16:00']],
            'تغییرِ شیفتِ مجتمعِ دیگر' => ['PUT', 'guard-shifts/%d', 'guard_shift', ['date' => '2031-01-01', 'start_time' => '08:00', 'end_time' => '16:00']],
            'لغوِ شیفتِ مجتمعِ دیگر' => ['POST', 'guard-shifts/%d/cancel', 'guard_shift', ['reason' => 'حمله']],
            'پیوستِ گزارشِ مجتمعِ دیگر' => ['GET', 'operation-reports/%d/attachment', 'operation_report', []],
            'پاسخ به گزارشِ مجتمعِ دیگر' => ['POST', 'operation-reports/%d/respond', 'operation_report', ['status' => 'resolved']],
            'رسیدگی به حادثه‌ی مجتمعِ دیگر' => ['PATCH', 'incidents/%d', 'incident', ['status' => 'resolved']],
            // ۱۴/۷: اسنادِ مجتمعِ دیگر
            'صورت‌جلسه‌ی مجتمعِ دیگر' => ['GET', 'meeting-minutes/%d', 'minute', []],
            'فایلِ صورت‌جلسه‌ی مجتمعِ دیگر' => ['GET', 'meeting-minutes/%d/versions/1/file', 'minute', []],
            'پیوستِ صورت‌جلسه‌ی مجتمعِ دیگر' => ['GET', 'meeting-minutes/%d/attachments/%d', 'minute+minute_attachment', []],
            'ویرایشِ صورت‌جلسه‌ی مجتمعِ دیگر' => ['POST', 'meeting-minutes/%d', 'minute', ['title' => 'حمله', 'held_on' => '2031-01-01', 'body' => 'متنِ حمله', 'visibility' => 'all', 'change_note' => 'حمله']],
            'انتشارِ صورت‌جلسه‌ی مجتمعِ دیگر' => ['POST', 'meeting-minutes/%d/publish', 'minute', []],
            'بایگانیِ صورت‌جلسه‌ی مجتمعِ دیگر' => ['POST', 'meeting-minutes/%d/archive', 'minute', []],
            'افزودنِ پیوست به صورت‌جلسه‌ی مجتمعِ دیگر' => ['POST', 'meeting-minutes/%d/attachments', 'minute', []],
            'پنهان‌کردنِ پیوستِ صورت‌جلسه‌ی مجتمعِ دیگر' => ['POST', 'meeting-minutes/%d/attachments/%d/hide', 'minute+minute_attachment', []],
            'قراردادِ مجتمعِ دیگر' => ['GET', 'contracts/%d', 'contract', []],
            'فایلِ قراردادِ مجتمعِ دیگر' => ['GET', 'contracts/%d/versions/1/file', 'contract', []],
            'پیوستِ قراردادِ مجتمعِ دیگر' => ['GET', 'contracts/%d/attachments/%d', 'contract+contract_attachment', []],
            'ویرایشِ قراردادِ مجتمعِ دیگر' => ['POST', 'contracts/%d', 'contract', ['title' => 'حمله', 'category' => 'other', 'starts_on' => '2031-01-01', 'visibility' => 'full']],
            'وضعیتِ قراردادِ مجتمعِ دیگر' => ['POST', 'contracts/%d/status', 'contract', ['status' => 'ended']],
            'پنهان‌کردنِ پیوستِ قراردادِ مجتمعِ دیگر' => ['POST', 'contracts/%d/attachments/%d/hide', 'contract+contract_attachment', []],
            'پنهان‌کردنِ پیوستِ حادثه‌ی مجتمعِ دیگر' => ['POST', 'incidents/%d/attachments/%d/hide', 'incident+attachment', []],
            // ۱۴/۵: مخاطبِ دفترچه‌ی تلفنِ مجتمعِ دیگر
            'ویرایشِ مخاطبِ مجتمعِ دیگر' => ['PUT', 'phone-book/contacts/%d', 'phone_book_contact', ['category' => 'other', 'title' => 'حمله', 'name' => 'حمله', 'phone' => '02100000000']],
            'غیرفعال‌کردنِ مخاطبِ مجتمعِ دیگر' => ['POST', 'phone-book/contacts/%d/deactivate', 'phone_book_contact', []],
            'فعال‌کردنِ مخاطبِ مجتمعِ دیگر' => ['POST', 'phone-book/contacts/%d/reactivate', 'phone_book_contact', []],
            // ۱۴/۳: تصمیم و برگشتِ ردیفِ صندوقِ مجتمعِ دیگر
            'تصمیم روی برداشتِ مجتمعِ دیگر' => ['POST', 'fund/entries/%d/decide', 'fund_entry', ['approve' => true]],
            'برگشتِ ردیفِ صندوقِ مجتمعِ دیگر' => ['POST', 'fund/entries/%d/reverse', 'fund_entry', ['reason' => 'حمله']],
        ];
    }

    #[DataProvider('crossTenantRoutes')]
    public function test_an_admin_cannot_touch_another_complexes_records(
        string $method,
        string $template,
        string $key,
        array $payload,
    ): void {
        $uri = $this->uriFor($template, $this->b, $key);

        $response = $this->asAdminOfA($method, $uri, $payload);

        $this->assertContains(
            $response->status(),
            [403, 404],
            "{$method} {$uri} باید رد شود ولی {$response->status()} برگرداند.",
        );
    }

    /**
     * 🔴 محافظِ ضدِ پوچی — بدونِ این، نیمی از ماتریسِ بالا بی‌معنا می‌شد.
     *
     * ─── چرا لازم است ──────────────────────────────────────────────────────
     * ⚠️ تستِ بینامجتمعی وضعیتِ [۴۰۳، ۴۰۴] را قبول می‌کند. ولی مسیری که
     * **اصلاً وجود نداشته باشد** هم ۴۰۴ می‌دهد.
     *
     * یعنی یک غلطِ تایپی در الگوی مسیر — یا مسیری که روزی حذف شود — تستِ
     * حمله را سبز نگه می‌دارد در حالی که هیچ حمله‌ای انجام نشده. محافظی که
     * با نبودِ مسیر سبز بماند، بدتر از نداشتنش است.
     *
     * پس همان مسیر روی رکوردِ **خودِ مجتمع A** زده می‌شود: هر چیزی مجاز است
     * جز ۴۰۴. اگر ۴۰۴ بدهد، یعنی مسیر وجود ندارد و ردیفِ متناظرِ ماتریس
     * چیزی را اثبات نمی‌کند.
     */
    #[DataProvider('crossTenantRoutes')]
    public function test_each_attacked_route_really_exists(
        string $method,
        string $template,
        string $key,
        array $payload,
    ): void {
        $uri = $this->uriFor($template, $this->a, $key);

        $response = $this->asAdminOfA($method, $uri, $payload);

        /*
         * ⚠️ `getStatusCode()` و نه `status()`.
         *
         * مسیرهای دانلود در حالتِ **موفق** پاسخِ جریانی (`StreamedResponse`)
         * برمی‌گردانند که متدِ `status()` ندارد. در اجرای فیلترشده این
         * دیده نمی‌شد و فقط در اجرای کاملِ مجموعه بیرون زد.
         */
        $this->assertNotSame(
            404,
            $response->getStatusCode(),
            "{$method} {$uri} روی رکوردِ خودِ مجتمع هم ۴۰۴ داد — یعنی این مسیر وجود ندارد "
            .'و ردیفِ متناظرش در ماتریسِ حمله پوچ است.',
        );
    }

    public function test_the_other_complexes_records_survive_intact(): void
    {
        // همه‌ی تلاش‌های بالا یک‌جا، بعد بررسی می‌کنیم چیزی از مجتمع B کم نشده
        foreach (self::crossTenantRoutes() as [$method, $template, $key, $payload]) {
            $this->asAdminOfA($method, $this->uriFor($template, $this->b, $key), $payload);
        }

        foreach (['unit', 'rule', 'expense', 'income', 'discount', 'announcement', 'message'] as $key) {
            $model = $this->b[$key];
            $this->assertNotNull(
                $model::withoutGlobalScopes()->find($model->id),
                "رکورد «{$key}» مجتمع B حذف شده است.",
            );
        }

        // 🔴 «حذفِ» پیام ردیف را نگه می‌دارد؛ پس خودِ متن و پرچمِ حذف سنجیده می‌شود (فاز ۱۴)
        $message = $this->b['message']->fresh();
        $this->assertSame('پیام', $message->body);
        $this->assertNull($message->deleted_at);
        $this->assertFalse((bool) $message->is_hidden, 'گزارشِ مجتمعِ B از مجتمعِ A رسیدگی شد.');

        // و واحد B هنوز شماره‌ی خودش را دارد (ویرایش نشده)
        $this->assertSame('1', $this->b['unit']->fresh()->unit_number);
    }

    public function test_an_admin_can_still_manage_their_own_complex(): void
    {
        // جداسازی نباید کار عادی را هم ببندد
        $this->asAdminOfA('PUT', '/api/units/'.$this->a['unit']->id, [
            'unit_number' => '77', 'floor' => 2, 'area' => 120,
            'residents_count' => 3, 'coefficient' => 1, 'occupancy_status' => 'owner_occupied',
        ])->assertOk();

        $this->assertSame('77', $this->a['unit']->fresh()->unit_number);

        $this->asAdminOfA('DELETE', '/api/announcements/'.$this->a['announcement']->id)->assertOk();
        $this->asAdminOfA('PATCH', '/api/charge-rules/'.$this->a['rule']->id.'/toggle')->assertOk();
    }

    public function test_a_super_admin_scoped_to_one_complex_cannot_reach_another(): void
    {
        $superAdmin = User::create([
            'name' => 'ادمین کل', 'phone' => '09173330001',
            'role' => UserRole::SuperAdmin, 'password' => Hash::make('secret123'), 'is_active' => true,
        ]);

        app(TenantContext::class)->set(null);

        // ادمین کل مجتمع A را انتخاب می‌کند
        $this->actingAs($superAdmin)
            ->postJson('/api/system/complexes/'.$this->a['complex']->id.'/select')
            ->assertOk();

        app(TenantContext::class)->set(null);

        // پس تا وقتی A انتخاب است، واحد B را نمی‌بیند
        $this->actingAs($superAdmin)
            ->deleteJson('/api/units/'.$this->b['unit']->id)
            ->assertNotFound();

        $this->assertNotNull(Unit::withoutGlobalScopes()->find($this->b['unit']->id));
    }

    public function test_the_complex_middleware_runs_before_route_model_binding(): void
    {
        /*
         * نگهبانِ خودِ اصلاح: اگر روزی ترتیب اولویت میدل‌ورها به‌هم بخورد،
         * بایندینگ دوباره پیش از تعیین مجتمع اجرا می‌شود و همه‌ی تست‌های بالا
         * می‌شکنند بی‌آنکه علتش روشن باشد. این تست علت را مستقیم می‌گوید.
         */
        $kernel = app(Kernel::class);
        $property = (new \ReflectionClass($kernel))->getProperty('middlewarePriority');
        $property->setAccessible(true);
        $priority = $property->getValue($kernel);

        $complexAt = array_search(SetCurrentComplex::class, $priority, true);
        $bindingsAt = array_search(SubstituteBindings::class, $priority, true);

        $this->assertNotFalse($complexAt, 'SetCurrentComplex در فهرست اولویت نیست.');
        $this->assertNotFalse($bindingsAt, 'SubstituteBindings در فهرست اولویت نیست.');
        $this->assertLessThan(
            $bindingsAt,
            $complexAt,
            'SetCurrentComplex باید پیش از SubstituteBindings اجرا شود، وگرنه بایندینگ بدون فیلتر مجتمع انجام می‌شود.',
        );
    }
}
