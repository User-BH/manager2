<?php

namespace App\Services\Finance;

use App\Exceptions\DomainException;
use App\Models\Expense;
use App\Models\Income;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * ابطالِ هزینه و درآمد به‌جای حذف (۱۴/۳؛ سندِ مدیر ۱۵.۲ و ۱۳.۵): ردیف می‌ماند، با دلیل، ابطال‌کننده و زمان؛ از همه‌ی جمع‌ها،
 * گزارش‌ها و دفترِ صندوق بیرون می‌رود (دامنه‌های `Expense::APPROVAL_SCOPE` و `Income::ACTIVE_SCOPE`). یک بار، زیرِ قفل.
 *
 * هزینه‌ی تقسیم‌شده بینِ واحدها با صدورِ دوباره‌ی همان دوره از قبض‌ها بیرون می‌رود؛ اگر قبضی پرداخت شده بود، مازادش
 * بازپرداختِ معوقِ پرداخت‌کننده می‌شود (`BillGenerator`) — ابطال به‌تنهایی قبض را بی‌صدا عوض نمی‌کند.
 */
final class FinanceVoiding
{
    public function voidExpense(int $id, User $by, string $reason): Expense
    {
        return DB::transaction(function () use ($id, $by, $reason): Expense {
            $row = Expense::withoutGlobalScope(Expense::APPROVAL_SCOPE)->lockForUpdate()->findOrFail($id);
            $this->guard($row->voided_at !== null, $row->approval_status !== Expense::APPROVED);

            $row->forceFill(['voided_at' => now(), 'voided_by' => $by->id, 'void_reason' => $reason])->save();
            Audit::log('expense.voided', 'ابطالِ هزینه', $row, ['amount' => (float) $row->amount, 'reason' => $reason, 'distributed' => $row->is_distributed]);

            return $row;
        }, attempts: 3);
    }

    public function voidIncome(int $id, User $by, string $reason): Income
    {
        return DB::transaction(function () use ($id, $by, $reason): Income {
            $row = Income::withoutGlobalScope(Income::ACTIVE_SCOPE)->lockForUpdate()->findOrFail($id);
            $this->guard($row->voided_at !== null, false);

            $row->forceFill(['voided_at' => now(), 'voided_by' => $by->id, 'void_reason' => $reason])->save();
            Audit::log('income.voided', 'ابطالِ درآمد', $row, ['amount' => (float) $row->amount, 'reason' => $reason]);

            return $row;
        }, attempts: 3);
    }

    private function guard(bool $alreadyVoid, bool $notApproved): void
    {
        if ($alreadyVoid) {
            throw DomainException::conflict('این ردیف پیش‌تر ابطال شده است.', 'finance.already_void');
        }
        if ($notApproved) {
            throw DomainException::invalid('هزینه‌ی در صفِ تأیید ابطال نمی‌شود؛ مدیرِ اصلی ردش می‌کند.', 'finance.not_approved');
        }
    }
}
