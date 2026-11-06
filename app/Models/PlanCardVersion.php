<?php

namespace App\Models;

use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * نسخه‌ی متنِ نمایشیِ کارتِ پلن (۱۴/۹؛ سند ۹–۱۱). فقط نمایش است: دسترسیِ واقعی همیشه از `Entitlements` می‌آید.
 *
 * @property int $id
 * @property int $plan_id
 * @property int $number
 * @property string $status
 * @property string $title
 * @property string|null $description
 * @property string|null $badge
 * @property list<string> $items
 * @property int $sort_order
 * @property string|null $note
 * @property int|null $created_by
 * @property int|null $published_by
 * @property Carbon|null $published_at
 * @property Carbon|null $created_at
 */
class PlanCardVersion extends Model
{
    use NeverDeleted;

    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const ARCHIVED = 'archived';

    protected $fillable = ['plan_id', 'number', 'title', 'description', 'badge', 'items', 'sort_order', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['items' => 'array', 'number' => 'integer', 'sort_order' => 'integer', 'published_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
