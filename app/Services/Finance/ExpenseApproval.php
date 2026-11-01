<?php

namespace App\Services\Finance;

use App\Exceptions\DomainException;
use App\Models\Expense;
use App\Models\User;
use App\Services\Account\ManagerAuthority;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * صفِ تأییدِ هزینه‌ی مدیرِ فرعی (مرحلهٔ ۱۴/۱؛ تصمیمِ د-۳؛ سندِ مدیر ۱۰.۳ و ۱۳.۴).
 *
 * تصمیمِ کارفرما آستانه را برداشت: **هر** هزینه‌ی مدیرِ فرعی تأییدِ مدیرِ اصلی می‌خواهد. تا تأیید، هزینه هیچ اثرِ مالی
 * ندارد (`Expense::APPROVAL_SCOPE`): نه در مالی و گزارش، نه در قبضِ دوره، نه در پیش‌شرطِ پیامک.
 *
 * تصمیم یک بار گرفته می‌شود: زیرِ قفلِ ردیف دوباره خوانده می‌شود و تصمیمِ دوم (دو کلیک، دو تب) ۴۰۹ می‌گیرد — هیچ
 * تأییدِ تکراری اثرِ مالیِ دوباره نمی‌سازد (۱۰.۳، بندِ ۶). نتیجه، تصمیم‌گیرنده و دلیل روی خودِ ردیف و در حسابرسی می‌ماند.
 */
final class ExpenseApproval
{
    public function __construct(private readonly ManagerAuthority $authority) {}

    /** هزینه‌ی تازه از این مدیر مستقیم ثبت می‌شود یا به صف می‌رود؟ */
    public function needsApproval(User $author, int $complexId): bool
    {
        return ! $author->isSuperAdmin() && ! $this->authority->isPrimary($author, $complexId);
    }

    public function approve(Expense $expense, User $primary): Expense
    {
        return $this->decide($expense, $primary, Expense::APPROVED, null);
    }

    public function reject(Expense $expense, User $primary, string $reason): Expense
    {
        return $this->decide($expense, $primary, Expense::REJECTED, $reason);
    }

    private function decide(Expense $expense, User $primary, string $status, ?string $note): Expense
    {
        if (! $primary->isSuperAdmin() && ! $this->authority->isPrimary($primary, $expense->complex_id)) {
            throw new DomainException('فقط مدیرِ اصلیِ مجتمع هزینه‌ی مدیرانِ فرعی را تأیید یا رد می‌کند.', 'expense.primary_only', 403);
        }

        return DB::transaction(function () use ($expense, $primary, $status, $note): Expense {
            $row = Expense::withoutGlobalScope(Expense::APPROVAL_SCOPE)->lockForUpdate()->findOrFail($expense->id);

            if ($row->approval_status !== Expense::PENDING) {
                throw DomainException::conflict('درباره‌ی این هزینه پیش‌تر تصمیم گرفته شده است.', 'expense.already_decided');
            }

            $row->forceFill([
                'approval_status' => $status,
                'decided_by' => $primary->id,
                'decided_at' => now(),
                'decision_note' => $note,
            ])->save();

            Audit::log(
                $status === Expense::APPROVED ? 'expense.approved' : 'expense.rejected',
                $status === Expense::APPROVED ? 'تأییدِ هزینه‌ی مدیرِ فرعی' : 'ردِ هزینه‌ی مدیرِ فرعی',
                $row,
                ['amount' => (float) $row->amount, 'requested_by' => $row->requested_by, 'note' => $note],
            );

            return $row;
        }, attempts: 3);
    }
}
