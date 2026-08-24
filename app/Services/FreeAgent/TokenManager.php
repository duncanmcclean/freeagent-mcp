<?php

namespace App\Services\FreeAgent;

use App\Models\FreeAgentToken;
use App\Services\FreeAgent\Exceptions\NotAuthenticatedException;
use App\Services\FreeAgent\Exceptions\TokenRefreshFailedException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class TokenManager
{
    public function authorizeUrl(): string
    {
        $query = http_build_query([
            'client_id' => config('freeagent.client_id'),
            'response_type' => 'code',
            'redirect_uri' => config('freeagent.redirect_uri'),
        ]);

        return $this->host().'/v2/approve_app?'.$query;
    }

    public function exchangeAuthorizationCode(string $code): FreeAgentToken
    {
        $response = $this->tokenRequest([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => config('freeagent.redirect_uri'),
        ]);

        if ($response->failed()) {
            throw new NotAuthenticatedException(
                "FreeAgent rejected the authorization code ({$response->status()}): {$response->body()}"
            );
        }

        return $this->storeTokens($response->json());
    }

    public function accessToken(): string
    {
        $token = FreeAgentToken::current() ?? throw NotAuthenticatedException::make();

        if ($token->isExpiringSoon()) {
            $token = $this->refresh($token);
        }

        return $token->access_token;
    }

    private function refresh(FreeAgentToken $token): FreeAgentToken
    {
        $response = $this->tokenRequest([
            'grant_type' => 'refresh_token',
            'refresh_token' => $token->refresh_token,
        ]);

        if ($response->failed()) {
            throw TokenRefreshFailedException::fromResponse($response);
        }

        return $this->storeTokens($response->json());
    }

    private function tokenRequest(array $payload): Response
    {
        return Http::asForm()
            ->withBasicAuth(config('freeagent.client_id'), config('freeagent.client_secret'))
            ->withHeaders(['User-Agent' => config('freeagent.user_agent')])
            ->acceptJson()
            ->post($this->host().'/v2/token_endpoint', $payload);
    }

    private function storeTokens(array $data): FreeAgentToken
    {
        $token = FreeAgentToken::current() ?? new FreeAgentToken;

        $token->fill([
            'access_token' => $data['access_token'],
            'refresh_token' => $data['refresh_token'] ?? $token->refresh_token,
            'expires_at' => now()->addSeconds($data['expires_in'] ?? 3600),
        ])->save();

        return $token;
    }

    private function host(): string
    {
        return config('freeagent.sandbox')
            ? 'https://api.sandbox.freeagent.com'
            : 'https://api.freeagent.com';
    }
}
