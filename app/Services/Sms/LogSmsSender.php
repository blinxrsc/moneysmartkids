<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;

/**
 * Default SMS driver: writes messages to the Laravel log instead of sending them.
 * Swap for a real SMS provider by setting SMS_DRIVER and adding a class here.
 */
class LogSmsSender implements SmsSender
{
    public function send(string $phone, string $message): void
    {
        Log::info('SMS (not sent, log driver)', ['to' => $phone, 'message' => $message]);
    }
}
