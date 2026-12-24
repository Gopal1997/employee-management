<?php

namespace App\Events;

use App\Models\DataTransfer;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when an import or export has completed or failed.
 */
class DataTransferFinished
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly DataTransfer $transfer) {}
}
