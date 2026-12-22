<?php

namespace App\Http\Middleware;

use App\Enums\Feature;
use App\Models\Complex;
use App\Services\Subscription\Entitlements;
use App\Support\ComplexResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `entitled:<کلید>` — مسیرِ قابلیتِ پلن را سمتِ سرور می‌بندد (مرحلهٔ ۱۴/۱؛ سندِ اولیه ۷.۵).
 *
 * پنهان‌کردنِ دکمه کافی نیست: کاربری که مستقیم به API می‌زند یا `plan_id` را دست‌کاری می‌کند باید همین ۴۰۲ را بگیرد.
 * ورودی **مجتمعِ فعالِ همین نشست** است (`SetCurrentComplex`)، پس پلنِ مجتمعِ دیگرِ همان حساب به این‌جا نمی‌رسد.
 *
 * سوپر ادمین و درخواستِ بی‌مجتمع (زمینه‌ی سکو یا حسابِ اولیه) از این قاعده بیرون‌اند: قابلیتِ پلن مالِ مجتمع است و
 * کنترلرِ همان مسیر برای این دو حالت قاعده‌ی خودش را دارد.
 */
class EnsureEntitled
{
    public function __construct(private readonly Entitlements $entitlements) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $user = $request->user();

        if ($user === null || $user->isSuperAdmin()) {
            return $next($request);
        }

        $complex = $request->attributes->get(SetCurrentComplex::COMPLEX);
        if (! $complex instanceof Complex) {
            $id = ComplexResolver::idFor($user);
            $complex = $id === null ? null : Complex::withoutGlobalScopes()->find($id);
        }

        if ($complex === null) {
            return $next($request);
        }

        $key = Feature::from($feature);

        if ($this->entitlements->allows($complex, $key)) {
            return $next($request);
        }

        // ۴۰۲ فقط وقتی پلنِ بالاتر بازش می‌کند؛ قابلیتی که به این نوع عرضه نمی‌شود (یا بازنشسته است) ۴۰۳ است
        return response()->json(Entitlements::denial($key, $complex->type), $key->availableFor($complex->type) ? 402 : 403);
    }
}
