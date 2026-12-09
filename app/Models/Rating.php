<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Rating extends Model
{
    use HasFactory;

    protected $fillable = [
        'ticket_id',
        'user_id',
        'technician_id',
        'quality_score',
        'speed_score',
        'communication_score',
        'professionalism_score',
        'resolution_status',
        'feedback',
    ];

    protected function casts(): array
    {
        return [
            'quality_score' => 'integer',
            'speed_score' => 'integer',
            'communication_score' => 'integer',
            'professionalism_score' => 'integer',
            'score' => 'decimal:2',
        ];
    }

    public function ticket()
    {
        return $this->belongsTo(Ticket::class)
            ->withTrashed();
    }

    public function client()
    {
        return $this->belongsTo(
            User::class,
            'user_id'
        )->withTrashed();
    }

    public function technician()
    {
        return $this->belongsTo(
            User::class,
            'technician_id'
        )->withTrashed();
    }

    public function scopeForTechnician($query, int $technicianId)
    {
        return $query->where('technician_id', $technicianId);
    }

    public function scopePositive($query)
    {
        return $query->where('score', '>=', 4);
    }

    public function scopeNegative($query)
    {
        return $query->where('score', '<=', 2);
    }

    public function calculateAverage(): float
    {
        return round((
            $this->quality_score
            + $this->speed_score
            + $this->communication_score
            + $this->professionalism_score
        ) / 4, 2);
    }

    public function canBeEdited(): bool
    {
        $hours = (int) Setting::getValue(
            'rating_edit_hours',
            48
        );

        return $this->created_at !== null
            && now()->lessThanOrEqualTo(
                $this->created_at->copy()->addHours($hours)
            );
    }

    public function isPositive(): bool
    {
        return (float) $this->score >= 4;
    }

    public function isNegative(): bool
    {
        return (float) $this->score <= 2;
    }

    public function getSatisfactionLabelAttribute(): string
    {
        return match (true) {
            (float) $this->score >= 4.5 => 'Excellent',
            (float) $this->score >= 4 => 'Très satisfait',
            (float) $this->score >= 3 => 'Satisfait',
            (float) $this->score > 2 => 'Peu satisfait',
            default => 'Insatisfait',
        };
    }
}