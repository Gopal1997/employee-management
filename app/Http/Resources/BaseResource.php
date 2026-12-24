<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Base class for every API success response.
 *
 * Produces the standard format { "success": true, "message": "...", "data": {...} }.
 * Building the wrapper inside a Resource (not a helper trait) lets Scramble read
 * the full response shape for the API documentation.
 */
abstract class BaseResource extends JsonResource
{
    // No default value here: Scramble would document a default as a fixed constant.
    protected string $message;

    /**
     * Set the human-readable message returned next to the data.
     */
    public function withMessage(string $message): static
    {
        $this->message = $message;

        return $this;
    }

    /**
     * Lists (SomeResource::collection(...)) use the same success/message format.
     */
    protected static function newCollection($resource): BaseResourceCollection
    {
        return new BaseResourceCollection($resource, static::class);
    }

    /**
     * Top-level keys added next to "data".
     *
     * @return array{success: true, message: string}
     */
    public function with(Request $request): array
    {
        return [
            'success' => true,
            /** @var string */
            'message' => $this->message ?? 'Request completed successfully.',
        ];
    }
}
