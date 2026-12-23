<?php

namespace App\Http\Controllers\Api;

use App\Enums\CaseKind;
use App\Enums\ComplexType;
use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\CaseMessageRequest;
use App\Http\Requests\IncidentAttachmentRequest;
use App\Http\Requests\SendCaseRequest;
use App\Http\Requests\StoreIncidentRequest;
use App\Http\Requests\UpdateIncidentRequest;
use App\Models\Complex;
use App\Models\Incident;
use App\Models\IncidentAttachment;
use App\Models\IncidentMessage;
use App\Models\User;
use App\Services\Operations\CaseDesk;
use App\Services\Operations\OperationsDesk;
use App\Support\Audit;
use App\Support\Jalali;
use App\Support\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * خسارات و حوادث، و شکایات (۱۴/۶، ۱۶/۱۰). دو کنترلرِ فرزند فقط نوع را می‌گویند؛ نوع از کلاس می‌آید، نه از درخواست.
 *
 * دیدن از `CaseDesk::visible`: موردِ نادیدنی، گفت‌وگو و پیوستش هم ۴۰۴ است. تغییر فقط با مجوزِ همان بخش و همیشه با ردی در
 * تاریخچه. هیچ موردی هزینه نمی‌سازد؛ فقط به هزینه‌ی ثبت‌شده اشاره می‌کند.
 */
abstract class CaseController extends Controller
{
    public function __construct(private readonly CaseDesk $cases, private readonly OperationsDesk $desk) {}

    abstract protected function kind(): CaseKind;

    /** `box`: مدیر «رسیده از واحدها» و «فرستاده‌شده» را جدا می‌بیند (دو کارتِ سند) */
    public function index(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $page = $this->cases->visible($this->kind(), $complex, $user)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('box') === 'sent', fn ($q) => $q->where('from_manager', true))
            ->when($request->query('box') === 'received', fn ($q) => $q->where('from_manager', false))
            ->with(['unit:id,unit_number', 'reporter:id,name', 'visibleUnits:units.id,unit_number', 'people:users.id,name'])->latest('id')->paginate(20);
        $manage = $this->cases->canManage($this->kind(), $complex, $user);

        return response()->json([
            'data' => collect($page->items())->map(fn (Incident $i) => $this->summary($i, $manage))->values(),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
            'can' => ['manage' => $manage],
            'options' => [
                'categories' => array_map(fn (string $value, string $label) => compact('value', 'label'), array_keys($this->kind()->categories()), $this->kind()->categories()),
                'severities' => IncidentSeverity::options(),
                'statuses' => IncidentStatus::options(),
                'units' => $this->cases->unitOptions($this->kind(), $complex, $user),
            ],
        ]);
    }

    public function show(Request $request, int $case): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $row = $this->cases->visible($this->kind(), $complex, $user)->with(['unit:id,unit_number', 'reporter:id,name', 'assignee:id,name', 'expense:id,title,amount', 'visibleUnits:units.id,unit_number', 'people:users.id,name', 'attachments'])->findOrFail($case);
        $manage = $this->cases->canManage($this->kind(), $complex, $user);
        $participant = $manage || $row->reporter_id === $user->id || $row->from_manager;

        return response()->json([
            'incident' => [
                ...$this->summary($row, $manage),
                'description' => $row->description,
                'location' => $row->location,
                'attachments' => $row->attachments->filter(fn (IncidentAttachment $a) => $a->hidden_at === null || $manage)->map(fn (IncidentAttachment $a) => [
                    'id' => $a->id, 'name' => $a->attachment_name, 'hidden' => $a->hidden_at !== null,
                    'url' => '/api/v1'.$this->kind()->path().'/'.$row->id.'/attachments/'.$a->id,
                ])->values(),
                'canAttach' => $manage || $row->reporter_id === $user->id,
                'canWrite' => $participant,
                ...($manage ? [
                    'assigneeId' => $row->assignee_id,
                    'assignee' => $row->assignee?->name,
                    'adminNote' => $row->admin_note,
                    'visibility' => $row->visibility,
                    'visibleUnitIds' => $row->visibleUnits->pluck('id')->values(),
                    'visiblePeopleIds' => $row->people->pluck('id')->values(),
                    'expenseId' => $row->expense_id,
                    'expense' => $row->expense ? ['title' => $row->expense->title, 'amount' => (float) $row->expense->amount] : null,
                    'canLinkExpense' => $this->mayLinkExpense($complex, $user),
                ] : []),
            ],
            'messages' => $participant ? $this->messages($row, $user, $manage) : [],
            'history' => $this->desk->history('incident', $row->id, $manage),
            // گزینه‌های رسیدگی فقط برای مدیر
            'managers' => $manage ? $this->desk->managers($complex, $this->kind()->permission())
                ->map(fn (User $m) => ['value' => $m->id, 'label' => $m->name])->values() : [],
            'quickReplies' => $manage ? $this->kind()->quickReplies() : [],
        ]);
    }

    public function store(StoreIncidentRequest $request): JsonResponse
    {
        $case = $this->cases->file($this->kind(), $this->requireComplex(), $request->user(), $request->validated());
        Audit::log($this->kind()->value.'.created', 'ثبتِ '.$this->kind()->noun(), $case);

        return response()->json(['message' => $this->kind()->noun().' ثبت شد و مدیران خبردار شدند.', 'id' => $case->id], 201);
    }

    /** کارتِ دومِ مدیر: برای همه، چند واحد یا چند نفر */
    public function send(SendCaseRequest $request): JsonResponse
    {
        $case = $this->cases->send($this->kind(), $this->requireComplex(), $request->user(), $request->validated());
        Audit::log($this->kind()->value.'.sent', 'ارسالِ '.$this->kind()->noun(), $case, ['visibility' => $case->visibility]);

        return response()->json(['message' => $this->kind()->noun().' ثبت و برای گیرندگان فرستاده شد.', 'id' => $case->id], 201);
    }

    public function update(UpdateIncidentRequest $request, int $case): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->managed($complex, $request->user(), $case);
        $this->cases->handle($this->kind(), $complex, $request->user(), $row, $request->validated(), $this->mayLinkExpense($complex, $request->user()));
        Audit::log($this->kind()->value.'.updated', 'رسیدگی به '.$this->kind()->noun(), $row, ['status' => $row->status->value]);

        return response()->json(['message' => $this->kind()->noun().' به‌روز شد.']);
    }

    public function message(CaseMessageRequest $request, int $case): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->cases->visible($this->kind(), $complex, $request->user())->findOrFail($case);
        $this->cases->write($this->kind(), $complex, $request->user(), $row, $request->validated());

        return response()->json(['message' => 'پیام فرستاده شد.'], 201);
    }

    public function addAttachment(IncidentAttachmentRequest $request, int $case): JsonResponse
    {
        $complex = $this->requireComplex();
        // فقط مدیر یا ثبت‌کننده؛ دیگران، حتی اگر مورد را می‌بینند، همان پاسخِ «نیست»
        $row = $this->cases->visible($this->kind(), $complex, $request->user())
            ->when(! $this->cases->canManage($this->kind(), $complex, $request->user()), fn ($q) => $q->where('reporter_id', $request->user()->id))
            ->findOrFail($case);

        $file = $request->file('attachment');
        Uploads::keepIf($file, 'operations/'.$complex->id, function (string $path) use ($row, $file, $request): void {
            $row->attachments()->create(['attachment_path' => $path, 'attachment_name' => Uploads::safeOriginalName($file), 'uploaded_by' => $request->user()->id]);
        });
        $this->desk->log($complex, 'incident', $row->id, $request->user(), 'افزودنِ پیوست', null, true);

        return response()->json(['message' => 'پیوست اضافه شد.'], 201);
    }

    /** پنهان از نمایش؛ فایل و ردش می‌مانند (مدیر ۲۰.۵) */
    public function hideAttachment(Request $request, int $case, int $attachment): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->managed($complex, $request->user(), $case);
        $item = $row->attachments()->whereKey($attachment)->firstOrFail();
        $item->forceFill(['hidden_at' => now(), 'hidden_by' => $request->user()->id])->save();
        $this->desk->log($complex, 'incident', $row->id, $request->user(), 'پنهان‌کردنِ پیوست «'.$item->attachment_name.'»');

        return response()->json(['message' => 'پیوست از نمایش برداشته شد؛ سابقه‌اش می‌ماند.']);
    }

    public function attachment(Request $request, int $case, int $attachment): Response
    {
        $complex = $this->requireComplex();
        $row = $this->cases->visible($this->kind(), $complex, $request->user())->findOrFail($case);
        $item = $row->attachments()->whereKey($attachment)
            ->when(! $this->cases->canManage($this->kind(), $complex, $request->user()), fn ($q) => $q->whereNull('hidden_at'))->firstOrFail();

        return Uploads::serveAttachment($item->attachment_path, 'image', $item->attachment_name);
    }

    /** مجوز را میان‌افزار دیده؛ این‌جا نوع و مجتمع را — شکایت با شناسه از مسیرِ خسارات باز نمی‌شود */
    private function managed(Complex $complex, User $user, int $id): Incident
    {
        return $this->cases->visible($this->kind(), $complex, $user)->findOrFail($id);
    }

    /** هزینه فقط در تجاری هست و فقط مدیرِ اصلی می‌بیندش (۱۶/۹) */
    private function mayLinkExpense(Complex $complex, User $user): bool
    {
        // مسکونی (`ComplexType::Residential`) دفترِ هزینه ندارد
        return $complex->type === ComplexType::Commercial && $user->isAdmin();
    }

    /** @return list<array<string, mixed>> مدیر همه‌ی گفت‌وگوها، عضو فقط مالِ خودش */
    private function messages(Incident $case, User $viewer, bool $manage): array
    {
        return array_values($case->messages()->when(! $manage, fn ($q) => $q->where('member_id', $viewer->id))
            ->with(['author:id,name', 'member:id,name'])->orderBy('id')->limit(500)->get()
            ->map(fn (IncidentMessage $m) => [
                'id' => $m->id,
                'memberId' => $m->member_id,
                'member' => $m->member->name ?? 'حسابِ حذف‌شده',
                'byManager' => $m->by_manager,
                'author' => $m->by_manager && ! $manage ? 'مدیریت' : ($m->author->name ?? 'حسابِ حذف‌شده'),
                'mine' => $m->author_id === $viewer->id,
                'body' => $m->body,
                'tags' => $m->tags ?? [],
                'at' => Jalali::dateTime($m->created_at),
            ])->all());
    }

    /** @return array<string, mixed> */
    private function summary(Incident $i, bool $manage): array
    {
        return [
            'id' => $i->id,
            'number' => $i->number(),
            'title' => $i->title,
            'categoryLabel' => $i->kind->categoryLabel($i->category),
            'severityLabel' => $i->severity->label(),
            'status' => $i->status->value,
            'statusLabel' => $i->status->label(),
            'statusColor' => $i->status->color(),
            'occurredOn' => Jalali::date($i->occurred_on->toDateString()),
            'createdAt' => $i->created_at ? Jalali::dateTime($i->created_at) : null,
            'unitLabel' => $i->unit ? 'واحد '.$i->unit->unit_number : 'فضای مشترک',
            'fromManager' => $i->from_manager,
            'visibilityLabel' => $manage || $i->from_manager ? $this->recipients($i, $manage) : Incident::visibilityLabel($i->visibility),
            // «دقیق نشان داده شود که مثلاً آقای فلان از واحد فلان این را ثبت کرده»؛ عضوِ دیگر نام را نمی‌بیند
            ...($manage ? ['reporter' => $i->reporter?->name] : []),
        ];
    }

    /** گیرندگان با نام برای مدیر؛ عضو نامِ گیرنده‌های دیگر را نمی‌بیند */
    private function recipients(Incident $i, bool $manage): string
    {
        return match (true) {
            $manage && $i->visibility === Incident::UNITS => 'واحد '.$i->visibleUnits->pluck('unit_number')->implode('، '),
            $manage && $i->visibility === Incident::PEOPLE => $i->people->pluck('name')->implode('، '),
            default => Incident::visibilityLabel($i->visibility),
        };
    }
}
