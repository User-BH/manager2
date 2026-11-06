<?php

namespace App\Http\Controllers\Api\System;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Jobs\BuildPlatformExport;
use App\Models\PlatformExport;
use App\Support\Audit;
use App\Support\Jalali;
use App\Support\PrivateFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * خروجیِ کاملِ پلتفرم (۱۴/۹؛ سند ۶۰–۶۲): درخواست و دانلود با تأییدِ دوباره و audit؛ فایلِ خصوصی با عمرِ محدود، نه نشانیِ عمومی. هم‌زمان فقط یکی ساخته می‌شود.
 */
class PlatformExportController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => PlatformExport::query()->with('creator:id,name')->latest('id')->limit(20)->get()->map(fn (PlatformExport $e) => [
            'id' => $e->id,
            'status' => $e->status,
            'statusLabel' => self::label($e),
            'size' => $e->size,
            'checksum' => $e->checksum,
            'files' => array_map(fn (array $f) => ['file' => $f['file'], 'rows' => $f['rows']], $e->manifest['files'] ?? []),
            'schemaVersion' => $e->manifest['schemaVersion'] ?? null,
            'error' => $e->error,
            'by' => $e->creator?->name,
            'createdAt' => $e->created_at ? Jalali::dateTime($e->created_at) : null,
            'expiresAt' => $e->expires_at ? Jalali::dateTime($e->expires_at) : null,
            'canDownload' => self::downloadable($e),
        ])->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        if (PlatformExport::query()->whereIn('status', [PlatformExport::PENDING, PlatformExport::RUNNING])->exists()) {
            throw DomainException::conflict('خروجیِ دیگری در حال ساخت است.', 'platform_export.running');
        }

        $export = PlatformExport::query()->create(['created_by' => $request->user()->id]);
        Audit::log('platform_export.requested', 'درخواستِ خروجیِ کاملِ پلتفرم', $export);
        BuildPlatformExport::dispatch($export->id);

        return response()->json(['message' => 'خروجی در صف است؛ وضعیتش همین‌جا به‌روز می‌شود.', 'id' => $export->id], 201);
    }

    public function download(PlatformExport $export): StreamedResponse
    {
        abort_unless(self::downloadable($export), 404);
        Audit::log('platform_export.downloaded', 'دانلودِ خروجیِ کاملِ پلتفرم', $export);

        return Storage::disk(PrivateFiles::name())->download((string) $export->path, 'sakena-export-'.$export->id.'.zip', ['Cache-Control' => 'private, no-store']);
    }

    private static function downloadable(PlatformExport $e): bool
    {
        return $e->status === PlatformExport::COMPLETED && $e->path !== null && $e->expires_at !== null && $e->expires_at->isFuture();
    }

    private static function label(PlatformExport $e): string
    {
        return match ($e->status) {
            PlatformExport::PENDING => 'در صف',
            PlatformExport::RUNNING => 'در حال ساخت',
            PlatformExport::COMPLETED => self::downloadable($e) ? 'آماده' : 'منقضی',
            PlatformExport::FAILED => 'ناموفق',
            default => 'منقضی',
        };
    }
}
