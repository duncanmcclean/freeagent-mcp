<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class FreeAgentClearCacheCommand extends Command
{
    protected $signature = 'freeagent:clear-cache';

    protected $description = 'Clear cached FreeAgent API responses';

    public function handle(): int
    {
        Cache::flush();

        $this->info('FreeAgent response cache cleared.');

        return self::SUCCESS;
    }
}
