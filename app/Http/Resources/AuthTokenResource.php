<?php

namespace App\Http\Resources;

use App\DataTransferObjects\AuthResult;
use Illuminate\Http\Request;

/**
 * @property-read AuthResult $resource
 */
class AuthTokenResource extends BaseResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** The API token. Send it as `Authorization: Bearer <token>`. */
            'token' => $this->resource->token,
            'token_type' => 'Bearer',
            /** When the token stops working (ISO 8601), or null if it never expires. */
            'expires_at' => $this->resource->expiresAt?->toIso8601String(),
            'user' => new UserResource($this->resource->user),
        ];
    }
}
