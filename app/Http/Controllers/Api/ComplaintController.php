<?php

namespace App\Http\Controllers\Api;

use App\Enums\CaseKind;

/** شکایات (۱۶/۱۰) — سازوکار در `CaseController`. */
class ComplaintController extends CaseController
{
    protected function kind(): CaseKind
    {
        return CaseKind::Complaint;
    }
}
