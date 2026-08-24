<?php

namespace App\Services\FreeAgent;

use App\Services\FreeAgent\Exceptions\ReadOnlyViolationException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class FreeAgent
{
    public function __construct(private TokenManager $tokens) {}

    public function get(string $path, array $query = []): array
    {
        $response = $this->request()->get($this->url($path), $query);

        $response->throw();

        return $response->json() ?? [];
    }

    public function __call(string $method, array $arguments): never
    {
        throw ReadOnlyViolationException::forMethod($method);
    }

    private function request(): PendingRequest
    {
        return Http::withToken($this->tokens->accessToken())
            ->withHeaders(['User-Agent' => config('freeagent.user_agent')])
            ->acceptJson();
    }

    private function url(string $path): string
    {
        return $this->baseUrl().'/'.ltrim($path, '/');
    }

    private function baseUrl(): string
    {
        return config('freeagent.sandbox')
            ? 'https://api.sandbox.freeagent.com/v2'
            : 'https://api.freeagent.com/v2';
    }
}
