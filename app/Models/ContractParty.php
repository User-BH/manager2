<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * طرفِ قرارداد: عکسِ لحظه‌ی ثبت؛ تغییرِ مالک یا مستأجرِ واحد آن را عوض نمی‌کند (مدیر ۲۲.۴).
 *
 * @property int $id
 * @property int $contract_id
 * @property int|null $user_id
 * @property string $name
 * @property string|null $relation_label
 */
class ContractParty extends Model
{
    protected $fillable = ['contract_id', 'user_id', 'name', 'relation_label'];
}
