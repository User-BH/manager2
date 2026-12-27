<?php

namespace App\Http\Controllers\Api\System;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\TicketTopic;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\ListTicketsRequest;
use App\Http\Requests\TicketNoteRequest;
use App\Http\Requests\TicketReplyRequest;
use App\Http\Requests\UpdateTicketRequest;
use App\Models\SupportTicket;
use App\Models\SupportTicketFile;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Services\Support\TicketDesk;
use App\Services\Support\TicketPresenter;
use App\Support\SearchTerm;
use App\Support\Uploads;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * صفِ تیکت‌های پشتیبانی برای سوپر ادمین (۱۴/۴؛ سندِ سوپر ادمین ۶۴–۶۹). فقط زیرِ `role:super_admin` — مدیرِ مجتمع
 * به‌خاطرِ دسترسی به داشبوردِ خودش تیکتِ کسی را نمی‌بیند (سندِ اولیه ۱۱.۴).
 */
class SupportTicketController extends Controller
{
    public function __construct(private readonly TicketDesk $desk) {}

    public function index(ListTicketsRequest $request): JsonResponse
    {
        $f = $request->validated();
        $number = isset($f['q']) && preg_match('/^\s*(?:T-?)?0*(\d{1,9})\s*$/i', $f['q'], $m) === 1 ? (int) $m[1] : null;

        $page = SupportTicket::query()
            ->with(['owner:id,name,phone', 'assignee:id,name', 'complex:id,name'])
            ->withCount(['messages as replies_count' => fn ($q) => $q->where('kind', SupportTicketMessage::REPLY)])
            ->when($f['status'] ?? null, fn ($q, $s) => $s === 'open' ? $q->where('status', '!=', TicketStatus::Closed->value) : $q->where('status', $s))
            ->when($f['priority'] ?? null, fn ($q, $p) => $q->where('priority', $p))
            ->when($f['topic'] ?? null, fn ($q, $t) => $q->where('topic', $t))
            ->when($f['user_id'] ?? null, fn ($q, $u) => $q->where('user_id', $u))
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', CarbonImmutable::parse($d)->startOfDay()))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', CarbonImmutable::parse($d)->endOfDay()))
            ->when($f['q'] ?? null, fn ($q, $text) => $q->where(fn ($w) => $w
                ->when($number !== null, fn ($n) => $n->whereKey($number))
                ->orWhere(fn ($any) => SearchTerm::loose($any, ['title', 'owner' => ['name', 'phone'], 'messages' => ['body']], $text))))
            ->orderByDesc('last_activity_at')->orderByDesc('id')
            ->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map(fn (SupportTicket $t) => TicketPresenter::summary($t, true))->values(),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
            'counts' => [
                'open' => SupportTicket::query()->where('status', '!=', TicketStatus::Closed->value)->count(),
                // باز و هنوز بی هیچ پاسخی از تیم
                'unanswered' => SupportTicket::query()->where('status', '!=', TicketStatus::Closed->value)->whereNull('last_staff_reply_at')->count(),
            ],
            'options' => self::options(),
        ]);
    }

    public function show(SupportTicket $ticket): JsonResponse
    {
        $this->desk->markSeenByStaff($ticket);
        $ticket->load(['owner:id,name,phone', 'assignee:id,name', 'complex:id,name'])
            ->loadCount(['messages as replies_count' => fn ($q) => $q->where('kind', SupportTicketMessage::REPLY)]);

        return response()->json([
            'ticket' => [...TicketPresenter::summary($ticket, true), 'transitions' => array_values(array_map(
                fn (TicketStatus $s) => ['value' => $s->value, 'label' => $s->staffLabel()],
                array_filter(TicketStatus::cases(), fn (TicketStatus $s) => $ticket->status->canMoveTo($s)),
            ))],
            'messages' => TicketPresenter::thread($ticket, $ticket->messages()->with(['author:id,name', 'files'])->get(), true),
            'options' => self::options(),
        ]);
    }

    public function reply(TicketReplyRequest $request, SupportTicket $ticket): JsonResponse
    {
        $this->desk->staffReply($ticket, $request->user(), (string) $request->validated('body'), $request->files(), $request->boolean('await_user'));

        return response()->json(['message' => 'پاسخ ثبت شد و کاربر اعلان گرفت.'], 201);
    }

    public function note(TicketNoteRequest $request, SupportTicket $ticket): JsonResponse
    {
        $this->desk->note($ticket, $request->user(), (string) $request->validated('body'));

        return response()->json(['message' => 'یادداشت داخلی ثبت شد؛ کاربر آن را نمی‌بیند.'], 201);
    }

    public function update(UpdateTicketRequest $request, SupportTicket $ticket): JsonResponse
    {
        $row = $this->desk->update($ticket, $request->user(), $request->validated());

        return response()->json(['message' => 'تیکت به‌روز شد.', 'ticket' => TicketPresenter::summary($row->load(['owner:id,name,phone', 'assignee:id,name', 'complex:id,name']), true)]);
    }

    public function file(SupportTicket $ticket, int $file): Response
    {
        return $this->desk->serve(SupportTicketFile::query()->whereKey($file)->whereIn('support_ticket_message_id', $ticket->messages()->reorder()->select('id'))->firstOrFail());
    }

    public function attachment(SupportTicket $ticket, int $message): Response
    {
        $item = $ticket->messages()->whereKey($message)->whereNotNull('attachment_path')->firstOrFail();

        return Uploads::serveAttachment((string) $item->attachment_path, 'image', $item->attachment_name);
    }

    /** @return array<string, mixed> */
    private static function options(): array
    {
        return [
            'statuses' => TicketStatus::options(staff: true),
            'priorities' => TicketPriority::options(),
            'topics' => TicketTopic::options(),
            'assignees' => User::query()->where('role', UserRole::SuperAdmin)->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $u) => ['value' => $u->id, 'label' => $u->name])->values(),
        ];
    }
}
