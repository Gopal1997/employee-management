<?php

namespace App\Http\Requests\Permission;

/**
 * Shared rules for permission keys, used by the store and update requests.
 */
final class PermissionRules
{
    /**
     * Lower-case dot-separated words, e.g. "reports.view" or "leave-requests.approve".
     */
    public const KEY_FORMAT = 'regex:/^[a-z][a-z0-9_-]*(\.[a-z0-9_-]+)+$/';
}
