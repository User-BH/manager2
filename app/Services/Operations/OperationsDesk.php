<?php

namespace App\Services\Operations;

use App\Enums\ManagerPermission;
use App\Enums\NotificationChannelKey;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\Complex;
use App\Models\ComplexGuard;
use App\Models\Expense;
use App\Models\GuardPerson;
use App\Models\GuardShift;
use App\Models\NotificationSetting;
use App\Models\OperationEvent;
use App\Models\User;
use App\Notifications\OperationNotification;
use App\Services\Account\ComplexMembers;
use App\Services\Account\ManagerAuthority;
use App\Support\Jalali;
use App\Support\Uploads;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * قاعده‌های مشترکِ عملیاتِ مجتمع (۱۴/۶): مجوزِ بیننده، تاریخچه، گیرندگان و اعلان، و نفراتِ نگهبانی.
 */
final class OperationsDesk
{
    public function __construct(private readonly ManagerAuthority $authority) {}

    /** سوپر ادمین، مدیرِ اصلی، یا مدیرِ فرعیِ دارای یکی از همین مجوزها (سرویس، نگهبانی یا حادثه؛ ۱۶/۱) */
    public function canManage(Complex $complex, User $user, ManagerPermission ...$any): bool
    {
        return $user->isSuperAdmin() || array_intersect(array_column($any, 'value'), $this->authority->permissionsOf($user, $complex->id)) !== [];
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

        return ComplexMembers::managers($complex->id)->where('users.is_active', true)->orderBy('users.name')->get()
            ->filter(fn (User $m): bool => $m->getAttribute('membership_role') === UserRole::ComplexAdmin->value
                || array_intersect($keys, (array) json_decode((string) $m->getAttribute('membership_permissions'), true)) !== [])
            ->values();
    }

    /**
     * اعلان پس از ثبت؛ شکستش کار را برنمی‌گرداند. کسی که این کانال را در «تنظیماتِ اعلان» خاموش کرده نمی‌گیردش — یک کوئری
     * برای همه‌ی گیرنده‌ها.
     *
     * @param  iterable<User>  $users
     */
    public function notify(iterable $users, OperationNotification $notification): void
    {
        try {
            $users = collect($users);
            $muted = NotificationSetting::query()->whereIn('user_id', $users->pluck('id'))
                ->where('channel_key', NotificationChannelKey::Operations->value)->where('enabled', false)->pluck('user_id')->all();
            Notification::send($users->reject(fn (User $u) => in_array($u->id, $muted, true)), $notification);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * نفراتِ یک کارت: موجودها به‌روز، تازه‌ها اضافه، و کسی که دیگر در فرم نیست برداشته می‌شود. شناسه‌ی نفرِ کارتِ دیگر نادیده است و
     * نفرِ تازه می‌سازد.
     *
     * @param  list<array{id: int|null, name: string, phone: string, show_phone: bool, photo: UploadedFile|null}>  $people
     */
    public function saveGuardPeople(ComplexGuard $guard, array $people): void
    {
        $current = $guard->people()->lockForUpdate()->get()->keyBy('id');
        $kept = [];
        foreach ($people as $data) {
            $person = $current->get($data['id'] ?? 0) ?? new GuardPerson;
            $person->fill(['name' => $data['name'], 'phone' => $data['phone'], 'show_phone' => $data['show_phone']]);
            $person->forceFill(['complex_id' => $guard->complex_id, 'complex_guard_id' => $guard->id])->save();
            if ($data['photo'] !== null) {
                Uploads::keepIf($data['photo'], 'operations/'.$guard->complex_id, fn (string $path) => $person->forceFill(['photo_path' => $path])->save());
            }
            $kept[] = $person->id;
        }
        $guard->people()->whereKeyNot($kept)->update(['removed_at' => now(), 'updated_at' => now()]);
        $guard->unsetRelation('people');
    }

    /** لغوِ شیفت‌های دستیِ پیشِ رو (کارت‌های پیش از برنامه‌ی خودکار)؛ گذشته می‌ماند */
    public function cancelShiftsAhead(ComplexGuard $guard, string $reason): void
    {
        GuardShift::query()->where('complex_guard_id', $guard->id)->where('status', GuardShift::SCHEDULED)->where('starts_at', '>', now())
            ->update(['status' => GuardShift::CANCELLED, 'cancel_reason' => $reason, 'cancelled_at' => now(), 'live_key' => null, 'updated_at' => now()]);
    }

    public function removeGuard(Complex $complex, ComplexGuard $guard, User $actor): void
    {
        DB::transaction(function () use ($complex, $guard, $actor): void {
            $row = ComplexGuard::query()->lockForUpdate()->findOrFail($guard->id);
            $row->forceFill(['removed_at' => now(), 'is_active' => false, 'deactivated_at' => $row->deactivated_at ?? now()])->save();
            $this->cancelShiftsAhead($row, 'حذف نگهبان');
            $this->log($complex, 'guard', $row->id, $actor, 'حذف نگهبان');
        }, attempts: 3);
    }

    /** هزینه‌ی انتخابی باید ثبت‌شده، تأییدشده و مالِ همین مجتمع باشد (`Expense` دامنه دارد) — هیچ هزینه‌ای این‌جا ساخته نمی‌شود */
    public function validExpense(int $id): Expense
    {
        return Expense::query()->find($id)
            ?? throw DomainException::invalid('این هزینه در هزینه‌های ثبت‌شده‌ی این مجتمع نیست.', 'operations.expense', ['expense_id' => ['هزینه‌ی معتبر انتخاب کنید.']]);
    }
}
