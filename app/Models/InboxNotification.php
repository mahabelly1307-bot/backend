<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\DatabaseNotification;

class InboxNotification extends DatabaseNotification
{
    use SoftDeletes;
}
