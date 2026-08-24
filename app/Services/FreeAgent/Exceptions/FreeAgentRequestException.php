<?php

namespace App\Services\FreeAgent\Exceptions;

use Exception;
use Illuminate\Http\Client\RequestException;

class FreeAgentRequestException extends Exception
{
    public static function fromRequestException(RequestException $exception): self
    {
        $status = $exception->response->status();

        $message = match (true) {
            $status === 401 => 'FreeAgent rejected the access token. Run `php artisan freeagent:auth` to re-authenticate.',
            $status === 404 => 'FreeAgent returned 404 — that record or endpoint does not exist.',
            $status === 429 => 'FreeAgent rate limit hit and retries were exhausted. Wait a minute before asking again.',
            $status >= 500 => "FreeAgent is having server trouble ({$status}). Retries were exhausted — try again shortly.",
            default => "FreeAgent request failed ({$status}): ".$exception->response->body(),
        };

        return new self($message, $status, $exception);
    }
}
