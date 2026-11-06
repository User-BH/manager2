<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * شمارِ روزانه‌ی بازدیدِ یک مقاله (۱۴/۹؛ سند ۴۶). `BlogViews` تعریفش را می‌گوید؛ بازدیدکننده‌ی یکتا نیست.
 *
 * @property int $id
 * @property int $blog_post_id
 * @property Carbon $day
 * @property int $views
 */
class BlogPostView extends Model
{
    public $timestamps = false;

    protected $fillable = ['blog_post_id', 'day', 'views'];

    protected function casts(): array
    {
        return ['day' => 'date', 'views' => 'integer'];
    }
}
