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
#[Version('1.0.0')]
#[Instructions(<<<'INSTRUCTIONS'
Read-only access to one company's FreeAgent accounting data. This server cannot create, change or delete anything. Rules: (1) The accounting year is NOT calendar-aligned — call get_company_context first and use its fiscal year end when choosing date ranges. (2) All figures are GBP unless a foreign currency is explicitly shown. (3) Call list_categories before referring to any nominal code — never guess codes. (4) Drill into a balance with explain_category rather than inferring from summaries.
Balance sheet and trial balance figures accumulate from the start of the accounting period to the given date — they are not rolling windows. FreeAgent rate limits apply (120 requests/minute), so batch questions rather than making dozens of small calls; responses are cached briefly. Use list_records/get_record for anything without a purpose-built tool.
INSTRUCTIONS)]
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
