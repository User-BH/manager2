<?php

namespace App\Services\Operations;

use App\Models\Complex;
use App\Models\ComplexFile;
use App\Models\User;
use App\Services\Messenger\AttachmentPolicy;
use App\Support\Uploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/**
 * فایل‌های رکوردهای مجتمع (۱۶/۱۰): تصویر، ویدیو و سند با توضیح.
 *
 * نوعِ فایل با همان سیاستِ پیام‌رسان سنجیده می‌شود (پسوند **و** محتوا؛ `AttachmentPolicy`)، نامِ روی دیسک تصادفی است و سرو
 * فقط از کنترلرِ همان بخش پس از مجوزِ خودش. سقف‌ها این‌جا کوچک‌ترند: این فایل‌ها با هر بازدیدِ صفحه بار می‌شوند.
 */
final class ComplexFiles
{
    /** کیلوبایت */
    public const LIMITS = ['image' => 10 * 1024, 'video' => 100 * 1024, 'file' => 25 * 1024];

    public const PER_RECORD = 20;

    public static function add(Complex $complex, string $ownerType, int $ownerId, UploadedFile $upload, ?string $description, User $by, ?int $folderId = null): ComplexFile
    {
        $kind = (string) AttachmentPolicy::kindOf($upload);

        return Uploads::keepIf($upload, 'operations/'.$complex->id, function (string $path) use ($complex, $ownerType, $ownerId, $upload, $description, $by, $kind, $folderId): ComplexFile {
            $file = new ComplexFile;
            $file->forceFill([
                'complex_id' => $complex->id, 'owner_type' => $ownerType, 'owner_id' => $ownerId, 'folder_id' => $folderId, 'kind' => $kind, 'path' => $path,
                'name' => Uploads::safeOriginalName($upload), 'size' => $upload->getSize() ?: 0, 'description' => $description, 'uploaded_by' => $by->id,
            ])->save();

            return $file;
        }, extension: strtolower($upload->getClientOriginalExtension()));
    }

    /**
     * فایل‌های زنده‌ی چند رکورد، یک کوئری.
     *
     * @param  list<int>  $ownerIds
     * @return Collection<int, \Illuminate\Database\Eloquent\Collection<int, ComplexFile>>
     */
    public static function of(Complex $complex, string $ownerType, array $ownerIds): Collection
    {
        return ComplexFile::query()->where('complex_id', $complex->id)->where('owner_type', $ownerType)
            ->whereIn('owner_id', $ownerIds)->whereNull('removed_at')->orderBy('id')->get()->groupBy('owner_id');
    }

    /** فایلِ زنده‌ی همین بخش در همین مجتمع، وگرنه «نیست» */
    public static function find(Complex $complex, string $ownerType, int $id): ComplexFile
    {
        return ComplexFile::query()->where('complex_id', $complex->id)->where('owner_type', $ownerType)->whereNull('removed_at')->findOrFail($id);
    }

    public static function remove(ComplexFile $file): void
    {
        $file->forceFill(['removed_at' => now()])->save();
    }

    /** با `?download=1` همیشه با نامِ اصلی دانلود می‌شود؛ بی آن، تصویر و ویدیو و PDF در خودِ صفحه باز می‌شوند */
    public static function serve(ComplexFile $file): Response
    {
        return Uploads::serveAttachment($file->path, $file->kind, $file->name, download: request()->boolean('download'));
    }

    /** @return array{id: int, kind: string, name: string, size: int, description: string|null, isPdf: bool, url: string} */
    public static function present(ComplexFile $file, string $base): array
    {
        return [
            'id' => $file->id,
            'kind' => $file->kind,
            'name' => $file->name,
            'size' => $file->size,
            'description' => $file->description,
            'isPdf' => str_ends_with(strtolower($file->path), '.pdf'),
            'url' => $base.'/'.$file->id,
        ];
    }
}
