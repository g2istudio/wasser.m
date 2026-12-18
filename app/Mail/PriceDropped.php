<?php

namespace App\Mail;

use App\Models\PriceAlert;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PriceDropped extends Mailable
{
    public function __construct(public PriceAlert $alert, public float $oldPrice) {}

    public function envelope(): Envelope
    {
        $name = $this->alert->product->fullName();

        return new Envelope(subject: $this->alert->locale === 'en' ? "Price drop: {$name}" : "Preis gesunken: {$name}");
    }

    public function content(): Content
    {
        return new Content(text: 'mail.price-dropped');
    }
}
