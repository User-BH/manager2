<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * داده‌ی نمونه‌ی Preview که پیش از «جزئیات ۱» ساخته شده: «تعداد بلوک» ِ مجتمع و «بلوک» ِ واحد حالا لازم‌اند و بی آن‌ها داشبوردهای
 * آزمایشی قفل می‌شدند؛ نامِ حساب‌های نمونه هم حرکه داشت. فقط ردیف‌های `is_demo`؛ داده‌ی واقعی دست نمی‌خورد.
 */
return new class extends Migration
{
    /** فتحه، ضمه و کسره؛ تنوین و تشدید غلط نیستند و می‌مانند */
    private const MARKS = '/[\x{064E}-\x{0650}]/u';

    /** نوشته‌های نمونه‌ی هر مجتمعِ آزمایشی */
    private const TEXTS = [
        'announcements' => ['title', 'body'], 'complex_guards' => ['name', 'title'], 'expenses' => ['title'], 'incidents' => ['title', 'description'],
        'incomes' => ['title'], 'periodic_services' => ['title', 'provider_company'], 'phone_book_contacts' => ['name', 'title', 'hours'],
    ];

    public function up(): void
    {
        $this->clean('users', 'is_demo', [true], ['name', 'first_name', 'last_name']);
        $this->clean('complexes', 'is_demo', [true], ['name']);

        $complexes = DB::table('complexes')->where('is_demo', true)->get(['id', 'details']);
        foreach ($complexes as $complex) {
            $details = json_decode((string) $complex->details, true);
            if (is_array($details) && $details !== [] && ! isset($details['blocks_count'])) {
                DB::table('complexes')->where('id', $complex->id)->update(['details' => json_encode([...$details, 'blocks_count' => 1], JSON_UNESCAPED_UNICODE)]);
            }
        }
        DB::table('units')->whereIn('complex_id', $complexes->pluck('id'))->whereNull('block')->update(['block' => '1']);
        foreach (self::TEXTS as $table => $columns) {
            $this->clean($table, 'complex_id', $complexes->pluck('id')->all(), $columns);
        }
    }

    /**
     * @param  list<mixed>  $values
     * @param  list<string>  $columns
     */
    private function clean(string $table, string $column, array $values, array $columns): void
    {
        foreach (DB::table($table)->whereIn($column, $values)->get(['id', ...$columns]) as $row) {
            $old = array_intersect_key((array) $row, array_flip($columns));
            $new = array_map(fn (?string $text): ?string => $text === null ? null : (string) preg_replace('/ {2,}/', ' ', (string) preg_replace(self::MARKS, '', $text)), $old);
            if ($new !== $old) {
                DB::table($table)->where('id', $row->id)->update($new);
            }
        }
    }

    /** داده‌ی نمونه است و برگشتش چیزی را درست نمی‌کند؛ ستونی هم عوض نشده */
    public function down(): void {}
};
