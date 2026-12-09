<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TicketAssignment extends Model
{
    use HasFactory;

    protected $fillable = [
        'ticket_id',
        'technician_id',
        'assigned_by',
        'assigned_at',
        'ended_at',
        'notes',
    ];

    protected $hidden = [
        'active_ticket_id',
    ];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function ticket()
    {
        return $this->belongsTo(Ticket::class)
            ->withTrashed();
    }

    public function technician()
    {
        return $this->belongsTo(
            User::class,
            'technician_id'
        )->withTrashed();
    }

    public function assignedBy()
    {
        return $this->belongsTo(
            User::class,
            'assigned_by'
        )->withTrashed();
    }

    public function scopeActive($query)
    {
        return $query->whereNull('ended_at');
    }

    public function scopeEnded($query)
    {
        return $query->whereNotNull('ended_at');
    }

    public function isActive(): bool
    {
        return $this->ended_at === null;
    }
}