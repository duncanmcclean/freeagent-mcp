<?php

namespace App\Services\FreeAgent\Exceptions;

use Exception;

class NotAuthenticatedException extends Exception
{
    public static function make(): self
    {
        return new self('Not authenticated with FreeAgent. Run `php artisan freeagent:auth` to connect.');
    }
}
