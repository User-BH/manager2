<?php

namespace Tests\Feature;

use App\Enums\ComplexType;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\User;
use Database\Seeders\PreviewSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * داشبوردهای آزمایشی همان‌طور که کارفرما خواست («جزئیات ۳»، بندِ ۱۶ و «جزئیات ۴»، بندِ ۳): نوعِ هر داشبورد از نوعِ مجتمع است و
 * داشبوردِ حسابِ تک‌مجتمعی واحدِ همان مجتمعی است که حسابِ چندمجتمعی مدیرش است.
 */
class PreviewDashboardsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PreviewSeeder::class);
    }

    /** هر هفت داشبورد: منو، نوع و فرمِ اطلاعاتِ واحد یا مجتمع از همان نوع‌اند */
    public function test_every_test_dashboard_follows_the_type_of_its_complex(): void
    {
        $multi = array_map(fn (array $spec): array => [PreviewSeeder::MULTI, $spec['type'], $spec['role']], PreviewSeeder::CONTEXTS);
        $all = [...array_map(fn (string $slug, array $row): array => [$slug, ...$row], array_keys($multi), $multi), ['demo-com-advanced', PreviewSeeder::SINGLE, ComplexType::Commercial, UserRole::Tenant]];
        $this->assertContains(['demo-res-advanced', PreviewSeeder::MULTI, ComplexType::Residential, UserRole::Tenant], $all);
        $this->assertCount(7, $all);

        foreach ($all as [$slug, $username, $type, $role]) {
            $this->enter($username, $slug);
            $me = $this->getJson('/api/v1/me')->assertOk();
            $kind = $type->value.($role === UserRole::ComplexAdmin ? '_manager' : '_unit');
            $this->assertSame([$type->value, $kind, null], [$me->json('user.complex.type'), $me->json('user.menu.kind'), $me->json('user.lock')], "{$username} در {$slug}");

            // هزینه، درآمد، قرارداد، اجاره و تبلیغات فقط در تجاری
            $keys = array_column(array_merge(...array_column($me->json('user.menu.sections'), 'items')), 'key');
            $shopOnly = array_intersect($keys, ['rent', 'expenses', 'incomes', 'unit-expenses', 'unit-incomes', 'contracts', 'ad-spaces']);
            $type === ComplexType::Commercial ? $this->assertGreaterThanOrEqual(4, count($shopOnly), $slug) : $this->assertSame([], array_values($shopOnly), $slug);

            if ($role === UserRole::ComplexAdmin) {
                $this->getJson('/api/v1/complex/information')->assertOk()->assertJsonPath('derived.commercialSpaces', $type === ComplexType::Commercial ? 4 : 0);

                continue;
            }
            $form = $this->getJson('/api/v1/my-unit/information')->assertOk();
            $fields = array_column($form->json('fields'), 'name');
            $shop = ['corners_count', 'position', 'business_name', 'business_type'];
            $home = ['residents_count', 'pets', 'bedrooms_count', 'kitchen'];
            $this->assertSame([], array_diff($type === ComplexType::Commercial ? $shop : $home, $fields), "{$username} در {$slug}: فیلد لازم نیست.");
            $this->assertSame([], array_values(array_intersect($type === ComplexType::Commercial ? $home : $shop, $fields)), "{$username} در {$slug}: فیلد نوع دیگر آمد.");
        }
    }

    /** هر چه مدیرِ تجاریِ پیشرفته (`demo.multi`) می‌سازد در داشبوردِ واحد (`demo.single`) دیده می‌شود، و خسارتِ واحد نزدِ مدیر */
    public function test_what_the_commercial_manager_makes_reaches_the_single_unit_dashboard(): void
    {
        $this->enter(PreviewSeeder::MULTI, 'demo-com-advanced');
        $post = fn (string $path, array $data) => $this->postJson('/api/v1/'.$path, $data)->assertSuccessful();
        $post('announcements', ['title' => 'اطلاعیه‌ی آزمون چفت‌بودن', 'body' => 'متن', 'audience' => 'all']);
        $post('rules', ['kind' => 'rule', 'title' => 'قانون آزمون چفت‌بودن', 'body' => 'متن']);
        $post('services', ['title' => 'سرویس آزمون چفت‌بودن', 'category' => 'elevator', 'contact_phone' => '02100000199', 'repeat' => 'every_days', 'every_days' => 2, 'start_date' => now()->toDateString(), 'start_time' => '10:00', 'visible_to_units' => true]);
        $post('guards', ['title' => 'نگهبان آزمون چفت‌بودن', 'people' => [['name' => 'نگهبان آزمون', 'phone' => '02100000198']], 'employed_from' => now()->toDateString(), 'employed_to' => now()->addYear()->toDateString(), 'shift_pattern' => 'odd', 'shift_from' => '20:00', 'shift_to' => '08:00']);
        $post('bill-batches', ['amounts_in' => 'rial', 'type' => 'charge', 'total_amount' => 44_000_000, 'split_method' => 'equal', 'all_units' => true, 'payer' => 'tenant_first', 'due_date' => now()->addDays(9)->toDateString()]);

        $this->enter(PreviewSeeder::SINGLE, 'demo-com-advanced');
        $sees = fn (string $path, string $text) => $this->assertStringContainsString($text, (string) json_encode($this->getJson('/api/v1/'.$path)->assertOk()->json(), JSON_UNESCAPED_UNICODE), $path);
        $sees('announcements', 'اطلاعیه‌ی آزمون چفت‌بودن');
        $sees('notifications/history', 'اطلاعیه‌ی آزمون چفت‌بودن');
        $sees('rules', 'قانون آزمون چفت‌بودن');
        $sees('services', 'سرویس آزمون چفت‌بودن');
        $sees('guards', 'نگهبان آزمون');
        $sees('my-ad-spaces', 'نمایشگر لابی');
        $this->assertCount(2, $this->getJson('/api/v1/my-bills')->assertOk()->json('data'), 'قبض مدیر به واحد نرسید.');

        $post('incidents', ['title' => 'خسارت آزمون چفت‌بودن', 'category' => 'water', 'description' => 'نشتی آب از سقف', 'occurred_on' => now()->toDateString(), 'severity' => 'normal']);
        $this->enter(PreviewSeeder::MULTI, 'demo-com-advanced');
        $sees('incidents', 'خسارت آزمون چفت‌بودن');
        $sees('residents', 'داشبورد آزمایشی تک‌مجتمعی');
    }

    private function enter(string $username, string $slug): void
    {
        $this->flushSession();
        $this->actingAs(User::withoutGlobalScopes()->where('username', $username)->firstOrFail());
        $id = Complex::where('slug', $slug)->value('id');
        if (User::withoutGlobalScopes()->where('username', $username)->value('complex_id') !== $id) {
            $this->postJson('/api/v1/account/context', ['complex_id' => $id])->assertOk();
            $this->actingAs(User::withoutGlobalScopes()->where('username', $username)->firstOrFail());
        }
    }
}
