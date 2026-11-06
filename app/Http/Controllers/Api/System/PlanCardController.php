<?php

namespace App\Http\Controllers\Api\System;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\SavePlanCardRequest;
use App\Models\Plan;
use App\Models\PlanCardVersion;
use App\Support\Audit;
use App\Support\Jalali;
use App\Support\PlanCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * متنِ کارتِ پلن با پیش‌نویس، پیش‌نمایش، انتشار و تاریخچه (۱۴/۹؛ سند ۸–۱۱). فقط نمایش است: Entitlement، قیمت و سفارش‌های گذشته را عوض نمی‌کند. قابلیتِ کارت فقط از کاتالوگِ
 * همان سطح است، پس کارت چیزی را که پلن ندارد وعده نمی‌دهد.
 */
class PlanCardController extends Controller
{
    public function show(Plan $plan): JsonResponse
    {
        $versions = PlanCardVersion::query()->where('plan_id', $plan->id)->with('publisher:id,name')->latest('number')->limit(30)->get();
        $draft = $versions->firstWhere('status', PlanCardVersion::DRAFT);
        $published = $versions->firstWhere('status', PlanCardVersion::PUBLISHED);

        return response()->json([
            'plan' => ['id' => $plan->id, 'name' => $plan->name, 'description' => $plan->description, 'tierLabel' => $plan->tier?->label(), 'sortOrder' => $plan->sort_order],
            // پلنِ پیشینه‌ی بی سطح کاتالوگ ندارد و ویرایشگرش بسته است
            'options' => $plan->tier === null ? [] : PlanCatalog::cardOptions($plan),
            'draft' => $draft ? self::present($draft) : null,
            'published' => $published ? self::present($published) : null,
            'current' => PlanCatalog::capabilities($plan),
            'versions' => $versions->map(fn (PlanCardVersion $v) => self::present($v))->values(),
        ]);
    }

    /** ذخیره‌ی پیش‌نویس؛ کارتِ خریداران تا انتشار عوض نمی‌شود */
    public function save(SavePlanCardRequest $request, Plan $plan): JsonResponse
    {
        $data = $request->validated();
        $this->assertItems($plan, $data['items']);

        $version = DB::transaction(function () use ($plan, $data, $request): PlanCardVersion {
            Plan::query()->lockForUpdate()->findOrFail($plan->id);
            $draft = PlanCardVersion::query()->where('plan_id', $plan->id)->where('status', PlanCardVersion::DRAFT)->first();
            $fields = ['title' => $data['title'], 'description' => $data['description'] ?? null, 'badge' => $data['badge'] ?? null, 'items' => $data['items'], 'sort_order' => $data['sort_order'] ?? $plan->sort_order, 'note' => $data['note'] ?? null];

            if ($draft !== null) {
                $draft->update($fields);

                return $draft;
            }

            return PlanCardVersion::query()->create([...$fields, 'plan_id' => $plan->id, 'number' => (int) PlanCardVersion::query()->where('plan_id', $plan->id)->max('number') + 1, 'created_by' => $request->user()->id]);
        }, attempts: 3);

        return response()->json(['message' => 'پیش‌نویس ذخیره شد؛ کارتِ خریداران هنوز عوض نشده است.', 'draft' => self::present($version)]);
    }

    /** انتشارِ پیش‌نویس؛ پلنی که اعتبارسنجی نشود منتشر نمی‌شود (سند ۱۱) */
    public function publish(Request $request, Plan $plan): JsonResponse
    {
        DB::transaction(function () use ($plan, $request): void {
            Plan::query()->lockForUpdate()->findOrFail($plan->id);
            $draft = PlanCardVersion::query()->where('plan_id', $plan->id)->where('status', PlanCardVersion::DRAFT)->first();
            if ($draft === null) {
                throw DomainException::conflict('پیش‌نویسی برای انتشار نیست.', 'plan_card.no_draft');
            }
            $this->assertItems($plan, $draft->items);
            if (! $plan->prices()->where('is_active', true)->where('price', '>', 0)->exists()) {
                throw DomainException::invalid('این پلن قیمتِ فعال ندارد و کارتش ناقص منتشر می‌شود.', 'plan_card.no_price');
            }

            $before = PlanCardVersion::query()->where('plan_id', $plan->id)->where('status', PlanCardVersion::PUBLISHED)->first();
            $before?->forceFill(['status' => PlanCardVersion::ARCHIVED])->save();
            $draft->forceFill(['status' => PlanCardVersion::PUBLISHED, 'published_by' => $request->user()->id, 'published_at' => now()])->save();
            $plan->forceFill(['sort_order' => $draft->sort_order])->save();

            Audit::log('plan_card.published', 'انتشارِ کارتِ پلن', $plan, [
                'version' => $draft->number,
                'before' => $before ? ['title' => $before->title, 'items' => $before->items] : null,
                'after' => ['title' => $draft->title, 'items' => $draft->items],
            ]);
        }, attempts: 3);

        return response()->json(['message' => 'کارت منتشر شد. دسترسیِ مشترکان و قیمتِ سفارش‌های گذشته عوض نشد.']);
    }

    /** @param  list<string>  $items */
    private function assertItems(Plan $plan, array $items): void
    {
        $allowed = array_column(PlanCatalog::cardOptions($plan), 'key');
        if ($plan->tier === null) {
            throw ValidationException::withMessages(['items' => 'پلنِ بی سطح کارتِ قابلِ ویرایش ندارد.']);
        }
        foreach ($items as $key) {
            if (! in_array($key, $allowed, true)) {
                throw ValidationException::withMessages(['items' => 'قابلیتی که این پلن ندارد یا ناشناخته است، روی کارت نمی‌آید.']);
            }
        }
    }

    /** @return array<string, mixed> */
    private static function present(PlanCardVersion $v): array
    {
        return [
            'id' => $v->id,
            'number' => $v->number,
            'status' => $v->status,
            'title' => $v->title,
            'description' => $v->description,
            'badge' => $v->badge,
            'items' => $v->items,
            'sortOrder' => $v->sort_order,
            'note' => $v->note,
            'publishedBy' => $v->publisher?->name,
            'publishedAt' => $v->published_at ? Jalali::dateTime($v->published_at) : null,
        ];
    }
}
