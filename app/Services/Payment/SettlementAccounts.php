<?php

namespace App\Services\Payment;

use App\Exceptions\DomainException;
use App\Models\Complex;
use App\Models\SettlementAccount;
use App\Models\User;
use App\Support\Audit;
use App\Support\Iban;
use Illuminate\Support\Facades\DB;

/**
 * چرخه‌ی حسابِ تسویه‌ی تسهیم (۲۰۲۶-۱۰-۳۱).
 *
 * مدیر شبا و نامِ صاحبِ حساب را ثبت می‌کند ← «در انتظارِ بررسی» ← سوپر ادمین تأیید (درگاهِ قبض باز)، رد یا تعلیق
 * می‌کند. هر تغییرِ شبا یا صاحبِ حساب، حتی پس از تأیید، حساب را دوباره «در انتظار» می‌برد: مقصدِ پولِ ساکنان بی بررسیِ
 * دوباره عوض نمی‌شود. پرداخت‌های قبلی شبای خودشان را دارند (`payments.settlement_iban`).
 *
 * ⚠️ فرایندِ تأییدِ نهایی (استعلامِ کدِ ملی↔موبایل و موبایل↔شبا، سندِ امضاشده، نهادِ تسهیم و کدِ پیامکی) هنوز اعلام
 * نشده؛ تا آن زمان «تأیید» یعنی سوپر ادمین آن مراحل را بیرون از سامانه دیده است.
 *
 * همه‌ی گذارها زیرِ قفلِ ردیف؛ گزارشِ ممیزی فقط شبای پوشیده را دارد.
 */
class SettlementAccounts
{
    public function submit(Complex $complex, User $manager, string $iban, string $holder): SettlementAccount
    {
        $iban = Iban::normalize($iban);
        $holder = trim($holder);

        return DB::transaction(function () use ($complex, $manager, $iban, $holder): SettlementAccount {
            $account = SettlementAccount::where('complex_id', $complex->id)->lockForUpdate()->first()
                ?? tap(new SettlementAccount)->forceFill(['complex_id' => $complex->id]);

            $unchanged = $account->exists && $account->iban === $iban && $account->holder_name === $holder;

            // همان اطلاعات دوباره: وضعیت دست نمی‌خورد (رد‌شده دوباره بررسی می‌شود)
            if ($unchanged && $account->status !== SettlementAccount::REJECTED) {
                return $account;
            }

            $previous = $account->exists ? $account->status : null;

            $account->fill(['iban' => $iban, 'holder_name' => $holder]);
            $account->forceFill([
                'status' => SettlementAccount::PENDING,
                'submitted_by' => $manager->id,
                'submitted_at' => now(),
                'reviewed_by' => null,
                'reviewed_at' => null,
                'review_note' => null,
            ])->save();

            Audit::log('settlement.submitted', 'ثبت حساب تسویه‌ی تسهیم برای بررسی', $account, [
                'iban' => $account->maskedIban(),
                'previous_status' => $previous,
            ], $complex->id);

            return $account;
        }, attempts: 3);
    }

    /** تأیید (از «در انتظار») یا بازگشایی (از «معلق») — درگاهِ قبض باز می‌شود */
    public function approve(SettlementAccount $account, User $admin, ?string $note = null): SettlementAccount
    {
        return $this->transition($account, [SettlementAccount::PENDING, SettlementAccount::SUSPENDED],
            SettlementAccount::ACTIVE, $admin, $note, 'settlement.approved', 'تأیید حساب تسویه‌ی تسهیم');
    }

    public function reject(SettlementAccount $account, User $admin, string $note): SettlementAccount
    {
        return $this->transition($account, [SettlementAccount::PENDING],
            SettlementAccount::REJECTED, $admin, $note, 'settlement.rejected', 'رد حساب تسویه‌ی تسهیم');
    }

    /** تعلیقِ حسابِ فعال — درگاهِ قبض همان لحظه بسته می‌شود؛ پرداخت‌های در راه با ترمینال تأیید می‌شوند */
    public function suspend(SettlementAccount $account, User $admin, string $note): SettlementAccount
    {
        return $this->transition($account, [SettlementAccount::ACTIVE],
            SettlementAccount::SUSPENDED, $admin, $note, 'settlement.suspended', 'تعلیق حساب تسویه‌ی تسهیم');
    }

    /** @param  list<string>  $from */
    private function transition(
        SettlementAccount $account,
        array $from,
        string $to,
        User $admin,
        ?string $note,
        string $action,
        string $description,
    ): SettlementAccount {
        return DB::transaction(function () use ($account, $from, $to, $admin, $note, $action, $description): SettlementAccount {
            $fresh = SettlementAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();

            if (! in_array($fresh->status, $from, true)) {
                throw DomainException::conflict('وضعیت این حساب در این فاصله عوض شده است. صفحه را دوباره بارگذاری کنید.', 'settlement.state_changed');
            }

            $previous = $fresh->status;
            $fresh->forceFill([
                'status' => $to,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'review_note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            ])->save();

            Audit::log($action, $description, $fresh, [
                'iban' => $fresh->maskedIban(),
                'from' => $previous,
                'note' => $fresh->review_note,
            ], $fresh->complex_id);

            return $fresh;
        }, attempts: 3);
    }
}
