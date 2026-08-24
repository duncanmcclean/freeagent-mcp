<?php

use App\Mcp\Servers\FreeAgentServer;
use App\Mcp\Tools\SearchTransactions;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    authenticateFreeAgent();

    Http::fake([
        'api.freeagent.com/v2/company' => Http::response(freeAgentFixture('company')),
        'api.freeagent.com/v2/categories*' => Http::response(freeAgentFixture('categories')),
        'api.freeagent.com/v2/accounting/transactions*' => Http::response(freeAgentFixture('transactions_search')),
        'api.freeagent.com/v2/bills*' => Http::response(freeAgentFixture('bills')),
    ]);
});

test('it finds transactions by description text', function () {
    FreeAgentServer::tool(SearchTransactions::class, ['search' => 'stripe'])
        ->assertOk()
        ->assertSee('Stripe payout')
        ->assertSee('1 matching transaction, netting to £1,250.00');
});

test('it filters by amount range', function () {
    FreeAgentServer::tool(SearchTransactions::class, ['min_amount' => 100, 'max_amount' => 200])
        ->assertOk()
        ->assertSee('Accountancy fees')
        ->assertSee('[ACC-2026-01](https://doublethree.freeagent.com/bills/9)')
        ->assertSee('1 matching transaction, netting to £150.00');
});

test('it resolves a bank account name to its nominal code', function () {
    FreeAgentServer::tool(SearchTransactions::class, ['bank_account' => 'Business Current'])
        ->assertOk();

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'accounting/transactions')
            ? $request->data()['nominal_code'] === '750-1'
            : true;
    });
});

test('it errors helpfully when the bank account is unknown', function () {
    FreeAgentServer::tool(SearchTransactions::class, ['bank_account' => 'Monzo'])
        ->assertHasErrors()
        ->assertSee('Could not find a bank account matching "Monzo"');
});

test('it explains when nothing matches', function () {
    FreeAgentServer::tool(SearchTransactions::class, ['search' => 'lamborghini'])
        ->assertHasErrors()
        ->assertSee('No transactions matched "lamborghini"')
        ->assertSee('widening the date range');
});
