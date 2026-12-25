<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReorderDashboardRequest;
use App\Http\Requests\UpdateDashboardPreferenceRequest;
use App\Models\User;
use App\Services\Dashboard\DashboardPreferences;
use App\Support\Dashboard\DashboardMenu;
use App\Support\Dashboard\DashboardThemes;
use App\Support\Dashboard\DashboardWidgets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** «تنظیمات داشبورد» (مرحلهٔ ۱۶ · فاز ۵): چینش و تمِ خودِ حساب برای همین نوع داشبورد. */
class DashboardPreferenceController extends Controller
{
    public function __construct(private readonly DashboardPreferences $preferences) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->payload($request->user()));
    }

    public function update(UpdateDashboardPreferenceRequest $request): JsonResponse
    {
        $kind = $this->kind($request->user());
        $data = $request->validated();
        $widgets = isset($data['widgets'])
            ? array_map(fn (array $w): array => ['key' => $w['key'], 'visible' => $w['visible']], DashboardWidgets::resolve($kind, array_map(
                fn (array $w): array => ['key' => (string) $w['key'], 'visible' => (bool) $w['visible']],
                array_values($data['widgets']),
            )))
            : null;

        $this->preferences->save($request->user(), $kind, $widgets, isset($data['themes']) ? DashboardThemes::resolve($data['themes']) : null);

        return response()->json([...$this->payload($request->user()), 'message' => 'تنظیمات داشبورد ذخیره شد.']);
    }

    /** جابه‌جاییِ کارت‌ها در خودِ داشبورد: فقط ترتیب، نه دیده‌شدن و نه تم */
    public function reorder(ReorderDashboardRequest $request): JsonResponse
    {
        /** @var list<string> $keys */
        $keys = array_values($request->validated()['widgets']);
        $this->preferences->reorder($request->user(), $this->kind($request->user()), $keys);

        return response()->json(['message' => 'چینش داشبورد ذخیره شد.']);
    }

    private function kind(User $user): string
    {
        return DashboardPreferences::kind($user, $this->currentComplex())
            ?? throw DomainException::precondition('ابتدا یک مجتمع را انتخاب کنید.', 'complex.not_selected');
    }

    /** @return array<string, mixed> */
    private function payload(User $user): array
    {
        $kind = $this->kind($user);
        $stored = $this->preferences->find($user, $kind);
        $list = fn (array $map): array => array_map(fn (string $key, string $label): array => ['key' => $key, 'label' => $label], array_keys($map), $map);

        return [
            'dashboard' => $kind,
            'widgets' => DashboardWidgets::resolve($kind, $stored?->widgets),
            'themes' => DashboardThemes::resolve($stored?->themes),
            // سوپر ادمین پیام‌رسان ندارد؛ انتخابِ رنگش دکمه‌ی بی‌اثر می‌شد (۱۶/۱۲)
            'surfaces' => $list($kind === DashboardMenu::PLATFORM ? array_diff_key(DashboardThemes::SURFACES, ['messenger' => true]) : DashboardThemes::SURFACES),
            'accents' => $list(DashboardThemes::ACCENTS),
            'backgrounds' => $list(DashboardThemes::BACKGROUNDS),
        ];
    }
}
