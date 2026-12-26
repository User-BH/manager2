<?php

namespace App\Models;

use App\Enums\ResidentRelation;
use App\Models\Concerns\BelongsToComplex;
use App\Support\Information\UnitNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * آن‌چه خودِ مالک یا مستأجر درباره‌ی واحدش نوشته (مرحلهٔ ۱۶ · فاز ۵) — جدا از «اطلاعاتِ ثبت‌شده» ِ مدیر روی `units`.
 * فقط `UnitDeclarations` می‌نویسدش.
 *
 * @property int $id
 * @property int $complex_id
 * @property int $user_id
 * @property int|null $unit_id
 * @property ResidentRelation $relation
 * @property string $unit_number
 * @property array<string, mixed> $details
 * @property Carbon|null $updated_at
 */
class UnitDeclaration extends Model
{
    use BelongsToComplex;

    protected $fillable = ['complex_id', 'user_id', 'unit_id', 'relation', 'unit_number', 'details'];

    protected function casts(): array
    {
        return ['relation' => ResidentRelation::class, 'details' => 'array'];
    }

    /** این نوشته درباره‌ی همین واحد است؟ پیوند، وگرنه همان شماره و حرف (`UnitNumber`) */
    public function describes(Unit $unit): bool
    {
        return $this->unit_id !== null ? $this->unit_id === $unit->id : UnitNumber::key($this->unit_number) === UnitNumber::key($unit->unit_number);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
