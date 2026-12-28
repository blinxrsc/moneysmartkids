<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** A short branded email: greeting, a few lines and one button. All text is escaped. */
class NoticeMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param  string[]  $lines */
    public function __construct(public string $title, public string $name, public array $lines, public ?string $actionText = null, public ?string $actionUrl = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Money Smart Kids: '.$this->title);
    }

    public function content(): Content
    {
        $body = '<p>Hi '.e($this->name).',</p>';
        foreach ($this->lines as $line) {
            $body .= '<p>'.e($line).'</p>';
        }
        if ($this->actionUrl) {
            $body .= '<p><a href="'.e($this->actionUrl).'" style="display:inline-block;background:#10b981;color:#fff;padding:10px 18px;border-radius:10px;font-weight:bold;text-decoration:none">'.e($this->actionText ?? 'Open').'</a></p>';
        }
        $body .= '<p style="color:#64748b">Money Smart Kids</p>';

        return new Content(htmlString: $body);
    }
}
