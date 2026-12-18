<?php

namespace App\Mail;

use App\Models\PriceAlert;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PriceAlertConfirm extends Mailable
{
    public function __construct(public PriceAlert $alert) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->alert->locale === 'en'
            ? 'Please confirm your price alert – WASSER.MARKET'
            : 'Bitte bestätigen Sie Ihren Preisalarm – WASSER.MARKET');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.price-alert-confirm');
    }
}
