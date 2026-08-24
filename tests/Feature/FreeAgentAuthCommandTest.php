<?php

use App\Models\FreeAgentToken;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['freeagent.client_id' => 'client-id', 'freeagent.client_secret' => 'client-secret']);

    Http::fake([
        'api.freeagent.com/v2/token_endpoint' => Http::response([
            'access_token' => 'fresh-access-token',
            'token_type' => 'bearer',
            'expires_in' => 3600,
            'refresh_token' => 'fresh-refresh-token',
        ]),
        'api.freeagent.com/v2/company' => Http::response(freeAgentFixture('company')),
    ]);
});

test('it authenticates from a pasted redirect url', function () {
    $this->artisan('freeagent:auth')
        ->expectsQuestion('Paste the full URL you were redirected to (or just the code)', 'http://localhost/?code=the-code')
        ->expectsOutputToContain('Authenticated successfully.')
        ->expectsOutputToContain('Double Three Digital Ltd')
        ->assertSuccessful();

    expect(FreeAgentToken::current()->access_token)->toBe('fresh-access-token');
});

test('it authenticates from a bare code', function () {
    $this->artisan('freeagent:auth')
        ->expectsQuestion('Paste the full URL you were redirected to (or just the code)', 'the-code')
        ->expectsOutputToContain('Authenticated successfully.')
        ->assertSuccessful();
});

test('it re-prompts when given the approval page url instead of the redirect', function () {
    $approvalPageUrl = 'https://doublethree.freeagent.com/app_approvals/new?client_id=client-id&redirect_uri=http%3A%2F%2Flocalhost&response_type=code';

    $this->artisan('freeagent:auth')
        ->expectsQuestion('Paste the full URL you were redirected to (or just the code)', $approvalPageUrl)
        ->expectsOutputToContain('That is the approval page, not the redirect.')
        ->expectsQuestion('Paste the full URL you were redirected to (or just the code)', 'http://localhost/?code=the-code')
        ->expectsOutputToContain('Authenticated successfully.')
        ->assertSuccessful();
});

test('it gives up after three attempts without a code', function () {
    $this->artisan('freeagent:auth')
        ->expectsQuestion('Paste the full URL you were redirected to (or just the code)', 'http://localhost/?error=access_denied')
        ->expectsQuestion('Paste the full URL you were redirected to (or just the code)', 'http://localhost/?error=access_denied')
        ->expectsQuestion('Paste the full URL you were redirected to (or just the code)', 'http://localhost/?error=access_denied')
        ->expectsOutputToContain('Could not find an authorization code.')
        ->assertFailed();
});
