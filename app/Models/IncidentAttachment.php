<?php

namespace App\Models;

use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * پیوستِ حادثه (۱۴/۶). پنهان می‌شود، نه حذف (سندِ مدیر ۲۰.۵).
 *
 * @property int $id
 * @property int $incident_id
 * @property string $attachment_path
 * @property string $attachment_name
 * @property int|null $uploaded_by
 * @property Carbon|null $hidden_at
 * @property int|null $hidden_by
 */
class IncidentAttachment extends Model
{
    use NeverDeleted;

    protected $fillable = ['incident_id', 'attachment_path', 'attachment_name', 'uploaded_by'];

    protected function casts(): array
    {
        return ['hidden_at' => 'datetime'];
    }
}
