<?php

namespace Tests\Feature;

use App\Enums\SplitMethod;
use Tests\TestCase;

/**
 * متن‌های عمومیِ سایت فقط چیزی را وعده می‌دهند که امروز هست (۱۶/۱۳).
 *
 * قوانین شارژ، صندوق، تخفیف، خوش‌حساب‌ها و «درخواست‌ها» با ت-۱ رفتند و کیف پول پیش از آن؛ سوالات متداول، دستیارِ پشتیبانی، دمو،
 * صفحه‌ی فرود و پانزده مقاله هنوز معرفی‌شان می‌کردند. این آزمون برگشتنِ آن عبارت‌ها را می‌گیرد، نه درستیِ هر جمله را.
 */
class PublicTextsTest extends TestCase
{
    /** عبارت بی کسره و با نیم‌فاصله؛ هرکدام نامِ قابلیتی که دیگر نیست */
    private const RETIRED = [
        'قوانین شارژ', 'قانون شارژ', 'موتور شارژ', 'هشت روش شارژ', 'هشت روش هست', 'با هشت روش',
        'کیف پول واحد', 'موجودی کیف', 'اشتراک پرو', 'امکانات پرو', 'تخفیف و بخشودگی', 'مانده صندوق', 'مانده‌ی صندوق',
        'ساکنین خوش‌حساب', 'مسئول پیگیری می‌سپارد', 'رمز عبور را فراموش کرده‌اید؟»', 'صورت‌جلسه',
    ];

    public function test_no_public_text_promises_a_retired_feature(): void
    {
        $files = [
            resource_path('content/support-topics.json'), app_path('Services/Support/KnowledgeBase.php'),
            resource_path('js/features/landing/demo/DemoPage.tsx'), resource_path('js/features/landing/content/landingContent.ts'),
            resource_path('js/features/registrant/guideContent.ts'), ...(glob(resource_path('content/blog/*.md')) ?: []), ...(glob(resource_path('content/pages/*.json')) ?: []),
        ];
        $this->assertGreaterThanOrEqual(20, count($files));

        $found = [];
        foreach ($files as $file) {
            $text = str_replace("\u{0650}", '', (string) file_get_contents($file));
            foreach (self::RETIRED as $phrase) {
                if (str_contains($text, $phrase)) {
                    $found[] = basename($file).': '.$phrase;
                }
            }
        }

        $this->assertSame([], $found);
    }

    /** روش‌های تقسیمی که سایت می‌گوید همان‌هاست که فرمِ صدور دارد */
    public function test_the_split_methods_named_in_the_faq_exist(): void
    {
        $faq = str_replace("\u{0650}", '', (string) file_get_contents(resource_path('content/support-topics.json')));
        $this->assertSame(6, count(SplitMethod::cases()));
        foreach (['مساوی', 'متراژ', 'تعداد نفرات', 'موقعیت', 'نبش', 'دلخواه'] as $word) {
            $this->assertStringContainsString($word, $faq);
            $this->assertNotEmpty(array_filter(SplitMethod::cases(), fn (SplitMethod $m): bool => str_contains($m->label(), $word)), $word);
        }
    }
}
