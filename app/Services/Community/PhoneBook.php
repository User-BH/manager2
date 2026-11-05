<?php

namespace App\Services\Community;

use App\Enums\ContactCategory;
use App\Enums\ManagerPermission;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexGuard;
use App\Models\ComplexMembership;
use App\Models\PeriodicService;
use App\Models\PhoneBookContact;
use App\Models\User;
use App\Services\Account\ManagerAuthority;
use App\Services\Account\ProfilePhoto;
use App\Support\Jalali;
use App\Support\Phone;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * دفترچه‌ی تلفنِ یک مجتمع (۱۴/۵؛ سندِ مدیر ۷، سندِ واحد ۱۹–۲۴) — نمایی از عضویت‌های فعال و مخاطبانِ غیرِ عضو، در یک
 * فهرستِ صفحه‌بندی‌شده. اعضا از `complex_memberships` می‌آیند، پس نقش و شماره همیشه همان حسابِ امروز است.
 *
 * 🔴 حریم: شماره‌ی ساکن به ساکنِ دیگر نمی‌رسد مگر مدیرِ اصلی صریحاً باز کند (`show_residents`، پیش‌فرض بسته)؛ مدیرِ فرعی با
 * «مشاهده‌ی ساکنان». این مرز در خودِ کوئری است: ردیفِ ساکن برای بیننده‌ی نامجاز نه در فهرست هست، نه در جست‌وجو. مدیران و
 * مخاطبانِ غیرِ عضو را همه‌ی اعضا می‌بینند. بخشِ تاریخی فقط برای مدیرِ دارای «مشاهده‌ی ساکنان» (مدیر ۷.۵).
 */
final class PhoneBook
{
    private const PER_PAGE = 20;

    private const MEMBER_LABELS = [
        'primary_manager' => 'مدیرِ اصلی',
        'manager' => 'مدیرِ فرعی',
        'owner' => 'مالک',
        'tenant' => 'مستأجر',
    ];

    public function __construct(private readonly ManagerAuthority $authority) {}

    /** @return array{seeResidents: bool, seeHistory: bool, manage: bool, configure: bool} */
    public function capabilities(Complex $complex, User $viewer): array
    {
        if ($viewer->isSuperAdmin()) {
            return ['seeResidents' => true, 'seeHistory' => true, 'manage' => true, 'configure' => true];
        }

        if ($viewer->role !== UserRole::ComplexAdmin) {
            return ['seeResidents' => $this->showsResidents($complex), 'seeHistory' => false, 'manage' => false, 'configure' => false];
        }

        $granted = $this->authority->permissionsOf($viewer, $complex->id);
        $view = in_array(ManagerPermission::ResidentsView->value, $granted, true);

        return [
            'seeResidents' => $view,
            'seeHistory' => $view,
            'manage' => in_array(ManagerPermission::ResidentsManage->value, $granted, true),
            'configure' => $this->authority->isPrimary($viewer, $complex->id),
        ];
    }

    public function showsResidents(Complex $complex): bool
    {
        return (bool) (($complex->settings ?? [])['phone_book']['show_residents'] ?? false);
    }

    public function setShowsResidents(Complex $complex, bool $show): void
    {
        $settings = $complex->settings ?? [];
        $settings['phone_book'] = ['show_residents' => $show];
        $complex->forceFill(['settings' => $settings])->save();
    }

    /** @return array{items: list<array<string, mixed>>, meta: array<string, int>} */
    public function directory(Complex $complex, bool $seeResidents, bool $manage, ?string $search, ?string $category, int $page): array
    {
        $members = $this->searched(
            DB::table('complex_memberships as cm')
                ->join('users as u', 'u.id', '=', 'cm.user_id')
                ->where('cm.complex_id', $complex->id)
                ->where('cm.status', ComplexMembership::ACTIVE)
                ->where('u.is_active', true)
                ->whereNotNull('u.phone')
                ->whereIn('cm.role', $seeResidents ? array_map(fn (UserRole $r) => $r->value, ComplexMembership::ROLES) : [UserRole::ComplexAdmin->value])
                ->selectRaw("'member' as source, u.id as ref_id, u.name as name, u.phone as phone")
                ->selectRaw("CASE WHEN cm.role = 'complex_admin' AND cm.is_primary = 1 THEN 'primary_manager' WHEN cm.role = 'complex_admin' THEN 'manager' ELSE cm.role END as category")
                ->selectRaw("CASE WHEN cm.role = 'complex_admin' AND cm.is_primary = 1 THEN 1 WHEN cm.role = 'complex_admin' THEN 2 WHEN cm.role = 'owner' THEN 4 ELSE 5 END as rank_no"),
            $search, 'u.name', 'u.phone', null,
            // جست‌وجو با شماره‌ی واحد فقط برای کسی که ساکنان را می‌بیند
            $seeResidents ? fn (Builder $q, string $digits) => $q->orWhereExists(fn (Builder $sub) => $sub->from('unit_user as uu')
                ->join('units as un', 'un.id', '=', 'uu.unit_id')
                ->whereColumn('uu.user_id', 'u.id')->where('uu.complex_id', $complex->id)->where('uu.is_current', true)
                ->where('un.unit_number', 'like', '%'.$digits.'%')) : null,
        );

        $contacts = $this->searched(
            DB::table('phone_book_contacts as c')->where('c.complex_id', $complex->id)->where('c.is_active', true)
                ->selectRaw("'contact' as source, c.id as ref_id, c.name as name, c.phone as phone, c.category as category, 3 as rank_no"),
            $search, 'c.name', 'c.phone', 'c.title', null,
        );

        // نگهبان و سرویس‌دهنده‌ی ساختاریافته (۱۴/۶؛ سندِ واحد ۲۰): شماره‌ی نگهبان فقط اگر مدیر برای ساکنان باز گذاشته
        $guards = $this->searched(
            DB::table('complex_guards as g')->where('g.complex_id', $complex->id)->where('g.is_active', true)->whereNotNull('g.phone')
                ->when(! $seeResidents, fn (Builder $q) => $q->where('g.show_phone', true))
                ->selectRaw("'guard' as source, g.id as ref_id, g.name as name, g.phone as phone, 'guard' as category, 3 as rank_no"),
            $search, 'g.name', 'g.phone', 'g.title', null,
        );
        $services = $this->searched(
            DB::table('periodic_services as s')->where('s.complex_id', $complex->id)->where('s.status', '!=', 'ended')->whereNotNull('s.contact_phone')
                ->selectRaw("'service' as source, s.id as ref_id, COALESCE(s.provider_company, s.contact_name, s.title) as name, s.contact_phone as phone, 'service_provider' as category, 3 as rank_no"),
            $search, 's.title', 's.contact_phone', 's.provider_company', null,
        );

        $paginator = DB::query()->fromSub($members->unionAll($contacts)->unionAll($guards)->unionAll($services), 'book')
            ->when($category, fn (Builder $q, string $value) => $q->where('category', $value))
            ->orderBy('rank_no')->orderBy('name')->orderBy('ref_id')
            ->paginate(self::PER_PAGE, ['*'], 'page', $page);

        return ['items' => $this->present($paginator, $complex, $seeResidents, $manage), 'meta' => self::meta($paginator)];
    }

    /**
     * مخاطبانِ غیرفعال و تاریخی (مدیر ۷.۵): عضویت‌های پایان‌یافته با هویتِ لحظه‌ی پایان و مخاطبانِ غیرفعال‌شده.
     *
     * @return array{items: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function history(Complex $complex, bool $manage, ?string $search, int $page): array
    {
        $members = $this->searched(
            DB::table('complex_memberships as cm')
                ->where('cm.complex_id', $complex->id)->where('cm.status', ComplexMembership::ENDED)
                ->selectRaw("'member' as source, cm.id as ref_id, cm.user_id as user_ref, cm.ended_name as name, cm.ended_phone as phone, cm.role as category, cm.ended_at as ended_at"),
            $search, 'cm.ended_name', 'cm.ended_phone', null, null,
        );
        $contacts = $this->searched(
            DB::table('phone_book_contacts as c')->where('c.complex_id', $complex->id)->where('c.is_active', false)
                ->selectRaw("'contact' as source, c.id as ref_id, null as user_ref, c.name as name, c.phone as phone, c.category as category, c.deactivated_at as ended_at"),
            $search, 'c.name', 'c.phone', 'c.title', null,
        );

        $paginator = DB::query()->fromSub($members->unionAll($contacts), 'book')
            ->orderByDesc('ended_at')->orderByDesc('ref_id')
            ->paginate(self::PER_PAGE, ['*'], 'page', $page);

        /** @var Collection<int, stdClass> $rows */
        $rows = collect($paginator->items());
        $units = $this->lastUnits($complex, $rows->where('source', 'member')->pluck('user_ref')->all());

        return ['items' => $rows->map(fn (stdClass $row) => [
            'key' => $row->source.':'.$row->ref_id,
            'source' => $row->source,
            'id' => (int) $row->ref_id,
            'name' => $row->name ?? '—',
            'phone' => $row->phone,
            'categoryLabel' => self::label((string) $row->category),
            'units' => $row->source === 'member' ? ($units[$row->user_ref] ?? []) : [],
            'statusLabel' => $row->source === 'member' ? 'پایانِ عضویت' : 'غیرفعال‌شده',
            'endedAt' => $row->ended_at ? Jalali::date($row->ended_at) : null,
            'canReactivate' => $manage && $row->source === 'contact',
        ])->values()->all(), 'meta' => self::meta($paginator)];
    }

    /** @return list<array{value: string, label: string}> دسته‌های فیلترِ همین بیننده */
    public function categories(bool $seeResidents): array
    {
        $members = array_filter(self::MEMBER_LABELS, fn (string $key) => $seeResidents || ! in_array($key, ['owner', 'tenant'], true), ARRAY_FILTER_USE_KEY);

        return [
            ...array_map(fn (string $value, string $label) => ['value' => $value, 'label' => $label], array_keys($members), $members),
            ...ContactCategory::options(),
        ];
    }

    private static function label(string $category): string
    {
        return ContactCategory::tryFrom($category)?->label()
            ?? self::MEMBER_LABELS[$category]
            ?? ($category === UserRole::ComplexAdmin->value ? 'مدیر' : '—');
    }

    /** @param  (callable(Builder, string): mixed)|null  $digitsAlso */
    private function searched(Builder $query, ?string $search, string $name, string $phone, ?string $title, ?callable $digitsAlso): Builder
    {
        $term = trim((string) $search);
        if ($term === '') {
            return $query;
        }

        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
        $digits = Phone::normalize($term);

        return $query->where(function (Builder $q) use ($like, $digits, $name, $phone, $title, $digitsAlso): void {
            $q->where($name, 'like', $like);
            if ($title !== null) {
                $q->orWhere($title, 'like', $like);
            }
            if ($digits !== '') {
                $q->orWhere($phone, 'like', '%'.$digits.'%');
                if ($digitsAlso !== null) {
                    $digitsAlso($q, $digits);
                }
            }
        });
    }

    /** @return list<array<string, mixed>> */
    private function present(LengthAwarePaginator $paginator, Complex $complex, bool $seeResidents, bool $manage): array
    {
        /** @var Collection<int, stdClass> $rows */
        $rows = collect($paginator->items());
        $memberIds = $rows->where('source', 'member')->pluck('ref_id')->all();
        $users = User::query()->whereIn('id', $memberIds)->get(['id', 'avatar_path'])->keyBy('id');
        $contacts = PhoneBookContact::query()->whereIn('id', $rows->where('source', 'contact')->pluck('ref_id')->all())->get()->keyBy('id');
        $guards = ComplexGuard::query()->whereIn('id', $rows->where('source', 'guard')->pluck('ref_id')->all())->get()->keyBy('id');
        $services = PeriodicService::query()->whereIn('id', $rows->where('source', 'service')->pluck('ref_id')->all())->get()->keyBy('id');
        $units = $seeResidents ? $this->currentUnits($complex, $memberIds) : [];

        return $rows->map(function (stdClass $row) use ($users, $contacts, $guards, $services, $units, $manage): array {
            $contact = $row->source === 'contact' ? $contacts[$row->ref_id] ?? null : null;
            $guard = $row->source === 'guard' ? $guards[$row->ref_id] ?? null : null;
            $service = $row->source === 'service' ? $services[$row->ref_id] ?? null : null;

            return [
                'key' => $row->source.':'.$row->ref_id,
                'source' => $row->source,
                'id' => (int) $row->ref_id,
                'name' => $row->name,
                'phone' => $row->phone,
                'category' => $row->category,
                'categoryLabel' => self::label((string) $row->category),
                'units' => $row->source === 'member' ? ($units[$row->ref_id] ?? []) : [],
                'title' => $contact->title ?? $guard->title ?? $service->title ?? null,
                'hours' => $contact?->hours,
                'note' => $contact->note ?? $guard->company ?? null,
                'avatarUrl' => $row->source === 'member' ? ProfilePhoto::url($users[$row->ref_id] ?? null) : null,
                'canEdit' => $manage && $row->source === 'contact',
            ];
        })->values()->all();
    }

    /**
     * @param  list<int|string>  $userIds
     * @return array<int, list<string>>
     */
    private function currentUnits(Complex $complex, array $userIds): array
    {
        return DB::table('unit_user as uu')->join('units as un', 'un.id', '=', 'uu.unit_id')
            ->where('uu.complex_id', $complex->id)->where('uu.is_current', true)->whereIn('uu.user_id', $userIds)
            ->orderBy('un.unit_number')->get(['uu.user_id', 'un.unit_number'])
            ->groupBy('user_id')->map(fn ($rows) => $rows->pluck('unit_number')->map(fn ($n) => 'واحد '.$n)->all())->all();
    }

    /**
     * واحدهایی که ساکنِ رفته پیش از پایانِ عضویت داشت — از دوره‌های بسته‌شده.
     *
     * @param  list<int|string|null>  $userIds
     * @return array<int, list<string>>
     */
    private function lastUnits(Complex $complex, array $userIds): array
    {
        return DB::table('unit_user as uu')->join('units as un', 'un.id', '=', 'uu.unit_id')
            ->where('uu.complex_id', $complex->id)->whereIn('uu.user_id', array_filter($userIds))
            ->orderBy('un.unit_number')->get(['uu.user_id', 'un.unit_number'])
            ->groupBy('user_id')->map(fn ($rows) => $rows->pluck('unit_number')->unique()->map(fn ($n) => 'واحد '.$n)->values()->all())->all();
    }

    /** @return array<string, int> */
    private static function meta(LengthAwarePaginator $paginator): array
    {
        return ['currentPage' => $paginator->currentPage(), 'lastPage' => $paginator->lastPage(), 'total' => $paginator->total()];
    }
}
