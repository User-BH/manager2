<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Operations\Audience;
use Illuminate\Http\JsonResponse;

/** واحدها و افرادِ مجتمع برای «ارسال به یک نفر، چند نفر یا همه» (۱۶/۱۰) — فقط کسی که مجوزِ یکی از همان سه بخش را دارد. */
class AudienceController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Audience::options($this->requireComplex()));
    }
}
