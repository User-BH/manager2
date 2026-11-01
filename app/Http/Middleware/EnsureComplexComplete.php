<?php

namespace App\Http\Middleware;

use App\Models\Complex;
use App\Services\Completion\CompletionPolicy;
use App\Support\ComplexResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `complex-complete` — قفلِ مجتمعِ ناقص (مرحلهٔ ۱۴/۱؛ تصمیمِ د-۵؛ سندِ مدیر ۴.۳ و ۴.۴).
 *
 * فقط روی کارهایی که بی اطلاعاتِ معتبرِ مجتمع داده‌ی نادرست می‌سازند: صدورِ قبض، دعوت و QR و پذیرشِ عضو، و پیامکِ
 * یادآوری. اطلاعات و تنظیماتِ مجتمع، خریدِ پلن، مدیران، تیکت و خروج باز می‌مانند تا مدیر بتواند همان کمبود را رفع کند.
 * پیام دقیقاً می‌گوید کدام فیلد مانده (۴.۳). سوپر ادمین (پشتیبانی) از این قفل بیرون است.
 */
class EnsureComplexComplete
{
    public function __construct(private readonly CompletionPolicy $completion) {}

    public function handle(Request $request, Closure $next): Response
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

        $missing = $this->completion->complexMissing($complex);

        return $missing === [] ? $next($request) : response()->json([
            'message' => 'ابتدا «اطلاعاتِ مجتمع» را تکمیل کنید. مانده: '.implode('، ', $missing).'.',
            'code' => 'complex.incomplete',
            'missing' => $missing,
        ], 423);
    }
}
