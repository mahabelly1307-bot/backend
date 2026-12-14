<?php

namespace App\Models;

use App\Notifications\AccountResetMail;
use App\Notifications\AccountVerificationMail;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'avatar',
        'department_id',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    // Relations

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function notifications()
    {
        return $this->morphMany(InboxNotification::class, 'notifiable')->latest();
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class);
    }

    public function resolvedTickets()
    {
        return $this->hasMany(Ticket::class, 'resolved_by');
    }

    public function assignments()
    {
        return $this->hasMany(
            TicketAssignment::class,
            'technician_id'
        );
    }

    public function activeAssignments()
    {
        return $this->assignments()->whereNull('ended_at');
    }

    public function assignedByMe()
    {
        return $this->hasMany(
            TicketAssignment::class,
            'assigned_by'
        );
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new AccountResetMail($token, $this->email));
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new AccountVerificationMail($this->email));
    }

    public function comments()
    {
        return $this->hasMany(Comment::class);
    }

    public function attachments()
    {
        return $this->hasMany(Attachment::class);
    }

    public function ticketHistories()
    {
        return $this->hasMany(TicketHistory::class);
    }

    public function ratingsGiven()
    {
        return $this->hasMany(Rating::class, 'user_id');
    }

    public function ratingsReceived()
    {
        return $this->hasMany(Rating::class, 'technician_id');
    }

    public function specialties()
    {
        return $this->belongsToMany(
            Category::class,
            'category_user'
        );
    }

    public function knowledgeArticles()
    {
        return $this->hasMany(KnowledgeArticle::class);
    }

    public function auditLogs()
    {
        return $this->hasMany(AuditLog::class);
    }

    // Gestion des rôles

    public function hasRole(string $role): bool
    {
        return $this->role?->slug === $role;
    }

    public function hasAnyRole(array $roles): bool
    {
        return in_array($this->role?->slug, $roles, true);
    }

    public function isAdmin(): bool
    {
        return $this->hasRole('admin');
    }

    public function isManager(): bool
    {
        return $this->hasRole('manager');
    }

    public function isTechnician(): bool
    {
        return $this->hasRole('technician');
    }

    public function isClient(): bool
    {
        return $this->hasAnyRole(['client', 'company_client']);
    }

    public function isCompanyClient(): bool
    {
        return $this->hasRole('company_client');
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    // Scopes

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeTechnicians($query)
    {
        return $query->whereHas('role', function ($q) {
            $q->where('slug', 'technician');
        });
    }

    public function scopeClients($query)
    {
        return $query->whereHas('role', function ($q) {
            $q->whereIn('slug', ['client', 'company_client']);
        });
    }

    // Statistiques du technicien

    public function averageRating(): ?float
    {
        $average = $this->ratingsReceived()->avg('score');

        return $average === null
            ? null
            : round((float) $average, 2);
    }

    public function totalRatings(): int
    {
        return $this->ratingsReceived()->count();
    }
}
