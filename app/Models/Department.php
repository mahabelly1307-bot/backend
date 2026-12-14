<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

class Department extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'description',
        'is_active',
        'company_id',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public static function forClient(?int $id = null, ?int $companyId = null): self
    {
        $query = static::active();
        if ($companyId !== null) {
            $query->where('company_id', $companyId);
        } elseif ($id === null) {
            $query->where('company_id', Company::INTERNAL_ID);
        }
        $department = $id === null
            ? $query->orderByRaw('CASE WHEN name = ? THEN 0 ELSE 1 END', ['Commercial'])->orderBy('id')->lockForUpdate()->first()
            : $query->lockForUpdate()->find($id);

        return $department ?? throw ValidationException::withMessages([
            'department_id' => 'Choisissez un département actif.',
        ]);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
