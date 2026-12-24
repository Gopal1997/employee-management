<?php

namespace App\Mail;

use App\Models\DataTransfer;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DataTransferResultMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly DataTransfer $transfer) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: sprintf('Employee %s #%d %s', $this->transfer->type->value, $this->transfer->id, $this->transfer->status->value),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.data-transfer-result');
    }
}
