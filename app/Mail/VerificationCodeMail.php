<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class VerificationCodeMail extends Mailable
{
    use Queueable;

    public function __construct(public string $code, public string $name) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Your Money Smart Kids code: {$this->code}");
    }

    public function content(): Content
    {
        return new Content(htmlString: "<p>Hi ".e($this->name).",</p><p>Your Money Smart Kids verification code is:</p><p style=\"font-size:28px;font-weight:bold;letter-spacing:6px\">{$this->code}</p><p>It expires in 10 minutes. If you didn't ask for it, you can ignore this email.</p>");
    }
}
