<?php

namespace Tests\Feature;

use App\Enums\SmsTemplate;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\Sms\SmsManager;
use App\Support\SystemSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * الگوهای پیامک (۱۴، د-۸ و پرسشِ ۱۰) — هر الگو پترنِ خودش، دقیقاً مثلِ کدِ ورود: با پترن اگر پنل پترن دارد و کدش
 * گذاشته شده، وگرنه همان متن به‌صورتِ پیامکِ معمولی.
 */
class SmsTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_template_has_a_title_a_body_and_only_declared_variables(): void
    {
        foreach (SmsTemplate::cases() as $template) {
            $this->assertNotSame('', $template->title(), $template->value);
            $this->assertStringStartsWith('ساکنا', $template->body(), $template->value);
            $this->assertNotEmpty($template->variables(), $template->value);
            foreach (array_keys($template->variables()) as $name) {
                $this->assertMatchesRegularExpression('/^[a-z]+$/', $name);
            }
            // هیچ `%…%` ِ پرنشده‌ای در متنِ نهایی نمی‌ماند
            $this->assertDoesNotMatchRegularExpression('/%[a-z]+%/', $template->render([]), $template->value);
        }
    }

    public function test_with_a_pattern_each_template_goes_by_its_own_code_and_the_panels_variable_names(): void
    {
        Http::fake(['edge.ippanel.com/*' => Http::response(['meta' => ['status' => true]], 200)]);
        SystemSettings::set('sms_driver', 'ippanel');
        SystemSettings::set('sms_config', ['apikey' => 'k', 'sender' => '+983000505']);
        SystemSettings::set('sms_patterns', [
            'charge_reminder' => ['code' => 'pat-charge', 'variables' => ['amount' => 'mablagh']],
            'meeting' => ['code' => 'pat-meet', 'variables' => []],
        ]);
        SystemSettings::forget();

        $this->assertTrue(app(SmsManager::class)->sendTemplate('09120000010', SmsTemplate::ChargeReminder, [
            'complex' => 'آفتاب', 'unit' => '۴', 'amount' => '۲۵۰٬۰۰۰',
        ]));

        Http::assertSent(fn ($request) => $request['sending_type'] === 'pattern'
            && $request['code'] === 'pat-charge'
            && $request['params'] === ['complex' => 'آفتاب', 'unit' => '۴', 'mablagh' => '۲۵۰٬۰۰۰']);
    }

    public function test_without_a_pattern_code_the_same_text_goes_as_a_plain_message(): void
    {
        Http::fake(['edge.ippanel.com/*' => Http::response(['meta' => ['status' => true]], 200)]);
        SystemSettings::set('sms_driver', 'ippanel');
        SystemSettings::set('sms_config', ['apikey' => 'k', 'sender' => '+983000505']);
        SystemSettings::forget();

        app(SmsManager::class)->sendTemplate('09120000010', SmsTemplate::Outage, [
            'complex' => 'آفتاب', 'service' => 'آب', 'date' => 'شنبه', 'from' => '۹', 'to' => '۱۲',
        ]);

        Http::assertSent(fn ($request) => $request['sending_type'] === 'webservice'
            && $request['message'] === "ساکنا | آفتاب\nآب ساختمان روز شنبه از ساعت ۹ تا ۱۲ قطع است.");
    }

    public function test_long_or_multiline_values_are_clipped_to_one_short_line(): void
    {
        $text = SmsTemplate::Announcement->render(['complex' => 'آفتاب', 'title' => str_repeat('خیلی ', 20)."\nخط دوم"]);

        $this->assertStringNotContainsString('خط دوم', $text);
        $this->assertStringContainsString('…', $text);
    }

    public function test_the_super_admin_sets_a_pattern_and_variable_names_per_template(): void
    {
        $admin = User::factory()->create(['complex_id' => null, 'role' => UserRole::SuperAdmin, 'is_active' => true]);

        $templates = $this->actingAs($admin)->getJson('/api/v1/system/sms')->assertOk()->json('templates');
        $this->assertCount(count(SmsTemplate::cases()), $templates);
        $this->assertSame(['complex', 'unit', 'amount'], array_column($templates[0]['variables'], 'name'));

        $this->actingAs($admin)->withConfirmedPassword()->putJson('/api/v1/system/sms/patterns', ['templates' => [
            'charge_reminder' => ['code' => ' pat-1 ', 'variables' => ['amount' => 'mablagh', 'unit' => 'unit']],
            'nonexistent' => ['code' => 'x'],
        ]])->assertOk();

        $this->assertSame(['charge_reminder' => ['code' => 'pat-1', 'variables' => ['amount' => 'mablagh']]], SystemSettings::getJson('sms_patterns'));

        $this->actingAs($admin)->withConfirmedPassword()->putJson('/api/v1/system/sms/patterns', ['templates' => [
            'charge_reminder' => ['code' => 'p', 'variables' => ['amount' => 'bad name!']],
        ]])->assertStatus(422);
    }

    public function test_only_the_super_admin_reaches_the_pattern_settings(): void
    {
        $manager = User::factory()->create(['role' => UserRole::ComplexAdmin, 'is_active' => true]);

        $this->actingAs($manager)->withConfirmedPassword()->putJson('/api/v1/system/sms/patterns', ['templates' => []])->assertForbidden();
    }
}
