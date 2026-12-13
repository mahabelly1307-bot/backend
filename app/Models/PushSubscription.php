<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PushSubscription extends Model
{
    protected $fillable = ['user_id', 'endpoint_hash', 'endpoint', 'p256dh', 'auth'];

    protected $hidden = ['endpoint', 'endpoint_hash', 'p256dh', 'auth'];

    protected function casts(): array
    {
        return ['endpoint' => 'encrypted', 'p256dh' => 'encrypted', 'auth' => 'encrypted'];
    }
}
