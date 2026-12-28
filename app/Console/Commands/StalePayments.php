<?php

namespace App\Console\Commands;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\AdOrder;
use App\Models\AuditLog;
use App\Models\CheckoutIntent;
use App\Models\Payment;
use App\Models\Subscription;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * پرداخت‌هایی که سرنوشتشان روشن نشده (R59).
 *
 * ─── چرا لازم شد ───────────────────────────────────────────────────────────
 * R59 رفتارِ درگاهِ غیرقابل‌دسترس را عوض کرد: پرداخت دیگر برای همیشه
 * `Failed` نمی‌شود، `pending` می‌ماند. این تصمیمِ درستی است — ولی به تنهایی
 * فقط مسئله را جابه‌جا می‌کند.
 *
 * ⚠️ ردیفی که `pending` بماند و هیچ‌کس نبیندش، از ردیفی که اشتباه `Failed`
 * شده بهتر نیست. این دستور همان ردیف‌ها را جلوی چشم می‌آورد.
 *
 * ─── دو دسته که عمداً از هم جدا شده‌اند ──────────────────────────────────────
 * **رهاشده** — کاربر دکمه را زد و منصرف شد یا مرورگر را بست. عادی است، هر
 * روز چندتا هست، و هیچ کاری لازم ندارد.
 *
 * 🔴 **نامشخص** — ما با بانک حرف زدیم و پاسخ نگرفتیم. ممکن است پولِ کاربر
 * کسر شده باشد. **این یکی آدم می‌خواهد.**
 *
 * اگر این دو با هم گزارش می‌شدند، دسته‌ی دوم زیرِ نوفه‌ی دسته‌ی اول گم
 * می‌شد — همان الگویی که `health:check --quiet-when-ok` برای پرهیز از آن
 * ساخته شد.
 *
 * ─── ⚠️ چرا وضعیتی را عوض نمی‌کند ──────────────────────────────────────────
 * تعیینِ تکلیفِ یک تراکنشِ نامشخص یعنی پرسیدن از بانک، و APIهای استعلامِ
 * ملت و سامان اعتبارنامه و ترمینالِ واقعی می‌خواهند. حدس‌زدن در این نقطه
 * دقیقاً همان کاری است که این مرحله برای رفعش آمده.
 */
class StalePayments extends Command
{
    protected $signature = 'payments:stale
                            {--minutes=30 : از این تعداد دقیقه قدیمی‌تر}';

    protected $description = 'پرداخت‌های آنلاینی که هنوز تعیین تکلیف نشده‌اند';

    public function handle(): int
    {
        $minutes = max(1, (int) $this->option('minutes'));
        $before = now()->subMinutes($minutes);

        $pending = Payment::withoutGlobalScopes()
            ->where('method', PaymentMethod::Online)
            ->where('status', PaymentStatus::Pending)
            ->where('created_at', '<', $before)
            ->orderBy('id')
            ->get();

        $indeterminateIds = AuditLog::query()
            ->where('action', 'payment.indeterminate')
            ->whereIn('subject_id', $pending->pluck('id'))
            ->pluck('subject_id')
            ->unique()
            ->flip();

        [$unknown, $abandoned] = $pending->partition(
            fn (Payment $payment) => $indeterminateIds->has($payment->id),
        );

        $staleSubscriptions = Subscription::withoutGlobalScopes()
            ->where('status', 'pending')
            ->whereNotNull('ref_id')
            ->where('created_at', '<', $before)
            ->count();

        /*
         * خریدِ مجتمع (مرحلهٔ ۹ · فاز ۴): دو حالتی که پولش شاید گرفته شده و هیچ‌کس
         * دیگر به آن برنمی‌گردد — «نامعلوم» (نرسیدن به درگاه، مغایرتِ مبلغ) و
         * «پرداخت‌شده ولی ساخته‌نشده». هر دو بررسیِ دستی می‌خواهند، مثلِ پرداختِ نامشخص.
         */
        $pendingIntents = CheckoutIntent::query()
            ->where('status', CheckoutIntent::PENDING)
            ->whereNotNull('authority')
            ->where('created_at', '<', $before)
            ->get();
        $indeterminateIntents = AuditLog::query()
            ->where('action', 'checkout.indeterminate')
            ->where('subject_type', CheckoutIntent::class)
            ->whereIn('subject_id', $pendingIntents->pluck('id'))
            ->pluck('subject_id')
            ->unique()
            ->flip();
        $intentsToReview = $pendingIntents
            ->filter(fn (CheckoutIntent $intent) => $indeterminateIntents->has($intent->id))
            ->concat(CheckoutIntent::where('status', CheckoutIntent::PAID)->get())
            ->sortBy('id')
            ->values();

        // افزایشِ واحدی که پولش گرفته شد ولی دوره‌اش پیش از تأیید خاتمه یافته بود (۱۶/۳) — بازپرداخت با آدم است
        $unapplied = Subscription::query()->where('status', 'paid')->orderBy('id')->get();

        // خریدِ جای تبلیغ («جزئیات ۴»، بندِ ۱۰): نتیجه‌ی نامعلومِ بانک. پولی که باید برگردد کارِ مدیرِ مجتمع است و در صفحه‌ی خودش می‌ماند
        $adOrders = AdOrder::withoutGlobalScopes()->where('method', AdOrder::ONLINE)->where('status', AdOrder::PENDING)->where('created_at', '<', $before)
            ->whereIn('id', AuditLog::query()->where('action', 'ad_order.indeterminate')->where('subject_type', AdOrder::class)->select('subject_id'))
            ->orderBy('id')->get();

        $this->line(sprintf(
            'رهاشده: %d پرداخت  ·  اشتراک نیمه‌کاره: %d  ·  خرید مجتمع رهاشده: %d',
            $abandoned->count(),
            $staleSubscriptions,
            $pendingIntents->count() - $pendingIntents->filter(fn (CheckoutIntent $intent) => $indeterminateIntents->has($intent->id))->count(),
        ));

        if ($intentsToReview->isNotEmpty()) {
            $this->newLine();
            $this->error($intentsToReview->count().' خرید مجتمع بررسی دستی می‌خواهد (نامعلوم یا پرداخت‌شده ولی ساخته‌نشده):');
            $this->table(
                ['شناسه', 'وضعیت', 'خریدار', 'مبلغ', 'مرجع درگاه', 'رهگیری', 'زمان'],
                $intentsToReview->map(fn (CheckoutIntent $intent) => [
                    $intent->id,
                    $intent->status,
                    $intent->user_id ?? '—',
                    number_format($intent->amount),
                    $intent->authority ?: '—',
                    $intent->tracking_code ?: '—',
                    $intent->created_at?->format('Y-m-d H:i') ?? '—',
                ])->all(),
            );
        }

        if ($adOrders->isNotEmpty()) {
            $this->newLine();
            $this->error($adOrders->count().' خرید فضای تبلیغاتی نتیجه‌ی نامعلوم دارد:');
            $this->table(
                ['شناسه', 'مجتمع', 'مبلغ (ریال)', 'مرجع درگاه', 'زمان'],
                $adOrders->map(fn (AdOrder $row) => [$row->id, $row->complex_id, number_format($row->amount_rial), $row->ref_id ?: '—', $row->created_at?->format('Y-m-d H:i') ?? '—'])->all(),
            );
        }

        if ($unapplied->isNotEmpty()) {
            $this->newLine();
            $this->error($unapplied->count().' پرداخت افزایش واحد اعمال نشده و بازپرداخت می‌خواهد:');
            $this->table(
                ['شناسه', 'مجتمع', 'مبلغ', 'رهگیری', 'زمان'],
                $unapplied->map(fn (Subscription $row) => [
                    $row->id,
                    $row->complex_id ?? '—',
                    number_format((float) $row->amount),
                    $row->tracking_code ?: '—',
                    $row->paid_at !== null ? Carbon::parse($row->paid_at)->format('Y-m-d H:i') : '—',
                ])->all(),
            );
        }

        if ($unknown->isEmpty()) {
            if ($intentsToReview->isNotEmpty() || $unapplied->isNotEmpty() || $adOrders->isNotEmpty()) {
                $this->newLine();
                $this->line('رویه: docs/DISASTER_RECOVERY.md — سناریوی «درگاه پرداخت».');

                return self::FAILURE;
            }

            $this->info('هیچ پرداخت نامشخصی وجود ندارد.');

            return self::SUCCESS;
        }

        $this->newLine();
        $this->error($unknown->count().' پرداخت سرنوشتشان دانسته نشد و باید در پنل بانک بررسی شوند:');

        $this->table(
            ['شناسه', 'مجتمع', 'مبلغ', 'مرجع بانکی', 'زمان'],
            $unknown->map(fn (Payment $payment) => [
                $payment->id,
                $payment->complex_id,
                number_format((float) $payment->amount),
                $payment->ref_id ?: '—',
                $payment->created_at?->format('Y-m-d H:i') ?? '—',
            ])->all(),
        );

        $this->newLine();
        $this->line('رویه: docs/DISASTER_RECOVERY.md — سناریوی «درگاه پرداخت».');

        /*
         * ⚠️ خروجیِ ناموفق عمدی است و برخلافِ `backups:offsite` عمل می‌کند.
         *
         * آنجا نبودِ مقصدِ خارجی یک تنظیمِ انجام‌نشده بود و خطای هرشبه فقط
         * باعث می‌شد کسی خروجیِ cron را نخواند. اینجا هر ردیف یعنی پولِ
         * احتمالیِ یک آدم بلاتکلیف است — و تا وقتی بلاتکلیف است، **باید**
         * سر و صدا کند.
         */
        return self::FAILURE;
    }
}
