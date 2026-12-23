<?php

namespace App\Models;

use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;

/**
 * تخفیفِ یک مدتِ اشتراک (۱۶/۱۲). فقط `PriceBook` می‌نویسد و فقط `UnitPricing` می‌خواند.
 *
 * @property int $id
 * @property int $months
 * @property int $percent
 */
class TermDiscount extends Model
{
    use NeverDeleted;

    protected $fillable = ['months', 'percent'];

    protected function casts(): array
    {
        return ['months' => 'integer', 'percent' => 'integer'];
    }
}
