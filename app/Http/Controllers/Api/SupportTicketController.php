<?php

namespace App\Http\Controllers\Api;

use App\Enums\TicketTopic;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTicketRequest;
use App\Http\Requests\TicketReplyRequest;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Services\Support\TicketDesk;
use App\Services\Support\TicketPresenter;
use App\Support\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * تیکت‌های خودِ کاربر (۱۴/۴؛ سندِ اولیه ۱۱، سندِ واحد ۸۹ و ۶۵۹) — در هر چهار داشبورد، حتی حسابِ اولیه و واحدِ ناقص.
 *
 * 🔴 هر تیکت فقط برای مالکش: تیکتِ دیگری، با هر شناسه‌ای، ۴۰۴ است — نه ۴۰۳ که وجودش را لو بدهد (۱۱.۷ و ۶۹). مدیرِ مجتمع
 * هم تیکتِ ساکنانش را نمی‌بیند (۱۱.۴). یادداشتِ داخلی و رویدادِ داخلی در کوئری بیرون می‌مانند.
 */
class SupportTicketController extends Controller
{
    public function __construct(private readonly TicketDesk $desk) {}

    public function index(Request $request): JsonResponse
    {
        $page = SupportTicket::query()->ownedBy($request->user())
            // بی فهرستِ ستون: `ofMany` جدول را با خودش join می‌کند و ستونِ بی‌پیشوند دوپهلو می‌شود
            ->with('latestPublicReply')
            ->withCount(['publicMessages as replies_count' => fn ($q) => $q->where('kind', SupportTicketMessage::REPLY)])
            ->orderByDesc('last_activity_at')->orderByDesc('id')->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map(fn (SupportTicket $t) => TicketPresenter::summary($t, false))->values(),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
            'topics' => TicketTopic::options(),
            'limits' => ['bodyMax' => SupportTicket::BODY_MAX, 'attachmentKb' => SupportTicket::ATTACHMENT_KB],
        ]);
    }

    public function store(StoreTicketRequest $request): JsonResponse
    {
        /** @var array{title: string, topic: string, body: string} $data */
        $data = $request->safe()->only(['title', 'topic', 'body']);
        [$ticket, $created] = $this->desk->open($request->user(), $this->currentComplex()?->id, $data, $request->file('attachment'));

        return response()->json([
            'message' => $created ? 'تیکت ثبت شد؛ پاسخ را در همین‌جا و در اعلان‌ها می‌بینید.' : 'این تیکت همین الان ثبت شده بود.',
            'ticket' => TicketPresenter::summary($ticket, false),
        ], $created ? 201 : 200);
    }

    public function show(Request $request, int $ticket): JsonResponse
    {
        $row = $this->owned($request->user(), $ticket);
        $messages = $row->publicMessages()->with('author:id,name')->get();
        $this->desk->markRead($row);
        // پس از `markRead`: شمارِ پاسخ ستون نیست و نباید ذخیره شود
        $row->setAttribute('replies_count', $messages->where('kind', SupportTicketMessage::REPLY)->count());

        return response()->json([
            'ticket' => [...TicketPresenter::summary($row, false), 'canReply' => $row->status->isOpen()],
            'messages' => TicketPresenter::thread($row, $messages, false),
        ]);
    }

    public function reply(TicketReplyRequest $request, int $ticket): JsonResponse
    {
        $row = $this->owned($request->user(), $ticket);
        $this->desk->ownerReply($row, $request->user(), (string) $request->validated('body'), $request->file('attachment'));

        return response()->json(['message' => 'پیام فرستاده شد.'], 201);
    }

    public function close(Request $request, int $ticket): JsonResponse
    {
        $this->desk->closeByOwner($this->owned($request->user(), $ticket), $request->user());

        return response()->json(['message' => 'تیکت بسته شد؛ تاریخچه‌اش می‌ماند.']);
    }

    /** پیوستِ پیامی که مالک می‌بیند — نه یادداشتِ داخلی، نه پیامِ تیکتِ دیگر */
    public function attachment(Request $request, int $ticket, int $message): Response
    {
        $row = $this->owned($request->user(), $ticket);
        $item = $row->publicMessages()->whereKey($message)->whereNotNull('attachment_path')->firstOrFail();

        return Uploads::serveAttachment((string) $item->attachment_path, 'image', $item->attachment_name);
    }

    private function owned(User $user, int $id): SupportTicket
    {
        return SupportTicket::query()->ownedBy($user)->whereKey($id)->firstOrFail();
    }
}
