<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

class TicketHistoryResource extends JsonResource
{
    private const PUBLIC_FIELDS = ['status_id', 'priority_id', 'category_id', 'department_id'];

    public function toArray(Request $request): array
    {
        $client = $request->user()->isClient();

        return [
            'id' => $this->id,
            'action' => $this->action,
            'description' => $client ? $this->clientDescription() : $this->description,
            'actor' => $this->user?->only(['id', 'name']),
            'old_values' => $client ? Arr::only($this->old_values ?? [], self::PUBLIC_FIELDS) : $this->old_values,
            'new_values' => $client ? Arr::only($this->new_values ?? [], self::PUBLIC_FIELDS) : $this->new_values,
            'created_at' => $this->created_at->toISOString(),
        ];
    }

    private function clientDescription(): string
    {
        return match ($this->action) {
            'created', 'ticket.created' => 'Ticket créé.',
            'assigned', 'ticket.assigned', 'ticket.auto_assigned' => 'Technicien affecté.',
            'ticket.reassigned' => 'Technicien réaffecté.',
            'ticket.updated' => 'Ticket modifié.',
            'comment.created' => 'Commentaire ajouté.',
            'comment.updated' => 'Commentaire modifié.',
            'comment.deleted' => 'Commentaire supprimé.',
            'ticket.priority_changed' => 'Priorité modifiée.',
            'resolved', 'ticket.resolved' => 'Ticket résolu.',
            'closed', 'ticket.closed' => 'Ticket clôturé.',
            'cancelled', 'ticket.cancelled' => 'Ticket annulé.',
            'reopened', 'ticket.reopened' => 'Ticket rouvert.',
            default => 'Statut du ticket modifié.',
        };
    }
}
