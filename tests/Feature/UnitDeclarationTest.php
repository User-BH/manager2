<?php

namespace Tests\Feature;

use App\Enums\ComplexType;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\Unit;
use App\Models\UnitDeclaration;
use App\Models\UnitTenure;
use App\Models\User;
use App\Services\Account\Membership;
use App\Services\Units\TenureService;
use App\Services\Units\UnitDeclarations;
use App\Support\Information\InformationForms;
use App\Support\Information\UnitNumber;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * «اطلاعات واحد» که خودِ مالک یا مستأجر پر می‌کند (مرحلهٔ ۱۶ · فاز ۵).
 *
 * سند سه قاعده‌ی سخت دارد: عضو هر شماره‌ای بنویسد خطا نمی‌بیند؛ جای پر به او داده نمی‌شود (قبض و اطلاعاتِ دیگری را
 * نمی‌بیند)؛ و پس از رفتنش مشخصاتِ واحد می‌ماند و فقط داده‌ی شخصی پاک می‌شود.
 */
class UnitDeclarationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $completeByDefault = false;

    private Complex $complex;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->complex = Complex::factory()->create();
        $this->manager = $this->member(UserRole::ComplexAdmin);
    }

    public function test_a_member_without_a_unit_is_locked_until_the_form_is_filled_then_gets_the_unit(): void
    {
        $member = $this->member(UserRole::Owner);
        $this->as($member)->getJson('/api/v1/my-bills')->assertStatus(423)->assertJsonPath('code', 'unit.incomplete');
        $this->as($member)->getJson('/api/v1/my-unit/information')->assertOk()
            ->assertJsonPath('identity.assigned', false)->assertJsonPath('identity.number', null);

        $this->save($member, ['unit_digits' => '۱۲', 'unit_suffix' => 'ب', 'relation' => 'tenant'])
            ->assertOk()->assertJsonPath('identity.number', '12ب')->assertJsonPath('completion.missing', []);

        $unit = Unit::withoutGlobalScopes()->where('complex_id', $this->complex->id)->sole();
        $this->assertSame(['12ب', 95.0, 'residential'], [$unit->unit_number, (float) $unit->area, $unit->unit_type]);
        $tenure = UnitTenure::withoutGlobalScopes()->current()->where('user_id', $member->id)->sole();
        $this->assertSame([$unit->id, ResidentRelation::Tenant], [$tenure->unit_id, $tenure->relation]);
        // نقشِ عضویت همان نسبت است؛ وگرنه مستأجر قبضِ مالک را می‌دید
        $this->assertSame(UserRole::Tenant, ComplexMembership::withoutGlobalScopes()->where('user_id', $member->id)->sole()->role);
        $this->assertSame(UserRole::Tenant, $member->fresh()->role);
        $this->as($member)->getJson('/api/v1/my-bills')->assertOk();
    }

    /** «اصلاً ده نفر می‌توانند یک شماره واحد را بنویسند ولی هیچ ارور یا پیامی برای واحد نیاید» */
    public function test_a_taken_place_gives_no_error_and_no_access(): void
    {
        $first = $this->member(UserRole::Owner);
        $second = $this->member(UserRole::Owner);
        $this->save($first, ['unit_digits' => '7'])->assertOk();
        $answer = $this->save($second, ['unit_digits' => '7', 'area' => 300])->assertOk()->assertJsonPath('completion.missing', []);

        $this->assertStringNotContainsString($first->name, (string) $answer->getContent());
        $this->assertNull(UnitDeclaration::withoutGlobalScopes()->where('user_id', $second->id)->sole()->unit_id);
        $this->assertSame(0, UnitTenure::withoutGlobalScopes()->where('user_id', $second->id)->count());

        $unit = Unit::withoutGlobalScopes()->where('complex_id', $this->complex->id)->sole();
        $this->assertSame(95.0, (float) $unit->area, 'نوشته‌ی کسی که جا ندارد مساحت واحد دیگری را عوض نکند');
        $this->as($second)->getJson("/api/v1/units/{$unit->id}/information")->assertNotFound();
        $this->as($second)->getJson('/api/v1/my-bills')->assertOk();

        // مالک و مستأجر دو جای جدا هستند
        $tenant = $this->member(UserRole::Tenant);
        $this->save($tenant, ['unit_digits' => '7', 'relation' => 'tenant'])->assertOk();
        $this->assertSame($unit->id, UnitDeclaration::withoutGlobalScopes()->where('user_id', $tenant->id)->sole()->unit_id);
    }

    public function test_when_the_first_person_leaves_the_waiting_one_gets_the_unit_and_personal_fields_are_cleared(): void
    {
        $this->complex->forceFill(['type' => ComplexType::Commercial])->save();
        $first = $this->member(UserRole::Owner);
        $second = $this->member(UserRole::Owner);
        $this->save($first, ['unit_digits' => '7', 'business_name' => 'کفش نمونه'])->assertOk();
        $unit = Unit::withoutGlobalScopes()->sole();
        $this->assertSame('کفش نمونه', $unit->details['business_name']);

        app(Membership::class)->end($first, $this->manager, $this->complex->id);
        $this->assertArrayNotHasKey('business_name', $unit->fresh()->details);
        $this->assertSame([95.0, '2'], [(float) $unit->fresh()->area, $unit->fresh()->details['corners_count']]);
        $this->assertSame(0, UnitDeclaration::withoutGlobalScopes()->where('user_id', $first->id)->count());

        $this->save($second, ['unit_digits' => '7', 'business_name' => 'کتاب نمونه'])->assertOk();
        $this->assertSame($unit->id, UnitTenure::withoutGlobalScopes()->current()->where('user_id', $second->id)->sole()->unit_id);
        $this->assertSame('کتاب نمونه', $unit->fresh()->details['business_name']);
    }

    public function test_a_waiting_declaration_is_attached_by_itself_when_the_place_opens(): void
    {
        $first = $this->member(UserRole::Owner);
        $second = $this->member(UserRole::Owner);
        $this->save($first, ['unit_digits' => '7'])->assertOk();
        $this->save($second, ['unit_digits' => '7'])->assertOk();

        app(Membership::class)->end($first, $this->manager, $this->complex->id);

        $this->assertSame($second->id, UnitTenure::withoutGlobalScopes()->current()->sole()->user_id);
    }

    public function test_units_are_never_created_beyond_the_purchased_capacity(): void
    {
        $this->complex->forceFill(['units_purchased' => 1])->save();
        $first = $this->member(UserRole::Owner);
        $second = $this->member(UserRole::Owner);
        $this->save($first, ['unit_digits' => '1'])->assertOk();
        $this->save($second, ['unit_digits' => '2'])->assertOk();
        $this->assertSame(1, Unit::withoutGlobalScopes()->count());

        $this->complex->forceFill(['units_purchased' => 2])->save();
        app(UnitDeclarations::class)->reconcile($this->complex);
        $this->assertSame(['1', '2'], Unit::withoutGlobalScopes()->orderBy('id')->pluck('unit_number')->all());
    }

    public function test_the_unit_and_relation_given_by_the_manager_are_not_changed_by_the_member(): void
    {
        $unit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => 'QR-1', 'area' => 60]);
        $unit->forceFill(['registered_at' => now()])->save();
        $member = $this->member(UserRole::Owner);
        app(TenureService::class)->open($unit, $member, ResidentRelation::Owner);

        $this->as($member)->getJson('/api/v1/my-unit/information')->assertOk()
            ->assertJsonPath('identity.assigned', true)->assertJsonPath('identity.number', 'QR-1');
        $this->save($member, ['unit_digits' => '99', 'relation' => 'tenant', 'area' => 10])->assertOk()
            ->assertJsonPath('identity.number', 'QR-1')->assertJsonPath('identity.relation', 'owner');

        $this->assertSame(1, Unit::withoutGlobalScopes()->count());
        // مساحتِ ثبت‌شده‌ی مدیر مبنای تقسیمِ قبض است
        $this->assertSame(60.0, (float) $unit->fresh()->area);
        $this->assertSame(10.0, (float) UnitDeclaration::withoutGlobalScopes()->sole()->details['area']);
    }

    /** «جزئیات ۲»، بندِ ۳: واحدی که مدیر داده هم از همان اول نوشتنی است */
    public function test_a_unit_given_by_the_manager_is_filled_in_and_editable_from_the_start(): void
    {
        $unit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '20ب']);
        $member = $this->member(UserRole::Tenant);
        app(TenureService::class)->open($unit, $member, ResidentRelation::Tenant);

        $this->as($member)->getJson('/api/v1/my-unit/information')->assertOk()
            ->assertJsonPath('identity.assigned', false)->assertJsonPath('identity.digits', '20')
            ->assertJsonPath('identity.suffix', 'ب')->assertJsonPath('identity.relation', 'tenant');

        // همان شماره و نسبت: جایش و دوره‌اش می‌ماند
        $this->save($member, ['unit_digits' => '20', 'unit_suffix' => 'ب', 'relation' => 'tenant'])->assertOk();
        $this->assertSame(1, UnitTenure::withoutGlobalScopes()->where('user_id', $member->id)->count());

        $this->save($member, ['unit_digits' => '21', 'unit_suffix' => 'الف', 'relation' => 'tenant'])->assertOk()
            ->assertJsonPath('identity.digits', '21')->assertJsonPath('identity.suffix', 'الف');
        $this->assertFalse(UnitTenure::withoutGlobalScopes()->current()->where('unit_id', $unit->id)->exists());
    }

    /** نوشتنِ شماره‌ی پرِ دیگری چیزی باز نمی‌کند، حتی برای کسی که مدیر واحد داده */
    public function test_an_assigned_member_never_gets_into_a_taken_unit(): void
    {
        [$mine, $theirs] = [Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '1']), Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '2'])];
        [$member, $other] = [$this->member(UserRole::Owner), $this->member(UserRole::Owner)];
        app(TenureService::class)->open($mine, $member, ResidentRelation::Owner);
        app(TenureService::class)->open($theirs, $other, ResidentRelation::Owner);

        $this->save($member, ['unit_digits' => '2', 'relation' => 'owner'])->assertOk();
        $this->assertSame([$other->id], UnitTenure::withoutGlobalScopes()->current()->where('unit_id', $theirs->id)->pluck('user_id')->all());
        $this->assertNull(UnitDeclaration::withoutGlobalScopes()->where('user_id', $member->id)->sole()->unit_id);
    }

    /** «جزئیات ۲»، بندِ ۷ و ۱۴: دکمه‌ی هر نفر فقط نوشته‌ی خودش برای همین واحد است؛ شمارِ ساکنان از مستأجر است */
    public function test_the_overview_shows_exactly_what_each_side_wrote_for_this_very_unit(): void
    {
        [$owner, $tenant] = [$this->member(UserRole::Owner), $this->member(UserRole::Tenant)];
        $this->save($tenant, ['unit_digits' => '7', 'unit_suffix' => 'ب', 'relation' => 'tenant', 'area' => 81, 'residents_count' => 4])->assertOk();
        $this->save($owner, ['unit_digits' => '7', 'unit_suffix' => 'ب', 'relation' => 'owner', 'area' => 82, 'residents_count' => 1])->assertOk();
        // همان عدد با حرفِ دیگر واحدِ دیگری است
        $this->save($this->member(UserRole::Owner), ['unit_digits' => '7', 'relation' => 'owner', 'area' => 99])->assertOk();

        $overview = $this->as($this->manager)->getJson("/api/v1/residents/{$tenant->id}/overview")->assertOk();
        $this->assertSame([82, 81], [$overview->json('sources.owner.values.area'), $overview->json('sources.tenant.values.area')]);
        $this->assertSame(4, (int) Unit::withoutGlobalScopes()->findOrFail($overview->json('unit.id'))->residents_count);

        // نوشته‌ای که مالِ واحدِ دیگری بوده زیرِ این واحد نمی‌آید
        UnitDeclaration::withoutGlobalScopes()->where('user_id', $owner->id)->update(['unit_id' => null, 'unit_number' => '9']);
        $this->as($this->manager)->getJson("/api/v1/residents/{$tenant->id}/overview")->assertOk()->assertJsonPath('sources.owner.values', null);
    }

    public function test_changing_the_number_moves_the_member_and_closes_the_old_tenure(): void
    {
        $member = $this->member(UserRole::Owner);
        $this->save($member, ['unit_digits' => '1'])->assertOk();
        $this->save($member, ['unit_digits' => '2'])->assertOk();

        $current = UnitTenure::withoutGlobalScopes()->current()->where('user_id', $member->id)->with(['unit' => fn ($q) => $q->withoutGlobalScopes()])->sole();
        $this->assertSame('2', $current->unit->unit_number);
        $this->assertSame(2, UnitTenure::withoutGlobalScopes()->where('user_id', $member->id)->count(), 'دوره‌ی قبلی سابقه است');
    }

    public function test_the_identity_is_never_taken_from_the_request_and_only_members_have_the_form(): void
    {
        $member = $this->member(UserRole::Owner);
        $this->save($member, ['user_id' => $this->manager->id])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->save($member, ['unit_digits' => '0'])->assertUnprocessable()->assertJsonValidationErrors('unit_digits');
        $this->save($member, ['unit_suffix' => '1'])->assertUnprocessable()->assertJsonValidationErrors('unit_suffix');
        $this->save($member, ['relation' => 'manager'])->assertUnprocessable()->assertJsonValidationErrors('relation');
        $this->as($this->manager)->getJson('/api/v1/my-unit/information')->assertForbidden();
    }

    /** مسکونی و تجاری دو فرم‌اند؛ هیچ فیلدی مالِ نوعِ دیگر نیست */
    public function test_residential_and_commercial_forms_differ(): void
    {
        foreach (['complex', 'unit'] as $form) {
            $names = fn (ComplexType $type): array => array_keys(InformationForms::labels(InformationForms::{$form}($type)));
            $this->assertNotEmpty(array_diff($names(ComplexType::Commercial), $names(ComplexType::Residential)), $form);
            $this->assertNotEmpty(array_diff($names(ComplexType::Residential), $names(ComplexType::Commercial)), $form);
        }
        $required = fn (ComplexType $type): array => array_keys(InformationForms::labels(InformationForms::unit($type), requiredOnly: true));
        $this->assertSame(['floor', 'area', 'rooms_count', 'block', 'residents_count'], $required(ComplexType::Residential));
        $this->assertSame(['floor', 'area', 'rooms_count', 'block', 'corners_count', 'position', 'business_name', 'business_type'], $required(ComplexType::Commercial));

        // گزینه‌ی هر فهرست رشته است؛ کلیدِ عددیِ PHP به عدد تبدیل می‌شد و فرمِ رابط نمی‌شناختش
        foreach (InformationForms::describe(InformationForms::unit(ComplexType::Commercial)) as $field) {
            foreach ($field['options'] ?? [] as $option) {
                $this->assertIsString($option['value'], $field['name']);
            }
        }
    }

    #[DataProvider('numbers')]
    public function test_unit_numbers_are_compared_without_their_spelling(string $a, string $b, bool $same): void
    {
        $this->assertSame($same, UnitNumber::key($a) === UnitNumber::key($b));
    }

    /** @return array<string, array{string, string, bool}> */
    public static function numbers(): array
    {
        return [
            'رقم فارسی' => ['۱۲', '12', true],
            'فاصله و خط' => ['12 - ب', '12ب', true],
            'ی عربی' => ['3ي', '3ی', true],
            'صفر جلو' => ['007', '7', true],
            'حرف کوچک' => ['5a', '5A', true],
            'حرف دیگر' => ['5A', '5B', false],
            'با حرف و بی حرف' => ['5', '5 ب', false],
            'عدد دیگر' => ['5', '50', false],
        ];
    }

    private function member(UserRole $role): User
    {
        return User::factory()->create(['complex_id' => $this->complex->id, 'role' => $role, 'is_active' => true]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function save(User $user, array $overrides = []): TestResponse
    {
        return $this->as($user)->putJson('/api/v1/my-unit/information', [
            'unit_digits' => '1', 'relation' => 'owner', 'floor' => 1, 'area' => 95, 'rooms_count' => 2, 'block' => '1', 'residents_count' => 2,
            'corners_count' => '2', 'position' => 'street', 'business_name' => 'نمونه', 'business_type' => 'food',
            ...$overrides,
        ]);
    }

    private function as(User $user): static
    {
        app(TenantContext::class)->set(null);
        $this->flushSession();

        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($user->id));
    }
}
