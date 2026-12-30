<?php

namespace Tests\Feature;

use App\Enums\ManagerPermission;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Unit;
use App\Models\User;
use App\Services\Account\MembershipLedger;
use App\Services\Messenger\ConversationDirectory;
use App\Services\Units\TenureService;
use App\Support\PrivateFiles;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * پیام‌رسان — «جزئیات ۶»، بندِ ۲: گروهی از افراد، حذفِ گروه، سنجاقِ فهرست، گفت‌وگوی خصوصی با کلیک روی نام، انتخابِ چند
 * پیام، پاک کردنِ تاریخچه و اختیارهای ناظر.
 */
class MessengerCareTest extends TestCase
{
    use RefreshDatabase;

    protected bool $membersDeclareUnits = true;

    private Complex $complex;

    private User $manager;

    private User $owner;

    private User $tenant;

    private User $neighbour;

    private Conversation $channel;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(PrivateFiles::name());
        $this->complex = Complex::factory()->create(['name' => 'مجتمع آفتاب', 'messenger_enabled' => true]);
        $this->manager = $this->person('مدیر', UserRole::ComplexAdmin);
        $this->owner = $this->person('مالک ده', UserRole::Owner);
        $this->tenant = $this->person('مستأجر ده', UserRole::Tenant);
        $this->neighbour = $this->person('مالک یازده', UserRole::Owner);

        $ten = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '10']);
        $eleven = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '11']);
        app(TenureService::class)->open($ten, $this->owner, ResidentRelation::Owner, 100, now()->subYear());
        app(TenureService::class)->open($ten, $this->tenant, ResidentRelation::Tenant, 100, now()->subMonth());
        app(TenureService::class)->open($eleven, $this->neighbour, ResidentRelation::Owner, 100, now()->subYear());

        app(TenantContext::class)->set(null);
        $this->channel = app(ConversationDirectory::class)->channel($this->complex);
    }

    /* ── گروهی از افراد ─────────────────────────────────────────────────── */

    public function test_a_group_of_people_is_seen_only_by_the_people_in_it(): void
    {
        $group = $this->peopleGroup([$this->tenant->id, $this->neighbour->id]);
        $this->say($this->manager, $group, 'سلام به شما دو نفر');

        foreach ([$this->manager, $this->tenant, $this->neighbour] as $inside) {
            $this->as($inside)->getJson($this->url($group, '/messages'))->assertOk()->assertJsonPath('messages.0.body', 'سلام به شما دو نفر');
        }
        // هم‌واحدیِ مستأجر عضو نیست، پس گروه برایش «نیست»
        $this->as($this->owner)->getJson($this->url($group, '/messages'))->assertNotFound();
        $this->as($this->owner)->postJson($this->url($group, '/messages'), ['body' => 'x'])->assertNotFound();

        $this->as($this->manager)->getJson($this->url($group, '/info'))->assertOk()
            ->assertJsonPath('counts.members', 3)->assertJsonPath('counts.managers', 1);

        // با پایانِ عضویت همان لحظه از گروه بیرون است
        app(MembershipLedger::class)->end($this->neighbour, 'خروج', $this->manager, $this->complex->id);
        $this->as($this->manager)->getJson($this->url($group, '/info'))->assertJsonPath('counts.members', 2);
    }

    public function test_the_group_is_built_from_units_or_people_of_this_community_only(): void
    {
        $other = Complex::factory()->create();
        $stranger = User::factory()->create(['complex_id' => $other->id, 'role' => UserRole::Owner, 'is_active' => true]);
        $create = fn (array $data) => $this->as($this->manager)->postJson('/api/v1/messenger/conversations', ['type' => 'group', 'title' => 'گروه', ...$data]);

        $create(['user_ids' => [$stranger->id]])->assertJsonValidationErrors('user_ids.0');
        $create([])->assertJsonValidationErrors('unit_ids');
        $create(['user_ids' => [$this->owner->id], 'unit_ids' => [Unit::first()->id]])->assertJsonValidationErrors('unit_ids');
        $this->as($this->owner)->postJson('/api/v1/messenger/conversations', ['type' => 'group', 'title' => 'x', 'user_ids' => [$this->tenant->id]])->assertForbidden();

        // هر نفر با نام، نقش و شماره‌ی واحد در فهرستِ انتخاب
        $members = $this->as($this->manager)->getJson('/api/v1/messenger/conversations')->json('members');
        $this->assertContains('مستأجر ده · '.UserRole::Tenant->label().' واحد 10', array_column($members, 'label'));
    }

    /** رأی‌دهنده‌ها فقط همان افرادند، نه هم‌واحدی‌هایشان. */
    public function test_a_poll_in_a_group_of_people_counts_those_people(): void
    {
        $group = $this->peopleGroup([$this->tenant->id, $this->neighbour->id]);
        $poll = $this->as($this->manager)->postJson($this->url($group, '/messages'), ['poll_question' => 'ساعت جلسه؟', 'poll_options' => ['۱۸', '۱۹']])
            ->assertCreated()->json('message.poll');
        $this->assertEquals(2, $poll['eligibleWeight']);

        $this->as($this->tenant)->postJson("/api/v1/messenger/polls/{$poll['id']}/vote", ['option_id' => $poll['options'][0]['id']])
            ->assertOk()->assertJsonPath('poll.turnoutPercent', 50);
    }

    public function test_the_manager_fully_deletes_a_made_group_and_nothing_else(): void
    {
        $group = $this->peopleGroup([$this->tenant->id]);
        $this->as($this->tenant)->post($this->url($group, '/messages'), ['attachment' => UploadedFile::fake()->image('a.png')])->assertCreated();
        $path = Message::withoutGlobalScopes()->where('conversation_id', $group->id)->value('attachment_path');
        Storage::disk(PrivateFiles::name())->assertExists($path);

        $this->as($this->tenant)->deleteJson($this->url($group))->assertForbidden();
        $this->as($this->manager)->deleteJson($this->url($group))->assertOk();

        $this->assertDatabaseMissing('conversations', ['id' => $group->id]);
        $this->assertDatabaseMissing('messages', ['conversation_id' => $group->id]);
        $this->assertDatabaseMissing('conversation_people', ['conversation_id' => $group->id]);
        Storage::disk(PrivateFiles::name())->assertMissing($path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'messenger.group_deleted']);

        app(TenantContext::class)->set(null);
        $directory = app(ConversationDirectory::class);
        foreach ([$this->channel, $directory->savedThread($this->complex, $this->manager), $directory->userThread($this->complex, $this->owner)] as $fixed) {
            $this->as($this->manager)->deleteJson($this->url($fixed))->assertConflict()->assertJsonPath('code', 'messenger.not_removable');
        }

        $list = collect($this->as($this->manager)->getJson('/api/v1/messenger/conversations')->json('data'));
        $this->assertFalse($list->contains('canRemove', true));
    }

    /* ── سنجاقِ فهرست ───────────────────────────────────────────────────── */

    public function test_the_manager_keeps_chats_on_top_without_changing_anyone_elses_list(): void
    {
        app(TenantContext::class)->set(null);
        $directory = app(ConversationDirectory::class);
        $saved = $directory->savedThread($this->complex, $this->manager);
        $this->say($this->manager, $this->channel, 'تازه‌ترین');

        $first = fn (User $who) => $this->as($who)->getJson('/api/v1/messenger/conversations')->assertOk()->json('data.0');
        $this->assertSame($this->channel->id, $first($this->manager)['id']);

        $this->as($this->manager)->postJson($this->url($saved, '/top'), ['top' => true])->assertOk()->assertJsonPath('top', true);
        $this->assertSame($saved->id, $first($this->manager)['id']);
        $this->assertTrue($first($this->manager)['isTop']);
        // یک بار در فهرست، نه دو بار
        $ids = array_column($this->as($this->manager)->getJson('/api/v1/messenger/conversations')->json('data'), 'id');
        $this->assertSame($ids, array_values(array_unique($ids)));

        $this->as($this->manager)->postJson($this->url($saved, '/top'), ['top' => false])->assertOk();
        $this->assertSame($this->channel->id, $first($this->manager)['id']);

        $this->as($this->owner)->postJson($this->url($this->channel, '/top'), ['top' => true])->assertForbidden();
        $this->assertFalse($first($this->owner)['canTop']);
    }

    /* ── گفت‌وگوی خصوصی از روی نام ─────────────────────────────────────── */

    public function test_the_authors_name_opens_the_right_private_chat(): void
    {
        $fromOwner = $this->say($this->owner, $this->channel, 'از مالک');
        $fromManager = $this->say($this->manager, $this->channel, 'از مدیر');
        $open = fn (User $who, int $message) => $this->as($who)->postJson($this->url($this->channel, "/messages/{$message}/private"));

        $open($this->manager, $fromOwner)->assertOk()->assertJsonPath('conversation.type', 'user')->assertJsonPath('conversation.title', 'مالک ده');
        $open($this->tenant, $fromManager)->assertOk()->assertJsonPath('conversation.type', 'user')->assertJsonPath('conversation.title', 'مدیریت ساختمان');
        $open($this->tenant, $fromOwner)->assertOk()->assertJsonPath('conversation.type', 'pair');

        // دو همسایه: گفت‌وگوی تازه، از هر دو طرف همان یکی، و نه مدیر و نه نفرِ سوم نمی‌بینندش
        $direct = $open($this->neighbour, $fromOwner)->assertOk()->assertJsonPath('conversation.type', 'direct')->assertJsonPath('conversation.title', 'مالک ده')->json('conversation.id');
        $fromNeighbour = $this->say($this->neighbour, $this->channel, 'از همسایه');
        $this->assertSame($direct, $open($this->owner, $fromNeighbour)->json('conversation.id'));

        $thread = Conversation::withoutGlobalScopes()->find($direct);
        $secret = $this->say($this->neighbour, $thread, 'راز همسایه');
        $this->as($this->owner)->getJson($this->url($thread, '/messages'))->assertOk()->assertJsonPath('messages.0.body', 'راز همسایه');
        foreach ([$this->manager, $this->tenant] as $outsider) {
            $this->as($outsider)->getJson($this->url($thread, '/messages'))->assertNotFound();
            $this->as($outsider)->postJson($this->url($this->channel, '/forward'), ['message_id' => $secret])->assertNotFound();
        }
        $this->as($this->manager)->getJson('/api/v1/search?q='.urlencode('راز همسایه'))->assertOk()->assertJsonPath('total', 0);
        $this->assertNotContains($direct, array_column($this->as($this->manager)->getJson('/api/v1/messenger/conversations')->json('data'), 'id'));

        // خودش، و کسی که رفته
        $open($this->owner, $fromOwner)->assertUnprocessable();
        app(MembershipLedger::class)->end($this->neighbour, 'خروج', $this->manager, $this->complex->id);
        $this->as($this->owner)->postJson($this->url($thread, '/messages'), ['body' => 'هنوز هستی؟'])->assertForbidden();
        $open($this->owner, $fromNeighbour)->assertUnprocessable()->assertJsonPath('code', 'messenger.person_unavailable');
    }

    /** پیامِ گفت‌وگویی که نمی‌بیند راهِ رسیدن به نویسنده‌اش نیست. */
    public function test_a_private_chat_opens_only_from_a_visible_group_message(): void
    {
        $group = $this->peopleGroup([$this->tenant->id]);
        $hiddenFromNeighbour = $this->say($this->tenant, $group, 'داخل گروه');
        $this->as($this->neighbour)->postJson($this->url($group, "/messages/{$hiddenFromNeighbour}/private"))->assertNotFound();
        $this->as($this->neighbour)->postJson($this->url($this->channel, "/messages/{$hiddenFromNeighbour}/private"))->assertNotFound();
    }

    /* ── انتخابِ پیام‌ها ────────────────────────────────────────────────── */

    public function test_selected_messages_are_deleted_together_or_not_at_all(): void
    {
        $a = $this->say($this->owner, $this->channel, 'الف');
        $b = $this->say($this->tenant, $this->channel, 'ب');

        $this->removeMany($this->owner, $this->channel, [$a])->assertForbidden();
        $this->removeMany($this->manager, $this->channel, [$a, 999999])->assertNotFound();
        $this->assertFalse(Message::withoutGlobalScopes()->find($a)->isDeleted());

        $this->removeMany($this->manager, $this->channel, [$a, $b])->assertOk()->assertJsonCount(2, 'messages')->assertJsonPath('messages.0.isDeleted', true);

        // خصوصی: پیامِ خود بله؛ اگر یکی مالِ طرفِ دیگر باشد هیچ‌کدام
        app(TenantContext::class)->set(null);
        $chat = app(ConversationDirectory::class)->userThread($this->complex, $this->owner);
        $mine = $this->say($this->owner, $chat, 'من');
        $theirs = $this->say($this->manager, $chat, 'مدیر');
        $this->removeMany($this->owner, $chat, [$mine, $theirs])->assertForbidden();
        $this->assertFalse(Message::withoutGlobalScopes()->find($mine)->isDeleted());
        $this->removeMany($this->owner, $chat, [$mine])->assertOk();
    }

    public function test_selected_messages_are_forwarded_in_order_and_a_retry_adds_nothing(): void
    {
        $ids = [$this->say($this->owner, $this->channel, 'یک'), $this->say($this->tenant, $this->channel, 'دو')];
        app(TenantContext::class)->set(null);
        $saved = app(ConversationDirectory::class)->savedThread($this->complex, $this->neighbour);
        $send = fn (array $ids) => $this->as($this->neighbour)->postJson($this->url($saved, '/forward'), ['message_ids' => $ids, 'client_id' => 'abc']);

        $send(array_reverse($ids))->assertCreated()->assertJsonPath('messages.0.body', 'یک')->assertJsonPath('messages.1.forwardedFrom.authorName', 'مستأجر ده');
        $send($ids)->assertCreated();
        $this->assertSame(2, Message::withoutGlobalScopes()->where('conversation_id', $saved->id)->count());

        // یکی از انتخاب‌ها نظرسنجی است: هیچ‌کدام نمی‌رود
        $poll = $this->as($this->manager)->postJson($this->url($this->channel, '/messages'), ['poll_question' => 'رنگ؟', 'poll_options' => ['سفید', 'کرم']])->json('message.id');
        $this->as($this->neighbour)->postJson($this->url($saved, '/forward'), ['message_ids' => [$ids[0], $poll]])->assertUnprocessable();
        $this->assertSame(2, Message::withoutGlobalScopes()->where('conversation_id', $saved->id)->count());
    }

    /* ── پاک کردنِ تاریخچه ──────────────────────────────────────────────── */

    public function test_clearing_history_removes_everything_for_everyone(): void
    {
        $this->as($this->owner)->post($this->url($this->channel, '/messages'), ['body' => 'با عکس', 'attachment' => UploadedFile::fake()->image('b.png')])->assertCreated();
        $last = $this->say($this->tenant, $this->channel, 'حرف قدیمی');
        $path = Message::withoutGlobalScopes()->whereNotNull('attachment_path')->value('attachment_path');

        // نه واحد و نه مدیرِ فرعی
        ComplexMembership::withoutGlobalScopes()->where('user_id', $this->owner->id)->update(['permissions' => json_encode(ManagerPermission::values())]);
        $this->as($this->owner->fresh())->deleteJson($this->url($this->channel, '/messages'))->assertForbidden()->assertJsonPath('code', 'messenger.clear_forbidden');
        $this->assertFalse($this->as($this->owner->fresh())->getJson($this->url($this->channel, '/messages'))->json('rights.canClear'));

        $this->as($this->manager)->deleteJson($this->url($this->channel, '/messages'))->assertOk()->assertJsonPath('cleared', 2);

        foreach ([$this->manager, $this->tenant] as $who) {
            $this->as($who)->getJson($this->url($this->channel, '/messages'))->assertOk()->assertJsonCount(0, 'messages');
            $this->assertNull(collect($this->as($who)->getJson('/api/v1/messenger/conversations')->json('data'))->firstWhere('id', $this->channel->id)['lastMessage']);
        }
        Storage::disk(PrivateFiles::name())->assertMissing($path);
        $this->assertSame(0, DB::table('messages')->where('conversation_id', $this->channel->id)->where('body', '!=', '')->count());

        // صفحه‌ی بازِ دیگران هم خالی می‌شود، و پیامِ بعدی می‌ماند
        $after = $this->say($this->tenant, $this->channel, 'از نو');
        $this->as($this->neighbour)->getJson($this->url($this->channel, "/messages?since={$last}"))
            ->assertJsonPath('clearedUpTo', $last)->assertJsonPath('messages.0.id', $after);
    }

    /* ── ناظر ───────────────────────────────────────────────────────────── */

    public function test_the_moderator_hides_clears_and_deletes_only_in_their_group(): void
    {
        $this->as($this->manager)->postJson($this->url($this->channel, '/moderators'), ['user_id' => $this->owner->id, 'moderator' => true])->assertOk();
        $message = $this->say($this->tenant, $this->channel, 'پیام بد');

        $this->as($this->owner)->getJson($this->url($this->channel, '/messages'))->assertJsonPath('rights.canHide', true)->assertJsonPath('rights.canClear', true);
        $this->as($this->owner)->patchJson("/api/v1/messenger/{$message}/toggle-hide")->assertOk()
            ->assertJsonPath('message.isHidden', true)->assertJsonPath('message.body', 'پیام بد')->assertJsonPath('message.canDelete', true);
        $this->as($this->neighbour)->getJson($this->url($this->channel, '/messages'))->assertJsonPath('messages.0.body', null);
        $this->as($this->neighbour)->patchJson("/api/v1/messenger/{$message}/toggle-hide")->assertForbidden();
        $this->as($this->owner)->patchJson("/api/v1/messenger/{$message}/toggle-hide")->assertOk()->assertJsonPath('message.isHidden', false);
        $this->assertDatabaseHas('audit_logs', ['action' => 'messenger.message_hidden']);

        // پیامِ خودش هم، و نظرسنجیِ مدیر
        $own = $this->say($this->owner, $this->channel, 'خودم');
        $poll = $this->as($this->manager)->postJson($this->url($this->channel, '/messages'), ['poll_question' => 'رنگ؟', 'poll_options' => ['سفید', 'کرم']])->json('message');
        $this->removeMany($this->owner, $this->channel, [$own, $poll['id']])->assertOk();
        $this->as($this->tenant)->postJson("/api/v1/messenger/polls/{$poll['poll']['id']}/vote", ['option_id' => $poll['poll']['options'][0]['id']])->assertNotFound();
        $this->assertDatabaseHas('message_polls', ['id' => $poll['poll']['id']]);

        // در گفت‌وگوی خودش با مدیریت ناظر نیست
        app(TenantContext::class)->set(null);
        $chat = app(ConversationDirectory::class)->userThread($this->complex, $this->owner);
        $this->say($this->manager, $chat, 'خصوصی');
        $this->as($this->owner)->deleteJson($this->url($chat, '/messages'))->assertForbidden();

        $this->as($this->owner)->deleteJson($this->url($this->channel, '/messages'))->assertOk();
        $this->as($this->manager)->getJson($this->url($this->channel, '/messages'))->assertJsonCount(0, 'messages');
    }

    /* ── کمک‌ها ─────────────────────────────────────────────────────────── */

    private function person(string $name, UserRole $role): User
    {
        return User::factory()->create(['complex_id' => $this->complex->id, 'role' => $role, 'is_active' => true, 'name' => $name]);
    }

    /** @param  list<int>  $people */
    private function peopleGroup(array $people): Conversation
    {
        $id = $this->as($this->manager)->postJson('/api/v1/messenger/conversations', ['type' => 'group', 'title' => 'چند نفر', 'user_ids' => $people])
            ->assertCreated()->assertJsonPath('conversation.canRemove', true)->json('conversation.id');

        return Conversation::withoutGlobalScopes()->findOrFail($id);
    }

    private function url(Conversation $conversation, string $rest = ''): string
    {
        return "/api/v1/messenger/conversations/{$conversation->id}{$rest}";
    }

    private function say(User $user, Conversation $conversation, string $body): int
    {
        return (int) $this->as($user)->postJson($this->url($conversation, '/messages'), ['body' => $body])->assertCreated()->json('message.id');
    }

    /** @param  list<int>  $ids */
    private function removeMany(User $user, Conversation $conversation, array $ids): TestResponse
    {
        return $this->as($user)->postJson($this->url($conversation, '/messages/delete'), ['message_ids' => $ids]);
    }

    private function as(User $user): static
    {
        app(TenantContext::class)->set(null);
        $this->flushSession();

        return $this->actingAs($user);
    }
}
