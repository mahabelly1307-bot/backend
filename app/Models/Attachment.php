<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Attachment extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'ticket_id',
        'comment_id',
        'user_id',
        'original_name',
        'path',
        'mime_type',
        'size',
    ];

    protected $hidden = [
        'path',
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }

    public function ticket()
    {
        return $this->belongsTo(Ticket::class)
            ->withTrashed();
    }

    public function comment()
    {
        return $this->belongsTo(Comment::class)
            ->withTrashed();
    }

    public function user()
    {
        return $this->belongsTo(User::class)
            ->withTrashed();
    }

    public function getFormattedSizeAttribute(): string
    {
        if ($this->size >= 1048576) {
            return round($this->size / 1048576, 2) . ' Mo';
        }

        if ($this->size >= 1024) {
            return round($this->size / 1024, 2) . ' Ko';
        }

        return $this->size . ' octets';
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime_type, 'image/');
    }

    public function isPdf(): bool
    {
        return $this->mime_type === 'application/pdf';
    }
}
