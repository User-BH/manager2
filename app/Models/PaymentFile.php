<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * فایلِ دوم تا پنجمِ یک رسید («جزئیات ۲»، بندِ ۱۶)؛ نخستین فایل `payments.receipt_path` است. خصوصی؛ هر که رسید را می‌بیند این را
 * هم می‌بیند (`PaymentPolicy::viewReceipt`).
 *
 * @property int $id
 * @property int $complex_id
 * @property int $payment_id
 * @property string $path
 * @property string $name
 * @property Carbon|null $created_at
 */
class PaymentFile extends Model
{
    use BelongsToComplex, NeverDeleted;

    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    // مسیرِ دیسک هیچ‌وقت به پاسخ نمی‌رود
    protected $hidden = ['path'];
}
