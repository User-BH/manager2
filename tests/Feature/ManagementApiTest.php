<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ManagementApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // موضوعِ این تست خودِ عملیات است، نه نگهبانِ تأییدِ دوباره (فاز ۱۰)
        $this->withConfirmedPassword();
    }

    private function admin(): User
    {
        $complex = Complex::create(['type' => 'residential', 'name' => 'مجتمع مدیریت', 'slug' => 'mgmt-'.uniqid()]);

        return User::create([
            'complex_id' => $complex->id,
            'name' => 'مدیر', 'phone' => '09121239999', 'role' => UserRole::ComplexAdmin,
            'password' => Hash::make('secret123'), 'is_active' => true,
        ]);
    }

    /** مجتمع نباید بدون مدیر بماند، وگرنه دیگر کسی به تنظیماتش دسترسی ندارد. */
    public function test_the_last_manager_cannot_be_removed(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->withConfirmedPassword()
            ->deleteJson('/api/managers/'.$admin->id.'/primary')
            ->assertStatus(422)->assertJsonPath('code', 'manager.last_primary');

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }
}
