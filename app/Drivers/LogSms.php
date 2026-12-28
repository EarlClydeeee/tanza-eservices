<?php

namespace App\Drivers;

use App\Contracts\SmsSender;
use Illuminate\Support\Facades\Log;

class LogSms implements SmsSender
{
    public function send(string $mobile, string $message): void
    {
        Log::info("SMS to {$mobile}: {$message}");
    }
}
