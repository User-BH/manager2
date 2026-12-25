<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * یک ردیفِ آیین‌نامه (۱۶/۱۰): قانون، پست، یا ساعاتِ کاری. حذف یعنی `removed_at`؛ برای کسی دیده نمی‌شود ولی می‌ماند.
 *
 * @property int $id
 * @property int $complex_id
 * @property string $kind
 * @property string $title
 * @property string|null $body
 * @property array<int|string, array{from: string, to: string}>|null $hours
 * @property int|null $created_by
 * @property Carbon|null $removed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class RuleEntry extends Model
{
    use BelongsToComplex, NeverDeleted;

    public const RULE = 'rule';

    public const POST = 'post';

    public const HOURS = 'hours';

    /** سقف‌های هر قانون و پست («جزئیات ۱»، بندِ ۱۱) — همتای `RULE_LIMITS` در `rulesData.ts` */
    public const TITLE_MAX = 80;

    public const BODY_MAX = 1500;

    public const MAX_FILES = 5;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['hours' => 'array', 'removed_at' => 'datetime'];
    }
}
