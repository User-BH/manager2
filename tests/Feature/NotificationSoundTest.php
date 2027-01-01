<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\User;
use App\Services\Messenger\Presence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** صدای اعلان («جزئیات ۸»، بندِ ۵): برای همه روشن شروع می‌شود، هر کس فقط مالِ خودش را قطع می‌کند و در همه‌ی داشبوردهایش می‌ماند */
class NotificationSoundTest extends TestCase
{
    use RefreshDatabase;

    private function member(array $attributes = []): User
    {
        return User::factory()->create(['complex_id' => Complex::factory()->create()->id, 'role' => UserRole::Owner, 'is_active' => true, ...$attributes]);
    }

    public function test_it_starts_on_and_each_account_switches_only_its_own(): void
    {
        $user = $this->member();
        $other = $this->member();
        $this->actingAs($user->fresh())->getJson('/api/v1/me')->assertJsonPath('user.notificationSound', true);

        $this->putJson('/api/v1/notifications/sound', ['enabled' => false])->assertOk()->assertJsonPath('enabled', false);
        $this->assertFalse($user->fresh()->notification_sound);
        $this->assertTrue($other->fresh()->notification_sound);
        $this->actingAs($user->fresh())->getJson('/api/v1/me')->assertJsonPath('user.notificationSound', false);

        $this->putJson('/api/v1/notifications/sound', ['enabled' => true, 'user_id' => $other->id])->assertStatus(422);
        $this->putJson('/api/v1/notifications/sound', ['enabled' => 'شاید'])->assertStatus(422);
        $this->putJson('/api/v1/notifications/sound', ['enabled' => true])->assertOk();
    }

    /** «در تمامی داشبوردها»: داشبوردِ اولیه و پنلِ سامانه هم */
    public function test_every_dashboard_can_switch_it(): void
    {
        $initial = User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner, 'is_active' => true]);
        $admin = User::factory()->create(['complex_id' => null, 'role' => UserRole::SuperAdmin, 'is_active' => true]);
        foreach ([$initial, $admin, $this->member(['role' => UserRole::ComplexAdmin])] as $user) {
            $this->actingAs($user->fresh())->putJson('/api/v1/notifications/sound', ['enabled' => false])->assertOk();
            $this->assertFalse($user->fresh()->notification_sound);
        }
    }

    public function test_a_guest_cannot(): void
    {
        $this->putJson('/api/v1/notifications/sound', ['enabled' => false])->assertUnauthorized();
    }

    /** تبِ پنهان برای صدا می‌پرسد، ولی کاربر را «آنلاین» نشان نمی‌دهد */
    public function test_a_background_poll_is_not_presence(): void
    {
        $user = $this->member();
        $this->actingAs($user->fresh())->getJson('/api/v1/notifications?limit=3&background=1')->assertOk();
        $this->assertNull(Presence::until($user->fresh()->last_seen_at));
        $this->getJson('/api/v1/notifications?limit=3')->assertOk();
        $this->assertNotNull(Presence::until($user->fresh()->last_seen_at));
    }
}
