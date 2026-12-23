<?php

namespace App\Services\Account;

use App\Enums\SmsTemplate;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Http\Resources\InvitationPresenter;
use App\Models\Complex;
use App\Models\ComplexInvitation;
use App\Models\Unit;
use App\Models\User;
use App\Services\Sms\ChargeReminderCampaign;
use App\Services\Sms\SmsManager;
use App\Support\Audit;
use App\Support\Phone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * دعوت به چند شماره (۱۴/۵؛ سندِ مدیر ۸.۴) و عملِ گروهی روی درخواست‌های عضویت (۸.۳).
 *
 * قاعده‌ی هر دو: **نتیجه‌ی هر ردیف جدا**. شکستِ یکی بقیه را برنمی‌گرداند و گزارشِ موفقیتِ کاذب نمی‌دهد.
 *
 * پیامکِ دعوت اختیاری است و فقط با مجوز و سهمیه‌ی پلن: یک بار ارسال به این گروه یک واحد از سهمیه‌ی ماهانه است (۱۴/۲-پ۹،
 * همان `SmsCampaign`). 🔴 توکن هرگز در پیامک نیست: گیرنده با همان شماره وارد می‌شود و دعوت در داشبوردش هست؛ پیوندِ شخصی فقط
 * یک بار به مدیر نشان داده می‌شود. «پیامک رفت» یعنی پیامک رفت، نه این‌که عضو شد.
 */
final class BulkInvitations
{
    /** سقفِ خانه‌هایی که مدیر دستی پر می‌کند (سند: «آن را خودت بر حسب نیاز تعیین کن») */
    public const MAX_ROWS = 20;

    /** سقفِ یک ارسال از فایلِ اکسل: ۲۵۰ واحد با مالک و مستأجر */
    public const MAX_IMPORT = 500;

    public function __construct(
        private readonly Membership $membership,
        private readonly ManagerAuthority $authority,
        private readonly ChargeReminderCampaign $campaign,
        private readonly SmsManager $sms,
    ) {}

    /** چرا مدیر نمی‌تواند پیامکِ دعوت بفرستد — یا null */
    public function smsBlocker(Complex $complex, User $manager): ?string
    {
        if (! $manager->isSuperAdmin() && ! $this->authority->isPrimary($manager, $complex->id)) {
            return 'ارسالِ پیامک فقط با مدیرِ اصلیِ مجتمع است.';
        }

        return $this->campaign->quotaReason($complex);
    }

    /**
     * @param  list<array{phone: string, role?: string, unit_id?: int|string|null}>  $rows
     * @return array{results: list<array<string, mixed>>, invited: int, failed: int, smsNote: string|null}
     */
    public function invite(Complex $complex, User $manager, array $rows, bool $withSms): array
    {
        $seen = [];
        $results = [];

        foreach ($rows as $row) {
            $phone = Phone::normalize((string) $row['phone']);
            $result = ['phone' => $phone !== '' ? $phone : (string) $row['phone'], 'status' => 'failed', 'message' => null, 'link' => null, 'sms' => 'not_requested'];

            if (preg_match('/^09\d{9}$/', $phone) !== 1) {
                $results[] = [...$result, 'status' => 'invalid', 'message' => 'شماره‌ی موبایل معتبر نیست.'];

                continue;
            }
            if (isset($seen[$phone])) {
                $results[] = [...$result, 'status' => 'duplicate', 'message' => 'این شماره در همین فهرست تکراری است؛ یک دعوت ساخته شد.'];

                continue;
            }
            $seen[$phone] = true;

            $unit = isset($row['unit_id']) ? Unit::query()->find((int) $row['unit_id']) : null;
            if ($unit === null && isset($row['unit_id'])) {
                $results[] = [...$result, 'message' => 'این واحد در این مجتمع نیست.'];

                continue;
            }

            try {
                [$invitation, $token] = $this->membership->invite($complex, $phone, UserRole::from($row['role'] ?? UserRole::Owner->value), $unit, $manager);
                Audit::log('invitation.sent', 'ارسال دعوت به شماره', $invitation, ['phone' => $invitation->phone, 'role' => $invitation->role->value, 'bulk' => true]);
                $results[] = [...$result, 'status' => 'invited', 'message' => 'دعوت ساخته شد.', 'link' => InvitationPresenter::link($token)];
            } catch (DomainException $e) {
                $results[] = [...$result, 'message' => $e->getMessage()];
            } catch (ValidationException $e) {
                $results[] = [...$result, 'message' => $e->validator->errors()->first()];
            } catch (Throwable $e) {
                report($e);
                $results[] = [...$result, 'message' => 'ساختِ این دعوت ممکن نشد.'];
            }
        }

        $invited = array_values(array_filter($results, fn (array $r) => $r['status'] === 'invited'));
        $smsNote = $withSms && $invited !== [] ? $this->deliver($complex, $manager, $results) : null;

        return ['results' => $results, 'invited' => count($invited), 'failed' => count($results) - count($invited), 'smsNote' => $smsNote];
    }

    /**
     * @param  list<array{id: int, role?: string, unit_id?: int|string|null}>  $items
     * @return array{results: list<array<string, mixed>>, succeeded: int, failed: int}
     */
    public function approveRequests(Complex $complex, array $items): array
    {
        return $this->eachRequest($complex, array_column($items, null, 'id'), function (ComplexInvitation $request, array $item): void {
            $unit = isset($item['unit_id']) ? Unit::query()->find((int) $item['unit_id']) : null;
            if ($unit === null && isset($item['unit_id'])) {
                throw DomainException::invalid('واحدِ انتخاب‌شده در این مجتمع نیست.', 'membership.unit_required');
            }
            $this->membership->approveRequest($request, UserRole::from($item['role'] ?? UserRole::Owner->value), $unit);
            Audit::log('join_request.approved', 'تایید درخواست پیوستن', $request, ['unit_id' => $unit?->id, 'bulk' => true]);
        });
    }

    /**
     * @param  list<int>  $ids
     * @return array{results: list<array<string, mixed>>, succeeded: int, failed: int}
     */
    public function rejectRequests(Complex $complex, array $ids): array
    {
        $items = array_combine($ids, array_map(fn (int $id) => ['id' => $id], $ids));

        return $this->eachRequest($complex, $items, function (ComplexInvitation $request): void {
            $this->membership->rejectRequest($request);
            Audit::log('join_request.rejected', 'رد درخواست پیوستن', $request, ['complex_id' => $request->complex_id, 'bulk' => true]);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  callable(ComplexInvitation, array<string, mixed>): void  $act
     * @return array{results: list<array<string, mixed>>, succeeded: int, failed: int}
     */
    private function eachRequest(Complex $complex, array $items, callable $act): array
    {
        $requests = ComplexInvitation::query()->where('complex_id', $complex->id)->requests()
            ->with('user:id,name')->whereIn('id', array_keys($items))->get()->keyBy('id');
        $results = [];

        foreach ($items as $id => $item) {
            $request = $requests[$id] ?? null;
            $row = ['id' => (int) $id, 'name' => $request?->user?->name, 'ok' => false, 'message' => null];

            if ($request === null) {
                // درخواستِ مجتمعِ دیگر همان پاسخِ «نیست» را دارد
                $results[] = [...$row, 'message' => 'این درخواست پیدا نشد.'];

                continue;
            }

            try {
                $act($request, $item);
                $results[] = [...$row, 'ok' => true, 'message' => 'انجام شد.'];
            } catch (DomainException $e) {
                $results[] = [...$row, 'message' => $e->getMessage()];
            } catch (ValidationException $e) {
                $results[] = [...$row, 'message' => $e->validator->errors()->first()];
            } catch (Throwable $e) {
                report($e);
                $results[] = [...$row, 'message' => 'انجامِ این مورد ممکن نشد.'];
            }
        }

        $succeeded = count(array_filter($results, fn (array $r) => $r['ok']));

        return ['results' => $results, 'succeeded' => $succeeded, 'failed' => count($results) - $succeeded];
    }

    /**
     * ردیفِ سهمیه پیش از اولین پیامک (همان ترتیبِ `ChargeReminderCampaign::send`).
     *
     * @param  list<array<string, mixed>>  $results
     */
    private function deliver(Complex $complex, User $manager, array &$results): ?string
    {
        $blocked = $this->smsBlocker($complex, $manager);
        $targets = array_keys(array_filter($results, fn (array $r) => $r['status'] === 'invited'));

        if ($blocked === null) {
            try {
                $campaign = $this->campaign->consume($complex, $manager, count($targets), SmsTemplate::Invitation->title());
            } catch (UniqueConstraintViolationException) {
                $blocked = 'همین حالا پیامکِ دیگری از سهمیه فرستاده شد؛ وضعیت را دوباره ببینید.';
            }
        }

        if ($blocked !== null) {
            foreach ($targets as $i) {
                $results[$i]['sms'] = 'skipped';
            }

            return $blocked;
        }

        // فقط نشانیِ سایت: توکن در پیامک نیست و مقدارِ هر متغیر کوتاه می‌ماند (`SmsTemplate::MAX_VALUE`)
        $site = (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: config('app.url'));
        $delivered = 0;
        foreach ($targets as $i) {
            $ok = false;
            try {
                $ok = $this->sms->sendTemplate((string) $results[$i]['phone'], SmsTemplate::Invitation, ['complex' => $complex->name, 'link' => $site]);
            } catch (Throwable $e) {
                report($e);
            }
            $results[$i]['sms'] = $ok ? 'sent' : 'failed';
            $delivered += $ok ? 1 : 0;
        }
        $campaign->update(['delivered' => $delivered, 'failed' => count($targets) - $delivered]);

        return null;
    }
}
