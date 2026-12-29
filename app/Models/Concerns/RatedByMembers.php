<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * خلاصه‌ی امتیازِ کارت (سرویس، نگهبانی): درصدِ رضایت و شمارِ **امتیازدهندگان** («جزئیات ۵»، بندِ ۴).
 *
 * امتیاز ماهانه است و هر حساب در چند ماه چند ردیف دارد؛ در خلاصه هر نفر یک بار و با تازه‌ترین امتیازش حساب می‌شود.
 */
trait RatedByMembers
{
    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeWithRatingSummary(Builder $query): Builder
    {
        $relation = $this->ratings();
        [$table, $key] = [$relation->getRelated()->getTable(), $relation->getForeignKeyName()];
        $latest = fn ($q) => $q->whereNotExists(fn ($newer) => $newer->from($table.' as newer')->selectRaw('1')
            ->whereColumn('newer.'.$key, $table.'.'.$key)->whereColumn('newer.user_id', $table.'.user_id')->whereColumn('newer.id', '>', $table.'.id'));

        return $query->withAvg(['ratings' => $latest], 'score')
            ->withCount(['ratings as raters_count' => fn ($q) => $q->select(DB::raw('count(distinct user_id)'))]);
    }

    /** @return array{ratingAverage: float|null, ratingPercent: int|null, ratingCount: int} */
    public function ratingSummary(): array
    {
        $average = $this->getAttribute('ratings_avg_score');

        return [
            'ratingAverage' => $average !== null ? round((float) $average, 1) : null,
            'ratingPercent' => $average !== null ? (int) round((float) $average * 20) : null,
            'ratingCount' => (int) $this->getAttribute('raters_count'),
        ];
    }
}
