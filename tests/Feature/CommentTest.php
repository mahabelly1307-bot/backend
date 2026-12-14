<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Comment;
use App\Models\Priority;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\User;
use Database\Seeders\PrioritySeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CommentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, PrioritySeeder::class, StatusSeeder::class]);
    }

    public function test_public_comments_are_scoped_and_internal_notes_do_not_leak(): void
    {
        $owner = User::factory()->client()->create();
        $manager = User::factory()->manager()->create();
        $ticket = $this->createTicket($owner);
        $path = '/api/tickets/'.$ticket->id.'/comments';

        $this->getJson($path)->assertUnauthorized();
        Sanctum::actingAs($owner);
        $this->postJson($path, ['content' => 'Demande de suivi.'])->assertCreated();
        $this->postJson($path, ['content' => 'Note usurpée', 'is_internal' => true])->assertForbidden();

        Sanctum::actingAs($manager);
        $note = $this->postJson($path, ['content' => 'Diagnostic confidentiel.', 'is_internal' => true])
            ->assertCreated()->assertJsonPath('data.is_internal', true)->json('data.id');
        $this->getJson($path)->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson($path.'/'.$note)->assertOk()->assertJsonPath('data.content', 'Diagnostic confidentiel.');

        Sanctum::actingAs($owner);
        $this->getJson($path.'?per_page=1')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.content', 'Demande de suivi.')->assertDontSee('Diagnostic confidentiel.');
        $this->getJson($path.'/'.$note)->assertNotFound();
        $this->patchJson($path.'/'.$note, ['content' => 'Modifié'])->assertNotFound();
        $this->deleteJson($path.'/'.$note)->assertNotFound();
        $this->getJson('/api/tickets/'.$ticket->id.'/history')
            ->assertOk()->assertJsonFragment(['action' => 'comment.created'])->assertDontSee('comment.internal_created');

        Sanctum::actingAs(User::factory()->client()->create());
        $this->getJson($path)->assertNotFound();
        $this->postJson($path, ['content' => 'Accès usurpé.'])->assertNotFound();
    }

    public function test_only_the_first_public_staff_reply_sets_the_sla_timestamp(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->client()->create();
        $technician = User::factory()->technician()->create();
        $manager = User::factory()->manager()->create();
        $ticket = $this->createTicket($owner);
        $path = '/api/tickets/'.$ticket->id.'/comments';

        Sanctum::actingAs($owner);
        $this->postJson($path, ['content' => 'Mon commentaire', 'user_id' => $manager->id])
            ->assertCreated()->assertJsonPath('data.author.id', $owner->id);
        $this->assertNull($ticket->fresh()->first_response_at);

        Sanctum::actingAs($technician);
        $this->postJson($path, ['content' => 'Technicien non assigné.'])->assertNotFound();
        $ticket->assignments()->create([
            'technician_id' => $technician->id, 'assigned_by' => $manager->id, 'assigned_at' => now(),
        ]);

        $this->travel(5)->minutes();
        $this->postJson($path, ['content' => 'Préparation de la réponse.', 'is_internal' => true])->assertCreated();
        $this->assertNull($ticket->fresh()->first_response_at);

        $this->travel(5)->minutes();
        $reply = $this->postJson($path, ['content' => 'Nous traitons votre demande.'])->assertCreated();
        $respondedAt = $reply->json('data.created_at');
        $this->assertSame($respondedAt, $ticket->fresh()->first_response_at->toISOString());

        $this->travel(5)->minutes();
        $this->patchJson($path.'/'.$reply->json('data.id'), ['content' => 'Réponse corrigée.'])->assertOk();
        $this->deleteJson($path.'/'.$reply->json('data.id'))->assertNoContent();
        $this->postJson($path, ['content' => 'Seconde réponse publique.'])->assertCreated();
        $this->getJson('/api/tickets/'.$ticket->id)->assertOk()->assertJsonPath('data.first_response_at', $respondedAt);
    }

    public function test_comment_edits_enforce_author_time_window_and_immutable_visibility(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->client()->create();
        $admin = User::factory()->admin()->create();
        $ticket = $this->createTicket($owner);
        $path = '/api/tickets/'.$ticket->id.'/comments';

        Sanctum::actingAs($owner);
        $this->postJson($path, ['content' => '  '])->assertUnprocessable()->assertJsonValidationErrors('content');
        $this->postJson($path, ['content' => str_repeat('α', 10001)])->assertUnprocessable()->assertJsonValidationErrors('content');
        $id = $this->postJson($path, ['content' => 'Message initial.'])->assertCreated()->json('data.id');
        $message = $path.'/'.$id;

        Sanctum::actingAs($admin);
        $this->patchJson($message, ['content' => 'Modification par un tiers.'])->assertForbidden();

        Sanctum::actingAs($owner);
        $this->patchJson($message, ['content' => 'Nouveau message.', 'is_internal' => false])
            ->assertUnprocessable()->assertJsonValidationErrors('is_internal');

        $this->travel(30)->minutes();
        $this->patchJson($message, ['content' => 'Correction autorisée.'])->assertOk()
            ->assertJsonPath('data.content', 'Correction autorisée.');
        $this->travel(1)->seconds();
        $this->patchJson($message, ['content' => 'Correction tardive.'])->assertForbidden();
        $this->deleteJson($message)->assertForbidden();

        Sanctum::actingAs($admin);
        $this->deleteJson($message)->assertNoContent();
        $this->assertSoftDeleted('comments', ['id' => $id]);
        $this->assertDatabaseHas('comments', ['id' => $id, 'etatSup' => 1]);
        $this->getJson($message)->assertNotFound();
        $this->getJson($path)->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_comments_cannot_be_moved_or_addressed_under_another_ticket(): void
    {
        $owner = User::factory()->client()->create();
        $first = $this->createTicket($owner);
        $second = $this->createTicket($owner);
        $path = '/api/tickets/'.$first->id.'/comments';

        Sanctum::actingAs($owner);
        $id = $this->postJson($path, ['content' => 'Question.', 'ticket_id' => $second->id])
            ->assertCreated()->json('data.id');
        $this->assertDatabaseHas('comments', ['id' => $id, 'ticket_id' => $first->id, 'user_id' => $owner->id]);
        $wrong = '/api/tickets/'.$second->id.'/comments/'.$id;
        $this->getJson($wrong)->assertNotFound();
        $this->deleteJson($wrong)->assertNotFound();
    }

    public function test_closed_tickets_are_readable_but_archived_tickets_hide_all_comments(): void
    {
        $owner = User::factory()->client()->create();
        $admin = User::factory()->admin()->create();
        $ticket = $this->createTicket($owner);
        $path = '/api/tickets/'.$ticket->id.'/comments';

        Sanctum::actingAs($owner);
        $id = $this->postJson($path, ['content' => 'Message avant la clôture.'])->assertCreated()->json('data.id');
        $ticket->status()->associate(Status::where('slug', 'closed')->firstOrFail());
        $ticket->save();

        $this->getJson($path.'/'.$id)->assertOk();
        $this->postJson($path, ['content' => 'Commentaire après clôture.'])->assertForbidden();
        $this->patchJson($path.'/'.$id, ['content' => 'Modification après clôture.'])->assertForbidden();
        $this->deleteJson($path.'/'.$id)->assertForbidden();

        Sanctum::actingAs($admin);
        $this->postJson($path, ['content' => 'Note après clôture.', 'is_internal' => true])->assertForbidden();
        $ticket->delete();
        $this->getJson($path.'?archived=1')->assertNotFound();
        $this->deleteJson($path.'/'.$id)->assertNotFound();
    }

    public function test_internal_note_events_are_audited_without_persisting_message_content_in_the_logs(): void
    {
        $manager = User::factory()->manager()->create();
        $ticket = $this->createTicket(User::factory()->client()->create());
        $path = '/api/tickets/'.$ticket->id.'/comments';

        Sanctum::actingAs($manager);
        $id = $this->postJson($path, ['content' => 'Données de test privées.', 'is_internal' => true])
            ->assertCreated()->json('data.id');
        $this->patchJson($path.'/'.$id, ['content' => 'Note privée corrigée.'])->assertOk();
        $this->deleteJson($path.'/'.$id)->assertNoContent();

        foreach (['created', 'updated', 'deleted'] as $verb) {
            $action = 'comment.internal_'.$verb;
            $this->assertDatabaseHas('audit_logs', ['entity_id' => $ticket->id, 'entity_type' => Ticket::class, 'action' => $action]);
            $this->assertDatabaseHas('ticket_histories', ['ticket_id' => $ticket->id, 'action' => $action]);
        }

        $event = $ticket->histories()->where('action', 'comment.internal_updated')->firstOrFail();
        $this->assertSame(['comment_id' => $id], $event->new_values);
        $this->assertTrue(Comment::withTrashed()->findOrFail($id)->is_internal);
    }

    private function createTicket(User $owner): Ticket
    {
        return Ticket::create([
            'user_id' => $owner->id,
            'category_id' => Category::firstOrCreate(['name' => 'Équipement'], ['is_active' => true])->id,
            'priority_id' => Priority::where('slug', 'high')->firstOrFail()->id,
            'status_id' => Status::where('slug', 'new')->firstOrFail()->id,
            'title' => 'Équipement indisponible',
            'description' => 'Le poste ne répond plus.',
        ]);
    }
}
