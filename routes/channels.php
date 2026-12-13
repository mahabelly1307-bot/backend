<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('notifications.{id}', fn (User $user, string $id): bool => (string) $user->id === $id && $user->is_active);
