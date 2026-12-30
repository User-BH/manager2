<?php

namespace Tests\Support;

use App\Enums\AnnouncementAudience;
use App\Enums\ContactCategory;
use App\Enums\PaymentStatus;
use App\Models\Amenity;
use App\Models\AmenityBooking;
use App\Models\Announcement;
use App\Models\Bill;
use App\Models\BillBatch;
use App\Models\Complex;
use App\Models\ContractTerm;
use App\Models\Expense;
use App\Models\Incident;
use App\Models\Income;
use App\Models\Message;
use App\Models\Payment;
use App\Models\PeriodicService;
use App\Models\PhoneBookContact;
use App\Models\Reminder;
use App\Models\RuleEntry;
use App\Models\Unit;
use App\Models\UnitLedgerEntry;
use App\Models\UnitRent;
use App\Models\User;
use App\Services\Charge\BillIssuer;
use App\Services\Messenger\ConversationDirectory;
use App\Services\Payment\PaymentService;
use App\Support\Jalali;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * مجتمعی که چند ماه کار کرده — روی مجتمعِ آزمایشیِ Preview — برای سنجیدنِ دستیار با پرسش‌های واقعی («جزئیات ۶»، بندِ ۳): قبضِ چند ماه
 * با پرداخت‌کرده و نکرده، دفترِ هزینه و درآمد با دسته‌های گوناگون، سرویس‌ها، خسارت و شکایت، مشاع و رزرو، اجاره و یادآور.
 *
 * همه‌ی تاریخ‌ها نسبت به `TODAY` است و عددها در `AssistantUnderstandingTest` نوشته شده؛ تغییرشان همان‌جا دیده می‌شود.
 */
final class LivelyComplex
{
    /** چهارشنبه ۹ دی ۱۴۰۵ */
    public const TODAY = '2026-12-30 12:00:00';

    public static function fill(Complex $complex, User $manager): void
    {
        $id = $complex->id;
        $units = Unit::withoutGlobalScopes()->where('complex_id', $id)->get()->keyBy('unit_number');

        // ── قبض: آبان همه پرداخت‌شده، آذر دو واحد، دی یک واحد ──
        self::bill($complex, $manager, '2026-11-01', 'charge', 18_000_000, 'شارژ آبان', ['1', '2', '3', '4'], $units);
        self::bill($complex, $manager, '2026-12-01', 'charge', 18_000_000, 'شارژ آذر', ['1', '2'], $units);
        self::bill($complex, $manager, '2026-12-03', 'electricity', 6_000_000, 'برق مشاعات آذر', ['2'], $units);
        self::bill($complex, $manager, '2026-12-29', 'water', 5_200_000, 'آب زمستان', ['4'], $units);

        // ── دفتر ──
        foreach ([
            ['نظافت راهروها', 4_000_000, 'cleaning', '2026-12-25'], ['تعمیر پمپ آب', 15_500_000, 'plumbing', '2026-12-26'], ['لامپ راهرو', 800_000, 'lighting', '2026-12-28'],
            ['نظافت راهروها', 4_000_000, 'cleaning', '2026-12-05'], ['حقوق نگهبان', 30_000_000, 'salary', '2026-12-10'], ['سم‌پاشی', 2_500_000, 'pest_control', '2026-11-10'],
        ] as [$title, $amount, $type, $date]) {
            (new Expense)->forceFill(['complex_id' => $id, 'title' => $title, 'amount' => $amount, 'category' => 'owner', 'expense_type' => $type, 'period' => Jalali::period(Carbon::parse($date)), 'spend_date' => $date, 'created_by' => $manager->id])->save();
        }
        foreach ([
            ['اجاره‌ی غرفه', 25_000_000, 'kiosk', '2026-12-24'], ['دستگاه نوشیدنی', 3_000_000, 'vending', '2026-12-27'], ['اجاره‌ی غرفه', 25_000_000, 'kiosk', '2026-12-02'],
        ] as [$title, $amount, $type, $date]) {
            (new Income)->forceFill(['complex_id' => $id, 'title' => $title, 'amount' => $amount, 'income_type' => $type, 'period' => Jalali::period(Carbon::parse($date)), 'received_date' => $date, 'created_by' => $manager->id])->save();
        }

        // ── سرویس‌های دوره‌ای ──
        foreach ([
            ['نظافت لابی', 'cleaning', 'پاکیزه‌کاران', 'خانم احمدی', '09120000021', '2026-12-22', '08:00', 2_000_000, PeriodicService::ACTIVE],
            ['سرویس موتورخانه', 'heating', 'گرماگستر', 'آقای کریمی', '09120000022', '2027-01-10', '09:30', 12_000_000, PeriodicService::ACTIVE],
            ['آبیاری فضای سبز', 'garden', null, 'آقای سبزکار', '09120000023', '2026-12-31', '07:00', null, PeriodicService::ACTIVE],
        ] as [$title, $category, $company, $contact, $phone, $start, $time, $cost, $status]) {
            (new PeriodicService)->forceFill([
                'complex_id' => $id, 'title' => $title, 'category' => $category, 'provider_company' => $company, 'contact_name' => $contact, 'contact_phone' => $phone, 'repeat' => PeriodicService::MONTHLY,
                'start_date' => $start, 'start_time' => $time, 'estimated_cost' => $cost, 'status' => $status, 'show_phone' => true, 'show_company' => true,
            ])->save();
        }

        // ── خسارت و شکایت ──
        $member = User::withoutGlobalScopes()->where('name', 'مالک نمونه‌ی واحد 3')->where('complex_id', $id)->first();
        foreach ([
            ['incident', 'شکستن شیشه‌ی ورودی', 'structure', 'resolved', 'high', '2026-12-01'], ['incident', 'خرابی آسانسور شماره ۲', 'elevator', 'registered', 'high', '2026-12-20'],
            ['complaint', 'سروصدای شبانه‌ی واحد بالا', 'other', 'registered', 'normal', '2026-12-28'], ['complaint', 'پارک در جای دیگران', 'vehicle', 'resolved', 'low', '2026-12-08'],
        ] as [$kind, $title, $category, $status, $severity, $date]) {
            (new Incident)->forceFill([
                'complex_id' => $id, 'kind' => $kind, 'title' => $title, 'category' => $category, 'description' => 'شرح: '.$title, 'occurred_on' => $date, 'severity' => $severity, 'status' => $status,
                'visibility' => Incident::ALL, 'reporter_id' => $member?->id,
            ])->forceFill(['created_at' => $date.' 10:00:00', 'updated_at' => $date.' 10:00:00'])->save();
        }

        // ── اطلاعیه، قانون، ساعات کاری ──
        foreach ([['قطعی آب روز شنبه', 'آب مجتمع شنبه از ساعت ۹ تا ۱۲ قطع است.', '2026-12-29 18:00'], ['جلسه‌ی مجمع عمومی', 'جلسه‌ی مجمع عمومی دوشنبه ساعت ۱۹ در لابی برگزار می‌شود.', '2026-12-15 10:00']] as [$title, $body, $at]) {
            Announcement::create(['complex_id' => $id, 'title' => $title, 'body' => $body, 'audience' => AnnouncementAudience::All, 'is_active' => true, 'published_at' => $at, 'created_by' => $manager->id]);
        }
        foreach ([['ساعت سکوت', 'از ۲۳ تا ۷ صبح سکوت رعایت شود.'], ['پارکینگ', 'هر واحد فقط در جای خودش پارک کند.']] as [$title, $body]) {
            (new RuleEntry)->forceFill(['complex_id' => $id, 'kind' => RuleEntry::RULE, 'title' => $title, 'body' => $body, 'created_by' => $manager->id])->save();
        }
        (new RuleEntry)->forceFill(['complex_id' => $id, 'kind' => RuleEntry::HOURS, 'title' => 'ساعات کاری', 'body' => 'روزهای تعطیل بسته است.', 'hours' => array_fill_keys([6, 0, 1, 2, 3, 4], ['from' => '09:00', 'to' => '21:00']), 'created_by' => $manager->id])->save();

        // ── مشاع و رزرو ──
        $week = array_fill_keys(range(0, 6), [['from' => '08:00', 'to' => '22:00']]);
        $pool = (new Amenity)->forceFill(['complex_id' => $id, 'name' => 'استخر', 'kind' => 'pool', 'location' => 'طبقه‌ی منفی یک', 'schedule' => $week, 'slot_minutes' => 90, 'capacity' => 12, 'cancel_hours' => 6]);
        $pool->save();
        (new Amenity)->forceFill(['complex_id' => $id, 'name' => 'سالن اجتماعات', 'kind' => 'hall', 'location' => 'طبقه‌ی اول', 'schedule' => $week, 'slot_minutes' => 180, 'capacity' => 60, 'cancel_hours' => 24])->save();
        $guest = User::withoutGlobalScopes()->where('username', 'demo.single')->first();
        foreach (['2026-12-30 17:00', '2027-01-02 10:00'] as $at) {
            (new AmenityBooking)->forceFill(['complex_id' => $id, 'amenity_id' => $pool->id, 'user_id' => $guest?->id ?? $manager->id, 'unit_id' => $units['1']->id, 'starts_at' => $at, 'ends_at' => Carbon::parse($at)->addMinutes(90)])->save();
        }

        // ── اجاره‌بها ──
        foreach (['1' => [30_000_000, '2027-01-20'], '2' => [45_000_000, '2027-06-20'], '4' => [38_000_000, '2027-03-15']] as $number => [$amount, $end]) {
            (new UnitRent)->forceFill(['complex_id' => $id, 'unit_id' => $units[$number]->id, 'amount_rial' => $amount])->save();
            $tenant = $units[$number]->tenants()->first()?->id ?? $guest?->id;
            (new ContractTerm)->forceFill(['complex_id' => $id, 'user_id' => $tenant, 'unit_id' => $units[$number]->id, 'rent_rial' => $amount, 'starts_on' => Carbon::parse($end)->subYear()->toDateString(), 'ends_on' => $end])->save();
        }

        // ── دفترچه و یادآور ──
        PhoneBookContact::withoutGlobalScopes()->forceCreate(['complex_id' => $id, 'category' => ContactCategory::Maintenance, 'name' => 'رضا لوله‌کش', 'phone' => '09120000031', 'title' => 'لوله‌کشی', 'hours' => null]);
        foreach ([[$manager, 'تمدید بیمه‌ی مجتمع', '2027-01-02'], [$manager, 'جلسه با هیئت‌مدیره', '2026-12-31'], [$guest, 'پرداخت قسط', '2027-01-05']] as [$user, $title, $date]) {
            if ($user !== null) {
                (new Reminder)->forceFill(['user_id' => $user->id, 'complex_id' => $id, 'title' => $title, 'target_date' => $date, 'next_occurrence' => $date])->save();
            }
        }

        // ── پیام ──
        $channel = app(ConversationDirectory::class)->channel($complex);
        $message = Message::withoutGlobalScopes()->create(['complex_id' => $id, 'conversation_id' => $channel->id, 'user_id' => $member?->id, 'client_id' => (string) Str::uuid(), 'body' => 'فردا آب قطع است؟', 'author_name' => $member->name ?? 'ساکن']);
        $channel->forceFill(['last_message_id' => $message->id, 'last_message_at' => $message->created_at])->save();

        // ── دفترِ خودِ واحد و رسیدِ در انتظار ──
        if ($guest !== null) {
            foreach ([['expenses', 'خرید جنس', 40_000_000, 'goods', '2026-12-25'], ['expenses', 'بسته‌بندی', 3_000_000, 'packaging', '2026-12-28'], ['incomes', 'فروش هفته‌ی اول', 90_000_000, 'sales', '2026-12-28'], ['incomes', 'فروش اینترنتی', 35_000_000, 'online_sales', '2026-12-29']] as [$kind, $title, $amount, $category, $date]) {
                (new UnitLedgerEntry)->forceFill(['complex_id' => $id, 'user_id' => $guest->id, 'kind' => $kind, 'title' => $title, 'amount' => $amount, 'category' => $category, 'period' => Jalali::period(Carbon::parse($date)), 'entry_date' => $date])->save();
            }
        }
        $waiting = Bill::withoutGlobalScopes()->where('complex_id', $id)->where('unit_id', $units['3']->id)->latest('id')->first();
        if ($waiting !== null) {
            (new Payment)->forceFill(['complex_id' => $id, 'unit_id' => $units['3']->id, 'bill_id' => $waiting->id, 'user_id' => $member?->id, 'amount' => $waiting->total_amount, 'method' => 'receipt', 'status' => PaymentStatus::Pending, 'period' => $waiting->period, 'receipt_paid_on' => '2026-12-29', 'receipt_path' => 'receipts/x.jpg'])->save();
        }
    }

    /** @param  list<string>  $paid  واحدهایی که سهمشان را داده‌اند
     * @param  Collection<string, Unit>  $units
     */
    private static function bill(Complex $complex, User $manager, string $date, string $type, int $total, string $title, array $paid, $units): BillBatch
    {
        Carbon::setTestNow($date.' 09:00:00');
        $batch = app(BillIssuer::class)->issue($complex, [
            'type' => $type, 'title' => $title, 'total_amount' => $total, 'split_method' => 'equal', 'all_units' => true, 'payer' => 'tenant_first', 'due_date' => now()->addDays(10)->toDateString(),
        ], $manager);
        Carbon::setTestNow(Carbon::parse($date)->addDays(1)->setTime(16, 20));
        foreach ($batch->bills()->withoutGlobalScopes()->get() as $bill) {
            $number = $units->first(fn (Unit $unit): bool => $unit->id === $bill->unit_id)?->unit_number;
            if (in_array($number, $paid, true)) {
                $payment = (new Payment)->forceFill(['complex_id' => $complex->id, 'unit_id' => $bill->unit_id, 'bill_id' => $bill->id, 'user_id' => $bill->tenant_payer_id ?? $bill->owner_payer_id ?? $manager->id, 'amount' => $bill->total_amount, 'method' => 'cash', 'status' => PaymentStatus::Pending, 'period' => $bill->period]);
                $payment->save();
                app(PaymentService::class)->settle($payment, $manager);
            }
        }
        Carbon::setTestNow(self::TODAY);

        return $batch;
    }
}
