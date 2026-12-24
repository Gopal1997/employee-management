<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * List version of BaseResource: { "success": true, "message": "...", "data": [...] },
 * plus "links" and "meta" when the list is paginated.
 *
 * Created automatically by SomeResource::collection(...) through BaseResource::newCollection().
 */
class BaseResourceCollection extends AnonymousResourceCollection
{
    protected string $message;

    public function withMessage(string $message): static
    {
        $this->message = $message;

        return $this;
    }

    /**
     * @return array{success: true, message: string}
     */
    public function with(Request $request): array
    {
        return [
            'success' => true,
            /** @var string */
            'message' => $this->message ?? 'Records retrieved successfully.',
        ];
    }
}
