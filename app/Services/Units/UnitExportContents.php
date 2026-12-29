<?php

namespace App\Services\Units;

use App\Enums\CaseKind;
use App\Models\AmenityBooking;
use App\Models\Announcement;
use App\Models\Bill;
use App\Models\Complex;
use App\Models\ComplexFile;
use App\Models\DocumentFolder;
use App\Models\Incident;
use App\Models\IncidentMessage;
use App\Models\Payment;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\Unit;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Documents\ContractShelves;
use App\Services\Finance\LedgerBook;
use App\Services\Operations\CaseDesk;
use App\Support\Jalali;
use Illuminate\Database\Eloquent\Model;

/**
 * آنچه در بسته‌ی خروجیِ واحد می‌آید (۱۴/۱۱؛ سندِ واحد ۱۱۵).
 *
 * 🔴 هر مجموعه از همان مرزِ دیدنِ صفحه‌ی خودش خوانده می‌شود و فقط ستون‌های فهرست‌شده بیرون می‌روند: یادداشتِ مدیر، نام
 * و شماره‌ی دیگران، پیامِ خصوصی و هر راز در این فهرست نیست. افزودنِ ستون یعنی تصمیم، نه پیش‌فرض.
 */
class UnitExportContents
{
    public const LIMIT = 5000;

    /** برای مانیفست و صفحه (سندِ واحد ۱۱۶) */
    public const EXCLUDED = [
        'رمز، کد یک‌بارمصرف و توکن',
        'پیام‌های پیام‌رسان',
        'نام و شماره‌ی ساکنان دیگر',
        'یادداشت داخلی مدیر و گفت‌وگوی داخلی پشتیبانی',
        'پرداخت‌های ساکنان دیگر واحد',
        'حادثه‌ای که برای شما باز نیست و قراردادهایی که مدیر نگه می‌دارد',
        'فایل‌های پیوست (فقط فهرست و مشخصات)',
    ];

    public function __construct(private readonly CaseDesk $cases) {}

    /** @return array<string, list<array<string, mixed>>> */
    public function collect(User $user, Complex $complex): array
    {
        return [
            'units' => $this->units($user, $complex),
            'bills' => $this->bills($user, $complex),
            'payments' => $this->payments($user, $complex),
            'expenses' => $this->ledger($user, $complex, LedgerBook::EXPENSES),
            'incomes' => $this->ledger($user, $complex, LedgerBook::INCOMES),
            'wallet_history' => $this->wallet($user, $complex),
            'announcements' => $this->announcements($user, $complex),
            'support_tickets' => $this->tickets($user, $complex),
            'incidents' => $this->cases(CaseKind::Incident, $user, $complex),
            'complaints' => $this->cases(CaseKind::Complaint, $user, $complex),
            'amenity_bookings' => $this->bookings($user, $complex),
            'contracts' => $this->contracts($user, $complex),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function units(User $user, Complex $complex): array
    {
        return $user->currentUnits()->where('units.complex_id', $complex->id)->limit(50)->get()->map(fn (Unit $u) => [
            'unit_number' => $u->unit_number,
            'block' => $u->block,
            'floor' => $u->floor,
            'area' => $u->area,
            'unit_type' => $complex->type->value,
            'rooms_count' => $u->rooms_count,
            'bedrooms_count' => $u->bedrooms_count,
            'bathrooms_count' => $u->bathrooms_count,
        ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function bills(User $user, Complex $complex): array
    {
        return Bill::query()->visibleToResident($user, true)->where('bills.complex_id', $complex->id)
            ->orderByDesc('period')->limit(self::LIMIT)->get()->map(fn (Bill $b) => [
                'period' => $b->period,
                'total_amount' => (float) $b->total_amount,
                'paid_amount' => (float) $b->paid_amount,
                'status' => $b->status->label(),
                'due_date' => $b->due_date ? Jalali::date($b->due_date) : null,
            ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function payments(User $user, Complex $complex): array
    {
        return Payment::query()->where('complex_id', $complex->id)->where('user_id', $user->id)
            ->latest('id')->limit(self::LIMIT)->get()->map(fn (Payment $p) => [
                'amount' => (float) $p->amount,
                'method' => $p->method?->value,
                'status' => $p->status->label(),
                'tracking_code' => $p->tracking_code,
                'date' => Jalali::date($p->paid_at ?? $p->created_at),
            ])->values()->all();
    }

    /** هزینه و درآمدِ خودِ واحدِ تجاری (۱۶/۹)؛ در مسکونی خالی است @return list<array<string, mixed>> */
    private function ledger(User $user, Complex $complex, string $kind): array
    {
        $book = LedgerBook::ofMember($complex, $kind, $user);

        return array_values($book->query()->orderByDesc('entry_date')->limit(self::LIMIT)->get()->map(function (Model $row) use ($book): array {
            $shown = $book->present($row);

            return ['date' => $shown['date'], 'title' => $shown['title'], 'type' => $shown['typeLabel'], 'amount' => $shown['amount'], 'description' => $shown['description']];
        })->all());
    }

    /** تاریخچه‌ی کیفِ پیشین؛ خودِ کیف برای همه برداشته شده و این فقط سابقه است @return list<array<string, mixed>> */
    private function wallet(User $user, Complex $complex): array
    {
        return WalletTransaction::query()->where('complex_id', $complex->id)->where('user_id', $user->id)
            ->latest('id')->limit(self::LIMIT)->get()->map(fn (WalletTransaction $w) => [
                'direction' => $w->direction,
                'amount' => (float) $w->amount,
                'source' => $w->source,
                'date' => Jalali::date($w->created_at),
            ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function announcements(User $user, Complex $complex): array
    {
        return Announcement::query()->visibleTo($user)->where('complex_id', $complex->id)
            ->latest('id')->limit(self::LIMIT)->get()->map(fn (Announcement $a) => [
                'title' => $a->title,
                'body' => $a->body,
                'date' => $a->created_at ? Jalali::date($a->created_at) : null,
            ])->values()->all();
    }

    /** فقط پیام‌های عمومیِ تیکت؛ یادداشتِ داخلیِ تیم بیرون می‌ماند @return list<array<string, mixed>> */
    private function tickets(User $user, Complex $complex): array
    {
        return SupportTicket::query()->ownedBy($user)->where('complex_id', $complex->id)->with('publicMessages')
            ->latest('id')->limit(self::LIMIT)->get()->map(fn (SupportTicket $t) => [
                'title' => $t->title,
                'status' => $t->status,
                'date' => $t->created_at ? Jalali::date($t->created_at) : null,
                'messages' => $t->publicMessages->map(fn (SupportTicketMessage $m) => [
                    'from_staff' => $m->from_staff,
                    'body' => $m->body,
                    'date' => $m->created_at ? Jalali::date($m->created_at) : null,
                ])->values()->all(),
            ])->values()->all();
    }

    /** با گفت‌وگوی خودِ این حساب؛ پیامِ گیرنده‌های دیگر نمی‌آید @return list<array<string, mixed>> */
    private function cases(CaseKind $kind, User $user, Complex $complex): array
    {
        return array_values($this->cases->visible($kind, $complex, $user)
            ->with(['messages' => fn ($q) => $q->where('member_id', $user->id)->orderBy('id')])
            ->latest('id')->limit(self::LIMIT)->get()->map(fn (Incident $i) => [
                'title' => $i->title,
                'status' => $i->status->label(),
                'date' => $i->created_at ? Jalali::date($i->created_at) : null,
                'messages' => $i->messages->map(fn (IncidentMessage $m) => ($m->by_manager ? 'مدیریت: ' : 'شما: ').implode('، ', array_filter([...($m->tags ?? []), $m->body])))->implode(' | '),
            ])->all());
    }

    /** @return list<array<string, mixed>> */
    private function bookings(User $user, Complex $complex): array
    {
        return array_values(AmenityBooking::query()->where('complex_id', $complex->id)->where('user_id', $user->id)->with('amenity')
            ->latest('starts_at')->limit(self::LIMIT)->get()->map(fn (AmenityBooking $b) => [
                'amenity' => $b->amenity->name ?? '—',
                'starts_at' => Jalali::dateTime($b->starts_at),
                'status' => $b->status === AmenityBooking::CANCELLED ? 'لغو شد' : 'رزرو شده',
            ])->all());
    }

    /** فهرستِ پوشه‌ها و فایل‌های خودِ واحد در «قراردادها» (۱۶/۱۱)؛ فقط تجاری @return list<array<string, mixed>> */
    private function contracts(User $user, Complex $complex): array
    {
        $folders = DocumentFolder::query()->where('complex_id', $complex->id)->where('shelf', ContractShelves::MINE)->where('owner_id', $user->id)->pluck('name', 'id');

        return array_values(ComplexFile::query()->where('complex_id', $complex->id)->where('owner_type', ContractShelves::MINE)->where('owner_id', $user->id)->whereNull('removed_at')
            ->latest('id')->limit(self::LIMIT)->get()->map(fn (ComplexFile $f) => [
                'folder' => $folders[$f->folder_id ?? 0] ?? null,
                'name' => $f->name,
                'description' => $f->description,
                'date' => $f->created_at ? Jalali::date($f->created_at) : null,
            ])->all());
    }
}
