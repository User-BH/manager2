<?php

namespace Tests\Feature;

use App\Enums\BillStatus;
use App\Enums\OccupancyStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PlanTier;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Models\AdBooking;
use App\Models\AdOrder;
use App\Models\AdPayment;
use App\Models\AdReservation;
use App\Models\AdSpace;
use App\Models\Amenity;
use App\Models\AmenityBooking;
use App\Models\Announcement;
use App\Models\AssistantMessage;
use App\Models\Backup;
use App\Models\Bill;
use App\Models\BillBatch;
use App\Models\BillFile;
use App\Models\CheckoutIntent;
use App\Models\Complex;
use App\Models\ComplexFile;
use App\Models\ComplexGuard;
use App\Models\ComplexInvitation;
use App\Models\ComplexMembership;
use App\Models\ContractTerm;
use App\Models\DocumentFolder;
use App\Models\Expense;
use App\Models\GeneratedDocument;
use App\Models\GuardPerson;
use App\Models\Incident;
use App\Models\IncidentAttachment;
use App\Models\IncidentMessage;
use App\Models\Income;
use App\Models\Message;
use App\Models\MessagePoll;
use App\Models\MessageReport;
use App\Models\Payment;
use App\Models\PaymentFile;
use App\Models\PeriodicService;
use App\Models\PhoneBookContact;
use App\Models\PollOption;
use App\Models\Refund;
use App\Models\Reminder;
use App\Models\RuleEntry;
use App\Models\Subscription;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\TrustedDevice;
use App\Models\Unit;
use App\Models\UnitExport;
use App\Models\UnitTenure;
use App\Models\User;
use App\Services\Account\MembershipLedger;
use App\Services\Messenger\ConversationDirectory;
use App\Services\Units\TenureService;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Concerns\LegacyWallet;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * جاروی کاملِ BOLA/IDOR روی **همه‌ی** مسیرهای API (مرحلهٔ ۹ · فاز ۷).
 *
 * نمونه نیست: فهرستِ مسیرها از خودِ روتر خوانده می‌شود، پس مسیرِ تازه خودکار
 * زیرِ آزمون می‌رود. سه مهاجم — حسابِ اولیه (داشبوردِ اولیه)، ساکنِ مجتمعِ الف
 * (داشبوردِ واحد) و مدیرِ مجتمعِ الف (داشبوردِ مدیر) — هر مسیر را با شناسه‌های
 * **دیگران** صدا می‌زنند:
 *
 *   • مجموعه‌ی «ب»: منابعِ مجتمعِ دیگر (بینِ مجتمعی)؛
 *   • مجموعه‌ی «الف۲»: منابعِ خصوصیِ ساکنِ دیگرِ همان مجتمع و حسابِ او (بینِ حسابی).
 *
 * برای هر درخواست سه ادعا: (۱) هیچ ردیفی از قربانی عوض نمی‌شود — عکسِ هش‌شده‌ی
 * همه‌ی جدول‌ها روی ستون‌های مالکیت؛ (۲) هیچ نشانِ قربانی در پاسخ نمی‌آید — برای
 * فهرست‌ها هم؛ (۳) خطای ۵۰۰ نیست. پاسخِ ۲xx روی منبعِ قربانی فقط با دلیلِ صریح
 * در `ALLOWED_2XX` مجاز است. شناسه‌ی `community_id`/`unit_id`/`account_id` در
 * بدنه هم فرستاده می‌شود تا روشن شود هیچ‌کدام به‌تنهایی اختیار نمی‌سازد.
 *
 * پنلِ ادمینِ کل: هر مسیرِ `system/*` برای این سه مهاجم باید رد شود (همان جارو).
 *
 * ─── مهاجمِ چندمجتمعی (مرحلهٔ ۱۲ · فاز ۴؛ بندهای ۱۷، ۱۹ و ۲۰ ِ سندِ هسته) ──────────
 * از ۱۲/۱ زمینه مالِ مرورگر است و یک حساب می‌تواند در چند مجتمع با نقش‌های گوناگون باشد. دو مهاجمِ تازه
 * **عضوِ واقعیِ هر دو مجتمع** اند و فقط زمینه‌شان فرق دارد:
 *
 *   • `dualInA`: مدیرِ الف و مالکِ واحدی در ب، در زمینه‌ی الف ← کلِ مجموعه‌ی «ب» (حتی گروهِ عمومی و
 *     اطلاعیه‌ی ب که در زمینه‌ی ب حقِ اوست) باید از زمینه‌ی الف نادیدنی باشد؛
 *   • `dualInB`: مالکِ ب و مدیرِ الف، در زمینه‌ی ب ← «مدیر بودن در الف» در زمینه‌ی ب هیچ دسترسی‌ای به
 *     دادهٔ الف (مجموعه‌ی «الف۲») نمی‌دهد.
 */
class BolaSweepTest extends TestCase
{
    use LegacyWallet;
    use RefreshDatabase;

    /**
     * مسیرهایی که با شناسه‌ی قربانی ۲xx می‌دهند **بی** اثر و بی نشت — با دلیل.
     *
     * @var array<string, string>
     */
    private const ALLOWED_2XX = [
        /*
         * تصویرِ پروفایل مالِ حساب است، نه زمینه: هر کس با او در مجتمعی عضوِ فعال است می‌بیندش (`ProfilePhoto::canView`).
         * `dualInA` واقعاً عضوِ فعالِ «ب» است؛ زمینه‌ی الف این حق را از او نمی‌گیرد. مهاجمانِ دیگر همچنان باید رد شوند.
         */
        'GET api/v1/users/{user}/avatar [dualInA]' => 'تصویر پروفایل هم‌مجتمعی به زمینه بسته نیست',
        // ۱۶/۱۰: آیین‌نامه و مشاع مالِ کلِ مجتمع‌اند، نه همسایه؛ فقط ساکنِ همان مجتمع
        'GET api/v1/rules/files/{file} [residentA]' => 'آیین‌نامه‌ی مجتمع خودش',
        'GET api/v1/amenities/files/{file} [residentA]' => 'تصویر مشاع مجتمع خودش',
        'GET api/v1/amenities/{amenity} [residentA]' => 'مشاع مجتمع خودش',
        // ۱۶/۱۱: `kind` نوعِ دفتر است (هزینه یا درآمد)، نه شناسه؛ پاسخ دفترِ شخصیِ خودِ همان حساب است
        'GET api/v1/ledger/{kind}' => 'هزینه و درآمد مجتمع خود مدیر',
        'GET api/v1/ledger/{kind}/form' => 'فهرست دسته‌ها، بی داده',
        'GET api/v1/ledger/{kind}/report' => 'گزارش مجتمع خود مدیر',
        'GET api/v1/my-ledger/{kind}' => 'دفتر شخصی خود حساب',
        'GET api/v1/my-ledger/{kind}/form' => 'فهرست دسته‌ها، بی داده',
        'GET api/v1/my-ledger/{kind}/report' => 'گزارش دفتر شخصی خود حساب',
    ];

    private Complex $a;

    private Complex $b;

    /** @var array<string, User> */
    private array $actors = [];

    /** @var array<string, string> زمینه‌ای که هر مهاجمِ چندمجتمعی باید در آن بماند (`X-Sakena-Context`) */
    private array $contexts = [];

    /** واحدِ خودِ مهاجم، برای بدنه‌ی معتبرِ دورِ دوم */
    private int $attackerUnit;

    /** @var array<string, array<string, int|string>> شناسه‌ی هر پارامترِ مسیر، برای هر مجموعه */
    private array $targets = [];

    /** @var array<string, array<string, list<int|string>>> ستونِ مالکیت ← شناسه‌های قربانی */
    private array $ownership = [];

    /** @var array<string, list<string>> نشان‌های یکتا در داده‌ی قربانی */
    private array $markers = [];

    /** @var array<string, list<string>> */
    private array $columns = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->a = $this->complex('مجتمع مهاجم');
        $this->b = $this->complex('مجتمع قربانی');

        $managerA = $this->user(UserRole::ComplexAdmin, '09310000001', $this->a->id, 'مدیر الف');
        $residentA = $this->user(UserRole::Owner, '09310000002', $this->a->id, 'ساکن الف');
        $residentA2 = $this->user(UserRole::Owner, '09310000003', $this->a->id, 'همسایه الف');
        $registrant = $this->user(UserRole::Owner, '09310000004', null, 'حساب اولیه');
        $managerB = $this->user(UserRole::ComplexAdmin, '09310000005', $this->b->id, 'مدیر ب');
        $residentB = $this->user(UserRole::Owner, '09310000006', $this->b->id, 'ساکن ب');

        $this->actors = ['registrant' => $registrant, 'residentA' => $residentA, 'managerA' => $managerA];

        $unitA = $this->unit($this->a, '101', $residentA);
        $this->attackerUnit = $unitA->id;
        $unitA2 = $this->unit($this->a, '102', $residentA2);
        $unitB = $this->unit($this->b, '201', $residentB);

        /*
         * ساکنِ **رفته‌ی** همان واحدِ ب: دوره‌اش پیش از ساکنِ فعلی بسته شده و حالا
         * حسابِ اولیه است. «عضویتِ فعال» ندارد؛ نباید به دادهٔ ساکنِ فعلی برسد.
         */
        $formerB = $this->user(UserRole::Owner, '09310000007', $this->b->id, 'ساکن رفته‌ی ب');
        $old = app(TenureService::class)->open($unitB, $formerB, ResidentRelation::Tenant, 100, now()->subYears(3));
        app(TenureService::class)->close($old, now()->subYears(2));
        app(MembershipLedger::class)->end($formerB, ComplexMembership::END_REMOVED);
        $this->actors['formerB'] = $formerB;

        // ── مهاجمانِ چندمجتمعی: عضوِ فعالِ هر دو مجتمع، فقط با زمینه‌ی متفاوت ──
        $dualInA = $this->user(UserRole::ComplexAdmin, '09310000008', $this->a->id, 'مدیر الف و مالک ب');
        app(MembershipLedger::class)->start($dualInA, $this->b, UserRole::Owner, ComplexMembership::SOURCE_DIRECT, activate: false);
        $this->unit($this->b, '202', $dualInA);
        $dualInB = $this->user(UserRole::Owner, '09310000009', $this->b->id, 'مالک ب و مدیر الف');
        $this->unit($this->b, '203', $dualInB);
        app(MembershipLedger::class)->start($dualInB, $this->a, UserRole::ComplexAdmin, ComplexMembership::SOURCE_DIRECT, activate: false);
        $this->actors['dualInA'] = $dualInA;
        $this->actors['dualInB'] = $dualInB;
        $this->contexts = ['dualInA' => $this->a->id.':complex_admin', 'dualInB' => $this->b->id.':owner'];

        $b = $this->recordsOf($this->b, $unitB, $residentB, $managerB, 'ZQB');
        $a2 = $this->recordsOf($this->a, $unitA2, $residentA2, $managerA, 'ZQA2');

        // نظرسنجیِ گروهِ عمومیِ الف مالِ همه‌ی اهالیِ الف است؛ در «الف۲» فقط دادهٔ خصوصی
        unset($a2['targets']['poll'], $a2['targets']['option'], $a2['targets']['announcement'], $a2['targets']['announcementFile']);
        // سرویس، نگهبان، شیفت، ردیفِ صندوق و دفترچه مالِ کلِ مجتمع‌اند؛ مرزِ بینِ مجتمعی‌شان در مجموعه‌ی «ب» سنجیده می‌شود
        unset($a2['targets']['service'], $a2['targets']['guard'], $a2['targets']['guardPerson'], $a2['targets']['contact']);
        // تصویرِ پروفایلِ همسایه برای هم‌مجتمعی‌ها باز است (`ProfilePhoto::canView`)
        unset($a2['targets']['user']);
        $a2['children']['message_id'] = array_slice($a2['children']['message_id'], 0, 1);
        unset($a2['children']['message_poll_id']);

        /*
         * ۱۴/۱۲: هر دو مجتمع بالاترین پلن را دارند. بی این، قرارداد و فضای تبلیغاتی پیش از مرزِ مجوز با ۴۰۲ ِ پلن رد می‌شدند و
         * جارو برایشان فقط «در پلن نیست» را می‌سنجید، نه «مالِ دیگری است».
         */
        foreach ([$this->a, $this->b] as $complex) {
            Subscription::withoutGlobalScopes()->where('complex_id', $complex->id)->update(['status' => 'expired']);
            TestPlans::subscribe($complex, PlanTier::Advanced);
        }

        $this->targets = ['b' => $b['targets'], 'a2' => $a2['targets']];
        $this->markers = ['b' => $b['markers'], 'a2' => $a2['markers']];
        $this->ownership = [
            'b' => [
                'complex_id' => [$this->b->id],
                'user_id' => [$residentB->id, $managerB->id],
                'notifiable_id' => [$residentB->id, $managerB->id],
                'unit_id' => [$unitB->id],
            ] + $b['children'],
            // همسایه‌ی همان مجتمع: فقط داده‌ی خصوصیِ او، نه کلِ مجتمع (مدیرِ الف مدیرِ اوست)
            'a2' => [
                'user_id' => [$residentA2->id],
                'notifiable_id' => [$residentA2->id],
            ] + $a2['children'],
        ];

        foreach (Schema::getTables() as $table) {
            $this->columns[$table['name']] = Schema::getColumnListing($table['name']);
        }

        // کنترلِ مثبت: صاحبان به همین شناسه‌ها **می‌رسند** — جارو پوچ نیست
        $this->assertOwnersReach($residentB, $managerB, $b['targets']);

        /*
         * کنترلِ مثبتِ مهاجمانِ چندمجتمعی: هر کدام واقعاً در زمینه‌ای است که فرض شده، با نقشِ همان عضویت، و در
         * همان زمینه به دادهٔ خودش می‌رسد. بی این، «رد» شاید فقط از زمینه‌ی غلط یا ورودِ شکسته بود.
         */
        // `managers` برای هر مدیرِ همان مجتمع باز است؛ ساکنین از ۱۶/۱ فقط با مدیرِ اصلی (و `dualInA` مدیرِ فرعیِ الف است)
        $this->as($dualInA)->getJson('/api/v1/managers')->assertOk()
            ->assertHeader('X-Sakena-Context', $this->a->id.':complex_admin');
        $this->as($dualInB)->getJson('/api/v1/my-bills')->assertOk()
            ->assertHeader('X-Sakena-Context', $this->b->id.':owner');
        $this->as($dualInB)->getJson('/api/v1/units')->assertForbidden();
    }

    public function test_no_attacker_reaches_another_tenants_or_accounts_resources(): void
    {
        $violations = [];
        $succeeded = [];
        $probed = 0;
        $report = [];
        $retried = [];

        foreach ($this->apiRoutes() as $route) {
            $params = $route->parameterNames();

            foreach ($this->actors as $actorName => $actor) {
                foreach (['b', 'a2'] as $set) {
                    if (! $this->applies($route, $actorName, $set)) {
                        continue;
                    }

                    $uri = $this->fill($route, $set);
                    if ($uri === null) {
                        continue;
                    }

                    foreach ($this->methodsOf($route) as $method) {
                        $before = $this->snapshot($set);
                        $response = $this->hit($actor, $method, $uri, $set);
                        $probed++;

                        /*
                         * ⚠️ ۴۲۲ روی منبعِ قربانی می‌تواند بررسیِ مجوز را **پنهان** کند: بدنه با
                         * شناسه‌ی قربانی پیش از مجوز رد شده. پس دوباره با بدنه‌ای که از سمتِ
                         * مهاجم معتبر است (واحدِ خودش) — حالا باید به لایه‌ی مجوز برسد.
                         */
                        if ($params !== [] && $response->getStatusCode() === 422) {
                            $response = $this->hit($actor, $method, $uri, $set, attackerSide: true);
                            $probed++;
                            $retried[] = $method.' '.$route->uri().' ['.$actorName.'→'.$set.'] → '.$response->getStatusCode();
                        }

                        $label = "{$method} {$uri} [{$actorName}→{$set}]";
                        $status = $response->getStatusCode();
                        $context = $response->headers->get('X-Sakena-Context');
                        if (isset($this->contexts[$actorName]) && $context !== null && $context !== $this->contexts[$actorName]) {
                            $violations[] = "{$label}: در زمینه‌ی «{$context}» اجرا شد، نه «{$this->contexts[$actorName]}»";
                        }
                        $report[] = ['route' => $method.' '.$route->uri(), 'actor' => $actorName, 'set' => $set, 'status' => $status, 'code' => $this->codeOf($response)];
                        $body = $this->bodyOf($response);

                        if ($status >= 500) {
                            $violations[] = "{$label}: خطای {$status}";
                        }
                        foreach ($this->markers[$set] as $marker) {
                            if (str_contains($body, $marker)) {
                                $violations[] = "{$label}: نشت «{$marker}» (وضعیت {$status})";
                            }
                        }
                        if ($this->snapshot($set) !== $before) {
                            $violations[] = "{$label}: دادهٔ قربانی عوض شد (وضعیت {$status})";
                        }
                        if ($params !== [] && $status >= 200 && $status < 300) {
                            $key = $method.' '.$route->uri();
                            if (! isset(self::ALLOWED_2XX[$key]) && ! isset(self::ALLOWED_2XX[$key.' ['.$actorName.']'])) {
                                $succeeded[] = "{$label}: {$status}";
                            }
                        }
                    }
                }
            }
        }

        // گزارشِ کامل برای سیاهه‌ی مستند (`docs/ENDPOINT_AUTHZ_INVENTORY.md`)
        if ($path = getenv('BOLA_REPORT')) {
            file_put_contents($path, (string) json_encode(['probes' => $report, 'retried' => $retried], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        }

        $this->assertGreaterThan(500, $probed, 'جارو کمتر از انتظار درخواست زد؛ فهرست مسیرها خالی است؟');
        // ⚠️ ۴۰۱ یعنی خودِ ورودِ مهاجم شکسته و جارو پوچ است
        $this->assertSame([], array_values(array_filter($report, fn (array $r) => $r['status'] === 401)), 'مهاجم وارد نشده بود؛ جارو پوچ است.');
        $this->assertSame([], $violations, "نقض مرز دسترسی:\n".implode("\n", $violations));
        $this->assertSame([], $succeeded, "۲xx روی منبع دیگران (بدون اثر، ولی باید رد شود یا با دلیل مجاز شود):\n".implode("\n", $succeeded));
    }

    /**
     * 🔴 جارو برای پارامترِ بی‌منبع شناسه‌ی ساختگی می‌فرستد که همیشه ۴۰۴ می‌دهد و هیچ چیز را نمی‌سنجد. تا ۱۴/۱۲ همه‌ی منابعِ
     * مرحلهٔ ۱۴ همین‌طور از جارو رد می‌شدند. حالا منبعِ تازه بی ردیفِ واقعی در جهانِ آزمون قرمز است؛ مسیرهای `system/` را
     * پیش از هر شناسه نقش رد می‌کند.
     */
    public function test_every_member_route_parameter_points_at_a_real_victim_record(): void
    {
        $missing = [];
        foreach ($this->apiRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/system/')) {
                continue;
            }
            foreach ($route->parameterNames() as $name) {
                $key = $this->targetKey($route, $name);
                if ($key === null || ! isset($this->targets['b'][$key])) {
                    $missing[] = $route->uri().' {'.$name.'}';
                }
            }
        }

        $this->assertSame([], $missing, 'این پارامترها در جهان جارو ردیف واقعی ندارند و جارو برایشان پوچ است.');
    }

    /**
     * زمینه‌ی نامعتبر یعنی رد، نه «برگشت» به مجتمعی دیگر: ادمینِ کلی که مجتمعی
     * انتخاب نکرده، از هیچ فهرستِ مدیریتی دادهٔ هیچ مجتمعی نمی‌گیرد؛ و مدیری که
     * دیگر مدیر نیست (حسابِ اولیه) هم نه.
     */
    public function test_an_invalid_context_never_falls_back_to_another_complex(): void
    {
        $superAdmin = $this->user(UserRole::SuperAdmin, '09310000099', null, 'ادمین کل');
        $leaks = [];
        $statuses = [];

        foreach ($this->apiRoutes() as $route) {
            $roleMiddleware = array_filter($route->gatherMiddleware(), fn ($m) => str_starts_with($m, 'role:'));
            if ($route->parameterNames() !== [] || ! in_array('GET', $route->methods(), true)
                || ! in_array('role:super_admin,complex_admin', $roleMiddleware, true)) {
                continue;
            }

            $response = $this->as($superAdmin)->withConfirmedPassword()->getJson('/'.$route->uri());
            $statuses[$response->getStatusCode()] = ($statuses[$response->getStatusCode()] ?? 0) + 1;
            $body = $this->bodyOf($response);
            foreach ([...$this->markers['b'], ...$this->markers['a2']] as $marker) {
                if (str_contains($body, $marker)) {
                    $leaks[] = "GET /{$route->uri()} → {$response->getStatusCode()} با «{$marker}»";
                }
            }
            if ($response->getStatusCode() >= 500) {
                $leaks[] = "GET /{$route->uri()} → {$response->getStatusCode()}";
            }
        }

        $this->assertGreaterThan(10, array_sum($statuses), 'فهرست مسیرهای مدیریتی خالی است؛ آزمون پوچ است.');
        $this->assertSame([], $leaks, "ادمین کل بی‌زمینه به دادهٔ مجتمعی رسید:\n".implode("\n", $leaks));
    }

    /**
     * سیاهه‌ی مستند (`docs/ENDPOINT_AUTHZ_INVENTORY.md`) با روترِ واقعی می‌خواند:
     * مسیرِ تازه بی ردیف، یا ردیفِ مسیرِ حذف‌شده، قرمز است. تولیدِ دوباره: گزارشِ
     * `BOLA_REPORT` و اسکریپتِ سیاهه.
     */
    public function test_the_inventory_document_lists_every_route(): void
    {
        $document = (string) file_get_contents(base_path('docs/ENDPOINT_AUTHZ_INVENTORY.md'));
        preg_match_all('/^\| [^|]+ \| `([A-Z]+ [^`]+)`/mu', $document, $matches);
        $documented = $matches[1];
        sort($documented);

        $actual = [];
        foreach (RouteFacade::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $actual[] = $method.' '.substr($route->uri(), 7);
            }
        }
        sort($actual);

        $this->assertSame($actual, $documented, 'سیاهه‌ی مجوز مسیرها با روتر نمی‌خواند؛ دوباره تولیدش کنید.');
    }

    /** حذفِ مجتمع («جزئیات ۵»، بندِ ۳): شناسه‌ی مجتمعِ دیگر در بدنه هیچ اثری ندارد و غیرِ مدیر رد می‌شود. */
    public function test_deleting_a_complex_ignores_a_foreign_id_in_the_body(): void
    {
        foreach (['residentA', 'registrant', 'formerB', 'dualInB'] as $actor) {
            $this->assertContains($this->hit($this->actors[$actor], 'DELETE', '/api/v1/complex', 'b')->getStatusCode(), [403, 404], $actor);
        }
        $before = DB::table('complexes')->where('id', $this->b->id)->first();
        $members = DB::table('complex_memberships')->where('complex_id', $this->b->id)->orderBy('id')->get();
        $this->hit($this->actors['managerA'], 'DELETE', '/api/v1/complex', 'b')->assertOk();
        $this->assertEquals($before, DB::table('complexes')->where('id', $this->b->id)->first());
        $this->assertEquals($members, DB::table('complex_memberships')->where('complex_id', $this->b->id)->orderBy('id')->get());
        $this->assertNotNull(DB::table('complexes')->where('id', $this->a->id)->value('closed_at'));
    }

    /** هر مسیرِ `/api` ِ قدیمی همان کنترلر و همان محافظ‌های `/api/v1` را دارد. */
    public function test_legacy_aliases_carry_the_same_guards(): void
    {
        $v1 = [];
        foreach (RouteFacade::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/')) {
                $v1[implode('|', $route->methods()).' '.substr($route->uri(), 7)] = [$route->getActionName(), $route->gatherMiddleware()];
            }
        }

        $mismatch = [];
        foreach (RouteFacade::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/') || str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }
            $key = implode('|', $route->methods()).' '.substr($route->uri(), 4);
            if (isset($v1[$key]) && [$route->getActionName(), $route->gatherMiddleware()] !== $v1[$key]) {
                $mismatch[] = $key;
            }
        }

        $this->assertSame([], $mismatch, 'مسیر قدیمی با v1 محافظ متفاوت دارد.');
    }

    /* ── جهان ───────────────────────────────────────────────────────────── */

    /**
     * @return array{targets: array<string, int|string>, markers: list<string>, children: array<string, list<int|string>>}
     */
    private function recordsOf(Complex $complex, Unit $unit, User $resident, User $manager, string $tag): array
    {
        $directory = app(ConversationDirectory::class);
        $thread = $directory->unitThread($complex, $unit);
        $channel = $directory->channel($complex);

        $bill = Bill::withoutGlobalScopes()->create([
            'complex_id' => $complex->id, 'unit_id' => $unit->id, 'period' => '1405-04',
            'base_amount' => 500000, 'total_amount' => 500000, 'paid_amount' => 0,
            'status' => BillStatus::Unpaid, 'due_date' => now()->addDays(10),
        ]);
        $payment = Payment::withoutGlobalScopes()->create([
            'complex_id' => $complex->id, 'unit_id' => $unit->id, 'user_id' => $resident->id, 'bill_id' => $bill->id,
            'amount' => 100000, 'method' => PaymentMethod::Receipt, 'status' => PaymentStatus::Pending,
            'receipt_path' => "receipts/{$tag}.jpg", 'period' => '1405-04',
        ]);
        Storage::disk('local')->put("receipts/{$tag}.jpg", "{$tag}-RECEIPT");
        $message = $this->message($complex, $thread->id, $resident, "{$tag}-PRIVATE-MESSAGE", "messages/{$tag}.jpg");
        Storage::disk('local')->put("messages/{$tag}.jpg", "{$tag}-ATTACHMENT");
        $channelMessage = $this->message($complex, $channel->id, $manager, 'اطلاعیه‌ی گروه عمومی', null);
        $poll = MessagePoll::create(['message_id' => $channelMessage->id, 'question' => 'نظرسنجی', 'voter_scope' => 'residents', 'weight_mode' => 'per_unit', 'allow_change' => true]);
        $option = PollOption::create(['message_poll_id' => $poll->id, 'label' => 'بله', 'sort_order' => 0]);
        $report = MessageReport::create(['complex_id' => $complex->id, 'message_id' => $message->id, 'user_id' => $resident->id, 'reason' => "{$tag}-REPORT-REASON"]);
        $invitation = ComplexInvitation::create([
            'complex_id' => $complex->id, 'phone' => '0939'.random_int(1000000, 9999999), 'unit_id' => $unit->id,
            'role' => 'tenant', 'direction' => 'invite', 'invited_by' => $manager->id, 'status' => 'pending',
            'token_hash' => hash('sha256', Str::random(43)), 'expires_at' => now()->addDays(7),
        ]);
        $applicant = $this->user(UserRole::Owner, '0938'.random_int(1000000, 9999999), null, "{$tag}-APPLICANT");
        $join = ComplexInvitation::create([
            'complex_id' => $complex->id, 'user_id' => $applicant->id, 'role' => 'owner',
            'direction' => 'request', 'status' => 'pending',
        ]);
        $device = TrustedDevice::create(['user_id' => $resident->id, 'token_hash' => hash('sha256', Str::random(40)), 'expires_at' => now()->addDays(5)]);
        $resident->notifications()->create([
            'id' => $notificationId = (string) Str::uuid(), 'type' => 'test', 'data' => ['title' => "{$tag}-NOTICE"],
        ]);
        $this->legacyWalletCredit($resident, $unit, 77000);

        $announcement = Announcement::withoutGlobalScopes()->create([
            'complex_id' => $complex->id, 'title' => "{$tag}-ANNOUNCEMENT", 'body' => 'متن', 'audience' => 'all',
            'is_active' => true, 'published_at' => now(), 'created_by' => $manager->id,
        ]);
        $expense = Expense::withoutGlobalScopes()->create(['complex_id' => $complex->id, 'title' => "{$tag}-EXPENSE", 'amount' => 1000, 'category' => 'owner', 'period' => '1405-04', 'spend_date' => now(), 'created_by' => $manager->id]);
        $income = Income::withoutGlobalScopes()->create(['complex_id' => $complex->id, 'title' => "{$tag}-INCOME", 'amount' => 1000, 'source' => 'other', 'period' => '1405-04', 'received_date' => now(), 'created_by' => $manager->id]);
        $subscription = Subscription::withoutGlobalScopes()->create([
            'complex_id' => $complex->id, 'user_id' => $manager->id, 'plan' => 'pro', 'status' => 'active', 'method' => 'receipt',
            'amount' => 1000000, 'months' => 12, 'starts_at' => now(), 'ends_at' => now()->addYear(),
        ]);
        $backup = Backup::create(['complex_id' => $complex->id, 'type' => 'complex', 'status' => 'completed', 'disk' => 'local', 'path' => "backups/{$tag}.zip", 'size' => 10, 'created_by' => $manager->id]);
        Storage::disk('local')->put("backups/{$tag}.zip", "{$tag}-BACKUP");
        $tenure = UnitTenure::where('unit_id', $unit->id)->where('user_id', $resident->id)->firstOrFail();
        // یادآورِ شخصیِ قربانی در همان مجتمع (۱۳/۷): نه مدیرِ مجتمع، نه همسایه، نه مجتمعِ دیگر
        $reminder = Reminder::forceCreate([
            'user_id' => $resident->id, 'complex_id' => $complex->id, 'title' => "{$tag}-REMINDER", 'description' => "{$tag}-REMINDER-NOTE",
            'target_date' => now()->addDays(20)->toDateString(), 'lead_days' => 1, 'remind_time' => '09:00', 'repeat_every_days' => 7,
        ]);
        $reminder->reschedule();
        $reminder->save();
        // ۱۳/۹-ه: گفت‌وگوی دستیارِ قربانی (۱۳/۸) — نه مدیرش، نه همسایه، نه مجتمعِ دیگر آن را نمی‌خوانند یا پاک نمی‌کنند
        AssistantMessage::create([
            'user_id' => $resident->id, 'complex_id' => $complex->id, 'context_key' => $complex->id.':'.UserRole::Owner->value,
            'question' => "{$tag}-ASSISTANT-QUESTION", 'answer' => "{$tag}-ASSISTANT-ANSWER", 'status' => 'found', 'tool' => 'complex', 'redacted' => false,
        ]);
        // و قصدِ خریدِ مدیرِ قربانی (۱۳/۶) — فقط در مجموعه‌ی «ب»؛ در «الف۲» مدیرِ الف خودِ مهاجم است
        if ($tag === 'ZQB') {
            CheckoutIntent::create([
                'user_id' => $manager->id, 'plan_name' => 'res-pro', 'amount' => 550000, 'months' => 3,
                'complex_name' => "{$tag}-INTENT", 'complex_type' => 'residential',
            ]);
        }

        $stage14 = $this->stage14Records($complex, $unit, $resident, $manager, $bill, $payment, $tag);

        return [
            'targets' => $stage14['targets'] + [
                'announcement' => $announcement->id, 'backup' => $backup->id,
                'expense' => $expense->id, 'income' => $income->id, 'kind' => 'expenses', 'entry' => $expense->id,
                'invitation' => $invitation->id, 'join' => $join->id, 'manager' => $manager->id,
                'conversation' => $thread->id, 'message' => $message->id, 'poll' => $poll->id,
                'report' => $report->id, 'id' => $notificationId, 'bill' => $bill->id, 'payment' => $payment->id,
                'device' => $device->id, 'session' => 'unknown-'.$tag, 'resident' => $resident->id,
                'subscription' => $subscription->id, 'unit' => $unit->id,
                'tenure' => $tenure->id, 'member' => $resident->id, 'option' => $option->id, 'reminder' => $reminder->id,
            ],
            'markers' => [
                "{$tag}-PRIVATE-MESSAGE", "{$tag}-REPORT-REASON",
                "{$tag}-NOTICE", "{$tag}-WALLET-NOTE", "{$tag}-RECEIPT", "{$tag}-ATTACHMENT",
                "{$tag}-BACKUP", "{$tag}-APPLICANT", "{$tag}-REMINDER", "{$tag}-ASSISTANT-QUESTION", "{$tag}-ASSISTANT-ANSWER",
                ...$stage14['markers'],
                ...($tag === 'ZQB' ? ["{$tag}-ANNOUNCEMENT", "{$tag}-EXPENSE", "{$tag}-INCOME", "{$tag}-INTENT"] : []),
            ],
            'children' => [
                'bill_id' => [$bill->id], 'payment_id' => [$payment->id], 'message_id' => [$message->id, $channelMessage->id],
                'conversation_id' => [$thread->id], 'message_poll_id' => [$poll->id],
                'invitation_id' => [$invitation->id, $join->id],
            ] + $stage14['children'],
        ];
    }

    /**
     * منابعِ مرحلهٔ ۱۴ (۱۴/۱۲). حادثه، قرارداد، صورت‌جلسه، تیکت، بازپرداخت و خروجی خصوصیِ قربانی‌اند و در هر دو مجموعه
     * سنجیده می‌شوند؛ سرویس، نگهبان، صندوق و دفترچه مالِ کلِ مجتمع‌اند و نشانشان فقط در «ب» است.
     *
     * @return array{targets: array<string, int>, markers: list<string>, children: array<string, list<int>>}
     */
    private function stage14Records(Complex $complex, Unit $unit, User $resident, User $manager, Bill $bill, Payment $payment, string $tag): array
    {
        $file = function (string $name, string $content) use ($tag): string {
            $path = "stage14/{$tag}-{$name}";
            Storage::disk('local')->put($path, "{$tag}-{$content}");

            return $path;
        };
        $today = now()->toDateString();
        // تصویرِ پروفایل؛ محتوایش نشان نیست چون `dualInA` با عضویتِ واقعی در «ب» حقِ دیدنش را دارد (`ALLOWED_2XX`)
        Storage::disk('local')->put($avatar = "avatars/{$tag}.jpg", 'avatar');
        $resident->forceFill(['avatar_path' => $avatar])->save();

        $service = $this->forged(new PeriodicService, [
            'complex_id' => $complex->id, 'title' => "{$tag}-SERVICE-PLAN", 'category' => 'cleaning', 'repeat' => PeriodicService::ONCE,
            'start_date' => $today, 'start_time' => '09:00', 'admin_note' => "{$tag}-SERVICE-NOTE",
            'attachment_path' => $file('service.jpg', 'SERVICE-FILE'), 'attachment_name' => 'service.jpg',
        ]);
        $guard = $this->forged(new ComplexGuard, ['complex_id' => $complex->id, 'name' => "{$tag}-GUARD"]);
        $guardPerson = $this->forged(new GuardPerson, [
            'complex_id' => $complex->id, 'complex_guard_id' => $guard->getKey(), 'name' => "{$tag}-GUARD", 'phone' => '09350000001', 'show_phone' => false, 'photo_path' => $file('guard.jpg', 'GUARD-FILE'),
        ]);
        $incident = $this->forged(new Incident, [
            'complex_id' => $complex->id, 'reporter_id' => $resident->id, 'unit_id' => $unit->id, 'title' => "{$tag}-INCIDENT",
            'category' => 'water', 'description' => "{$tag}-INCIDENT-BODY", 'occurred_on' => $today, 'visibility' => Incident::MANAGERS,
        ]);
        $incidentFile = $this->forged(new IncidentAttachment, ['incident_id' => $incident->getKey(), 'attachment_path' => $file('incident.jpg', 'INCIDENT-FILE'), 'attachment_name' => 'incident.jpg']);
        // ۱۶/۱۰: شکایت با گفت‌وگو، آیین‌نامه، مشاع و رزروِ خصوصی
        $complaint = $this->forged(new Incident, [
            'complex_id' => $complex->id, 'kind' => 'complaint', 'reporter_id' => $resident->id, 'unit_id' => $unit->id, 'title' => "{$tag}-COMPLAINT",
            'category' => 'noise', 'description' => "{$tag}-COMPLAINT-BODY", 'occurred_on' => $today, 'visibility' => Incident::MANAGERS,
        ]);
        $complaintFile = $this->forged(new IncidentAttachment, ['incident_id' => $complaint->getKey(), 'attachment_path' => $file('complaint.jpg', 'COMPLAINT-FILE'), 'attachment_name' => 'complaint.jpg']);
        $this->forged(new IncidentMessage, ['incident_id' => $complaint->getKey(), 'member_id' => $resident->id, 'author_id' => $resident->id, 'by_manager' => false, 'body' => "{$tag}-COMPLAINT-MESSAGE"]);
        $rule = $this->forged(new RuleEntry, ['complex_id' => $complex->id, 'kind' => 'rule', 'title' => "{$tag}-RULE", 'body' => 'متن']);
        $amenity = $this->forged(new Amenity(['name' => "{$tag}-AMENITY", 'kind' => 'gym', 'schedule' => [0 => ['from' => '08:00', 'to' => '20:00']], 'slot_minutes' => 60, 'capacity' => 1, 'slots_per_day' => 1, 'advance_days' => 14, 'is_active' => true]), ['complex_id' => $complex->id]);
        $booking = $this->forged(new AmenityBooking, [
            'complex_id' => $complex->id, 'amenity_id' => $amenity->getKey(), 'user_id' => $resident->id, 'unit_id' => $unit->id,
            'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHour(), 'status' => 'booked', 'seat_key' => "{$tag}:1", 'cancel_reason' => "{$tag}-BOOKING",
        ]);
        $ownedFile = fn (string $owner, int $id, string $name) => $this->forged(new ComplexFile, [
            'complex_id' => $complex->id, 'owner_type' => $owner, 'owner_id' => $id, 'kind' => 'image', 'path' => $file($name.'.jpg', strtoupper($name).'-FILE'), 'name' => $name.'.jpg', 'size' => 1,
        ]);
        $ruleFile = $ownedFile('rule', (int) $rule->getKey(), 'rule');
        $amenityFile = $ownedFile('amenity', (int) $amenity->getKey(), 'amenity');
        // ۱۶/۱۱: قراردادِ یک نفر نزدِ مدیر، و فضای تبلیغاتی با رزروش
        $folder = $this->forged(new DocumentFolder, ['complex_id' => $complex->id, 'shelf' => 'contract', 'owner_id' => $resident->id, 'name' => "{$tag}-CONTRACT-FOLDER"]);
        $contractFile = $ownedFile('contract', $resident->id, 'contract');
        $this->forged(new ContractTerm, ['complex_id' => $complex->id, 'user_id' => $resident->id, 'unit_id' => $unit->id, 'note' => "{$tag}-CONTRACT-NOTE"]);
        $space = $this->forged(new AdSpace(['name' => "{$tag}-AD-SPACE", 'is_active' => true]), ['complex_id' => $complex->id]);
        $adBooking = $this->forged(new AdBooking(['brand' => "{$tag}-AD-BRAND", 'contact_phone' => '02100000009', 'starts_on' => $today, 'ends_on' => $today]), ['complex_id' => $complex->id, 'ad_space_id' => $space->getKey()]);
        $adPayment = $this->forged(new AdPayment(['amount_rial' => 10000, 'paid_on' => $today, 'note' => "{$tag}-AD-PAYMENT"]), ['complex_id' => $complex->id, 'ad_booking_id' => $adBooking->getKey()]);
        $adFile = $ownedFile('ad_space', (int) $space->getKey(), 'ad');
        // «جزئیات ۴»: رزروِ واحد با سفارشش، پیوستِ اطلاعیه و سندِ خروجی
        $reservation = $this->forged(new AdReservation, [
            'complex_id' => $complex->id, 'ad_space_id' => $space->getKey(), 'unit_id' => $unit->id, 'user_id' => $resident->id, 'place_no' => 1, 'status' => AdReservation::REVIEW,
            'amount_rial' => 10000, 'days' => 30, 'title' => "{$tag}-AD-RESERVATION",
        ]);
        $adOrder = $this->forged(new AdOrder, [
            'complex_id' => $complex->id, 'ad_reservation_id' => $reservation->getKey(), 'user_id' => $resident->id, 'method' => AdOrder::RECEIPT, 'status' => AdOrder::PENDING, 'amount_rial' => 10000,
        ]);
        $announcementFile = $ownedFile('announcement', (int) Announcement::withoutGlobalScopes()->where('complex_id', $complex->id)->value('id'), 'announcement');
        $document = $this->forged(new GeneratedDocument, ['complex_id' => $complex->id, 'user_id' => $manager->id, 'type' => 'bills-bundle', 'title' => "{$tag}-DOCUMENT", 'status' => 'ready', 'path' => $file('bundle.pdf', 'DOCUMENT-FILE')]);
        $ticket = $this->forged(new SupportTicket, [
            'user_id' => $resident->id, 'complex_id' => $complex->id, 'title' => "{$tag}-TICKET", 'topic' => 'account', 'status' => 'new', 'priority' => 'normal', 'last_activity_at' => now(),
        ]);
        $ticketMessage = $this->forged(new SupportTicketMessage, [
            'support_ticket_id' => $ticket->getKey(), 'author_id' => $resident->id, 'kind' => SupportTicketMessage::REPLY, 'visibility' => SupportTicketMessage::PUBLIC,
            'body' => "{$tag}-TICKET-BODY", 'attachment_path' => $file('ticket.jpg', 'TICKET-FILE'), 'attachment_name' => 'ticket.jpg',
        ]);
        // قبضِ صادرشده و فایلش (۱۶/۸)؛ سهمِ همین واحد از همان قبض است
        $batch = $this->forged(new BillBatch, [
            'complex_id' => $complex->id, 'kind' => 'bill', 'type' => 'other', 'title' => "{$tag}-BILL-TITLE", 'period' => $bill->period, 'total_amount' => 1000,
            'split_method' => 'equal', 'payer' => 'owner', 'due_date' => $today, 'issued_at' => now(), 'created_by' => $manager->id,
        ]);
        $bill->forceFill(['batch_id' => $batch->getKey()])->save();
        $billFile = $this->forged(new BillFile, ['complex_id' => $complex->id, 'batch_id' => $batch->getKey(), 'path' => $file('bill.jpg', 'BILL-FILE'), 'name' => 'bill.jpg']);
        $paymentFile = $this->forged(new PaymentFile, ['complex_id' => $complex->id, 'payment_id' => $payment->id, 'path' => $file('receipt2.jpg', 'RECEIPT-FILE-2'), 'name' => 'r.jpg']);
        $contact = $this->forged(new PhoneBookContact, ['complex_id' => $complex->id, 'category' => 'other', 'name' => "{$tag}-CONTACT", 'phone' => '09350000002']);
        $refund = $this->forged(new Refund, [
            'complex_id' => $complex->id, 'unit_id' => $unit->id, 'user_id' => $resident->id, 'bill_id' => $bill->id, 'payment_id' => $payment->id,
            'amount' => 1000, 'reason' => 'overpaid', 'note' => "{$tag}-REFUND",
        ]);
        $export = $this->forged(new UnitExport, [
            'user_id' => $resident->id, 'complex_id' => $complex->id, 'status' => UnitExport::COMPLETED,
            'path' => $file('export.zip', 'EXPORT-FILE'), 'size' => 10, 'expires_at' => now()->addDay(),
        ]);

        return [
            'targets' => [
                'service' => (int) $service->getKey(), 'guard' => (int) $guard->getKey(), 'guardPerson' => (int) $guardPerson->getKey(),
                'incident' => (int) $incident->getKey(), 'incidentFile' => (int) $incidentFile->getKey(),
                'complaint' => (int) $complaint->getKey(), 'complaintFile' => (int) $complaintFile->getKey(), 'ruleEntry' => (int) $rule->getKey(), 'ruleFile' => (int) $ruleFile->getKey(),
                'amenity' => (int) $amenity->getKey(), 'amenityFile' => (int) $amenityFile->getKey(), 'booking' => (int) $booking->getKey(),
                'person' => $resident->id, 'shelf' => 'person-'.$resident->id, 'folder' => (int) $folder->getKey(), 'contractFile' => (int) $contractFile->getKey(),
                'space' => (int) $space->getKey(), 'adBooking' => (int) $adBooking->getKey(), 'adFile' => (int) $adFile->getKey(), 'adPayment' => (int) $adPayment->getKey(),
                'reservation' => (int) $reservation->getKey(), 'order' => (string) $adOrder->getAttribute('public_id'), 'announcementFile' => (int) $announcementFile->getKey(), 'document' => (int) $document->getKey(),
                'ticket' => (int) $ticket->getKey(), 'ticketMessage' => (int) $ticketMessage->getKey(),
                'contact' => (int) $contact->getKey(), 'batch' => (int) $batch->getKey(), 'file' => (int) $billFile->getKey(), 'paymentFile' => (int) $paymentFile->getKey(), 'refund' => (int) $refund->getKey(),
                'export' => (int) $export->getKey(), 'user' => $resident->id,
            ],
            'markers' => [
                "{$tag}-INCIDENT", "{$tag}-COMPLAINT", "{$tag}-BOOKING", "{$tag}-CONTRACT", "{$tag}-AD-SPACE", "{$tag}-AD-BRAND", "{$tag}-AD-PAYMENT", "{$tag}-AD-RESERVATION", "{$tag}-DOCUMENT", "{$tag}-TICKET", "{$tag}-REFUND", "{$tag}-EXPORT-FILE",
                ...($tag === 'ZQB' ? ["{$tag}-SERVICE-PLAN", "{$tag}-SERVICE-NOTE", "{$tag}-SERVICE-FILE", "{$tag}-GUARD", "{$tag}-FUND-REASON", "{$tag}-CONTACT", "{$tag}-RULE", "{$tag}-AMENITY"] : []),
            ],
            'children' => [
                'reporter_id' => [$resident->id], 'incident_id' => [(int) $incident->getKey(), (int) $complaint->getKey()], 'amenity_id' => [(int) $amenity->getKey()], 'owner_id' => [(int) $rule->getKey(), (int) $amenity->getKey(), $resident->id],
                'ad_space_id' => [(int) $space->getKey()], 'ad_reservation_id' => [(int) $reservation->getKey()], 'ad_booking_id' => [(int) $adBooking->getKey()], 'support_ticket_id' => [(int) $ticket->getKey()],
            ],
        ];
    }

    /**
     * ردیفِ جهانِ آزمون، با ستون‌هایی که عمداً mass-assignable نیستند.
     *
     * @template TModel of Model
     *
     * @param  TModel  $row
     * @param  array<string, mixed>  $attributes
     * @return TModel
     */
    private function forged(Model $row, array $attributes): Model
    {
        $row->forceFill($attributes)->save();

        return $row;
    }

    private function message(Complex $complex, int $conversationId, User $author, string $body, ?string $attachment): Message
    {
        return Message::withoutGlobalScopes()->create([
            'complex_id' => $complex->id, 'conversation_id' => $conversationId, 'user_id' => $author->id,
            'body' => $body, 'client_id' => (string) Str::uuid(), 'author_name' => $author->name,
            'attachment_path' => $attachment, 'attachment_name' => $attachment ? 'file.jpg' : null,
            'attachment_kind' => $attachment ? 'image' : null,
        ]);
    }

    private function complex(string $name): Complex
    {
        return Complex::create([
            // تجاری: قرارداد، اجاره و تبلیغات فقط آن‌جاست و بقیه در هر دو نوع هست (۱۶/۱۱)
            'type' => 'commercial', 'name' => $name, 'slug' => 'bola-'.Str::random(8), 'currency' => 'toman',
            'charge_due_day' => 10, 'payment_gateway' => 'fake', 'messenger_enabled' => true,
        ]);
    }

    private function user(UserRole $role, string $phone, ?int $complexId, string $name): User
    {
        return User::create([
            'complex_id' => $complexId, 'name' => $name, 'phone' => $phone, 'role' => $role,
            'password' => Hash::make('secret123'), 'is_active' => true, 'can_message' => true,
        ]);
    }

    private function unit(Complex $complex, string $number, User $resident): Unit
    {
        $unit = Unit::withoutGlobalScopes()->create([
            'complex_id' => $complex->id, 'unit_number' => $number, 'floor' => 1, 'area' => 100,
            'residents_count' => 2, 'coefficient' => 1, 'occupancy_status' => OccupancyStatus::OwnerOccupied,
        ]);
        app(TenureService::class)->open($unit, $resident, ResidentRelation::Owner, 100, now()->subYear());

        return $unit;
    }

    /** @param  array<string, int|string>  $targets */
    private function assertOwnersReach(User $resident, User $manager, array $targets): void
    {
        foreach ([
            [$resident, "/api/v1/my-bills/{$targets['bill']}"],
            [$resident, "/api/v1/messenger/conversations/{$targets['conversation']}/messages"],
            [$manager, "/api/v1/units/{$targets['unit']}"],
            // ۱۴/۱۲: منابعِ مرحلهٔ ۱۴ هم واقعی‌اند، نه شناسه‌ی ساختگی که همیشه ۴۰۴ بدهد
            [$resident, "/api/v1/incidents/{$targets['incident']}"],
            [$resident, "/api/v1/incidents/{$targets['incident']}/attachments/{$targets['incidentFile']}"],
            [$resident, "/api/v1/complaints/{$targets['complaint']}"],
            [$resident, "/api/v1/complaints/{$targets['complaint']}/attachments/{$targets['complaintFile']}"],
            [$resident, "/api/v1/rules/files/{$targets['ruleFile']}"],
            [$resident, "/api/v1/amenities/{$targets['amenity']}"],
            [$resident, "/api/v1/amenities/files/{$targets['amenityFile']}"],
            [$manager, "/api/v1/amenities/{$targets['amenity']}/bookings"],
            [$resident, "/api/v1/support/tickets/{$targets['ticket']}"],
            [$resident, "/api/v1/support/tickets/{$targets['ticket']}/messages/{$targets['ticketMessage']}/attachment"],
            [$manager, "/api/v1/contracts/people/{$targets['person']}"],
            [$manager, "/api/v1/contracts/shelves/{$targets['shelf']}?folder={$targets['folder']}"],
            [$manager, "/api/v1/contracts/shelves/{$targets['shelf']}/files/{$targets['contractFile']}"],
            [$manager, "/api/v1/ad-spaces/{$targets['space']}"],
            [$manager, "/api/v1/ad-spaces/files/{$targets['adFile']}"],
            [$resident, "/api/v1/unit-exports/{$targets['export']}/download"],
            [$manager, "/api/v1/services/{$targets['service']}/details"],
        ] as [$owner, $uri]) {
            $this->as($owner)->getJson($uri)->assertOk();
        }
    }

    /* ── جارو ───────────────────────────────────────────────────────────── */

    /** @return list<Route> */
    private function apiRoutes(): array
    {
        $routes = [];
        foreach (RouteFacade::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }
            // مسیرهای مهمان در `EndpointInventoryTest` سیاهه دارند؛ این‌جا فقط مسیرهای واردشده
            if (! in_array('auth', $route->gatherMiddleware(), true)) {
                continue;
            }
            // حذفِ مجتمع پارامتر ندارد و مجتمعِ خودِ مهاجم را می‌بندد؛ پس از آن هیچ زمینه‌ای برای باقیِ جارو نمی‌ماند.
            // آزمونِ خودش: `test_deleting_a_complex_ignores_a_foreign_id_in_the_body`
            if ($route->getName() === 'api.complex.destroy') {
                continue;
            }
            $routes[] = $route;
        }

        return $routes;
    }

    /**
     * کدام مهاجم روی کدام مجموعه. مدیرِ الف مدیرِ همسایه‌ی خودش است؛ پس روی
     * «الف۲» فقط مسیرهای **حسابیِ** او (دستگاه، نشست، اعلانِ شخصی، دعوتِ او).
     */
    private function applies(Route $route, string $actor, string $set): bool
    {
        /*
         * مهاجمِ چندمجتمعی فقط روی مجتمعی که زمینه‌اش **نیست**: `dualInB` در ب ساکن است و گروه و اطلاعیه‌ی ب حقِ
         * اوست؛ `dualInA` مدیرِ الف است و دادهٔ الف حقِ او. روی مجتمعِ دیگر — با وجودِ عضویتِ واقعی — همه‌چیز.
         */
        if ($actor === 'dualInA' || $actor === 'dualInB') {
            /*
             * ⚠️ تعویضِ زمینه نه: او واقعاً عضوِ مجتمعِ دیگر است و رفتن به آن حقِ اوست (پیش‌فرضِ حسابش را عوض
             * می‌کند). دورِ اولِ این جارو همین را نشان داد — پس از تعویض، باقیِ درخواست‌ها در زمینه‌ی تازه رفتند و
             * «نقض» ساختگی بود. هر درخواستِ این دو مهاجم سربرگِ زمینه‌اش هم سنجیده می‌شود (`$contexts`).
             */
            return $set === ($actor === 'dualInA' ? 'b' : 'a2') && $route->uri() !== 'api/v1/account/context';
        }
        if ($set === 'b') {
            return true;
        }
        if ($actor === 'formerB') {
            return false;
        }

        $params = $route->parameterNames();
        if ($params === []) {
            // فهرست‌ها: ساکن و حسابِ اولیه نشانِ خصوصیِ همسایه را نبینند
            return $actor !== 'managerA' && in_array('GET', $route->methods(), true);
        }

        $personal = ['device', 'session', 'id', 'invitation', 'reminder'];
        if ($actor === 'managerA') {
            return array_diff($params, $personal) === [] && ! str_starts_with($route->uri(), 'api/v1/sent-invitations')
                && ! str_starts_with($route->uri(), 'api/v1/join-requests');
        }

        return true;
    }

    /** نامِ پارامتر در جهانِ آزمون: `attachment` و `message` در هر منبع ردیفِ جدول دیگری است */
    private function targetKey(Route $route, string $name): ?string
    {
        $uri = substr($route->uri(), 7);

        return match (true) {
            $name === 'invitation' && str_starts_with($uri, 'join-requests') => 'join',
            $name === 'file' && str_starts_with($uri, 'contracts') => 'contractFile',
            $name === 'file' && str_starts_with($uri, 'announcements') => 'announcementFile',
            $name === 'file' && (str_starts_with($uri, 'ad-spaces') || str_starts_with($uri, 'my-ad-spaces')) => 'adFile',
            $name === 'booking' && str_starts_with($uri, 'ad-spaces') => 'adBooking',
            $name === 'payment' && str_starts_with($uri, 'ad-spaces') => 'adPayment',
            $name === 'attachment' && str_starts_with($uri, 'incidents') => 'incidentFile',
            $name === 'case' => str_starts_with($uri, 'complaints') ? 'complaint' : 'incident',
            $name === 'attachment' && str_starts_with($uri, 'complaints') => 'complaintFile',
            $name === 'entry' && str_starts_with($uri, 'rules') => 'ruleEntry',
            $name === 'file' && str_starts_with($uri, 'rules') => 'ruleFile',
            $name === 'file' && str_starts_with($uri, 'amenities') => 'amenityFile',
            $name === 'message' && str_starts_with($uri, 'support/tickets') => 'ticketMessage',
            default => $name,
        };
    }

    private function fill(Route $route, string $set): ?string
    {
        $uri = '/'.$route->uri();

        foreach ($route->parameterNames() as $name) {
            $key = $this->targetKey($route, $name);

            $value = $key !== null ? ($this->targets[$set][$key] ?? null) : 999999;
            if ($value === null && str_contains($route->uri(), 'system/')) {
                $value = 999999;
            }
            if ($value === null) {
                // پارامترِ بی‌منبع (مثلِ `slug` ِ عمومی): شناسه‌ی ساختگی، باز هم نباید ۲xx شود
                $value = 999999;
            }

            $uri = preg_replace('/\{'.$name.'\??\}/', (string) $value, $uri);
        }

        return $uri;
    }

    /** @return list<string> */
    private function methodsOf(Route $route): array
    {
        return array_values(array_diff($route->methods(), ['HEAD']));
    }

    private function hit(User $actor, string $method, string $uri, string $set, bool $attackerSide = false): TestResponse
    {
        $t = $this->targets[$set];
        if ($attackerSide) {
            // همان بدنه، ولی شناسه‌ها از سمتِ خودِ مهاجم: معتبر برای اعتبارسنجی
            $t = ['unit' => $this->attackerUnit, 'member' => $actor->id, 'bill' => $t['bill'], 'message' => $t['message'], 'option' => $t['option'] ?? 999999];
        }
        // شناسه‌های قربانی در بدنه هم: هیچ‌کدام به‌تنهایی نباید اختیار بسازد
        $body = [
            'title' => 'آزمون', 'body' => 'آزمون', 'description' => 'آزمون', 'amount' => 1000,
            'reason' => 'دلیل آزمون دسترسی', 'note' => 'یادداشت آزمون', 'status' => 'resolved', 'priority' => 'high',
            'emoji' => '👍', 'code' => '123456', 'role' => 'tenant', 'name' => 'آزمون', 'comment' => 'نظر',
            'resolution' => 'dismissed', 'option_id' => $t['option'] ?? 999999, 'unit_id' => $t['unit'],
            'complex_id' => $set === 'b' && ! $attackerSide ? $this->b->id : $this->a->id,
            'community_id' => $set === 'b' && ! $attackerSide ? $this->b->id : $this->a->id,
            'account_id' => $t['member'], 'user_id' => $t['member'], 'bill_id' => $t['bill'], 'up_to' => $t['message'],
            'client_id' => (string) Str::uuid(), 'new_owner_id' => $t['member'], 'assigned_to' => $t['member'],
        ];

        return $this->as($actor)->withConfirmedPassword()->json($method, $uri, $body);
    }

    /** هشِ ردیف‌های قربانی در **هر** جدولی که ستونِ مالکیت دارد. */
    private function snapshot(string $set): string
    {
        $parts = [];
        foreach ($this->columns as $table => $columns) {
            if (in_array($table, ['audit_logs', 'login_events', 'sessions', 'cache', 'cache_locks', 'jobs', 'error_events'], true)) {
                continue;
            }
            foreach ($this->ownership[$set] as $column => $ids) {
                if (! in_array($column, $columns, true)) {
                    continue;
                }
                $rows = DB::table($table)->whereIn($column, $ids)->orderBy($columns[0])->get();
                $parts[] = $table.'.'.$column.':'.md5((string) json_encode($rows));
            }
        }

        return md5(implode('|', $parts));
    }

    /**
     * متنِ پاسخ برای جست‌وجوی نشان. فایلِ سروشده (`StreamedResponse`) نه JSON دارد نه `getContent`؛ از ۱۴/۱۲ که منابعِ
     * فایل‌دار واقعی‌اند، محتوای فایل هم باید خوانده شود تا نشانِ داخلِ فایل دیده شود.
     */
    private function bodyOf(TestResponse $response): string
    {
        if ($response->baseResponse instanceof StreamedResponse) {
            return $response->streamedContent();
        }

        if ($response->baseResponse instanceof BinaryFileResponse) {
            return (string) file_get_contents($response->baseResponse->getFile()->getPathname());
        }

        return (string) json_encode($response->json() ?? [], JSON_UNESCAPED_UNICODE).$response->getContent();
    }

    private function codeOf(TestResponse $response): mixed
    {
        return $response->baseResponse instanceof StreamedResponse || $response->baseResponse instanceof BinaryFileResponse ? null : $response->json('code');
    }

    private function as(User $user): static
    {
        app(TenantContext::class)->set(null);
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user->fresh());
    }
}
