<?php

namespace App\Services;

use App\Jobs\DeliverNotice;
use App\Models\Notice;
use App\Models\User;

class Notifier
{
    /** Always leaves a message in the account. Email and SMS follow the resident's settings. */
    public function send(User $user, string $message, ?string $path = null): void
    {
        Notice::create(['user_id' => $user->id, 'channel' => 'app', 'message' => $message, 'path' => $path, 'sent_at' => now()]);

        $channels = array_filter([
            'email' => $user->resident?->notify_email && $user->email_verified_at,
            'sms' => $user->resident?->notify_sms && $user->mobile && $user->mobile_verified_at,
        ]);
        foreach (array_keys($channels) as $channel) {
            $notice = Notice::create(['user_id' => $user->id, 'channel' => $channel, 'message' => $message, 'path' => $path]);
            DeliverNotice::dispatch($notice->id);
        }
    }
}
