<?php

namespace Tests\Feature;

use App\Enums\PlanTier;
use App\Enums\ServiceRequestCategory;
use App\Enums\ServiceRequestPriority;
use App\Enums\ServiceRequestStatus;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ServiceRequest;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * درخواست‌های ساکنین (R25) — در ۱۶/۱ بازنشسته و در ۱۶/۱۰ کدش برداشته شد (ت-۱: «درخواست‌ها» جایش را به «دعوت» داد؛ کارِ
 * خرابی و نارضایتی با «خسارات و حوادث» و «شکایات» است). ردیف‌های پیشین پاک نمی‌شوند.
 */
class ServiceRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_role_and_no_plan_reaches_service_requests_and_old_rows_stay(): void
    {
        $complex = Complex::factory()->create();
        TestPlans::subscribe($complex, PlanTier::Advanced);
        $manager = User::factory()->create(['complex_id' => $complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
        $owner = User::factory()->create(['complex_id' => $complex->id, 'role' => UserRole::Owner, 'is_active' => true]);
        $old = ServiceRequest::withoutGlobalScopes()->create([
            'complex_id' => $complex->id, 'unit_id' => Unit::factory()->create(['complex_id' => $complex->id])->id, 'user_id' => $owner->id,
            'category' => ServiceRequestCategory::Elevator, 'priority' => ServiceRequestPriority::Normal,
            'status' => ServiceRequestStatus::New, 'title' => 'درخواستِ پیشین', 'description' => 'پیش از بازنشستگی ثبت شده.',
        ]);

        foreach ([$owner, $manager] as $user) {
            $this->actingAs($user)->getJson('/api/v1/service-requests')->assertNotFound();
            $this->actingAs($user)->getJson("/api/v1/service-requests/{$old->id}")->assertNotFound();
        }
        $this->assertSame([], array_filter(array_map(fn ($r) => $r->uri(), Route::getRoutes()->getRoutes()), fn (string $uri) => str_contains($uri, 'service-requests')));
        $this->assertSame(ServiceRequestStatus::New, $old->fresh()->status);
    }
}
