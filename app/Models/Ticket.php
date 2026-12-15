<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Ticket extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'reference',
        'user_id',
        'category_id',
        'priority_id',
        'status_id',
        'department_id',
        'resolved_by',
        'title',
        'description',
        'contact_phone',
        'resolution',
        'first_response_due_at',
        'first_response_at',
        'due_at',
        'resolved_at',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'first_response_due_at' => 'datetime',
            'first_response_at' => 'datetime',
            'due_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Ticket $ticket) {
            if (empty($ticket->reference)) {
                $ticket->reference =
                    'SD-' . now()->format('Y') . '-'
                    . Str::upper((string) Str::ulid());
            }
        });
    }

    // Relations

    public function user()
    {
        return $this->belongsTo(User::class)
            ->withTrashed();
    }

    public function category()
    {
        return $this->belongsTo(Category::class)->withTrashed();
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function priority()
    {
        return $this->belongsTo(Priority::class);
    }

    public function status()
    {
        return $this->belongsTo(Status::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class)->withTrashed();
    }

    public function resolvedBy()
    {
        return $this->belongsTo(
            User::class,
            'resolved_by'
        )->withTrashed();
    }

    public function assignments()
    {
        return $this->hasMany(TicketAssignment::class);
    }

    public function activeAssignment()
    {
        return $this->hasOne(TicketAssignment::class)
            ->whereNull('ended_at');
    }

    public function comments()
    {
        return $this->hasMany(Comment::class);
    }

    public function publicComments()
    {
        return $this->comments()
            ->where('is_internal', false);
    }

    public function internalComments()
    {
        return $this->comments()
            ->where('is_internal', true);
    }

    public function attachments()
    {
        return $this->hasMany(Attachment::class);
    }

    public function histories()
    {
        return $this->hasMany(TicketHistory::class);
    }

    public function rating()
    {
        return $this->hasOne(Rating::class);
    }

    // Scopes

    public function scopeByStatus($query, string $slug)
    {
        return $query->whereHas('status', function ($q) use ($slug) {
            $q->where('slug', $slug);
        });
    }

    public function scopeByPriority($query, string $slug)
    {
        return $query->whereHas('priority', function ($q) use ($slug) {
            $q->where('slug', $slug);
        });
    }

    /** @param Builder<Ticket> $query
     *  @return Builder<Ticket>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return match (true) {
            $user->isCompanyClient() && $user->company_id !== null => $query->where(fn ($tickets) => $tickets
                ->where('tickets.company_id', $user->company_id)
                ->orWhere(fn ($personal) => $personal->whereNull('tickets.company_id')->where('tickets.user_id', $user->id))),
            $user->isCompanyClient() => $query->whereRaw('1 = 0'),
            $user->isClient() => $query->forClient($user->id),
            $user->isTechnician() => $query->forTechnician($user->id),
            $user->hasAnyRole(['admin', 'manager']) => $query,
            default => $query->whereRaw('1 = 0'),
        };
    }

    public function scopeForClient($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    public function scopeForTechnician($query, int $technicianId)
    {
        return $query->whereHas(
            'activeAssignment',
            function ($q) use ($technicianId) {
                $q->where('technician_id', $technicianId);
            }
        );
    }

    public function scopeOpen($query)
    {
        return $query->whereHas('status', function ($q) {
            $q->where('is_final', false);
        });
    }

    public function scopeOverdue($query)
    {
        return $query->whereNotNull('due_at')
            ->where('due_at', '<', now())
            ->whereNull('resolved_at')
            ->whereHas('status', function ($q) {
                $q->where('is_final', false);
            });
    }

    public function scopeSearch($query, string $search)
    {
        return $query->where(function ($q) use ($search) {
            $q->where('reference', 'like', "%{$search}%")
                ->orWhere('title', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%");
        });
    }

    // Méthodes métier

    public function isResolved(): bool
    {
        return $this->status?->slug === 'resolved';
    }

    public function isClosed(): bool
    {
        return $this->status?->slug === 'closed';
    }

    public function isAssigned(): bool
    {
        return $this->activeAssignment()->exists();
    }

    public function isOverdue(): bool
    {
        return $this->due_at !== null
            && $this->resolved_at === null
            && $this->status !== null
            && !$this->status->is_final
            && $this->due_at->isPast();
    }

    public function canBeRated(): bool
    {
        return $this->isClosed()
            && $this->resolved_by !== null
            && !$this->rating()->exists();
    }

    public function getTechnicianAttribute()
    {
        return $this->activeAssignment?->technician;
    }
}
