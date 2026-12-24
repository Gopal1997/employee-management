<?php

namespace App\Exceptions\Auth;

use App\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

class InactiveAccountException extends BusinessException
{
    public function __construct()
    {
        parent::__construct('Your account is inactive. Please contact HR.', Response::HTTP_FORBIDDEN);
    }
}
