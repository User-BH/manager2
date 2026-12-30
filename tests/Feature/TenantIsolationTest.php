<?php

namespace Tests\Feature;

use App\Enums\OccupancyStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PlanTier;
use App\Enums\UserRole;
use App\Http\Middleware\SetCurrentComplex;
use App\Models\AdBooking;
use App\Models\AdPayment;
use App\Models\AdSpace;
use App\Models\Amenity;
use App\Models\AmenityBooking;
use App\Models\Announcement;
use App\Models\BillFile;
use App\Models\Complex;
use App\Models\ComplexFile;
use App\Models\ComplexGuard;
use App\Models\Conversation;
use App\Models\DocumentFolder;
use App\Models\Expense;
use App\Models\GeneratedDocument;
use App\Models\GuardPerson;
use App\Models\Incident;
use App\Models\IncidentAttachment;
use App\Models\Income;
use App\Models\Message;
use App\Models\MessageReport;
use App\Models\OperationReport;
use App\Models\Payment;
use App\Models\PaymentFile;
use App\Models\PeriodicService;
use App\Models\PhoneBookContact;
use App\Models\Refund;
use App\Models\RuleEntry;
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
use Tests\Concerns\IssuesBills;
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
    use IssuesBills, RefreshDatabase;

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
        $complex = Complex::create(['type' => 'commercial',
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
        Storage::disk(PrivateFiles::name())->put("receipts/{$slug}-2.jpg", 'x');
        Storage::disk(PrivateFiles::name())->put("messenger/{$slug}.jpg", 'x');
        // سندِ قبض (۱۴/۲) — تا مسیرِ دانلودِ پیوست روی رکوردِ خودی واقعاً پاسخ دهد
        Storage::disk(PrivateFiles::name())->put("bills/{$slug}.jpg", 'x');
        Storage::disk(PrivateFiles::name())->put("operations/{$slug}.jpg", 'x');

        $file = fn (string $owner, int $id): ComplexFile => tap(new ComplexFile, fn (ComplexFile $f) => $f->forceFill([
            'complex_id' => $complex->id, 'owner_type' => $owner, 'owner_id' => $id, 'kind' => 'image', 'path' => "operations/{$slug}.jpg", 'name' => 'x.jpg', 'size' => 1,
        ])->save());

        $records = [
            'complex' => $complex,
            'admin' => $admin,
            'resident' => $resident,
            'unit' => $unit,
            'bill' => $bill = $this->issueBill($complex, ['total_amount' => 500000, 'period' => '1405-04']),
            'batch' => $bill->batch()->withoutGlobalScopes()->firstOrFail(),
            'bill_file' => tap(new BillFile, fn (BillFile $f) => $f->forceFill([
                'complex_id' => $complex->id, 'batch_id' => $bill->batch_id, 'path' => "bills/{$slug}.jpg", 'name' => 'bill.jpg',
            ])->save()),
            'expense' => Expense::withoutGlobalScopes()->create([
                'complex_id' => $complex->id, 'title' => 'هزینه', 'amount' => 1000, 'category' => 'owner',
                'period' => '1405-04', 'spend_date' => now(),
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
            'guard_person' => tap(new GuardPerson, fn (GuardPerson $p) => $p->forceFill([
                'complex_id' => $complex->id, 'complex_guard_id' => $guard->id, 'name' => 'نگهبان', 'phone' => '09120001111', 'photo_path' => "operations/{$slug}.jpg",
            ])->save()),
            'operation_report' => tap(new OperationReport, fn (OperationReport $r) => $r->forceFill([
                'complex_id' => $complex->id, 'user_id' => $resident->id, 'subject_type' => 'guard', 'topic' => 'موضوع', 'body' => 'شرح', 'occurred_on' => '2031-01-01',
                'status' => 'new', 'attachment_path' => "operations/{$slug}.jpg", 'attachment_name' => 'x.jpg',
            ])->save()),
            'incident' => $incident = tap(new Incident, fn (Incident $i) => $i->forceFill([
                'complex_id' => $complex->id, 'reporter_id' => $resident->id, 'title' => 'حادثه', 'category' => 'other', 'description' => 'شرح', 'occurred_on' => '2031-01-01',
                'severity' => 'normal', 'status' => 'registered', 'visibility' => 'managers',
            ])->save()),
            // قراردادها و فضاهای تبلیغاتی (۱۶/۱۱)
            'folder' => $folder = tap(new DocumentFolder, fn (DocumentFolder $d) => $d->forceFill(['complex_id' => $complex->id, 'shelf' => 'contract', 'owner_id' => $resident->id, 'name' => 'پوشه'])->save()),
            'contract_file' => tap($file('contract', $resident->id), fn (ComplexFile $f) => $f->forceFill(['folder_id' => $folder->id])->save()),
            'ad_space' => $space = tap(new AdSpace(['name' => 'بیلبورد', 'is_active' => true]), fn (AdSpace $a) => $a->forceFill(['complex_id' => $complex->id])->save()),
            'ad_booking' => $adBooking = tap(new AdBooking(['brand' => 'برند', 'contact_phone' => '02100000009', 'starts_on' => '2031-01-01', 'ends_on' => '2031-02-01']), fn (AdBooking $b) => $b->forceFill(['complex_id' => $complex->id, 'ad_space_id' => $space->id])->save()),
            'ad_payment' => tap(new AdPayment(['amount_rial' => 10000, 'paid_on' => '2026-01-01']), fn (AdPayment $p) => $p->forceFill(['complex_id' => $complex->id, 'ad_booking_id' => $adBooking->id])->save()),
            'ad_file' => $file('ad_space', $space->id),
            'attachment' => IncidentAttachment::create(['incident_id' => $incident->id, 'attachment_path' => "operations/{$slug}.jpg", 'attachment_name' => 'x.jpg']),
            // مخاطبِ غیرِ عضوِ دفترچه‌ی تلفن (۱۴/۵)
            'phone_book_contact' => tap(new PhoneBookContact, fn (PhoneBookContact $c) => $c->forceFill([
                'complex_id' => $complex->id, 'category' => 'guard', 'name' => 'نگهبان', 'phone' => '02100000001',
            ])->save()),
            'payment' => $payment = Payment::withoutGlobalScopes()->create([
                'complex_id' => $complex->id, 'unit_id' => $unit->id, 'user_id' => $resident->id,
                'amount' => 1000, 'method' => PaymentMethod::Receipt, 'status' => PaymentStatus::Pending,
                'receipt_path' => "receipts/{$slug}.jpg",
            ]),
            'payment_file' => tap(new PaymentFile, fn (PaymentFile $f) => $f->forceFill([
                'complex_id' => $complex->id, 'payment_id' => $payment->id, 'path' => "receipts/{$slug}-2.jpg", 'name' => 'r.jpg',
            ])->save()),
            'refund' => tap(new Refund, fn (Refund $refund) => $refund->forceFill([
                'complex_id' => $complex->id, 'unit_id' => $unit->id, 'user_id' => $resident->id,
                'amount' => 1000, 'reason' => Refund::REASON_SURPLUS, 'status' => Refund::PENDING,
            ])->save()),
            'document' => GeneratedDocument::withoutGlobalScopes()->create(['complex_id' => $complex->id, 'user_id' => $admin->id, 'type' => 'bills', 'title' => 'سند', 'status' => 'ready', 'path' => "documents/{$slug}.pdf"]),
            'announcement' => tap(Announcement::withoutGlobalScopes()->create([
                'complex_id' => $complex->id, 'title' => 'اطلاعیه '.$slug, 'body' => 'متن',
                'audience' => 'all', 'is_active' => true, 'published_at' => now(), 'created_by' => $admin->id,
            ]), fn (Announcement $a) => tap(new ComplexFile, fn (ComplexFile $f) => $f->forceFill([
                'complex_id' => $complex->id, 'owner_type' => ComplexFile::ANNOUNCEMENT, 'owner_id' => $a->id, 'kind' => 'image', 'path' => "operations/{$slug}-a.jpg", 'name' => 'x.jpg', 'size' => 1,
            ])->save())),
            'announcement_file' => ComplexFile::query()->where('complex_id', $complex->id)->where('owner_type', ComplexFile::ANNOUNCEMENT)->sole(),
            // ۱۶/۱۰: شکایت، آیین‌نامه و مشاع
            'complaint' => $complaint = tap(new Incident, fn (Incident $i) => $i->forceFill([
                'complex_id' => $complex->id, 'kind' => 'complaint', 'reporter_id' => $resident->id, 'title' => 'شکایت', 'category' => 'noise', 'description' => 'شرح', 'occurred_on' => '2031-01-01',
                'severity' => 'normal', 'status' => 'registered', 'visibility' => 'managers',
            ])->save()),
            'complaint_file' => IncidentAttachment::create(['incident_id' => $complaint->id, 'attachment_path' => "operations/{$slug}.jpg", 'attachment_name' => 'x.jpg']),
            'rule' => $rule = tap(new RuleEntry, fn (RuleEntry $r) => $r->forceFill(['complex_id' => $complex->id, 'kind' => 'rule', 'title' => 'سکوت', 'body' => 'بعد از ۲۲'])->save()),
            'rule_file' => $file('rule', $rule->id),
            'amenity' => $amenity = tap(new Amenity(['name' => 'سالن', 'kind' => 'gym', 'schedule' => [0 => ['from' => '08:00', 'to' => '20:00']], 'slot_minutes' => 60, 'capacity' => 1, 'slots_per_day' => 1, 'advance_days' => 14, 'is_active' => true]), fn (Amenity $a) => $a->forceFill(['complex_id' => $complex->id])->save()),
            'amenity_file' => $file('amenity', $amenity->id),
            'booking' => tap(new AmenityBooking, fn (AmenityBooking $b) => $b->forceFill([
                'complex_id' => $complex->id, 'amenity_id' => $amenity->id, 'user_id' => $resident->id, 'starts_at' => '2031-01-02 08:00:00', 'ends_at' => '2031-01-02 09:00:00', 'status' => 'booked', 'seat_key' => $slug.':1',
            ])->save()),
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
            // هزینه و درآمد (۱۶/۹)
            'ویرایش هزینه' => ['PUT', 'ledger/expenses/%d', 'expense', ['title' => 'حمله', 'amount' => 1, 'type' => 'tax', 'date' => now()->toDateString()]],
            'حذف هزینه' => ['DELETE', 'ledger/expenses/%d', 'expense', ['reason' => 'حمله']],
            'ویرایش درآمد' => ['PUT', 'ledger/incomes/%d', 'income', ['title' => 'حمله', 'amount' => 1, 'type' => 'other', 'type_note' => 'حمله', 'date' => now()->toDateString()]],
            'حذف درآمد' => ['DELETE', 'ledger/incomes/%d', 'income', ['reason' => 'حمله']],
            // اجاره‌بها (۱۶/۹)
            'تعیین اجاره‌ی واحد مجتمع دیگر' => ['PUT', 'rents/units/%d', 'unit', ['amount_rial' => 100000]],
            'اصلاح اجاره‌ی مجتمع دیگر' => ['PUT', 'rents/batches/%d', 'batch', ['payer' => 'tenant', 'due_date' => '2099-01-01', 'amounts' => [1 => 5000]]],
            'حذف اطلاعیه' => ['DELETE', 'announcements/%d', 'announcement', []],
            // ۱۴/۸: پیوست و حذفِ نمایشیِ اطلاعیه‌ی مجتمعِ دیگر
            'حذف سند خروجی مجتمع دیگر' => ['DELETE', 'documents/%d', 'document', []],
            'پیوست اطلاعیه‌ی مجتمع دیگر' => ['GET', 'announcements/files/%d', 'announcement_file', []],
            'حذف پیوست اطلاعیه‌ی مجتمع دیگر' => ['DELETE', 'announcements/files/%d', 'announcement_file', []],
            'فرم اطلاعیه‌ی مجتمع دیگر' => ['GET', 'announcements/%d', 'announcement', []],
            'افزودن پیوست به اطلاعیه‌ی مجتمع دیگر' => ['POST', 'announcements/%d/files', 'announcement', []],
            'حذف نمایشی اطلاعیه‌ی مجتمع دیگر' => ['POST', 'notifications/%d/hide', 'announcement', []],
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

            'خواندن واحد' => ['GET', 'units/%d', 'unit', []],
            'ویرایش جزئی واحد' => ['PATCH', 'units/%d', 'unit', ['floor' => 9]],
            'انتقال مالکیت واحد' => ['POST', 'units/%d/transfer-ownership', 'unit', []],

            // ۱۶/۱۰: خسارت، شکایت، آیین‌نامه و مشاعِ مجتمعِ دیگر
            'خسارت مجتمع دیگر' => ['GET', 'incidents/%d', 'incident', []],
            'پیوست خسارت مجتمع دیگر' => ['GET', 'incidents/%d/attachments/%d', 'incident+attachment', []],
            'پیام در خسارت مجتمع دیگر' => ['POST', 'incidents/%d/messages', 'incident', ['body' => 'نفوذ']],
            'شکایت مجتمع دیگر' => ['GET', 'complaints/%d', 'complaint', []],
            'پیوست شکایت مجتمع دیگر' => ['GET', 'complaints/%d/attachments/%d', 'complaint+complaint_file', []],
            'پیام در شکایت مجتمع دیگر' => ['POST', 'complaints/%d/messages', 'complaint', ['body' => 'نفوذ']],
            'رسیدگی به شکایت مجتمع دیگر' => ['PATCH', 'complaints/%d', 'complaint', ['status' => 'resolved']],
            'پنهان‌کردن پیوست شکایت مجتمع دیگر' => ['POST', 'complaints/%d/attachments/%d/hide', 'complaint+complaint_file', []],
            'ویرایش قانون مجتمع دیگر' => ['PUT', 'rules/%d', 'rule', ['kind' => 'rule', 'title' => 'حمله', 'body' => 'حمله']],
            'فایل آیین‌نامه‌ی مجتمع دیگر' => ['GET', 'rules/files/%d', 'rule_file', []],
            'حذف فایل آیین‌نامه‌ی مجتمع دیگر' => ['DELETE', 'rules/files/%d', 'rule_file', []],
            'حذف قانون مجتمع دیگر' => ['DELETE', 'rules/%d', 'rule', []],
            'مشاع مجتمع دیگر' => ['GET', 'amenities/%d', 'amenity', []],
            'رزروکننده‌های مشاع مجتمع دیگر' => ['GET', 'amenities/%d/bookings', 'amenity', []],
            'رزرو مشاع مجتمع دیگر' => ['POST', 'amenities/%d/bookings', 'amenity', ['date' => '2031-01-05', 'time' => '08:00']],
            'لغو رزرو مجتمع دیگر' => ['POST', 'amenities/bookings/%d/cancel', 'booking', ['reason' => 'حمله']],
            'فایل مشاع مجتمع دیگر' => ['GET', 'amenities/files/%d', 'amenity_file', []],
            'حذف فایل مشاع مجتمع دیگر' => ['DELETE', 'amenities/files/%d', 'amenity_file', []],
            'حذف مشاع مجتمع دیگر' => ['DELETE', 'amenities/%d', 'amenity', []],

            /* ── چهار موردی که محافظِ پوششِ سیستمی لو داد ────────────────── */

            // 🔴 آپلودِ رسید روی قبضِ مجتمعِ دیگر
            'رسید روی قبض دیگری' => ['POST', 'pay/%d/receipt', 'bill', []],
            // 🔴 ثبتِ «بازپرداخت شد» برای طلبِ مجتمعِ دیگر (۲۰۲۶-۱۰-۳۱)
            'بازپرداخت مجتمع دیگر' => ['POST', 'refunds/%d/paid', 'refund', ['reference' => 'TR-123']],
            // ۱۴/۲: جزئیات، ابطال و پیوستِ قبضِ مجتمعِ دیگر
            'جزئیات قبض مجتمع دیگر' => ['GET', 'bills/%d', 'bill', []],
            'ابطال قبض مجتمع دیگر' => ['POST', 'bills/%d/void', 'bill', ['reason' => 'حمله']],
            'قبض صادرشده‌ی مجتمع دیگر' => ['GET', 'bill-batches/%d', 'batch', []],
            'ویرایش قبض مجتمع دیگر' => ['POST', 'bill-batches/%d', 'batch', ['type' => 'charge', 'total_amount' => 5000, 'split_method' => 'equal', 'all_units' => 1, 'payer' => 'tenant', 'due_date' => '2099-01-01']],
            'حذف قبض مجتمع دیگر' => ['DELETE', 'bill-batches/%d', 'batch', ['reason' => 'حمله']],
            'پرداخت‌نکرده‌های قبض مجتمع دیگر' => ['GET', 'bill-batches/%d/bills', 'batch', []],
            'حذف فایل قبض مجتمع دیگر' => ['DELETE', 'bill-files/%d', 'bill_file', []],
            'رسید پرداخت خودم با شناسه‌ی مجتمع دیگر' => ['GET', 'my-payments/%d/receipt', 'payment', []],
            'فایل قبض مجتمع دیگر' => ['GET', 'bill-files/%d', 'bill_file', []],
            'فایل رسید مجتمع دیگر' => ['GET', 'payment-files/%d', 'payment_file', []],
            'پیوست پیام مجتمع دیگر' => ['GET', 'messenger/%d/attachment', 'message', []],
            // پیام‌رسانِ گفت‌وگومحور (مرحلهٔ ۶ · فاز ۱۲)
            'خواندن گفت‌وگوی مجتمع دیگر' => ['GET', 'messenger/conversations/%d/messages', 'conversation', []],
            'نوشتن در گفت‌وگوی مجتمع دیگر' => ['POST', 'messenger/conversations/%d/messages', 'conversation', ['body' => 'نفوذ']],
            'رسید خواندن در گفت‌وگوی مجتمع دیگر' => ['POST', 'messenger/conversations/%d/read', 'conversation', ['up_to' => 1]],
            // غنی‌سازیِ پیام‌رسان (مرحلهٔ ۶ · فاز ۱۴)
            'ویرایش پیام مجتمع دیگر' => ['PATCH', 'messenger/conversations/%d/messages/%d', 'conversation+message', ['body' => 'نفوذ']],
            'حذف پیام مجتمع دیگر' => ['DELETE', 'messenger/conversations/%d/messages/%d', 'conversation+message', []],
            'واکنش به پیام مجتمع دیگر' => ['POST', 'messenger/conversations/%d/messages/%d/reactions', 'conversation+message', ['emoji' => '👍']],
            'گزارش پیام مجتمع دیگر' => ['POST', 'messenger/conversations/%d/messages/%d/report', 'conversation+message', []],
            'گفت‌وگوی خصوصی از روی پیام مجتمع دیگر' => ['POST', 'messenger/conversations/%d/messages/%d/private', 'conversation+message', []],
            'حذف چند پیام مجتمع دیگر' => ['POST', 'messenger/conversations/%d/messages/delete', 'conversation', ['message_ids' => [1]]],
            'پاک کردن تاریخچه‌ی مجتمع دیگر' => ['DELETE', 'messenger/conversations/%d/messages', 'conversation', []],
            'حذف گروه مجتمع دیگر' => ['DELETE', 'messenger/conversations/%d', 'group', []],
            'سنجاق گفت‌وگوی مجتمع دیگر بالای فهرست' => ['POST', 'messenger/conversations/%d/top', 'conversation', ['pinned' => true]],
            'سنجاق در گفت‌وگوی مجتمع دیگر' => ['POST', 'messenger/conversations/%d/pin', 'conversation', ['message_id' => null]],
            'جست‌وجو در گفت‌وگوی مجتمع دیگر' => ['GET', 'messenger/conversations/%d/search', 'conversation', []],
            // ۱۰/۹: اطلاعاتِ گروه و «فقط مدیریت بنویسد»
            'اطلاعات گروه مجتمع دیگر' => ['GET', 'messenger/conversations/%d/info', 'group', []],
            'بستن گروه مجتمع دیگر' => ['POST', 'messenger/conversations/%d/posting', 'group', ['members_can_post' => false]],
            // ۱۰/۱۰: هدایت به گفت‌وگوی مجتمعِ دیگر و تعیینِ ناظر در آن
            'هدایت به گروه مجتمع دیگر' => ['POST', 'messenger/conversations/%d/forward', 'group', ['message_id' => 1]],
            'تعیین ناظر در گروه مجتمع دیگر' => ['POST', 'messenger/conversations/%d/moderators', 'group', ['user_id' => 1, 'moderator' => true]],
            'رسیدگی به گزارش مجتمع دیگر' => ['POST', 'messenger/reports/%d/resolve', 'report', ['resolution' => 'hidden']],
            'خواندن اطلاعیهٔ دیگری' => ['POST', 'notifications/%d/read', 'announcement', []],
            // ۱۴/۶: عملیاتِ مجتمعِ دیگر
            'پیوست سرویس مجتمع دیگر' => ['GET', 'services/%d/attachment', 'periodic_service', []],
            'جزئیات سرویس مجتمع دیگر' => ['GET', 'services/%d/details', 'periodic_service', []],
            'ویرایش سرویس مجتمع دیگر' => ['POST', 'services/%d', 'periodic_service', ['title' => 'حمله', 'category' => 'other', 'repeat' => 'once', 'start_date' => '2031-01-01', 'start_time' => '09:00']],
            'وضعیت سرویس مجتمع دیگر' => ['POST', 'services/%d/status', 'periodic_service', ['status' => 'ended']],
            'امتیاز به سرویس مجتمع دیگر' => ['POST', 'services/%d/rate', 'periodic_service', ['score' => 1]],
            'حذف سرویس مجتمع دیگر' => ['DELETE', 'services/%d', 'periodic_service', []],
            'حذف نگهبان مجتمع دیگر' => ['DELETE', 'guards/%d', 'complex_guard', []],
            'جزئیات نگهبان مجتمع دیگر' => ['GET', 'guards/%d/details', 'complex_guard', []],
            'تصویر نگهبان مجتمع دیگر' => ['GET', 'guard-people/%d/photo', 'guard_person', []],
            'امتیاز به نگهبان مجتمع دیگر' => ['POST', 'guards/%d/rate', 'complex_guard', ['score' => 1]],
            'ویرایش نگهبان مجتمع دیگر' => ['POST', 'guards/%d', 'complex_guard', ['name' => 'حمله']],
            'غیرفعال‌کردن نگهبان مجتمع دیگر' => ['POST', 'guards/%d/active', 'complex_guard', ['active' => false]],
            'پیوست گزارش مجتمع دیگر' => ['GET', 'operation-reports/%d/attachment', 'operation_report', []],
            'پاسخ به گزارش مجتمع دیگر' => ['POST', 'operation-reports/%d/respond', 'operation_report', ['status' => 'resolved']],
            'رسیدگی به حادثه‌ی مجتمع دیگر' => ['PATCH', 'incidents/%d', 'incident', ['status' => 'resolved']],
            // ۱۶/۱۱: قرارداد و فضای تبلیغاتیِ مجتمعِ دیگر
            'قرارداد شخص مجتمع دیگر' => ['GET', 'v1/contracts/people/%d', 'resident', []],
            'مبالغ قرارداد مجتمع دیگر' => ['PUT', 'v1/contracts/people/%d/terms', 'resident', ['rent_rial' => 100000]],
            'پوشه‌های شخص مجتمع دیگر' => ['GET', 'v1/contracts/shelves/person-%d', 'resident', []],
            'ساخت پوشه در مجتمع دیگر' => ['POST', 'v1/contracts/shelves/person-%d/folders', 'resident', ['name' => 'حمله']],
            'تغییر نام پوشه‌ی مجتمع دیگر' => ['PUT', 'v1/contracts/shelves/person-%d/folders/%d', 'resident+folder', ['name' => 'حمله']],
            'فایل قرارداد مجتمع دیگر' => ['GET', 'v1/contracts/shelves/person-%d/files/%d', 'resident+contract_file', []],
            'توضیح فایل مجتمع دیگر' => ['PUT', 'v1/contracts/shelves/person-%d/files/%d', 'resident+contract_file', ['description' => 'حمله']],
            'حذف فایل قرارداد مجتمع دیگر' => ['DELETE', 'v1/contracts/shelves/person-%d/files/%d', 'resident+contract_file', []],
            'حذف پوشه‌ی مجتمع دیگر' => ['DELETE', 'v1/contracts/shelves/person-%d/folders/%d', 'resident+folder', []],
            'فضای تبلیغاتی مجتمع دیگر' => ['GET', 'v1/ad-spaces/%d', 'ad_space', []],
            'ویرایش فضای تبلیغاتی مجتمع دیگر' => ['PUT', 'v1/ad-spaces/%d', 'ad_space', ['name' => 'حمله', 'is_active' => false]],
            'رزرو فضای تبلیغاتی مجتمع دیگر' => ['POST', 'v1/ad-spaces/%d/bookings', 'ad_space', ['brand' => 'حمله', 'contact_phone' => '02100000001', 'starts_on' => '2032-01-01', 'ends_on' => '2032-01-02']],
            'ویرایش رزرو تبلیغ مجتمع دیگر' => ['PUT', 'v1/ad-spaces/bookings/%d', 'ad_booking', ['brand' => 'حمله', 'contact_phone' => '02100000001', 'starts_on' => '2031-01-01', 'ends_on' => '2031-01-02']],
            'لغو رزرو تبلیغ مجتمع دیگر' => ['POST', 'v1/ad-spaces/bookings/%d/cancel', 'ad_booking', ['reason' => 'حمله']],
            'دریافتی قرارداد تبلیغ مجتمع دیگر' => ['POST', 'v1/ad-spaces/bookings/%d/payments', 'ad_booking', ['amount_rial' => 10000, 'paid_on' => '2026-01-01']],
            'باطل کردن دریافتی مجتمع دیگر' => ['POST', 'v1/ad-spaces/payments/%d/void', 'ad_payment', ['reason' => 'حمله']],
            'فایل تبلیغ مجتمع دیگر' => ['GET', 'v1/ad-spaces/files/%d', 'ad_file', []],
            'حذف فایل تبلیغ مجتمع دیگر' => ['DELETE', 'v1/ad-spaces/files/%d', 'ad_file', []],
            'حذف فضای تبلیغاتی مجتمع دیگر' => ['DELETE', 'v1/ad-spaces/%d', 'ad_space', []],
            'پنهان‌کردن پیوست حادثه‌ی مجتمع دیگر' => ['POST', 'incidents/%d/attachments/%d/hide', 'incident+attachment', []],
            // ۱۴/۵: مخاطبِ دفترچه‌ی تلفنِ مجتمعِ دیگر
            'ویرایش مخاطب مجتمع دیگر' => ['PUT', 'phone-book/contacts/%d', 'phone_book_contact', ['category' => 'other', 'title' => 'حمله', 'name' => 'حمله', 'phone' => '02100000000']],
            'غیرفعال‌کردن مخاطب مجتمع دیگر' => ['POST', 'phone-book/contacts/%d/deactivate', 'phone_book_contact', []],
            // ۱۴/۳: تصمیم و برگشتِ ردیفِ صندوقِ مجتمعِ دیگر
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
            "{$method} {$uri} روی رکورد خود مجتمع هم ۴۰۴ داد — یعنی این مسیر وجود ندارد "
            .'و ردیف متناظرش در ماتریس حمله پوچ است.',
        );
    }

    public function test_the_other_complexes_records_survive_intact(): void
    {
        // همه‌ی تلاش‌های بالا یک‌جا، بعد بررسی می‌کنیم چیزی از مجتمع B کم نشده
        foreach (self::crossTenantRoutes() as [$method, $template, $key, $payload]) {
            $this->asAdminOfA($method, $this->uriFor($template, $this->b, $key), $payload);
        }

        foreach (['unit', 'expense', 'income', 'batch', 'bill_file', 'announcement', 'message', 'complaint', 'rule', 'amenity', 'booking'] as $key) {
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
        $this->assertFalse((bool) $message->is_hidden, 'گزارش مجتمع B از مجتمع A رسیدگی شد.');

        // ۱۶/۱۰: حذفِ نمایشی هم نشده
        $this->assertNull($this->b['rule']->fresh()->removed_at);
        $this->assertNull($this->b['amenity']->fresh()->removed_at);
        $this->assertSame('booked', $this->b['booking']->fresh()->status);
        // ۱۶/۱۱
        foreach (['folder', 'contract_file', 'ad_space', 'ad_file'] as $key) {
            $this->assertNull($this->b[$key]->fresh()->removed_at);
        }
        $this->assertSame(['برند', null], [$this->b['ad_booking']->fresh()->brand, $this->b['ad_booking']->fresh()->cancelled_at]);
        $this->assertSame('registered', $this->b['complaint']->fresh()->status->value);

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
        $this->asAdminOfA('GET', '/api/bill-batches/'.$this->a['batch']->id)->assertOk();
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
            'SetCurrentComplex باید قبل از SubstituteBindings اجرا شود، وگرنه بایندینگ بدون فیلتر مجتمع انجام می‌شود.',
        );
    }
}
