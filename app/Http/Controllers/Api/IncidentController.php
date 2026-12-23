<?php

namespace App\Http\Controllers\Api;

use App\Enums\CaseKind;

/** خسارات و حوادث (سندِ مدیر، سندِ واحد) — سازوکار در `CaseController`. */
class IncidentController extends CaseController
{
    protected function kind(): CaseKind
    {
        return CaseKind::Incident;
    }
}
