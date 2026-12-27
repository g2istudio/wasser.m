<?php

namespace App\Mail;

use App\Models\CommunityQuestion;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Tells the admin that a question or an answer waits for approval. */
class CommunityPostMail extends Mailable
{
    public function __construct(public CommunityQuestion $question, public string $kind, public string $body) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Neue {$this->kind} in der Community: ".$this->question->title);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.community-post');
    }
}
