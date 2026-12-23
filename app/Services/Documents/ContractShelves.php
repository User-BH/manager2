<?php

namespace App\Services\Documents;

use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\Complex;
use App\Models\ComplexFile;
use App\Models\ComplexMembership;
use App\Models\DocumentFolder;
use App\Models\User;
use App\Services\Account\ManagerAuthority;
use App\Services\Operations\ComplexFiles;
use App\Support\Jalali;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * قفسه‌های قرارداد (۱۶/۱۱): پوشه‌ی چندسطحی و فایل با توضیح، «مثل پوشه‌هایی که در کامپیوتر درست می‌کنیم».
 *
 *   person-<حساب>   قراردادهای یک نفر با مدیر — فقط مدیرِ اصلی.
 *   general         «قراردادهای دیگر» ِ مدیر — فقط مدیرِ اصلی.
 *   mine            پوشه‌های خودِ واحد — فقط خودش؛ مدیر نه می‌بیند، نه می‌شمارد، نه در پشتیبانش هست.
 *
 * 🔴 تنها راهِ رسیدن به پوشه و فایل `open()` است و هر شناسه‌ای در همان قفسه جست‌وجو می‌شود: شناسه‌ی درستِ قفسه‌ی دیگر «نیست».
 */
final class ContractShelves
{
    public const PERSON = 'contract';

    public const GENERAL = 'general';

    public const MINE = 'private';

    /** سقفِ هر قفسه؛ برای پوشه‌بندیِ واقعی بیش از کافی و برای پرکردنِ دیسک کم */
    public const MAX_FOLDERS = 200;

    public const MAX_FILES = 500;

    public const MAX_DEPTH = 10;

    public function __construct(private readonly ManagerAuthority $authority) {}

    /** @return array{0: string, 1: int} نوع و صاحبِ قفسه، پس از سنجشِ مجوز */
    public function open(Complex $complex, User $user, string $shelf): array
    {
        if ($shelf === 'mine') {
            // قفسه‌ی شخصی مالِ مالک و مستأجر است؛ مدیر چنین قفسه‌ای ندارد
            abort_unless(in_array($user->role, [UserRole::Owner, UserRole::Tenant], true), 404);

            return [self::MINE, $user->id];
        }

        abort_unless($user->isAdmin() && ($user->isSuperAdmin() || $this->authority->isPrimary($user, $complex->id)), 403);
        if ($shelf === 'general') {
            return [self::GENERAL, $complex->id];
        }

        abort_unless(preg_match('/^person-([1-9]\d{0,17})$/', $shelf, $match) === 1, 404);
        $person = (int) $match[1];
        // رفته‌ها هم: پایانِ عضویت قراردادهای کسی را نابود نمی‌کند
        abort_unless(ComplexMembership::query()->where('complex_id', $complex->id)->where('user_id', $person)->exists(), 404);

        return [self::PERSON, $person];
    }

    /**
     * محتوای یک پوشه (یا ریشه): مسیر، زیرپوشه‌ها با شمارِ محتوا، و فایل‌ها.
     *
     * @param  array{0: string, 1: int}  $shelf
     * @return array{path: list<array{id: int, name: string}>, folders: list<array<string, mixed>>, files: list<array<string, mixed>>}
     */
    public function listing(Complex $complex, array $shelf, ?int $folder, string $urlBase): array
    {
        $path = $folder === null ? [] : $this->path($complex, $shelf, $this->folder($complex, $shelf, $folder));
        $folders = $this->folders($complex, $shelf)->where('parent_id', $folder)->orderBy('name')->orderBy('id')->get();
        $children = $this->folders($complex, $shelf)->whereIn('parent_id', $folders->modelKeys())->selectRaw('parent_id, count(*) as total')->groupBy('parent_id')->pluck('total', 'parent_id');
        $files = $this->files($complex, $shelf)->whereIn('folder_id', $folders->modelKeys())->selectRaw('folder_id, count(*) as total')->groupBy('folder_id')->pluck('total', 'folder_id');

        return [
            'path' => $path,
            'folders' => array_values($folders->map(fn (DocumentFolder $f) => [
                'id' => $f->id, 'name' => $f->name,
                'items' => (int) ($children[$f->id] ?? 0) + (int) ($files[$f->id] ?? 0),
            ])->all()),
            'files' => array_values($this->files($complex, $shelf)->where('folder_id', $folder)->orderByDesc('id')->get()->map(fn (ComplexFile $f) => [
                ...ComplexFiles::present($f, $urlBase),
                'addedAt' => $f->created_at ? Jalali::dateTime($f->created_at) : null,
            ])->all()),
        ];
    }

    /** @param  array{0: string, 1: int}  $shelf */
    public function createFolder(Complex $complex, array $shelf, string $name, ?int $parent, User $by): DocumentFolder
    {
        return DB::transaction(function () use ($complex, $shelf, $name, $parent, $by): DocumentFolder {
            $this->lock($complex);
            $depth = $parent === null ? 0 : count($this->path($complex, $shelf, $this->folder($complex, $shelf, $parent)));
            if ($depth >= self::MAX_DEPTH) {
                throw DomainException::invalid('پوشه بیش از این تو در تو نمی‌شود.', 'contracts.too_deep', ['name' => ['پوشه بیش از این تو در تو نمی‌شود.']]);
            }
            if ($this->folders($complex, $shelf)->count() >= self::MAX_FOLDERS) {
                throw DomainException::conflict('تعدادِ پوشه‌های این بخش به سقف رسیده است.', 'contracts.full');
            }
            $this->assertFreeName($complex, $shelf, $name, $parent);

            $folder = new DocumentFolder;
            $folder->forceFill(['complex_id' => $complex->id, 'shelf' => $shelf[0], 'owner_id' => $shelf[1], 'parent_id' => $parent, 'name' => $name, 'created_by' => $by->id])->save();

            return $folder;
        }, attempts: 3);
    }

    /** @param  array{0: string, 1: int}  $shelf */
    public function renameFolder(Complex $complex, array $shelf, int $id, string $name): void
    {
        DB::transaction(function () use ($complex, $shelf, $id, $name): void {
            $this->lock($complex);
            $folder = $this->folder($complex, $shelf, $id);
            if ($folder->name !== $name) {
                $this->assertFreeName($complex, $shelf, $name, $folder->parent_id);
                $folder->forceFill(['name' => $name])->save();
            }
        }, attempts: 3);
    }

    /**
     * حذفِ پوشه با هر چه درونش است؛ ردیف‌ها می‌مانند و فقط از قفسه برداشته می‌شوند.
     *
     * @param  array{0: string, 1: int}  $shelf
     * @return int شمارِ فایل‌هایی که با پوشه رفتند
     */
    public function removeFolder(Complex $complex, array $shelf, int $id): int
    {
        return DB::transaction(function () use ($complex, $shelf, $id): int {
            $this->lock($complex);
            $ids = [$this->folder($complex, $shelf, $id)->id];
            for ($level = $ids; $level !== []; $ids = [...$ids, ...$level]) {
                $level = array_values(array_diff($this->folders($complex, $shelf)->whereIn('parent_id', $level)->pluck('id')->all(), $ids));
            }
            $files = $this->files($complex, $shelf)->whereIn('folder_id', $ids)->update(['removed_at' => now()]);
            $this->folders($complex, $shelf)->whereIn('id', $ids)->update(['removed_at' => now()]);

            return $files;
        }, attempts: 3);
    }

    /** @param  array{0: string, 1: int}  $shelf */
    public function addFile(Complex $complex, array $shelf, ?int $folder, UploadedFile $upload, ?string $description, User $by): ComplexFile
    {
        if ($folder !== null) {
            $this->folder($complex, $shelf, $folder);
        }
        if ($this->files($complex, $shelf)->count() >= self::MAX_FILES) {
            throw DomainException::conflict('تعدادِ فایل‌های این بخش به سقف رسیده است.', 'contracts.full');
        }

        return ComplexFiles::add($complex, $shelf[0], $shelf[1], $upload, $description, $by, $folder);
    }

    /** @param  array{0: string, 1: int}  $shelf */
    public function file(Complex $complex, array $shelf, int $id): ComplexFile
    {
        return $this->files($complex, $shelf)->findOrFail($id);
    }

    /** @param  array{0: string, 1: int}  $shelf */
    public function folder(Complex $complex, array $shelf, int $id): DocumentFolder
    {
        return $this->folders($complex, $shelf)->findOrFail($id);
    }

    /**
     * از ریشه تا خودِ پوشه.
     *
     * @param  array{0: string, 1: int}  $shelf
     * @return list<array{id: int, name: string}>
     */
    private function path(Complex $complex, array $shelf, DocumentFolder $folder): array
    {
        $all = $this->folders($complex, $shelf)->get(['id', 'name', 'parent_id'])->keyBy('id');
        $path = [];
        for ($at = $folder; $at !== null && count($path) <= self::MAX_DEPTH; $at = $all->get($at->parent_id ?? 0)) {
            array_unshift($path, ['id' => $at->id, 'name' => $at->name]);
        }

        return $path;
    }

    /** @param  array{0: string, 1: int}  $shelf */
    private function assertFreeName(Complex $complex, array $shelf, string $name, ?int $parent): void
    {
        if ($this->folders($complex, $shelf)->where('parent_id', $parent)->where('name', $name)->exists()) {
            throw DomainException::invalid('پوشه‌ای با همین نام این‌جا هست.', 'contracts.duplicate_folder', ['name' => ['پوشه‌ای با همین نام این‌جا هست.']]);
        }
    }

    private function lock(Complex $complex): void
    {
        Complex::query()->whereKey($complex->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  array{0: string, 1: int}  $shelf
     * @return Builder<DocumentFolder>
     */
    private function folders(Complex $complex, array $shelf): Builder
    {
        return DocumentFolder::query()->where('complex_id', $complex->id)->where('shelf', $shelf[0])->where('owner_id', $shelf[1])->whereNull('removed_at');
    }

    /**
     * @param  array{0: string, 1: int}  $shelf
     * @return Builder<ComplexFile>
     */
    private function files(Complex $complex, array $shelf): Builder
    {
        return ComplexFile::query()->where('complex_id', $complex->id)->where('owner_type', $shelf[0])->where('owner_id', $shelf[1])->whereNull('removed_at');
    }
}
