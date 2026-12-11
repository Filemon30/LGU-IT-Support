<?php

namespace App\Traits;

use App\Events\NotificationCreated;
use App\Models\Notification;
use App\Models\User;

trait SendsNotifications
{
    private function createNotification($userId, $title, $message, $targetUrl = null, $broadcast = true)
    {
        $notification = Notification::create($this->notificationAttributes($userId, $title, $message, $targetUrl));

        if ($broadcast) {
            try {
                event(new NotificationCreated($userId, $title, $message, $notification->notification_ref_num, $targetUrl));
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return $notification;
    }

    private function notificationAttributes($userId, $title, $message, $targetUrl): array
    {
        return [
            'notification_ref_num' => 'NOTIF-'.str_pad(random_int(1, 9999999999), 10, '0', STR_PAD_LEFT),
            'user_id' => $userId,
            'notification_title' => $title,
            'notification_message' => $message,
            'target_url' => $targetUrl,
            'notification_status' => 'Unread',
        ];
    }

    private function notifyUser($userId, $title, $message, $targetUrl = null)
    {
        return $this->createNotification($userId, $title, $message, $targetUrl);
    }

    private function notifyAllAdmins($title, $message, $excludeUserId = null, $targetUrl = null)
    {
        $adminIds = User::whereHas('role', fn ($role) => $role->whereIn('role_name', ['Admin', 'Super Admin']))
            ->where('status', 'Active')
            ->when($excludeUserId, fn ($q) => $q->where('user_id', '!=', $excludeUserId))
            ->pluck('user_id');

        foreach ($adminIds->chunk(250) as $ids) {
            Notification::insert($ids->map(fn ($id) => $this->notificationAttributes($id, $title, $message, $targetUrl))->all());
        }

        try {
            event(new NotificationCreated(
                0,
                $title,
                $message,
                'NOTIF-BROADCAST',
                $targetUrl,
            ));
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
