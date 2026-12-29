<?php

namespace Tests\Feature;

use App\Enums\SmsTemplate;
use App\Models\BlogPost;
use App\Services\Blog\BlogImporter;
use App\Services\Finance\RialTexts;
use App\Support\SystemSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** «جزئیات ۵»، بندِ ۸: هیچ مبلغِ تومانی در هیچ جا — قالب پیامک و مقاله‌ها هم */
class RialTextsTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_sms_template_or_article_mentions_toman(): void
    {
        foreach (SmsTemplate::cases() as $template) {
            $this->assertStringNotContainsString('تومان', $template->body(), $template->value);
        }
        foreach (glob(resource_path('content/blog/*.md')) ?: [] as $file) {
            $this->assertStringNotContainsString('تومان', (string) file_get_contents($file), basename($file));
        }
    }

    public function test_a_pattern_registered_with_toman_is_dropped_and_the_others_stay(): void
    {
        SystemSettings::set('sms_patterns', [
            'charge_reminder' => ['code' => 'old-toman', 'variables' => ['amount' => 'mablagh']],
            'login_code' => ['code' => 'keep-me', 'variables' => []],
        ]);

        $this->assertSame(['charge_reminder'], app(RialTexts::class)->forgetTomanPatterns());
        $stored = SystemSettings::getJson('sms_patterns', []);
        $this->assertSame(['', ['amount' => 'mablagh'], 'keep-me'], [$stored['charge_reminder']['code'], $stored['charge_reminder']['variables'], $stored['login_code']['code']]);
        $this->assertSame([], app(RialTexts::class)->forgetTomanPatterns(), 'اجرای دوباره چیزی را عوض نمی‌کند');
    }

    public function test_articles_already_on_the_server_become_rial_and_edited_sentences_stay(): void
    {
        app(BlogImporter::class)->import();
        foreach (RialTexts::articles() as $slug => $pairs) {
            $post = BlogPost::query()->where('slug', $slug)->firstOrFail();
            // همان متنِ تومانیِ سرور، با یک جمله‌ی افزوده‌ی ادمین
            $old = str_replace(array_values($pairs), array_keys($pairs), $post->body)."\nجمله‌ی خود ادمین.\n";
            $post->forceFill(['body' => $old])->save();
            $this->assertStringContainsString('تومان', $old, $slug);
        }

        $this->assertSame(count(RialTexts::articles()), app(RialTexts::class)->convertArticles());
        foreach (array_keys(RialTexts::articles()) as $slug) {
            $post = BlogPost::query()->where('slug', $slug)->firstOrFail();
            $this->assertStringNotContainsString('تومان', $post->body.$post->body_html.$post->search_text, $slug);
            $this->assertStringContainsString('جمله‌ی خود ادمین.', $post->body_html);
        }
        $this->assertSame(0, app(RialTexts::class)->convertArticles());
    }
}
