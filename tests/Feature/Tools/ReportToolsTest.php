<?php

use App\Mcp\Servers\FreeAgentServer;
use App\Mcp\Tools\GetBalanceSheet;
use App\Mcp\Tools\GetCashflow;
use App\Mcp\Tools\GetCompanyContext;
use App\Mcp\Tools\GetProfitAndLoss;
use App\Mcp\Tools\GetTrialBalance;
use App\Mcp\Tools\ListCategories;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    authenticateFreeAgent();
});

test('get_company_context reports the company and its users', function () {
    Http::fake([
        'api.freeagent.com/v2/company' => Http::response(freeAgentFixture('company')),
        'api.freeagent.com/v2/users' => Http::response(freeAgentFixture('users')),
    ]);

    FreeAgentServer::tool(GetCompanyContext::class)
        ->assertOk()
        ->assertSee('Double Three Digital Ltd')
        ->assertSee('Fiscal year ends: 30 August')
        ->assertSee('doublethree.freeagent.com')
        ->assertSee('Duncan McClean');
});

test('list_categories returns the full chart of accounts', function () {
    Http::fake([
        'api.freeagent.com/v2/categories*' => Http::response(freeAgentFixture('categories')),
    ]);

    FreeAgentServer::tool(ListCategories::class)
        ->assertOk()
        ->assertSee('| 001 | Sales | Income |')
        ->assertSee('| 365 | Software | Admin Expenses |')
        ->assertSee('| 907-1 | Directors Loan Account | General (assets / liabilities / capital) |');
});

test('list_categories filters by search term', function () {
    Http::fake([
        'api.freeagent.com/v2/categories*' => Http::response(freeAgentFixture('categories')),
    ]);

    FreeAgentServer::tool(ListCategories::class, ['search' => '907'])
        ->assertOk()
        ->assertSee('Directors Loan Account');
});

test('list_categories explains when nothing matches the search', function () {
    Http::fake([
        'api.freeagent.com/v2/categories*' => Http::response(freeAgentFixture('categories')),
    ]);

    FreeAgentServer::tool(ListCategories::class, ['search' => 'zzz-no-match'])
        ->assertHasErrors()
        ->assertSee('No categories match');
});

test('get_balance_sheet renders the sections and totals', function () {
    Http::fake([
        'api.freeagent.com/v2/company' => Http::response(freeAgentFixture('company')),
        'api.freeagent.com/v2/accounting/balance_sheet*' => Http::response(freeAgentFixture('balance_sheet')),
    ]);

    FreeAgentServer::tool(GetBalanceSheet::class, ['as_at_date' => '2026-03-31'])
        ->assertOk()
        ->assertSee('Period 2025-08-31 to 2026-03-31')
        ->assertSee('| 907-1 | Directors Loan Account | -£4,200.00 |')
        ->assertSee('Total assets: £15,750.00');
});

test('get_balance_sheet rejects malformed dates with a helpful message', function () {
    FreeAgentServer::tool(GetBalanceSheet::class, ['as_at_date' => '31/03/2026'])
        ->assertHasErrors()
        ->assertSee('YYYY-MM-DD');
});

test('get_trial_balance renders one row per nominal code', function () {
    Http::fake([
        'api.freeagent.com/v2/company' => Http::response(freeAgentFixture('company')),
        'api.freeagent.com/v2/accounting/trial_balance/summary*' => Http::response(freeAgentFixture('trial_balance')),
    ]);

    FreeAgentServer::tool(GetTrialBalance::class)
        ->assertOk()
        ->assertSee('| 001 | Sales | -£48,000.00 |')
        ->assertSee('| 907-1 | Directors Loan Account | -£4,200.00 |');
});

test('get_trial_balance can return opening balances', function () {
    Http::fake([
        'api.freeagent.com/v2/company' => Http::response(freeAgentFixture('company')),
        'api.freeagent.com/v2/accounting/trial_balance/opening_balances' => Http::response(freeAgentFixture('trial_balance')),
    ]);

    FreeAgentServer::tool(GetTrialBalance::class, ['opening_balances' => true])
        ->assertOk()
        ->assertSee('Opening Balances');

    Http::assertSent(fn ($request) => str_contains($request->url(), 'trial_balance/opening_balances'));
});

test('get_profit_and_loss renders the summary lines', function () {
    Http::fake([
        'api.freeagent.com/v2/company' => Http::response(freeAgentFixture('company')),
        'api.freeagent.com/v2/accounting/profit_and_loss/summary*' => Http::response(freeAgentFixture('profit_and_loss')),
    ]);

    FreeAgentServer::tool(GetProfitAndLoss::class)
        ->assertOk()
        ->assertSee('| Income | £48,000.00 |')
        ->assertSee('| Less: Dividends | £12,000.00 |')
        ->assertSee('| Retained profit carried forward | £32,050.00 |');
});

test('get_cashflow renders months with totals and net balance', function () {
    Http::fake([
        'api.freeagent.com/v2/company' => Http::response(freeAgentFixture('company')),
        'api.freeagent.com/v2/cashflow*' => Http::response(freeAgentFixture('cashflow')),
    ]);

    FreeAgentServer::tool(GetCashflow::class, ['from_date' => '2026-01-01', 'to_date' => '2026-03-31'])
        ->assertOk()
        ->assertSee('| 2026-02 | £6,500.50 | £3,100.25 | £3,400.25 |')
        ->assertSee('Net balance: £9,300.25');
});

test('tools surface api failures as errors instead of stack traces', function () {
    Http::fake([
        'api.freeagent.com/*' => Http::response(['error' => 'nope'], 401),
    ]);

    FreeAgentServer::tool(GetTrialBalance::class)
        ->assertHasErrors()
        ->assertSee('freeagent:auth');
});
