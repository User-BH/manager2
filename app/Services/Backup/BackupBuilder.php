<?php

namespace App\Services\Backup;

use App\Models\AdSpace;
use App\Models\Amenity;
use App\Models\Backup;
use App\Models\BillBatch;
use App\Models\Complex;
use App\Models\ComplexFile;
use App\Models\ComplexGuard;
use App\Models\Contract;
use App\Models\ContractTerm;
use App\Models\DocumentAttachment;
use App\Models\DocumentFolder;
use App\Models\Expense;
use App\Models\GuardRating;
use App\Models\GuardShift;
use App\Models\Incident;
use App\Models\Income;
use App\Models\MeetingMinute;
use App\Models\OperationEvent;
use App\Models\OperationReport;
use App\Models\PeriodicService;
use App\Models\PhoneBookContact;
use App\Models\RentSchedule;
use App\Models\RuleEntry;
use App\Models\ServiceRating;
use App\Models\UnitRent;
use App\Services\Documents\ContractShelves;
use App\Support\PrivateFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * ساختِ فایلِ نسخه‌ی پشتیبان.
 *
 * ─── چرا از کنترلر بیرون آمد ───────────────────────────────────────────────
 * این منطق در دو کنترلر (مجتمع و سیستم) بود و هر دو همان کار را با کدِ
 * جداگانه انجام می‌دادند. حالا که همین کار باید از داخلِ Job هم صدا زده شود،
 * ماندنش در کنترلر یعنی سه نسخه.
 *
 * ─── نکته‌ی حافظه ──────────────────────────────────────────────────────────
 * بکاپِ سیستم همه‌ی ردیف‌های ۳۲ جدول را می‌خواند. روی داده‌ی واقعی این
 * می‌تواند صدها مگابایت حافظه بگیرد، و دقیقاً به همین دلیل باید در صف اجرا
 * شود نه در چرخه‌ی درخواست: آنجا `max_execution_time` و حافظه‌ی PHP-FPM
 * محدودند و شکستش به‌صورتِ ۵۰۰ به کاربر می‌رسد.
 */
class BackupBuilder
{
    /**
     * پرکردنِ یک رکوردِ `pending` با فایلِ ساخته‌شده.
     *
     * رکورد از قبل ساخته شده تا کاربر بلافاصله ببیندش («در حال ساخت»)؛ اینجا
     * فقط کامل می‌شود. اگر کاری خطا بدهد، وضعیت `failed` می‌شود و رکورد
     * می‌ماند — پاک‌کردنش یعنی کاربر هرگز نمی‌فهمد چه شد.
     */
    public function fill(Backup $backup): Backup
    {
        $snapshot = $backup->type === 'full'
            ? $this->systemSnapshot()
            : $this->complexSnapshot($backup->complex);

        $name = $backup->type === 'full'
            ? 'backup-system-'.now()->format('Ymd-His').'-'.Str::random(6)
            : 'backup-complex-'.$backup->complex_id.'-'.now()->format('Ymd-His');

        $path = "backups/{$name}.json";

        /*
         * فایل رمزگذاری می‌شود (R20).
         *
         * ممیزی نشان داد بکاپِ سیستم همه‌ی هشِ رمزها، رمزِ درگاه بانکی و کلیدِ
         * پیامک را به‌صورتِ متنِ ساده در خود دارد؛ یعنی یک فایلِ بکاپ که از
         * سرور بیرون برود، عملاً کلِ سامانه است.
         */
        PrivateFiles::disk()->put($path, BackupCipher::seal($snapshot));

        $backup->update([
            'status' => 'completed',
            'disk' => PrivateFiles::name(),
            'path' => $path,
            'size' => PrivateFiles::disk()->size($path),
        ]);

        return $backup->refresh();
    }

    /**
     * @return array<string, mixed>
     */
    private function systemSnapshot(): array
    {
        $data = [];

        foreach (BackupManifest::TABLES as $table) {
            if (Schema::hasTable($table)) {
                $data[$table] = DB::table($table)->get()->map(fn ($row) => (array) $row)->all();
            }
        }

        return [
            'meta' => ['generated_at' => now()->toIso8601String(), 'type' => 'full'],
            'tables' => $data,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function complexSnapshot(Complex $complex): array
    {
        $private = Contract::query()->where('complex_id', $complex->id)->where('is_private', true)->select('id');

        return [
            'meta' => ['generated_at' => now()->toIso8601String(), 'complex_id' => $complex->id],
            'complex' => $complex->toArray(),
            'buildings' => $complex->buildings()->get()->toArray(),
            'units' => $complex->units()->with('residents')->get()->toArray(),
            // رمزها هرگز داخل فایلِ بکاپ نمی‌روند
            // اعضای فعال از عضویت (۱۰/۳)؛ ستونِ واسط جزوِ ردیفِ کاربر نیست
            'users' => $complex->users()->get()->makeHidden(['password', 'pivot'])->toArray(),
            'charge_rules' => DB::table('charge_rules')->where('complex_id', $complex->id)->get()->map(fn (object $row) => (array) $row)->all(),
            // در انتظار و ردشده هم (۱۴/۱): پشتیبان کلِ داده است، نه نمای مالی
            'expenses' => $complex->expenses()->withoutGlobalScope(Expense::APPROVAL_SCOPE)->get()->toArray(),
            // ابطال‌شده‌ها هم (۱۴/۳)
            'incomes' => $complex->incomes()->withoutGlobalScope(Income::ACTIVE_SCOPE)->get()->toArray(),
            // ردیف‌های دستیِ صندوق (۱۴/۳) و مخاطبانِ دفترچه‌ی تلفن (۱۴/۵)
            'fund_entries' => DB::table('fund_entries')->where('complex_id', $complex->id)->get()->map(fn (object $row) => (array) $row)->all(),
            // شماره‌ای که خودِ واحد برای خودش نوشته مالِ مدیر نیست و در بکاپِ او نمی‌آید (۱۶/۶)
            'phone_book_contacts' => PhoneBookContact::query()->where('complex_id', $complex->id)->whereNull('owner_user_id')->get()->toArray(),
            // عملیاتِ مجتمع (۱۴/۶)
            'periodic_services' => PeriodicService::query()->where('complex_id', $complex->id)->get()->toArray(),
            'complex_guards' => ComplexGuard::query()->where('complex_id', $complex->id)->with('people')->get()->toArray(),
            'guard_shifts' => GuardShift::query()->where('complex_id', $complex->id)->get()->toArray(),
            'incidents' => Incident::query()->where('complex_id', $complex->id)->with(['attachments', 'messages', 'units:units.id', 'assignees:users.id', 'visibleUnits:units.id', 'people:users.id'])->get()->toArray(),
            'service_ratings' => ServiceRating::query()->where('complex_id', $complex->id)->get()->toArray(),
            'guard_ratings' => GuardRating::query()->where('complex_id', $complex->id)->get()->toArray(),
            // آیین‌نامه و مشاعات (۱۶/۱۰)
            'rule_entries' => RuleEntry::query()->where('complex_id', $complex->id)->get()->toArray(),
            'amenities' => Amenity::query()->where('complex_id', $complex->id)->with('bookings')->get()->toArray(),
            // قراردادها و تبلیغات (۱۶/۱۱)؛ پوشه و فایلِ خصوصیِ واحدها مالِ مدیر نیست و در پشتیبانِ او نمی‌آید
            'contract_terms' => ContractTerm::query()->where('complex_id', $complex->id)->get()->toArray(),
            'document_folders' => DocumentFolder::query()->where('complex_id', $complex->id)->where('shelf', '!=', ContractShelves::MINE)->get()->toArray(),
            'ad_spaces' => AdSpace::query()->where('complex_id', $complex->id)->with(['bookings.payments', 'reservations.orders'])->get()->toArray(),
            'complex_files' => ComplexFile::query()->where('complex_id', $complex->id)->where('owner_type', '!=', ContractShelves::MINE)->get()->toArray(),
            'operation_reports' => OperationReport::query()->where('complex_id', $complex->id)->get()->toArray(),
            // ⚠️ قراردادِ خصوصیِ مالک و مستأجر (واحد ۸۶) در پشتیبانِ مدیر نمی‌رود: نه ردیف، نه طرف‌ها، نه پیوست و نه تاریخچه
            'operation_events' => OperationEvent::query()->where('complex_id', $complex->id)
                ->whereNot(fn ($q) => $q->where('subject_type', 'contract')->whereIn('subject_id', $private))->get()->toArray(),
            'meeting_minutes' => MeetingMinute::query()->where('complex_id', $complex->id)->with(['versions.confirmations', 'signers', 'visibleUnits:units.id'])->get()->toArray(),
            'contracts' => Contract::query()->where('complex_id', $complex->id)->where('is_private', false)->with(['versions', 'parties'])->get()->toArray(),
            'document_attachments' => DocumentAttachment::query()->where('complex_id', $complex->id)
                ->whereNot(fn ($q) => $q->where('subject_type', DocumentAttachment::CONTRACT)->whereIn('subject_id', $private))->get()->toArray(),
            // قبض‌های صادرشده‌ی مدیر و فایل‌هایشان (۱۶/۸)؛ هر ردیفِ `bills` سهمِ یک واحد از یکی از این‌هاست
            // دفترِ هزینه و درآمدِ خودِ واحدها این‌جا نیست: مالِ خودشان است و مدیر این فایل را دانلود می‌کند
            'unit_rents' => UnitRent::query()->where('complex_id', $complex->id)->get()->toArray(),
            'rent_schedules' => RentSchedule::query()->where('complex_id', $complex->id)->get()->toArray(),
            'bill_batches' => BillBatch::query()->where('complex_id', $complex->id)->with('files')->get()->toArray(),
            'bills' => $complex->bills()->get()->toArray(),
            'payments' => $complex->payments()->get()->toArray(),
            'announcements' => $complex->announcements()->with(['visibleUnits:units.id', 'people:users.id'])->get()->toArray(),
        ];
    }
}
