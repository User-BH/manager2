<?php

namespace App\Services\Operations;

use App\Enums\CaseKind;
use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\Complex;
use App\Models\Incident;
use App\Models\IncidentMessage;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\OperationNotification;
use App\Services\Account\ComplexMembers;
use App\Support\Jalali;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * خسارت، حادثه و شکایت (۱۴/۶، ۱۶/۱۰؛ سندهای مدیر و واحد، «ثبت خسارات و حوادث» و «ثبت شکایات»).
 *
 * دو راه برای ساختن هست: عضو ثبت می‌کند و با مدیر گفت‌وگو دارد، یا مدیر برای همه، چند واحد یا چند نفر می‌فرستد. مرزِ دیدن در
 * خودِ کوئری است (`visible`)؛ فهرست، جزئیات، گفت‌وگو و پیوست همه از همان می‌گذرند. نوع همیشه در کوئری است: کسی که فقط مجوزِ
 * «خسارات» دارد با شناسه‌ی یک شکایت به آن نمی‌رسد.
 */
final class CaseDesk
{
    public function __construct(private readonly OperationsDesk $desk) {}

    public function canManage(CaseKind $kind, Complex $complex, User $user): bool
    {
        return $this->desk->canManage($complex, $user, $kind->permission());
    }

    /**
     * 🔴 مرزِ دیدن: ثبت‌کننده و مسئولِ پیگیری همیشه می‌بینند؛ بقیه طبقِ سیاستِ همان رکورد.
     *
     * @param  bool  $asMember  همان که این حساب بی مجوزِ مدیریت می‌دید: کارتِ «ثبت…» ِ مدیرِ فرعی فقط مالِ خودش است
     * @return Builder<Incident>
     */
    public function visible(CaseKind $kind, Complex $complex, User $user, bool $asMember = false): Builder
    {
        $query = Incident::query()->where('incidents.complex_id', $complex->id)->where('incidents.kind', $kind);

        if (! $asMember && $this->canManage($kind, $complex, $user)) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $w) => $w->where('reporter_id', $user->id)->when($asMember, fn (Builder $o) => $o->where('from_manager', false)))
            ->orWhereHas('assignees', fn (Builder $a) => $a->where('users.id', $user->id))
            ->orWhere('visibility', Incident::ALL)
            ->orWhere(fn (Builder $w) => $w->where('visibility', Incident::PEOPLE)->whereHas('people', fn (Builder $p) => $p->where('users.id', $user->id)))
            ->orWhere(fn (Builder $w) => $w->where('visibility', Incident::UNITS)->whereHas('visibleUnits', fn (Builder $u) => $u->whereIn('units.id', $this->unitsOf($complex, $user)))));
    }

    /**
     * ثبت با عضو یا مدیر؛ تا مدیر سیاستِ نمایش را تعیین کند فقط مدیران و ثبت‌کننده می‌بینند.
     *
     * @param  array<string, mixed>  $data
     */
    public function file(CaseKind $kind, Complex $complex, User $user, array $data): Incident
    {
        $case = DB::transaction(function () use ($kind, $complex, $user, $data): Incident {
            $case = $this->create($kind, $complex, $user, $data, Incident::MANAGERS, false);
            $this->desk->log($complex, 'incident', $case->id, $user, 'ثبت '.$kind->noun(), null, true);

            return $case;
        });
        $this->desk->notify(
            $this->desk->managers($complex, $kind->permission())->reject(fn (User $m) => $m->id === $user->id),
            new OperationNotification($complex->id, $kind->value, $kind->noun().' جدید: '.$case->title, $kind->path().'/'.$case->id),
        );

        return $case;
    }

    /**
     * آنچه مدیر می‌فرستد: به همه، چند واحد یا چند نفر.
     *
     * @param  array<string, mixed>  $data
     */
    public function send(CaseKind $kind, Complex $complex, User $manager, array $data): Incident
    {
        $units = $data['visibility'] === Incident::UNITS ? Audience::units($complex, $data['unit_ids'] ?? []) : [];
        $people = $data['visibility'] === Incident::PEOPLE ? Audience::people($complex, $data['user_ids'] ?? []) : [];

        $case = DB::transaction(function () use ($kind, $complex, $manager, $data, $units, $people): Incident {
            $case = $this->create($kind, $complex, $manager, $data, $data['visibility'], true);
            $case->visibleUnits()->sync($units);
            $case->people()->sync($people);
            $this->desk->log($complex, 'incident', $case->id, $manager, 'ارسال '.$kind->noun().' به '.Incident::visibilityLabel($data['visibility']), null, true);
            $this->assign($kind, $complex, $manager, $case, $data['assignee_ids'] ?? []);

            return $case;
        });

        $this->desk->notify($this->recipients($complex, $case)->reject(fn (User $u) => $u->id === $manager->id), new OperationNotification($complex->id, $kind->value.'_sent', $kind->noun().' از مدیریت: '.$case->title, $kind->path().'/'.$case->id));

        return $case;
    }

    /**
     * رسیدگیِ مدیر — هر تغییر با انجام‌دهنده و زمان در تاریخچه.
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(CaseKind $kind, Complex $complex, User $user, Incident $case, array $data): void
    {
        $publicNote = $data['public_note'] ?? null;

        DB::transaction(function () use ($kind, $complex, $case, $data, $user, $publicNote): void {
            if (isset($data['status']) && $data['status'] !== $case->status->value) {
                $to = IncidentStatus::from($data['status']);
                $this->desk->log($complex, 'incident', $case->id, $user, 'وضعیت: '.$case->status->label().' ← '.$to->label(), $publicNote, true);
                $case->status = $to;
                $case->resolved_at = $to === IncidentStatus::Resolved ? now() : null;
            } elseif ($publicNote !== null) {
                $this->desk->log($complex, 'incident', $case->id, $user, 'توضیح مدیر', $publicNote, true);
            }

            if (($data['visibility'] ?? null) !== null) {
                // گیرندگانِ چیزی که فرستاده شده تاریخ است؛ عوض‌کردنش یعنی پیامی را از صندوقِ کسی برداشتن
                if ($case->from_manager) {
                    throw ValidationException::withMessages(['visibility' => 'گیرندگان آنچه فرستاده‌اید تغییر نمی‌کنند؛ مورد جدید بفرستید.']);
                }
                $case->visibleUnits()->sync($data['visibility'] === Incident::UNITS ? Audience::units($complex, $data['unit_ids'] ?? []) : []);
                $case->people()->sync($data['visibility'] === Incident::PEOPLE ? Audience::people($complex, $data['user_ids'] ?? []) : []);
                if ($data['visibility'] !== $case->visibility) {
                    $this->desk->log($complex, 'incident', $case->id, $user, 'نمایش: '.Incident::visibilityLabel($data['visibility']));
                }
                $case->visibility = $data['visibility'];
            }

            if (array_key_exists('assignee_ids', $data)) {
                $this->assign($kind, $complex, $user, $case, $data['assignee_ids'] ?? []);
            }

            if (array_key_exists('admin_note', $data) && $data['admin_note'] !== $case->admin_note) {
                $this->desk->log($complex, 'incident', $case->id, $user, 'ویرایش یادداشت مدیر');
                $case->admin_note = $data['admin_note'];
            }

            if (array_key_exists('cost', $data) && (float) $data['cost'] !== (float) $case->cost) {
                $this->desk->log($complex, 'incident', $case->id, $user, $data['cost'] === null ? 'برداشتن هزینه' : 'هزینه: '.Jalali::money((float) $data['cost']).' '.$complex->currencyLabel());
                $case->cost = $data['cost'];
            }

            $case->save();
        });

        if ($case->wasChanged('status') && $case->reporter !== null && $case->reporter_id !== $user->id) {
            $this->desk->notify([$case->reporter], new OperationNotification($complex->id, $kind->value.'_status', $kind->noun().' «'.$case->status->label().'» شد: '.$case->title, $kind->path().'/'.$case->id));
        }
    }

    /**
     * یک پیام در گفت‌وگو. مدیر به ثبت‌کننده یا به گیرنده‌ای که نوشته پاسخ می‌دهد؛ عضو فقط در گفت‌وگوی خودش می‌نویسد.
     *
     * @param  array{body?: string|null, tags?: list<string>|null, member_id?: int|null}  $data
     */
    public function write(CaseKind $kind, Complex $complex, User $user, Incident $case, array $data): IncidentMessage
    {
        $byManager = $this->canManage($kind, $complex, $user) && $case->reporter_id !== $user->id;
        // مدیری که خودش فرستنده است پاسخِ گیرنده‌ها را می‌دهد، پس او هم مدیر است
        $byManager = $byManager || ($case->from_manager && $this->canManage($kind, $complex, $user));

        if ($byManager) {
            $memberId = $case->from_manager ? (int) ($data['member_id'] ?? 0) : $case->reporter_id;
            $known = $case->from_manager ? $case->messages()->where('member_id', $memberId)->where('by_manager', false)->exists() : $memberId !== null;
            if (! $known) {
                throw ValidationException::withMessages(['member_id' => 'پاسخ برای کسی است که در این مورد نوشته باشد.']);
            }
        } else {
            // دیدنِ موردِ منتشرشده‌ی دیگران حقِ نوشتن نمی‌دهد
            if ($case->reporter_id !== $user->id && ! $case->from_manager) {
                throw new DomainException('فقط ثبت‌کننده و مدیران در این گفت‌وگو می‌نویسند.', 'case.not_participant', 403);
            }
            $memberId = $user->id;
        }

        $message = new IncidentMessage;
        $message->forceFill([
            'incident_id' => $case->id, 'member_id' => $memberId, 'author_id' => $user->id, 'by_manager' => $byManager,
            'body' => $data['body'] ?? null, 'tags' => ($byManager ? $data['tags'] ?? null : null) ?: null,
        ])->save();

        $receivers = $byManager
            ? User::query()->whereKey($memberId)->get()
            : $this->desk->managers($complex, $kind->permission())->reject(fn (User $m) => $m->id === $user->id);
        $this->desk->notify($receivers, new OperationNotification($complex->id, $kind->value.'_message', ($byManager ? 'پاسخ مدیریت: ' : 'پیام جدید درباره‌ی ').$case->title, $kind->path().'/'.$case->id));

        return $message;
    }

    /** @return Collection<int, User> کسانی که آنچه مدیر فرستاده به دستشان می‌رسد */
    private function recipients(Complex $complex, Incident $case): Collection
    {
        $members = ComplexMembers::query($complex->id, [UserRole::Owner, UserRole::Tenant])->where('users.is_active', true);

        return match ($case->visibility) {
            Incident::PEOPLE => $members->whereIn('users.id', $case->people()->pluck('users.id'))->get(),
            Incident::UNITS => $members->whereIn('users.id', DB::table('unit_user')->where('complex_id', $complex->id)->where('is_current', true)
                ->whereIn('unit_id', $case->visibleUnits()->pluck('units.id'))->select('user_id'))->get(),
            default => $members->get(),
        };
    }

    /** @param  array<string, mixed>  $data */
    private function create(CaseKind $kind, Complex $complex, User $user, array $data, string $visibility, bool $fromManager): Incident
    {
        $case = new Incident([
            'reporter_id' => $user->id, 'title' => $data['title'], 'category' => $data['category'],
            'description' => $data['description'], 'occurred_on' => $data['occurred_on'], 'location' => $data['location'] ?? null,
            'severity' => $data['severity'] ?? IncidentSeverity::Normal->value,
        ]);
        $case->forceFill(['complex_id' => $complex->id, 'kind' => $kind, 'from_manager' => $fromManager, 'status' => IncidentStatus::Registered, 'visibility' => $visibility])->save();
        if (($data['related_unit_ids'] ?? []) !== []) {
            $case->units()->sync(Audience::units($complex, $data['related_unit_ids'], 'related_unit_ids'));
        }

        return $case;
    }

    /**
     * مسئولانِ پیگیری: یک یا چند نفر از همه‌ی کاربرانِ مجتمع؛ فهرستِ خالی یعنی بدون مسئول. فقط مسئولِ تازه خبر می‌گیرد.
     *
     * @param  array<int, mixed>  $ids
     */
    private function assign(CaseKind $kind, Complex $complex, User $by, Incident $case, array $ids): void
    {
        $changes = $case->assignees()->sync($ids === [] ? [] : Audience::people($complex, $ids, 'assignee_ids'));
        if ($changes['attached'] === [] && $changes['detached'] === []) {
            return;
        }

        $people = $case->assignees()->orderBy('users.name')->get();
        $this->desk->log($complex, 'incident', $case->id, $by, 'مسئول پیگیری: '.($people->isEmpty() ? 'بدون مسئول' : $people->pluck('name')->implode('، ')));
        $added = $people->whereIn('id', $changes['attached'])->where('id', '!=', $by->id);
        DB::afterCommit(fn () => $this->desk->notify($added, new OperationNotification($complex->id, $kind->value.'_assigned', 'مسئول پیگیری '.$kind->noun().' شدید: '.$case->title, $kind->path().'/'.$case->id)));
    }

    /** @return list<int> واحدهای فعلیِ این حساب در این مجتمع */
    public function unitsOf(Complex $complex, User $user): array
    {
        return array_map('intval', DB::table('unit_user')->where('user_id', $user->id)->where('complex_id', $complex->id)->where('is_current', true)->pluck('unit_id')->all());
    }

    /** @return list<array{value: int, label: string}> «واحدهای انتخابی» ِ فرم: همه‌ی واحدهای مجتمع، فقط با شماره («جزئیات ۵»، بندِ ۱۰) */
    public function unitOptions(Complex $complex): array
    {
        return array_values(Unit::query()->where('complex_id', $complex->id)
            ->orderByRaw('unit_number + 0, length(unit_number), unit_number')->limit(500)->get(['id', 'unit_number'])
            ->map(fn (Unit $u) => ['value' => $u->id, 'label' => 'واحد '.$u->unit_number])->all());
    }
}
