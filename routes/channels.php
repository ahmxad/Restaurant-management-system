<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('orders', fn (User $user): bool => $user->canAny(['work-kitchen', 'manage-orders']));
