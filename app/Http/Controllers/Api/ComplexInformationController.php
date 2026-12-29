<?php

namespace App\Http\Controllers\Api;

use App\Enums\ComplexType;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateComplexInformationRequest;
use App\Models\Building;
use App\Models\Complex;
use App\Models\Unit;
use App\Models\User;
use App\Services\Account\ComplexClosure;
use App\Services\Account\ComplexMembers;
use App\Services\Completion\CompletionPolicy;
use App\Support\Audit;
use App\Support\Information\InformationForms;
use App\Support\SessionContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * «اطلاعاتِ مجتمع» برای مدیر (مرحلهٔ ۱۰ · فاز ۷؛ بندهای ۷ و ۱۸ ِ فایلِ معماری).
 *
 * دو نیمه دارد و این تفکیک عمدی است (بندِ ۲ — یک منبعِ حقیقت):
 *   • آنچه مدیر می‌نویسد — هویت، ساختار و بخش‌های مشترک، امکانات، مدیریت — روی خودِ مجتمع؛
 *   • آنچه از داده بیرون می‌آید — ساختمان، بلوک، طبقه، واحد، فضای تجاری، مالک، مستأجر، خالی، فعال، مدیران — هر
 *     بار حساب می‌شود و هرگز ذخیره نمی‌شود، تا هیچ‌وقت با واقعیت ناهمخوان نشود.
 */
class ComplexInformationController extends Controller
{
    /** نوع‌هایی از واحد که «فضای تجاری» شمرده می‌شوند (۷.۲) */
    private const COMMERCIAL_UNIT_TYPES = ['commercial', 'shop', 'office'];

    public function show(): JsonResponse
    {
        return response()->json($this->payload($this->complex()));
    }

    public function update(UpdateComplexInformationRequest $request): JsonResponse
    {
        $complex = $this->complex();
        $values = $request->fields();
        $columns = array_intersect_key($values, array_flip(InformationForms::COMPLEX_COLUMNS));
        $first = $complex->information_completed_at === null;

        $complex->forceFill([
            ...$columns,
            'facilities' => $values['facilities'] ?? [],
            'details' => array_filter(array_diff_key($values, $columns), fn ($v): bool => $v !== null && $v !== []) ?: null,
            'information_completed_at' => $complex->information_completed_at ?? now(),
        ])->save();

        Audit::log('complex.information_updated', 'به‌روزرسانی اطلاعات مجتمع', $complex, ['first' => $first]);

        return response()->json([
            ...$this->payload($complex->fresh() ?? $complex),
            'message' => 'اطلاعات مجتمع ذخیره شد.',
        ]);
    }

    /** حذفِ مجتمع — فقط نخستین مدیر (`ComplexClosure` زیرِ قفل می‌سنجد)؛ همه به داشبوردِ اولیه می‌روند («جزئیات ۵»، بندِ ۳) */
    public function destroy(Request $request, ComplexClosure $closure): JsonResponse
    {
        $user = $request->user();
        $closure->close($user, $this->requireComplex()->id);
        // حسابی که مجتمعِ دیگری هم دارد: این مرورگر به داشبوردِ اولیه می‌رود، نه به مجتمعِ دیگر
        if ($user->complex_id !== null) {
            SessionContext::pin($user, SessionContext::DETACHED);
        }

        return response()->json(['message' => 'مجتمع حذف شد.']);
    }

    /** @return array<string, mixed> */
    private function payload(Complex $complex): array
    {
        $fields = InformationForms::complex($complex->type);
        $values = [];
        foreach (array_keys(InformationForms::labels($fields)) as $name) {
            $values[$name] = in_array($name, InformationForms::COMPLEX_COLUMNS, true) ? $complex->getAttribute($name) : ($complex->details[$name] ?? null);
        }

        return [
            // فرمِ رابط از همین دو ساخته می‌شود (۱۶/۵)؛ مسکونی و تجاری فهرستِ جدا دارند
            'fields' => InformationForms::describe($fields),
            'values' => $values,
            // از خریدِ اشتراک؛ ویرایشش در «تنظیمات اشتراک» (ت-۲)
            'unitsPurchased' => $complex->units_purchased,
            'information' => [
                'name' => $complex->name,
                'type' => $complex->type->value,
                'typeLabel' => $complex->type->label(),
                'brandName' => $complex->brand_name,
                'address' => $complex->address,
                'province' => $complex->province,
                'city' => $complex->city,
                'postalCode' => $complex->postal_code,
                'latitude' => $complex->latitude !== null ? (float) $complex->latitude : null,
                'longitude' => $complex->longitude !== null ? (float) $complex->longitude : null,
                'description' => $complex->description,
                'structure' => $complex->structure,
                'commonAreas' => $complex->common_areas,
                'facilities' => $complex->facilities ?? [],
                'facilitiesOther' => $complex->facilities_other,
                'phone' => $complex->phone,
                'board' => $complex->board,
                'responseHours' => $complex->response_hours,
                'emergencyInfo' => $complex->emergency_info,
                'completedAt' => $complex->information_completed_at?->toIso8601String(),
            ],
            'derived' => $this->derived($complex),
            // ۱۴/۱ (د-۵): تا کامل نشود، قبض و دعوت و QR و پیامک بسته است
            'completion' => ['missing' => app(CompletionPolicy::class)->complexMissing($complex)],
            'facilityOptions' => collect(InformationForms::describe($fields))->firstWhere('name', 'facilities')['options'] ?? [],
        ];
    }

    /**
     * شمارش‌های ۷.۲، ۷.۳ و ۷.۵ — از خودِ داده.
     *
     * @return array<string, mixed>
     */
    private function derived(Complex $complex): array
    {
        // دامنه‌ی مستأجر همین مجتمع را می‌دهد؛ شرطِ صریح فقط برای خواننده‌ی کد
        $units = Unit::query()->where('complex_id', $complex->id);
        $current = DB::table('unit_user')->where('complex_id', $complex->id)->where('is_current', true);

        $unitsCount = (clone $units)->count();
        $occupied = (clone $current)->distinct()->count('unit_id');

        return [
            'buildings' => Building::where('complex_id', $complex->id)->count(),
            'blocks' => (clone $units)->whereNotNull('block')->distinct()->count('block'),
            'floors' => (int) (Building::where('complex_id', $complex->id)->max('floors_count') ?? (clone $units)->max('floor') ?? 0),
            'units' => $unitsCount,
            // نوع مالِ مجتمع است: همه‌ی واحدهای مجتمعِ تجاری فضای تجاری‌اند، حتی واحدی که مدیر بی اطلاعات ساخته
            'commercialSpaces' => $complex->type === ComplexType::Commercial ? $unitsCount : (clone $units)->whereIn('unit_type', self::COMMERCIAL_UNIT_TYPES)->count(),
            'owners' => (clone $current)->where('relation', 'owner')->distinct()->count('user_id'),
            'tenants' => (clone $current)->where('relation', 'tenant')->distinct()->count('user_id'),
            'occupiedUnits' => $occupied,
            'vacantUnits' => max(0, $unitsCount - $occupied),
            'activeUnits' => (clone $units)->where('is_active', true)->count(),
            'managers' => ComplexMembers::query($complex->id, [UserRole::ComplexAdmin])->orderBy('users.name')
                ->get()->map(fn (User $u) => $u->name)->values()->all(),
        ];
    }

    /**
     * ردیفِ تازه‌ی مجتمعِ فعال — همان دلیلِ `JoinLinkController::complex`: نمونه‌ی نگه‌داشته روی کنترلر در فرایندِ
     * ماندگار کهنه می‌شود.
     */
    private function complex(): Complex
    {
        return Complex::query()->findOrFail($this->requireComplex()->id);
    }
}
