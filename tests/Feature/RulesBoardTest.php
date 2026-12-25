<?php

namespace Tests\Feature;

use App\Enums\ManagerPermission;
use App\Enums\PlanTier;
use App\Models\ComplexFile;
use App\Models\RuleEntry;
use App\Support\PrivateFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsCommunity;
use Tests\TestCase;

/** آیین‌نامه و مقررات (۱۶/۱۰؛ فایلِ اجرایی، بندِ ۲۵): قانون، پست، ساعاتِ کاری و فایل‌ها؛ همه می‌بینند، فقط مدیرِ اصلی می‌نویسد. */
class RulesBoardTest extends TestCase
{
    use BuildsCommunity, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(PrivateFiles::name());
        $this->buildCommunity(PlanTier::Basic, 'commercial');
    }

    public function test_units_see_the_very_board_the_manager_sees(): void
    {
        $rule = $this->entry('rule', 'سکوت شبانه');
        $this->entry('post', 'رنگ‌آمیزی لابی');
        $this->as($this->primary)->putJson('/api/v1/rules/hours', ['days' => [6 => ['from' => '08:00', 'to' => '16:00'], 0 => ['from' => '08:00', 'to' => '13:30']], 'note' => 'پنج‌شنبه با هماهنگی'])->assertOk();
        $this->upload($rule, UploadedFile::fake()->image('n.jpg', 20, 20), 'نقشه')->assertCreated();

        $manager = $this->as($this->primary)->getJson('/api/v1/rules')->assertOk()->json();
        $unit = $this->as($this->owner)->getJson('/api/v1/rules')->assertOk()->json();

        $this->assertTrue($manager['can']['manage']);
        $this->assertFalse($unit['can']['manage']);
        unset($manager['can'], $unit['can']);
        $this->assertSame($manager, $unit);
        $this->assertSame('سکوت شبانه', $unit['rules'][0]['title']);
        $this->assertSame('رنگ‌آمیزی لابی', $unit['data'][0]['title']);
        $this->as($this->owner)->get($unit['rules'][0]['files'][0]['url'])->assertOk();
    }

    public function test_only_the_primary_manager_writes_even_a_sub_manager_with_every_permission_does_not(): void
    {
        $id = $this->entry('rule', 'سکوت شبانه');
        $this->upload($id, UploadedFile::fake()->image('n.jpg', 20, 20))->assertCreated();
        $file = ComplexFile::sole()->id;
        $this->permit($this->neighbor, ...ManagerPermission::cases());

        foreach ([$this->owner, $this->neighbor] as $user) {
            $this->as($user)->postJson('/api/v1/rules', ['kind' => 'rule', 'title' => 'قانون', 'body' => 'متن'])->assertForbidden();
            $this->as($user)->putJson("/api/v1/rules/{$id}", ['kind' => 'rule', 'title' => 'قانون', 'body' => 'متن'])->assertForbidden();
            $this->as($user)->deleteJson("/api/v1/rules/{$id}")->assertForbidden();
            $this->as($user)->putJson('/api/v1/rules/hours', ['days' => [6 => ['from' => '08:00', 'to' => '16:00']]])->assertForbidden();
            $this->as($user)->deleteJson('/api/v1/rules/hours')->assertForbidden();
            $this->as($user)->deleteJson("/api/v1/rules/files/{$file}")->assertForbidden();
        }
        $this->assertNull(RuleEntry::findOrFail($id)->removed_at);
    }

    public function test_a_removed_entry_takes_its_files_with_it_and_the_row_stays(): void
    {
        $id = $this->entry('rule', 'سکوت شبانه');
        $this->upload($id, UploadedFile::fake()->createWithContent('r.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"))->assertCreated();
        $file = ComplexFile::sole()->id;

        $this->as($this->primary)->deleteJson("/api/v1/rules/{$id}")->assertOk();
        $this->assertSame([], $this->as($this->owner)->getJson('/api/v1/rules')->json('rules'));
        $this->as($this->owner)->get("/api/v1/rules/files/{$file}")->assertNotFound();
        $this->as($this->primary)->putJson("/api/v1/rules/{$id}", ['kind' => 'rule', 'title' => 'قانون', 'body' => 'متن'])->assertNotFound();
        $this->assertSame(1, RuleEntry::count());
    }

    public function test_hours_are_one_row_and_bad_input_is_refused(): void
    {
        $save = fn (array $days) => $this->as($this->primary)->putJson('/api/v1/rules/hours', ['days' => $days]);
        $save([6 => ['from' => '16:00', 'to' => '08:00']])->assertStatus(422);
        $save([9 => ['from' => '08:00', 'to' => '16:00']])->assertStatus(422);
        $save([])->assertStatus(422);
        $save([6 => ['from' => '08:00', 'to' => '16:00']])->assertOk();
        $save([0 => ['from' => '09:00', 'to' => '12:00']])->assertOk();
        $this->assertSame(1, RuleEntry::query()->where('kind', RuleEntry::HOURS)->count());

        $this->as($this->primary)->deleteJson('/api/v1/rules/hours')->assertOk();
        $this->assertNull($this->as($this->owner)->getJson('/api/v1/rules')->json('hours'));

        $this->as($this->primary)->postJson('/api/v1/rules', ['kind' => 'hours', 'title' => 'دور زدن', 'body' => 'x'])->assertStatus(422);
        $this->as($this->primary)->postJson('/api/v1/rules', ['kind' => 'rule', 'title' => 'بدون متن'])->assertStatus(422)->assertJsonValidationErrors('body');
    }

    public function test_a_script_dressed_as_a_picture_is_refused_and_a_document_downloads_instead_of_opening(): void
    {
        $id = $this->entry('post', 'فایل‌ها');
        $this->upload($id, UploadedFile::fake()->createWithContent('x.jpg', '<?php echo 1;'))->assertStatus(422);
        $this->upload($id, UploadedFile::fake()->createWithContent('x.html', '<script>alert(1)</script>'))->assertStatus(422);
        $this->upload($id, UploadedFile::fake()->createWithContent('r.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"))->assertCreated();

        $file = $this->as($this->owner)->getJson('/api/v1/rules')->json('data.0.files.0');
        $this->assertTrue($file['isPdf']);
        $this->as($this->owner)->get($file['url'])->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    /** «جزئیات ۱»، بندِ ۱۱: مجتمعِ مسکونی ساعاتِ کاری ندارد، حتی اگر از پیش ردیفی مانده باشد */
    public function test_a_residential_complex_has_no_working_hours(): void
    {
        $this->complex->forceFill(['type' => 'residential'])->save();
        (new RuleEntry)->forceFill(['complex_id' => $this->complex->id, 'kind' => RuleEntry::HOURS, 'title' => 'ساعات کاری', 'hours' => [6 => ['from' => '08:00', 'to' => '16:00']]])->save();

        $this->assertNull($this->as($this->owner)->getJson('/api/v1/rules')->assertOk()->json('hours'));
        $this->as($this->primary)->putJson('/api/v1/rules/hours', ['days' => [6 => ['from' => '08:00', 'to' => '16:00']]])
            ->assertUnprocessable()->assertJsonPath('code', 'rules.hours_commercial_only');
    }

    public function test_every_entry_has_a_text_limit_and_at_most_five_files(): void
    {
        $long = ['kind' => 'rule', 'title' => str_repeat('ا', RuleEntry::TITLE_MAX + 1), 'body' => str_repeat('ب', RuleEntry::BODY_MAX + 1)];
        $this->as($this->primary)->postJson('/api/v1/rules', $long)->assertUnprocessable()->assertJsonValidationErrors(['title', 'body']);

        foreach (['rule', 'post'] as $kind) {
            $id = $this->entry($kind, 'فایل‌دار');
            foreach (range(1, RuleEntry::MAX_FILES) as $i) {
                $this->upload($id, UploadedFile::fake()->image("{$i}.jpg", 10, 10))->assertCreated();
            }
            $this->upload($id, UploadedFile::fake()->image('6.jpg', 10, 10))->assertUnprocessable()->assertJsonPath('code', 'files.limit');

            // فایلِ اشتباه حذف می‌شود و جایش برای درستش باز است
            $file = ComplexFile::query()->where('owner_id', $id)->whereNull('removed_at')->firstOrFail()->id;
            $this->as($this->primary)->deleteJson("/api/v1/rules/files/{$file}")->assertOk();
            $this->upload($id, UploadedFile::fake()->image('6.jpg', 10, 10))->assertCreated();
        }
    }

    /** کلیک روی دانلود همیشه دانلود است، با نامِ فارسیِ خودِ فایل؛ نه باز شدن در صفحه */
    public function test_a_file_downloads_with_its_own_name(): void
    {
        $id = $this->entry('post', 'عکس');
        $this->upload($id, UploadedFile::fake()->image('نقشه پارکینگ.jpg', 10, 10))->assertCreated();
        $url = $this->as($this->owner)->getJson('/api/v1/rules')->json('data.0.files.0.url');

        $this->assertSame('inline', $this->as($this->owner)->get($url)->assertOk()->headers->get('Content-Disposition'));
        $header = (string) $this->as($this->owner)->get($url.'?download=1')->assertOk()->headers->get('Content-Disposition');
        $this->assertStringStartsWith('attachment', $header);
        $this->assertStringContainsString(rawurlencode('نقشه پارکینگ.jpg'), $header);
    }

    private function entry(string $kind, string $title): int
    {
        return (int) $this->as($this->primary)->postJson('/api/v1/rules', ['kind' => $kind, 'title' => $title, 'body' => 'متن'])->assertCreated()->json('id');
    }

    private function upload(int $entry, UploadedFile $file, ?string $description = null)
    {
        return $this->as($this->primary)->post("/api/v1/rules/{$entry}/files", ['file' => $file, 'description' => $description], ['Accept' => 'application/json']);
    }
}
