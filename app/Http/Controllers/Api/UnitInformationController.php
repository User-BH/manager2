<?php

namespace App\Http\Controllers\Api;

use App\Enums\ComplexType;
use App\Enums\OccupancyStatus;
use App\Enums\ResidentRelation;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateMyUnitInformationRequest;
use App\Http\Requests\UpdateUnitInformationRequest;
use App\Models\Complex;
use App\Models\Unit;
use App\Models\User;
use App\Services\Completion\CompletionPolicy;
use App\Services\Units\UnitDeclarations;
use App\Support\Audit;
use App\Support\Information\InformationForms;
use App\Support\Information\UnitNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * «اطلاعاتِ واحد» (مرحلهٔ ۱۰ · فاز ۷؛ از ۱۶/۵ فرمِ کاملِ جدا برای مسکونی و تجاری).
 *
 * دو در:
 *   - `my-unit`: مالک یا مستأجر واحدِ خودش را با شماره و نسبت می‌نویسد (`UnitDeclarations`). بی واحد هم کار می‌کند —
 *     عضوی که با لینک یا QR آمده هنوز واحدی ندارد.
 *   - `units/{unit}/information`: «اطلاعاتِ ثبت‌شده» ِ مدیر روی خودِ واحد. مالک و مستأجرِ فعلی فقط می‌خوانند؛ دیگران همان
 *     ۴۰۴ ِ «نیست».
 *
 * فیلدها، «لازم» بودن و گزینه‌ها فقط از `InformationForms`؛ رابط همان فهرست را می‌گیرد و فرمش را از آن می‌سازد.
 */
class UnitInformationController extends Controller
{
    public const UNIT_TYPES = [
        'residential' => 'مسکونی',
        'commercial' => 'تجاری',
        'office' => 'اداری',
        'shop' => 'مغازه',
        'other' => 'سایر',
    ];

    public const ORIENTATIONS = InformationForms::ORIENTATIONS;

    /* ── خودِ عضو ─────────────────────────────────────────────────────────── */

    public function mine(Request $request, UnitDeclarations $declarations): JsonResponse
    {
        return response()->json($this->minePayload($request->user(), $this->requireComplex(), $declarations));
    }

    public function saveMine(UpdateMyUnitInformationRequest $request, UnitDeclarations $declarations): JsonResponse
    {
        $complex = $this->requireComplex();
        $data = $request->validated();

        $declarations->save(
            $request->user(),
            $complex,
            UnitNumber::compose($data['unit_digits'], $data['unit_suffix'] ?? null),
            ResidentRelation::from($data['relation']),
            $request->fields(),
        );

        // عمداً یک پیام برای هر نتیجه: عضو نمی‌فهمد جایش پر بوده؛ مدیر می‌بیند (سند: «هیچ ارور یا پیامی برای واحد نیاید»)
        return response()->json([
            ...$this->minePayload($request->user(), $complex, $declarations),
            'message' => 'اطلاعات واحد ذخیره شد.',
        ]);
    }

    /**
     * سوپر ادمین هم همین را برای یک عضو، فقط خواندنی، می‌بیند (`System\AccountDetailController`).
     *
     * @return array<string, mixed>
     */
    public function minePayload(User $user, Complex $complex, UnitDeclarations $declarations): array
    {
        $fields = InformationForms::unit($complex->type);
        $declaration = $declarations->of($user, $complex->id);
        // جای امروزش در واحد (چه مدیر داده، چه خودش نوشته) بر نوشته‌ی قدیمی مقدم است
        $tenure = $declarations->currentTenure($user, $complex->id);
        $unit = $tenure->unit ?? $declaration?->unit;
        $number = $tenure?->unit->unit_number ?? $declaration?->unit_number;
        $parts = $number !== null ? UnitNumber::parse($number) : null;

        return [
            'type' => $complex->type->value,
            'identity' => [
                'digits' => $parts['digits'] ?? '',
                'suffix' => $parts['suffix'] ?? '',
                'number' => $number,
                'relation' => ($tenure->relation ?? $declaration?->relation)?->value,
                // فقط شماره‌ای که مدیر آزاد نوشته («QR-1») و در دو خانه‌ی عدد و حرف جا نمی‌شود قفل است؛ بقیه از همان اول نوشتنی‌اند («جزئیات ۲»، بندِ ۳)
                'assigned' => $declarations->fixedTenure($user, $complex->id) !== null,
            ],
            'fields' => InformationForms::describe($fields),
            // نوشته‌ی خودش؛ و اگر هنوز چیزی ننوشته، آن‌چه از واحد معلوم است
            'values' => (object) ($declaration->details ?? ($unit !== null ? self::valuesOf($unit, $complex->type) : [])),
            'complexAddress' => $complex->address,
            'savedAt' => $declaration?->updated_at?->toIso8601String(),
            'completion' => ['missing' => app(CompletionPolicy::class)->memberMissing($user, $complex)['missing'] ?? []],
        ];
    }

    /* ── اطلاعاتِ ثبت‌شده‌ی مدیر ───────────────────────────────────────────── */

    public function show(Unit $unit): JsonResponse
    {
        $this->authorizeFor($unit);

        return response()->json($this->payload($unit));
    }

    public function update(UpdateUnitInformationRequest $request, Unit $unit): JsonResponse
    {
        $this->authorizeFor($unit);
        if (! $request->user()->isAdmin()) {
            throw DomainException::invalid('اطلاعات واحد خود را از «اطلاعات واحد» بنویسید.', 'unit.use_my_unit');
        }

        $first = $unit->registered_at === null;
        self::register($unit, $request->fields());

        Audit::log('unit.information_updated', 'ثبت اطلاعات واحد به‌دست مدیر', $unit, [
            'unit_number' => $unit->unit_number,
            'first' => $first,
        ]);

        return response()->json([...$this->payload($unit->fresh() ?? $unit), 'message' => 'اطلاعات واحد ذخیره شد.']);
    }

    /**
     * نوشتنِ ثبت‌شده‌ی مدیر: ستون‌ها روی خودِ ستون، بقیه در `details`؛ از این لحظه نوشته‌ی عضو ردیف را عوض نمی‌کند.
     *
     * @param  array<string, mixed>  $values
     */
    public static function register(Unit $unit, array $values): void
    {
        $columns = array_intersect_key($values, array_flip(InformationForms::UNIT_COLUMNS));
        // ستون‌های شمارشی `NOT NULL` ‌اند: خالی یعنی مقدارِ پیش‌فرض، نه null
        foreach (['residents_count' => 0, 'parking_count' => 0, 'storage_count' => 0] as $column => $default) {
            if (array_key_exists($column, $columns)) {
                $columns[$column] ??= $default;
            }
        }

        $unit->forceFill([
            ...$columns,
            'details' => array_filter(array_diff_key($values, $columns), fn ($v): bool => $v !== null && $v !== [] && $v !== '') ?: null,
            'registered_at' => now(),
            'information_completed_at' => $unit->information_completed_at ?? now(),
        ])->save();
    }

    /** @return array<string, mixed> */
    private function payload(Unit $unit): array
    {
        $unit->loadMissing('building:id,name');
        $type = $this->requireComplex()->type;

        return [
            'type' => $type->value,
            'fields' => InformationForms::describe(InformationForms::unit($type)),
            'values' => (object) self::valuesOf($unit, $type),
            'registeredAt' => $unit->registered_at?->toIso8601String(),
            'managed' => [
                'unitNumber' => $unit->unit_number,
                'floor' => (int) $unit->floor,
                'building' => $unit->building?->name,
                'area' => (float) $unit->area,
                'parkingCount' => (int) $unit->parking_count,
                'storageCount' => (int) $unit->storage_count,
                'occupancyLabel' => $unit->occupancy_status instanceof OccupancyStatus ? $unit->occupancy_status->label() : null,
            ],
            // از دوره‌های سکونتِ فعلی و حساب‌ها — نه کپی
            'people' => DB::table('unit_user')
                ->join('users', 'users.id', '=', 'unit_user.user_id')
                ->where('unit_user.unit_id', $unit->id)
                ->where('unit_user.is_current', true)
                ->orderBy('unit_user.relation')
                ->get(['users.name', 'users.phone', 'unit_user.relation'])
                ->map(fn (object $p) => [
                    'name' => $p->name,
                    'phone' => $p->phone,
                    'relationLabel' => ResidentRelation::from($p->relation)->label(),
                ])->values(),
            'completion' => ['missing' => app(CompletionPolicy::class)->unitMissing($unit, $type)],
        ];
    }

    /**
     * مقدارهای یک واحد با نامِ همان فیلدها. مساحت و ساکنِ صفر یعنی «نوشته نشده».
     *
     * @return array<string, mixed>
     */
    public static function valuesOf(Unit $unit, ComplexType $type): array
    {
        $values = [];
        foreach (array_keys(InformationForms::labels(InformationForms::unit($type))) as $name) {
            $value = in_array($name, InformationForms::UNIT_COLUMNS, true)
                ? $unit->getAttribute($name)
                : ($unit->details[$name] ?? null);
            $values[$name] = match ($name) {
                'area' => (float) $value ?: null,
                'residents_count' => (int) $value ?: null,
                default => $value,
            };
        }

        return $values;
    }

    private function authorizeFor(Unit $unit): void
    {
        abort_unless(self::mayAccess(Auth::user(), $unit), 404);
    }

    /** مدیر (در زمینه‌ی همان مجتمع؛ اتصالِ مدل این را تضمین می‌کند)، یا مالک/مستأجرِ فعلیِ همین واحد */
    public static function mayAccess(?User $user, Unit $unit): bool
    {
        return $user !== null && ($user->isAdmin() || DB::table('unit_user')
            ->where('unit_id', $unit->id)
            ->where('user_id', $user->id)
            ->where('is_current', true)
            ->exists());
    }
}
