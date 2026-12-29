<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\SwitchContextRequest;
use App\Models\ComplexMembership;
use App\Models\User;
use App\Services\Account\MembershipLedger;
use App\Services\Assistant\AssistantCache;
use App\Support\DemoTwin;
use App\Support\Jalali;
use App\Support\SessionContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * عضویت‌های خودِ حساب و زمینه‌ی فعال (مرحلهٔ ۱۰ · فاز ۳؛ بندهای ۱۳، ۱۴ و ۹۲ ِ فایلِ معماری).
 *
 * فقط درباره‌ی **خودِ** کاربرِ واردشده: هیچ شناسه‌ی حسابی از کلاینت پذیرفته نمی‌شود، و
 * شناسه‌ی مجتمع در تعویض فقط «کدام» است — اجازه از عضویتِ فعالِ همین حساب در آن مجتمع.
 * ادمینِ کل عضویت ندارد؛ مجتمعِ کاریِ او از پنلِ سیستم انتخاب می‌شود.
 */
class AccountContextController extends Controller
{
    public function __construct(private readonly MembershipLedger $ledger) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($this->present($user));
    }

    public function switch(SwitchContextRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            throw DomainException::invalid('ادمین کل مجتمع کاری را از پنل سیستم انتخاب می‌کند.', 'membership.platform_account');
        }

        $twin = DemoTwin::owner($user, $request->has('membership_id') ? $request->integer('membership_id') : null);
        if ($twin !== null) {
            // کارتِ جفتِ آزمایشی: نشستِ تازه به نامِ همان حساب، مثلِ یک ورود
            Auth::login($twin);
            $request->session()->regenerate(true);
            $user = $twin;
        }

        $this->ledger->switchTo($user, (int) $request->validated()['complex_id']);
        // کشِ دستیار مالِ زمینه‌ی قبلی است (ایرادات ۱۱، بندهای ۴.۱۳ و ۵.۱۸)
        AssistantCache::forget($user);

        return response()->json($this->present($user));
    }

    /**
     * «ایجادِ حسابِ جدید» (مرحلهٔ ۱۳ · فاز ۳؛ ایرادات ۱۱، بندهای ۵.۳ و ۵.۶ تا ۵.۸): رفتنِ همین مرورگر به همان داشبوردِ
     * اولیه با **همان** Account — نه حسابِ تازه، نه مجتمعِ تصادفی. فقط سنجاقِ این مرورگر عوض می‌شود: پیش‌فرضِ حساب،
     * عضویت‌ها و داده‌ی مجتمع‌ها دست نمی‌خورند و بازگشت با همان تعویضِ بالاست، بی خروج. از صفحه‌ی انتخاب بسته است
     * (`LockInitialAccount`)؛ این دو جریان قاطی نمی‌شوند.
     */
    public function enterInitial(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            throw DomainException::invalid('ادمین کل داشبورد اولیه ندارد.', 'membership.platform_account');
        }

        SessionContext::pin($user, SessionContext::DETACHED);
        SessionContext::detach($user, SessionContext::DETACHED);
        AssistantCache::forget($user);

        return response()->json($this->present($user));
    }

    /** @return array{current: int|null, mode: string|null, memberships: list<array<string, mixed>>} */
    private function present(User $user): array
    {
        /*
         * ⚠️ `withoutGlobalScopes`: عضویت‌های خودِ حساب در **همه‌ی** مجتمع‌ها — دامنه‌ی
         * مستأجر فقط مجتمعِ جاری را نشان می‌داد. مرزِ دسترسی `user_id = خودش` است.
         */
        $memberships = ComplexMembership::withoutGlobalScopes()
            ->active()
            ->where('user_id', $user->id)
            ->with('complex:id,name,type')
            ->orderBy('started_at')
            ->get();

        return [
            'current' => $user->complex_id,
            // زمینه‌ی بی‌مجتمعِ همین مرورگر (۱۳/۳): `choose`، `initial`، یا null وقتی در مجتمعی است
            'mode' => SessionContext::detachedAs(),
            'memberships' => $memberships->map(fn (ComplexMembership $m) => [
                'complexId' => $m->complex_id,
                'complexName' => $m->complex?->name,
                'complexTypeLabel' => $m->complex?->type->label(),
                'role' => $m->role->value,
                'roleLabel' => $m->role->label(),
                'since' => Jalali::date($m->started_at),
                'current' => $m->complex_id === $user->complex_id,
            ])->values()->all(),
        ];
    }
}
