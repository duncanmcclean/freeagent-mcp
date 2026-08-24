<?php

namespace App\Console\Commands;

use App\Models\FreeAgentToken;
use App\Services\FreeAgent\FreeAgent;
use Illuminate\Console\Command;
use Throwable;

class FreeAgentStatusCommand extends Command
{
    protected $signature = 'freeagent:status';

    protected $description = 'Show FreeAgent authentication status and the connected company';

    public function handle(FreeAgent $freeAgent): int
    {
        $token = FreeAgentToken::current();

        if (! $token) {
            $this->warn('Not authenticated. Run `php artisan freeagent:auth` to connect.');

            return self::FAILURE;
        }

        $this->line('Environment: '.(config('freeagent.sandbox') ? 'sandbox' : 'production'));
        $this->line('Access token expires: '.$token->expires_at->toDateTimeString().' ('.$token->expires_at->diffForHumans().')');

        try {
            $company = $freeAgent->get('company')['company'] ?? [];
        } catch (Throwable $e) {
            $this->error('Could not reach FreeAgent: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Authenticated.');
        $this->line('Company: '.($company['name'] ?? 'unknown'));
        $this->line('Subdomain: '.($company['subdomain'] ?? '?').'.freeagent.com');
        $this->line('Currency: '.($company['currency'] ?? '?'));

        return self::SUCCESS;
    }
}
