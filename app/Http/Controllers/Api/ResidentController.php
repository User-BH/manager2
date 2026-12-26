<?php

namespace App\Http\Controllers\Api;

use App\Enums\ComplexType;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreResidentRequest;
use App\Http\Requests\UpdateResidentRequest;
use App\Http\Resources\InvitationPresenter;
use App\Http\Resources\ResidentResource;
use App\Models\ComplexMembership;
use App\Models\Unit;
use App\Models\UnitDeclaration;
use App\Models\UnitTenure;
use App\Models\User;
use App\Services\Account\ComplexMembers;
use App\Services\Account\Membership;
use App\Services\Account\MembershipLedger;
use App\Services\Messenger\MessagingAccess;
use App\Services\Units\TenureService;
use App\Services\Units\UnitDeclarations;
use App\Support\Audit;
use App\Support\Information\InformationForms;
use App\Support\Information\UnitNumber;
use App\Support\Jalali;
use App\Support\Phone;
use App\Support\SearchTerm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ResidentController extends Controller
{
    public function __construct(
        private readonly TenureService $tenures,
        private readonly Membership $membership,
        private readonly MembershipLedger $ledger,
        private readonly UnitDeclarations $declarations,
    ) {}

    /**
     * جدولِ «ساکنین» (۱۶/۶): به ترتیبِ الفبا، با شماره‌ی واحد و مالک یا مستأجر بودن؛ جست‌وجو با نام، تلفن یا شماره‌ی واحد.
     *
     * عضوی که شماره‌ی واحدش جا نداشته (`unit_id` خالی) هم با همان شماره دیده می‌شود (`unit.linked = false`): مدیر باید
     * ناسازگاری را در همین جدول پیدا کند.
     */
    public function index(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $unitSql = ComplexMembers::unitNumberSql('users.id', 'cm.complex_id');
        $term = SearchTerm::parse(mb_substr($request->string('search')->value(), 0, 60));

        // اعضای همین مجتمع از عضویت، با نقشِ عضویتِ همین‌جا (مرحلهٔ ۱۰ · فاز ۳)
        // معلق‌ها هم در فهرست‌اند — با «غیرفعال» — تا مدیر بتواند دوباره فعالشان کند (۱۰/۶)
        $residents = ComplexMembers::query($complex->id, [UserRole::Owner, UserRole::Tenant], withSuspended: true)
            ->selectRaw($unitSql.' as unit_number')
            ->when($term->text !== '', fn ($query) => $query->where(function ($q) use ($term, $unitSql): void {
                if (! $term->exactUnit) {
                    $q->where('users.name', 'like', "%{$term->text}%");
                    // تا چهار رقم شماره‌ی واحد است، نه تکه‌ای از تلفن: «۱۲» نباید همه‌ی ۰۹۱۲ها را بیاورد
                    if (preg_match('/^[\d\s\-+]{5,}$/', $term->digits) === 1) {
                        $q->orWhere('users.phone', 'like', '%'.Phone::normalize($term->digits).'%');
                    }
                }
                if ($term->unit !== null) {
                    $q->orWhere(fn ($u) => $u->whereRaw($unitSql.' = ?', [UnitNumber::key($term->unit)])
                        ->when($term->relation, fn ($r, $relation) => $r->where('cm.role', $relation->value)));
                }
            }))
            ->when(in_array($request->query('role'), ['owner', 'tenant'], true), fn ($q) => $q->where('cm.role', $request->query('role')))
            ->when($request->query('sort') === 'unit', fn ($q) => $q->orderByRaw('CASE WHEN unit_number IS NULL THEN 1 ELSE 0 END, LENGTH(unit_number), unit_number'))
            ->when($request->query('sort') === 'last_name', fn ($q) => $q->orderBy('users.last_name'))
            ->with('currentUnits')
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->paginate(20)
            ->withQueryString();

        /** @var list<User> $people */
        $people = $residents->items();
        $declarations = UnitDeclaration::query()->whereIn('user_id', array_column($people, 'id'))->get()->keyBy('user_id');

        return response()->json([
            'data' => array_map(function (User $user) use ($declarations): array {
                $details = $declarations[$user->id]->details ?? $user->currentUnits->first()->details ?? [];
                $number = $user->getAttribute('unit_number');

                return [
                    ...$this->present($user),
                    'unit' => $number !== null ? ['number' => $number, 'linked' => $user->currentUnits->isNotEmpty()] : null,
                    'businessType' => InformationForms::BUSINESS_TYPES[$details['business_type'] ?? ''] ?? null,
                    'businessName' => $details['business_name'] ?? null,
                ];
            }, $people),
            'commercial' => $complex->type === ComplexType::Commercial,
            'meta' => [
                'currentPage' => $residents->currentPage(),
                'lastPage' => $residents->lastPage(),
                'perPage' => $residents->perPage(),
                'total' => $residents->total(),
            ],
        ]);
    }

    /**
     * «نمای کلی» ِ یک ساکن (۱۶/۶): همان فرمِ «اطلاعات واحد» با سه سرچشمه — نوشته‌ی مالک، نوشته‌ی مستأجر و ثبت‌شده‌ی مدیر.
     * ذخیره از همان `PUT units/{unit}/information` است.
     *
     * عضوی که واحدش جا نداشته واحدی ندارد که ثبت شود: فقط نوشته‌ی خودش دیده می‌شود و مدیر باید اول ناسازگاری را رفع کند.
     */
    public function overview(User $resident): JsonResponse
    {
        $this->guard($resident);
        $complex = $this->requireComplex();
        $tenure = $this->declarations->currentTenure($resident, $complex->id);
        $unit = $tenure?->unit;
        $own = $this->declarations->of($resident, $complex->id);

        $sources = ['owner' => null, 'tenant' => null];
        if ($unit !== null) {
            foreach (UnitTenure::query()->current()->where('unit_id', $unit->id)->with('user:id,name,phone')->orderBy('id')->get() as $row) {
                if ($row->user === null) {
                    continue;
                }
                // فقط نوشته‌ی همین واحد (شماره و حرف)؛ فرمی که برای واحدِ دیگری نوشته این‌جا نمی‌آید
                $written = $this->declarations->of($row->user, $complex->id);
                $source = $this->source($row->user, $written?->describes($unit) === true ? $written : null);
                // از چند مالکِ یک واحد، آن که فرمش را نوشته
                $current = $sources[$row->relation->value];
                if ($current === null || ($current['values'] === null && $source['values'] !== null)) {
                    $sources[$row->relation->value] = $source;
                }
            }
        } elseif ($own !== null) {
            $sources[$own->relation->value] = $this->source($resident, $own);
        }

        $resident->load('currentUnits');
        $this->withMembership($resident, $complex->id);

        return response()->json([
            'resident' => $this->present($resident),
            'unit' => $unit !== null ? ['id' => $unit->id, 'number' => $unit->unit_number] : null,
            // شماره‌ای که نوشته ولی جایش پر است یا از ظرفیت بیرون است
            'waitingFor' => $unit === null ? $own?->unit_number : null,
            'relation' => ($tenure->relation ?? $own?->relation)?->value,
            'fields' => InformationForms::describe(InformationForms::unit($complex->type)),
            'sources' => $sources,
            'registered' => $unit?->registered_at !== null
                ? ['at' => Jalali::dateTime($unit->registered_at), 'values' => (object) UnitInformationController::valuesOf($unit, $complex->type)]
                : null,
            'units' => Unit::orderByRaw('length(unit_number), unit_number')->get(['id', 'unit_number']),
        ]);
    }

    /** @return array{name: string, phone: string|null, savedAt: string|null, values: object|null} */
    private function source(User $user, ?UnitDeclaration $declaration): array
    {
        return [
            'name' => $user->name,
            'phone' => $user->phone,
            'savedAt' => $declaration?->updated_at !== null ? Jalali::dateTime($declaration->updated_at) : null,
            // null یعنی هنوز فرمش را پر نکرده
            'values' => $declaration !== null ? (object) $declaration->details : null,
        ];
    }

    /**
     * «کاربران حذف شده» («جزئیات ۱»، بندِ ۱۲): هر حذف یک ردیف با زمان، شماره‌ی واحد و نسبتِ همان لحظه. کسی که دوباره عضو شده
     * هم در سابقه می‌ماند (`rejoined`).
     */
    public function removed(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $term = SearchTerm::parse(mb_substr($request->string('search')->value(), 0, 60));

        $page = ComplexMembership::query()->where('complex_id', $complex->id)
            ->where('status', ComplexMembership::ENDED)->where('end_reason', ComplexMembership::END_REMOVED)
            ->when($term->text !== '', fn ($query) => $query->where(function ($q) use ($term): void {
                if (! $term->exactUnit) {
                    $q->where('ended_name', 'like', "%{$term->text}%");
                    if (preg_match('/^[\d\s\-+]{5,}$/', $term->digits) === 1) {
                        $q->orWhere('ended_phone', 'like', '%'.Phone::normalize($term->digits).'%');
                    }
                }
                if ($term->unit !== null) {
                    $q->orWhere(fn ($u) => $u->where('ended_unit_number', UnitNumber::key($term->unit))
                        ->when($term->relation, fn ($r, $relation) => $r->where('role', $relation->value)));
                }
            }))
            ->with(['user' => fn ($q) => $q->withoutGlobalScopes(), 'endedBy' => fn ($q) => $q->withoutGlobalScopes()])
            ->orderByDesc('ended_at')->orderByDesc('id')->paginate(20)->withQueryString();

        /** @var list<ComplexMembership> $rows */
        $rows = $page->items();
        $back = ComplexMembership::query()->live()->where('complex_id', $complex->id)
            ->whereIn('user_id', array_column($rows, 'user_id'))->pluck('user_id')->all();

        return response()->json([
            'data' => array_map(fn (ComplexMembership $m): array => [
                'id' => $m->id,
                // نام و شماره‌ی لحظه‌ی حذف؛ ردیفِ قدیمیِ بی آن از حسابِ امروز
                'name' => $m->ended_name ?? $m->user?->name,
                'phone' => $m->ended_phone ?? $m->user?->phone,
                'unit' => $m->ended_unit_number,
                'roleLabel' => $m->role->label(),
                'joinedAt' => Jalali::date($m->started_at),
                'removedAt' => $m->ended_at !== null ? Jalali::dateTime($m->ended_at) : null,
                'removedBy' => $m->endedBy?->name,
                'rejoined' => in_array($m->user_id, $back, true),
            ], $rows),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /**
     * «ساکن جدید» = دعوتِ امن به شماره (مرحلهٔ ۹ · فاز ۶، F5 و F6).
     *
     * هیچ حسابی اینجا ساخته نمی‌شود و هیچ کس به مجتمع وصل نمی‌شود. پاسخ پیوندِ
     * یک‌بارمصرف را **فقط همین یک بار** دارد؛ مدیر خودش آن را برای صاحبِ شماره
     * می‌فرستد (پیامکِ سامانه فقط برای OTP و یادآورِ بدهی است). صاحبِ شماره
     * با OTP ثبت‌نام یا وارد می‌شود و با کدِ تازه می‌پذیرد.
     *
     * ─── چرا وصلِ مستقیمِ حسابِ موجود هنوز انتخاب نمی‌شود (R21) ────────────
     * یعنی هر مدیری با دانستنِ یک شماره می‌توانست آن حساب را به مجتمعِ خودش
     * بکشد و نقشش را عوض کند، بی اطلاعِ صاحبش.
     */
    public function store(StoreResidentRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $data = $request->validated();

        [$invitation, $token] = $this->membership->invite(
            $complex,
            $data['phone'],
            UserRole::from($data['role'] ?? UserRole::Owner->value),
            isset($data['unit_id']) ? Unit::findOrFail($data['unit_id']) : null,
            $request->user(),
        );

        Audit::log('invitation.sent', 'ارسال دعوت به شماره', $invitation, [
            'phone' => $invitation->phone,
            'role' => $invitation->role->value,
        ]);

        return response()->json([
            'invited' => true,
            'invitation' => InvitationPresenter::forSender($invitation->load('unit')),
            'link' => InvitationPresenter::link($token),
            'message' => 'دعوت ساخته شد. لینک را برای صاحب این شماره بفرستید؛ '
                .'با همان شماره وارد می‌شود یا ثبت‌نام می‌کند و با کد پیامکی دعوت را می‌پذیرد.',
        ], 201);
    }

    public function update(UpdateResidentRequest $request, User $resident): JsonResponse
    {
        $this->guard($resident);
        $data = $request->validated();

        /*
         * نامِ حسابی که خودش نام و نام خانوادگی‌اش را ثبت کرده مالِ خودِ کاربر
         * است (مرحلهٔ ۹ · فاز ۳) — در معماریِ چندمجتمعی هم بینِ مجتمع‌ها یکی است.
         * مدل `name` را از آن دو می‌سازد؛ بی این خطا، ویرایشِ مدیر بی‌صدا نادیده
         * گرفته می‌شد. حسابی که مدیر ساخته (بی دو بخش) مثلِ قبل ویرایش می‌شود.
         */
        if (isset($data['name']) && ! $resident->needsNameCompletion() && $data['name'] !== $resident->name) {
            throw ValidationException::withMessages([
                'name' => 'نام این حساب را خود کاربر در پروفایلش تعیین می‌کند.',
            ]);
        }

        // شماره، رمز، ایمیل و کدِ ملی اینجا نیستند: مالِ حساب‌اند و `UpdateResidentRequest` ردشان می‌کند (۱۰/۷)
        if (isset($data['name'])) {
            $resident->update(['name' => $data['name']]);
        }

        // نقش مالِ عضویت است و فقط از دفترِ عضویت عوض می‌شود (مرحلهٔ ۱۰ · فاز ۲)
        $role = UserRole::from($data['role']);
        $complexId = $this->requireComplex()->id;
        if (ComplexMembers::roleOf($resident, $complexId, withSuspended: true) !== $role) {
            $this->ledger->changeRole($resident, $role, $request->user(), $complexId);
        }

        $this->syncUnit($resident, $data, $role === UserRole::Owner ? ResidentRelation::Owner : ResidentRelation::Tenant);

        // نقشی که برمی‌گردد نقشِ عضویتِ همین مجتمع است، نه زمینه‌ی فعالِ ساکن
        $fresh = $resident->fresh('currentUnits');
        $this->withMembership($fresh, $complexId);

        return response()->json(['resident' => $this->present($fresh)]);
    }

    /**
     * «حذفِ ساکن» = **پایانِ عضویت**، نه حذفِ حساب (مرحلهٔ ۹ · فاز ۶، F4).
     *
     * پیش از این ردیفِ `users` حذف می‌شد: دوره‌های واحد (`cascadeOnDelete`)،
     * پرداخت‌کننده‌ی پرداخت‌ها (`NULL`) و حسابِ ساکنا همه می‌رفتند. حالا
     * دوره‌ها بسته و حساب به حالتِ اولیه برمی‌گردد؛ هیچ ردیفی حذف نمی‌شود.
     */
    public function destroy(User $resident): JsonResponse
    {
        $this->guard($resident);

        Audit::log('resident.removed', 'پایان عضویت ساکن', $resident, [
            'name' => $resident->name,
            'phone' => $resident->phone,
            'complex_id' => $resident->complex_id,
        ]);

        $this->membership->end($resident, Auth::user(), $this->requireComplex()->id);

        return response()->json([
            'message' => 'عضویت ساکن در مجتمع پایان یافت. حساب و سابقه‌اش حفظ شد.',
        ]);
    }

    /**
     * «فعال / غیرفعال کردنِ کاربر»: داشبوردِ عضو در **همین مجتمع** بسته یا باز می‌شود («جزئیات ۱»، بندِ ۱۲) — عضویت، واحد و
     * سابقه می‌مانند و فقط «پشتیبانی» باز است (`DashboardLock::DISABLED`).
     *
     * ⚠️ پیش از این `users.is_active` نوشته می‌شد — ستونِ حساب. مدیرِ مجتمعِ الف ورودِ همان شخص را به مجتمعِ
     * ب هم می‌بست، جایی که عضوِ سالم است (بندهای ۱۲ و ۷۴). حالا فقط روی عضویتِ همین‌جا اثر دارد؛ مسدودسازیِ
     * حساب در کلِ سکو فقط کارِ ادمینِ کل است.
     */
    public function toggleActive(User $resident): JsonResponse
    {
        $this->guard($resident);
        $complexId = $this->requireComplex()->id;

        if (ComplexMembers::statusOf($resident, $complexId) === ComplexMembership::SUSPENDED) {
            // عضوی که پیش از «جزئیات ۱» معلق شده بود: همان دکمه برش می‌گرداند
            $this->ledger->resume($resident, $complexId);
            $disabled = false;
        } else {
            $disabled = $this->ledger->toggleDisabled($resident, $complexId);
        }

        Audit::log(
            $disabled ? 'membership.disabled' : 'membership.enabled',
            $disabled ? 'غیرفعال کردن داشبورد ساکن در این مجتمع' : 'فعال کردن داشبورد ساکن در این مجتمع',
            $resident,
            ['name' => $resident->name, 'complex_id' => $complexId],
        );

        $fresh = $resident->fresh('currentUnits');
        $this->withMembership($fresh, $complexId);

        return response()->json(['resident' => $this->present($fresh)]);
    }

    /**
     * محدودکردن یک ساکن در پیام‌رسانِ **همین مجتمع** (مرحلهٔ ۱۰ · فاز ۹؛ یافته‌ی ۱۰/۶).
     *
     * تا ۱۰/۹ این `users.can_message` ِ حساب را می‌نوشت و پیام‌رسانِ همان شخص را در مجتمع‌های دیگرش هم می‌بست.
     * حالا روی عضویتِ همین مجتمع است (`MessagingAccess`).
     */
    public function toggleMessaging(User $resident): JsonResponse
    {
        $this->guard($resident);
        $complexId = $this->requireComplex()->id;
        $open = MessagingAccess::toggle($resident, $complexId);

        Audit::log(
            $open ? 'resident.messaging_allowed' : 'resident.messaging_blocked',
            $open ? 'بازکردن پیام‌رسان برای ساکن' : 'بستن پیام‌رسان برای ساکن',
            $resident,
            ['name' => $resident->name],
        );

        $fresh = $resident->fresh('currentUnits');
        $this->withMembership($fresh, $complexId);
        $fresh->setAttribute('membership_messaging_blocked_at', $open ? null : now());

        return response()->json([
            'resident' => $this->present($fresh),
            'message' => $open
                ? 'ارسال پیام برای این ساکن آزاد شد.'
                : 'ارسال پیام برای این ساکن در این مجتمع بسته شد.',
        ]);
    }

    /** نقش و وضعیتِ عضویتِ همین مجتمع، همان که فهرست با یک کوئری می‌آورد */
    private function withMembership(User $user, int $complexId): void
    {
        $user->setAttribute('membership_role', ComplexMembers::roleOf($user, $complexId, withSuspended: true)?->value);
        $user->setAttribute('membership_status', ComplexMembers::statusOf($user, $complexId));
        $user->setAttribute('membership_disabled_at', ComplexMembers::disabledAt($user, $complexId));
    }

    /**
     * شکلِ خروجی حالا در `ResidentResource` است.
     *
     * این متد یک پلِ کوتاه است تا فراخوانی‌های موجود دست‌نخورده بمانند؛
     * نقطه‌ی حقیقتِ ساختار یکی شد.
     */
    private function present(User $user): array
    {
        return (new ResidentResource($user))->toArray(request());
    }

    /**
     * تخصیصِ واحد به ساکن — از راهِ `TenureService` (R26).
     *
     * ─── چه چیزی عوض شد و چرا ───────────────────────────────────────────────
     * پیش از این `syncWithoutDetaching` استفاده می‌شد. آن متد ردیفِ موجودِ
     * همان (واحد، کاربر) را **بازنویسی** می‌کند، پس:
     *
     *   • مستاجری که واحد ۵ را ترک کرده و دو سال بعد برگشته، دوره‌ی اولش
     *     برای همیشه پاک می‌شد،
     *   • و `end_date` هرگز پر نمی‌شد، پس حتی دوره‌های بسته‌شده تاریخِ
     *     پایان نداشتند.
     *
     * حالا هر تخصیص یک ردیفِ تازه است و ردیف‌های قبلی بسته می‌شوند.
     */
    private function syncUnit(User $resident, array $data, ResidentRelation $relation): void
    {
        if (empty($data['unit_id'])) {
            return;
        }

        $unit = Unit::findOrFail($data['unit_id']);

        /*
         * همان واحد و همان نسبت: دوره‌ی جاری ادامه دارد. واحد حالا در ویرایش
         * اجباری است (F6)؛ بی این شرط، هر ویرایشِ ایمیل یک دوره‌ی تازه می‌ساخت
         * و سابقه‌ی واحد را با دوره‌های یک‌روزه پر می‌کرد.
         */
        if (! $resident->currentUnits()->whereKey($unit->id)->wherePivot('relation', $relation->value)->exists()) {
            $this->tenures->open(
                $unit,
                $resident,
                $relation,
                // سهمِ مالکیت اختیاری است؛ نبودش یعنی تک‌مالکی
                (float) ($data['share_percent'] ?? 100),
            );
        }
        $this->declarations->assign($resident, $this->requireComplex(), $unit, $relation);
    }

    /** جلوگیری از دست‌زدن به کاربران خارج از مجتمع جاری. */
    private function guard(User $resident): void
    {
        $this->authorize('manageResident', $resident);
    }
}
