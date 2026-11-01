<?php

namespace App\Services\Finance;

use App\Exceptions\DomainException;
use App\Models\Complex;
use App\Models\FundEntry;
use App\Models\User;
use App\Services\Account\ManagerAuthority;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * ردیف‌های دستیِ صندوق (۱۴/۳؛ سندِ مدیر ۱۳.۴ و ۱۳.۵؛ تصمیمِ د-۳).
 *
 * - مانده‌ی افتتاحیه: یک بار برای هر مجتمع (کلیدِ یکتا)، فقط مدیرِ اصلی، با دلیل و مرجع.
 * - برداشت: با دلیل؛ از مدیرِ فرعی «در انتظار» و بی اثرِ مالی تا مدیرِ اصلی تأیید یا با دلیل رد کند (د-۳). برداشت
 *   بیش از مانده‌ی صندوق پذیرفته نیست — نه هنگامِ ثبت و نه هنگامِ تأیید.
 * - اصلاح: ورودی یا خروجیِ دستی، فقط مدیرِ اصلی، با دلیل.
 * - برگشت: اشتباه پاک نمی‌شود؛ ردیفِ قرینه با اشاره به همان ردیف، یک بار (کلیدِ یکتای `reverses_id`).
 */
final class FundEntries
{
    public function __construct(
        private readonly ManagerAuthority $authority,
        private readonly FundLedger $ledger,
    ) {}

    public function opening(Complex $complex, User $by, float $amount, string $reason, ?string $reference, CarbonImmutable $on): FundEntry
    {
        $this->requirePrimary($by, $complex);

        try {
            $entry = $this->create($complex, $by, [
                'kind' => FundEntry::OPENING, 'direction' => $amount >= 0 ? FundEntry::IN : FundEntry::OUT,
                'amount' => abs($amount), 'occurred_on' => $on, 'reason' => $reason, 'reference' => $reference,
                'status' => FundEntry::POSTED, 'opening_key' => (string) $complex->id, 'decided_by' => $by->id, 'decided_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw DomainException::conflict('مانده‌ی افتتاحیه‌ی این مجتمع پیش‌تر ثبت شده است؛ برای تغییرش برگشت و اصلاح ثبت کنید.', 'fund.opening_exists');
        }

        return $entry;
    }

    public function withdraw(Complex $complex, User $by, float $amount, string $reason, ?string $reference, CarbonImmutable $on): FundEntry
    {
        $direct = $by->isSuperAdmin() || $this->authority->isPrimary($by, $complex->id);

        return DB::transaction(function () use ($complex, $by, $amount, $reason, $reference, $on, $direct): FundEntry {
            // قفل روی خودِ مجتمع: دو برداشتِ هم‌زمان پشتِ سرِ هم، هر کدام مانده‌ی تازه را می‌بیند
            Complex::withoutGlobalScopes()->lockForUpdate()->findOrFail($complex->id);
            if ($direct) {
                $this->requireFunds($complex, $amount);
            }

            return $this->create($complex, $by, [
                'kind' => FundEntry::WITHDRAWAL, 'direction' => FundEntry::OUT, 'amount' => $amount, 'occurred_on' => $on,
                'reason' => $reason, 'reference' => $reference,
                'status' => $direct ? FundEntry::POSTED : FundEntry::PENDING,
                'decided_by' => $direct ? $by->id : null, 'decided_at' => $direct ? now() : null,
            ]);
        }, attempts: 3);
    }

    public function adjust(Complex $complex, User $by, string $direction, float $amount, string $reason, ?string $reference, CarbonImmutable $on): FundEntry
    {
        $this->requirePrimary($by, $complex);

        return $this->create($complex, $by, [
            'kind' => FundEntry::ADJUSTMENT, 'direction' => $direction, 'amount' => $amount, 'occurred_on' => $on,
            'reason' => $reason, 'reference' => $reference, 'status' => FundEntry::POSTED, 'decided_by' => $by->id, 'decided_at' => now(),
        ]);
    }

    public function decide(FundEntry $entry, User $by, bool $approve, ?string $note): FundEntry
    {
        $complex = Complex::withoutGlobalScopes()->findOrFail($entry->complex_id);
        $this->requirePrimary($by, $complex);

        return DB::transaction(function () use ($entry, $by, $approve, $note, $complex): FundEntry {
            Complex::withoutGlobalScopes()->lockForUpdate()->findOrFail($complex->id);
            $row = FundEntry::withoutGlobalScopes()->lockForUpdate()->findOrFail($entry->id);

            if ($row->status !== FundEntry::PENDING) {
                throw DomainException::conflict('درباره‌ی این برداشت پیش‌تر تصمیم گرفته شده است.', 'fund.already_decided');
            }
            if ($approve) {
                $this->requireFunds($complex, (float) $row->amount);
            }

            $row->forceFill([
                'status' => $approve ? FundEntry::POSTED : FundEntry::REJECTED,
                'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note,
            ])->save();
            Audit::log($approve ? 'fund.withdrawal_approved' : 'fund.withdrawal_rejected', $approve ? 'تأییدِ برداشت از صندوق' : 'ردِ برداشت از صندوق', $row, [
                'amount' => (float) $row->amount, 'requested_by' => $row->requested_by, 'note' => $note,
            ]);

            return $row;
        }, attempts: 3);
    }

    public function reverse(FundEntry $entry, User $by, string $reason): FundEntry
    {
        $complex = Complex::withoutGlobalScopes()->findOrFail($entry->complex_id);
        $this->requirePrimary($by, $complex);

        if ($entry->status !== FundEntry::POSTED || $entry->kind === FundEntry::REVERSAL) {
            throw DomainException::invalid('فقط ردیفِ ثبت‌شده‌ای که خودش برگشت نیست برگشت‌پذیر است.', 'fund.not_reversible');
        }

        try {
            return $this->create($complex, $by, [
                'kind' => FundEntry::REVERSAL,
                'direction' => $entry->direction === FundEntry::IN ? FundEntry::OUT : FundEntry::IN,
                'amount' => (float) $entry->amount, 'occurred_on' => CarbonImmutable::now(), 'reason' => $reason,
                'reference' => $entry->reference, 'status' => FundEntry::POSTED, 'reverses_id' => $entry->id,
                'decided_by' => $by->id, 'decided_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw DomainException::conflict('این ردیف پیش‌تر برگشت خورده است.', 'fund.already_reversed');
        }
    }

    /** @param  array<string, mixed>  $attributes */
    private function create(Complex $complex, User $by, array $attributes): FundEntry
    {
        $entry = (new FundEntry)->forceFill(['complex_id' => $complex->id, 'requested_by' => $by->id, ...$attributes]);
        $entry->save();

        Audit::log('fund.'.$entry->kind, $entry->kindLabel(), $entry, [
            'amount' => (float) $entry->amount, 'direction' => $entry->direction, 'status' => $entry->status, 'reason' => $entry->reason,
        ]);

        return $entry;
    }

    private function requireFunds(Complex $complex, float $amount): void
    {
        $balance = $this->ledger->balanceAt($complex);
        if ($amount > $balance + 0.009) {
            throw DomainException::invalid('مانده‌ی صندوق ('.number_format($balance).') برای این برداشت کافی نیست.', 'fund.insufficient', [
                'amount' => ['بیش از مانده‌ی صندوق.'],
            ]);
        }
    }

    private function requirePrimary(User $by, Complex $complex): void
    {
        if (! $by->isSuperAdmin() && ! $this->authority->isPrimary($by, $complex->id)) {
            throw new DomainException('این کار فقط با مدیرِ اصلیِ مجتمع است.', 'manager.primary_only', 403);
        }
    }
}
