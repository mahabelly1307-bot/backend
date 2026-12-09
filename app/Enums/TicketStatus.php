<?php

namespace App\Enums;

enum TicketStatus: string
{
    case NEW = 'new';
    case ASSIGNED = 'assigned';
    case IN_PROGRESS = 'in_progress';
    case ON_HOLD = 'on_hold';
    case RESOLVED = 'resolved';
    case CLOSED = 'closed';
    case REOPENED = 'reopened';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::NEW => 'Nouveau',
            self::ASSIGNED => 'Assigné',
            self::IN_PROGRESS => 'En cours',
            self::ON_HOLD => 'En attente',
            self::RESOLVED => 'Résolu',
            self::CLOSED => 'Clôturé',
            self::REOPENED => 'Réouvert',
            self::CANCELLED => 'Annulé',
        };
    }
}