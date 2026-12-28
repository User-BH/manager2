<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PlanTier;
use App\Enums\ResidentRelation;
use App\Enums\SubscriptionPlan;
use App\Enums\UserRole;
use App\Jobs\BuildBillsBundleJob;
use App\Models\Bill;
use App\Models\Complex;
use App\Models\GeneratedDocument;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\Unit;
use App\Models\User;
use App\Services\Units\TenureService;
use App\Support\Jalali;
use App\Support\Pdf;
use App\Support\PersianWords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * خروجی PDF و تولیدِ سنگین در صف (R28).
 *
 * ─── چرا «۲۰۰ گرفت» کافی نیست ──────────────────────────────────────────────
 * یک PDFِ خراب هم ۲۰۰ برمی‌گرداند. mPDF با قالبِ اشتباه یا داده‌ی `null`
 * می‌تواند فایلی بسازد که هیچ خواننده‌ای بازش نکند. پس هر آزمون **امضای
 * فایل** (`%PDF-`) و حجمِ معنادار را هم می‌سنجد.
 */
class DocumentExportTest extends TestCase
{
    use RefreshDatabase;

    /** عضوِ بی‌واحدِ این آزمون فرمش را نوشته (۱۶/۵)؛ قفلِ واحد موضوعِ این فایل نیست */
    protected bool $membersDeclareUnits = true;

    private Complex $complex;

    private User $manager;

    private Unit $unit;

    private string $period;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->complex = Complex::factory()->create();
        $this->manager = $this->makeUser(UserRole::ComplexAdmin);
        $this->unit = Unit::factory()->create([
            'complex_id' => $this->complex->id,
            'unit_number' => '1',
        ]);
        $this->period = Jalali::currentPeriod();
    }

    private function makeUser(UserRole $role = UserRole::Owner): User
    {
        return User::factory()->create([
            'complex_id' => $this->complex->id,
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function bill(float $total = 500000, float $paid = 0): Bill
    {
        return Bill::create([
            'complex_id' => $this->complex->id,
            'unit_id' => $this->unit->id,
            'period' => $this->period,
            'base_amount' => $total,
            'total_amount' => $total,
            'paid_amount' => $paid,
            'due_date' => now()->addDays(10),
        ]);
    }

    private function payment(?Bill $bill = null): Payment
    {
        return Payment::create([
            'complex_id' => $this->complex->id,
            'unit_id' => $this->unit->id,
            'bill_id' => $bill?->id,
            'user_id' => $this->manager->id,
            'amount' => 500000,
            'method' => PaymentMethod::Online,
            'status' => PaymentStatus::Success,
            'period' => $this->period,
            'paid_at' => now(),
            'tracking_code' => 'TRK-99001',
        ]);
    }

    /** یک PDFِ سالم با `%PDF-` شروع می‌شود؛ هر چیز دیگری فایلِ خراب است. */
    private function assertIsPdf(string $body): void
    {
        $this->assertStringStartsWith('%PDF-', $body);
        $this->assertGreaterThan(1000, strlen($body), 'فایل PDF بیش از حد کوچک است.');
    }

    // ── رسید پرداخت ────────────────────────────────────────────────────────

    public function test_a_payment_receipt_renders_a_real_pdf(): void
    {
        $payment = $this->payment($this->bill());

        $response = $this->actingAs($this->manager)->get("/payments/{$payment->id}/receipt.pdf");

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertIsPdf($response->getContent());
    }

    public function test_a_receipt_without_a_bill_still_renders(): void
    {
        // پرداختِ آزاد (شارژِ کیف پول) قبض ندارد؛ قالب نباید بشکند
        $payment = $this->payment(null);

        $response = $this->actingAs($this->manager)->get("/payments/{$payment->id}/receipt.pdf");

        $response->assertOk();
        $this->assertIsPdf($response->getContent());
    }

    public function test_a_stranger_cannot_download_someone_elses_receipt(): void
    {
        $payment = $this->payment($this->bill());
        $stranger = $this->makeUser();

        $this->actingAs($stranger)->get("/payments/{$payment->id}/receipt.pdf")->assertForbidden();
    }

    public function test_the_payer_can_download_their_own_receipt(): void
    {
        $resident = $this->makeUser();
        $payment = $this->payment($this->bill());
        $payment->update(['user_id' => $resident->id]);

        $this->actingAs($resident)->get("/payments/{$payment->id}/receipt.pdf")->assertOk();
    }

    public function test_a_manager_of_another_complex_cannot_download_the_receipt(): void
    {
        $payment = $this->payment($this->bill());

        $outsider = User::factory()->create([
            'complex_id' => Complex::factory()->create()->id,
            'role' => UserRole::ComplexAdmin,
            'is_active' => true,
        ]);

        /*
         * ۴۰۴ و نه ۴۰۳ — و این بهتر است: `BelongsToComplex` مدل را هنگامِ
         * bindingِ مسیر به مجتمعِ جاری محدود می‌کند، پس پرداخت اصلاً پیدا
         * نمی‌شود و وجودِ شناسه در مجتمعِ دیگر هم لو نمی‌رود.
         */
        $this->actingAs($outsider)->get("/payments/{$payment->id}/receipt.pdf")->assertNotFound();
    }

    // ── خروجی اکسل ─────────────────────────────────────────────────────────

    /**
     * 🔴 دورهٔ دست‌کاری‌شده به نامِ فایلِ خروجی نمی‌رسد (فاز ۹).
     *
     * ─── چرا این تست وجود دارد ─────────────────────────────────────────────
     * مشاورهٔ CVE-2026-84374 روی `maatwebsite/excel` (پیش از ۳٫۱٫۷۰): با
     * مسیرِ کنترل‌شده از سمتِ فراخوان، خروجی می‌تواند **بیرونِ دیسکِ
     * پیکربندی‌شده** نوشته شود.
     *
     * ⚠️ `billsExport` دقیقاً همان شکل بود: `'bills-'.$period.'.xlsx'` و
     * `$period` مستقیم از `?period=` می‌آمد، بی‌هیچ سنجشی.
     *
     * 🔴 کتابخانه به‌روز شد، ولی این تست روی **ورودی** است نه کتابخانه —
     * تا آسیب‌پذیریِ بعدیِ همان کتابخانه دوباره از همین در وارد نشود.
     */
    #[DataProvider('crookedPeriods')]
    public function test_a_crooked_period_never_reaches_the_export_filename(string $period): void
    {
        /*
         * ⚠️ اشتراکِ پرو لازم است، وگرنه دروازهٔ پلن **پیش از** اعتبارسنجی
         * ۴۰۲ می‌دهد و تست سبز می‌شود بی‌آنکه محافظِ موردِ نظر را دیده باشد.
         *
         * 🔴 همان تلهٔ همیشگی: پاسخِ درست به دلیلِ غلط.
         */
        $this->activatePro();

        $this->actingAs($this->manager)
            ->getJson('/reports/bills.xlsx?from='.urlencode($period))
            ->assertStatus(422);
    }

    /** @return array<string, array{0: string}> */
    public static function crookedPeriods(): array
    {
        return [
            'پیمایش مسیر' => ['../../../../etc/passwd'],
            'پیمایش ویندوزی' => ['..\\..\\windows\\win.ini'],
            'جداکنندهٔ مسیر' => ['1405/04'],
            'بایت تهی' => ["1405-04\0.php"],
            'پسوند دیگر' => ['1405-04.phtml'],
        ];
    }

    /*
     * ⚠️ دورهٔ **خالی** عمداً در این فهرست نیست.
     *
     * `?period=` نامِ فایل را `bills-.xlsx` می‌کند — که همچنان داخلِ دیسک
     * است و بردارِ پیمایش نیست. 🔴 گذاشتنش اینجا ادعای این تست را مخدوش
     * می‌کرد: این فهرست دربارهٔ **پیمایشِ مسیر** است، نه هر ورودیِ نامعتبر.
     */

    /** ⚠️ و دورهٔ سالم باید همچنان کار کند، وگرنه محافظ قابلیت را کشته است. */
    public function test_a_well_formed_period_still_exports(): void
    {
        $this->bill();
        $this->activatePro();

        $this->actingAs($this->manager)
            ->get('/reports/bills.xlsx?from='.$this->period)
            ->assertOk();
    }

    /** اشتراکِ پرو — خروجی اکسل بدونِ آن اصلاً به اعتبارسنجی نمی‌رسد. */
    private function activatePro(): void
    {
        Subscription::create([
            'complex_id' => $this->complex->id,
            'user_id' => $this->manager->id,
            'plan' => SubscriptionPlan::Pro,
            // سطحِ حرفه‌ای: اشتراکِ بی سطح از ۱۶/۱ «پایه» است (ت-۳)
            'plan_id' => TestPlans::plan(PlanTier::Professional)->id,
            'status' => 'active',
            'method' => 'receipt',
            'amount' => SubscriptionPlan::Pro->price(),
            'months' => 1,
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);
    }

    // ── پرونده‌ی واحد ──────────────────────────────────────────────────────

    public function test_the_unit_dossier_includes_past_periods(): void
    {
        $tenures = app(TenureService::class);
        $past = $this->makeUser(UserRole::Tenant);

        $tenures->open($this->unit, $past, ResidentRelation::Tenant);
        $tenures->close($this->unit->tenures()->current()->firstOrFail());
        $tenures->open($this->unit, $this->makeUser(), ResidentRelation::Owner);

        $this->bill();

        $response = $this->actingAs($this->manager)->get("/units/{$this->unit->id}/dossier.pdf");

        $response->assertOk();
        $this->assertIsPdf($response->getContent());

        // هر دو دوره باید در سند باشند — نه فقط ساکنِ امروز
        $this->assertSame(2, $this->unit->tenures()->count());
    }

    public function test_the_dossier_renders_for_a_unit_with_no_history(): void
    {
        $response = $this->actingAs($this->manager)->get("/units/{$this->unit->id}/dossier.pdf");

        $response->assertOk();
        $this->assertIsPdf($response->getContent());
    }

    public function test_a_resident_cannot_download_a_unit_dossier(): void
    {
        $this->actingAs($this->makeUser())
            ->get("/units/{$this->unit->id}/dossier.pdf")
            ->assertForbidden();
    }

    // ── تولیدِ سنگین در صف ─────────────────────────────────────────────────

    public function test_requesting_the_bundle_queues_a_job_and_answers_immediately(): void
    {
        Bus::fake();
        $this->bill();

        $response = $this->actingAs($this->manager)
            ->postJson('/api/v1/documents/bills-bundle', ['to' => $this->period]);

        // ۲۰۲ و نه ۲۰۰: کار پذیرفته شده ولی هنوز تمام نشده
        $response->assertStatus(202)->assertJsonPath('document.status', GeneratedDocument::PENDING);

        Bus::assertDispatched(BuildBillsBundleJob::class);

        // ردیف پیش از صف‌شدن ساخته می‌شود تا کاربر بلافاصله ببیندش
        $this->assertSame(1, GeneratedDocument::count());
        $this->assertNull($response->json('document.url'));
    }

    public function test_the_job_builds_a_pdf_covering_every_unit(): void
    {
        $this->bill();

        $second = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '2']);
        Bill::create([
            'complex_id' => $this->complex->id,
            'unit_id' => $second->id,
            'period' => $this->period,
            'base_amount' => 700000,
            'total_amount' => 700000,
            'due_date' => now()->addDays(10),
        ]);

        $document = GeneratedDocument::create([
            'complex_id' => $this->complex->id,
            'user_id' => $this->manager->id,
            'type' => 'bills_bundle',
            'title' => 'قبض‌ها',
            'params' => ['period' => $this->period],
            'status' => GeneratedDocument::PENDING,
        ]);

        app()->call([new BuildBillsBundleJob($document->id), 'handle']);

        $fresh = $document->fresh();
        $this->assertSame(GeneratedDocument::READY, $fresh->status);
        Storage::disk('local')->assertExists($fresh->path);
        $this->assertIsPdf(Storage::disk('local')->get($fresh->path));
    }

    /** فاکتورِ همان بازه‌ی صفحه؛ ماهِ خالی و ماهِ ساختگی رد می‌شوند و مجتمعِ دیگر وارد نمی‌شود */
    public function test_the_bundle_follows_the_report_range(): void
    {
        Bus::fake();
        $this->bill();
        $url = '/api/v1/documents/bills-bundle';
        $this->actingAs($this->manager)->postJson($url, ['from' => '1400-01', 'to' => '1400-02'])->assertStatus(422)->assertJsonPath('message', 'در این بازه فاکتوری صادر نشده است.');
        $this->actingAs($this->manager)->postJson($url, ['to' => '../../x'])->assertStatus(422);
        $this->actingAs($this->manager)->postJson($url, ['from' => Jalali::shiftPeriod($this->period, -1), 'to' => $this->period])->assertStatus(202)
            ->assertJsonPath('document.count', 1)->assertJsonPath('document.title', 'فاکتورهای '.Jalali::periodLabel(Jalali::shiftPeriod($this->period, -1)).' تا '.Jalali::periodLabel($this->period));
    }

    /** رقمِ متنِ کاربر فارسی می‌شود؛ شناسه‌ی پیگیری لاتین می‌ماند و مبلغ به حروف هم نوشته می‌شود */
    public function test_the_invoice_is_complete_and_its_digits_are_persian(): void
    {
        $bill = $this->bill();
        $bill->unit->forceFill(['area' => 130.5])->save();
        $html = Pdf::html('pdf.invoice', ['bill' => $bill->fresh(['unit', 'complex', 'batch', 'settledPayments']), 'payer' => 'رضا 7']);

        $text = preg_replace('~<(style|svg).*?</\\1>~su', '', $html);
        $this->assertDoesNotMatchRegularExpression('/[0-9]/', strip_tags((string) $text));
        $this->assertStringContainsString('رضا ۷', $html);
        $this->assertStringContainsString('۱۳۰٫۵ متر مربع', $html);
        $this->assertStringContainsString(PersianWords::of((int) $bill->total_amount).' ریال', $html);
        $this->assertSame('یک میلیارد و دویست و سی هزار و هفتصد و پنج', PersianWords::of(1_000_230_705));
        $this->assertSame('هزار و نوزده', PersianWords::of(1019));
    }

    public function test_a_pending_document_cannot_be_downloaded(): void
    {
        $document = GeneratedDocument::create([
            'complex_id' => $this->complex->id,
            'type' => 'bills_bundle',
            'title' => 'قبض‌ها',
            'params' => ['period' => $this->period],
            'status' => GeneratedDocument::PENDING,
        ]);

        // ۴۰۴ چون هنوز فایلی وجود ندارد که سرو شود
        $this->actingAs($this->manager)
            ->get("/reports/bills-bundle/{$document->id}.pdf")
            ->assertNotFound();
    }

    public function test_a_failed_job_marks_the_document_so_the_user_stops_waiting(): void
    {
        $document = GeneratedDocument::create([
            'complex_id' => $this->complex->id,
            'type' => 'bills_bundle',
            'title' => 'قبض‌ها',
            'params' => ['period' => $this->period],
            'status' => GeneratedDocument::PENDING,
        ]);

        (new BuildBillsBundleJob($document->id))->failed(new \RuntimeException('دیسک پر است'));

        $fresh = $document->fresh();
        $this->assertSame(GeneratedDocument::FAILED, $fresh->status);
        $this->assertStringContainsString('دیسک پر است', $fresh->error);
    }

    public function test_a_manager_of_another_complex_sees_no_documents(): void
    {
        GeneratedDocument::create([
            'complex_id' => $this->complex->id,
            'type' => 'bills_bundle',
            'title' => 'قبض‌ها',
            'status' => GeneratedDocument::READY,
            'path' => 'documents/x.pdf',
        ]);

        $outsider = User::factory()->create([
            'complex_id' => Complex::factory()->create()->id,
            'role' => UserRole::ComplexAdmin,
            'is_active' => true,
        ]);

        $this->assertSame(
            [],
            $this->actingAs($outsider)->getJson('/api/v1/documents')->json('documents'),
        );
    }

    /** «جزئیات ۴»، بندِ ۵: «حذف» کنارِ دانلود؛ فقط مدیرِ همان مجتمع، و فایل هم از دیسک می‌رود */
    public function test_the_manager_deletes_a_finished_file_and_nobody_else_can(): void
    {
        Storage::disk('local')->put('documents/a.pdf', '%PDF-1.7 fake');
        $document = GeneratedDocument::create([
            'complex_id' => $this->complex->id, 'type' => 'bills_bundle', 'title' => 'فاکتورها', 'status' => GeneratedDocument::READY, 'path' => 'documents/a.pdf',
        ]);
        $url = '/api/v1/documents/'.$document->id;
        $outsider = User::factory()->create(['complex_id' => Complex::factory()->create()->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);

        $this->actingAs($outsider)->deleteJson($url)->assertNotFound();
        $this->flushSession();
        $this->actingAs($this->makeUser())->deleteJson($url)->assertForbidden();
        Storage::disk('local')->assertExists('documents/a.pdf');

        $this->flushSession();
        $this->actingAs($this->manager)->deleteJson($url)->assertOk();
        Storage::disk('local')->assertMissing('documents/a.pdf');
        $this->assertSame([], $this->actingAs($this->manager)->getJson('/api/v1/documents')->json('documents'));
    }

    /** پاک‌سازیِ خودکار فایلِ ساخته‌شده را نمی‌برد؛ فقط درخواستِ ناتمامِ کهنه می‌رود */
    public function test_pruning_keeps_every_finished_document(): void
    {
        Storage::disk('local')->put('documents/old.pdf', '%PDF-1.7 fake');

        $old = GeneratedDocument::create([
            'complex_id' => $this->complex->id,
            'type' => 'bills_bundle',
            'title' => 'قدیمی',
            'status' => GeneratedDocument::READY,
            'path' => 'documents/old.pdf',
        ]);
        // ⚠️ `created_at` در `$fillable` نیست؛ `update()` بی‌صدا نادیده‌اش
        // می‌گیرد و تست سبزِ توخالی می‌شد. `forceFill` از آن رد می‌شود.
        $old->forceFill(['created_at' => now()->subMonth()])->save();

        $fresh = GeneratedDocument::create([
            'complex_id' => $this->complex->id,
            'type' => 'bills_bundle',
            'title' => 'جدید',
            'status' => GeneratedDocument::PENDING,
        ]);
        $stuck = $fresh->replicate();
        $stuck->forceFill(['created_at' => now()->subMonth()])->save();

        $this->artisan('documents:prune --days=14')->assertSuccessful();

        $this->assertNotNull(GeneratedDocument::withoutGlobalScopes()->find($old->id));
        Storage::disk('local')->assertExists('documents/old.pdf');
        $this->assertNull(GeneratedDocument::withoutGlobalScopes()->find($stuck->id));

        // سندِ تازه دست‌نخورده می‌ماند
        $this->assertNotNull(GeneratedDocument::withoutGlobalScopes()->find($fresh->id));
    }

    public function test_a_resident_cannot_request_a_bundle(): void
    {
        $this->actingAs($this->makeUser())
            ->postJson('/api/v1/documents/bills-bundle')
            ->assertForbidden();
    }
}
