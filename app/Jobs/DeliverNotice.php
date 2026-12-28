<?php

namespace App\Jobs;

use App\Contracts\SmsSender;
use App\Models\Notice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class DeliverNotice implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public int $noticeId)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        $notice = Notice::with('user')->find($this->noticeId);
        if (! $notice || $notice->sent_at) {
            return;
        }
        if ($notice->channel === 'sms') {
            app(SmsSender::class)->send($notice->user->mobile, 'Tanza e-Services: '.$notice->message);
        } else {
            $body = $notice->message.($notice->path ? "\n\nOpen it here: ".url($notice->path) : '')."\n\nTanza e-Services";
            Mail::raw($body, fn ($m) => $m->to($notice->user->email)->subject('Update from Tanza e-Services'));
        }
        $notice->update(['sent_at' => now()]);
    }
}
