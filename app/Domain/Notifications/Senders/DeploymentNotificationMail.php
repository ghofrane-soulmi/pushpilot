<?php

namespace App\Domain\Notifications\Senders;

use App\Domain\Notifications\DeploymentMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * NOT-1 email channel. Plain HTML built from escaped values only.
 */
final class DeploymentNotificationMail extends Mailable
{
    public function __construct(public readonly DeploymentMessage $message) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '[Pushpilot] '.$this->message->title);
    }

    public function content(): Content
    {
        $rows = '';

        foreach ($this->message->fields as $name => $value) {
            $rows .= '<tr><th align="left" style="padding:4px 12px 4px 0">'.e($name).'</th><td style="padding:4px 0">'.e($value).'</td></tr>';
        }

        $error = $this->message->error !== null ? '<p style="color:#b91c1c">'.e($this->message->error).'</p>' : '';

        return new Content(
            htmlString: '<h2 style="font-family:sans-serif">'.e($this->message->title).'</h2>'
                .$error
                .'<table style="font-family:sans-serif;font-size:14px">'.$rows.'</table>'
                .'<p style="font-family:sans-serif"><a href="'.e($this->message->url).'">View the deployment log</a></p>',
        );
    }
}
