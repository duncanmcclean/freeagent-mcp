<?php

namespace App\Console\Commands;

use App\Services\FreeAgent\FreeAgent;
use App\Services\FreeAgent\TokenManager;
use Illuminate\Console\Command;
use Throwable;

class FreeAgentAuthCommand extends Command
{
    protected $signature = 'freeagent:auth';

    protected $description = 'Authenticate with FreeAgent using the OAuth authorization code flow';

    public function handle(TokenManager $tokens, FreeAgent $freeAgent): int
    {
        if (blank(config('freeagent.client_id')) || blank(config('freeagent.client_secret'))) {
            $this->error('Set FREEAGENT_CLIENT_ID and FREEAGENT_CLIENT_SECRET in your .env file first.');
            $this->line('Register an app at https://dev.freeagent.com to obtain them.');

            return self::FAILURE;
        }

        $this->line('Open this URL in your browser and approve the app:');
        $this->newLine();
        $this->line('  '.$tokens->authorizeUrl());
        $this->newLine();
        $this->line('After approving, your browser will be redirected to '.config('freeagent.redirect_uri').'.');
        $this->line('The page may fail to load — that is fine, the code is in the address bar.');

        $code = $this->askForCode();

        if (blank($code)) {
            $this->error('Could not find an authorization code. Run `php artisan freeagent:auth` to try again.');

            return self::FAILURE;
        }

        try {
            $tokens->exchangeAuthorizationCode($code);
            $company = $freeAgent->get('company')['company'] ?? [];
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Authenticated successfully.');

        if (filled($company)) {
            $this->line('Connected to: '.($company['name'] ?? 'unknown').' ('.($company['subdomain'] ?? '?').'.freeagent.com)');
        }

        return self::SUCCESS;
    }

    private function askForCode(): ?string
    {
        for ($attempts = 3; $attempts > 0; $attempts--) {
            $input = trim((string) $this->ask('Paste the full URL you were redirected to (or just the code)'));

            if (str_contains($input, 'app_approvals')) {
                $this->warn('That is the approval page, not the redirect. Click "Approve" on that page first —');
                $this->warn('your browser will then land on '.config('freeagent.redirect_uri').'/?code=... (the page may fail to load).');
                $this->warn('Copy that URL from the address bar and paste it here.');

                continue;
            }

            $code = $this->extractCode($input);

            if (filled($code)) {
                return $code;
            }

            $this->warn('No authorization code in that input. Expected a URL like '.config('freeagent.redirect_uri').'/?code=... or the code on its own.');
        }

        return null;
    }

    private function extractCode(string $input): ?string
    {
        if (! str_contains($input, '://')) {
            return $input ?: null;
        }

        parse_str(parse_url($input, PHP_URL_QUERY) ?: '', $query);

        return $query['code'] ?? null;
    }
}
