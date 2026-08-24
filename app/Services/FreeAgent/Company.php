<?php

namespace App\Services\FreeAgent;

use Illuminate\Support\Carbon;

class Company
{
    public function __construct(private FreeAgent $freeAgent) {}

    public function details(): array
    {
        return once(fn () => $this->freeAgent->get('company', cacheTtl: FreeAgent::REFERENCE_TTL)['company'] ?? []);
    }

    public function subdomain(): string
    {
        return $this->details()['subdomain'] ?? '';
    }

    public function currency(): string
    {
        return $this->details()['currency'] ?? 'GBP';
    }

    public function webUrl(string $path): string
    {
        return 'https://'.$this->subdomain().'.freeagent.com/'.ltrim($path, '/');
    }

    public function fiscalYearEnd(): ?string
    {
        $firstYearEnd = $this->details()['first_accounting_year_end'] ?? null;

        return $firstYearEnd ? Carbon::parse($firstYearEnd)->format('j F') : null;
    }
}
