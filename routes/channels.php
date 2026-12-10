<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('admin-notifications', function ($user) {
    return $user->isPlatformAdmin();
});

Broadcast::channel('seller-notifications.{id}', function ($user, $id) {
    // Only allow the specific user
    return (int) $user->id === (int) $id;
});
