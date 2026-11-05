<?php

namespace App\Services\Documents;

use App\Enums\ManagerPermission;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\Contract;
use App\Models\DocumentAttachment;
use App\Models\MeetingMinute;
use App\Models\Message;
use App\Models\MessagePoll;
use App\Models\User;
use App\Services\Account\ComplexMembers;
use App\Services\Account\ManagerAuthority;
use App\Services\Poll\PollService;
use App\Support\Jalali;
use App\Support\Uploads;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * قاعده‌های مشترکِ اسنادِ مجتمع (۱۴/۷): مجوزِ بیننده و مرزِ دیدن در خودِ کوئری، پیوست و نتیجه‌ی رأی‌گیری.
 */
final class DocumentDesk
{
    public const STORAGE = 'records';

    public function __construct(private readonly ManagerAuthority $authority, private readonly PollService $polls) {}

    /** مدیرِ دارای «مدیریتِ اسناد» یا سوپر ادمین */
    public function canManage(Complex $complex, User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->role === UserRole::ComplexAdmin
            && in_array(ManagerPermission::Documents->value, $this->authority->permissionsOf($user, $complex->id), true);
    }

    /** @return Collection<int, int> واحدهای جاریِ این حساب در این مجتمع */
    public function unitsOf(User $user, int $complexId): Collection
    {
        return DB::table('unit_user')->where('user_id', $user->id)->where('complex_id', $complexId)->where('is_current', true)->pluck('unit_id');
    }

    /**
     * 🔴 مرزِ دیدنِ صورت‌جلسه (مدیر ۲۱.۴، واحد ۸۳) — فهرست، جزئیات و فایل همه از همین کوئری. پیش‌نویس فقط برای مدیر.
     *
     * @return Builder<MeetingMinute>
     */
    public function visibleMinutes(Complex $complex, User $user): Builder
    {
        $query = MeetingMinute::query()->where('meeting_minutes.complex_id', $complex->id);

        if ($this->canManage($complex, $user)) {
            return $query;
        }

        $units = $this->unitsOf($user, $complex->id);

        return $query->where('status', '!=', MeetingMinute::DRAFT)->where(fn (Builder $q) => $q
            ->where('visibility', MeetingMinute::ALL)
            ->orWhereHas('signers', fn (Builder $s) => $s->where('user_id', $user->id))
            ->orWhere(fn (Builder $w) => $w->where('visibility', MeetingMinute::UNITS)->whereHas('visibleUnits', fn (Builder $u) => $u->whereIn('units.id', $units))));
    }

    /**
     * 🔴 مرزِ دیدنِ قرارداد (مدیر ۲۲.۵، واحد ۸۶) — خصوصی فقط برای طرفین، حتی مدیر و سوپر ادمین نه.
     *
     * @return Builder<Contract>
     */
    public function visibleContracts(Complex $complex, User $user): Builder
    {
        $query = Contract::query()->where('contracts.complex_id', $complex->id);
        $manage = $this->canManage($complex, $user);

        return $query->where(fn (Builder $q) => $q
            ->whereHas('parties', fn (Builder $p) => $p->where('user_id', $user->id))
            ->orWhere(fn (Builder $open) => $open->where('is_private', false)
                ->when(! $manage, fn (Builder $w) => $w->whereIn('visibility', [Contract::SUMMARY, Contract::FULL]))));
    }

    public function isParty(Contract $contract, User $user): bool
    {
        return $contract->parties()->where('user_id', $user->id)->exists();
    }

    /** نوشتن: مدیر برای قراردادِ عادی و طرفین برای خصوصی */
    public function canEdit(Complex $complex, Contract $contract, User $user): bool
    {
        return $contract->is_private ? $this->isParty($contract, $user) : $this->canManage($complex, $user);
    }

    /** مبلغ، شرایط، فایل و پیوست: مدیر و طرفین، یا اگر مدیر برای همه باز گذاشته */
    public function canReadFull(Complex $complex, Contract $contract, User $user): bool
    {
        return $this->canEdit($complex, $contract, $user) || $this->isParty($contract, $user) || $contract->visibility === Contract::FULL;
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, User> فقط اعضای فعالِ همین مجتمع
     */
    public function members(Complex $complex, array $ids): Collection
    {
        if ($ids === []) {
            return new Collection;
        }

        return new Collection(ComplexMembers::query($complex->id, ComplexMembership::ROLES)->where('users.is_active', true)->whereIn('users.id', $ids)->get()->all());
    }

    /** نظرسنجیِ بسته‌ی همین مجتمع که این مدیر می‌بیند؛ رأیش دیگر عوض نمی‌شود، پس نتیجه از خودِ رأی‌ها می‌آید (واحد ۸۰) */
    public function closedPoll(int $id, User $user, Complex $complex): MessagePoll
    {
        $poll = MessagePoll::query()->whereKey($id)
            ->whereIn('message_id', Message::query()->where('complex_id', $complex->id)->visibleTo($user)->select('id'))
            ->first();

        if ($poll === null || ! $poll->isClosed()) {
            throw DomainException::invalid('نظرسنجیِ بسته‌ی همین مجتمع را انتخاب کنید.', 'minutes.poll', ['message_poll_id' => ['نظرسنجیِ بسته‌ی همین مجتمع را انتخاب کنید.']]);
        }

        return $poll;
    }

    /** @return list<array{value: int, label: string}> */
    public function closedPollOptions(User $user, Complex $complex): array
    {
        return array_values(MessagePoll::query()
            ->whereNotNull('closes_at')->where('closes_at', '<=', now())
            ->whereIn('message_id', Message::query()->where('complex_id', $complex->id)->visibleTo($user)->select('id'))
            ->latest('id')->limit(50)->get(['id', 'question'])
            ->map(fn (MessagePoll $p) => ['value' => $p->id, 'label' => $p->question])->all());
    }

    /** @return array{question: string, closed: bool, totalVotes: int, weightLabel: string, options: list<array{label: string, votes: int, share: int}>}|null */
    public function pollResult(MeetingMinute $minute, User $viewer): ?array
    {
        $poll = $minute->poll;
        if ($poll === null) {
            return null;
        }

        $result = $this->polls->results($poll->load(['message', 'options', 'votes']), $viewer);

        return [
            'question' => $result['question'],
            'closed' => $result['isClosed'],
            'totalVotes' => $result['totalVotes'],
            'weightLabel' => $result['weightModeLabel'],
            'options' => array_map(fn (array $o) => ['label' => $o['label'], 'votes' => $o['votes'], 'share' => $o['share']], $result['options']),
        ];
    }

    public function attach(Complex $complex, string $type, int $id, UploadedFile $file, bool $restricted, User $actor): DocumentAttachment
    {
        return Uploads::keepIf($file, self::STORAGE.'/'.$complex->id, function (string $path) use ($complex, $type, $id, $file, $restricted, $actor): DocumentAttachment {
            $row = new DocumentAttachment(['subject_type' => $type, 'subject_id' => $id, 'attachment_path' => $path, 'attachment_name' => Uploads::safeOriginalName($file), 'is_restricted' => $restricted, 'uploaded_by' => $actor->id]);
            $row->forceFill(['complex_id' => $complex->id])->save();

            return $row;
        });
    }

    /** @return list<array{id: int, name: string, restricted: bool, hidden: bool, url: string}> */
    public function attachmentsFor(string $type, int $id, string $urlPrefix, bool $seesRestricted, bool $seesHidden): array
    {
        return array_values(DocumentAttachment::query()->where('subject_type', $type)->where('subject_id', $id)
            ->when(! $seesRestricted, fn ($q) => $q->where('is_restricted', false))
            ->when(! $seesHidden, fn ($q) => $q->whereNull('hidden_at'))
            ->orderBy('id')->get()
            ->map(fn (DocumentAttachment $a) => [
                'id' => $a->id,
                'name' => $a->attachment_name,
                'restricted' => $a->is_restricted,
                'hidden' => $a->hidden_at !== null,
                'url' => $urlPrefix.'/attachments/'.$a->id,
            ])->all());
    }

    public static function date(?string $value): ?string
    {
        return $value === null ? null : Jalali::date($value);
    }
}
