<?php

namespace Tests;

use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Database\SQLiteConnection;

/**
 * SQLite ِ آزمون که ستونِ ناموجود را مثلِ MySQL رد می‌کند (۲۰۲۶-۱۲-۲۴، رخدادِ محصول).
 *
 * 🔴 SQLite نامِ ناشناخته‌ی داخلِ `"..."` را بی‌صدا **رشته** می‌خواند: `where "resolved_at" is null` روی جدولی بی آن ستون
 * خطا نمی‌داد و همیشه صفر برمی‌گرداند. همان کوئری روی MySQL ِ محصول ۵۰۰ بود («آمار پلتفرم» و نمای کلیِ سوپر ادمین) و همه‌ی
 * آزمون‌ها سبز بودند. با نقل‌قولِ `` ` `` (که SQLite هم می‌پذیرد) نامِ ناشناخته «no such column» می‌شود.
 */
final class StrictSqliteConnection extends SQLiteConnection
{
    protected function getDefaultQueryGrammar(): SQLiteGrammar
    {
        return new class($this) extends SQLiteGrammar
        {
            protected function wrapValue($value): string
            {
                return $value === '*' ? $value : '`'.str_replace('`', '``', $value).'`';
            }
        };
    }
}
