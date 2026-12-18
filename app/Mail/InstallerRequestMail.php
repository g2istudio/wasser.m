<?php

namespace App\Mail;

use App\Models\InstallerRequest;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class InstallerRequestMail extends Mailable
{
    public function __construct(public InstallerRequest $req) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Neue Anfrage über WASSER.MARKET: PLZ '.$this->req->plz, replyTo: [$this->req->email]);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.installer-request');
    }
}
