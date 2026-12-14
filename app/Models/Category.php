<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Category extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'description',
        'color',
        'icon',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class);
    }

    public function technicians()
    {
        return $this->belongsToMany(
            User::class,
            'category_user'
        )->whereHas('role', function ($query) {
            $query->where('slug', 'technician');
        });
    }

    public function knowledgeArticles()
    {
        return $this->hasMany(KnowledgeArticle::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
