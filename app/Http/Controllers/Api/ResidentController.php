<?php

namespace App\Http\Controllers\Api;

use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreResidentRequest;
use App\Http\Requests\UpdateResidentRequest;
use App\Http\Resources\InvitationPresenter;
use App\Http\Resources\ResidentResource;
use App\Models\ComplexMembership;
use App\Models\Unit;
use App\Models\User;
use App\Services\Account\ComplexMembers;
use App\Services\Account\Membership;
use App\Services\Account\MembershipLedger;
use App\Services\Messenger\MessagingAccess;
use App\Services\Units\TenureService;
use App\Support\Audit;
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
    ) {}

    public function index(Request $request): JsonResponse
    {
        $complexId = $this->requireComplex()->id;

        // اعضای همین مجتمع از عضویت، با نقشِ عضویتِ همین‌جا (مرحلهٔ ۱۰ · فاز ۳)
        // معلق‌ها هم در فهرست‌اند — با «غیرفعال» — تا مدیر بتواند دوباره فعالشان کند (۱۰/۶)
        $residents = ComplexMembers::query($complexId, [UserRole::Owner, UserRole::Tenant], withSuspended: true)
            ->when($request->string('search')->trim()->value(), function ($query, string $search) {
                $query->where(fn ($q) => $q
                    ->where('users.name', 'like', "%{$search}%")
                    ->orWhere('users.phone', 'like', "%{$search}%"));
            })
            ->when($request->string('role')->value(), fn ($q, $role) => $q->where('cm.role', $role))
            ->with('currentUnits')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return response()->json([
            'data' => collect($residents->items())->map(fn (User $u) => $this->present($u))->values(),
            'meta' => [
                'currentPage' => $residents->currentPage(),
                'lastPage' => $residents->lastPage(),
                'perPage' => $residents->perPage(),
                'total' => $residents->total(),
            ],
            'filters' => [
                'units' => Unit::orderByRaw('length(unit_number), unit_number')->get(['id', 'unit_number']),
                'roleOptions' => [
                    ['value' => 'owner', 'label' => UserRole::Owner->label()],
                    ['value' => 'tenant', 'label' => UserRole::Tenant->label()],
                ],
            ],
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
            UserRole::from($data['role']),
            Unit::findOrFail($data['unit_id']),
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
            'message' => 'دعوت ساخته شد. پیوند را برای صاحبِ این شماره بفرستید؛ '
                .'با همان شماره وارد یا ثبت‌نام می‌کند و با کدِ پیامکی می‌پذیرد.',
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
                'name' => 'نامِ این حساب را خودِ کاربر در پروفایلش تعیین می‌کند.',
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

        $this->syncUnit($resident, $data);

        // نقشی که برمی‌گردد نقشِ عضویتِ همین مجتمع است، نه زمینه‌ی فعالِ ساکن
        $fresh = $resident->fresh('currentUnits');
        $fresh->setAttribute('membership_role', ComplexMembers::roleOf($fresh, $complexId, withSuspended: true)?->value);
        $fresh->setAttribute('membership_status', ComplexMembers::statusOf($fresh, $complexId));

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

        Audit::log('resident.removed', 'پایانِ عضویتِ ساکن', $resident, [
            'name' => $resident->name,
            'phone' => $resident->phone,
            'complex_id' => $resident->complex_id,
        ]);

        $this->membership->end($resident, Auth::user(), $this->requireComplex()->id);

        return response()->json([
            'message' => 'عضویتِ ساکن در مجتمع پایان یافت. حساب و سابقه‌اش حفظ شد.',
        ]);
    }

    /**
     * «فعال / غیرفعال» = تعلیقِ **عضویت در همین مجتمع** (مرحلهٔ ۱۰ · فاز ۶).
     *
     * ⚠️ پیش از این `users.is_active` نوشته می‌شد — ستونِ حساب. مدیرِ مجتمعِ الف ورودِ همان شخص را به مجتمعِ
     * ب هم می‌بست، جایی که عضوِ سالم است (بندهای ۱۲ و ۷۴). حالا فقط عضویتِ همین‌جا معلق می‌شود؛ مسدودسازیِ
     * حساب در کلِ سکو فقط کارِ ادمینِ کل است.
     */
    public function toggleActive(User $resident): JsonResponse
    {
        $this->guard($resident);
        $complexId = $this->requireComplex()->id;
        $suspended = ComplexMembers::statusOf($resident, $complexId) === ComplexMembership::SUSPENDED;

        if ($suspended) {
            $this->ledger->resume($resident, $complexId);
        } else {
            $this->ledger->suspend($resident, $complexId, Auth::user());
        }

        Audit::log(
            $suspended ? 'membership.resumed' : 'membership.suspended',
            $suspended ? 'برداشتنِ تعلیقِ عضویتِ ساکن' : 'تعلیقِ عضویتِ ساکن در این مجتمع',
            $resident,
            ['name' => $resident->name, 'complex_id' => $complexId],
        );

        $fresh = $resident->fresh('currentUnits');
        $fresh->setAttribute('membership_role', ComplexMembers::roleOf($fresh, $complexId, withSuspended: true)?->value);
        $fresh->setAttribute('membership_status', ComplexMembers::statusOf($fresh, $complexId));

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
        $fresh->setAttribute('membership_role', ComplexMembers::roleOf($fresh, $complexId, withSuspended: true)?->value);
        $fresh->setAttribute('membership_status', ComplexMembers::statusOf($fresh, $complexId));
        $fresh->setAttribute('membership_messaging_blocked_at', $open ? null : now());

        return response()->json([
            'resident' => $this->present($fresh),
            'message' => $open
                ? 'ارسال پیام برای این ساکن آزاد شد.'
                : 'ارسال پیام برای این ساکن در این مجتمع بسته شد.',
        ]);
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
    private function syncUnit(User $resident, array $data): void
    {
        if (empty($data['unit_id'])) {
            return;
        }

        $unit = Unit::findOrFail($data['unit_id']);
        $relation = $resident->role === UserRole::Owner ? ResidentRelation::Owner : ResidentRelation::Tenant;

        /*
         * همان واحد و همان نسبت: دوره‌ی جاری ادامه دارد. واحد حالا در ویرایش
         * اجباری است (F6)؛ بی این شرط، هر ویرایشِ ایمیل یک دوره‌ی تازه می‌ساخت
         * و سابقه‌ی واحد را با دوره‌های یک‌روزه پر می‌کرد.
         */
        if ($resident->currentUnits()->whereKey($unit->id)->wherePivot('relation', $relation->value)->exists()) {
            return;
        }

        $this->tenures->open(
            $unit,
            $resident,
            $relation,
            // سهمِ مالکیت اختیاری است؛ نبودش یعنی تک‌مالکی
            (float) ($data['share_percent'] ?? 100),
        );
    }

    /** جلوگیری از دست‌زدن به کاربران خارج از مجتمع جاری. */
    private function guard(User $resident): void
    {
        $this->authorize('manageResident', $resident);
    }
}
