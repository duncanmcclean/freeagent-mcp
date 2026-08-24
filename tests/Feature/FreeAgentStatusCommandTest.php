<?php

use App\Models\FreeAgentToken;
use Illuminate\Support\Facades\Http;

test('it reports the connected company when authenticated', function () {
    Http::fake([
        'api.freeagent.com/v2/company' => Http::response([
            'company' => [
                'name' => 'Double Three Digital',
                'subdomain' => 'doublethree',
                'currency' => 'GBP',
            ],
        ]),
    ]);

    FreeAgentToken::query()->create([
        'access_token' => 'valid',
        'refresh_token' => 'refresh',
        'expires_at' => now()->addHour(),
    ]);

    $this->artisan('freeagent:status')
        ->expectsOutputToContain('Double Three Digital')
        ->expectsOutputToContain('doublethree.freeagent.com')
        ->assertSuccessful();
});

test('it warns when not authenticated', function () {
    $this->artisan('freeagent:status')
        ->expectsOutputToContain('Not authenticated')
        ->assertFailed();
});
