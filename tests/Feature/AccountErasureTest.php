<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Bill;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\Payment;
use App\Models\Unit;
use App\Models\User;
use App\Services\Account\AccountErasure;
use App\Services\Account\MembershipLedger;
use App\Services\Auth\PasswordConfirmation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** حذفِ کاملِ کاربر از ساکنا («جزئیات ۶»، بندِ ۴): حساب و داده‌اش در همه‌ی مجتمع‌ها می‌رود و مجتمع سالم می‌ماند. */
class AccountErasureTest extends TestCase
{
    use RefreshDatabase;

    private Complex $complex;

    private Unit $unit;

    private User $admin;

    private User $victim;

    private User $neighbor;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->complex = Complex::factory()->create(['name' => 'برج نور']);
        $this->unit = Unit::factory()->create(['complex_id' => $this->complex->id]);
        $this->admin = User::factory()->create(['complex_id' => null, 'role' => UserRole::SuperAdmin, 'is_active' => true]);
        $this->victim = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'name' => 'پریسا', 'phone' => '09120001122']);
        $this->neighbor = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::Owner, 'is_active' => true]);
        $other = Complex::factory()->create(['name' => 'پاساژ آفتاب']);
        app(MembershipLedger::class)->start($this->victim, $other, UserRole::Owner, ComplexMembership::SOURCE_DIRECT, null, false);
    }

    private function erase(User $by, User $user)
    {
        return $this->actingAs($by)->withSession([PasswordConfirmation::KEY => now()->timestamp])->deleteJson("/api/v1/system/members/{$user->id}");
    }

    public function test_the_person_and_everything_theirs_leaves_every_complex(): void
    {
        [$c, $u, $id] = [$this->complex->id, $this->unit->id, $this->victim->id];
        $bill = Bill::factory()->create(['complex_id' => $c, 'unit_id' => $u, 'status' => 'pending', 'paid_amount' => 0, 'total_amount' => 500]);
        Storage::disk('local')->put('receipts/a.jpg', 'x');
        $payment = Payment::factory()->create(['complex_id' => $c, 'unit_id' => $u, 'bill_id' => $bill->id, 'user_id' => $id, 'status' => 'pending', 'receipt_path' => 'receipts/a.jpg']);
        DB::table('payment_files')->insert(['complex_id' => $c, 'payment_id' => $payment->id, 'path' => 'receipts/b.jpg', 'name' => 'b']);
        DB::table('unit_user')->insert(['complex_id' => $c, 'unit_id' => $u, 'user_id' => $id, 'relation' => 'owner', 'is_current' => true]);
        $chat = fn (string $type, ?int $user): int => DB::table('conversations')->insertGetId(['complex_id' => $c, 'type' => $type, 'key' => $type.$user, 'user_id' => $user, 'last_message_id' => 0]);
        [$group, $saved] = [$chat('group', null), $chat('saved', $id)];
        $say = fn (int $conversation, int $user, ?int $from = null): int => DB::table('messages')->insertGetId([
            'complex_id' => $c, 'conversation_id' => $conversation, 'user_id' => $user, 'author_name' => 'n', 'body' => 'متن', 'forwarded_from_id' => $from, 'forwarded_author_name' => $from ? 'پریسا' : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $first = $say($group, $this->neighbor->id);
        $theirs = $say($group, $id);
        $forward = $say($group, $this->neighbor->id, $theirs);
        $last = $say($group, $id);
        $say($saved, $id);
        DB::table('conversations')->where('id', $group)->update(['last_message_id' => $last]);
        $case = DB::table('incidents')->insertGetId(['complex_id' => $c, 'reporter_id' => $id, 'kind' => 'incident', 'title' => 't', 'category' => 'water', 'description' => 'd', 'occurred_on' => '2026-12-01', 'severity' => 'normal', 'status' => 'registered', 'visibility' => 'managers', 'from_manager' => false]);
        DB::table('incident_units')->insert(['incident_id' => $case, 'unit_id' => $u]);

        $this->actingAs($this->admin)->getJson("/api/v1/system/members/{$id}/erasure")->assertOk()
            ->assertJsonPath('complexes.0.name', 'برج نور')->assertJsonPath('complexes.0.leavesWithoutManager', true)
            ->assertJsonPath('complexes.1.leavesWithoutManager', false)->assertJsonPath('payments', 1)->assertJsonPath('messages', 3)->assertJsonPath('cases', 1);

        $this->erase($this->admin, $this->victim)->assertOk();

        foreach (['users' => 'id', 'payments' => 'user_id', 'messages' => 'user_id', 'complex_memberships' => 'user_id', 'unit_user' => 'user_id', 'incidents' => 'reporter_id'] as $table => $column) {
            $this->assertSame(0, DB::table($table)->where($column, $id)->count(), $table);
        }
        Storage::disk('local')->assertMissing('receipts/a.jpg');
        $this->assertSame('unpaid', DB::table('bills')->where('id', $bill->id)->value('status'), 'قبض در انتظار تأیید رسیدی ماند که دیگر نیست.');
        // گفت‌وگوی دیگران می‌ماند و آخرین پیامش درست است؛ نامِ او از پیامِ هدایت‌شده هم افتاد
        $this->assertSame([$first, $forward], DB::table('messages')->where('conversation_id', $group)->pluck('id')->all());
        $this->assertNull(DB::table('messages')->where('id', $forward)->value('forwarded_author_name'));
        $this->assertSame($forward, (int) DB::table('conversations')->where('id', $group)->value('last_message_id'));
        $this->assertSame(0, DB::table('conversations')->where('id', $saved)->count());
        $this->assertNotNull(Complex::find($c)->fresh());
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.erased', 'user_id' => $this->admin->id]);
        $this->assertSame([], app(MembershipLedger::class)->violations());

        // شماره آزاد است و دوباره می‌تواند از صفر ثبت‌نام کند
        $this->assertSame(0, DB::table('users')->where('phone', '09120001122')->count());
    }

    public function test_only_a_super_admin_erases_and_never_an_admin_account(): void
    {
        $this->erase($this->victim, $this->neighbor)->assertForbidden();
        $this->flushSession();
        $this->actingAs($this->admin)->deleteJson("/api/v1/system/members/{$this->neighbor->id}")->assertForbidden();
        $this->erase($this->admin, $this->admin)->assertStatus(422);
        $second = User::factory()->create(['complex_id' => null, 'role' => UserRole::SuperAdmin, 'is_active' => true]);
        $this->erase($this->admin, $second)->assertStatus(422)->assertJsonPath('code', 'member.super_admin');
        $this->assertNotNull($this->neighbor->fresh());
    }

    /** جدولِ تازه‌ای که با کلیدِ محدودکننده به کاربر وصل شود حذف را می‌شکند؛ این‌جا پیش از سرور معلوم می‌شود */
    public function test_every_restricting_key_to_users_is_handled(): void
    {
        $restricting = [];
        foreach (Schema::getTables() as $table) {
            foreach (Schema::getForeignKeys($table['name']) as $key) {
                if ($key['foreign_table'] === 'users' && ! in_array($key['on_delete'], ['cascade', 'set null'], true)) {
                    $restricting[] = $table['name'].'.'.$key['columns'][0];
                }
            }
        }
        $handled = [...array_map(fn (string $t, string $c): string => "{$t}.{$c}", array_keys(AccountErasure::OWNED), AccountErasure::OWNED), 'wallet_transactions.user_id'];

        $this->assertNotEmpty($restricting);
        $this->assertSame([], array_values(array_diff($restricting, $handled)));
    }
}
