<?php

namespace App\Http\Controllers\Api\System;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateMemberRequest;
use App\Http\Resources\MemberResource;
use App\Models\User;
use App\Services\Account\AccountErasure;
use App\Services\Account\MembershipLedger;
use App\Support\Audit;
use App\Support\SearchTerm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * مدیریتِ همه‌ی اعضای ثبت‌نام‌شده برای ادمینِ کل.
 *
 * کاربران دامنه‌ی سراسری (ComplexScope) دارند، پس فهرست‌ها معمولاً فقط
 * کاربرانِ مجتمعِ فعال را نشان می‌دهند؛ اینجا با `withoutGlobalScopes` همه‌ی
 * کاربران — از جمله ثبت‌نام‌هایی که هنوز به مجتمعی وصل نشده‌اند — دیده می‌شوند.
 */
class MemberController extends Controller
{
    public function __construct(private readonly MembershipLedger $ledger) {}

    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));

        // ادمینِ واقعی کاربرانِ واقعی و ادمینِ آزمایشی کاربرانِ آزمایشی را می‌بیند، به ترتیبِ الفبا («جزئیات ۷»، بندِ ۳)
        $query = User::withoutGlobalScopes()->seenBy($request->user())->with('complex')
            ->orderByRaw("case when users.name is null or users.name = '' then 1 else 0 end")->orderBy('users.name')->orderBy('users.id');

        if ($search !== '') {
            SearchTerm::people($query, [
                'name' => 'users.name', 'phone' => 'users.phone', 'unit' => 'null', 'role' => 'users.role',
                'labels' => array_combine(array_column(UserRole::cases(), 'value'), array_map(fn (UserRole $role): string => $role->label(), UserRole::cases())),

            ], $search);
        }

        $users = $query->paginate(20)->withQueryString();

        return response()->json([
            'data' => collect($users->items())->map(fn (User $u) => $this->present($u))->values(),
            'meta' => [
                'total' => $users->total(),
                'page' => $users->currentPage(),
                'lastPage' => $users->lastPage(),
            ],
        ]);
    }

    public function update(UpdateMemberRequest $request, string $user): JsonResponse
    {
        $target = User::withoutGlobalScopes()->findOrFail($user);

        $data = $request->validated();

        $role = isset($data['role']) ? UserRole::from($data['role']) : $target->role;

        // ادمینِ کل نباید نقشِ خودش را از ادمین‌کل پایین بیاورد و خود را قفل کند.
        if ($target->id === Auth::id() && $role !== UserRole::SuperAdmin) {
            throw ValidationException::withMessages([
                'role' => 'نمی‌توانید نقش حساب خودتان را از «ادمین کل» تغییر دهید.',
            ]);
        }

        $before = ['role' => $target->role->value, 'is_active' => (bool) $target->is_active];

        /*
         * نقش و مجتمع فقط از دفترِ عضویت (مرحلهٔ ۱۰ · فاز ۲): درونِ مجتمع همان عضویت نقشِ
         * تازه می‌گیرد؛ ارتقا به ادمینِ کل عضویت را با دلیلِ «promoted» می‌بندد — ادمینِ کل
         * به مجتمعِ خاصی وصل نیست.
         */
        if ($target->role !== $role) {
            $this->ledger->changeRole($target, $role, $request->user());
        }

        if (array_key_exists('is_active', $data)) {
            $target->is_active = $data['is_active'];
        }

        // ادمینِ کل همیشه فعال است.
        if ($role === UserRole::SuperAdmin) {
            $target->is_active = true;
        }

        $target->save();

        // «مرا به خاطر بسپار» نباید حسابِ خاموش را زنده نگه دارد
        if (! $target->is_active) {
            $target->trustedDevices()->delete();
        }

        /*
         * نقش و فعال‌بودن حساسِ‌ترین تغییرِ این پنل‌اند (ارتقا تا ادمینِ کل،
         * برگرداندنِ حسابِ غیرفعال) و تا مرحلهٔ ۹ · اصلاحاتِ پس از فاز ۶ هیچ
         * ردی نمی‌گذاشتند — برخلافِ غیرفعال‌سازی. حالا قبل و بعد ثبت می‌شود.
         */
        $after = ['role' => $target->role->value, 'is_active' => (bool) $target->is_active];
        if ($after !== $before) {
            Audit::log('member.updated', 'تغییر نقش یا وضعیت «'.$target->name.'»', $target, [
                'before' => $before,
                'after' => $after,
            ], $target->complex_id);
        }

        return response()->json([
            'message' => match (true) {
                $after['role'] !== $before['role'] => 'نقش کاربر به‌روزرسانی شد.',
                $after['is_active'] => 'کاربر از تعلیق خارج شد.',
                default => 'کاربر تعلیق شد و از همه‌ی داشبوردها بیرون رفت.',
            },
            'user' => $this->present($target->fresh('complex')),
        ]);
    }

    /** پیش از تأییدِ حذف: از کدام مجتمع‌ها می‌رود و چه چیزی پاک می‌شود («جزئیات ۶»، بندِ ۴) */
    public function erasure(string $user, AccountErasure $erasure): JsonResponse
    {
        return response()->json($erasure->preview(User::withoutGlobalScopes()->findOrFail($user)));
    }

    /**
     * حذفِ **کامل** و برگشت‌ناپذیرِ کاربر از ساکنا («جزئیات ۶»، بندِ ۴؛ `AccountErasure`). بستنِ برگشت‌پذیر همان خاموش کردنِ
     * «فعال» در `update` است.
     */
    public function destroy(Request $request, string $user, AccountErasure $erasure): JsonResponse
    {
        $target = User::withoutGlobalScopes()->findOrFail($user);
        $erasure->erase($request->user(), $target);

        return response()->json(['message' => 'کاربر «'.($target->name ?: $target->phone).'» و همه‌ی اطلاعاتش از ساکنا حذف شد.']);
    }

    /**
     * شکلِ خروجی حالا در `MemberResource` است.
     *
     * این متد یک پلِ کوتاه است تا فراخوانی‌های موجود دست‌نخورده بمانند؛
     * نقطه‌ی حقیقتِ ساختار یکی شد.
     */
    private function present(User $user): array
    {
        return (new MemberResource($user))->toArray(request());
    }
}
