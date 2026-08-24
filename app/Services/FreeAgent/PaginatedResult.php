<?php

namespace App\Services\FreeAgent;

readonly class PaginatedResult
{
    public function __construct(
        public array $records,
        public bool $truncated,
        public ?int $total,
    ) {}
}
