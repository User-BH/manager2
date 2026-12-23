<?php

namespace App\Policies;

use App\Enums\BillStatus;
use App\Models\Bill;
use App\Models\BillFile;
use App\Models\User;

/** تصویر و PDF ِ قبض (۱۶/۸): مدیرِ همان مجتمع، یا کسی که سهمی زنده از همان قبض دارد — نه هر عضوِ مجتمع. */
class BillFilePolicy
{
    public function view(User $user, BillFile $file): bool
    {
        return $user->isAdmin() || Bill::query()->visibleToResident($user, includePast: true)
            ->where('batch_id', $file->batch_id)->where('status', '!=', BillStatus::Void->value)->exists();
    }
}
