<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Jobs\BuildUnitExport;
use App\Models\UnitExport;
use App\Services\Units\UnitExportContents;
use App\Support\Audit;
use App\Support\Jalali;
use App\Support\PrivateFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * خروجیِ اطلاعاتِ واحد (۱۴/۱۱؛ سندِ واحد ۱۱۴–۱۱۹). هر کس فقط بسته‌ی خودش را در همین مجتمع می‌بیند؛ بسته‌ی دیگری ۴۰۴
 * است. ساختن با تأییدِ رمز و دانلود فقط تا هفت روز. Restore عمداً نیست: تاریخچه‌ی مالی با فایل بازنویسی نمی‌شود.
 */
class UnitExportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        UnitExport::query()->ownedBy($request->user(), $this->requireComplex()->id)->failStale();

        $rows = UnitExport::query()->ownedBy($request->user(), $this->requireComplex()->id)->latest('id')->limit(10)->get();

        return response()->json([
            'data' => $rows->map(fn (UnitExport $e) => [
                'id' => $e->id,
                'status' => $e->status,
                'statusLabel' => self::label($e),
                'size' => $e->size,
                'sizeLabel' => $e->size ? Jalali::digits(max(1, (int) ceil($e->size / 1024))).' کیلوبایت' : null,
                'counts' => $e->manifest['counts'] ?? null,
                'createdAt' => $e->created_at ? Jalali::dateTime($e->created_at) : null,
                'expiresAt' => $e->expires_at ? Jalali::dateTime($e->expires_at) : null,
                'canDownload' => $e->downloadable(),
            ])->values(),
            'keepDays' => UnitExport::KEEP_DAYS,
            'rowLimit' => UnitExportContents::LIMIT,
            'excluded' => UnitExportContents::EXCLUDED,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $complexId = $this->requireComplex()->id;
        $user = $request->user();

        UnitExport::query()->ownedBy($user, $complexId)->failStale();

        if (UnitExport::query()->ownedBy($user, $complexId)->whereIn('status', [UnitExport::PENDING, UnitExport::RUNNING])->exists()) {
            throw DomainException::conflict('خروجیِ دیگری برای شما در حال ساخت است.', 'unit_export.running');
        }

        $export = UnitExport::query()->create(['user_id' => $user->id, 'complex_id' => $complexId]);
        Audit::log('unit_export.requested', 'درخواستِ خروجیِ اطلاعاتِ واحد', $export);
        BuildUnitExport::dispatch($export->id);

        return response()->json(['message' => 'خروجی در صف است؛ وضعیتش همین‌جا به‌روز می‌شود.', 'id' => $export->id], 202);
    }

    public function download(Request $request, int $export): StreamedResponse
    {
        $row = UnitExport::query()->ownedBy($request->user(), $this->requireComplex()->id)->findOrFail($export);
        abort_unless($row->downloadable(), 404);
        Audit::log('unit_export.downloaded', 'دانلودِ خروجیِ اطلاعاتِ واحد', $row);

        return Storage::disk(PrivateFiles::name())->download((string) $row->path, 'sakena-unit-export-'.$row->id.'.zip');
    }

    private static function label(UnitExport $e): string
    {
        return match ($e->status) {
            UnitExport::PENDING => 'در صف',
            UnitExport::RUNNING => 'در حال ساخت',
            UnitExport::COMPLETED => $e->downloadable() ? 'آماده' : 'منقضی',
            UnitExport::FAILED => 'ناموفق',
            default => 'منقضی',
        };
    }
}
