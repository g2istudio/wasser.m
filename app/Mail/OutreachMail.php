<?php

namespace App\Mail;

use App\Models\OutreachMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

class OutreachMail extends Mailable
{
    public function __construct(public OutreachMessage $msg) {}

    public function envelope(): Envelope
    {
        $from = config('wasser.outreach.from');

        return new Envelope(
            from: $from ? new Address($from, config('wasser.outreach.sender_name')) : null,
            replyTo: $from ? [new Address($from, config('wasser.outreach.sender_name'))] : [],
            subject: $this->msg->subject,
        );
    }

    public function headers(): Headers
    {
        $refs = $this->msg->parent?->message_id;

        return new Headers(
            messageId: $this->msg->message_id,
            references: $refs ? [$refs] : [],
            text: $refs ? ['In-Reply-To' => '<'.$refs.'>'] : [],
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.outreach', with: ['body' => $this->msg->body]);
    }
}
