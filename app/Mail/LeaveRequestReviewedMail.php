<?php

namespace App\Mail;

use App\Models\LeaveRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class LeaveRequestReviewedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly LeaveRequest $leaveRequest) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Your leave request was {$this->leaveRequest->status->value}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.leave-request-reviewed');
    }
}
