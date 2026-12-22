<?php

namespace App\Http\Controllers\Api;

use App\Enums\IncidentCategory;
use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Enums\ManagerPermission;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\IncidentAttachmentRequest;
use App\Http\Requests\StoreIncidentRequest;
use App\Http\Requests\UpdateIncidentRequest;
use App\Models\Incident;
use App\Models\IncidentAttachment;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\OperationNotification;
use App\Services\Account\ComplexMembers;
use App\Services\Operations\OperationsDesk;
use App\Support\Audit;
use App\Support\Jalali;
use App\Support\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * خسارات و حوادث (۱۴/۶؛ سندِ مدیر ۲۰، سندِ واحد ۷۱–۷۷). ثبت با مدیر یا ساکن؛ ساکن فقط برای واحدِ خودش یا فضای مشترک. دیدن از
 * `OperationsDesk::visible`: حادثه‌ی نادیدنی، پیوستش هم ۴۰۴ است. تغییر فقط با «مدیریتِ عملیات» و همیشه با ردی در تاریخچه. حادثه
 * هزینه نمی‌سازد؛ فقط به هزینه‌ی ثبت‌شده اشاره می‌کند.
 */
class IncidentController extends Controller
{
    public function __construct(private readonly OperationsDesk $desk) {}

    public function index(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $page = $this->desk->visible($complex, $user)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->with('unit:id,unit_number')->latest('id')->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map(fn (Incident $i) => $this->summary($i))->values(),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
            'can' => ['manage' => $this->desk->canManage($complex, $user, ManagerPermission::Incidents)],
            'options' => [
                'categories' => IncidentCategory::options(),
                'severities' => IncidentSeverity::options(),
                'statuses' => IncidentStatus::options(),
                'units' => $this->unitsFor($user, $complex->id),
            ],
        ]);
    }

    public function show(Request $request, int $incident): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->desk->visible($complex, $request->user())->with(['unit:id,unit_number', 'reporter:id,name', 'assignee:id,name', 'expense:id,title,amount', 'visibleUnits:units.id', 'attachments'])->findOrFail($incident);
        $manage = $this->desk->canManage($complex, $request->user(), ManagerPermission::Incidents);

        return response()->json([
            'incident' => [
                ...$this->summary($row),
                'description' => $row->description,
                'location' => $row->location,
                'attachments' => $row->attachments->filter(fn (IncidentAttachment $a) => $a->hidden_at === null || $manage)->map(fn (IncidentAttachment $a) => [
                    'id' => $a->id, 'name' => $a->attachment_name, 'hidden' => $a->hidden_at !== null,
                    'url' => '/api/v1/incidents/'.$row->id.'/attachments/'.$a->id,
                ])->values(),
                'canAttach' => $manage || $row->reporter_id === $request->user()->id,
                ...($manage ? [
                    'reporter' => $row->reporter?->name,
                    'assigneeId' => $row->assignee_id,
                    'assignee' => $row->assignee?->name,
                    'adminNote' => $row->admin_note,
                    'visibility' => $row->visibility,
                    'visibleUnitIds' => $row->visibleUnits->pluck('id')->values(),
                    'expenseId' => $row->expense_id,
                    'expense' => $row->expense ? ['title' => $row->expense->title, 'amount' => (float) $row->expense->amount] : null,
                ] : []),
            ],
            'history' => $this->desk->history('incident', $row->id, $manage),
            // گزینه‌های رسیدگی فقط برای مدیر
            'units' => $manage ? $this->unitsFor($request->user(), $complex->id) : [],
            'managers' => $manage ? ComplexMembers::query($complex->id, [UserRole::ComplexAdmin])->where('users.is_active', true)->orderBy('users.name')->get()
                ->map(fn (User $m) => ['value' => $m->id, 'label' => $m->name])->values() : [],
        ]);
    }

    public function store(StoreIncidentRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $data = $request->validated();
        $manage = $this->desk->canManage($complex, $user, ManagerPermission::Incidents);

        $unitId = $data['unit_id'] ?? null;
        if ($unitId !== null && ! $manage && ! DB::table('unit_user')->where('user_id', $user->id)->where('complex_id', $complex->id)->where('is_current', true)->where('unit_id', $unitId)->exists()) {
            throw ValidationException::withMessages(['unit_id' => 'فقط برای واحدِ خودتان یا فضای مشترک می‌توانید ثبت کنید.']);
        }

        $incident = new Incident(['reporter_id' => $user->id, 'unit_id' => $unitId, 'title' => $data['title'], 'category' => $data['category'], 'description' => $data['description'], 'occurred_on' => $data['occurred_on'], 'location' => $data['location'] ?? null, 'severity' => $data['severity'] ?? IncidentSeverity::Normal->value]);
        // سیاستِ نمایش را مدیر تعیین می‌کند؛ تا آن زمان فقط مدیران و ثبت‌کننده
        $incident->forceFill(['complex_id' => $complex->id, 'status' => IncidentStatus::Registered, 'visibility' => Incident::MANAGERS])->save();

        $this->desk->log($complex, 'incident', $incident->id, $user, 'ثبتِ حادثه', null, true);
        Audit::log('incident.created', 'ثبتِ حادثه', $incident);
        $this->desk->notify($this->desk->managers($complex, ManagerPermission::Incidents)->reject(fn (User $m) => $m->id === $user->id), new OperationNotification($complex->id, 'incident', 'حادثه‌ی تازه: '.$incident->title, '/incidents/'.$incident->id));

        return response()->json(['message' => 'حادثه ثبت شد و مدیران خبردار شدند.', 'id' => $incident->id], 201);
    }

    /** رسیدگیِ مدیر — هر تغییر با انجام‌دهنده و زمان در تاریخچه */
    public function update(UpdateIncidentRequest $request, Incident $incident): JsonResponse
    {
        $complex = $this->requireComplex();
        $data = $request->validated();
        $user = $request->user();
        $publicNote = $data['public_note'] ?? null;

        DB::transaction(function () use ($complex, $incident, $data, $user, $publicNote): void {
            if (isset($data['status']) && $data['status'] !== $incident->status->value) {
                $to = IncidentStatus::from($data['status']);
                $this->desk->log($complex, 'incident', $incident->id, $user, 'وضعیت: '.$incident->status->label().' ← '.$to->label(), $publicNote, true);
                $incident->status = $to;
                $incident->resolved_at = $to === IncidentStatus::Resolved ? now() : null;
            } elseif ($publicNote !== null) {
                $this->desk->log($complex, 'incident', $incident->id, $user, 'توضیحِ مدیر', $publicNote, true);
            }

            if (array_key_exists('visibility', $data) && $data['visibility'] !== null) {
                $units = $data['visibility'] === Incident::UNITS ? Unit::query()->whereIn('id', $data['unit_ids'] ?? [])->pluck('id')->all() : [];
                if ($data['visibility'] === Incident::UNITS && $units === []) {
                    throw ValidationException::withMessages(['unit_ids' => 'دستِ کم یک واحد انتخاب کنید.']);
                }
                $incident->visibleUnits()->sync($units);
                if ($data['visibility'] !== $incident->visibility) {
                    $this->desk->log($complex, 'incident', $incident->id, $user, 'نمایش: '.Incident::visibilityLabel($data['visibility']));
                }
                $incident->visibility = $data['visibility'];
            }

            if (array_key_exists('assignee_id', $data) && $data['assignee_id'] !== $incident->assignee_id) {
                $assignee = $data['assignee_id'] === null ? null : ComplexMembers::query($complex->id, [UserRole::ComplexAdmin])->where('users.id', $data['assignee_id'])->first();
                if ($data['assignee_id'] !== null && $assignee === null) {
                    throw ValidationException::withMessages(['assignee_id' => 'مسئولِ پیگیری باید مدیرِ همین مجتمع باشد.']);
                }
                $this->desk->log($complex, 'incident', $incident->id, $user, 'مسئولِ پیگیری: '.($assignee->name ?? 'بی مسئول'));
                $incident->assignee_id = $assignee?->id;
            }

            if (array_key_exists('admin_note', $data) && $data['admin_note'] !== $incident->admin_note) {
                $this->desk->log($complex, 'incident', $incident->id, $user, 'ویرایشِ یادداشتِ مدیر');
                $incident->admin_note = $data['admin_note'];
            }

            if (array_key_exists('expense_id', $data) && $data['expense_id'] !== $incident->expense_id) {
                $expense = $data['expense_id'] === null ? null : $this->desk->validExpense((int) $data['expense_id']);
                $taken = $expense !== null && Incident::query()->where('expense_id', $expense->id)->whereKeyNot($incident->id)->exists();
                if ($taken) {
                    throw ValidationException::withMessages(['expense_id' => 'این هزینه پیش‌تر به حادثه‌ی دیگری پیوند خورده است.']);
                }
                $this->desk->log($complex, 'incident', $incident->id, $user, $expense ? 'پیوند به هزینه‌ی «'.$expense->title.'»' : 'برداشتنِ پیوندِ هزینه');
                $incident->expense_id = $expense?->id;
            }

            $incident->save();
        });

        Audit::log('incident.updated', 'رسیدگی به حادثه', $incident, ['status' => $incident->status->value]);

        if ($incident->wasChanged('status') && $incident->reporter !== null && $incident->reporter_id !== $user->id) {
            $this->desk->notify([$incident->reporter], new OperationNotification($complex->id, 'incident_status', 'حادثه «'.$incident->status->label().'» شد: '.$incident->title, '/incidents/'.$incident->id));
        }

        return response()->json(['message' => 'حادثه به‌روز شد.']);
    }

    public function addAttachment(IncidentAttachmentRequest $request, int $incident): JsonResponse
    {
        $complex = $this->requireComplex();
        // فقط مدیر یا ثبت‌کننده؛ دیگران، حتی اگر حادثه را می‌بینند، همان پاسخِ «نیست»
        $row = $this->desk->visible($complex, $request->user())
            ->when(! $this->desk->canManage($complex, $request->user(), ManagerPermission::Incidents), fn ($q) => $q->where('reporter_id', $request->user()->id))
            ->findOrFail($incident);

        $file = $request->file('attachment');
        Uploads::keepIf($file, 'operations/'.$complex->id, function (string $path) use ($row, $file, $request): void {
            $row->attachments()->create(['attachment_path' => $path, 'attachment_name' => Uploads::safeOriginalName($file), 'uploaded_by' => $request->user()->id]);
        });
        $this->desk->log($complex, 'incident', $row->id, $request->user(), 'افزودنِ پیوست', null, true);

        return response()->json(['message' => 'پیوست اضافه شد.'], 201);
    }

    /** پنهان از نمایش؛ فایل و ردش می‌مانند (مدیر ۲۰.۵) */
    public function hideAttachment(Request $request, Incident $incident, int $attachment): JsonResponse
    {
        $item = $incident->attachments()->whereKey($attachment)->firstOrFail();
        $item->forceFill(['hidden_at' => now(), 'hidden_by' => $request->user()->id])->save();
        $this->desk->log($this->requireComplex(), 'incident', $incident->id, $request->user(), 'پنهان‌کردنِ پیوست «'.$item->attachment_name.'»');

        return response()->json(['message' => 'پیوست از نمایش برداشته شد؛ سابقه‌اش می‌ماند.']);
    }

    public function attachment(Request $request, int $incident, int $attachment): Response
    {
        $complex = $this->requireComplex();
        $row = $this->desk->visible($complex, $request->user())->findOrFail($incident);
        $item = $row->attachments()->whereKey($attachment)
            ->when(! $this->desk->canManage($complex, $request->user(), ManagerPermission::Incidents), fn ($q) => $q->whereNull('hidden_at'))->firstOrFail();

        return Uploads::serveAttachment($item->attachment_path, 'image', $item->attachment_name);
    }

    /** @return array<string, mixed> */
    private function summary(Incident $i): array
    {
        return [
            'id' => $i->id,
            'number' => $i->number(),
            'title' => $i->title,
            'categoryLabel' => $i->category->label(),
            'severityLabel' => $i->severity->label(),
            'status' => $i->status->value,
            'statusLabel' => $i->status->label(),
            'statusColor' => $i->status->color(),
            'occurredOn' => Jalali::date($i->occurred_on->toDateString()),
            'unitLabel' => $i->unit ? 'واحد '.$i->unit->unit_number : 'فضای مشترک',
            'visibilityLabel' => Incident::visibilityLabel($i->visibility),
        ];
    }

    /**
     * واحدهای قابلِ انتخاب: مدیر همه، ساکن واحدِ خودش.
     *
     * @return list<array{value: int, label: string}>
     */
    private function unitsFor(User $user, int $complexId): array
    {
        $query = Unit::query()->where('complex_id', $complexId)->orderByRaw('length(unit_number), unit_number');
        if ($user->role !== UserRole::ComplexAdmin && ! $user->isSuperAdmin()) {
            $query->whereIn('id', DB::table('unit_user')->where('user_id', $user->id)->where('complex_id', $complexId)->where('is_current', true)->pluck('unit_id'));
        }

        return array_values($query->limit(500)->get(['id', 'unit_number'])->map(fn (Unit $u) => ['value' => $u->id, 'label' => 'واحد '.$u->unit_number])->all());
    }
}
