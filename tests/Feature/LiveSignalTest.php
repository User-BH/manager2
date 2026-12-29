<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Services\Messenger\ConversationDirectory;
use App\Services\Messenger\LiveSignal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Concerns\BuildsCommunity;
use Tests\TestCase;

/** پیامِ لحظه‌ای («جزئیات ۵»، بندِ ۱۲): هر تغییرِ گفت‌وگو شماره‌اش را بالا می‌برد و `public/live.php` همان را می‌دهد. */
class LiveSignalTest extends TestCase
{
    use BuildsCommunity;
    use RefreshDatabase;

    private Conversation $thread;

    protected function setUp(): void
    {
        parent::setUp();
        // کلیدِ تازه یعنی فایل‌های خودِ همین آزمون؛ اجراهای موازی روی یک `storage` به هم نمی‌رسند
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->buildCommunity();
        $this->thread = app(ConversationDirectory::class)->userThread($this->complex, $this->owner);
    }

    protected function tearDown(): void
    {
        foreach ([LiveSignal::conversation($this->thread), LiveSignal::complex($this->complex->id)] as $live) {
            @unlink(storage_path('app/live/'.$live['channel']));
        }
        parent::tearDown();
    }

    public function test_every_change_of_a_conversation_moves_its_number(): void
    {
        $url = "/api/v1/messenger/conversations/{$this->thread->id}";
        $id = 0;
        $steps = [
            'پیام' => function () use ($url, &$id) {
                $id = $this->as($this->owner)->postJson("{$url}/messages", ['body' => 'سلام'])->assertCreated()->json('message.id');
            },
            'خواندن' => function () use ($url, &$id) {
                $this->as($this->primary)->postJson("{$url}/read", ['up_to' => $id])->assertOk();
            },
            'واکنش' => function () use ($url, &$id) {
                $this->as($this->primary)->postJson("{$url}/messages/{$id}/reactions", ['emoji' => '👍'])->assertOk();
            },
            'سنجاق' => function () use ($url, &$id) {
                $this->as($this->primary)->postJson("{$url}/pin", ['message_id' => $id, 'pinned' => true])->assertOk();
            },
            'ویرایش' => function () use ($url, &$id) {
                $this->as($this->owner)->patchJson("{$url}/messages/{$id}", ['body' => 'سلام!'])->assertOk();
            },
            'حذف' => function () use ($url, &$id) {
                $this->as($this->owner)->deleteJson("{$url}/messages/{$id}")->assertOk();
            },
        ];
        foreach ($steps as $what => $step) {
            $before = LiveSignal::conversation($this->thread)['version'];
            usleep(2000);
            $step();
            $this->assertGreaterThan((int) $before, (int) LiveSignal::conversation($this->thread)['version'], $what);
        }
    }

    /** ساعتِ سرور که عقب برود، خبرِ تازه باز هم تازه است */
    public function test_the_number_grows_even_when_the_clock_goes_back(): void
    {
        $live = LiveSignal::conversation($this->thread);
        $ahead = (int) $live['version'] + 60_000;
        file_put_contents(storage_path('app/live/'.$live['channel']), (string) $ahead);

        $this->as($this->owner)->postJson("/api/v1/messenger/conversations/{$this->thread->id}/messages", ['body' => 'سلام'])->assertCreated();
        $this->assertGreaterThan($ahead, (int) LiveSignal::conversation($this->thread)['version']);
    }

    public function test_the_channel_reaches_only_people_who_see_the_conversation(): void
    {
        $url = "/api/v1/messenger/conversations/{$this->thread->id}/messages";
        $live = $this->as($this->owner)->getJson($url)->assertOk()->json('live');
        $this->assertSame(LiveSignal::conversation($this->thread), $live);
        $this->as($this->neighbor)->getJson($url)->assertNotFound();
        $this->assertSame(LiveSignal::complex($this->complex->id), $this->as($this->owner)->getJson('/api/v1/messenger/conversations')->json('live'));
    }

    /** تراکنشِ برگشته خبری نمی‌دهد؛ وگرنه کلاینت پیامی را می‌پرسید که نیست */
    public function test_a_rolled_back_message_signals_nothing(): void
    {
        $before = LiveSignal::conversation($this->thread);
        usleep(2000);
        try {
            DB::transaction(function (): void {
                Message::create(['complex_id' => $this->complex->id, 'conversation_id' => $this->thread->id, 'user_id' => $this->owner->id, 'body' => 'x', 'audience' => 'management', 'author_name' => 'x', 'author_role' => 'owner', 'unit_label' => '']);
                throw new \RuntimeException;
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame($before, LiveSignal::conversation($this->thread));
    }

    public function test_the_public_reader_gives_only_the_number_and_no_other_file(): void
    {
        $live = LiveSignal::conversation($this->thread);
        $read = function (string $channel): string {
            $process = new Process([PHP_BINARY, '-r', '$_GET = ["c" => $argv[1]]; require $argv[2];', '--', $channel, public_path('live.php')]);
            $process->mustRun();

            return $process->getOutput();
        };
        $this->assertSame($live['version'], $read($live['channel']));
        foreach (['../../../.env', '../'.$live['channel'], str_repeat('0', 40), $live['channel']."\n"] as $bad) {
            $this->assertSame('', $read($bad), $bad);
        }
    }
}
