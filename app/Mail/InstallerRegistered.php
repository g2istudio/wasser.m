<?php

namespace App\Mail;

use App\Models\Installer;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class InstallerRegistered extends Mailable
{
    public function __construct(public Installer $installer) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Neuer Fachbetrieb zur Prüfung: '.$this->installer->name);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.installer-registered');
    }
}
