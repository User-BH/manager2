<?php

namespace App\Http\Requests\Concerns;

/**
 * پاک‌سازیِ متنِ تیکت پیش از اعتبارسنجی (۱۴/۴) — همان قاعده‌ی بازخورد: بی نویسه‌ی کنترلی و بی بازنویسیِ جهتِ متن، با
 * نگه‌داشتنِ خطِ تازه و نیم‌فاصله. متن همیشه متن نمایش داده می‌شود؛ هیچ‌جا HTML نیست.
 */
trait CleansTicketText
{
    /** @param  list<string>  $fields */
    protected function cleanText(array $fields): void
    {
        foreach ($fields as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $this->merge([$field => trim((string) preg_replace('/(?![\n\t])\p{Cc}|[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $value))]);
            }
        }
    }
}
