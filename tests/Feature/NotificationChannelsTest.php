<?php

namespace Tests\Feature;

use App\Events\NotificationInboxChanged;
use App\Jobs\SendBrowserPush;
use App\Models\Category;
use App\Models\Priority;
use App\Models\PushSubscription;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\User;
use Database\Seeders\PrioritySeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationChannelsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, PrioritySeeder::class, StatusSeeder::class]);
        config([
            'notification_channels.push.subject' => 'mailto:admin@example.test',
            'notification_channels.push.public_key' => 'public-test-key',
            'notification_channels.push.private_key' => 'private-test-key',
            'notification_channels.realtime_url' => 'ws://127.0.0.1:8081',
        ]);
    }

    public function test_reverb_authorizes_only_the_current_users_private_channel(): void
    {
        $client = User::factory()->client()->create();
        $other = User::factory()->client()->create();
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-app-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-id',
        ]);
        require base_path('routes/channels.php');
        $socket = ['socket_id' => '1.2'];

        $this->postJson('/api/broadcasting/auth', $socket + ['channel_name' => 'private-notifications.'.$client->id])
            ->assertUnauthorized();

        Sanctum::actingAs($client);
        $this->getJson('/api/notifications/channels')->assertOk()
            ->assertJsonPath('realtime.channel', 'private-notifications.'.$client->id)
            ->assertJsonPath('push_public_key', 'public-test-key')->assertDontSee('test-secret')->assertDontSee('private-test-key');
        $this->postJson('/api/broadcasting/auth', $socket + ['channel_name' => 'private-notifications.'.$client->id])
            ->assertOk()->assertJsonStructure(['auth']);
        $this->postJson('/api/broadcasting/auth', $socket + ['channel_name' => 'private-notifications.'.$other->id])
            ->assertForbidden();
    }

    public function test_push_endpoints_are_private_and_cannot_be_rebound_or_target_local_hosts(): void
    {
        $owner = User::factory()->client()->create();
        $other = User::factory()->client()->create();
        $endpoint = 'https://fcm.googleapis.com/fcm/send/test';
        $hash = hash('sha256', $endpoint);
        $address = '/api/notifications/push';
        Sanctum::actingAs($owner);

        foreach (['https://127.0.0.1/private', 'https://fcm.googleapis.com.example.test/send/me',
            'https://u@fcm.googleapis.com/fcm/send/test', 'https://fcm.googleapis.com:444/fcm/send/test'] as $invalid) {
            $this->postJson($address, $this->data($invalid))->assertUnprocessable();
        }

        $this->postJson($address, $this->data($endpoint))->assertNoContent();
        $this->postJson($address, $this->data($endpoint))->assertNoContent();
        $this->getJson($address.'/'.$hash)->assertOk()->assertJsonPath('active', true);
        $this->assertDatabaseCount('push_subscriptions', 1);
        $subscription = PushSubscription::firstOrFail();
        $this->assertNotSame($endpoint, $subscription->getRawOriginal('endpoint'));
        $this->assertSame($endpoint, $subscription->endpoint);

        Sanctum::actingAs($other);
        $this->postJson($address, $this->data($endpoint))->assertConflict();
        $this->getJson($address.'/'.$hash)->assertOk()->assertJsonPath('active', false);
        $this->deleteJson($address.'/'.$hash)->assertNoContent();
        $this->assertDatabaseHas('push_subscriptions', ['user_id' => $owner->id, 'endpoint_hash' => $hash]);
        Sanctum::actingAs($owner);
        $this->deleteJson($address.'/'.$hash)->assertNoContent();
        $this->assertDatabaseHas('push_subscriptions', ['id' => $subscription->id, 'etatSup' => 1]);
        $this->getJson($address.'/'.$hash)->assertOk()->assertJsonPath('active', false);
        $this->postJson($address, $this->data($endpoint))->assertNoContent();
        $this->assertDatabaseHas('push_subscriptions', ['id' => $subscription->id, 'etatSup' => 0]);
        $this->getJson($address.'/'.$hash)->assertOk()->assertJsonPath('active', true);
        $this->assertDatabaseCount('push_subscriptions', 1);
    }

    public function test_internal_notes_trigger_only_staff_push_and_broadcast_carries_no_payload(): void
    {
        Bus::fake();
        Event::fake([NotificationInboxChanged::class]);
        config(['broadcasting.default' => 'reverb']);
        $client = User::factory()->client()->create();
        $agent = User::factory()->manager()->create();
        $admin = User::factory()->admin()->create();
        $clientPush = $this->subscribe($client, 'client');
        $adminPush = $this->subscribe($admin, 'admin');

        $ticket = Ticket::create([
            'user_id' => $client->id,
            'title' => 'Ticket test',
            'description' => 'Détail du ticket',
            'category_id' => Category::create(['name' => 'Réseau', 'is_active' => true])->id,
            'priority_id' => Priority::firstOrFail()->id,
            'status_id' => Status::where('slug', 'new')->firstOrFail()->id,
        ]);
        Sanctum::actingAs($agent);
        $this->postJson("/api/tickets/{$ticket->id}/comments", ['content' => 'Note interne exemple', 'is_internal' => true])->assertCreated();

        Bus::assertDispatchedTimes(SendBrowserPush::class, 1);
        Bus::assertDispatched(SendBrowserPush::class, fn (SendBrowserPush $job) => str_starts_with($job->uniqueId(), $adminPush->id.':'));
        Bus::assertNotDispatched(SendBrowserPush::class, fn (SendBrowserPush $job) => str_starts_with($job->uniqueId(), $clientPush->id.':'));
        Event::assertDispatched(NotificationInboxChanged::class, fn (NotificationInboxChanged $event) => $event->broadcastOn()->name === 'private-notifications.'.$admin->id
            && $event->broadcastWith() === []);
        $this->assertEquals(0, $client->notifications()->count());
    }

    private function data(string $endpoint): array
    {
        $key = rtrim(strtr(base64_encode(chr(4).str_repeat('a', 64)), '+/', '-_'), '=');
        $auth = rtrim(strtr(base64_encode(str_repeat('b', 16)), '+/', '-_'), '=');

        return ['endpoint' => $endpoint, 'keys' => ['p256dh' => $key, 'auth' => $auth]];
    }

    private function subscribe(User $user, string $suffix): PushSubscription
    {
        $endpoint = 'https://fcm.googleapis.com/fcm/send/'.$suffix;

        return PushSubscription::create($this->data($endpoint)['keys'] + [
            'endpoint' => $endpoint, 'endpoint_hash' => hash('sha256', $endpoint), 'user_id' => $user->id,
        ]);
    }
}
