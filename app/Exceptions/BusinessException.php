<?php

namespace App\Exceptions;

use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A broken business rule (e.g. overlapping leave, not enough balance).
 *
 * The message is safe to show to the API client; the global exception
 * renderer returns it with the given HTTP status code.
 */
class BusinessException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly int $status = Response::HTTP_UNPROCESSABLE_ENTITY,
    ) {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }
}
