<?php

namespace App\Services\Community;

use App\Enums\ContactCategory;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\PhoneBookContact;
use App\Models\User;
use App\Services\Account\ComplexMembers;
use App\Services\Account\ManagerAuthority;
use App\Services\Account\ProfilePhoto;
use App\Support\Digits;
use App\Support\Information\UnitNumber;
use App\Support\Jalali;
use App\Support\SearchTerm;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * «دفترچه تلفن» (۱۴/۵؛ از ۱۶/۶ طبقِ سندهای «مدیر» و «واحد»): یک جدولِ خودکار، نه نسخه‌ی دومِ داده. اعضا از عضویت‌های فعال،
 * سرویس و نگهبان از بخشِ خودشان؛ پس با هر تغییر همان لحظه درست است.
 *
 *   مدیرِ اصلی   مدیران، همه‌ی مالک‌ها و مستأجرها به ترتیبِ واحد، سرویس‌ها، نگهبان‌ها، رابطِ فضاهای تبلیغاتی، و شماره‌هایی که
 *                مدیر اضافه کرده.
 *   واحد         مدیرانِ اصلی و فرعی، طرفِ دیگرِ همان واحد (مالک ↔ مستأجر)، سرویس‌ها، نگهبان‌ها، و شماره‌هایی که خودش
 *                اضافه کرده. مدیرِ فرعی هم در همین نما است: ساکنین فقط با مدیرِ اصلی است (۱۶/۱).
 *
 * 🔴 حریم: شماره‌ی واحدِ دیگر برای واحد نه در فهرست هست، نه در جست‌وجو — مرز در خودِ کوئری است. «طرفِ دیگر» از دوره‌ی سکونتِ
 * واقعی می‌آید، نه از شماره‌ای که عضو نوشته: نوشتنِ شماره‌ی واحدِ دیگران تلفنِ صاحبش را نمی‌دهد. و شماره‌ای که واحد برای
 * خودش نوشته (`owner_user_id`) را هیچ‌کسِ دیگر، حتی مدیر، نمی‌بیند.
 */
final class PhoneBook
{
    private const PER_PAGE = 30;

    /** سقفِ شماره‌های دستیِ هر واحد */
    public const MAX_OWN_CONTACTS = 200;

    private const MEMBER_LABELS = [
        'primary_manager' => 'مدیر اصلی',
        'manager' => 'مدیر فرعی',
        'owner' => 'مالک',
        'tenant' => 'مستأجر',
    ];

    public function __construct(private readonly ManagerAuthority $authority) {}

    /** نمای مدیر: مدیرِ اصلیِ همین مجتمع یا پشتیبانیِ ساکنا */
    public function manages(Complex $complex, User $viewer): bool
    {
        return $viewer->isSuperAdmin()
            || ($viewer->role === UserRole::ComplexAdmin && $this->authority->isPrimary($viewer, $complex->id));
    }

    /** آیا این مخاطب را همین بیننده نوشته (یا برای مدیر: مخاطبِ خودِ مجتمع است)؟ */
    public function mayWrite(Complex $complex, User $viewer, PhoneBookContact $contact): bool
    {
        return $this->manages($complex, $viewer)
            ? $contact->owner_user_id === null
            : $contact->owner_user_id === $viewer->id;
    }

    /** @return array{items: list<array<string, mixed>>, meta: array<string, int>} */
    public function directory(Complex $complex, User $viewer, ?string $search, int $page): array
    {
        $manages = $this->manages($complex, $viewer);

        $paginator = $this->searched(DB::query()->fromSub(
            $this->members($complex, $viewer, $manages)
                ->unionAll($this->services($complex))
                ->unionAll($this->guards($complex, $manages))
                ->unionAll($this->contacts($complex, $viewer, $manages))
                ->when($manages, fn (Builder $q) => $q->unionAll($this->advertisers($complex))),
            'book',
        ), $search)
            // «به ترتیب از واحد اول تا آخر»: طول و بعد خودِ شماره، تا ۲ پیش از ۱۰ بیاید
            ->orderBy('rank_no')->orderByRaw('CASE WHEN unit_number IS NULL THEN 1 ELSE 0 END, LENGTH(unit_number), unit_number')
            ->orderByRaw("CASE WHEN category = 'owner' THEN 0 ELSE 1 END")->orderBy('name')->orderBy('ref_id')
            ->paginate(self::PER_PAGE, ['*'], 'page', $page);

        /** @var Collection<int, stdClass> $rows */
        $rows = collect($paginator->items());
        $users = User::query()->whereIn('id', $rows->where('source', 'member')->pluck('ref_id')->all())->get(['id', 'avatar_path'])->keyBy('id');

        return ['items' => $rows->map(fn (stdClass $row): array => [
            'key' => $row->source.':'.$row->ref_id,
            'source' => $row->source,
            'id' => (int) $row->ref_id,
            'name' => $row->name,
            'phone' => $row->phone,
            'role' => self::role($row),
            'avatarUrl' => $row->source === 'member' ? ProfilePhoto::url($users[$row->ref_id] ?? null) : null,
            'canEdit' => $row->source === 'contact',
        ])->values()->all(), 'meta' => self::meta($paginator)];
    }

    private function members(Complex $complex, User $viewer, bool $manages): Builder
    {
        $unit = ComplexMembers::unitNumberSql('u.id', 'cm.complex_id');

        return DB::table('complex_memberships as cm')
            ->join('users as u', 'u.id', '=', 'cm.user_id')
            ->where('cm.complex_id', $complex->id)
            ->where('cm.status', ComplexMembership::ACTIVE)
            ->where('u.is_active', true)
            ->whereNotNull('u.phone')
            ->when(! $manages, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('cm.role', UserRole::ComplexAdmin->value)->orWhereNotNull('cm.permissions')
                ->orWhereIn('u.id', $this->otherSide($complex, $viewer))))
            ->selectRaw("'member' as source, u.id as ref_id, u.name as name, u.phone as phone")
            ->selectRaw("CASE WHEN cm.role = 'complex_admin' THEN 'primary_manager' ELSE cm.role END as category")
            // متنِ «سمت» برای جست‌وجو، بی همزه؛ برچسبِ نمایشی در `role`
            ->selectRaw("CASE WHEN cm.role = 'complex_admin' THEN 'مدیر اصلی' WHEN cm.role = 'owner' AND cm.permissions IS NOT NULL THEN 'مدیر فرعی مالک' WHEN cm.role = 'owner' THEN 'مالک' WHEN cm.permissions IS NOT NULL THEN 'مدیر فرعی مستاجر' ELSE 'مستاجر' END as role_text")
            ->selectRaw($unit.' as unit_number')
            ->selectRaw("CASE WHEN cm.permissions IS NULL THEN 0 ELSE 1 END as is_sub, CASE WHEN cm.role = 'complex_admin' THEN 1 WHEN cm.permissions IS NOT NULL THEN 2 ELSE 3 END as rank_no");
    }

    /** مالک برای مستأجر و مستأجر برای مالک — فقط در واحدی که بیننده الان در آن است */
    private function otherSide(Complex $complex, User $viewer): Builder
    {
        return DB::table('unit_user as mine')
            ->join('unit_user as theirs', fn ($join) => $join->on('theirs.unit_id', '=', 'mine.unit_id')->on('theirs.relation', '!=', 'mine.relation'))
            ->where('mine.complex_id', $complex->id)->where('mine.user_id', $viewer->id)->where('mine.is_current', true)
            ->where('theirs.is_current', true)->whereIn('theirs.relation', [ResidentRelation::Owner->value, ResidentRelation::Tenant->value])
            ->select('theirs.user_id');
    }

    private function services(Complex $complex): Builder
    {
        return DB::table('periodic_services as s')->where('s.complex_id', $complex->id)
            ->whereNotIn('s.status', ['ended', 'removed'])->whereNotNull('s.contact_phone')
            ->selectRaw("'service' as source, s.id as ref_id, COALESCE(s.contact_name, s.provider_company, s.title) as name, s.contact_phone as phone, 'service_provider' as category, s.title as role_text, NULL as unit_number, 0 as is_sub, 4 as rank_no");
    }

    /** نگهبان‌ها؛ شماره‌ای که مدیر برای ساکنان باز نگذاشته در نمای واحد نیست (۱۴/۶) */
    private function guards(Complex $complex, bool $manages): Builder
    {
        return DB::table('complex_guards as g')->where('g.complex_id', $complex->id)->where('g.is_active', true)->whereNull('g.removed_at')->whereNotNull('g.phone')
            ->when(! $manages, fn (Builder $q) => $q->where('g.show_phone', true))
            ->selectRaw("'guard' as source, g.id as ref_id, g.name as name, g.phone as phone, 'guard' as category, COALESCE(g.title, 'نگهبان') as role_text, NULL as unit_number, 0 as is_sub, 5 as rank_no");
    }

    /** رابط‌های فضاهای تبلیغاتیِ جاری و رزروشده (۱۶/۱۱) — فقط در دفترچه‌ی مدیر؛ با پایان یا لغوِ رزرو خودش می‌رود */
    private function advertisers(Complex $complex): Builder
    {
        return DB::table('ad_bookings as b')->join('ad_spaces as sp', 'sp.id', '=', 'b.ad_space_id')->where('b.complex_id', $complex->id)
            ->whereNull('sp.removed_at')->whereNull('b.cancelled_at')->whereDate('b.ends_on', '>=', now(Jalali::zone())->toDateString())
            ->selectRaw("'ad' as source, b.id as ref_id, COALESCE(b.contact_name, b.brand) as name, b.contact_phone as phone, 'advertiser' as category")
            ->selectRaw(DB::connection()->getDriverName() === 'sqlite' ? "'تبلیغات ' || b.brand || '، ' || sp.name as role_text" : "CONCAT('تبلیغات ', b.brand, '، ', sp.name) as role_text")
            ->selectRaw('NULL as unit_number, 0 as is_sub, 5 as rank_no');
    }

    private function contacts(Complex $complex, User $viewer, bool $manages): Builder
    {
        return DB::table('phone_book_contacts as c')->where('c.complex_id', $complex->id)->where('c.is_active', true)
            ->when($manages, fn (Builder $q) => $q->whereNull('c.owner_user_id'), fn (Builder $q) => $q->where('c.owner_user_id', $viewer->id))
            ->selectRaw("'contact' as source, c.id as ref_id, c.name as name, c.phone as phone, c.category as category, COALESCE(c.title, '') as role_text, NULL as unit_number, 0 as is_sub, 6 as rank_no");
    }

    /**
     * جست‌وجو با شماره، نام یا سمت، روی همان ردیف‌هایی که بیننده می‌بیند. «مستأجر واحد ۲» یعنی همان یک نفر؛ در غیرِ آن هر واژه
     * باید در یکی از ستون‌ها باشد («علی مالک»، «آسانسور»). شماره‌ی کوتاه شماره‌ی واحد است، نه تکه‌ای از هر تلفنی.
     */
    private function searched(Builder $query, ?string $search): Builder
    {
        $term = SearchTerm::parse((string) $search);
        if ($term->text === '') {
            return $query;
        }

        if ($term->exactUnit) {
            return $query->where('unit_number', UnitNumber::key((string) $term->unit))
                ->when($term->relation, fn (Builder $q, $relation) => $q->where('category', $relation->value));
        }

        // تلفنی که با فاصله یا خط تیره نوشته شده یک شماره است، نه چند واژه
        if (preg_match('/^[\d\s\-+()]{5,}$/', $term->digits) === 1) {
            return $query->where('phone', 'like', '%'.preg_replace('/^(?:\+?98|0098)/', '', (string) preg_replace('/[^\d+]/', '', $term->digits)).'%');
        }

        foreach (preg_split('/\s+/u', $term->text) ?: [] as $word) {
            $digits = (string) Digits::toLatin($word);
            $query->where(function (Builder $q) use ($word, $digits): void {
                $q->where('name', 'like', "%{$word}%")
                    ->orWhere('role_text', 'like', '%'.strtr($word, ['أ' => 'ا', 'إ' => 'ا']).'%')
                    ->orWhere('role_text', 'like', "%{$word}%");
                if (preg_match('/\d/', $digits) === 1) {
                    $q->orWhere('unit_number', UnitNumber::key($digits))->orWhere('name', 'like', "%{$digits}%");
                    // شماره‌های کوتاه (۱۲۵) کامل‌اند؛ تکه‌ی کوتاهِ موبایل نتیجه نیست
                    $q->orWhere('phone', $digits);
                }
            });
        }

        return $query;
    }

    private static function role(stdClass $row): string
    {
        $label = self::MEMBER_LABELS[$row->category] ?? null;
        if ($label !== null && $row->source === 'member') {
            // مدیرِ فرعی مالک یا مستأجرِ یک واحد هم هست (۱۶/۷)
            $label = $row->is_sub ? 'مدیر فرعی، '.$label : $label;

            return $row->unit_number !== null ? $label.' واحد '.Jalali::digits((string) $row->unit_number) : $label;
        }

        return $row->role_text !== '' ? (string) $row->role_text : self::label((string) $row->category);
    }

    /**
     * مخاطبانِ غیرفعال و تاریخی، فقط برای مدیر (مدیر ۷.۵): عضویت‌های پایان‌یافته با هویتِ لحظه‌ی پایان و مخاطبانِ غیرفعال‌شده.
     *
     * @return array{items: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function history(Complex $complex, ?string $search, int $page): array
    {
        $term = SearchTerm::normalize((string) $search);
        $digits = (string) preg_replace('/\D/', '', (string) Digits::toLatin($term));

        $members = DB::table('complex_memberships as cm')
            ->where('cm.complex_id', $complex->id)->where('cm.status', ComplexMembership::ENDED)
            ->selectRaw("'member' as source, cm.id as ref_id, cm.user_id as user_ref, cm.ended_name as name, cm.ended_phone as phone, cm.role as category, cm.ended_at as ended_at");
        $contacts = DB::table('phone_book_contacts as c')
            ->where('c.complex_id', $complex->id)->where('c.is_active', false)->whereNull('c.owner_user_id')
            ->selectRaw("'contact' as source, c.id as ref_id, null as user_ref, c.name as name, c.phone as phone, c.category as category, c.deactivated_at as ended_at");

        $paginator = DB::query()->fromSub($members->unionAll($contacts), 'book')
            ->when($term !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('name', 'like', "%{$term}%")
                ->when($digits !== '', fn (Builder $d) => $d->orWhere('phone', 'like', "%{$digits}%"))))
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
            'canReactivate' => $row->source === 'contact',
        ])->values()->all(), 'meta' => self::meta($paginator)];
    }

    private static function label(string $category): string
    {
        return ContactCategory::tryFrom($category)?->label()
            ?? self::MEMBER_LABELS[$category]
            ?? ($category === UserRole::ComplexAdmin->value ? 'مدیر' : '—');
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
