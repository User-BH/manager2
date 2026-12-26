<?php

namespace Tests\Concerns;

use App\Models\Bill;
use App\Models\BillBatch;
use App\Models\Complex;
use App\Models\User;
use App\Services\Charge\BillIssuer;

/** صدورِ قبض در آزمون‌ها، از همان راهی که مدیر صادر می‌کند (`BillIssuer`، ۱۶/۸). */
trait IssuesBills
{
    /** @param  array<string, mixed>  $overrides */
    protected function issueBatch(Complex $complex, array $overrides = [], ?User $by = null): BillBatch
    {
        return app(BillIssuer::class)->issue($complex, $overrides + $this->billForm(), $by);
    }

    /** @param  array<string, mixed>  $overrides */
    protected function issueBill(Complex $complex, array $overrides = []): Bill
    {
        return Bill::withoutGlobalScopes()->where('batch_id', $this->issueBatch($complex, $overrides)->id)->orderBy('id')->firstOrFail();
    }

    /** @return array<string, mixed> */
    protected function billForm(): array
    {
        return [
            'type' => 'charge', 'total_amount' => 300000, 'split_method' => 'equal', 'all_units' => true,
            'payer' => 'tenant_first', 'due_date' => now()->addDays(10)->toDateString(),
        ];
    }
}
