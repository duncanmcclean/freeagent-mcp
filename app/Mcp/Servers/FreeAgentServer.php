<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\ExplainCategory;
use App\Mcp\Tools\GetBalanceSheet;
use App\Mcp\Tools\GetCashflow;
use App\Mcp\Tools\GetCompanyContext;
use App\Mcp\Tools\GetProfitAndLoss;
use App\Mcp\Tools\GetRecord;
use App\Mcp\Tools\GetTrialBalance;
use App\Mcp\Tools\ListCategories;
use App\Mcp\Tools\ListRecords;
use App\Mcp\Tools\SearchTransactions;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('FreeAgent')]
#[Version('0.0.1')]
#[Instructions('Read-only access to FreeAgent accounting data. This server cannot change anything in FreeAgent.')]
class FreeAgentServer extends Server
{
    protected array $tools = [
        GetCompanyContext::class,
        ListCategories::class,
        GetBalanceSheet::class,
        GetTrialBalance::class,
        GetProfitAndLoss::class,
        GetCashflow::class,
        ExplainCategory::class,
        SearchTransactions::class,
        ListRecords::class,
        GetRecord::class,
    ];

    protected array $resources = [
        //
    ];

    protected array $prompts = [
        //
    ];
}
