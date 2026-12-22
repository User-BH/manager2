<?php

namespace App\Http\Controllers\Api;

use App\Enums\ContractCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\ContractVersionRequest;
use App\Http\Requests\DocumentAttachmentRequest;
use App\Http\Requests\SaveContractRequest;
use App\Http\Requests\SetContractStatusRequest;
use App\Http\Requests\StorePrivateContractRequest;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\Contract;
use App\Models\ContractParty;
use App\Models\ContractVersion;
use App\Models\DocumentAttachment;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\OperationNotification;
use App\Services\Account\ComplexMembers;
use App\Services\Documents\DocumentDesk;
use App\Services\Operations\OperationsDesk;
use App\Services\Operations\ServiceSchedule;
use App\Support\Audit;
use App\Support\Jalali;
use App\Support\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * قراردادها (۱۴/۷؛ سندِ مدیر ۲۲، سندِ واحد ۸۴–۸۸). دیدن از `DocumentDesk::visibleContracts`. قراردادِ خصوصیِ مالک و مستأجر فقط برای
 * طرفین است و برای مدیر هم ۴۰۴. طرف‌ها عکسِ لحظه‌ی ثبت‌اند. فایل فقط از مسیرِ مجوزدار و با بررسیِ هر درخواست، نه با نشانیِ مستقیم.
 * با پایانِ پلن، دیدن و دانلود می‌ماند و فقط نوشتن بسته است.
 */
class ContractController extends Controller
{
    public function __construct(private readonly DocumentDesk $desk, private readonly OperationsDesk $operations) {}

    public function index(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $page = $this->desk->visibleContracts($complex, $user)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->with('unit:id,unit_number')->latest('id')->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map(fn (Contract $c) => $this->summary($c))->values(),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
            'can' => ['manage' => $this->desk->canManage($complex, $user)],
        ]);
    }

    /** گزینه‌های فرمِ مدیر */
    public function options(): JsonResponse
    {
        $complex = $this->requireComplex();

        return response()->json([
            'categories' => ContractCategory::options(),
            'units' => Unit::query()->where('complex_id', $complex->id)->orderByRaw('length(unit_number), unit_number')->limit(500)->get(['id', 'unit_number'])
                ->map(fn (Unit $u) => ['value' => $u->id, 'label' => 'واحد '.$u->unit_number])->values(),
            'members' => ComplexMembers::query($complex->id, ComplexMembership::ROLES)->where('users.is_active', true)->orderBy('users.name')->limit(500)->get()
                ->map(fn (User $m) => ['value' => $m->id, 'label' => $m->name])->values(),
        ]);
    }

    /** واحدهای این حساب و طرفِ مقابلِ هر کدام برای قراردادِ خصوصی */
    public function privateOptions(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $mine = DB::table('unit_user')->where('user_id', $user->id)->where('complex_id', $complex->id)->where('is_current', true)->get(['unit_id', 'relation']);
        $units = Unit::query()->whereIn('id', $mine->pluck('unit_id'))->get(['id', 'unit_number'])->keyBy('id');

        return response()->json(['units' => $mine->map(function ($row) use ($units, $complex) {
            $others = DB::table('unit_user')->join('users', 'users.id', '=', 'unit_user.user_id')
                ->where('unit_user.complex_id', $complex->id)->where('unit_user.unit_id', $row->unit_id)->where('unit_user.is_current', true)->where('unit_user.relation', '!=', $row->relation)
                ->orderBy('users.name')->get(['users.id', 'users.name']);

            return [
                'value' => $row->unit_id,
                'label' => 'واحد '.$units->get($row->unit_id)?->unit_number,
                'others' => $others->map(fn ($o) => ['value' => $o->id, 'label' => $o->name])->values(),
            ];
        })->values()]);
    }

    public function show(Request $request, int $contract): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $row = $this->desk->visibleContracts($complex, $user)->with(['unit:id,unit_number', 'parties', 'versions.author:id,name'])->findOrFail($contract);
        $party = $row->parties->contains('user_id', $user->id);
        $edit = $this->desk->canEdit($complex, $row, $user);
        $full = $this->desk->canReadFull($complex, $row, $user);
        $insider = $edit || $party;

        return response()->json([
            'contract' => [
                ...$this->summary($row),
                ...($full ? [
                    'amount' => $row->amount !== null ? (float) $row->amount : null,
                    'paymentPeriod' => $row->payment_period,
                    'escalationTerms' => $row->escalation_terms,
                    'renewalTerms' => $row->renewal_terms,
                    'attachments' => $this->desk->attachmentsFor(DocumentAttachment::CONTRACT, $row->id, '/api/v1/contracts/'.$row->id, $insider, $edit),
                    // نسخه‌های قبلی فقط برای مدیر و طرفین (واحد ۸۶)
                    'versions' => $row->versions->filter(fn (ContractVersion $v) => $insider || $v->number === $row->current_version)->map(fn (ContractVersion $v) => [
                        'number' => $v->number,
                        'isCurrent' => $v->number === $row->current_version,
                        'changeNote' => $v->change_note,
                        'createdAt' => $v->created_at ? Jalali::dateTime($v->created_at) : null,
                        'author' => $insider ? $v->author?->name : null,
                        'fileName' => $v->file_name,
                        'fileUrl' => $v->file_path ? '/api/v1/contracts/'.$row->id.'/versions/'.$v->number.'/file' : null,
                    ])->values(),
                ] : ['attachments' => [], 'versions' => []]),
                'parties' => $insider ? $row->parties->map(fn (ContractParty $p) => ['name' => $p->name, 'relation' => $p->relation_label])->values() : [],
                'canEdit' => $edit,
                ...($edit && ! $row->is_private ? [
                    'category' => $row->category->value,
                    'unitId' => $row->unit_id,
                    'partyIds' => $row->parties->pluck('user_id')->filter()->values(),
                    'startsOnIso' => $row->starts_on->toDateString(),
                    'endsOnIso' => $row->ends_on?->toDateString(),
                    'alertDays' => $row->alert_days,
                    'adminNote' => $row->admin_note,
                    'visibility' => $row->visibility,
                ] : []),
            ],
            'history' => $this->operations->history('contract', $row->id, $insider),
        ]);
    }

    public function store(SaveContractRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $data = $request->validated();
        $unitId = $this->validUnit($complex, $data['unit_id'] ?? null);
        $parties = $this->newParties($complex, array_map('intval', $data['party_ids'] ?? []), $unitId);
        $file = $request->file('file');

        $save = fn (?string $path): Contract => DB::transaction(function () use ($complex, $user, $data, $unitId, $parties, $file, $path): Contract {
            $contract = new Contract([...$this->fields($data), 'unit_id' => $unitId]);
            $contract->forceFill(['complex_id' => $complex->id, 'status' => Contract::ACTIVE, 'visibility' => $data['visibility'], 'created_by' => $user->id])->save();
            $this->addParties($contract, $parties, $complex->id);
            $contract->versions()->create(['number' => 1, 'file_path' => $path, 'file_name' => $file ? Uploads::safeOriginalName($file) : null, 'created_by' => $user->id]);
            $this->operations->log($complex, 'contract', $contract->id, $user, 'ثبتِ قرارداد');

            return $contract;
        }, attempts: 3);

        $contract = $file ? Uploads::keepIf($file, DocumentDesk::STORAGE.'/'.$complex->id, $save) : $save(null);
        Audit::log('contract.created', 'ثبتِ قرارداد', $contract);
        $this->notifyParties($complex, $contract, $user, 'contract', 'قراردادِ تازه: '.$contract->title);

        return response()->json(['message' => 'قرارداد ثبت شد.', 'id' => $contract->id], 201);
    }

    /** قراردادِ خصوصیِ مالک و مستأجر (واحد ۸۶، ۸۷): فقط طرفین می‌بینند و نه مدیر */
    public function storePrivate(StorePrivateContractRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $data = $request->validated();

        $mine = DB::table('unit_user')->where('user_id', $user->id)->where('complex_id', $complex->id)->where('unit_id', $data['unit_id'])->where('is_current', true)->first(['relation']);
        if ($mine === null) {
            throw ValidationException::withMessages(['unit_id' => 'فقط برای واحدِ خودتان می‌توانید ثبت کنید.']);
        }
        $other = DB::table('unit_user')->where('user_id', $data['other_party_id'])->where('complex_id', $complex->id)->where('unit_id', $data['unit_id'])->where('is_current', true)->where('relation', '!=', $mine->relation)->first(['relation']);
        $otherUser = $other === null ? null : $this->desk->members($complex, [(int) $data['other_party_id']])->first();
        if ($otherUser === null) {
            throw ValidationException::withMessages(['other_party_id' => 'طرفِ دیگر باید مالک یا مستأجرِ جاریِ همین واحد باشد.']);
        }

        $file = $request->file('file');
        $contract = Uploads::keepIf($file, DocumentDesk::STORAGE.'/'.$complex->id, fn (string $path): Contract => DB::transaction(function () use ($complex, $user, $data, $mine, $other, $otherUser, $file, $path): Contract {
            $contract = new Contract(['unit_id' => $data['unit_id'], 'title' => $data['title'], 'category' => ContractCategory::OwnerTenant, 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'] ?? null, 'amount' => $data['amount'] ?? null]);
            $contract->forceFill(['complex_id' => $complex->id, 'status' => Contract::ACTIVE, 'visibility' => Contract::RESTRICTED, 'is_private' => true, 'created_by' => $user->id])->save();
            $contract->parties()->create(['user_id' => $user->id, 'name' => $user->name, 'relation_label' => self::relationLabel($mine->relation)]);
            $contract->parties()->create(['user_id' => $otherUser->id, 'name' => $otherUser->name, 'relation_label' => self::relationLabel($other->relation)]);
            $contract->versions()->create(['number' => 1, 'file_path' => $path, 'file_name' => Uploads::safeOriginalName($file), 'created_by' => $user->id]);
            $this->operations->log($complex, 'contract', $contract->id, $user, 'ثبتِ قراردادِ خصوصی');

            return $contract;
        }, attempts: 3));

        Audit::log('contract.private_created', 'ثبتِ قراردادِ خصوصی', $contract);
        $this->notifyParties($complex, $contract, $user, 'contract', 'قراردادِ تازه: '.$contract->title);

        return response()->json(['message' => 'قرارداد ثبت شد و فقط شما و طرفِ مقابل آن را می‌بینید.', 'id' => $contract->id], 201);
    }

    /** ویرایش با مدیر؛ تغییرِ تاریخ یا مبلغ مقدارِ قبلی را در تاریخچه نگه می‌دارد */
    public function update(SaveContractRequest $request, int $contract): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $row = Contract::query()->where('is_private', false)->findOrFail($contract);
        $data = $request->validated();
        $unitId = $this->validUnit($complex, $data['unit_id'] ?? null);
        $ids = array_values(array_unique(array_map('intval', $data['party_ids'] ?? [])));
        $existing = $row->parties()->pluck('user_id')->filter()->all();
        $parties = $this->newParties($complex, array_values(array_diff($ids, $existing)), $unitId);

        $before = $this->terms($row);
        DB::transaction(function () use ($complex, $user, $row, $data, $unitId, $parties, $ids, $before): void {
            $row->fill([...$this->fields($data), 'unit_id' => $unitId]);
            $row->forceFill(['visibility' => $data['visibility']])->save();
            $row->parties()->whereNotNull('user_id')->whereNotIn('user_id', $ids)->delete();
            $this->addParties($row, $parties, $complex->id);
            $after = $this->terms($row);
            $this->operations->log($complex, 'contract', $row->id, $user, 'ویرایشِ قرارداد', $before === $after ? null : 'پیش از این: '.$before);
        }, attempts: 3);

        Audit::log('contract.updated', 'ویرایشِ قرارداد', $row);

        return response()->json(['message' => 'قرارداد به‌روز شد.']);
    }

    /** نسخه‌ی تازه؛ نسخه‌ی قبلی می‌ماند (واحد ۸۸) */
    public function addVersion(ContractVersionRequest $request, int $contract): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $row = $this->editable($complex, $user, $contract);
        $file = $request->file('file');
        $note = (string) $request->validated('change_note');

        $number = Uploads::keepIf($file, DocumentDesk::STORAGE.'/'.$complex->id, fn (string $path): int => DB::transaction(function () use ($complex, $user, $row, $file, $note, $path): int {
            $locked = Contract::query()->lockForUpdate()->findOrFail($row->id);
            $number = $locked->current_version + 1;
            $locked->versions()->create(['number' => $number, 'file_path' => $path, 'file_name' => Uploads::safeOriginalName($file), 'change_note' => $note, 'created_by' => $user->id]);
            $locked->forceFill(['current_version' => $number])->save();
            $this->operations->log($complex, 'contract', $locked->id, $user, 'نسخه‌ی '.Jalali::digits((string) $number), $note);

            return $number;
        }, attempts: 3));

        Audit::log('contract.versioned', 'نسخه‌ی تازه‌ی قرارداد', $row, ['version' => $number]);
        $this->notifyParties($complex, $row, $user, 'contract_version', 'نسخه‌ی تازه‌ی قرارداد: '.$row->title);

        return response()->json(['message' => 'نسخه‌ی تازه ثبت شد؛ نسخه‌ی قبلی می‌ماند.'], 201);
    }

    public function status(SetContractStatusRequest $request, int $contract): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $row = $this->editable($complex, $user, $contract);
        $data = $request->validated();

        if ($row->status !== $data['status']) {
            $row->forceFill(['status' => $data['status']])->save();
            $this->operations->log($complex, 'contract', $row->id, $user, 'وضعیت: '.Contract::statusLabel($data['status']), $data['note'] ?? null);
            $this->notifyParties($complex, $row, $user, 'contract_status', 'قرارداد «'.Contract::statusLabel($data['status']).'» شد: '.$row->title);
        }

        return response()->json(['message' => 'وضعیتِ قرارداد «'.Contract::statusLabel($data['status']).'» شد.']);
    }

    public function versionFile(Request $request, int $contract, int $number): Response
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $row = $this->readable($complex, $user, $contract);
        $insider = $this->desk->canEdit($complex, $row, $user) || $this->desk->isParty($row, $user);
        $version = $row->versions()->where('number', $number)
            ->when(! $insider, fn ($q) => $q->where('number', $row->current_version))
            ->whereNotNull('file_path')->firstOrFail();

        return Uploads::serveAttachment((string) $version->file_path, 'image', $version->file_name);
    }

    public function addAttachment(DocumentAttachmentRequest $request, int $contract): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $row = $this->editable($complex, $user, $contract);
        $this->desk->attach($complex, DocumentAttachment::CONTRACT, $row->id, $request->file('attachment'), $request->boolean('restricted'), $user);
        $this->operations->log($complex, 'contract', $row->id, $user, 'افزودنِ پیوست');

        return response()->json(['message' => 'پیوست اضافه شد.'], 201);
    }

    /** پنهان از نمایش؛ فایل و ردش می‌مانند (واحد ۸۸) */
    public function hideAttachment(Request $request, int $contract, int $attachment): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $row = $this->editable($complex, $user, $contract);
        $item = DocumentAttachment::query()->where('subject_type', DocumentAttachment::CONTRACT)->where('subject_id', $row->id)->whereKey($attachment)->firstOrFail();
        $item->forceFill(['hidden_at' => now(), 'hidden_by' => $user->id])->save();
        $this->operations->log($complex, 'contract', $row->id, $user, 'پنهان‌کردنِ پیوست «'.$item->attachment_name.'»');

        return response()->json(['message' => 'پیوست از نمایش برداشته شد؛ سابقه‌اش می‌ماند.']);
    }

    public function attachment(Request $request, int $contract, int $attachment): Response
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $row = $this->readable($complex, $user, $contract);
        $edit = $this->desk->canEdit($complex, $row, $user);
        $insider = $edit || $this->desk->isParty($row, $user);
        $item = DocumentAttachment::query()->where('subject_type', DocumentAttachment::CONTRACT)->where('subject_id', $row->id)->whereKey($attachment)
            ->when(! $insider, fn ($q) => $q->where('is_restricted', false))
            ->when(! $edit, fn ($q) => $q->whereNull('hidden_at'))->firstOrFail();

        return Uploads::serveAttachment($item->attachment_path, 'image', $item->attachment_name);
    }

    /** بیننده‌ی خلاصه به فایل نمی‌رسد؛ همان پاسخِ «نیست» */
    private function readable(Complex $complex, User $user, int $id): Contract
    {
        $row = $this->desk->visibleContracts($complex, $user)->findOrFail($id);
        if (! $this->desk->canReadFull($complex, $row, $user)) {
            abort(404);
        }

        return $row;
    }

    private function editable(Complex $complex, User $user, int $id): Contract
    {
        $row = $this->desk->visibleContracts($complex, $user)->findOrFail($id);
        if (! $this->desk->canEdit($complex, $row, $user)) {
            abort(404);
        }

        return $row;
    }

    private function validUnit(Complex $complex, mixed $unitId): ?int
    {
        if ($unitId === null) {
            return null;
        }
        if (! Unit::query()->where('complex_id', $complex->id)->whereKey($unitId)->exists()) {
            throw ValidationException::withMessages(['unit_id' => 'واحدِ همین مجتمع را انتخاب کنید.']);
        }

        return (int) $unitId;
    }

    /**
     * طرف‌های تازه: عضوِ فعالِ همین مجتمع، و اگر قرارداد به واحد بسته است، از همان واحد (مدیر ۲۲.۴).
     *
     * @param  list<int>  $ids
     * @return Collection<int, User>
     */
    private function newParties(Complex $complex, array $ids, ?int $unitId): Collection
    {
        $ids = array_values(array_unique($ids));
        $parties = $this->desk->members($complex, $ids);
        if ($parties->count() !== count($ids)) {
            throw ValidationException::withMessages(['party_ids' => 'طرفِ قرارداد باید عضوِ فعالِ همین مجتمع باشد.']);
        }
        if ($unitId !== null && $ids !== []) {
            $inUnit = DB::table('unit_user')->where('complex_id', $complex->id)->where('unit_id', $unitId)->where('is_current', true)->whereIn('user_id', $ids)->distinct()->count('user_id');
            if ($inUnit !== count($ids)) {
                throw ValidationException::withMessages(['party_ids' => 'طرفِ قرارداد باید مالک یا مستأجرِ جاریِ همین واحد باشد.']);
            }
        }

        return $parties;
    }

    /** @param  Collection<int, User>  $parties */
    private function addParties(Contract $contract, Collection $parties, int $complexId): void
    {
        foreach ($parties as $party) {
            $relation = DB::table('unit_user')->where('complex_id', $complexId)->where('user_id', $party->id)->where('is_current', true)
                ->when($contract->unit_id, fn ($q, $unit) => $q->where('unit_id', $unit))->value('relation');
            $contract->parties()->create(['user_id' => $party->id, 'name' => $party->name, 'relation_label' => $relation ? self::relationLabel((string) $relation) : null]);
        }
    }

    private function notifyParties(Complex $complex, Contract $contract, User $actor, string $event, string $title): void
    {
        $users = User::query()->whereIn('id', $contract->parties()->whereNotNull('user_id')->where('user_id', '!=', $actor->id)->pluck('user_id'))->get();
        $this->operations->notify($users, new OperationNotification($complex->id, $event, $title, '/contracts/'.$contract->id));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(array $data): array
    {
        return [
            'title' => $data['title'],
            'category' => $data['category'],
            'counterparty' => $data['counterparty'] ?? null,
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'] ?? null,
            'amount' => $data['amount'] ?? null,
            'payment_period' => $data['payment_period'] ?? null,
            'escalation_terms' => $data['escalation_terms'] ?? null,
            'renewal_terms' => $data['renewal_terms'] ?? null,
            'alert_days' => $data['alert_days'] ?? null,
            'admin_note' => $data['admin_note'] ?? null,
        ];
    }

    private function terms(Contract $c): string
    {
        return Jalali::date($c->starts_on->toDateString()).' تا '.($c->ends_on ? Jalali::date($c->ends_on->toDateString()) : 'نامعین').' · مبلغ '.($c->amount !== null ? Jalali::digits(number_format((float) $c->amount)) : '—');
    }

    private static function relationLabel(string $relation): string
    {
        return $relation === 'owner' ? 'مالک' : 'مستأجر';
    }

    /** @return array<string, mixed> */
    private function summary(Contract $c): array
    {
        $today = ServiceSchedule::today()->toDateString();
        $ends = $c->ends_on?->toDateString();

        return [
            'id' => $c->id,
            'title' => $c->title,
            'categoryLabel' => $c->category->label(),
            'status' => $c->status,
            'statusLabel' => Contract::statusLabel($c->status),
            'statusColor' => Contract::statusColor($c->status),
            'pastEndDate' => $c->status === Contract::ACTIVE && $ends !== null && $ends < $today,
            'counterparty' => $c->counterparty,
            'startsOn' => Jalali::date($c->starts_on->toDateString()),
            'endsOn' => $ends ? Jalali::date($ends) : null,
            'unitLabel' => $c->unit ? 'واحد '.$c->unit->unit_number : null,
            'isPrivate' => $c->is_private,
            'visibilityLabel' => $c->is_private ? 'فقط طرفین' : Contract::visibilityLabel($c->visibility),
            'version' => $c->current_version,
        ];
    }
}
