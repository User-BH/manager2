<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmMeetingMinuteRequest;
use App\Http\Requests\DocumentAttachmentRequest;
use App\Http\Requests\SaveMeetingMinuteRequest;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\DocumentAttachment;
use App\Models\MeetingMinute;
use App\Models\MeetingMinuteConfirmation;
use App\Models\MeetingMinuteSigner;
use App\Models\MeetingMinuteVersion;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\OperationNotification;
use App\Services\Account\ComplexMembers;
use App\Services\Auth\OtpService;
use App\Services\Documents\DocumentDesk;
use App\Services\Operations\OperationsDesk;
use App\Support\Audit;
use App\Support\Jalali;
use App\Support\Uploads;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * صورت‌جلسات (۱۴/۷؛ سندِ مدیر ۲۱، سندِ واحد ۷۸–۸۳). دیدن از `DocumentDesk::visibleMinutes`؛ نوشتن با «مدیریتِ اسناد» و پلنِ پیشرفته.
 * پس از انتشار هر ویرایش نسخه‌ی تازه است و تأییدِ نسخه‌ی قبلی سرِ جایش می‌ماند. تأیید «تأییدِ داخلی» با کدِ پیامکی است، نه امضای
 * الکترونیکیِ قانونی (تصمیمِ د-۷). با پایانِ پلن، دیدن و دانلود می‌ماند و فقط نوشتن بسته است.
 */
class MeetingMinuteController extends Controller
{
    private const CONFIRM_NOTICE = 'تأییدِ داخلی، نه امضای الکترونیکیِ قانونی';

    public function __construct(private readonly DocumentDesk $desk, private readonly OperationsDesk $operations, private readonly OtpService $otp) {}

    public function index(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $page = $this->desk->visibleMinutes($complex, $user)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('held_on')->latest('id')->paginate(20);
        $pending = MeetingMinuteSigner::query()->where('user_id', $user->id)->whereIn('meeting_minute_id', collect($page->items())->pluck('id'))->pluck('meeting_minute_id');

        return response()->json([
            'data' => collect($page->items())->map(fn (MeetingMinute $m) => [
                'id' => $m->id,
                'title' => $m->title,
                'heldOn' => Jalali::date($m->held_on->toDateString()),
                'status' => $m->status,
                'statusLabel' => MeetingMinute::statusLabel($m->status),
                'statusColor' => MeetingMinute::statusColor($m->status),
                'visibilityLabel' => MeetingMinute::visibilityLabel($m->visibility),
                'version' => $m->current_version,
                'needsMyConfirmation' => $m->status === MeetingMinute::PUBLISHED && $pending->contains($m->id) && ! $this->hasConfirmed($m, $user),
            ])->values(),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
            'can' => ['manage' => $this->desk->canManage($complex, $user)],
        ]);
    }

    /** گزینه‌های فرم برای مدیر */
    public function options(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();

        return response()->json([
            'units' => Unit::query()->where('complex_id', $complex->id)->orderByRaw('length(unit_number), unit_number')->limit(500)->get(['id', 'unit_number'])
                ->map(fn (Unit $u) => ['value' => $u->id, 'label' => 'واحد '.$u->unit_number])->values(),
            'members' => ComplexMembers::query($complex->id, ComplexMembership::ROLES)->where('users.is_active', true)->orderBy('users.name')->limit(500)->get()
                ->map(fn (User $m) => ['value' => $m->id, 'label' => $m->name])->values(),
            'polls' => $this->desk->closedPollOptions($request->user(), $complex),
        ]);
    }

    public function show(Request $request, int $minute): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $row = $this->desk->visibleMinutes($complex, $user)->with(['signers', 'visibleUnits:units.id'])->findOrFail($minute);
        $manage = $this->desk->canManage($complex, $user);
        $isSigner = $row->signers->contains('user_id', $user->id);

        // نسخه‌های پیشین فقط برای مدیر و تأییدکننده؛ بقیه همان نسخه‌ی جاری (واحد ۸۳)
        $versions = $row->versions()->with(['confirmations', 'author:id,name'])
            ->when(! $manage && ! $isSigner, fn ($q) => $q->where('number', $row->current_version))->get();

        return response()->json([
            'minute' => [
                'id' => $row->id,
                'title' => $row->title,
                'status' => $row->status,
                'statusLabel' => MeetingMinute::statusLabel($row->status),
                'statusColor' => MeetingMinute::statusColor($row->status),
                'visibilityLabel' => MeetingMinute::visibilityLabel($row->visibility),
                'currentVersion' => $row->current_version,
                'confirmNotice' => self::CONFIRM_NOTICE,
                'signers' => $row->signers->map(fn (MeetingMinuteSigner $s) => $s->name)->values(),
                'canConfirm' => $row->status === MeetingMinute::PUBLISHED && $isSigner && ! $this->hasConfirmed($row, $user),
                'poll' => $this->desk->pollResult($row, $user),
                'attachments' => $this->desk->attachmentsFor(DocumentAttachment::MINUTE, $row->id, '/api/v1/meeting-minutes/'.$row->id, $manage, $manage),
                ...($manage ? [
                    'visibility' => $row->visibility,
                    'unitIds' => $row->visibleUnits->pluck('id')->values(),
                    'signerIds' => $row->signers->pluck('user_id')->filter()->values(),
                    'messagePollId' => $row->message_poll_id,
                ] : []),
            ],
            'versions' => $versions->map(fn (MeetingMinuteVersion $v) => [
                'number' => $v->number,
                'isCurrent' => $v->number === $row->current_version,
                'title' => $v->title,
                'heldOn' => Jalali::date($v->held_on->toDateString()),
                'heldOnIso' => $v->held_on->toDateString(),
                'location' => $v->location,
                'attendees' => $v->attendees,
                'agenda' => $v->agenda,
                'summary' => $v->summary,
                'body' => $v->body,
                'decisions' => $v->decisions,
                'changeNote' => $v->change_note,
                'createdAt' => $v->created_at ? Jalali::dateTime($v->created_at) : null,
                'author' => $manage ? $v->author?->name : null,
                'fileUrl' => $v->file_path ? '/api/v1/meeting-minutes/'.$row->id.'/versions/'.$v->number.'/file' : null,
                'fileName' => $v->file_name,
                'confirmations' => $v->confirmations->map(fn (MeetingMinuteConfirmation $c) => ['name' => $c->name, 'at' => Jalali::dateTime($c->confirmed_at)])->values(),
            ])->values(),
            'history' => $this->operations->history('minute', $row->id, $manage),
            'can' => ['manage' => $manage],
        ]);
    }

    public function store(SaveMeetingMinuteRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $data = $request->validated();
        $audience = $this->audience($complex, $user, $data);
        $file = $request->file('final_file');

        $save = fn (?string $path): MeetingMinute => DB::transaction(function () use ($complex, $user, $data, $audience, $file, $path): MeetingMinute {
            $minute = new MeetingMinute(['title' => $data['title'], 'held_on' => $data['held_on']]);
            $minute->forceFill(['complex_id' => $complex->id, 'status' => MeetingMinute::DRAFT, 'visibility' => $data['visibility'], 'message_poll_id' => $audience['poll'], 'created_by' => $user->id])->save();
            $minute->visibleUnits()->sync($audience['units']);
            $this->syncSigners($minute, $audience['signers']);
            $minute->versions()->create([...$this->content($data), 'number' => 1, 'file_path' => $path, 'file_name' => $file ? Uploads::safeOriginalName($file) : null, 'created_by' => $user->id]);
            $this->operations->log($complex, 'minute', $minute->id, $user, 'ثبتِ پیش‌نویس');

            return $minute;
        }, attempts: 3);

        $minute = $file ? Uploads::keepIf($file, DocumentDesk::STORAGE.'/'.$complex->id, $save) : $save(null);
        Audit::log('minute.created', 'ثبتِ صورت‌جلسه', $minute);

        return response()->json(['message' => 'پیش‌نویسِ صورت‌جلسه ثبت شد و هنوز فقط مدیران آن را می‌بینند.', 'id' => $minute->id], 201);
    }

    /** پیش‌نویس همان نسخه را عوض می‌کند؛ پس از انتشار نسخه‌ی تازه با دلیل (مدیر ۲۱.۳) */
    public function update(SaveMeetingMinuteRequest $request, MeetingMinute $minute): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $data = $request->validated();

        if ($minute->status === MeetingMinute::ARCHIVED) {
            throw DomainException::conflict('صورت‌جلسه‌ی بایگانی‌شده تغییر نمی‌کند.', 'minutes.archived');
        }
        if ($minute->status === MeetingMinute::PUBLISHED && blank($data['change_note'] ?? null)) {
            throw ValidationException::withMessages(['change_note' => 'پس از انتشار، دلیلِ تغییر لازم است.']);
        }

        $audience = $this->audience($complex, $user, $data);
        $file = $request->file('final_file');

        $save = fn (?string $path) => DB::transaction(function () use ($complex, $user, $minute, $data, $audience, $file, $path): void {
            $row = MeetingMinute::query()->lockForUpdate()->findOrFail($minute->id);
            $current = $row->versions()->where('number', $row->current_version)->firstOrFail();
            $fileFields = $path !== null ? ['file_path' => $path, 'file_name' => Uploads::safeOriginalName($file)] : ['file_path' => $current->file_path, 'file_name' => $current->file_name];

            if ($row->status === MeetingMinute::DRAFT) {
                $current->update([...$this->content($data), ...$fileFields]);
                $this->operations->log($complex, 'minute', $row->id, $user, 'ویرایشِ پیش‌نویس');
            } else {
                $number = $row->current_version + 1;
                $row->versions()->create([...$this->content($data), ...$fileFields, 'number' => $number, 'created_by' => $user->id]);
                $row->forceFill(['current_version' => $number]);
                $this->operations->log($complex, 'minute', $row->id, $user, 'نسخه‌ی '.Jalali::digits((string) $number), $data['change_note'] ?? null, true);
            }

            if ($row->visibility !== $data['visibility']) {
                $this->operations->log($complex, 'minute', $row->id, $user, 'نمایش: '.MeetingMinute::visibilityLabel($data['visibility']));
            }
            $row->forceFill(['title' => $data['title'], 'held_on' => $data['held_on'], 'visibility' => $data['visibility'], 'message_poll_id' => $audience['poll']])->save();
            $row->visibleUnits()->sync($audience['units']);
            $this->syncSigners($row, $audience['signers']);
        }, attempts: 3);

        $file ? Uploads::keepIf($file, DocumentDesk::STORAGE.'/'.$complex->id, $save) : $save(null);
        Audit::log('minute.updated', 'ویرایشِ صورت‌جلسه', $minute);

        $fresh = $minute->fresh();
        if ($minute->status === MeetingMinute::PUBLISHED && $fresh !== null) {
            $this->operations->notify($fresh->signers()->with('user')->get()->pluck('user')->filter()->reject(fn (User $u) => $u->id === $user->id), new OperationNotification($complex->id, 'minute_version', 'نسخه‌ی تازه‌ی صورت‌جلسه: '.$fresh->title, '/minutes/'.$fresh->id));
        }

        return response()->json(['message' => $minute->status === MeetingMinute::PUBLISHED ? 'نسخه‌ی تازه ثبت شد؛ نسخه‌ی قبلی و تأییدهایش می‌مانند.' : 'پیش‌نویس به‌روز شد.']);
    }

    public function publish(Request $request, MeetingMinute $minute): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();

        DB::transaction(function () use ($complex, $user, $minute): void {
            $row = MeetingMinute::query()->lockForUpdate()->findOrFail($minute->id);
            if ($row->status !== MeetingMinute::DRAFT) {
                throw DomainException::conflict('این صورت‌جلسه پیش‌تر منتشر شده است.', 'minutes.published');
            }
            $row->forceFill(['status' => MeetingMinute::PUBLISHED, 'published_at' => now()])->save();
            $this->operations->log($complex, 'minute', $row->id, $user, 'انتشار', null, true);
        }, attempts: 3);

        Audit::log('minute.published', 'انتشارِ صورت‌جلسه', $minute);
        $this->operations->notify($this->audienceUsers($complex, $minute->fresh() ?? $minute)->reject(fn (User $u) => $u->id === $user->id), new OperationNotification($complex->id, 'minute', 'صورت‌جلسه‌ی تازه: '.$minute->title, '/minutes/'.$minute->id));

        return response()->json(['message' => 'صورت‌جلسه منتشر شد و مخاطبان خبردار شدند.']);
    }

    /** بایگانی، نه حذف (مدیر ۲۱.۳) */
    public function archive(Request $request, MeetingMinute $minute): JsonResponse
    {
        if ($minute->status !== MeetingMinute::PUBLISHED) {
            throw DomainException::conflict('فقط صورت‌جلسه‌ی منتشرشده بایگانی می‌شود.', 'minutes.not_published');
        }
        $minute->forceFill(['status' => MeetingMinute::ARCHIVED, 'archived_at' => now()])->save();
        $this->operations->log($this->requireComplex(), 'minute', $minute->id, $request->user(), 'بایگانی', null, true);
        Audit::log('minute.archived', 'بایگانیِ صورت‌جلسه', $minute);

        return response()->json(['message' => 'صورت‌جلسه بایگانی شد و سابقه‌اش می‌ماند.']);
    }

    /** کد برای تأییدکننده‌ی همین سند؛ دیگران همان «نیست» */
    public function confirmationCode(Request $request, int $minute): JsonResponse
    {
        $row = $this->signable($request->user(), $minute);
        $result = $this->otp->request((string) $request->user()->phone);

        if (! $result['ok']) {
            throw ValidationException::withMessages(['code' => $result['error'] ?? 'ارسالِ کد ناموفق بود.']);
        }

        return response()->json(array_filter([
            'message' => 'کدِ تأییدِ نسخه‌ی '.Jalali::digits((string) $row->current_version).' پیامک شد.',
            'dev_code' => $result['dev_code'],
        ]));
    }

    /**
     * تأیید به نسخه‌ای می‌چسبد که کاربر دیده: اگر میانِ راه نسخه‌ی تازه آمده، ۴۰۹ (واحد ۸۱). یکتاییِ ردیف تأییدِ دوباره را بی‌اثر می‌کند.
     */
    public function confirm(ConfirmMeetingMinuteRequest $request, int $minute): JsonResponse
    {
        $user = $request->user();
        $row = $this->signable($user, $minute);
        $data = $request->validated();

        if ((int) $data['version'] !== $row->current_version) {
            throw DomainException::conflict('نسخه‌ی تازه‌ای منتشر شده؛ آن را بخوانید و دوباره تأیید کنید.', 'minutes.stale_version');
        }
        if (! $this->otp->verify((string) $user->phone, (string) $data['code'])) {
            throw DomainException::invalid('کدِ تأیید نادرست یا منقضی است.', 'minutes.confirm_code', ['code' => ['کدِ تأیید نادرست یا منقضی است.']]);
        }

        $complex = $this->requireComplex();
        DB::transaction(function () use ($complex, $row, $user, $data, $request): void {
            $locked = MeetingMinute::query()->lockForUpdate()->findOrFail($row->id);
            if ($locked->status !== MeetingMinute::PUBLISHED || $locked->current_version !== (int) $data['version']) {
                throw DomainException::conflict('نسخه‌ی تازه‌ای منتشر شده؛ آن را بخوانید و دوباره تأیید کنید.', 'minutes.stale_version');
            }
            $version = $locked->versions()->where('number', $locked->current_version)->firstOrFail();
            try {
                $version->confirmations()->create(['user_id' => $user->id, 'name' => $user->name, 'ip_address' => $request->ip(), 'confirmed_at' => now()]);
            } catch (UniqueConstraintViolationException) {
                return;
            }
            $this->operations->log($complex, 'minute', $locked->id, $user, 'تأییدِ نسخه‌ی '.Jalali::digits((string) $version->number), self::CONFIRM_NOTICE, true);
        }, attempts: 3);

        Audit::log('minute.confirmed', 'تأییدِ صورت‌جلسه', $row, ['version' => (int) $data['version']]);

        return response()->json(['message' => 'تأییدِ شما برای همین نسخه ثبت شد. این تأییدِ داخلی است، نه امضای الکترونیکیِ قانونی.']);
    }

    public function versionFile(Request $request, int $minute, int $number): Response
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $row = $this->desk->visibleMinutes($complex, $user)->findOrFail($minute);
        $seesOld = $this->desk->canManage($complex, $user) || $row->signers()->where('user_id', $user->id)->exists();
        $version = $row->versions()->where('number', $number)
            ->when(! $seesOld, fn ($q) => $q->where('number', $row->current_version))
            ->whereNotNull('file_path')->firstOrFail();

        return Uploads::serveAttachment((string) $version->file_path, 'image', $version->file_name);
    }

    public function addAttachment(DocumentAttachmentRequest $request, MeetingMinute $minute): JsonResponse
    {
        $complex = $this->requireComplex();
        $this->desk->attach($complex, DocumentAttachment::MINUTE, $minute->id, $request->file('attachment'), $request->boolean('restricted'), $request->user());
        $this->operations->log($complex, 'minute', $minute->id, $request->user(), 'افزودنِ پیوست', null, ! $request->boolean('restricted'));

        return response()->json(['message' => 'پیوست اضافه شد.'], 201);
    }

    /** پنهان از نمایش؛ فایل و ردش می‌مانند (واحد ۸۲) */
    public function hideAttachment(Request $request, MeetingMinute $minute, int $attachment): JsonResponse
    {
        $item = DocumentAttachment::query()->where('subject_type', DocumentAttachment::MINUTE)->where('subject_id', $minute->id)->whereKey($attachment)->firstOrFail();
        $item->forceFill(['hidden_at' => now(), 'hidden_by' => $request->user()->id])->save();
        $this->operations->log($this->requireComplex(), 'minute', $minute->id, $request->user(), 'پنهان‌کردنِ پیوست «'.$item->attachment_name.'»');

        return response()->json(['message' => 'پیوست از نمایش برداشته شد؛ سابقه‌اش می‌ماند.']);
    }

    public function attachment(Request $request, int $minute, int $attachment): Response
    {
        $complex = $this->requireComplex();
        $row = $this->desk->visibleMinutes($complex, $request->user())->findOrFail($minute);
        $manage = $this->desk->canManage($complex, $request->user());
        $item = DocumentAttachment::query()->where('subject_type', DocumentAttachment::MINUTE)->where('subject_id', $row->id)->whereKey($attachment)
            ->when(! $manage, fn ($q) => $q->where('is_restricted', false)->whereNull('hidden_at'))->firstOrFail();

        return Uploads::serveAttachment($item->attachment_path, 'image', $item->attachment_name);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{units: list<int>, signers: Collection<int, User>, poll: int|null}
     */
    private function audience(Complex $complex, User $user, array $data): array
    {
        $units = $data['visibility'] === MeetingMinute::UNITS ? Unit::query()->where('complex_id', $complex->id)->whereIn('id', $data['unit_ids'] ?? [])->pluck('id')->all() : [];
        if ($data['visibility'] === MeetingMinute::UNITS && $units === []) {
            throw ValidationException::withMessages(['unit_ids' => 'دستِ کم یک واحد انتخاب کنید.']);
        }

        $ids = array_values(array_unique(array_map('intval', $data['signer_ids'] ?? [])));
        $signers = $this->desk->members($complex, $ids);
        if ($signers->count() !== count($ids)) {
            throw ValidationException::withMessages(['signer_ids' => 'تأییدکننده باید عضوِ فعالِ همین مجتمع باشد.']);
        }

        $poll = isset($data['message_poll_id']) ? $this->desk->closedPoll((int) $data['message_poll_id'], $user, $complex)->id : null;

        return ['units' => array_values($units), 'signers' => $signers, 'poll' => $poll];
    }

    /**
     * فهرستِ جاریِ تأییدکنندگان؛ تأییدی که پیش‌تر ثبت شده روی نسخه‌اش می‌ماند.
     *
     * @param  Collection<int, User>  $signers
     */
    private function syncSigners(MeetingMinute $minute, $signers): void
    {
        MeetingMinuteSigner::query()->where('meeting_minute_id', $minute->id)->whereNotIn('user_id', $signers->pluck('id')->all())->delete();
        foreach ($signers as $signer) {
            MeetingMinuteSigner::query()->firstOrCreate(['meeting_minute_id' => $minute->id, 'user_id' => $signer->id], ['name' => $signer->name]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function content(array $data): array
    {
        return [
            'title' => $data['title'],
            'held_on' => $data['held_on'],
            'location' => $data['location'] ?? null,
            'attendees' => $data['attendees'] ?? null,
            'agenda' => $data['agenda'] ?? null,
            'summary' => $data['summary'] ?? null,
            'body' => $data['body'],
            'decisions' => $data['decisions'] ?? null,
            'change_note' => $data['change_note'] ?? null,
        ];
    }

    private function signable(User $user, int $minute): MeetingMinute
    {
        $complex = $this->requireComplex();

        return $this->desk->visibleMinutes($complex, $user)->where('status', MeetingMinute::PUBLISHED)
            ->whereHas('signers', fn ($q) => $q->where('user_id', $user->id))->findOrFail($minute);
    }

    private function hasConfirmed(MeetingMinute $minute, User $user): bool
    {
        return MeetingMinuteConfirmation::query()->where('user_id', $user->id)
            ->whereIn('meeting_minute_version_id', MeetingMinuteVersion::query()->where('meeting_minute_id', $minute->id)->where('number', $minute->current_version)->select('id'))->exists();
    }

    /** @return Collection<int, User> مخاطبان و تأییدکنندگان */
    private function audienceUsers(Complex $complex, MeetingMinute $minute): Collection
    {
        $query = ComplexMembers::query($complex->id, ComplexMembership::ROLES)->where('users.is_active', true);
        $signerIds = $minute->signers()->pluck('user_id')->filter()->all();

        if ($minute->visibility === MeetingMinute::ALL) {
            return collect($query->get()->all());
        }

        $unitUsers = $minute->visibility === MeetingMinute::UNITS
            ? DB::table('unit_user')->where('complex_id', $complex->id)->where('is_current', true)->whereIn('unit_id', $minute->visibleUnits()->pluck('units.id'))->pluck('user_id')->all()
            : [];

        return collect($query->whereIn('users.id', [...$signerIds, ...$unitUsers])->get()->all());
    }
}
