<?php

namespace App\Http\Controllers\Api\System;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CancelWithReasonRequest;
use App\Http\Requests\PlatformAudienceRequest;
use App\Http\Requests\SavePlatformSmsTextRequest;
use App\Http\Requests\SendPlatformSmsRequest;
use App\Jobs\SendPlatformSmsCampaign;
use App\Models\Complex;
use App\Models\PlatformSmsCampaign;
use App\Models\PlatformSmsText;
use App\Services\Platform\PlatformAudience;
use App\Services\Sms\SmsManager;
use App\Support\Audit;
use App\Support\Jalali;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * پیامکِ عمومیِ پلتفرم (۱۴/۸؛ سندِ سوپر ادمین ۳۴–۳۷، د-۸): متنِ دلخواه از خطِ جدا، نه خطِ خدماتی. پیش از ارسال تعداد و معیار نشان داده می‌شود و
 * تعدادِ تأییدشده باید با شمارشِ همان لحظه یکی باشد. سابقه فقط از پاسخِ واقعیِ درایور است و شماره‌ی کسی این‌جا برنمی‌گردد.
 */
class PlatformSmsController extends Controller
{
    public function index(SmsManager $sms): JsonResponse
    {
        $page = PlatformSmsCampaign::query()->with(['sender:id,name', 'complex:id,name'])->latest('id')->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map(fn (PlatformSmsCampaign $c) => [
                'id' => $c->id,
                'message' => $c->message,
                'audienceLabel' => PlatformAudience::label($c->audience, $c->complex?->name),
                'status' => $c->status,
                'statusLabel' => $c->statusLabel(),
                'scheduledAt' => Jalali::dateTime($c->scheduled_at),
                'startedAt' => $c->started_at ? Jalali::dateTime($c->started_at) : null,
                'finishedAt' => $c->finished_at ? Jalali::dateTime($c->finished_at) : null,
                'recipients' => $c->recipients,
                'attempts' => $c->attempts,
                'delivered' => $c->delivered,
                'failed' => $c->failed,
                'errorSummary' => $c->error_summary,
                'cancelReason' => $c->cancel_reason,
                'sender' => $c->sender?->name,
            ])->values(),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
            'texts' => PlatformSmsText::query()->orderBy('title')->limit(100)->get(['id', 'title', 'body'])->values(),
            'complexes' => Complex::query()->orderBy('name')->limit(500)->get(['id', 'name'])->map(fn (Complex $x) => ['value' => $x->id, 'label' => $x->name])->values(),
            'lineReady' => $sms->campaignLineReady(),
            'maxRecipients' => SendPlatformSmsCampaign::MAX_RECIPIENTS,
        ]);
    }

    public function preview(PlatformAudienceRequest $request): JsonResponse
    {
        $data = $request->validated();
        $complexId = $data['audience'] === PlatformAudience::COMPLEX ? (int) $data['complex_id'] : null;

        return response()->json(['count' => PlatformAudience::smsRecipients($data['audience'], $complexId)->count()]);
    }

    public function store(SendPlatformSmsRequest $request, SmsManager $sms): JsonResponse
    {
        $data = $request->validated();
        if (! $sms->campaignLineReady()) {
            throw DomainException::invalid('خطِ جدای پیامکِ عمومی تنظیم نشده است؛ کدِ ورود و خطِ خدماتی برای این کار نیست.', 'platform_sms.no_line');
        }

        if (isset($data['client_key']) && ($existing = PlatformSmsCampaign::query()->where('client_key', $data['client_key'])->first()) !== null) {
            return response()->json(['message' => 'همین درخواست پیش‌تر ثبت شده است.', 'id' => $existing->id]);
        }

        $complexId = $data['audience'] === PlatformAudience::COMPLEX ? (int) $data['complex_id'] : null;
        $count = PlatformAudience::smsRecipients($data['audience'], $complexId)->count();
        if ($count === 0) {
            throw ValidationException::withMessages(['audience' => 'این گروه گیرنده‌ای ندارد.']);
        }
        if ($count > SendPlatformSmsCampaign::MAX_RECIPIENTS) {
            throw ValidationException::withMessages(['audience' => 'تعدادِ گیرندگان از سقفِ یک کمپین بیشتر است.']);
        }
        if ((int) $data['confirm_count'] !== $count) {
            throw ValidationException::withMessages(['confirm_count' => 'تعدادِ گیرندگان عوض شده است؛ دوباره پیش‌نمایش بگیرید و تأیید کنید.']);
        }

        try {
            $campaign = PlatformSmsCampaign::query()->create([
                'message' => $data['message'],
                'audience' => $data['audience'],
                'complex_id' => $complexId,
                'scheduled_at' => $data['scheduled_at'] ?? now(),
                'client_key' => $data['client_key'] ?? null,
                'created_by' => $request->user()->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['message' => 'همین درخواست پیش‌تر ثبت شده است.']);
        }

        Audit::log('platform_sms.created', 'ثبتِ کمپینِ پیامکِ عمومی', $campaign, ['audience' => $data['audience'], 'recipients' => $count]);
        if (! isset($data['scheduled_at'])) {
            SendPlatformSmsCampaign::dispatch($campaign->id);
        }

        return response()->json(['message' => isset($data['scheduled_at']) ? 'کمپین زمان‌بندی شد.' : 'کمپین در صفِ ارسال است.', 'id' => $campaign->id], 201);
    }

    /** فقط پیش از شروع؛ کمپینِ در حال ارسال لغو نمی‌شود */
    public function cancel(CancelWithReasonRequest $request, PlatformSmsCampaign $campaign): JsonResponse
    {
        $done = PlatformSmsCampaign::query()->whereKey($campaign->id)->where('status', PlatformSmsCampaign::SCHEDULED)
            ->update(['status' => PlatformSmsCampaign::CANCELLED, 'cancel_reason' => $request->validated('reason'), 'finished_at' => now()]);
        if ($done !== 1) {
            throw DomainException::conflict('این کمپین شروع شده یا پیش‌تر تمام شده است.', 'platform_sms.not_cancellable');
        }
        Audit::log('platform_sms.cancelled', 'لغوِ کمپینِ پیامکِ عمومی', $campaign);

        return response()->json(['message' => 'کمپین لغو شد.']);
    }

    public function storeText(SavePlatformSmsTextRequest $request): JsonResponse
    {
        $text = PlatformSmsText::query()->create([...$request->validated(), 'updated_by' => $request->user()->id]);

        return response()->json(['message' => 'متن ذخیره شد.', 'id' => $text->id], 201);
    }

    public function updateText(SavePlatformSmsTextRequest $request, PlatformSmsText $text): JsonResponse
    {
        $text->update([...$request->validated(), 'updated_by' => $request->user()->id]);

        return response()->json(['message' => 'متن به‌روز شد.']);
    }

    public function destroyText(Request $request, PlatformSmsText $text): JsonResponse
    {
        $text->delete();

        return response()->json(['message' => 'متن حذف شد؛ کمپین‌های گذشته متنِ خودشان را دارند.']);
    }
}
