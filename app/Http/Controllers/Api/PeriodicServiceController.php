<?php

namespace App\Http\Controllers\Api;

use App\Enums\ComplexType;
use App\Enums\ManagerPermission;
use App\Enums\ServiceCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\LinkExpenseRequest;
use App\Http\Requests\RateServiceRequest;
use App\Http\Requests\SavePeriodicServiceRequest;
use App\Http\Requests\SetServiceStatusRequest;
use App\Models\Expense;
use App\Models\PeriodicService;
use App\Models\ServiceRating;
use App\Services\Operations\OperationsDesk;
use App\Services\Operations\ServiceSchedule;
use App\Support\Audit;
use App\Support\Jalali;
use App\Support\Uploads;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * سرویس‌های دوره‌ای (۱۴/۶؛ سندِ مدیر ۱۸، سندِ واحد ۵۹–۶۵). دیدن برای هر عضو، نوشتن با «مدیریتِ عملیات». ساکن فقط می‌بیند،
 * امتیاز می‌دهد و مشکل گزارش می‌کند؛ یادداشتِ مدیر، هزینه و نامِ امتیازدهندگان فقط برای مدیر. ثبتِ برنامه هزینه نمی‌سازد.
 */
class PeriodicServiceController extends Controller
{
    public function __construct(private readonly OperationsDesk $desk, private readonly ServiceSchedule $schedule) {}

    public function index(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $manage = $this->desk->canManage($complex, $user, ManagerPermission::PeriodicServices);
        $today = ServiceSchedule::today();
        $period = Jalali::currentPeriod();

        $services = PeriodicService::query()->where('complex_id', $complex->id)->where('status', '!=', PeriodicService::REMOVED)
            ->when(! $manage, fn ($q) => $q->where('status', '!=', PeriodicService::ENDED))
            ->withAvg('ratings', 'score')->withCount('ratings')
            ->withSum('expenses as expenses_total', 'amount')
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'paused' THEN 1 ELSE 2 END")->orderBy('title')
            ->limit(200)->get();
        $mine = ServiceRating::query()->where('user_id', $user->id)->where('period', $period)
            ->whereIn('periodic_service_id', $services->pluck('id'))->pluck('score', 'periodic_service_id');

        return response()->json([
            'data' => $services->map(fn (PeriodicService $s) => [
                'id' => $s->id,
                'title' => $s->title,
                'category' => $s->category->value,
                'categoryOther' => $s->category_other,
                'categoryLabel' => $s->categoryLabel(),
                'description' => $s->description,
                'providerCompany' => $s->provider_company,
                'contactName' => $s->contact_name,
                'contactPhone' => $s->contact_phone,
                'location' => $s->location,
                'startTime' => $s->start_time,
                'durationMinutes' => $s->duration_minutes,
                'repeat' => $s->repeat,
                'repeatLabel' => $this->schedule->repeatLabel($s),
                'weekdays' => $s->weekdays,
                'everyDays' => $s->every_days,
                'startDate' => $s->start_date->toDateString(),
                'endDate' => $s->end_date?->toDateString(),
                'startDateLabel' => Jalali::date($s->start_date->toDateString()),
                'status' => $s->status,
                'statusLabel' => self::statusLabel($s->status),
                'next' => $this->next($s, $today),
                'ratingAverage' => $s->getAttribute('ratings_avg_score') !== null ? round((float) $s->getAttribute('ratings_avg_score'), 1) : null,
                'ratingPercent' => $s->getAttribute('ratings_avg_score') !== null ? (int) round((float) $s->getAttribute('ratings_avg_score') * 20) : null,
                'ratingCount' => (int) $s->ratings_count,
                'myScore' => $mine[$s->id] ?? null,
                'hasAttachment' => $s->attachment_path !== null,
                'hasImage' => $s->attachment_path !== null && ! str_ends_with($s->attachment_path, '.pdf'),
                // فقط مدیر
                ...($manage ? [
                    'adminNote' => $s->admin_note,
                    'estimatedCost' => $s->estimated_cost !== null ? (float) $s->estimated_cost : null,
                    'contractEndsOn' => $s->contract_ends_on?->toDateString(),
                    'expensesTotal' => (float) ($s->expenses_total ?? 0),
                ] : []),
            ])->values(),
            'can' => ['manage' => $manage, 'rate' => in_array($user->role->value, ['owner', 'tenant'], true)],
            'categories' => ServiceCategory::options(),
            'currency' => $complex->currencyLabel(),
            // دفترِ هزینه فقط در تجاری هست و فقط با مدیرِ اصلی (۱۶/۹)؛ در مسکونی (`ComplexType::Residential`) پیوندی نیست
            'canLinkExpense' => $complex->type === ComplexType::Commercial && $user->isAdmin(),
        ]);
    }

    public function store(SavePeriodicServiceRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $file = $request->file('attachment');
        $write = fn (?string $path) => tap(new PeriodicService([...$request->fields(), 'created_by' => $request->user()->id]), function (PeriodicService $service) use ($complex, $path, $file): void {
            $service->forceFill(['complex_id' => $complex->id, 'attachment_path' => $path, 'attachment_name' => $file ? Uploads::safeOriginalName($file) : null])->save();
        });
        $service = $file ? Uploads::keepIf($file, 'operations/'.$complex->id, $write) : $write(null);

        $this->desk->log($complex, 'service', $service->id, $request->user(), 'ثبتِ سرویس');
        Audit::log('service.created', 'ثبتِ سرویسِ دوره‌ای', $service);

        return response()->json(['message' => 'سرویس ثبت شد و روی تقویم می‌نشیند. هزینه‌ای از این ثبت ساخته نمی‌شود.', 'id' => $service->id], 201);
    }

    public function update(SavePeriodicServiceRequest $request, PeriodicService $service): JsonResponse
    {
        $complex = $this->requireComplex();
        $before = $this->schedule->repeatLabel($service).' از '.Jalali::date($service->start_date->toDateString()).' ساعت '.$service->start_time;
        $file = $request->file('attachment');
        if ($file) {
            // تصویرِ پیشین روی دیسک می‌ماند؛ فقط نشانیِ تازه جایش می‌نشیند
            Uploads::keepIf($file, 'operations/'.$complex->id, fn (string $path) => $service->forceFill(['attachment_path' => $path, 'attachment_name' => Uploads::safeOriginalName($file)])->save());
        }
        $service->update($request->fields());
        $after = $this->schedule->repeatLabel($service).' از '.Jalali::date($service->start_date->toDateString()).' ساعت '.$service->start_time;

        // تغییرِ برنامه تاریخچه دارد (مدیر ۱۸.۲)
        $this->desk->log($complex, 'service', $service->id, $request->user(), $before === $after ? 'ویرایشِ سرویس' : 'تغییرِ برنامه', $before === $after ? null : 'پیش از این: '.$before);
        Audit::log('service.updated', 'ویرایشِ سرویسِ دوره‌ای', $service);

        return response()->json(['message' => 'سرویس به‌روز شد.']);
    }

    /** توقف، ادامه یا پایانِ سرویس — سرویس حذف نمی‌شود و سابقه‌اش می‌ماند */
    public function status(SetServiceStatusRequest $request, PeriodicService $service): JsonResponse
    {
        $data = $request->validated();
        $service->forceFill(['status' => $data['status'], 'ended_at' => $data['status'] === PeriodicService::ENDED ? now() : null])->save();
        $this->desk->log($this->requireComplex(), 'service', $service->id, $request->user(), 'وضعیت: '.self::statusLabel($data['status']));

        return response()->json(['message' => 'وضعیتِ سرویس «'.self::statusLabel($data['status']).'» شد.']);
    }

    /** حذف (۱۶/۱۰): از فهرست، تقویم و دفترچه‌ی تلفن می‌رود؛ سابقه و امتیازها می‌مانند */
    public function destroy(Request $request, PeriodicService $service): JsonResponse
    {
        $service->forceFill(['status' => PeriodicService::REMOVED, 'ended_at' => $service->ended_at ?? now()])->save();
        $this->desk->log($this->requireComplex(), 'service', $service->id, $request->user(), 'حذفِ سرویس');
        Audit::log('service.removed', 'حذفِ سرویسِ دوره‌ای', $service);

        return response()->json(['message' => 'سرویس حذف شد.']);
    }

    /** مدیر: امتیازها با نام، گزارش‌ها جدا؛ تاریخچه و هزینه‌های پیوندشده */
    public function details(Request $request, PeriodicService $service): JsonResponse
    {
        return response()->json([
            'ratings' => ServiceRating::query()->where('periodic_service_id', $service->id)->with('user:id,name')->latest('id')->limit(50)->get()
                ->map(fn (ServiceRating $r) => ['id' => $r->id, 'name' => $r->user?->name, 'score' => $r->score, 'comment' => $r->comment, 'period' => Jalali::periodLabel($r->period)])->values(),
            'expenses' => $this->requireComplex()->type !== ComplexType::Commercial || ! $request->user()->isAdmin() ? [] : Expense::query()->where('periodic_service_id', $service->id)->latest('id')->get()
                ->map(fn (Expense $e) => ['id' => $e->id, 'title' => $e->title, 'amount' => (float) $e->amount, 'date' => $e->spend_date ? Jalali::date($e->spend_date) : null])->values(),
            'history' => $this->desk->history('service', $service->id, true),
        ]);
    }

    /**
     * امتیازِ این دوره (واحد ۶۴): یک ردیف برای هر حساب، سرویس و ماهِ شمسی؛ ثبتِ دوباره همان را عوض می‌کند. فقط سرویسی که برنامه‌اش
     * شروع شده و پایان نیافته.
     */
    public function rate(RateServiceRequest $request, PeriodicService $service): JsonResponse
    {
        abort_if($service->status === PeriodicService::ENDED || $service->start_date->toDateString() > ServiceSchedule::today()->toDateString(), 422, 'این سرویس هنوز شروع نشده یا پایان یافته است.');

        $rating = ServiceRating::query()->firstOrNew(['periodic_service_id' => $service->id, 'user_id' => $request->user()->id, 'period' => Jalali::currentPeriod()]);
        $rating->fill($request->validated());
        $rating->forceFill(['complex_id' => $service->complex_id])->save();

        return response()->json(['message' => 'امتیاز شما ثبت شد.']);
    }

    /** پیوند به هزینه‌ی ثبت‌شده (مدیر ۱۸.۵) — هزینه این‌جا ساخته نمی‌شود و دوباره شمرده هم نمی‌شود */
    public function linkExpense(LinkExpenseRequest $request, PeriodicService $service): JsonResponse
    {
        $expense = $this->desk->validExpense((int) $request->validated('expense_id'));
        $expense->forceFill(['periodic_service_id' => $service->id])->save();
        $this->desk->log($this->requireComplex(), 'service', $service->id, $request->user(), 'پیوند به هزینه‌ی «'.$expense->title.'»');

        return response()->json(['message' => 'هزینه به این سرویس پیوند خورد.']);
    }

    /** هزینه‌های ثبت‌شده‌ی همین مجتمع برای پیوند (`Expense` فقط تأییدشده و ابطال‌نشده را می‌دهد) */
    public function expenseOptions(): JsonResponse
    {
        $this->requireComplex();

        return response()->json(['data' => Expense::query()->latest('id')->limit(100)->get(['id', 'title', 'amount', 'periodic_service_id'])
            ->map(fn (Expense $e) => ['id' => $e->id, 'title' => $e->title, 'amount' => (float) $e->amount, 'serviceId' => $e->getAttribute('periodic_service_id')])->values()]);
    }

    public function attachment(PeriodicService $service): Response
    {
        abort_if($service->attachment_path === null, 404);

        return Uploads::serveAttachment($service->attachment_path, 'image', $service->attachment_name);
    }

    /** نزدیک‌ترین نمونه‌ی ۹۲ روزِ آینده */
    private function next(PeriodicService $service, CarbonImmutable $today): ?string
    {
        $dates = $this->schedule->datesBetween($service, $today, $today->addDays(92));

        return isset($dates[0]) ? Jalali::date($dates[0]) : null;
    }

    private static function statusLabel(string $status): string
    {
        return match ($status) {
            PeriodicService::PAUSED => 'متوقف',
            PeriodicService::ENDED => 'پایان‌یافته',
            default => 'فعال',
        };
    }
}
