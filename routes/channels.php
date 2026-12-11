<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', fn ($user, $id) => (string) $user->id === $id);
Broadcast::channel('notifications.{id}', fn ($user, $id) => (string) $user->id === $id);
Broadcast::channel('admin.notifications', fn ($user) => $user->role === 'admin');
Broadcast::channel('tickets', fn ($user) => (int) $user->id > 0);
