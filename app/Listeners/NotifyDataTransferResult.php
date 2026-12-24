<?php

namespace App\Listeners;

use App\Events\DataTransferFinished;
use App\Mail\DataTransferResultMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;

/**
 * Emails the person who started an import or export once it has finished (queued).
 */
class NotifyDataTransferResult implements ShouldQueue
{
    public int $tries = 3;

    /** Seconds to wait before each retry. */
    public array $backoff = [10, 60];

    public function handle(DataTransferFinished $event): void
    {
        $transfer = $event->transfer->loadMissing('user');

        Mail::to($transfer->user->email)->send(new DataTransferResultMail($transfer));
    }
}
