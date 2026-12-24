<?php

namespace App\Policies;

use App\Enums\RoleType;
use App\Models\DataTransfer;
use App\Models\User;

class DataTransferPolicy
{
    /**
     * Only the person who started the import/export, or an Admin, may see it
     * or download its file (exports contain salaries).
     */
    public function view(User $actor, DataTransfer $transfer): bool
    {
        return $transfer->user_id === $actor->id || $actor->hasRole(RoleType::Admin);
    }

    public function download(User $actor, DataTransfer $transfer): bool
    {
        return $this->view($actor, $transfer);
    }
}
