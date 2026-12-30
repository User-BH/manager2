<?php

namespace App\Http\Controllers\Api\System;

use App\Enums\ComplexType;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CloseComplexRequest;
use App\Http\Requests\StoreComplexRequest;
use App\Http\Requests\StoreManagerRequest;
use App\Http\Requests\SuspendComplexRequest;
use App\Http\Requests\UpdateComplexTypeRequest;
use App\Http\Resources\InvitationPresenter;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\Subscription;
use App\Models\Unit;
use App\Models\User;
use App\Services\Account\ComplexClosure;
use App\Services\Account\Membership;
use App\Services\Assistant\AssistantCache;
use App\Services\Subscription\PlanGate;
use App\Support\Audit;
use App\Support\DemoData;
use App\Support\Jalali;
use App\Support\SearchTerm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ComplexController extends Controller
{
    public function __construct(
        private readonly PlanGate $plans,
        private readonly Membership $membership,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /*
         * تنها فهرستی که با رشدِ کسب‌وکار بی‌کران می‌شود.
         *
         * بقیه‌ی فهرست‌های بدونِ صفحه‌بندی ذاتاً محدودند (یک دوره، یک مجتمع)،
         * ولی تعدادِ مجتمع‌های پلتفرم فقط زیاد می‌شود. بدونِ صفحه‌بندی، این
         * صفحه روزی همه‌ی رکوردها را در یک پاسخ می‌ریخت.
         */
        // مجتمعِ آزمایشی فقط با «شاملِ دادهٔ آزمایشی» (۱۳/۱؛ «داشبورد های آزمایشی» بندِ ۴.۲)
        $term = trim((string) $request->query('q', ''));
        $complexes = Complex::withCount(['units', 'users'])
            ->when(! DemoData::included($request), fn ($q) => $q->operational())
            ->when($term !== '', fn ($q) => $q->where(function ($w) use ($term) {
                $w->where(fn ($own) => SearchTerm::loose($own, ['name', 'brand_name', 'province', 'city'], $term))
                    ->orWhereIn('id', DB::table('complex_memberships')->where('role', UserRole::ComplexAdmin->value)
                        ->whereIn('user_id', SearchTerm::loose(User::query(), ['name', 'phone'], $term)->select('id'))->select('complex_id'));
                if (ctype_digit($term)) {
                    $w->orWhere('id', (int) $term);
                }
            }))
            ->when($request->query('type'), fn ($q, $type) => $q->where('type', $type))
            // مجتمعِ حذف‌شده فقط با فیلترِ خودش
            ->when($request->query('status') === 'closed', fn ($q) => $q->whereNotNull('closed_at'), fn ($q) => $q->whereNull('closed_at'))
            ->when($request->query('status') === 'active', fn ($q) => $q->where('is_active', true))
            ->when($request->query('status') === 'suspended', fn ($q) => $q->where('is_active', false))
            ->latest()->paginate(20)->withQueryString();

        // مدیرِ اصلی و اشتراکِ جاریِ همین صفحه، با دو کوئریِ ثابت (سند ۱۲)
        $ids = $complexes->getCollection()->pluck('id')->all();
        $primary = DB::table('complex_memberships')->join('users', 'users.id', '=', 'complex_memberships.user_id')->whereIn('complex_memberships.complex_id', $ids)
            ->where('complex_memberships.role', UserRole::ComplexAdmin->value)->where('complex_memberships.status', ComplexMembership::ACTIVE)->pluck('users.name', 'complex_memberships.complex_id');
        $current = Subscription::withoutGlobalScopes()->whereIn('complex_id', $ids)->where('status', 'active')->orderBy('ends_at')->with('planRef:id,name')->get()->keyBy('complex_id');

        return response()->json([
            'meta' => [
                'currentPage' => $complexes->currentPage(),
                'lastPage' => $complexes->lastPage(),
                'total' => $complexes->total(),
            ],
            'data' => $complexes->getCollection()->map(fn (Complex $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'type' => $c->type->value,
                'typeLabel' => $c->type->label(),
                'address' => $c->address,
                'units' => (int) $c->units_count,
                'users' => (int) $c->users_count,
                'isActive' => session('active_complex_id') == $c->id,
                // وضعیتِ تعلیق (R29) — جدا از «مجتمعِ انتخاب‌شده»
                'isSuspended' => ! $c->is_active,
                'suspendedAt' => $c->suspended_at ? Jalali::dateTime($c->suspended_at) : null,
                'suspensionReason' => $c->suspension_reason,
                'isClosed' => $c->closed_at !== null,
                'isDemo' => $c->is_demo,
                'primaryManager' => $primary[$c->id] ?? null,
                'plan' => isset($current[$c->id]) ? $current[$c->id]->planLabel() : null,
                'planEndsAt' => isset($current[$c->id]) && $current[$c->id]->ends_at ? Jalali::date($current[$c->id]->ends_at) : null,
                'isComplete' => $c->information_completed_at !== null,
                'createdAt' => $c->created_at ? Jalali::date($c->created_at) : null,
            ])->values(),
            'activeId' => session('active_complex_id'),
        ]);
    }

    /**
     * مجتمعِ تازه + **دعوتِ امنِ مدیر** (مرحلهٔ ۹ · فاز ۶، تصمیمِ کارفرما).
     *
     * حسابی ساخته نمی‌شود: صاحبِ شماره خودش با OTP ثبت‌نام و با کدِ تازه
     * دعوت را می‌پذیرد. هر دو در یک تراکنش: اگر شماره قابلِ دعوت نباشد
     * (عضوِ مجتمعی است)، مجتمعِ بی‌مدیر هم ساخته نمی‌ماند.
     */
    public function store(StoreComplexRequest $request): JsonResponse
    {
        $data = $request->validated();

        [$complex, $invitation, $token] = DB::transaction(function () use ($data, $request): array {
            $complex = Complex::create([
                'name' => $data['name'],
                'slug' => Str::slug($data['name']).'-'.Str::random(4),
                // نوع (R67) — تعرفه‌ی پکیج‌های اشتراک از روی همین تعیین می‌شود
                'type' => ComplexType::from($data['type']),
                'address' => $data['address'] ?? null,
                'payment_gateway' => 'none',
            ]);
            // مجتمعِ ساخته‌ی سوپر ادمینِ آزمایشی دادهٔ آزمایشی است («حفره ها۲»، بندِ ۱۸.۵)
            $complex->markDemoIf($request->user());

            [$invitation, $token] = $this->membership->invite(
                $complex,
                $data['admin_phone'],
                UserRole::ComplexAdmin,
                null,
                $request->user(),
            );

            return [$complex, $invitation, $token];
        });

        Audit::log('invitation.sent', 'ارسال دعوت مدیر مجتمع جدید', $invitation, [
            'phone' => $invitation->phone,
            'complex_id' => $complex->id,
        ]);

        return response()->json([
            'message' => 'مجتمع ساخته شد. لینک دعوت را برای مدیرش بفرستید؛ با همان شماره ثبت‌نام می‌کند و می‌پذیرد.',
            'link' => InvitationPresenter::link($token),
            'invitation' => InvitationPresenter::forSender($invitation),
        ], 201);
    }

    /**
     * دعوتِ (دوباره‌ی) مدیرِ اصلی برای مجتمعِ موجود: دعوتِ نخست منقضی یا گم شده و مجتمع هنوز مدیری ندارد (تصمیمِ کارفرما Q4).
     * پیوندِ پیشینِ همان شماره می‌میرد. مدیرِ خودِ مجتمع مدیر را از میانِ اعضا برمی‌گزیند، نه با شماره (۱۶/۷).
     */
    public function inviteManager(StoreManagerRequest $request, Complex $complex): JsonResponse
    {
        [$invitation, $token] = $this->membership->invite(
            $complex, $request->validated('phone'), UserRole::ComplexAdmin, null, $request->user(),
        );

        Audit::log('invitation.sent', 'ارسال دعوت مدیر', $invitation, [
            'phone' => $invitation->phone,
            'complex_id' => $complex->id,
        ]);

        return response()->json([
            'message' => 'دعوت مدیر ساخته شد. لینک را برای صاحب این شماره بفرستید.',
            'link' => InvitationPresenter::link($token),
            'invitation' => InvitationPresenter::forSender($invitation),
        ], 201);
    }

    /**
     * تغییرِ نوعِ مجتمع — فقط ادمینِ کل (R67).
     *
     * ─── چرا مدیرِ مجتمع نمی‌تواند ──────────────────────────────────────────
     * 🔴 تعرفه‌ی پکیج‌های اشتراک به نوع گره خورده است. اگر مدیر می‌توانست
     * نوعش را عوض کند، با یک سوییچ تعرفه‌ی ارزان‌تر را می‌گرفت و بعد
     * برمی‌گرداند. این یک تنظیمِ ظاهری نیست؛ ورودیِ صورت‌حساب است.
     *
     * ⚠️ و با اشتراکِ فعال اصلاً عوض نمی‌شود: پکیجی که خریده شده مالِ نوعِ
     * قبلی است و پس از تغییر، مجتمع اشتراکی دارد که در فهرستِ خودش وجود
     * ندارد — حالتی که هیچ صفحه‌ای بلد نیست نشانش بدهد.
     */
    public function retype(UpdateComplexTypeRequest $request, Complex $complex): JsonResponse
    {
        $type = ComplexType::from($request->validated()['type']);

        if ($type === $complex->type) {
            return response()->json(['message' => 'نوع مجتمع همین است.']);
        }

        if ($this->plans->activeSubscription($complex) !== null) {
            throw DomainException::invalid(
                'تا پایان اشتراک فعال این مجتمع، نوعش عوض نمی‌شود.',
                'complex.type_locked_by_subscription',
            );
        }

        // واحدها هم با مجتمع: وگرنه در داشبورد و خروجی‌ها نوعِ قبلی می‌ماند
        DB::transaction(function () use ($complex, $type): void {
            $complex->update(['type' => $type]);
            Unit::withoutGlobalScopes()->where('complex_id', $complex->id)->update(['unit_type' => $type->value]);
        }, attempts: 3);

        Audit::log('complex.retyped', 'نوع مجتمع به «'.$type->label().'» تغییر کرد.', $complex);

        return response()->json([
            'message' => 'نوع مجتمع به «'.$type->label().'» تغییر کرد.',
            'type' => $type->value,
        ]);
    }

    /**
     * تعلیق یا بازفعال‌سازیِ یک مجتمع (R29).
     *
     * ─── چرا این تا امروز نبود ─────────────────────────────────────────────
     * ستونِ `is_active` از اولین مهاجرت وجود داشت ولی نه راهی برای
     * تغییرش بود و نه هیچ‌جا خوانده می‌شد. یعنی «مدیریتِ کنترل‌شده‌ی
     * Tenantها» عملاً فقط ساختنِ مجتمع بود، بدونِ هیچ اهرمی.
     *
     * دلیل **اجباری** است: ساکنی که فردا با پشتیبانی تماس می‌گیرد باید
     * جوابی بگیرد، و آن جواب نباید حافظه‌ی کسی باشد که دکمه را زده.
     */
    public function suspend(SuspendComplexRequest $request, Complex $complex): JsonResponse
    {
        $complex->update([
            'is_active' => false,
            'suspended_at' => now(),
            'suspension_reason' => $request->validated()['reason'],
        ]);

        // تعلیق و بازفعال‌سازی ردِ حسابرسی دارند (مرحلهٔ ۹ · اصلاحاتِ پس از فاز ۶)
        Audit::log('complex.suspended', 'تعلیق دسترسی مجتمع', $complex, [
            'reason' => $complex->suspension_reason,
        ], $complex->id);

        return response()->json([
            'message' => 'دسترسی این مجتمع تعلیق شد.',
            'complex' => $this->presentOne($complex->refresh()),
        ]);
    }

    public function activate(Complex $complex): JsonResponse
    {
        if ($complex->closed_at !== null) {
            throw DomainException::conflict('این مجتمع حذف شده و دوباره باز نمی‌شود؛ مدیر می‌تواند مجتمع تازه بسازد.', 'complex.closed');
        }

        $complex->update([
            'is_active' => true,
            // دلیل هم پاک می‌شود، وگرنه در تعلیقِ بعدی متنِ کهنه نشان داده می‌شد
            'suspended_at' => null,
            'suspension_reason' => null,
        ]);

        Audit::log('complex.activated', 'بازگرداندن دسترسی مجتمع', $complex, [], $complex->id);

        return response()->json([
            'message' => 'دسترسی این مجتمع بازگردانده شد.',
            'complex' => $this->presentOne($complex->refresh()),
        ]);
    }

    /** حذفِ مجتمع: داشبوردِ مدیران و واحدها همان لحظه بسته می‌شود و برنمی‌گردد («جزئیات ۶»، بندِ ۴) */
    public function destroy(CloseComplexRequest $request, Complex $complex, ComplexClosure $closure): JsonResponse
    {
        $members = $closure->close($request->user(), $complex->id, $request->validated('reason'));
        if ((int) session('active_complex_id') === $complex->id) {
            session()->forget('active_complex_id');
            AssistantCache::forget($request->user());
        }

        return response()->json(['message' => 'مجتمع «'.$complex->name.'» حذف شد و داشبورد '.Jalali::digits($members).' نفر بسته شد.']);
    }

    /** @return array<string, mixed> */
    private function presentOne(Complex $complex): array
    {
        return [
            'id' => $complex->id,
            'name' => $complex->name,
            'isSuspended' => ! $complex->is_active,
            'suspendedAt' => $complex->suspended_at ? Jalali::dateTime($complex->suspended_at) : null,
            'suspensionReason' => $complex->suspension_reason,
        ];
    }

    /** ورود ادمین کل به اسکوپ یک مجتمع. */
    public function select(Complex $complex): JsonResponse
    {
        session(['active_complex_id' => $complex->id]);
        // دستیارِ سوپر ادمین از سکو به این مجتمع می‌رود؛ کشِ زمینه‌ی قبلی دیگر خوانده نمی‌شود
        AssistantCache::forget(Auth::user());

        return response()->json([
            'message' => 'مجتمع «'.$complex->name.'» انتخاب شد.',
            'activeId' => $complex->id,
        ]);
    }

    public function clear(): JsonResponse
    {
        session()->forget('active_complex_id');
        AssistantCache::forget(Auth::user());

        return response()->json(['message' => 'از حالت مدیریت مجتمع خارج شدید.', 'activeId' => null]);
    }
}
