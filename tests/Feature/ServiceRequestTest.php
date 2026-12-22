<?php

namespace Tests\Feature;

use App\Enums\PlanTier;
use App\Enums\ResidentRelation;
use App\Enums\ServiceRequestCategory;
use App\Enums\ServiceRequestPriority;
use App\Enums\ServiceRequestStatus;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ServiceRequest;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * درخواست‌های ساکنین (R25) — بازنشسته از مرحلهٔ ۱۶ · فاز ۱ (ت-۱: «درخواست‌ها» جایش را به «دعوت» داد).
 *
 * هیچ نقش و هیچ پلنی دیگر به آن نمی‌رسد — نه فهرست، نه ثبت، نه پرونده — و پاسخ همان ۴۰۳ ِ قابلیتِ عرضه‌نشده است، نه
 * پیشنهادِ ارتقا. ردیف‌های پیشین پاک نمی‌شوند (داده و تاریخچه می‌ماند)؛ کد در فاز ۱۰ برداشته می‌شود.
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
        $unit = Unit::factory()->create(['complex_id' => $complex->id]);
        $unit->residents()->attach($owner->id, ['relation' => ResidentRelation::Owner->value, 'complex_id' => $complex->id, 'is_current' => true]);

        $old = ServiceRequest::withoutGlobalScopes()->create([
            'complex_id' => $complex->id, 'unit_id' => $unit->id, 'user_id' => $owner->id,
            'category' => ServiceRequestCategory::Elevator, 'priority' => ServiceRequestPriority::Normal,
            'status' => ServiceRequestStatus::New, 'title' => 'درخواستِ پیشین', 'description' => 'پیش از بازنشستگی ثبت شده.',
        ]);

        foreach ([$owner, $manager] as $user) {
            $this->actingAs($user)->getJson('/api/v1/service-requests')
                ->assertForbidden()->assertJsonPath('code', 'plan.feature_unavailable');
            $this->actingAs($user)->getJson("/api/v1/service-requests/{$old->id}")->assertForbidden();
        }
        $this->actingAs($owner)->postJson('/api/v1/service-requests', [
            'title' => 'آسانسور کار نمی‌کند', 'description' => 'از دیروز گیر می‌کند.', 'category' => ServiceRequestCategory::Elevator->value,
        ])->assertForbidden();
        $this->actingAs($manager)->patchJson("/api/v1/service-requests/{$old->id}/status", ['status' => 'in_progress'])->assertForbidden();

        $this->assertSame(1, ServiceRequest::withoutGlobalScopes()->count());
        $this->assertSame(ServiceRequestStatus::New, $old->fresh()->status);
    }
}
