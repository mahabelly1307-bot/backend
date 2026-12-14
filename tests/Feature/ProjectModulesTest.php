<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Priority;
use App\Models\Setting;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\User;
use App\Services\SlaMonitoring;
use Database\Seeders\PrioritySeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProjectModulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, PrioritySeeder::class, StatusSeeder::class]);
    }

    public function test_internal_attachments_remain_private_and_deleted_comments_hide_files(): void
    {
        Storage::fake('local');
        $owner = User::factory()->client()->create();
        $manager = User::factory()->manager()->create();
        $ticket = $this->ticket($owner);
        $base = "/api/tickets/{$ticket->id}";

        Sanctum::actingAs($manager);
        $comment = $this->postJson($base.'/comments', ['content' => 'Note privée', 'is_internal' => true])
            ->assertCreated()->json('data.id');
        $file = UploadedFile::fake()->createWithContent('diagnostic.txt', 'Données de diagnostic.');
        $id = $this->post($base.'/attachments', ['comment_id' => $comment, 'files' => [$file]], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonMissingPath('data.0.path')->json('data.0.id');
        $saved = $ticket->attachments()->findOrFail($id);
        Storage::disk('local')->assertExists($saved->path);
        $this->get($base.'/attachments/'.$id)->assertDownload('diagnostic.txt');

        Sanctum::actingAs($owner);
        $this->getJson($base.'/attachments')->assertOk()->assertJsonPath('total', 0);
        $this->getJson($base.'/attachments/'.$id)->assertNotFound();
        $this->post($base.'/attachments', ['comment_id' => $comment, 'files' => [
            UploadedFile::fake()->createWithContent('client.txt', 'Texte client'),
        ]], ['Accept' => 'application/json'])->assertNotFound();
        $this->assertCount(1, Storage::disk('local')->allFiles());

        Sanctum::actingAs($manager);
        $this->deleteJson($base.'/comments/'.$comment)->assertNoContent();
        $this->getJson($base.'/attachments/'.$id)->assertNotFound();
    }

    public function test_attachment_limits_and_mime_are_validated_and_deletion_hides_the_private_file(): void
    {
        Storage::fake('local');
        $owner = User::factory()->client()->create();
        $ticket = $this->ticket($owner);
        $path = "/api/tickets/{$ticket->id}/attachments";
        Sanctum::actingAs($owner);
        Setting::setValue('max_attachment_size_mb', 1);

        $this->post($path, ['files' => [UploadedFile::fake()->create('oversize.txt', 1025, 'text/plain')]], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('files.0');
        $text = UploadedFile::fake()->createWithContent('source.txt', 'Ceci est du texte.');
        $imitation = new UploadedFile($text->getPathname(), 'imitation.pdf', 'application/pdf', null, true);
        $this->post($path, ['files' => [$imitation]], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('files.0');

        $id = $this->post($path, ['files' => [UploadedFile::fake()->createWithContent('log.txt', 'Ligne de diagnostic.')]], ['Accept' => 'application/json'])
            ->assertCreated()->json('data.0.id');
        $saved = $ticket->attachments()->findOrFail($id);
        $this->deleteJson($path.'/'.$id)->assertNoContent();
        $this->assertDatabaseHas('attachments', ['id' => $id, 'etatSup' => 1]);
        Storage::disk('local')->assertExists($saved->path);
        $this->getJson($path)->assertOk()->assertJsonPath('total', 0);
        $this->get($path.'/'.$id)->assertNotFound();
    }

    public function test_rating_uses_the_recorded_resolver_and_respects_scope_and_edit_window(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->client()->create();
        $technician = User::factory()->technician()->create();
        $manager = User::factory()->manager()->create();
        $ticket = $this->ticket($owner, 'closed', ['resolved_by' => $technician->id, 'closed_at' => now()]);
        $path = "/api/tickets/{$ticket->id}/rating";
        $data = ['quality_score' => 1, 'speed_score' => 2, 'communication_score' => 2,
            'professionalism_score' => 2, 'resolution_status' => 'partial'];

        Sanctum::actingAs($owner);
        $this->postJson($path, $data + ['technician_id' => $manager->id])
            ->assertCreated()->assertJsonPath('data.technician_id', $technician->id)->assertJsonPath('data.score', '1.75');
        $this->postJson($path, $data)->assertForbidden();
        $this->travel(48)->hours();
        $this->putJson($path, array_replace($data, ['quality_score' => 5]))->assertOk()->assertJsonPath('data.score', '2.75');
        $this->travel(1)->seconds();
        $this->putJson($path, $data)->assertForbidden();

        Sanctum::actingAs($technician);
        $this->getJson($path)->assertOk();
        $this->getJson('/api/ratings/statistics')->assertOk()->assertJsonPath('count', 1);
        Sanctum::actingAs(User::factory()->client()->create());
        $this->getJson($path)->assertNotFound();
        Sanctum::actingAs($manager);
        $this->getJson('/api/notifications')->assertOk()->assertJsonFragment(['event' => 'rating.low']);
    }

    public function test_internal_notes_do_not_notify_the_client_and_notifications_are_personal(): void
    {
        $owner = User::factory()->client()->create();
        $manager = User::factory()->manager()->create();
        $admin = User::factory()->admin()->create();
        $ticket = $this->ticket($owner);
        $path = "/api/tickets/{$ticket->id}/comments";

        Sanctum::actingAs($manager);
        $this->postJson($path, ['content' => 'Détail confidentiel', 'is_internal' => true])->assertCreated();
        $this->postJson($path, ['content' => 'Réponse publique'])->assertCreated();

        Sanctum::actingAs($owner);
        $inbox = $this->getJson('/api/notifications')->assertOk()->assertJsonPath('unread', 1)
            ->assertJsonPath('items.data.0.data.event', 'comment.created')->assertDontSee('Détail confidentiel');
        $foreign = $admin->notifications()->where('data', 'like', '%internal_created%')->firstOrFail();
        $this->patchJson('/api/notifications/'.$foreign->id.'/read')->assertNotFound();
        $this->deleteJson('/api/notifications/'.$foreign->id)->assertNotFound();
        $notification = '/api/notifications/'.$inbox->json('items.data.0.id');
        $this->patchJson($notification.'/read')->assertNoContent();
        $this->getJson('/api/notifications')->assertOk()->assertJsonPath('unread', 0);
        $this->deleteJson($notification)->assertNoContent();
        $this->assertDatabaseHas('notifications', ['id' => $inbox->json('items.data.0.id'), 'etatSup' => 1]);
        $this->getJson('/api/notifications')->assertOk()->assertJsonPath('items.total', 0);
        $this->patchJson($notification.'/read')->assertNotFound();
    }

    public function test_sla_monitoring_alerts_once_per_milestone_and_honors_the_setting(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->client()->create();
        $manager = User::factory()->manager()->create();
        $ticket = $this->ticket($owner, 'new', [
            'first_response_due_at' => now()->subMinute(), 'due_at' => now()->addMinutes(10),
        ]);
        $monitor = app(SlaMonitoring::class);

        $this->assertSame(2, $monitor->check());
        $this->assertSame(0, $monitor->check());
        $this->assertSame(2, $manager->notifications()->count());
        $this->assertSame(0, $owner->notifications()->count());

        $this->travel(11)->minutes();
        Setting::setValue('sla_enabled', false);
        $this->assertSame(0, $monitor->check());
        Setting::setValue('sla_enabled', true);
        $this->assertSame(1, $monitor->check());
        $this->assertDatabaseHas('ticket_histories', ['ticket_id' => $ticket->id, 'action' => 'sla.resolution_breached']);
    }

    public function test_knowledge_drafts_and_admin_settings_are_access_controlled(): void
    {
        $admin = User::factory()->admin()->create();
        $client = User::factory()->client()->create();
        $category = Category::create(['name' => 'Réseau', 'is_active' => true]);
        Sanctum::actingAs($admin);

        $article = ['title' => 'Assistance réseau', 'content' => 'Étapes de diagnostic.', 'category_id' => $category->id, 'is_published' => false];
        $slug = $this->postJson('/api/knowledge', $article)->assertCreated()->json('data.slug');
        $this->patchJson('/api/settings', ['settings' => ['unknown_secret_key' => 'value']])->assertUnprocessable();
        $this->patchJson('/api/settings', ['settings' => ['sla_warning_minutes' => 20]])
            ->assertOk()->assertJsonPath('data.sla_warning_minutes', 20);
        $this->getJson('/api/audit')->assertOk()->assertJsonFragment(['action' => 'setting.updated']);

        Sanctum::actingAs($client);
        $this->getJson('/api/knowledge/'.$slug)->assertNotFound();
        $this->getJson('/api/knowledge')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/settings')->assertForbidden();
        $this->postJson('/api/knowledge', $article)->assertForbidden();

        Sanctum::actingAs($admin);
        $this->putJson('/api/knowledge/'.$slug, array_replace($article, ['is_published' => true]))->assertOk();
        Sanctum::actingAs($client);
        $this->getJson('/api/knowledge/'.$slug)->assertOk()->assertJsonPath('data.content', $article['content']);
        $this->deleteJson('/api/knowledge/'.$slug)->assertForbidden();

        Sanctum::actingAs($admin);
        $this->deleteJson('/api/knowledge/'.$slug)->assertNoContent();
        $this->assertDatabaseHas('knowledge_articles', ['slug' => $slug, 'etatSup' => 1, 'content' => $article['content']]);
        $this->getJson('/api/knowledge')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/knowledge/'.$slug)->assertNotFound();
    }

    public function test_statistics_and_csv_are_scoped_and_csv_escapes_formulas(): void
    {
        $owner = User::factory()->client()->create();
        $this->freezeSecond();
        $ticket = $this->ticket($owner, 'new', ['title' => '=1+1']);
        $ticket->update([
            'first_response_due_at' => now()->addMinutes(30),
            'first_response_at' => now()->addMinutes(12),
        ]);
        $this->ticket(User::factory()->client()->create(), 'new', ['title' => 'Donnée hors périmètre']);
        Sanctum::actingAs($owner);

        $this->getJson('/api/dashboard/statistics')->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.monthly.0.period', now()->format('Y-m'))
            ->assertJsonPath('data.monthly.0.total', 1)
            ->assertJsonPath('data.by_priority.0.total', 1)
            ->assertJsonPath('data.response_sla.on_time', 1)
            ->assertJsonPath('data.average_response_minutes', 12);
        $report = $this->get('/api/reports/tickets.csv')->assertDownload('tickets-supportdesk.csv')->streamedContent();
        $this->assertStringContainsString("'=1+1", $report);
        $this->assertStringNotContainsString('Donnée hors périmètre', $report);
    }

    public function test_xlsx_and_pdf_use_scoped_rows_and_spreadsheet_cells_are_literal(): void
    {
        $owner = User::factory()->client()->create();
        $this->ticket($owner, 'new', ['title' => '=1+1']);
        $this->ticket(User::factory()->client()->create(), 'new', ['title' => 'Hors périmètre']);
        Sanctum::actingAs($owner);

        $download = $this->get('/api/reports/tickets.xlsx')->assertDownload('tickets-supportdesk.xlsx');
        $path = $download->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        try {
            $this->assertTrue($zip->open($path));
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            $this->assertStringContainsString('=1+1', $sheet);
            $this->assertStringNotContainsString('<f>', $sheet);
            $this->assertStringNotContainsString('Hors périmètre', $sheet);
            $zip->close();
        } finally {
            unlink($path);
        }

        $pdf = $this->get('/api/reports/tickets.pdf')->assertDownload('tickets-supportdesk.pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    public function test_an_admin_can_create_on_behalf_of_a_client_and_unassign_a_ticket(): void
    {
        $admin = User::factory()->admin()->create();
        $client = User::factory()->client()->create();
        $tech = User::factory()->technician()->create();
        $category = Category::create(['name' => 'Réseau', 'is_active' => true]);
        $data = [
            'title' => 'Ticket pour le client', 'description' => 'Détail', 'contact_phone' => '+212 6 12 34 56 78',
            'category_id' => $category->id, 'priority_id' => Priority::firstOrFail()->id,
        ];

        Sanctum::actingAs($client);
        $this->postJson('/api/tickets', $data + ['client_id' => $client->id])->assertForbidden();
        Sanctum::actingAs($admin);
        $id = $this->postJson('/api/tickets', $data + ['client_id' => $client->id])->assertCreated()->json('data.id');
        $this->assertDatabaseHas('tickets', ['id' => $id, 'user_id' => $client->id, 'contact_phone' => $data['contact_phone']]);
        $path = "/api/tickets/{$id}";
        $this->putJson($path.'/assignment', ['technician_id' => $tech->id])->assertOk();
        $this->deleteJson($path.'/assignment')->assertOk()->assertJsonPath('data.technician', null)->assertJsonPath('data.status.slug', 'new');
        $this->getJson($path.'/assignments')->assertOk()->assertJsonPath('total', 1);
        Sanctum::actingAs($client);
        $this->patchJson($path.'/cancel', [])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->patchJson($path.'/cancel', ['reason' => 'Demande en double'])->assertOk()->assertJsonPath('data.status.slug', 'cancelled');
    }

    private function ticket(User $owner, string $status = 'new', array $attributes = []): Ticket
    {
        return Ticket::create($attributes + [
            'user_id' => $owner->id, 'title' => 'Demande de support', 'description' => 'Détail de la demande.',
            'category_id' => Category::firstOrCreate(['name' => 'Équipement'], ['is_active' => true])->id,
            'priority_id' => Priority::firstOrFail()->id,
            'status_id' => Status::where('slug', $status)->firstOrFail()->id,
        ]);
    }
}
