<?php

namespace App\Services\Finance;

use App\Models\User;
use App\Support\Jalali;

/** تاریخچه‌ی تغییرِ یک ردیفِ مالی، افزودنی و روی خودِ همان ردیف (۱۶/۹) — پس با ردیف پشتیبان گرفته می‌شود و محرمانگی‌اش همان است. */
final class Revisions
{
    /**
     * @param  list<string>  $changes
     * @return list<array{at: string, by: string|null, text: string}>
     */
    public static function append(mixed $current, ?User $by, array $changes): array
    {
        /** @var list<array{at: string, by: string|null, text: string}> $rows */
        $rows = is_array($current) ? array_values($current) : [];
        $rows[] = ['at' => Jalali::dateTime(now()), 'by' => $by?->name, 'text' => implode('؛ ', $changes)];

        return $rows;
    }

    /**
     * @param  array<string, string|null>  $before  برچسب ← مقدارِ خواندنی
     * @param  array<string, string|null>  $after
     * @return list<string>
     */
    public static function diff(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $label => $new) {
            $old = $before[$label] ?? null;
            if ($old !== $new) {
                $changes[] = $label.': '.($old ?? 'خالی').' ← '.($new ?? 'خالی');
            }
        }

        return $changes;
    }
}
