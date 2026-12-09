<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Priority extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'level',
        'color',
    ];

    protected function casts(): array
    {
        return [
            'level' => 'integer',
        ];
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class);
    }

    public function slaPolicy()
    {
        return $this->hasOne(SlaPolicy::class);
    }

    public function scopeOrdered($query)
    {
        return $query->orderByDesc('level');
    }
}