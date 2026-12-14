<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PushSubscription extends Model
{
    use SoftDeletes;

    protected $fillable = ['user_id', 'endpoint_hash', 'endpoint', 'p256dh', 'auth'];

    protected $hidden = ['endpoint', 'endpoint_hash', 'p256dh', 'auth'];

    protected function casts(): array
    {
        return ['endpoint' => 'encrypted', 'p256dh' => 'encrypted', 'auth' => 'encrypted'];
    }
}
