<?php

use App\Models\FreeAgentToken;
use App\Services\FreeAgent\Exceptions\NotAuthenticatedException;
use App\Services\FreeAgent\Exceptions\TokenRefreshFailedException;
use App\Services\FreeAgent\TokenManager;
use Illuminate\Support\Facades\Http;

test('the authorize url includes the client id and redirect uri', function () {
    config(['freeagent.client_id' => 'my-client-id', 'freeagent.redirect_uri' => 'http://localhost']);

    $url = app(TokenManager::class)->authorizeUrl();

    expect($url)
        ->toStartWith('https://api.freeagent.com/v2/approve_app?')
        ->toContain('client_id=my-client-id')
        ->toContain('response_type=code')
        ->toContain('redirect_uri=http%3A%2F%2Flocalhost');
});

test('exchanging an authorization code stores the token set', function () {
    Http::fake([
        'api.freeagent.com/v2/token_endpoint' => Http::response([
            'access_token' => 'fresh-access-token',
            'token_type' => 'bearer',
            'expires_in' => 3600,
            'refresh_token' => 'fresh-refresh-token',
        ]),
    ]);

    app(TokenManager::class)->exchangeAuthorizationCode('the-code');

    $token = FreeAgentToken::current();

    expect($token->access_token)->toBe('fresh-access-token')
        ->and($token->refresh_token)->toBe('fresh-refresh-token')
        ->and($token->expires_at->timestamp)->toBe(now()->addHour()->timestamp);

    Http::assertSent(function ($request) {
        return $request->url() === 'https://api.freeagent.com/v2/token_endpoint'
            && $request['grant_type'] === 'authorization_code'
            && $request['code'] === 'the-code';
    });
});

test('a valid access token is returned without refreshing', function () {
    Http::fake();

    FreeAgentToken::query()->create([
        'access_token' => 'still-valid',
        'refresh_token' => 'refresh',
        'expires_at' => now()->addMinutes(30),
    ]);

    expect(app(TokenManager::class)->accessToken())->toBe('still-valid');

    Http::assertNothingSent();
});

test('an expired access token is refreshed transparently', function () {
    Http::fake([
        'api.freeagent.com/v2/token_endpoint' => Http::response([
            'access_token' => 'refreshed-access-token',
            'token_type' => 'bearer',
            'expires_in' => 3600,
            'refresh_token' => 'rotated-refresh-token',
        ]),
    ]);

    FreeAgentToken::query()->create([
        'access_token' => 'expired',
        'refresh_token' => 'old-refresh-token',
        'expires_at' => now()->subMinute(),
    ]);

    expect(app(TokenManager::class)->accessToken())->toBe('refreshed-access-token');

    expect(FreeAgentToken::current()->refresh_token)->toBe('rotated-refresh-token');

    Http::assertSent(function ($request) {
        return $request['grant_type'] === 'refresh_token'
            && $request['refresh_token'] === 'old-refresh-token';
    });
});

test('a failed refresh throws rather than retrying in a loop', function () {
    Http::fake([
        'api.freeagent.com/v2/token_endpoint' => Http::response(['error' => 'invalid_grant'], 401),
    ]);

    FreeAgentToken::query()->create([
        'access_token' => 'expired',
        'refresh_token' => 'revoked',
        'expires_at' => now()->subMinute(),
    ]);

    expect(fn () => app(TokenManager::class)->accessToken())
        ->toThrow(TokenRefreshFailedException::class);

    Http::assertSentCount(1);
});

test('requesting an access token without authenticating throws', function () {
    expect(fn () => app(TokenManager::class)->accessToken())
        ->toThrow(NotAuthenticatedException::class);
});
