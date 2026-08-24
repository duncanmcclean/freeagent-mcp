<?php

namespace App\Services\FreeAgent;

use App\Services\FreeAgent\Exceptions\FreeAgentRequestException;
use App\Services\FreeAgent\Exceptions\ReadOnlyViolationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class FreeAgent
{
    public const REFERENCE_TTL = 86400;

    public const REPORT_TTL = 3600;

    public const TRANSACTION_TTL = 900;

    public function __construct(private TokenManager $tokens) {}

    public function get(string $path, array $query = [], int $cacheTtl = self::TRANSACTION_TTL): array
    {
        return $this->fetch($path, $query, $cacheTtl)['json'];
    }

    public function paginate(string $path, array $query = [], int $maxPages = 10, int $cacheTtl = self::TRANSACTION_TTL): PaginatedResult
    {
        $records = [];
        $total = null;
        $hasMore = false;

        for ($page = 1; $page <= $maxPages; $page++) {
            $response = $this->fetch($path, [...$query, 'page' => $page, 'per_page' => 100], $cacheTtl);

            $records = [...$records, ...self::recordsIn($response['json'])];
            $total = $response['total'] ?? $total;
            $hasMore = str_contains($response['link'] ?? '', 'rel="next"');

            if (! $hasMore) {
                break;
            }
        }

        return new PaginatedResult($records, $hasMore, $total);
    }

    public function page(string $path, array $query = [], int $page = 1, int $perPage = 50, int $cacheTtl = self::TRANSACTION_TTL): PaginatedResult
    {
        $response = $this->fetch($path, [...$query, 'page' => $page, 'per_page' => $perPage], $cacheTtl);

        return new PaginatedResult(
            self::recordsIn($response['json']),
            str_contains($response['link'] ?? '', 'rel="next"'),
            $response['total'],
        );
    }

    public function __call(string $method, array $arguments): never
    {
        throw ReadOnlyViolationException::forMethod($method);
    }

    /**
     * @return array{json: array, link: ?string, total: ?int}
     */
    private function fetch(string $path, array $query, int $cacheTtl): array
    {
        $key = 'freeagent:'.md5($this->url($path).'?'.http_build_query($query));

        return Cache::remember($key, $cacheTtl, fn () => $this->performRequest($path, $query));
    }

    /**
     * @return array{json: array, link: ?string, total: ?int}
     */
    private function performRequest(string $path, array $query): array
    {
        try {
            $response = $this->request()->get($this->url($path), $query);

            $response->throw();
        } catch (RequestException $e) {
            throw FreeAgentRequestException::fromRequestException($e);
        } catch (ConnectionException $e) {
            throw new FreeAgentRequestException(
                'Could not reach the FreeAgent API after 3 attempts. Check your connection and try again.',
                previous: $e,
            );
        }

        return [
            'json' => $response->json() ?? [],
            'link' => $response->header('Link') ?: null,
            'total' => $response->hasHeader('X-Total-Count') ? (int) $response->header('X-Total-Count') : null,
        ];
    }

    private function request(): PendingRequest
    {
        return Http::withToken($this->tokens->accessToken())
            ->withHeaders(['User-Agent' => config('freeagent.user_agent')])
            ->acceptJson()
            ->timeout(20)
            ->connectTimeout(5)
            ->retry(
                3,
                fn (int $attempt, Throwable $e) => $this->retryDelay($attempt, $e),
                fn (Throwable $e) => $this->shouldRetry($e),
                throw: false,
            );
    }

    private function shouldRetry(Throwable $e): bool
    {
        if ($e instanceof ConnectionException) {
            return true;
        }

        return $e instanceof RequestException
            && ($e->response->status() === 429 || $e->response->serverError());
    }

    private function retryDelay(int $attempt, Throwable $e): int
    {
        if ($e instanceof RequestException && $e->response->hasHeader('Retry-After')) {
            return (int) $e->response->header('Retry-After') * 1000;
        }

        return 500 * (2 ** ($attempt - 1));
    }

    public static function recordsIn(array $json): array
    {
        foreach ($json as $value) {
            if (is_array($value) && array_is_list($value)) {
                return $value;
            }
        }

        return [];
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
