<?php

namespace App\Services\Sms;

interface SmsSender
{
    /** Send a text message to a Malaysian mobile number (e.g. 60123456789). */
    public function send(string $phone, string $message): void;
}
