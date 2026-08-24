<?php

use App\Models\FreeAgentToken;
use App\Services\FreeAgent\Exceptions\FreeAgentRequestException;
use App\Services\FreeAgent\Exceptions\ReadOnlyViolationException;
use App\Services\FreeAgent\FreeAgent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    FreeAgentToken::query()->create([
        'access_token' => 'valid-token',
        'refresh_token' => 'refresh',
        'expires_at' => now()->addHour(),
    ]);
});

test('get returns the decoded response and sends the required headers', function () {
    Http::fake([
        'api.freeagent.com/v2/company' => Http::response(['company' => ['name' => 'Double Three Digital']]),
    ]);

    $json = app(FreeAgent::class)->get('company');

    expect($json)->toBe(['company' => ['name' => 'Double Three Digital']]);

    Http::assertSent(function ($request) {
        return $request->hasHeader('Authorization', 'Bearer valid-token')
            && $request->hasHeader('User-Agent', config('freeagent.user_agent'))
            && $request->hasHeader('Accept', 'application/json');
    });
});

test('get caches responses so repeated calls hit the api once', function () {
    Http::fake([
        'api.freeagent.com/v2/company' => Http::response(['company' => ['name' => 'Cached Co']]),
    ]);

    $client = app(FreeAgent::class);

    $client->get('company');
    $client->get('company');

    Http::assertSentCount(1);
});

test('non-get verbs throw a read-only violation', function (string $method) {
    expect(fn () => app(FreeAgent::class)->{$method}('invoices', ['foo' => 'bar']))
        ->toThrow(ReadOnlyViolationException::class);
})->with(['post', 'put', 'patch', 'delete']);

test('a 429 with retry-after is retried after backing off', function () {
    Sleep::fake();

    Http::fake([
        'api.freeagent.com/v2/invoices*' => Http::sequence()
            ->push(['error' => 'rate limited'], 429, ['Retry-After' => '7'])
            ->push(['invoices' => []]),
    ]);

    $json = app(FreeAgent::class)->get('invoices');

    expect($json)->toBe(['invoices' => []]);

    Http::assertSentCount(2);
    Sleep::assertSlept(fn ($duration) => $duration->totalMilliseconds === 7000.0);
});

test('server errors are retried with exponential backoff then give up with a clear error', function () {
    Sleep::fake();

    Http::fake([
        'api.freeagent.com/v2/invoices*' => Http::response(['error' => 'boom'], 500),
    ]);

    expect(fn () => app(FreeAgent::class)->get('invoices'))
        ->toThrow(FreeAgentRequestException::class, 'FreeAgent is having server trouble (500)');

    Http::assertSentCount(3);
});

test('paginate follows the link header until exhausted', function () {
    $linkTo = fn (int $page) => '<https://api.freeagent.com/v2/invoices?page='.$page.'&per_page=100>; rel="next"';

    Http::fake([
        'api.freeagent.com/v2/invoices*' => Http::sequence()
            ->push(['invoices' => [['reference' => '001']]], 200, ['Link' => $linkTo(2), 'X-Total-Count' => '3'])
            ->push(['invoices' => [['reference' => '002']]], 200, ['Link' => $linkTo(3), 'X-Total-Count' => '3'])
            ->push(['invoices' => [['reference' => '003']]], 200, ['X-Total-Count' => '3']),
    ]);

    $result = app(FreeAgent::class)->paginate('invoices');

    expect($result->records)->toHaveCount(3)
        ->and($result->truncated)->toBeFalse()
        ->and($result->total)->toBe(3);

    Http::assertSentCount(3);
    Http::assertSent(fn ($request) => $request->data()['per_page'] === '100' || $request->data()['per_page'] === 100);
});

test('paginate stops at max pages and flags truncation', function () {
    Http::fake([
        'api.freeagent.com/v2/invoices*' => Http::response(
            ['invoices' => [['reference' => 'x']]],
            200,
            ['Link' => '<https://api.freeagent.com/v2/invoices?page=2>; rel="next"', 'X-Total-Count' => '500'],
        ),
    ]);

    $result = app(FreeAgent::class)->paginate('invoices', maxPages: 2);

    expect($result->records)->toHaveCount(2)
        ->and($result->truncated)->toBeTrue()
        ->and($result->total)->toBe(500);

    Http::assertSentCount(2);
});
