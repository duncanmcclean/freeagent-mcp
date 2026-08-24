<?php

namespace App\Services\FreeAgent\Exceptions;

use Exception;
use Illuminate\Http\Client\Response;

class TokenRefreshFailedException extends Exception
{
    public static function fromResponse(Response $response): self
    {
        return new self(
            "FreeAgent refused to refresh the access token ({$response->status()}). "
            .'Run `php artisan freeagent:auth` to re-authenticate.'
        );
    }
}
