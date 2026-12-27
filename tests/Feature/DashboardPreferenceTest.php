<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\DashboardPreference;
use App\Models\User;
use App\Services\Dashboard\DashboardPreferences;
use App\Support\Dashboard\DashboardMenu;
use App\Support\Dashboard\DashboardThemes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** «تنظیمات داشبورد» (مرحلهٔ ۱۶ · فاز ۵): نماها، ترتیبشان، و تمِ داشبورد، تقویم، پیام‌رسان و دستیار. */
class DashboardPreferenceTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/dashboard/preferences';

    private Complex $complex;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->complex = Complex::factory()->create();
        $this->manager = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
    }

    public function test_the_chosen_order_and_visibility_are_kept_and_a_new_widget_is_never_lost(): void
    {
        $default = $this->as($this->manager)->getJson(self::URL)->assertOk()->json('widgets');
        $this->assertContains('payments', array_column($default, 'key'));

        $saved = $this->as($this->manager)->putJson(self::URL, ['widgets' => [
            ['key' => 'services', 'visible' => true], ['key' => 'payments', 'visible' => false], ['key' => 'hacked', 'visible' => true],
        ]])->assertOk()->json('widgets');

        $this->assertSame(['services', 'payments'], array_slice(array_column($saved, 'key'), 0, 2));
        $this->assertFalse($saved[1]['visible']);
        $this->assertNotContains('hacked', array_column($saved, 'key'));
        $this->assertCount(count($default), $saved);
    }

    /** «جزئیات ۱»، بندِ ۱: کشیدنِ کارت فقط ترتیب را عوض می‌کند؛ نمای پنهان پنهان می‌ماند و تم دست نمی‌خورد */
    public function test_dragging_a_card_changes_only_the_order_of_visible_cards(): void
    {
        $before = $this->as($this->manager)->getJson(self::URL)->json('widgets');
        $visible = array_values(array_column(array_filter($before, fn (array $w): bool => $w['visible']), 'key'));
        $moved = [$visible[3], ...array_values(array_diff($visible, [$visible[3]]))];

        $this->as($this->manager)->putJson(self::URL.'/order', ['widgets' => [...$moved, 'hacked']])->assertOk();

        $this->assertSame($moved, $this->as($this->manager)->getJson('/api/v1/dashboard')->assertOk()->json('widgets'));
        $after = $this->as($this->manager)->getJson(self::URL)->json('widgets');
        $this->assertSame(array_column($before, 'visible'), array_column($after, 'visible'));
        $this->assertEqualsCanonicalizing(array_column($before, 'key'), array_column($after, 'key'));

        // کارتی که روی صفحه نبود (مثلاً نظرسنجیِ تمام‌شده) سرِ جایش می‌ماند
        $this->as($this->manager)->putJson(self::URL.'/order', ['widgets' => [$moved[1], $moved[0]]])->assertOk();
        $this->assertSame([$moved[1], $moved[0], ...array_slice($moved, 2)], $this->as($this->manager)->getJson('/api/v1/dashboard')->json('widgets'));

        $this->as($this->manager)->putJson(self::URL.'/order', ['widgets' => []])->assertUnprocessable();
        $this->as($this->manager)->putJson(self::URL.'/order', ['widgets' => ['bills'], 'user_id' => 1])->assertUnprocessable()->assertJsonValidationErrors('user_id');
    }

    public function test_themes_are_a_fixed_list_and_reach_the_session(): void
    {
        $this->assertSame('sakena', $this->as($this->manager)->getJson('/api/v1/me')->json('user.themes.dashboard.accent'));

        $themes = array_fill_keys(array_keys(DashboardThemes::SURFACES), ['accent' => 'ocean', 'background' => 'tinted']);
        $themes['messenger']['accent'] = 'rose';
        $this->as($this->manager)->putJson(self::URL, ['themes' => $themes])->assertOk();
        $me = $this->as($this->manager)->getJson('/api/v1/me');
        $this->assertSame(['ocean', 'rose'], [$me->json('user.themes.calendar.accent'), $me->json('user.themes.messenger.accent')]);

        $themes['calendar']['accent'] = 'red;} body{display:none';
        $this->as($this->manager)->putJson(self::URL, ['themes' => $themes])->assertUnprocessable()->assertJsonValidationErrors('themes.calendar.accent');
        // ذخیره‌ی یکی دیگری را پاک نمی‌کند
        $this->as($this->manager)->putJson(self::URL, ['widgets' => [['key' => 'bills', 'visible' => false]]])->assertOk()
            ->assertJsonPath('themes.dashboard.accent', 'ocean');
    }

    /** درآمد و هزینه فقط تجاری (ماتریسِ «اولیه»)؛ نمای واحد جداست */
    public function test_the_widgets_follow_the_dashboard_kind(): void
    {
        $keys = fn (User $user): array => array_column($this->as($user)->getJson(self::URL)->assertOk()->json('widgets'), 'key');
        $this->assertNotContains('expenses', $keys($this->manager));

        $commercial = Complex::factory()->commercial()->create();
        $other = User::factory()->create(['complex_id' => $commercial->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
        $this->assertContains('expenses', $keys($other));
        $this->assertContains('incomes', $keys($other));

        // عضوِ بی‌واحد هم تنظیماتِ داشبورد را دارد: در «نمای کلی» است و قفلِ واحد آن را نمی‌بندد
        $owner = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::Owner, 'is_active' => true]);
        $this->assertContains('announcements', $keys($owner));
        $this->assertNotContains('debtors', $keys($owner));
    }

    /** ۱۶/۱۲: چینشِ سوپر ادمین روی همان بیست کارتِ نمای کلی و فهرستِ مجتمع‌ها اثر دارد، نه فقط در فرم */
    public function test_the_super_admin_arranges_and_hides_the_platform_cards(): void
    {
        $admin = User::factory()->create(['complex_id' => null, 'role' => UserRole::SuperAdmin, 'is_active' => true]);
        $overview = fn () => $this->as($admin)->getJson('/api/v1/system/overview')->assertOk();
        $settings = $this->as($admin)->getJson(self::URL)->assertOk();
        $this->assertNotContains('messenger', array_column($settings->json('surfaces'), 'key'));

        $default = $overview();
        // بارِ اول فقط کارت‌های مهم روشن‌اند («جزئیات ۳»، بندِ ۴)
        $on = array_values(array_column(array_filter($settings->json('widgets'), fn (array $w): bool => $w['visible']), 'key'));
        $this->assertSame($on, $default->json('widgets'));
        $this->assertSame($on, array_column($default->json('cards'), 'key'));
        $this->assertLessThan(count($settings->json('widgets')) / 2, count($on));

        $this->as($admin)->putJson(self::URL, ['widgets' => [
            ['key' => 'errors', 'visible' => true], ['key' => 'users_total', 'visible' => false], ['key' => 'complexes', 'visible' => false],
        ]])->assertOk();
        $arranged = $overview();
        $this->assertSame('errors', $arranged->json('widgets.0'));
        $this->assertNotContains('users_total', $arranged->json('widgets'));
        $this->assertNotContains('users_total', array_column($arranged->json('cards'), 'key'));
        $this->assertSame([], $arranged->json('complexes'));

        // چینشِ یک سوپر ادمین مالِ خودش است
        $other = User::factory()->create(['complex_id' => null, 'role' => UserRole::SuperAdmin, 'is_active' => true]);
        $this->assertSame('users_total', $this->as($other)->getJson('/api/v1/system/overview')->assertOk()->json('widgets.0'));
    }

    public function test_preferences_belong_to_the_account_and_the_dashboard_kind(): void
    {
        $this->as($this->manager)->putJson(self::URL, ['widgets' => [['key' => 'bills', 'visible' => false]]])->assertOk();
        $this->as($this->manager)->putJson(self::URL, ['user_id' => 1, 'widgets' => []])->assertUnprocessable()->assertJsonValidationErrors('user_id');

        $second = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
        $this->assertSame([], $this->hidden($second, 'bills'));
        $this->assertSame(['bills'], $this->hidden($this->manager, 'bills'));

        $visible = app(DashboardPreferences::class);
        $this->assertNotContains('bills', $visible->visible($this->manager, DashboardMenu::RESIDENTIAL_MANAGER));
        $this->assertContains('bills', $visible->visible($this->manager, DashboardMenu::COMMERCIAL_MANAGER));
        $this->assertSame(1, DashboardPreference::count());
    }

    /** @return list<string> */
    private function hidden(User $user, string $key): array
    {
        return array_values(array_column(array_filter(
            $this->as($user)->getJson(self::URL)->json('widgets'),
            fn (array $w): bool => $w['key'] === $key && ! $w['visible'],
        ), 'key'));
    }

    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($user->id));
    }
}
