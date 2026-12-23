<?php

namespace App\Models;

use App\Enums\ContactCategory;
use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * مخاطبِ غیرِ عضوِ دفترچه‌ی تلفن (۱۴/۵): نگهبان، سرویس‌دهنده، شماره‌ی ضروری. غیرفعال می‌شود، نه حذف (سندِ واحد ۲۴).
 *
 * @property int $id
 * @property int $complex_id
 * @property ContactCategory $category
 * @property string $name
 * @property string $phone
 * @property string|null $title
 * @property string|null $hours
 * @property string|null $note
 * @property bool $is_active
 * @property Carbon|null $deactivated_at
 * @property int|null $deactivated_by
 * @property int|null $created_by
 * @property int|null $owner_user_id شماره‌ی شخصیِ همین واحد (۱۶/۶)؛ null یعنی مخاطبِ خودِ مجتمع
 */
class PhoneBookContact extends Model
{
    use BelongsToComplex, NeverDeleted;

    protected $fillable = ['category', 'name', 'phone', 'title', 'hours', 'note', 'created_by'];

    protected function casts(): array
    {
        return [
            'category' => ContactCategory::class,
            'is_active' => 'boolean',
            'deactivated_at' => 'datetime',
        ];
    }
}
