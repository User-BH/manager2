<?php

namespace App\Services\Operations;

use App\Enums\ManagerPermission;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\Complex;
use App\Models\ComplexGuard;
use App\Models\Expense;
use App\Models\GuardShift;
use App\Models\Incident;
use App\Models\OperationEvent;
use App\Models\User;
use App\Notifications\OperationNotification;
use App\Services\Account\ComplexMembers;
use App\Services\Account\ManagerAuthority;
use App\Support\Jalali;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * قاعده‌های مشترکِ عملیاتِ مجتمع (۱۴/۶): مجوزِ بیننده، تاریخچه، گیرندگان و اعلان، برنامه‌ریزیِ شیفت و دیدنِ حادثه.
 */
final class OperationsDesk
{
    public function __construct(private readonly ManagerAuthority $authority) {}

    /** سوپر ادمین، مدیرِ اصلی، یا مدیرِ فرعیِ دارای یکی از همین مجوزها (سرویس، نگهبانی یا حادثه؛ ۱۶/۱) */
    public function canManage(Complex $complex, User $user, ManagerPermission ...$any): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }
        if ($user->role !== UserRole::ComplexAdmin) {
            return false;
        }

        $granted = $this->authority->permissionsOf($user, $complex->id);

        return collect($any)->contains(fn (ManagerPermission $p) => in_array($p->value, $granted, true));
    }

    public function log(Complex $complex, string $type, int $id, ?User $actor, string $summary, ?string $note = null, bool $public = false): void
    {
        $event = new OperationEvent(['subject_type' => $type, 'subject_id' => $id, 'actor_id' => $actor?->id, 'summary' => $summary, 'note' => $note, 'is_public' => $public]);
        $event->forceFill(['complex_id' => $complex->id])->save();
    }

    /** @return list<array{at: string|null, summary: string, note: string|null, actor: string|null}> */
    public function history(string $type, int $id, bool $includeInternal): array
    {
        return OperationEvent::query()->where('subject_type', $type)->where('subject_id', $id)
            ->when(! $includeInternal, fn ($q) => $q->where('is_public', true))
            ->with('actor:id,name')->orderBy('id')->get()
            ->map(fn (OperationEvent $e) => [
                'at' => $e->created_at ? Jalali::dateTime($e->created_at) : null,
                'summary' => $e->summary,
                'note' => $e->note,
                // ساکن نامِ مدیر را نمی‌خواهد؛ مدیر برای پیگیری
                'actor' => $includeInternal ? $e->actor?->name : null,
            ])->values()->all();
    }

    /**
     * مدیرانی که باید خبردار شوند: مدیرِ اصلی، و مدیرِ فرعیِ دارای یکی از همین مجوزها. بی مجوز (کارِ فقط-اصلی، مثلِ
     * قرارداد) فقط مدیرِ اصلی.
     *
     * @return Collection<int, User>
     */
    public function managers(Complex $complex, ManagerPermission ...$any): Collection
    {
        $keys = array_map(fn (ManagerPermission $p) => $p->value, $any);

        return ComplexMembers::query($complex->id, [UserRole::ComplexAdmin])->where('users.is_active', true)->get()
            ->filter(function (User $m) use ($keys): bool {
                if ($m->getAttribute('membership_is_primary')) {
                    return true;
                }
                $stored = json_decode((string) $m->getAttribute('membership_permissions'), true);

                return is_array($stored) && array_intersect($keys, $stored) !== [];
            })->values();
    }

    /** اعلان پس از ثبت؛ شکستش کار را برنمی‌گرداند */
    public function notify(iterable $users, OperationNotification $notification): void
    {
        try {
            Notification::send($users, $notification);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * شیفت‌های یک بازه‌ی تاریخی برای یک نگهبان (مدیر ۱۹.۲): نتیجه‌ی هر روز جدا. زیرِ قفلِ ردیفِ نگهبان، پس دو درخواستِ هم‌زمان
     * تداخل نمی‌سازند؛ اجرای دوباره همان روز «از پیش برنامه دارد» می‌گیرد و شیفتِ تکراری نمی‌سازد.
     *
     * @param  array{from: string, to: string, weekdays?: list<int>|null, start_time: string, end_time: string, post?: string|null, note?: string|null}  $plan
     * @return list<array{date: string, ok: bool, message: string}>
     */
    public function planShifts(Complex $complex, ComplexGuard $guard, User $actor, array $plan): array
    {
        $results = [];
        $weekdays = $plan['weekdays'] ?? null;

        $zone = Jalali::zone();
        for ($day = CarbonImmutable::parse($plan['from'], $zone); $day->lte(CarbonImmutable::parse($plan['to'], $zone)); $day = $day->addDay()) {
            if ($weekdays && ! in_array($day->dayOfWeek, array_map('intval', $weekdays), true)) {
                continue;
            }

            [$start, $end] = $this->window($day, $plan['start_time'], $plan['end_time']);
            $date = $day->toDateString();

            try {
                $results[] = ['date' => $date, ...DB::transaction(function () use ($complex, $guard, $actor, $plan, $start, $end): array {
                    ComplexGuard::query()->whereKey($guard->id)->lockForUpdate()->first();

                    if ($this->overlaps($guard->id, $start, $end)) {
                        return ['ok' => false, 'message' => 'با شیفتِ دیگرِ همین نگهبان تداخل دارد.'];
                    }

                    $shift = new GuardShift(['complex_guard_id' => $guard->id, 'starts_at' => $start, 'ends_at' => $end, 'post' => $plan['post'] ?? null, 'note' => $plan['note'] ?? null, 'created_by' => $actor->id]);
                    $shift->forceFill(['complex_id' => $complex->id, 'status' => GuardShift::SCHEDULED, 'live_key' => GuardShift::liveKey($guard->id, $start)])->save();
                    $this->log($complex, 'shift', $shift->id, $actor, 'ثبتِ شیفت');

                    return ['ok' => true, 'message' => 'ثبت شد.'];
                }, attempts: 3)];
            } catch (UniqueConstraintViolationException) {
                $results[] = ['date' => $date, 'ok' => false, 'message' => 'از پیش همین شیفت برنامه دارد.'];
            }
        }

        return $results;
    }

    /** تغییرِ شیفت — همان سنجشِ تداخل، بی شمردنِ خودش؛ لغوشده تغییر نمی‌کند */
    public function changeShift(Complex $complex, GuardShift $shift, User $actor, string $date, string $startTime, string $endTime, ?string $post, ?string $note): GuardShift
    {
        [$start, $end] = $this->window(CarbonImmutable::parse($date, Jalali::zone()), $startTime, $endTime);

        return DB::transaction(function () use ($complex, $shift, $actor, $start, $end, $post, $note): GuardShift {
            ComplexGuard::query()->whereKey($shift->complex_guard_id)->lockForUpdate()->first();
            $row = GuardShift::query()->lockForUpdate()->findOrFail($shift->id);

            if ($row->status !== GuardShift::SCHEDULED) {
                throw DomainException::conflict('شیفتِ لغوشده تغییر نمی‌کند؛ شیفتِ تازه ثبت کنید.', 'shift.cancelled');
            }
            if ($this->overlaps($row->complex_guard_id, $start, $end, $row->id)) {
                throw DomainException::invalid('با شیفتِ دیگرِ همین نگهبان تداخل دارد.', 'shift.overlap', ['start_time' => ['این بازه با شیفتِ دیگری تداخل دارد.']]);
            }

            $from = Jalali::dateTime($row->starts_at).' تا '.ServiceSchedule::local($row->ends_at)->format('H:i');
            $row->fill(['starts_at' => $start, 'ends_at' => $end, 'post' => $post, 'note' => $note]);
            $row->forceFill(['live_key' => GuardShift::liveKey($row->complex_guard_id, $start)])->save();
            $this->log($complex, 'shift', $row->id, $actor, 'تغییرِ شیفت', 'پیش از این: '.$from);

            return $row;
        }, attempts: 3);
    }

    public function cancelShift(Complex $complex, GuardShift $shift, User $actor, string $reason): void
    {
        DB::transaction(function () use ($complex, $shift, $actor, $reason): void {
            $row = GuardShift::query()->lockForUpdate()->findOrFail($shift->id);
            if ($row->status !== GuardShift::SCHEDULED) {
                throw DomainException::conflict('این شیفت پیش‌تر لغو شده است.', 'shift.cancelled');
            }
            $row->forceFill(['status' => GuardShift::CANCELLED, 'cancel_reason' => $reason, 'cancelled_at' => now(), 'live_key' => null])->save();
            $this->log($complex, 'shift', $row->id, $actor, 'لغوِ شیفت', $reason);
        }, attempts: 3);
    }

    /**
     * 🔴 مرزِ دیدنِ حادثه (مدیر ۲۰.۲، واحد ۷۴) — در خودِ کوئری: فهرست، جزئیات و پیوست همه از همین می‌خوانند. ثبت‌کننده همیشه
     * گزارشِ خودش را می‌بیند؛ بقیه طبقِ سیاستِ همان حادثه.
     *
     * @return Builder<Incident>
     */
    public function visible(Complex $complex, User $user): Builder
    {
        $query = Incident::query()->where('incidents.complex_id', $complex->id);

        if ($this->canManage($complex, $user, ManagerPermission::Incidents)) {
            return $query;
        }

        $units = DB::table('unit_user')->where('user_id', $user->id)->where('complex_id', $complex->id)->where('is_current', true)->pluck('unit_id');

        return $query->where(fn (Builder $q) => $q
            ->where('reporter_id', $user->id)
            ->orWhere('visibility', Incident::ALL)
            ->orWhere(fn (Builder $w) => $w->where('visibility', Incident::UNITS)->whereHas('visibleUnits', fn (Builder $u) => $u->whereIn('units.id', $units))));
    }

    /** هزینه‌ی انتخابی باید ثبت‌شده، تأییدشده و مالِ همین مجتمع باشد (`Expense` دامنه دارد) — هیچ هزینه‌ای این‌جا ساخته نمی‌شود */
    public function validExpense(int $id): Expense
    {
        return Expense::query()->find($id)
            ?? throw DomainException::invalid('این هزینه در هزینه‌های ثبت‌شده‌ی این مجتمع نیست.', 'operations.expense', ['expense_id' => ['هزینه‌ی معتبر انتخاب کنید.']]);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} به وقتِ برنامه؛ پایانِ پیش از شروع یعنی روزِ بعد (شیفتِ شب) */
    private function window(CarbonImmutable $day, string $startTime, string $endTime): array
    {
        $start = $day->setTimeFromTimeString($startTime);
        $end = $day->setTimeFromTimeString($endTime);

        return [ServiceSchedule::stored($start), ServiceSchedule::stored($end->lte($start) ? $end->addDay() : $end)];
    }

    private function overlaps(int $guardId, CarbonImmutable $start, CarbonImmutable $end, ?int $except = null): bool
    {
        return GuardShift::query()->where('complex_guard_id', $guardId)->where('status', GuardShift::SCHEDULED)
            ->where('starts_at', '<', $end)->where('ends_at', '>', $start)
            ->when($except, fn ($q, $id) => $q->whereKeyNot($id))->exists();
    }
}
