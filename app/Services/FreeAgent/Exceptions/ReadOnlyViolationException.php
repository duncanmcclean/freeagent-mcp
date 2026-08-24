<?php

namespace App\Services\FreeAgent\Exceptions;

use Exception;

class ReadOnlyViolationException extends Exception
{
    public static function forMethod(string $method): self
    {
        return new self(
            "The FreeAgent client is read-only. Attempted to call [{$method}], but only GET requests are permitted."
        );
    }
}
