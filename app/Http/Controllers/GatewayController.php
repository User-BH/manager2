<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Requests\PayBillsRequest;
use App\Models\AuditLog;
use App\Models\Bill;
use App\Models\Payment;
use App\Services\Payment\GatewayManager;
use App\Services\Payment\GatewayUnreachable;
use App\Services\Payment\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * پل بین اپلیکیشن و درگاه بانکی.
 *
 * این دو مسیر عمداً JSON نیستند و بخشی از SPA نمی‌شوند: شروع پرداخت باید
 * مرورگر را واقعاً به سایت بانک ببرد، و بازگشت از بانک یک درخواست از دامنه‌ی
 * دیگر است که سمت سرور باید پاسخ داده شود.
 */
class GatewayController extends Controller
{
    public function __construct(
        protected GatewayManager $gateways,
        protected PaymentService $payments,
    ) {}

    /** پیامِ «سهمی برای پرداخت ندارید» با نامِ مسئول (۱۴/۲) */
    public static function noShareMessage(Bill $bill): string
    {
        $label = $bill->responsibleLabel();

        return 'سهمی از این قبض برای پرداختِ شما نمانده است'.($label ? '؛ مسئولِ پرداخت: '.$label.'.' : '.');
    }

    public function start(Bill $bill)
    {
        $this->authorizeBill($bill);

        // فقط سهمِ خودِ پرداخت‌کننده (۱۴/۲؛ سندِ مدیر ۱۱.۸): دیدنِ قبض یعنی مجوزِ پرداختِ سهمِ دیگری نیست
        if ($bill->dueFor(Auth::user()) <= 0) {
            return redirect('/pay/'.$bill->id.'?error='.urlencode(self::noShareMessage($bill)));
        }

        return $this->begin(collect([$bill]), '/pay/'.$bill->id);
    }

    /**
     * «یک یا چند یا همه‌ی صورت‌حساب‌ها را یکجا» (۱۶/۸؛ سندِ «واحد»، مالی ۱) — یک تراکنشِ بانکی برای همه؛ پس از تأییدِ درگاه
     * `PaymentService::allocate` هر قبض را از همان می‌بندد. قبضی که مالِ او نیست کلِ درخواست را رد می‌کند.
     */
    public function startMany(PayBillsRequest $request)
    {
        $ids = array_map('intval', $request->validated('bill_ids'));
        $bills = Bill::query()->whereIn('id', $ids)->orderBy('id')->get();
        abort_if($bills->count() !== count($ids), 404);
        $bills->each(fn (Bill $bill) => $this->authorizeBill($bill));

        // قبضی که در این فاصله تسویه یا حذف شده بی‌صدا کنار می‌رود؛ مبلغ فقط از بقیه است
        $open = $bills->toBase()->filter(fn (Bill $bill) => $bill->dueFor(Auth::user()) > 0)->values();
        if ($open->isEmpty()) {
            return redirect('/my-bills?error='.urlencode('صورت‌حساب‌های انتخاب‌شده دیگر مانده‌ای برای پرداختِ شما ندارند.'));
        }

        return $this->begin($open, '/my-bills');
    }

    /**
     * @param  Collection<int, Bill>  $bills  دستِ کم یکی، همه از یک مجتمع (`BelongsToComplex`) و به ترتیبِ شناسه
     */
    private function begin(Collection $bills, string $failPath)
    {
        /** @var Bill $first */
        $first = $bills->firstOrFail();

        /*
         * ⚠️ پرداختِ در انتظارِ موجود **دوباره استفاده می‌شود** (R51).
         *
         * ─── نقصی که اندازه‌گیری شد ────────────────────────────────────────
         * پیش از این، هر فراخوانیِ این متد یک ردیفِ `Payment` تازه می‌ساخت.
         * کاربری که دوبار روی «پرداخت آنلاین» می‌زد — یا دکمه‌ی بازگشت
         * مرورگر را می‌زد و دوباره کلیک می‌کرد — دو تراکنشِ بانکیِ مستقل
         * می‌ساخت.
         *
         * قفلِ ردیفیِ R50 اینجا **هیچ محافظتی نمی‌کند**، چون آن دو پرداخت
         * دو ردیفِ متفاوت‌اند و هر callback قفلِ ردیفِ خودش را می‌گیرد.
         *
         * سنجشِ واقعی روی قبضِ ۱۰۰٬۰۰۰ تومانی:
         *
         *     پرداختِ موفق در بانک : ۲۰۰٬۰۰۰
         *     ثبت‌شده روی قبض      : ۱۰۰٬۰۰۰
         *     رفته به کیف پول      : ۰
         *
         * یعنی صد هزار تومان از حسابِ ساکن کم می‌شد و **در هیچ‌جای سامانه
         * ثبت نمی‌شد**.
         *
         * ─── چرا قفل روی قبض ───────────────────────────────────────────────
         * دو کلیکِ هم‌زمان هر دو «پرداختِ در انتظاری نیست» می‌دیدند. قفل روی
         * ردیفِ قبض — که قطعاً وجود دارد — آن‌ها را پشتِ سرِ هم می‌کند؛
         * روی چیزی که هنوز ساخته نشده نمی‌شود قفل گرفت.
         */
        $payment = DB::transaction(function () use ($bills, $first): Payment {
            $ids = $bills->map(fn (Bill $b) => $b->id)->all();
            $locked = Bill::withoutGlobalScopes()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $amount = round($locked->sum(fn (Bill $b) => $b->dueFor(Auth::user())), 2);
            $single = count($ids) === 1;

            $pending = Payment::withoutGlobalScopes()
                ->when($single, fn ($q) => $q->where('bill_id', $first->id), fn ($q) => $q->whereNull('bill_id')->whereNotNull('target_bill_ids'))
                // پرداختِ در انتظارِ همین شخص — سهمِ مالک و مستأجر دو پرداختِ جدایند (۱۴/۲)
                ->where('user_id', Auth::id())
                ->where('method', PaymentMethod::Online)
                ->where('status', PaymentStatus::Pending)
                ->latest('id')
                ->get()
                // چند قبض: همان مجموعه‌ی قبض‌ها؛ مجموعه‌ی دیگر پرداختِ دیگری است
                ->first(fn (Payment $p) => $single || $p->billIds() === $ids);

            /*
             * ⚠️ مبلغ دوباره از قبض خوانده می‌شود، نه از پرداختِ قدیمی.
             *
             * بینِ کلیکِ اول و دوم ممکن است بخشی از بدهی از راهِ دیگری
             * (کیف پول، رسیدِ دستی) تسویه شده باشد. استفاده از مبلغِ کهنه
             * یعنی کاربر بیش از بدهیِ واقعی‌اش پرداخت کند.
             */
            /*
             * شبای مقصد روی خودِ پرداخت می‌نشیند (تسهیم، ۲۰۲۶-۱۰-۳۱): تغییرِ بعدیِ حسابِ مجتمع مقصدِ این پرداخت را
             * بازنویسی نمی‌کند (سندِ مدیر ۵.۴). رسیدِ تلاشِ قبلی پاک می‌شود — توکنِ تازه رسیدِ تازه دارد، و تراکنشِ
             * تأییدنشده‌ی قبلی را سامان ۳۰ دقیقه بعد خودش برمی‌گرداند.
             */
            $destination = ['settlement_iban' => $this->gateways->settlementIban($first->complex), 'gateway_receipt' => null];

            if ($pending) {
                $pending->forceFill(['amount' => $amount] + $destination)->save();

                return $pending;
            }

            return tap(Payment::create([
                'complex_id' => $first->complex_id,
                'unit_id' => $first->unit_id,
                'bill_id' => $single ? $first->id : null,
                'target_bill_ids' => $single ? null : $ids,
                'user_id' => Auth::id(),
                'amount' => $amount,
                'method' => PaymentMethod::Online,
                'status' => PaymentStatus::Pending,
                'period' => $first->period,
            ]), fn (Payment $payment) => $payment->forceFill($destination)->save());
        }, attempts: 3);

        try {
            $redirect = $this->gateways->for($first->complex)->request($payment);
        } catch (\Throwable $e) {
            $payment->update(['status' => PaymentStatus::Failed]);

            return redirect($failPath.'?error='.urlencode($e->getMessage()));
        }

        // ملت و سامان به فرم POST خودکار نیاز دارند، نه ریدایرکت ساده.
        if (($redirect['method'] ?? 'GET') === 'POST') {
            // ⚠️ بدونِ این، CSPِ همین صفحه فرمِ رفتن به بانک را بلاک می‌کند
            SecurityHeaders::allowFormTarget(request(), $redirect['redirect_url']);

            return view('payments.redirect', [
                'action' => $redirect['redirect_url'],
                'fields' => $redirect['fields'] ?? [],
            ]);
        }

        return redirect()->away($redirect['redirect_url']);
    }

    public function callback(Request $request, Payment $payment)
    {
        $this->authorizePayment($payment);

        /*
         * تراکنشی که تکلیفش روشن شده، دوباره تایید نمی‌شود.
         *
         * این مسیر GET است، پس رفرش صفحه یا دکمه‌ی back دوباره اجرایش می‌کند
         * (بعضی درگاه‌ها هم بازگشت را دوبار می‌فرستند). پیش از این، تلاش دوم با
         * درگاه واقعی چون تراکنش نزد بانک قبلاً verify شده بود کد خطا می‌گرفت و
         * کد ما پرداختِ موفق را «ناموفق» علامت می‌زد: پول کم شده، قبض تسویه، و
         * کاربر پیام شکست می‌دید.
         */
        if ($payment->status !== PaymentStatus::Pending) {
            return $this->resultRedirect($payment);
        }

        /*
         * 🔴 «نمی‌دانم» حالتِ سومی است، نه مترادفِ «ناموفق» (R59).
         *
         * ─── چه چیزی بی‌صدا می‌شکست ────────────────────────────────────────
         * درایورها هر شکستِ شبکه‌ای را به `null` تبدیل می‌کردند و همین چند
         * خطِ پایین، `null` را برای همیشه `Failed` می‌نوشت. یعنی یک timeoutِ
         * سی‌ثانیه‌ایِ گذرا می‌توانست پرداختی را که پولش **واقعاً کسر شده**
         * ناموفق ثبت کند — و پیامِ «اگر مبلغی کسر شده طی ۷۲ ساعت برمی‌گردد»
         * تضمینی بود درباره‌ی چیزی که هرگز نپرسیده بودیم.
         *
         * ─── چرا `pending` می‌ماند و نه `Failed` ────────────────────────────
         * چون هر دو تصمیم ممکن است غلط باشند و **بی‌تصمیمی تنها حالتِ صادق
         * است**. ردیفِ `pending` را `payments:stale` به اپراتور نشان می‌دهد
         * تا در پنلِ بانک تعیینِ تکلیف شود؛ ردیفِ `Failed` را هیچ‌کس دیگر
         * نگاه نمی‌کند.
         */
        try {
            $tracking = $this->gateways->forPayment($payment)->verify($payment, $request->all());
        } catch (GatewayUnreachable $e) {
            $this->recordIndeterminate($payment, $e);

            return redirect('/my-bills?payment=unknown');
        }

        if (! $tracking) {
            $this->payments->failOnline($payment);

            return redirect('/my-bills?payment=failed');
        }

        $outcome = $this->payments->completeOnline($payment, $tracking);

        if ($outcome === 'replayed') {
            Log::warning('[gateway] tracking code already settled another payment', [
                'payment' => $payment->id,
                'tracking' => $tracking,
            ]);

            return redirect('/my-bills?payment=failed');
        }

        $settled = $outcome === 'settled';

        // بازگشت به صفحه‌ی SPA؛ نتیجه از روی پارامترها نمایش داده می‌شود.
        return redirect('/my-bills?payment=success&tracking='.urlencode(
            $settled ? $tracking : (string) $payment->fresh()?->tracking_code,
        ));
    }

    /**
     * ثبتِ اینکه سرنوشتِ این تراکنش **دانسته نشد**.
     *
     * ⚠️ وضعیتِ پرداخت عمداً دست‌نخورده می‌ماند. تنها کاری که اینجا انجام
     * می‌شود گذاشتنِ ردی است که اپراتور بتواند از رویش در پنلِ بانک
     * جست‌وجو کند — شناسه‌ی مرجع، گامی که شکست، و متنِ خطا.
     *
     * بدونِ این رد، پرداختِ `pending` از پرداختِ رهاشده‌ای که کاربر وسطِ
     * راه منصرف شده قابلِ تشخیص نبود.
     */
    private function recordIndeterminate(Payment $payment, GatewayUnreachable $error): void
    {
        AuditLog::create([
            'complex_id' => $payment->complex_id,
            'user_id' => Auth::id(),
            'action' => 'payment.indeterminate',
            'subject_type' => Payment::class,
            'subject_id' => $payment->id,
            'description' => 'نتیجه‌ی پرداخت آنلاین از درگاه دریافت نشد',
            'ip_address' => request()->ip(),
            'properties' => [
                'gateway' => $error->gateway,
                'stage' => $error->stage,
                'ref_id' => $payment->ref_id,
                'amount' => $payment->amount,
                'reason' => $error->getMessage(),
            ],
            'created_at' => now(),
        ]);
    }

    /** نتیجه‌ی از پیش ثبت‌شده‌ی یک تراکنش، بدون تماس دوباره با درگاه. */
    private function resultRedirect(Payment $payment)
    {
        return $payment->status === PaymentStatus::Success
            ? redirect('/my-bills?payment=success&tracking='.urlencode((string) $payment->tracking_code))
            : redirect('/my-bills?payment=failed');
    }

    /**
     * قاعده در `BillPolicy::pay` است.
     *
     * عمداً `pay` و نه `view`: مدیر می‌تواند قبض را ببیند ولی نباید بتواند
     * برای واحدِ دیگری پرداخت کند، وگرنه ردِ حسابداری مخدوش می‌شود.
     */
    private function authorizeBill(Bill $bill): void
    {
        $this->authorize('pay', $bill);
    }

    /**
     * بازگشت از بانک، برخلاف بقیه‌ی مسیرها، ممکن است نشست نداشته باشد.
     *
     * نشست کاربر ممکن است تا لحظه‌ی بازگشت منقضی شده باشد، یا بانک خودش
     * سرور-به-سرور صدا بزند. پیش از این میدل‌ور `auth` چنین درخواستی را به
     * صفحه‌ی ورود می‌فرستاد و تراکنش هرگز تایید نمی‌شد — یعنی پول از حساب
     * کاربر کم شده بود و قبض پرداخت‌نشده می‌ماند.
     *
     * اعتبار این درخواست را تاییدیه‌ی خود درگاه تعیین می‌کند (ملت با
     * `bpVerifyRequest` و اعتبارنامه‌ی ترمینال، سامان با توکن)، نه کوکی
     * مرورگر؛ پس نبودِ نشست مانع نمی‌شود. ولی اگر نشستی هست، باید متعلق به
     * همان کاربر یا یک مدیر باشد.
     */
    private function authorizePayment(Payment $payment): void
    {
        if (! Auth::check()) {
            return;
        }

        $this->authorize('viewReceipt', $payment);
    }
}
