<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AttachBillRequest;
use App\Http\Requests\VoidBillRequest;
use App\Models\Bill;
use App\Models\BillEvent;
use App\Models\User;
use App\Services\Charge\BillGenerator;
use App\Services\Charge\BillVoiding;
use App\Support\Jalali;
use App\Support\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BillController extends Controller
{
    /**
     * سقفِ ردیف در یک پاسخ.
     *
     * بزرگ‌ترین مجتمعی که سراغ داریم چند صد واحد است؛ این عدد جا برای رشد
     * می‌گذارد و در عین حال جلوی پاسخِ چند مگابایتی را می‌گیرد.
     *
     * از پیکربندی خوانده می‌شود و نه ثابتِ کلاس، تا آزمون بتواند حالتِ
     * بریده‌شدن را با چند ردیف بسازد. بدونِ این، تنها راهِ سنجیدنِ
     * محافظِ «جمع‌ها از SQL می‌آید» ساختنِ هزار قبض بود — و محافظی که
     * آزمودنش گران باشد، عملاً آزموده نمی‌شود.
     */
    private function maxRows(): int
    {
        return (int) config('app.bills_max_rows', 1000);
    }

    public function index(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $period = $request->query('period', Jalali::currentPeriod());

        /*
         * فهرستِ قبض‌ها **صفحه‌بندی نمی‌شود** — و این عمدی است (R30).
         *
         * مدیر این جدول را برای اسکن‌کردن باز می‌کند («کدام واحدها هنوز
         * نداده‌اند؟»)، نه برای خواندنِ یک ردیف. با صفحه‌بندی باید بین
         * صفحه‌ها بپرد و جمع‌ها را در ذهنش نگه دارد.
         *
         * در عوض، جمع‌ها همین‌جا در SQL حساب می‌شوند و رابط ردیف‌ها را
         * **مجازی** رندر می‌کند (`useVirtualRows`)، پس مجتمعِ ۵۰۰ واحدی هم
         * فقط ~۲۰ ردیفِ DOM دارد. سقفِ صریح هم هست تا اگر روزی مجتمعی از
         * این بزرگ‌تر شد، پاسخ بی‌سروصدا غول نشود.
         */
        $bills = Bill::where('period', $period)
            ->with('unit')
            ->join('units', 'bills.unit_id', '=', 'units.id')
            // ترتیبِ عددیِ طبیعی (۱۴/۲؛ سندِ مدیر ۹): «۲» پیش از «۱۰»
            ->orderByRaw('length(units.unit_number), units.unit_number')
            ->select('bills.*')
            ->limit($this->maxRows())
            ->get();

        // جمع‌ها از کلِ دوره‌اند و نه از ردیف‌های برگشته، وگرنه با رسیدن به
        // سقف، مبلغِ کل بی‌سروصدا کمتر از واقعیت نشان داده می‌شد.
        $totals = Bill::where('period', $period)
            ->selectRaw('coalesce(sum(total_amount), 0) as total, coalesce(sum(paid_amount), 0) as collected')
            // آرایه و نه مدل: این ردیف یک قبضِ واقعی نیست و ستون‌هایش هم
            // ستون‌های `Bill` نیستند، پس تظاهر به مدل‌بودن فقط تحلیل را گمراه می‌کند
            ->toBase()
            ->first();

        // انتخابگر دوره: چند ماه گذشته و یک ماه آینده
        $periods = collect(range(-6, 1))
            ->map(fn ($i) => Jalali::shiftPeriod(Jalali::currentPeriod(), $i))
            ->map(fn ($p) => ['value' => $p, 'label' => Jalali::periodLabel($p)])
            ->values();

        return response()->json([
            'period' => $period,
            'periodLabel' => Jalali::periodLabel($period),
            'periods' => $periods,
            'currency' => $complex->currencyLabel(),
            'total' => (float) ($totals->total ?? 0),
            'collected' => (float) ($totals->collected ?? 0),
            'count' => $bills->count(),
            'truncated' => $bills->count() >= $this->maxRows(),
            'data' => $bills->map(fn (Bill $bill) => [
                'id' => $bill->id,
                'unitLabel' => 'واحد '.$bill->unit?->unit_number,
                'ownerAmount' => (float) $bill->owner_amount,
                'tenantAmount' => (float) $bill->tenant_amount,
                'penaltyAmount' => (float) $bill->penalty_amount,
                'totalAmount' => (float) $bill->total_amount,
                'paidAmount' => (float) $bill->paid_amount,
                'status' => $bill->status->value,
                'statusLabel' => $bill->status->label(),
                'dueDate' => $bill->due_date ? Jalali::date($bill->due_date) : null,
                // ۱۴/۲: مسئولِ پرداخت، پیوست و ابطال
                'responsibleLabel' => $bill->responsibleLabel(),
                'hasAttachment' => $bill->attachment_path !== null,
                'voidTotal' => $bill->void_total !== null ? (float) $bill->void_total : null,
            ])->values(),
        ]);
    }

    /**
     * جزئیاتِ قبض برای مدیر (۱۴/۲؛ سندِ مدیر ۱۱): اقلام، مسئولانِ پرداخت، پیوست، ابطال و تاریخچه‌ی تغییرات.
     */
    public function show(Bill $bill): JsonResponse
    {
        $bill->load(['unit', 'events.user:id,name']);
        $names = User::withoutGlobalScopes()->whereIn('id', array_filter([$bill->owner_payer_id, $bill->tenant_payer_id, $bill->voided_by]))
            ->pluck('name', 'id');

        return response()->json([
            'bill' => [
                'id' => $bill->id,
                'unitLabel' => 'واحد '.$bill->unit?->unit_number,
                'periodLabel' => Jalali::periodLabel($bill->period),
                'status' => $bill->status->value,
                'statusLabel' => $bill->status->label(),
                'items' => $bill->breakdown ?? [],
                'ownerAmount' => (float) $bill->owner_amount,
                'tenantAmount' => (float) $bill->tenant_amount,
                'totalAmount' => (float) $bill->total_amount,
                'paidAmount' => (float) $bill->paid_amount,
                'ownerPayer' => $names[$bill->owner_payer_id] ?? null,
                'tenantPayer' => $names[$bill->tenant_payer_id] ?? null,
                'responsibleLabel' => $bill->responsibleLabel(),
                'attachmentName' => $bill->attachment_name,
                'attachmentUrl' => $bill->attachment_path ? '/api/v1/bills/'.$bill->id.'/attachment' : null,
                'void' => $bill->isVoid() ? [
                    'at' => $bill->voided_at ? Jalali::dateTime($bill->voided_at) : null,
                    'by' => $names[$bill->voided_by] ?? null,
                    'reason' => $bill->void_reason,
                    'total' => (float) $bill->void_total,
                ] : null,
            ],
            'events' => $bill->events->map(fn (BillEvent $e) => [
                'label' => $e->label(),
                'oldTotal' => $e->old_total !== null ? (float) $e->old_total : null,
                'newTotal' => $e->new_total !== null ? (float) $e->new_total : null,
                'by' => $e->user?->name,
                'note' => $e->note,
                'at' => $e->created_at ? Jalali::dateTime($e->created_at) : null,
            ])->values(),
            'currency' => $this->requireComplex()->currencyLabel(),
        ]);
    }

    /** ابطال (۱۴/۲؛ سندِ مدیر ۱۱.۱۱) — دلیل لازم؛ پولِ دریافت‌شده بازپرداختِ معوق می‌شود، نه خودکار */
    public function void(VoidBillRequest $request, Bill $bill, BillVoiding $voiding): JsonResponse
    {
        $row = $voiding->void($bill, $request->user(), $request->validated('reason'));

        return response()->json([
            'message' => (float) $row->void_total > 0 && $row->wasChanged('paid_amount')
                ? 'قبض ابطال شد؛ مبلغِ پرداخت‌شده در «بازپرداخت‌های معوق» آمد.'
                : 'قبض ابطال شد.',
            'status' => $row->status->value,
        ]);
    }

    /** پیوستِ سندِ قبض (۱۴/۲؛ سندِ مدیر ۱۱.۱۰) — خصوصی؛ نسخه‌ی قبلی پاک نمی‌شود، رویدادش در تاریخچه می‌ماند */
    public function attach(AttachBillRequest $request, Bill $bill): JsonResponse
    {
        $file = $request->file('attachment');

        Uploads::keepIf($file, 'bills/'.$bill->complex_id, function (string $path) use ($bill, $file): void {
            $bill->forceFill(['attachment_path' => $path, 'attachment_name' => Uploads::safeOriginalName($file)])->save();
            BillEvent::record($bill, BillEvent::ATTACHED, null, null, Uploads::safeOriginalName($file));
        });

        return response()->json(['message' => 'سندِ قبض پیوست شد.', 'attachmentName' => $bill->fresh()?->attachment_name], 201);
    }

    /** دانلودِ پیوست — مدیر یا ساکنِ دوره‌ی همان قبض (`BillPolicy::view`)؛ نشانیِ فایل به‌تنهایی کافی نیست */
    public function attachment(Bill $bill): StreamedResponse
    {
        $this->authorize('view', $bill);
        abort_if($bill->attachment_path === null, 404);

        return Uploads::serve($bill->attachment_path);
    }

    /** صدور یا به‌روزرسانی قبوض یک دوره. */
    public function generate(Request $request, BillGenerator $generator): JsonResponse
    {
        $complex = $this->requireComplex();
        $period = $request->input('period', Jalali::currentPeriod());

        // generate() آرایه‌ی قبوض ساخته‌شده را برمی‌گرداند، نه تعداد
        $bills = $generator->generate($complex, $period);

        return response()->json([
            'message' => 'قبوض دوره '.Jalali::periodLabel($period).' صادر شد.',
            'count' => count($bills),
        ]);
    }
}
