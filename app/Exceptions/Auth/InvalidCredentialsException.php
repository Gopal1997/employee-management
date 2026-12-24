<?php

namespace App\Exceptions\Auth;

use App\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

class InvalidCredentialsException extends BusinessException
{
    public function __construct()
    {
        // Same message for unknown email and wrong password, so attackers cannot tell which emails exist.
        parent::__construct('Invalid email or password.', Response::HTTP_UNAUTHORIZED);
    }
}
