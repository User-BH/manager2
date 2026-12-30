<?php

namespace Database\Seeders;

use App\Enums\AnnouncementAudience;
use App\Enums\ComplexType;
use App\Enums\ContactCategory;
use App\Enums\ExpenseCategory;
use App\Enums\IncidentCategory;
use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Enums\OccupancyStatus;
use App\Enums\ResidentRelation;
use App\Enums\ServiceCategory;
use App\Enums\SubscriptionPlan;
use App\Enums\UserRole;
use App\Models\AdBooking;
use App\Models\AdSpace;
use App\Models\Announcement;
use App\Models\Building;
use App\Models\Complex;
use App\Models\ComplexGuard;
use App\Models\ComplexInvitation;
use App\Models\ComplexMembership;
use App\Models\Expense;
use App\Models\GuardPerson;
use App\Models\Incident;
use App\Models\Income;
use App\Models\Message;
use App\Models\PeriodicService;
use App\Models\PhoneBookContact;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Unit;
use App\Models\UnitTenure;
use App\Models\User;
use App\Services\Account\Membership;
use App\Services\Account\MembershipLedger;
use App\Services\Auth\SessionRegistry;
use App\Services\Charge\BillIssuer;
use App\Services\Operations\AdTariff;
use App\Support\Audit;
use App\Support\DemoTwin;
use App\Support\Information\UnitNumber;
use App\Support\Jalali;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * دادهٔ نمونه‌ی Preview (مرحلهٔ ۱۳ · فاز ۱؛ ساختارِ نهاییِ «دستورِ اجراییِ جامع» = «حفره ها۲»، ۲۰۲۶-۱۰-۲۶، بخشِ چهارم).
 *
 * چهار حسابِ آزمایشی، همه با نام کاربری و بی شماره‌ی موبایل (شماره‌ای رزرو نمی‌شود و پیامکی نمی‌رود):
 *
 *   demo.initial «داشبوردِ آزمایشیِ ثبت‌نامِ اولیه»: Account ِ مستقل **بی هیچ عضویت** — با هر ورود به داشبوردِ اولیه
 *                می‌رسد و مسیرهای واقعیِ بی‌عضویت (درخواستِ پیوستن، خرید) را می‌آزماید (بندِ ۴.۱)
 *   demo.single  «داشبوردِ آزمایشیِ تک‌مجتمعی» (Single-community test dashboard): دقیقاً یک عضویت، مستأجرِ واحدِ ۱ در
 *                مجتمعِ تجاریِ پیشرفته — همان مجتمعی که `demo.multi` مدیرش است، تا کارِ مدیر در داشبوردِ واحد دیده شود
 *                («جزئیات ۳»، بندِ ۱۶)
 *   demo.multi   «داشبوردِ آزمایشیِ چندمجتمعی» (Multi-community test dashboard): یک Account با شش عضویتِ مستقل (بندِ ۴.۳؛ ششم از «جزئیات ۳»):
 *                  ۱ مسکونی · پایه · مدیر        ۲ مسکونی · حرفه‌ای · مدیر (۵۰ واحد)
 *                  ۳ تجاری · پایه · واحد          ۴ تجاری · حرفه‌ای · واحد        ۵ تجاری · پیشرفته · مدیر
 *                  ۶ مسکونی · پیشرفته · واحد (مستأجر)
 *                و یک کارتِ هفتم در همان فهرست: مسکونی · حرفه‌ای · واحد (مستأجر)، در **همان** مجتمعِ سطرِ ۲ («جزئیات ۵»،
 *                بندِ ۱۳). یک حساب در یک مجتمع دو نقش ندارد، پس این کارت حسابِ جفتِ `DemoTwin` است.
 *   demo.admin   «سوپر ادمینِ آزمایشی» برای بررسیِ قابلیت‌های مدیریتی، فقط در Preview (بندِ ۴.۵)
 *
 * ⚠️ تا ۲۰۲۶-۱۰-۲۵ داشبوردِ اولیه «وضعیت، نه حساب» بود و `demo.initial` غیرفعال می‌شد. «حفره ها۲» (بندِ ۳.۱) صریحاً
 * همین را رد کرد: سناریوی اولیه باید حسابِ قابلِ ورودِ خودش را داشته باشد.
 *
 * 🔴 قاعده‌ها:
 * - همه‌چیز `is_demo` می‌گیرد — نشانگرِ سمتِ سرور؛ هیچ مسیرِ API آن را نمی‌نویسد.
 * - **idempotent**: اجرای دوباره چیزِ تکراری نمی‌سازد و رمزِ حسابی را که هست هرگز عوض نمی‌کند. هر چه نیست ساخته
 *   می‌شود؛ رمزِ حسابِ تازه تصادفی است و فقط یک بار به خروجیِ فرمان می‌رود (`issued()`) — نه در مخزن، نه در لاگ، نه در
 *   پایگاه‌داده جز به شکلِ hash.
 * - حسابی که هست ولی غیرفعال است خودبه‌خود فعال نمی‌شود (شاید سوپر ادمینِ آزمایشی عمداً بسته باشدش)؛ `dormant()` گزارشش
 *   می‌دهد و بازگرداندن با `restore()` (فرمانِ `preview:reset-account`) است — صریح و برای همان یک حساب.
 * - حساب‌های ساختارِ پیشینِ ۱۳/۱ (`LEGACY`) اگر روی پایگاه‌داده‌ای مانده باشند **غیرفعال** می‌شوند، نه حذف؛ فرمان
 *   گزارششان می‌دهد و `preview:reset` پاکشان می‌کند.
 * - روی Production اجرا نمی‌شود.
 * - اشتراک‌ها «اهدای نمونه» با روشِ `manual` و مبلغِ صفرند: هیچ پرداخت، درگاه یا پولِ واقعی‌ای در کار نیست.
 */
class PreviewSeeder extends Seeder
{
    /** نام‌های کاربریِ چهار حساب — برای فرمان، آزمون و مستندات */
    public const INITIAL = 'demo.initial';

    public const SINGLE = 'demo.single';

    public const MULTI = 'demo.multi';

    public const ADMIN = 'demo.admin';

    public const ACCOUNTS = [self::INITIAL, self::SINGLE, self::MULTI, self::ADMIN];

    /** حساب‌های ساختارِ پیشینِ ۱۳/۱ که دیگر در سند نیستند */
    public const LEGACY = ['demo.unit', 'demo.manager'];

    /** مجتمعِ حسابِ تک‌مجتمعی: همان مجتمعِ تجاریِ پیشرفته‌ی حسابِ چندمجتمعی */
    public const SINGLE_CONTEXT = 'demo-com-advanced';

    public const SINGLE_ROLE = UserRole::Tenant;

    /** مجتمعِ ساختارِ پیشینِ حسابِ تک‌مجتمعی؛ روی پایگاه‌داده‌ی مانده سطرِ ششم می‌شود */
    private const FORMER_SINGLE = 'demo-single';

    /**
     * مجتمع‌های آزمایشی. `plan` همان slug ِ پلن‌های پیش‌فرض است: basic = پایه، plus = حرفه‌ای، business = سطحِ سوم
     * («پیشرفته» ِ اسناد). `role` نقشِ **حسابِ چندمجتمعی** در همان مجتمع است: مدیر (`ComplexAdmin`) یا واحد (`Owner` و `Tenant`).
     * پنج سطرِ اول دقیقاً جدولِ بندِ ۱.۲ و به همان ترتیب‌اند؛ سطرِ ششم از «جزئیات ۳» آمد (بندِ ۱۶).
     *
     * @var array<string, array{name: string, type: ComplexType, plan: string, role: UserRole}>
     */
    public const CONTEXTS = [
        'demo-res-basic' => ['name' => 'مجتمع مسکونی آزمایشی ۱ (پایه)', 'type' => ComplexType::Residential, 'plan' => 'basic', 'role' => UserRole::ComplexAdmin],
        'demo-res-pro' => ['name' => 'مجتمع مسکونی آزمایشی ۲ (حرفه‌ای)', 'type' => ComplexType::Residential, 'plan' => 'plus', 'role' => UserRole::ComplexAdmin],
        'demo-com-basic' => ['name' => 'مجتمع تجاری آزمایشی ۳ (پایه)', 'type' => ComplexType::Commercial, 'plan' => 'basic', 'role' => UserRole::Owner],
        'demo-com-pro' => ['name' => 'مجتمع تجاری آزمایشی ۴ (حرفه‌ای)', 'type' => ComplexType::Commercial, 'plan' => 'plus', 'role' => UserRole::Owner],
        'demo-com-advanced' => ['name' => 'مجتمع تجاری آزمایشی ۵ (پیشرفته)', 'type' => ComplexType::Commercial, 'plan' => 'business', 'role' => UserRole::ComplexAdmin],
        'demo-res-advanced' => ['name' => 'مجتمع مسکونی آزمایشی ۶ (پیشرفته)', 'type' => ComplexType::Residential, 'plan' => 'business', 'role' => UserRole::Tenant],
    ];

    /** مجتمعی که شمارِ واحدش برای آزمودنِ فهرست‌های بلند زیاد است («جزئیات ۴»، بندِ ۳) */
    public const LARGE_CONTEXT = 'demo-res-pro';

    public const LARGE_UNITS = 50;

    /** مجتمعی که `demo.multi` مدیرش است و جفتش مستأجرِ واحدِ ۲ ِ آن */
    public const TWIN_CONTEXT = 'demo-res-pro';

    private const TWIN_UNIT = '2';

    /** @var list<array{label: string, username: string, password: string}> */
    private array $issued = [];

    /** @var list<string> */
    private array $retired = [];

    /** @var array<string, User|null> مجتمع‌هایی که همین اجرا ساخت، با مدیرِ نمونه‌شان */
    private array $built = [];

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('PreviewSeeder روی محصول اجرا نمی‌شود: دادهٔ آزمایشی فقط روی Preview است.');
        }

        $this->retireLegacy();
        $moved = $this->adoptFormerSingle();

        $reopened = $this->replaceClosed();

        $complexes = [];
        foreach (self::CONTEXTS as $slug => $spec) {
            $complexes[$slug] = Complex::where('slug', $slug)->first() ?? $this->buildComplex($slug, $spec);
        }
        $this->growUnits($complexes[self::LARGE_CONTEXT]);
        foreach ($complexes as $complex) {
            $this->fitUnits($complex);
        }

        $this->persona(self::ADMIN, 'سوپر ادمین آزمایشی', UserRole::SuperAdmin, null);

        // بی مجتمع و بی عضویت: همان نقش و حالتی که ثبت‌نامِ واقعی می‌دهد (`AuthController::registerVerify`)
        $this->persona(self::INITIAL, 'داشبورد آزمایشی ثبت‌نام اولیه', UserRole::Owner, null);

        // زمینه‌ی اولِ جدول زمینه‌ی پیش‌فرضِ حساب است؛ بقیه عضویتِ مستقلِ همان Account
        $slugs = array_keys(self::CONTEXTS);
        $first = array_shift($slugs);
        $multi = $this->persona(self::MULTI, 'داشبورد آزمایشی چندمجتمعی', self::CONTEXTS[$first]['role'], $complexes[$first]);
        foreach ($slugs as $slug) {
            $this->ensureMembership($multi, $complexes[$slug], self::CONTEXTS[$slug]['role']);
        }
        foreach (self::CONTEXTS as $slug => $spec) {
            if ($spec['role'] !== UserRole::ComplexAdmin) {
                $this->ensureResident($multi, $complexes[$slug], $spec['role'], '1');
            }
        }
        if ($reopened) {
            $this->restoreMemberships($multi);
        }
        $this->ensureTwin($complexes[self::TWIN_CONTEXT]);

        $single = $this->persona(self::SINGLE, 'داشبورد آزمایشی تک‌مجتمعی', self::SINGLE_ROLE, $complexes[self::SINGLE_CONTEXT]);
        $placed = ComplexMembership::where('user_id', $single->id)->where('complex_id', $complexes[self::SINGLE_CONTEXT]->id)
            ->where('role', self::SINGLE_ROLE)->where('status', ComplexMembership::ACTIVE)->exists();
        if ($moved || ! $placed) {
            // یک اجرای نیمه‌کاره هم همین‌جا کامل می‌شود: حسابِ تک‌مجتمعی همیشه واحدِ همان مجتمعی است که `demo.multi` مدیرش است
            $this->restoreMemberships($single);
            if (! AdSpace::query()->where('complex_id', $complexes[self::SINGLE_CONTEXT]->id)->exists()) {
                $this->sampleAds($complexes[self::SINGLE_CONTEXT]);
            }
        } else {
            $this->ensureResident($single, $complexes[self::SINGLE_CONTEXT], self::SINGLE_ROLE, '1');
        }
        $this->openAdsToUnits($complexes[self::SINGLE_CONTEXT]);

        // پس از نشستنِ حساب‌های آزمایشی: قبضِ «اول مستأجر» به نامِ خودشان می‌افتد
        foreach ($this->built as $slug => $admin) {
            app(BillIssuer::class)->issue($complexes[$slug], [
                'type' => 'charge', 'total_amount' => 20_000_000, 'split_method' => 'area', 'all_units' => true,
                'payer' => 'tenant_first', 'due_date' => now()->addDays(10)->toDateString(),
            ], $admin);
        }

        // پیامِ گروه در زمینه‌هایی که مدیرشان خودِ حسابِ چندمجتمعی است — یک بار
        foreach (self::CONTEXTS as $slug => $spec) {
            $complex = $complexes[$slug];
            if ($spec['role'] === UserRole::ComplexAdmin && ! Message::withoutGlobalScopes()->where('complex_id', $complex->id)->exists()) {
                Message::create([
                    'complex_id' => $complex->id, 'user_id' => $multi->id, 'body' => 'پیام نمونه‌ی گروه مجتمع.',
                    'author_name' => $multi->name, 'author_role' => UserRole::ComplexAdmin->value, 'unit_label' => 'مدیریت',
                ]);
            }
        }
    }

    /**
     * مجتمعِ آزمایشی‌ای که آزماینده «حذف مجتمع» را رویش زده («جزئیات ۵»، بندِ ۳): بسته می‌ماند و یکی مثلِ روزِ اول جایش می‌آید.
     */
    private function replaceClosed(): bool
    {
        $closed = Complex::whereIn('slug', array_keys(self::CONTEXTS))->where('is_demo', true)->whereNotNull('closed_at')->get();
        foreach ($closed as $complex) {
            $complex->forceFill(['slug' => $complex->slug.'-closed-'.$complex->id])->save();
        }

        return $closed->isNotEmpty();
    }

    /**
     * کارتِ مستأجر در مجتمعِ مسکونیِ حرفه‌ای («جزئیات ۵»، بندِ ۱۳): حسابی بی نام کاربری و شماره که فقط از فهرستِ `demo.multi` باز
     * می‌شود (`DemoTwin`). جای مستأجرِ نمونه‌ی واحدِ ۲ می‌نشیند تا شمارِ مستأجرها همان بماند.
     */
    private function ensureTwin(Complex $complex): void
    {
        $twin = User::withoutGlobalScopes()->where('email', DemoTwin::EMAIL)->first();
        if ($twin === null) {
            $name = 'مستأجر آزمایشی مسکونی حرفه‌ای';
            $twin = (new User)->forceFill([
                'complex_id' => $complex->id, 'name' => $name, ...$this->personal($name), 'email' => DemoTwin::EMAIL,
                'password' => Hash::make(Str::random(40)), 'role' => UserRole::Tenant, 'is_active' => true, 'is_demo' => true, 'terms_accepted_at' => now(),
            ]);
            $twin->save();
        }
        // مدیر شاید همین مستأجر را غیرفعال کرده باشد تا قفلش را ببیند؛ فقط عضویتِ پایان‌یافته دوباره برقرار می‌شود
        $live = ComplexMembership::where('user_id', $twin->id)->where('complex_id', $complex->id)->whereIn('status', ComplexMembership::LIVE)->exists();
        if (! $live) {
            $this->ensureMembership($twin, $complex, UserRole::Tenant);
        }

        $unit = Unit::withoutGlobalScopes()->where('complex_id', $complex->id)->whereNull('deleted_at')->where('unit_number', self::TWIN_UNIT)->first();
        if ($unit === null || UnitTenure::where('user_id', $twin->id)->where('complex_id', $complex->id)->where('is_current', true)->exists()) {
            return;
        }
        $sample = $unit->residents()->wherePivot('is_current', true)->wherePivot('relation', ResidentRelation::Tenant->value)
            ->where('users.is_demo', true)->whereNull('users.username')->first();
        if ($sample !== null) {
            app(Membership::class)->end(User::withoutGlobalScopes()->findOrFail($sample->id), null, $complex->id);
        }
        $this->ensureResident($twin, $complex, UserRole::Tenant, self::TWIN_UNIT);
    }

    /**
     * رمزهای حساب‌هایی که همین اجرا ساخت — فقط برای چاپِ یک‌باره در خروجیِ فرمان.
     *
     * @return list<array{label: string, username: string, password: string}>
     */
    public function issued(): array
    {
        return $this->issued;
    }

    /**
     * حساب‌های ساختارِ پیشین که همین اجرا غیرفعال کرد — فرمان گزارششان می‌دهد.
     *
     * @return list<string>
     */
    public function retired(): array
    {
        return $this->retired;
    }

    /**
     * حساب‌های آزمایشیِ ساختارِ فعلی که هستند ولی غیرفعال‌اند — مثلاً `demo.initial` ِ غیرفعال‌شده‌ی ساختارِ ۲۰۲۶-۱۰-۲۵.
     * این اجرا فعالشان نکرد؛ فرمان راهِ صریحِ بازگرداندن را می‌گوید.
     *
     * @return list<string>
     */
    public function dormant(): array
    {
        return User::withoutGlobalScopes()->where('is_demo', true)->whereIn('username', self::ACCOUNTS)
            ->where('is_active', false)->orderBy('username')->pluck('username')->all();
    }

    /**
     * بازگرداندنِ کنترل‌شده‌ی **یک** حسابِ آزمایشی به سناریوی تعریف‌شده‌اش («حفره ها۲»، بندهای ۴.۱ و ۴.۶).
     *
     * فقط همان حساب و فقط از مسیرهای واقعیِ دامنه:
     * - درخواست‌های پیوستنِ در انتظارِ خودش پس گرفته می‌شوند (`REVOKED`)؛
     * - عضویتِ زنده‌ای که در جدولِ همین حساب نیست با `Membership::end` پایان می‌یابد — ردیف و دوره‌ی واحد به‌عنوانِ سابقه
     *   می‌مانند، هیچ مجتمع، پیام، قبض یا پرداختی حذف نمی‌شود (مجتمعی که با خریدِ آزمایشی ساخته شده سرِ جایش می‌ماند)؛
     * - عضویتِ معلقِ درون جدول از سر گرفته و عضویتِ جاافتاده‌ی جدول دوباره ساخته می‌شود؛ زمینه‌ی پیش‌فرض اولین سطرِ جدول؛
     * - حساب فعال می‌شود، همه‌ی نشست‌ها و دستگاه‌های مورداعتمادش پایان می‌یابند و رویداد در audit log ثبت می‌شود.
     *
     * 🔴 رمز فقط با `$newPassword` عوض می‌شود — رمزی را که بازبین عوض کرده بی‌اجازه برنمی‌گرداند. رمزِ تازه تصادفی است و
     * فقط در مقدارِ بازگشتی (برای چاپِ یک‌باره) می‌آید. حسابِ بی‌نشانگرِ `is_demo` یا بیرون از چهار نام کاربری رد می‌شود.
     *
     * @return array{actions: list<string>, password: string|null}
     */
    public function restore(string $username, bool $newPassword = false): array
    {
        if (app()->environment('production')) {
            throw new RuntimeException('حساب آزمایشی روی محصول بازگردانده نمی‌شود.');
        }

        if (! in_array($username, self::ACCOUNTS, true)) {
            throw new RuntimeException("«{$username}» از حساب‌های آزمایشی Preview نیست: ".implode('، ', self::ACCOUNTS));
        }

        $user = User::withoutGlobalScopes()->where('username', $username)->where('is_demo', true)->first()
            ?? throw new RuntimeException("حساب آزمایشی «{$username}» نیست؛ نخست `preview:seed` را اجرا کنید.");

        $actions = [];

        if (! $user->is_active) {
            $user->forceFill(['is_active' => true])->save();
            $actions[] = 'حساب فعال شد';
        }

        if ($username !== self::ADMIN) {
            if ($user->isSuperAdmin()) {
                throw new RuntimeException("«{$username}» به ادمین کل ارتقا یافته؛ این را فقط `preview:reset` برمی‌گرداند.");
            }

            $actions = [...$actions, ...$this->restoreMemberships($user)];
        }
        if ($username === self::MULTI) {
            $this->ensureTwin(Complex::where('slug', self::TWIN_CONTEXT)->firstOrFail());
        }

        $sessions = app(SessionRegistry::class)->endAll($user);
        $user->trustedDevices()->delete();
        if ($sessions > 0) {
            $actions[] = "{$sessions} نشست پایان یافت";
        }

        $password = null;
        if ($newPassword) {
            $password = Str::password(14, symbols: false);
            $user->forceFill(['password' => Hash::make($password)])->save();
            $actions[] = 'رمز جدید صادر شد';
        }

        Audit::log('preview.account_restored', 'بازگرداندن حساب آزمایشی Preview به سناریوی خودش', $user, [
            'username' => $username,
            'actions' => $actions,
            'new_password' => $newPassword,
        ]);

        return ['actions' => $actions, 'password' => $password];
    }

    /**
     * جدولِ هر حساب: مجتمع (slug) ← نقش، به ترتیب؛ اولی زمینه‌ی پیش‌فرض. حسابِ اولیه هیچ؛ سوپر ادمین عضوِ مجتمع نیست.
     *
     * @return array<string, UserRole>
     */
    private static function targets(string $username): array
    {
        return match ($username) {
            self::SINGLE => [self::SINGLE_CONTEXT => self::SINGLE_ROLE],
            self::MULTI => array_map(fn (array $spec): UserRole => $spec['role'], self::CONTEXTS),
            default => [],
        };
    }

    /** @return list<string> */
    private function restoreMemberships(User $user): array
    {
        $actions = [];
        $targets = self::targets((string) $user->username);

        $requests = ComplexInvitation::where('direction', ComplexInvitation::REQUEST)->where('user_id', $user->id)
            ->where('status', ComplexInvitation::PENDING)->get();
        foreach ($requests as $request) {
            $request->close(ComplexInvitation::REVOKED);
        }
        if ($requests->isNotEmpty()) {
            $actions[] = $requests->count().' درخواست پیوستن در انتظار پس گرفته شد';
        }

        $live = ComplexMembership::where('user_id', $user->id)->whereIn('status', ComplexMembership::LIVE)->get();
        foreach ($live as $membership) {
            $complex = Complex::withoutGlobalScopes()->findOrFail($membership->complex_id);
            $role = $targets[$complex->slug] ?? null;

            if ($role !== $membership->role) {
                // بیرون از جدول، یا با نقشِ دیگر: پایان با همان مسیرِ مدیر — سابقه می‌ماند
                app(Membership::class)->end(User::withoutGlobalScopes()->findOrFail($user->id), null, $complex->id);
                $actions[] = "عضویت در «{$complex->name}» پایان یافت";
            } elseif ($membership->status === ComplexMembership::SUSPENDED) {
                app(MembershipLedger::class)->resume(User::withoutGlobalScopes()->findOrFail($user->id), $complex->id);
                $actions[] = "عضویت در «{$complex->name}» از تعلیق درآمد";
            }
        }

        $account = User::withoutGlobalScopes()->findOrFail($user->id);
        foreach ($targets as $slug => $role) {
            $complex = Complex::where('slug', $slug)->first()
                ?? throw new RuntimeException("مجتمع آزمایشی «{$slug}» نیست؛ نخست `preview:seed` را اجرا کنید.");

            if ($this->ensureMembership($account, $complex, $role)) {
                $actions[] = "عضویت در «{$complex->name}» دوباره برقرار شد";
            }
            if ($role !== UserRole::ComplexAdmin && $this->ensureResident($account, $complex, $role, '1')) {
                $actions[] = "دوره‌ی واحد ۱ «{$complex->name}» دوباره برقرار شد";
            }
        }

        $default = array_key_first($targets);
        $account = User::withoutGlobalScopes()->findOrFail($user->id);
        if ($default !== null) {
            $id = Complex::where('slug', $default)->value('id');
            if ($account->complex_id !== $id) {
                app(MembershipLedger::class)->switchTo($account, (int) $id);
                $actions[] = 'زمینه‌ی پیش‌فرض به اولین سطر جدول برگشت';
            }
        }

        return $actions;
    }

    /**
     * حسابِ آزمایشیِ ساختارِ پیشین دیگر واردشدنی نیست؛ حذف نمی‌شود تا هیچ داده‌ای بی‌بررسی از دست نرود
     * (`preview:reset` همه را از نو می‌سازد).
     */
    private function retireLegacy(): void
    {
        $legacy = User::withoutGlobalScopes()->where('is_demo', true)->whereIn('username', self::LEGACY)->where('is_active', true)->get();

        foreach ($legacy as $user) {
            $user->forceFill(['is_active' => false])->save();
            $this->retired[] = (string) $user->username;
        }
    }

    /**
     * مجتمعِ مسکونیِ پیشینِ حسابِ تک‌مجتمعی سطرِ ششمِ حسابِ چندمجتمعی می‌شود («جزئیات ۳»، بندِ ۱۶): داده‌اش می‌ماند، نام و شناسه‌اش
     * تازه می‌شود و واحدِ ۱ مالکِ نمونه می‌گیرد. `true` یعنی حسابِ تک‌مجتمعی هم باید به مجتمعِ تازه‌اش برود.
     */
    private function adoptFormerSingle(): bool
    {
        $former = Complex::where('slug', self::FORMER_SINGLE)->where('is_demo', true)->first();
        if ($former === null) {
            return false;
        }

        $former->forceFill(['slug' => 'demo-res-advanced', 'name' => self::CONTEXTS['demo-res-advanced']['name']])->save();
        User::withoutGlobalScopes()->where('complex_id', $former->id)->where('is_demo', true)->whereNull('username')->where('role', UserRole::ComplexAdmin)
            ->update(['name' => 'مدیر نمونه‌ی '.self::CONTEXTS['demo-res-advanced']['name']]);
        $unit = Unit::withoutGlobalScopes()->where('complex_id', $former->id)->where('unit_number', '1')->first();
        if ($unit !== null) {
            $owner = $this->sample($former, 'مالک نمونه‌ی واحد 1', UserRole::Owner);
            $unit->residents()->attach($owner->id, [
                'complex_id' => $former->id, 'relation' => ResidentRelation::Owner->value,
                'share_percent' => 100, 'is_current' => true, 'start_date' => now()->subYear(),
            ]);
        }

        return true;
    }

    /** دو جا از سه جای «نمایشگر لابی» مالِ واحدهاست تا خریدِ واحد و تأییدِ مدیر دیده شود («جزئیات ۴»، بندِ ۱۰) */
    private const UNIT_ADS = ['unit_places' => 2, 'price_rial' => 15_000_000, 'period_days' => 30, 'unit_limit' => 1];

    /** Preview ِ از پیش ساخته‌شده؛ اگر آزماینده خودش جایی برای واحدها گذاشته یا رزروی هست دست نمی‌خورد */
    private function openAdsToUnits(Complex $complex): void
    {
        $spaces = AdSpace::query()->where('complex_id', $complex->id)->whereNull('removed_at');
        if ((clone $spaces)->where('unit_places', '>', 0)->doesntExist()) {
            (clone $spaces)->where('name', 'نمایشگر لابی')->where('capacity', 3)->first()?->fill(self::UNIT_ADS)->save();
        }
        // نمونه‌ی قدیمی با تعرفه‌ی جداگانه‌ی ۶۰ میلیونی نوشته شده بود («جزئیات ۶»، بندِ ۱)
        AdBooking::query()->where('complex_id', $complex->id)->where('brand', 'کافه نمونه')->where('contract_no', '1')->where('amount_rial', 180_000_000)->whereDoesntHave('payments')->with('space')->get()
            ->each(fn (AdBooking $b) => $b->space && $b->forceFill(['amount_rial' => AdTariff::amount($b->space, $b->starts_on->toDateString(), $b->ends_on->toDateString()) ?? $b->amount_rial])->save());
    }

    /** دو فضای تبلیغاتی با یک قراردادِ جاری («جزئیات ۳»، بندِ ۱۹) */
    private function sampleAds(Complex $complex): void
    {
        $space = fn (array $data): AdSpace => tap(new AdSpace([...$data, 'is_active' => true]), fn (AdSpace $s) => $s->forceFill(['complex_id' => $complex->id])->save());
        $screen = $space(['name' => 'نمایشگر لابی', 'kind' => 'screen', 'location' => 'روبه‌روی آسانسورها', 'floor' => 'همکف', 'width_cm' => 180, 'height_cm' => 100, 'is_lit' => true, 'capacity' => 3, ...self::UNIT_ADS]);
        $space(['name' => 'بیلبورد ورودی', 'kind' => 'billboard', 'location' => 'بالای در اصلی', 'width_cm' => 400, 'height_cm' => 150, 'price_rial' => 120_000_000, 'period_days' => 30]);
        (new AdBooking(['brand' => 'کافه نمونه', 'contract_no' => '1', 'contact_name' => 'رابط نمونه', 'contact_phone' => '02100000106',
            'starts_on' => now()->subDays(20)->toDateString(), 'ends_on' => now()->addDays(69)->toDateString(), 'show_from' => '10:00', 'show_to' => '22:00']))
            ->forceFill(['complex_id' => $complex->id, 'ad_space_id' => $screen->id, 'amount_rial' => AdTariff::amount($screen, now()->subDays(20)->toDateString(), now()->addDays(69)->toDateString())])->save();
    }

    /** @return array{first_name: string, last_name: string, birth_date: string, national_id: string} */
    private function personal(string $name): array
    {
        $parts = explode(' ', $name, 2);

        return ['first_name' => $parts[0], 'last_name' => $parts[1] ?? 'نمونه', 'birth_date' => '1990-05-04', 'national_id' => '0012345679'];
    }

    /** حسابِ آزمایشی؛ اگر هست دست نمی‌خورد (نه رمز، نه نام) */
    private function persona(string $username, string $name, UserRole $role, ?Complex $complex): User
    {
        $existing = User::withoutGlobalScopes()->where('username', $username)->first();
        if ($existing) {
            // فقط جای خالی پر می‌شود: بی اطلاعاتِ شخصی هر داشبوردِ نمونه قفل است (۱۶/۴)
            $existing->forceFill(array_filter(
                $this->personal($name),
                fn (string $column): bool => blank($existing->getAttribute($column)),
                ARRAY_FILTER_USE_KEY,
            ));
            if ($existing->isDirty()) {
                $existing->save();
            }

            return $existing;
        }

        $password = Str::password(14, symbols: false);
        $user = (new User)->forceFill([
            'complex_id' => $complex?->id,
            'name' => $name,
            ...$this->personal($name),
            'username' => $username,
            'phone' => null,
            'password' => Hash::make($password),
            'role' => $role,
            'is_active' => true,
            'is_demo' => true,
            'terms_accepted_at' => now(),
        ]);
        $user->save();

        $this->issued[] = ['label' => $name, 'username' => $username, 'password' => $password];

        return $user;
    }

    /** عضویتِ فعال در مجتمعِ دیگر، بی جابه‌جاکردنِ زمینه‌ی فعلی؛ `true` اگر همین حالا ساخته شد */
    private function ensureMembership(User $user, Complex $complex, UserRole $role): bool
    {
        $live = ComplexMembership::where('user_id', $user->id)
            ->where('complex_id', $complex->id)
            ->where('status', ComplexMembership::ACTIVE)
            ->exists();

        if (! $live) {
            app(MembershipLedger::class)->start($user, $complex, $role, ComplexMembership::SOURCE_DIRECT, activate: false);
        }

        return ! $live;
    }

    /**
     * دوره‌ی جاریِ مالک یا مستأجر در واحد؛ `true` اگر همین حالا ساخته شد. دوره‌ی بسته‌شده (پایانِ عضویت) سابقه است و
     * دست نمی‌خورد — دوره‌ی تازه کنارش می‌نشیند.
     */
    private function ensureResident(User $user, Complex $complex, UserRole $role, string $unitNumber): bool
    {
        $unit = Unit::withoutGlobalScopes()->where('complex_id', $complex->id)->where('unit_number', $unitNumber)->firstOrFail();
        $relation = $role === UserRole::Tenant ? ResidentRelation::Tenant : ResidentRelation::Owner;

        if ($unit->residents()->where('users.id', $user->id)->wherePivot('is_current', true)->exists()) {
            return false;
        }

        $unit->residents()->attach($user->id, [
            'complex_id' => $complex->id,
            'relation' => $relation->value,
            'share_percent' => 100,
            'is_current' => true,
            'start_date' => now()->subMonths(3),
        ]);
        if ($role === UserRole::Tenant) {
            $unit->forceFill(['occupancy_status' => OccupancyStatus::Rented])->save();
        }

        return true;
    }

    /**
     * مجتمعِ نمونه با دادهٔ کافی برای بررسیِ قابلیت‌های واقعی (بندِ ۶.۱): مدیرِ نمونه (برای زمینه‌هایی که حسابِ
     * مدیر در آن‌ها عضوِ واحد است)، ساختمان، چهار واحد (در مجتمعِ بزرگ پنجاه تا، `growUnits`) با مالک و مستأجر، قوانینِ شارژ، صورتحساب، هزینه، درآمد،
     * اطلاعیه و پیامِ گروه، و اشتراکِ نمونه.
     *
     * @param  array{name: string, type: ComplexType, plan: string, role: UserRole}  $spec
     */
    private function buildComplex(string $slug, array $spec): Complex
    {
        $complex = (new Complex)->forceFill([
            'name' => $spec['name'],
            'slug' => $slug,
            'type' => $spec['type'],
            'address' => 'آدرس نمونه — دادهٔ آزمایشی',
            // اطلاعاتِ لازمِ مجتمع (۱۴/۱، د-۵)
            'province' => 'تهران',
            'city' => 'تهران',
            'details' => ['building_type' => $spec['type'] === ComplexType::Commercial ? 'passage' : 'apartment', 'floors_count' => 5, 'blocks_count' => 1],
            'currency' => 'rial',
            'payment_gateway' => 'fake',
            'charge_due_day' => 10,
            'is_demo' => true,
        ]);
        $complex->save();

        // جایی که حسابِ آزمایشی مدیر است مدیرِ دیگری لازم نیست؛ در بقیه یک مدیرِ نمونه تا مجتمع بی‌مدیر نماند
        $admin = $spec['role'] === UserRole::ComplexAdmin
            ? null
            : $this->sample($complex, 'مدیر نمونه‌ی '.$spec['name'], UserRole::ComplexAdmin);
        $this->built[$slug] = $admin;
        if ($spec['type'] === ComplexType::Commercial && $spec['plan'] === 'business') {
            $this->sampleAds($complex);
        }

        $building = Building::create(['complex_id' => $complex->id, 'name' => 'بلوک A', 'floors_count' => 3]);

        // عملیاتِ نمونه (۱۴/۶): سرویسِ ماهانه، نگهبان با شیفتِ فردا و یک حادثه‌ی حل‌نشده
        (new PeriodicService)->forceFill([
            'complex_id' => $complex->id, 'title' => 'سرویس ماهانه‌ی آسانسور', 'category' => ServiceCategory::Elevator, 'provider_company' => 'شرکت نمونه',
            'contact_phone' => '02100000103', 'repeat' => PeriodicService::MONTHLY, 'start_date' => now()->startOfMonth()->addDays(2)->toDateString(), 'start_time' => '10:00', 'status' => PeriodicService::ACTIVE,
        ])->save();
        // دو نگهبان با هم، شب‌های فردِ ماه («جزئیات ۳»، بندِ ۱۸)
        $guard = (new ComplexGuard)->forceFill([
            'complex_id' => $complex->id, 'name' => 'رحیم نمونه، سعید نمونه', 'title' => 'نگهبان شب', 'employed_from' => now()->subYear()->toDateString(), 'employed_to' => now()->addYear()->toDateString(),
            'shift_pattern' => 'odd', 'shift_from' => '20:00', 'shift_to' => '08:00',
        ]);
        $guard->save();
        foreach (['رحیم نمونه' => '02100000104', 'سعید نمونه' => '02100000105'] as $name => $phone) {
            (new GuardPerson)->forceFill(['complex_id' => $complex->id, 'complex_guard_id' => $guard->id, 'name' => $name, 'phone' => $phone])->save();
        }
        (new Incident)->forceFill([
            'complex_id' => $complex->id, 'title' => 'نشتی لوله در پارکینگ', 'category' => IncidentCategory::Water, 'description' => 'نمونه: آب از سقف پارکینگ می‌چکد.', 'occurred_on' => now()->toDateString(),
            'severity' => IncidentSeverity::Normal, 'status' => IncidentStatus::UnderReview, 'visibility' => Incident::ALL,
        ])->save();

        // مخاطبانِ نمونه‌ی دفترچه‌ی تلفن (۱۴/۵)
        foreach ([
            [ContactCategory::Emergency, 'آتش‌نشانی', '125', null, null],
            [ContactCategory::Guard, 'نگهبان نمونه', '02100000101', 'نگهبانی', 'از ۲۰ تا ۸'],
            [ContactCategory::Maintenance, 'آسانسور نمونه', '02100000102', 'تعمیر آسانسور', null],
        ] as [$category, $name, $phone, $title, $hours]) {
            PhoneBookContact::withoutGlobalScopes()->forceCreate([
                'complex_id' => $complex->id, 'category' => $category, 'name' => $name, 'phone' => $phone, 'title' => $title, 'hours' => $hours,
            ]);
        }

        foreach ([
            ['no' => '1', 'floor' => 0, 'area' => 80, 'persons' => 2, 'status' => OccupancyStatus::OwnerOccupied],
            ['no' => '2', 'floor' => 1, 'area' => 95, 'persons' => 3, 'status' => OccupancyStatus::Rented],
            ['no' => '3', 'floor' => 2, 'area' => 110, 'persons' => 2, 'status' => OccupancyStatus::OwnerOccupied],
            ['no' => '4', 'floor' => 3, 'area' => 125, 'persons' => 4, 'status' => OccupancyStatus::Rented],
        ] as $unit) {
            // واحدِ ۱ مالِ حسابِ آزمایشی است هر جا مالک است؛ جایی که مستأجر است و در بقیه، ساکنِ نمونه دارند
            $this->buildUnit($complex, $building, $unit, withOwner: ! ($unit['no'] === '1' && $spec['role'] === UserRole::Owner));
        }

        $period = Jalali::currentPeriod();
        Expense::create([
            'complex_id' => $complex->id, 'title' => 'سرویس نمونه‌ی آسانسور', 'amount' => 9_000_000,
            'category' => ExpenseCategory::Tenant, 'period' => $period, 'spend_date' => now(),
            'created_by' => $admin?->id,
        ]);
        Income::create([
            'complex_id' => $complex->id, 'title' => 'درآمد نمونه', 'amount' => 12_000_000,
            'source' => 'دادهٔ آزمایشی', 'period' => $period, 'received_date' => now(),
        ]);

        Announcement::create([
            'complex_id' => $complex->id, 'title' => 'اطلاعیه‌ی نمونه',
            'body' => 'این اطلاعیه دادهٔ آزمایشی Preview است.',
            'audience' => AnnouncementAudience::All, 'is_active' => true,
            'published_at' => now(), 'created_by' => $admin?->id,
        ]);

        if ($admin) {
            Message::create([
                'complex_id' => $complex->id, 'user_id' => $admin->id, 'body' => 'پیام نمونه‌ی گروه مجتمع.',
                'author_name' => $admin->name, 'author_role' => UserRole::ComplexAdmin->value, 'unit_label' => 'مدیریت',
            ]);
        }

        $plan = Plan::where('slug', $spec['plan'])->first();
        if ($plan) {
            Subscription::create([
                'complex_id' => $complex->id,
                'user_id' => $admin?->id,
                'plan' => SubscriptionPlan::Pro->value,
                'plan_id' => $plan->id,
                'status' => 'active',
                'method' => 'manual',
                'amount' => 0,
                'months' => 12,
                'starts_at' => now(),
                'ends_at' => now()->addYear(),
                'paid_at' => now(),
                'review_note' => 'اشتراک نمونه‌ی Preview — بدون پرداخت',
            ]);
        }

        return $complex;
    }

    /** @param  array{no: string, floor: int, area: int, persons: int, status: OccupancyStatus}  $spec */
    private function buildUnit(Complex $complex, ?Building $building, array $spec, bool $withOwner = true): void
    {
        $unit = Unit::create([
            'complex_id' => $complex->id,
            'building_id' => $building?->id,
            'unit_number' => $spec['no'],
            'floor' => $spec['floor'],
            'area' => $spec['area'],
            'residents_count' => $spec['persons'],
            'parking_count' => 1,
            'occupancy_status' => $spec['status'],
            'coefficient' => 1.0,
            'uses_elevator' => $spec['floor'] > 0,
        ]);

        // اطلاعاتِ لازمِ واحد (۱۴/۱، د-۵): داده‌ی نمونه کامل است تا داشبوردِ واحد قفل نشود — بیرون از `fillable`
        $this->describeUnit($unit, $complex->type);

        if (! $withOwner) {
            return;
        }

        $owner = $this->sample($complex, "مالک نمونه‌ی واحد {$spec['no']}", UserRole::Owner);
        $unit->residents()->attach($owner->id, [
            'complex_id' => $complex->id, 'relation' => ResidentRelation::Owner->value,
            'share_percent' => 100, 'is_current' => true, 'start_date' => now()->subYear(),
        ]);

        if ($spec['status'] === OccupancyStatus::Rented) {
            $tenant = $this->sample($complex, "مستأجر نمونه‌ی واحد {$spec['no']}", UserRole::Tenant);
            $unit->residents()->attach($tenant->id, [
                'complex_id' => $complex->id, 'relation' => ResidentRelation::Tenant->value,
                'share_percent' => 100, 'is_current' => true, 'start_date' => now()->subMonths(6),
            ]);
        }
    }

    /** مشخصاتِ لازمِ واحد به شکلِ نوعِ مجتمع: تجاری نبش، موقعیت و کسب‌وکار دارد و خواب ندارد. نوشته‌ی آزماینده می‌ماند. */
    private function describeUnit(Unit $unit, ComplexType $type): void
    {
        $commercial = $type === ComplexType::Commercial;
        $business = ['corners_count' => '1', 'position' => 'main_corridor', 'business_name' => "فروشگاه نمونه {$unit->unit_number}", 'business_type' => 'clothing'];

        $unit->forceFill([
            'unit_type' => $type->value,
            'block' => $unit->block ?? '1',
            'rooms_count' => $unit->rooms_count ?? ($commercial ? 1 : 3),
            'bedrooms_count' => $commercial ? null : ($unit->bedrooms_count ?? 2),
            'bathrooms_count' => $unit->bathrooms_count ?? 1,
            'details' => $commercial ? [...$business, ...($unit->details ?? [])] : $unit->details,
        ]);
        if ($unit->isDirty()) {
            $unit->save();
        }
    }

    /** واحدهای نمونه‌ی Preview ِ قدیمی که مشخصاتشان ناقص یا مالِ نوعِ دیگر است */
    private function fitUnits(Complex $complex): void
    {
        Unit::withoutGlobalScopes()->where('complex_id', $complex->id)->whereNull('deleted_at')->get()
            ->filter(fn (Unit $u): bool => $u->unit_type !== $complex->type->value || $u->block === null
                || ($complex->type === ComplexType::Commercial && ! isset($u->details['business_name'], $u->details['position'], $u->details['corners_count'], $u->details['business_type'])))
            ->each(fn (Unit $u) => $this->describeUnit($u, $complex->type));
    }

    /**
     * آن‌چه پس از این اجرا واقعاً در پایگاه‌داده هست، برای خروجیِ فرمان: هر داشبوردِ آزمایشی یک سطر.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: string}>
     */
    public function dashboards(): array
    {
        $rows = [];
        foreach ([self::SINGLE, self::MULTI] as $username) {
            $user = User::withoutGlobalScopes()->where('username', $username)->first();
            $memberships = ComplexMembership::whereIn('user_id', $user === null ? [] : DemoTwin::ids($user))->where('status', ComplexMembership::ACTIVE)->orderBy('id')->get();
            foreach ($memberships as $membership) {
                $complex = Complex::withoutGlobalScopes()->findOrFail($membership->complex_id);
                $rows[] = [$username, $complex->name, match ($membership->role) {
                    UserRole::ComplexAdmin => 'مدیر', UserRole::Tenant => 'واحد (مستأجر)', default => 'واحد (مالک)',
                }.' '.$complex->type->label(), Jalali::digits((string) Unit::withoutGlobalScopes()->where('complex_id', $complex->id)->whereNull('deleted_at')->count())];
            }
        }

        return $rows;
    }

    /**
     * مجتمعِ بزرگ («جزئیات ۴»، بندِ ۳): ۵۰ واحد، ۲۵ تا فقط عدد و ۲۵ تا عدد با حرف یا واژه («1 ب»، «2 شرقی»)؛ ۳۰ واحد هم مالک و هم
     * مستأجر دارد و ۲۰ واحد فقط مالک. چهار واحدِ اول همان واحدهای همه‌ی مجتمع‌هایند. Preview ِ پیش از این هم با همین اجرا بزرگ
     * می‌شود: فقط واحدِ نبوده ساخته می‌شود.
     */
    private function growUnits(Complex $complex): void
    {
        $building = Building::withoutGlobalScopes()->where('complex_id', $complex->id)->first();
        // با پاک‌شده‌ها: واحدی که بازبین حذف کرده دوباره سبز نمی‌شود
        $known = Unit::withoutGlobalScopes()->where('complex_id', $complex->id)->pluck('unit_number')->map(fn (string $n) => UnitNumber::key($n))->all();
        $letters = ['ب', 'شرقی', 'غربی', 'الف', 'A'];

        $index = 0;
        foreach (range(1, self::LARGE_UNITS / 2) as $number) {
            foreach ([(string) $number, $number.' '.$letters[($number - 1) % count($letters)]] as $variant => $no) {
                if ($variant === 0 && $number <= 4) {
                    continue;
                }
                // ۲۸ تا از ۴۶ واحدِ تازه مستأجر دارند؛ با واحدهای ۲ و ۴ می‌شود ۳۰
                $rented = $index++ % 23 < 14;
                if (in_array(UnitNumber::key($no), $known, true)) {
                    continue;
                }
                $this->buildUnit($complex, $building, [
                    'no' => $no, 'floor' => intdiv($number - 1, 5) + 1, 'area' => 70 + ($number * 7 + $variant * 15) % 90, 'persons' => 1 + $index % 5,
                    'status' => $rented ? OccupancyStatus::Rented : OccupancyStatus::OwnerOccupied,
                ]);
            }
        }
    }

    /** شخصِ ساختگی: بی نام کاربری، بی شماره، با رمزِ تصادفیِ دورریختنی — وارد نمی‌شود */
    private function sample(Complex $complex, string $name, UserRole $role): User
    {
        $user = (new User)->forceFill([
            'complex_id' => $complex->id,
            'name' => $name,
            'phone' => null,
            'password' => Hash::make(Str::random(40)),
            'role' => $role,
            'is_active' => true,
            'is_demo' => true,
        ]);
        $user->save();

        return $user;
    }
}
