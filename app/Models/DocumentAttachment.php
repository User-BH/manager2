<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * پیوستِ صورت‌جلسه یا قرارداد (۱۴/۷). پنهان می‌شود، نه حذف (واحد ۸۲، ۸۸).
 *
 * @property int $id
 * @property int $complex_id
 * @property string $subject_type
 * @property int $subject_id
 * @property string $attachment_path
 * @property string $attachment_name
 * @property bool $is_restricted
 * @property int|null $uploaded_by
 * @property Carbon|null $hidden_at
 * @property int|null $hidden_by
 */
class DocumentAttachment extends Model
{
    use BelongsToComplex, NeverDeleted;

    public const MINUTE = 'minute';

    public const CONTRACT = 'contract';

    protected $fillable = ['subject_type', 'subject_id', 'attachment_path', 'attachment_name', 'is_restricted', 'uploaded_by'];

    protected function casts(): array
    {
        return ['is_restricted' => 'boolean', 'hidden_at' => 'datetime'];
    }
}
