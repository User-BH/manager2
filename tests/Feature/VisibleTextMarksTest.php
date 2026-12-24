<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** متن سایت فتحه، ضمه و کسره ندارد (خواسته‌ی کارفرما، ۲۰۲۶-۱۲-۲۴)؛ کامنت‌های کد آزادند. */
class VisibleTextMarksTest extends TestCase
{
    use RefreshDatabase;

    private const MARKS = '/[\x{064E}-\x{0650}]/u';

    public function test_no_server_text_carries_vowel_marks(): void
    {
        $found = [];
        foreach (['app', 'config', 'routes', 'resources/views', 'database/seeders'] as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($folder), \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (! str_ends_with((string) $file, '.php')) {
                    continue;
                }
                $source = (string) file_get_contents((string) $file);
                if (str_ends_with((string) $file, '.blade.php')) {
                    $source = (string) preg_replace('/\{\{--.*?--\}\}|<!--.*?-->|\/\*.*?\*\/|^\h*\/\/[^\n]*/smu', '', $source);
                }
                foreach (token_get_all($source) as $token) {
                    if (is_array($token) && in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], true) && preg_match(self::MARKS, $token[1])) {
                        $found[] = basename((string) $file).':'.$token[2].' '.mb_substr(trim($token[1]), 0, 60);
                    }
                }
            }
        }

        $this->assertSame([], $found);
        $this->assertDoesNotMatchRegularExpression(self::MARKS, (string) file_get_contents(resource_path('content/support-topics.json')));
    }

    public function test_the_built_pages_carry_no_vowel_marks(): void
    {
        $chunks = glob(public_path('build/assets/*.js')) ?: [];
        if ($chunks === []) {
            $this->markTestSkipped('public/build ساخته نشده است.');
        }

        $found = array_filter($chunks, fn (string $chunk): bool => (bool) preg_match(self::MARKS, (string) file_get_contents($chunk)));
        $this->assertSame([], array_map('basename', $found));
    }

    public function test_stored_notifications_lose_their_marks_and_nothing_else(): void
    {
        $row = fn (string $title): array => ['id' => fake()->uuid(), 'type' => 'x', 'notifiable_type' => 'App\\Models\\User', 'notifiable_id' => 1, 'data' => (string) json_encode(['title' => $title, 'link' => '/a']), 'created_at' => now(), 'updated_at' => now()];
        DB::table('notifications')->insert([$row('پاسخِ تازه به تیکتِ QR ِ شما'), $row('لطفاً ببینید')]);

        (require database_path('migrations/2027_01_01_000001_strip_vowel_marks_from_notifications.php'))->up();

        $titles = DB::table('notifications')->orderBy('id')->pluck('data')->map(fn (string $data): string => json_decode($data, true)['title'])->sort()->values()->all();
        $this->assertSame(['لطفاً ببینید', 'پاسخ تازه به تیکت QR شما'], $titles);
        $this->assertSame(2, DB::table('notifications')->where('data', 'like', '%"link"%')->count());
    }
}
