<?php

namespace Tests\Feature;

use App\Enums\ComplexType;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexInvitation;
use App\Models\ComplexMembership;
use App\Models\Unit;
use App\Models\User;
use App\Services\Account\PhoneSheet;
use App\Support\Information\InformationForms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

/**
 * دعوت، ساکنین و ظرفیت (مرحلهٔ ۱۶ · فاز ۶).
 *
 * سه چیز این‌جا گران تمام می‌شود: لینکی که مستقیم عضو می‌کند، سقفِ دو نفر برای هر واحد، و این‌که عضو ناسازگاری را نمی‌بیند
 * ولی مدیر باید بداند کدام واحد و چه کسانی.
 */
class InvitationsAndResidentsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $completeByDefault = false;

    private Complex $complex;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->complex = Complex::factory()->create(['name' => 'برج دعوت']);
        $this->manager = $this->member(UserRole::ComplexAdmin, 'مدیر');
    }

    /* ── لینکِ مستقیم ─────────────────────────────────────────────────── */

    public function test_the_direct_link_makes_a_member_at_once_and_the_dashboard_waits_for_the_unit_form(): void
    {
        $code = $this->code('invite-link');
        $this->postJson('/api/v1/join-link/preview', ['code' => $code])->assertOk()
            ->assertExactJson(['complexName' => 'برج دعوت', 'mode' => 'direct']);

        $guest = $this->registrant();
        $this->as($guest)->postJson('/api/v1/join-link/enter', ['code' => $code])->assertCreated();

        $membership = ComplexMembership::withoutGlobalScopes()->where('user_id', $guest->id)->sole();
        $this->assertSame([$this->complex->id, 'active', 'invite_link'], [$membership->complex_id, $membership->status, $membership->source]);
        $this->assertSame($this->complex->id, $guest->fresh()->complex_id);
        $this->assertSame(0, ComplexInvitation::count(), 'لینک درخواست نمی‌سازد.');
        $this->as($guest)->getJson('/api/v1/my-bills')->assertStatus(423)->assertJsonPath('code', 'unit.incomplete');
        $this->assertDatabaseHas('audit_logs', ['action' => 'membership.joined_by_link']);
    }

    public function test_the_link_adds_a_second_complex_without_touching_the_first(): void
    {
        $other = Complex::factory()->create();
        $member = User::factory()->create(['complex_id' => $other->id, 'role' => UserRole::Tenant, 'is_active' => true]);

        $code = $this->code('invite-link');
        $this->as($member)->postJson('/api/v1/join-link/enter', ['code' => $code])->assertCreated();

        $this->assertSame(2, ComplexMembership::withoutGlobalScopes()->active()->where('user_id', $member->id)->count());
        $this->assertSame($this->complex->id, $member->fresh()->complex_id, 'همان لحظه وارد داشبورد همین مجتمع می‌شود.');
    }

    public function test_a_new_link_kills_the_old_one_and_never_touches_the_qr(): void
    {
        $qr = $this->code('join-link');
        $old = $this->code('invite-link');
        $new = $this->codeOf($this->as($this->manager)->postJson('/api/v1/invite-link/rotate')->assertOk());

        $guest = $this->registrant();
        $this->as($guest)->postJson('/api/v1/join-link/enter', ['code' => $old])->assertUnprocessable()->assertJsonPath('code', 'join_link.invalid');
        $this->assertNull($guest->fresh()->complex_id);
        $this->postJson('/api/v1/join-link/preview', ['code' => $old])->assertNotFound();
        $this->postJson('/api/v1/join-link/preview', ['code' => $qr])->assertOk()->assertJsonPath('mode', 'request');
        $this->as($guest)->postJson('/api/v1/join-link/enter', ['code' => $new])->assertCreated();
    }

    /** QR روی تابلوی لابی است؛ اگر کدش مستقیم عضو می‌کرد، هر رهگذری عضو می‌شد */
    public function test_a_qr_code_never_enters_directly_and_a_direct_code_never_makes_a_request(): void
    {
        [$qr, $direct] = [$this->code('join-link'), $this->code('invite-link')];
        $guest = $this->registrant();
        $this->as($guest)->postJson('/api/v1/join-link/enter', ['code' => $qr])->assertUnprocessable();
        $this->as($guest)->postJson('/api/v1/join-requests', ['code' => $direct])->assertUnprocessable();
        foreach ([null, '', ['x'], 'کوتاه', str_repeat('A', 22)] as $bad) {
            $this->as($guest)->postJson('/api/v1/join-link/enter', ['code' => $bad])->assertUnprocessable();
        }
        $this->assertNull($guest->fresh()->complex_id);
        $this->assertSame(0, ComplexInvitation::count());
    }

    public function test_a_suspended_member_a_suspended_complex_and_the_platform_admin_are_refused(): void
    {
        $code = $this->code('invite-link');
        $member = $this->member(UserRole::Owner, 'معلق');
        $this->as($this->manager)->patchJson("/api/v1/residents/{$member->id}/toggle-active")->assertOk();
        $this->as($member)->postJson('/api/v1/join-link/enter', ['code' => $code])->assertUnprocessable()->assertJsonPath('code', 'account.already_member');

        $admin = User::factory()->create(['complex_id' => null, 'role' => UserRole::SuperAdmin, 'is_active' => true]);
        $this->as($admin)->postJson('/api/v1/join-link/enter', ['code' => $code])->assertUnprocessable();

        $this->complex->forceFill(['is_active' => false])->save();
        $this->as($this->registrant())->postJson('/api/v1/join-link/enter', ['code' => $code])->assertUnprocessable();
    }

    public function test_only_the_primary_manager_reads_or_changes_the_direct_link(): void
    {
        $owner = $this->declared('1', 'owner');
        foreach ([['get', ''], ['post', ''], ['post', '/rotate'], ['delete', '']] as [$method, $suffix]) {
            $this->as($owner)->json($method, '/api/v1/invite-link'.$suffix)->assertForbidden();
        }
        $this->code('invite-link');
        $this->as($this->manager)->deleteJson('/api/v1/invite-link')->assertOk()->assertJsonPath('link', null);
        // کد در هیچ پاسخِ دیگری نمی‌آید
        $this->assertStringNotContainsString('invite_code', (string) $this->as($owner)->getJson('/api/v1/me')->getContent());
    }

    /* ── سقفِ دو برابر ────────────────────────────────────────────────── */

    public function test_nobody_enters_past_two_people_per_unit_by_any_road_until_someone_leaves(): void
    {
        $this->complex->forceFill(['units_purchased' => 1])->save();
        $first = $this->declared('1', 'owner');
        $this->declared('1', 'tenant');
        $guest = $this->registrant('09123330001');
        [$qr, $direct] = [$this->code('join-link'), $this->code('invite-link')];

        $this->as($guest)->postJson('/api/v1/join-link/enter', ['code' => $direct])
            ->assertConflict()->assertJsonPath('code', 'membership.capacity_full');

        $this->as($guest)->postJson('/api/v1/join-requests', ['code' => $qr])->assertStatus(202);
        $request = ComplexInvitation::query()->sole();
        $this->as($this->manager)->postJson("/api/v1/join-requests/{$request->id}/approve")
            ->assertConflict()->assertJsonPath('code', 'membership.capacity_full');
        $this->assertSame(ComplexInvitation::PENDING, $request->fresh()->status);

        $this->as($this->manager)->postJson('/api/v1/sent-invitations/bulk', ['rows' => [['phone' => '09123330002']]])
            ->assertOk()->assertJsonPath('invited', 0)->assertJsonPath('failed', 1);

        // «مگر اینکه مدیر تعدادی از افراد قبلی را حذف کند»
        $this->as($this->manager)->deleteJson("/api/v1/residents/{$first->id}")->assertOk();
        $this->as($this->manager)->postJson("/api/v1/join-requests/{$request->id}/approve")->assertOk();
        $this->assertSame($this->complex->id, $guest->fresh()->complex_id);
    }

    public function test_waiting_invitations_hold_a_seat_and_resending_does_not_take_another(): void
    {
        $this->complex->forceFill(['units_purchased' => 1])->save();
        $send = fn (string ...$phones): TestResponse => $this->as($this->manager)
            ->postJson('/api/v1/sent-invitations/bulk', ['rows' => array_map(fn ($phone) => ['phone' => $phone], $phones)])->assertOk();

        $this->assertSame(['invited', 'invited', 'failed'], array_column($send('09123330001', '09123330002', '09123330003')->json('results'), 'status'));
        $send('09123330001')->assertJsonPath('invited', 1);
        $this->assertSame(2, ComplexInvitation::query()->invites()->live()->count());
    }

    /* ── ناسازگاری با نام‌ها ───────────────────────────────────────────── */

    public function test_the_manager_learns_which_unit_and_who_while_the_members_see_nothing(): void
    {
        $this->complex->forceFill(['units_purchased' => 2])->save();
        $this->declared('6', 'owner', 'علی الف');
        $this->declared('6', 'tenant', 'بابک ب');
        $third = $this->declared('6', 'owner', 'جواد ج');

        $lock = $this->as($this->manager)->getJson('/api/v1/bill-batches')->assertStatus(423)->assertJsonPath('code', 'complex.capacity_mismatch');
        $issue = $lock->json('issues.0');
        $this->assertSame(['unit_people', '6'], [$issue['kind'], $issue['unit']]);
        $this->assertEqualsCanonicalizing(['علی الف', 'بابک ب', 'جواد ج'], $issue['people']);

        // خودِ عضو: نه خطا، نه قفل، نه نامِ دیگران
        $me = $this->as($third)->getJson('/api/v1/me')->assertOk();
        $this->assertNull($me->json('user.lock'));
        $this->assertStringNotContainsString('علی الف', (string) $me->getContent());

        $this->as($this->manager)->deleteJson("/api/v1/residents/{$third->id}")->assertOk();
        $this->as($this->manager)->getJson('/api/v1/bill-batches')->assertOk();
    }

    public function test_more_distinct_unit_numbers_than_purchased_name_the_extra_ones(): void
    {
        $this->complex->forceFill(['units_purchased' => 2])->save();
        $this->declared('1', 'owner');
        $this->declared('2', 'owner');
        $extra = $this->declared('11', 'owner', 'نفر یازده');

        $issue = $this->as($this->manager)->getJson('/api/v1/bill-batches')->assertStatus(423)->json('issues.0');
        $this->assertSame('units', $issue['kind']);
        $this->assertStringContainsString('11', $issue['message']);
        $this->assertSame(['نفر یازده'], $issue['people']);

        // مدیر جای درست را تعیین می‌کند؛ اعلامِ اشتباهِ قبلی دیگر ناسازگاری نیست
        $unit = Unit::withoutGlobalScopes()->where('unit_number', '1')->sole();
        $this->as($this->manager)->putJson("/api/v1/residents/{$extra->id}", ['role' => 'tenant', 'unit_id' => $unit->id])->assertOk();
        $this->as($this->manager)->getJson('/api/v1/bill-batches')->assertOk();
    }

    /* ── اکسل ─────────────────────────────────────────────────────────── */

    public function test_the_sheet_is_read_from_any_cell_and_nothing_is_sent_before_the_manager_confirms(): void
    {
        $member = $this->member(UserRole::Owner, 'عضو');
        $file = $this->sheet([
            ['نام', 'موبایل', 'یادداشت'],
            ['علی', '۰۹۱۲۱۱۱۱۱۱۱', 'تلفن ثابت 02188776655'],
            ['رضا', 9122222222, '+98 912 333 3333 / 0912-444-4444'],
            ['تکراری', '00989121111111', $member->phone],
        ]);

        $preview = $this->as($this->manager)->post('/api/v1/sent-invitations/import', ['file' => $file], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(['09121111111', '09122222222', '09123333333', '09124444444'], $preview->json('phones'));
        $this->assertSame([$member->phone], $preview->json('alreadyMembers'));
        $this->assertSame(1, $preview->json('duplicates'));
        $this->assertCount(1, $preview->json('unreadable'));
        $this->assertSame(0, ComplexInvitation::count());

        $rows = array_map(fn ($phone) => ['phone' => $phone], $preview->json('phones'));
        $this->as($this->manager)->postJson('/api/v1/sent-invitations/bulk', ['rows' => $rows])->assertOk()->assertJsonPath('invited', 4);
    }

    #[DataProvider('badFiles')]
    public function test_a_broken_or_disguised_file_is_refused(string $name, string $content): void
    {
        $file = UploadedFile::fake()->createWithContent($name, $content);
        $this->as($this->manager)->post('/api/v1/sent-invitations/import', ['file' => $file], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    /** @return array<string, array{string, string}> */
    public static function badFiles(): array
    {
        return [
            'متن با پسوند اکسل' => ['a.xlsx', 'سلام'],
            'زیپ خراب' => ['a.xlsx', "PK\x03\x04".str_repeat('x', 200)],
            'پسوند دیگر' => ['a.html', '<html><body>09121111111</body></html>'],
            'php' => ['a.php', '<?php echo 1;'],
        ];
    }

    /** فایلِ چندکیلوبایتی که چند ده مگابایت باز می‌شود پیش از خواندن رد می‌شود */
    public function test_a_zip_bomb_is_refused_before_it_is_opened(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'bomb').'.xlsx';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('xl/worksheets/sheet1.xml', str_repeat('0', PhoneSheet::MAX_UNPACKED + 1));
        $zip->close();

        try {
            $this->expectExceptionMessage('این فایل خوانده نشد');
            app(PhoneSheet::class)->read($path, 'xlsx');
        } finally {
            unlink($path);
        }
    }

    public function test_a_unit_never_imports_or_invites(): void
    {
        $owner = $this->declared('1', 'owner');
        $this->as($owner)->post('/api/v1/sent-invitations/import', ['file' => $this->sheet([['09121111111']])], ['Accept' => 'application/json'])->assertForbidden();
        $this->as($owner)->deleteJson('/api/v1/sent-invitations/history')->assertForbidden();
    }

    /* ── تاریخچه ──────────────────────────────────────────────────────── */

    public function test_clearing_the_history_hides_closed_rows_only_and_keeps_every_record(): void
    {
        $this->as($this->manager)->postJson('/api/v1/sent-invitations/bulk', ['rows' => [['phone' => '09123330001'], ['phone' => '09123330002']]])->assertOk();
        $revoked = ComplexInvitation::where('phone', '09123330001')->sole();
        $this->as($this->manager)->deleteJson("/api/v1/sent-invitations/{$revoked->id}")->assertOk();
        $rows = fn (string $kind = 'invites'): array => array_column($this->as($this->manager)->getJson("/api/v1/sent-invitations/history?kind={$kind}")->assertOk()->json('data'), 'phone');
        $this->assertCount(2, $rows());
        $logs = \DB::table('audit_logs')->count();

        $this->travel(1)->minutes();
        $this->as($this->manager)->deleteJson('/api/v1/sent-invitations/history?kind=invites')->assertOk();

        $this->assertSame(['09123330002'], $rows(), 'دعوت در انتظار تاریخچه نیست و می‌ماند.');
        $this->assertSame(2, ComplexInvitation::count(), 'هیچ ردیفی حذف نمی‌شود.');
        $this->assertSame($logs + 1, \DB::table('audit_logs')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'invitation.history_cleared']);
        $this->assertNull($this->complex->fresh()->requests_history_cleared_at, 'تاریخچه‌ی درخواست‌ها جداست.');
    }

    /* ── جدولِ ساکنین ─────────────────────────────────────────────────── */

    public function test_the_table_follows_unit_numbers_and_finds_by_name_phone_or_unit(): void
    {
        $this->declared('12', 'tenant', 'پریسا نوری', '09121110001');
        $this->declared('2', 'owner', 'آرش صادقی', '09121110002');
        $this->declared('10', 'owner', 'مریم ایزدی', '09121110003');

        $this->assertSame(['آرش صادقی', 'مریم ایزدی', 'پریسا نوری'], $this->names(''), 'واحد ۲ قبل از ۱۰ و ۱۲');
        $this->assertSame(['آرش صادقی', 'مریم ایزدی', 'پریسا نوری'], $this->names('sort=name'));
        $this->assertSame(['پریسا نوری'], $this->names('search='.urlencode('۱۲')), '«۱۲» شماره‌ی واحد است، نه تکه‌ی ۰۹۱۲');
        $this->assertSame(['مریم ایزدی'], $this->names('search='.urlencode('0912 111 0003')));
        $this->assertSame(['پریسا نوری'], $this->names('search='.urlencode('پریسا')));
        $this->assertSame([], $this->names('search='.urlencode('مالک واحد ۱۲')));
        $this->assertSame(['پریسا نوری'], $this->names('search='.urlencode('مستأجر واحد ۱۲')));
        $this->assertSame(['پریسا نوری'], $this->names('role=tenant'));

        $row = $this->as($this->manager)->getJson('/api/v1/residents?role=tenant')->json('data.0');
        $this->assertSame(['number' => '12', 'linked' => true], $row['unit']);
    }

    public function test_a_commercial_table_carries_the_business_and_an_unplaced_member_keeps_its_number(): void
    {
        $this->complex->forceFill(['type' => ComplexType::Commercial])->save();
        $details = ['business_type' => 'clothing', 'business_name' => 'فروشگاه نمونه'];
        $this->declared('3', 'owner', 'الف', null, $details);
        $this->declared('3', 'owner', 'ب', null, $details);

        $data = $this->as($this->manager)->getJson('/api/v1/residents')->assertOk()->assertJsonPath('commercial', true)->json('data');
        $this->assertSame(['پوشاک', 'فروشگاه نمونه'], [$data[0]['businessType'], $data[0]['businessName']]);
        $this->assertSame([true, false], array_column(array_column($data, 'unit'), 'linked'));
    }

    /* ── نمای کلی ─────────────────────────────────────────────────────── */

    public function test_the_overview_switches_between_owner_tenant_and_the_registered_form(): void
    {
        $owner = $this->declared('5', 'owner', 'مالک پنج', null, ['area' => 90]);
        $tenant = $this->declared('5', 'tenant', 'مستأجر پنج', null, ['area' => 120]);

        $view = $this->as($this->manager)->getJson("/api/v1/residents/{$tenant->id}/overview")->assertOk();
        $this->assertSame([90, 120], [(int) $view->json('sources.owner.values.area'), (int) $view->json('sources.tenant.values.area')]);
        $this->assertNull($view->json('registered'), 'تا مدیر ثبت نکرده «اطلاعات ثبت شده» خاموش است.');

        $values = (array) $view->json('sources.owner.values');
        $this->as($this->manager)->putJson('/api/v1/units/'.$view->json('unit.id').'/information', [...$values, 'area' => 101])->assertOk();
        // ثبت‌شده‌ی مدیر پس از رفتنِ شخص هم می‌ماند
        $this->as($this->manager)->deleteJson("/api/v1/residents/{$owner->id}")->assertOk();
        $after = $this->as($this->manager)->getJson("/api/v1/residents/{$tenant->id}/overview")->assertOk();
        $this->assertSame(101, (int) $after->json('registered.values.area'));
        $this->assertNull($after->json('sources.owner'));
    }

    public function test_an_unplaced_member_shows_only_their_own_form_and_outsiders_get_nothing(): void
    {
        $this->declared('5', 'owner', 'جای پر');
        $waiting = $this->declared('5', 'owner', 'منتظر');
        $view = $this->as($this->manager)->getJson("/api/v1/residents/{$waiting->id}/overview")->assertOk()
            ->assertJsonPath('unit', null)->assertJsonPath('waitingFor', '5');
        $this->assertSame('منتظر', $view->json('sources.owner.name'));

        $foreign = User::factory()->create(['complex_id' => Complex::factory()->create()->id, 'role' => UserRole::Owner, 'is_active' => true]);
        $this->assertContains($this->as($this->manager)->getJson("/api/v1/residents/{$foreign->id}/overview")->status(), [403, 404]);
        $this->as($waiting)->getJson("/api/v1/residents/{$waiting->id}/overview")->assertForbidden();
    }

    /* ── کمکی ─────────────────────────────────────────────────────────── */

    /** @return list<string> */
    private function names(string $query): array
    {
        return array_column($this->as($this->manager)->getJson('/api/v1/residents?'.$query)->assertOk()->json('data'), 'name');
    }

    private function code(string $path): string
    {
        $response = $this->as($this->manager)->postJson('/api/v1/'.$path);
        $this->app['auth']->forgetGuards();

        return $this->codeOf($response);
    }

    private function codeOf(TestResponse $response): string
    {
        return (string) str((string) $response->json('link'))->after('#');
    }

    private function registrant(?string $phone = null): User
    {
        return User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner, 'is_active' => true, ...($phone ? ['phone' => $phone] : [])]);
    }

    private function member(UserRole $role, string $name, ?string $phone = null): User
    {
        return User::factory()->create(['complex_id' => $this->complex->id, 'role' => $role, 'is_active' => true, 'name' => $name, ...($phone ? ['phone' => $phone] : [])]);
    }

    /** @param  array<string, mixed>  $details */
    private function declared(string $number, string $relation, string $name = 'ساکن', ?string $phone = null, array $details = []): User
    {
        $user = $this->member(UserRole::Owner, $name, $phone);
        $this->as($user)->putJson('/api/v1/my-unit/information', [...self::unitForm($this->complex->fresh()), ...$details, 'unit_digits' => $number, 'relation' => $relation])->assertOk();

        return $user->fresh();
    }

    /** @return array<string, mixed> */
    private static function unitForm(Complex $complex): array
    {
        $values = [];
        foreach (InformationForms::unit($complex->type) as $field) {
            if ($field['required'] ?? false) {
                $values[$field['name']] = match ($field['kind']) {
                    'integer', 'decimal' => $field['min'] ?? 1 ?: 1,
                    'select' => $field['options'][0]['value'] ?? array_key_first($field['options']),
                    'multi', 'pick' => [],
                    default => 'نمونه',
                };
            }
        }

        return $values;
    }

    /** @param  list<list<mixed>>  $rows */
    private function sheet(array $rows): UploadedFile
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray($rows);
        $path = tempnam(sys_get_temp_dir(), 'sheet');
        (new Xlsx($book))->save($path);
        $file = UploadedFile::fake()->createWithContent('شماره‌ها.xlsx', (string) file_get_contents($path));
        unlink($path);

        return $file;
    }

    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($user->id));
    }
}
