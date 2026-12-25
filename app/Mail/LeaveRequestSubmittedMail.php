<?php

namespace App\Mail;

use App\Models\LeaveRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class LeaveRequestSubmittedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly LeaveRequest $leaveRequest,
        public readonly string $approverName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Leave request from {$this->leaveRequest->employee->user->name}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.leave-request-submitted');
    }
}
