<?php

use App\Mcp\Servers\FreeAgentServer;
use App\Mcp\Tools\ExplainCategory;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    authenticateFreeAgent();
});

test('it lists every transaction that hit the category with a running total', function () {
    Http::fake([
        'api.freeagent.com/v2/company' => Http::response(freeAgentFixture('company')),
        'api.freeagent.com/v2/accounting/transactions*' => Http::response(freeAgentFixture('transactions_907')),
        'api.freeagent.com/v2/journal_sets*' => Http::response(freeAgentFixture('journal_sets')),
        'api.freeagent.com/v2/accounting/trial_balance/summary*' => Http::response(freeAgentFixture('trial_balance')),
    ]);

    FreeAgentServer::tool(ExplainCategory::class, ['nominal_code' => '907-1'])
        ->assertOk()
        ->assertSee('Directors loan repayment')
        ->assertSee('| 2026-01-15 | Directors loan repayment | £800.00 | -£4,200.00 | Bank transaction |')
        ->assertSee('[Final dividend 2025](https://doublethree.freeagent.com/journal_sets/12)')
        ->assertSee('Net total: -£4,200.00');

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'accounting/transactions')
            ? $request->data()['nominal_code'] === '907-1'
            : true;
    });
});

test('it confirms the total reconciles with the trial balance', function () {
    Http::fake([
        'api.freeagent.com/v2/company' => Http::response(freeAgentFixture('company')),
        'api.freeagent.com/v2/accounting/transactions*' => Http::response(freeAgentFixture('transactions_907')),
        'api.freeagent.com/v2/journal_sets*' => Http::response(freeAgentFixture('journal_sets')),
        'api.freeagent.com/v2/accounting/trial_balance/summary*' => Http::response(freeAgentFixture('trial_balance')),
    ]);

    FreeAgentServer::tool(ExplainCategory::class, ['nominal_code' => '907-1'])
        ->assertOk()
        ->assertSee('✓ Reconciles with the trial balance figure of -£4,200.00 for Directors Loan Account');
});

test('it flags loudly when the total does not reconcile', function () {
    $trialBalance = freeAgentFixture('trial_balance');
    $trialBalance['trial_balance_summary'][3]['total'] = '-5000.00';

    Http::fake([
        'api.freeagent.com/v2/company' => Http::response(freeAgentFixture('company')),
        'api.freeagent.com/v2/accounting/transactions*' => Http::response(freeAgentFixture('transactions_907')),
        'api.freeagent.com/v2/journal_sets*' => Http::response(freeAgentFixture('journal_sets')),
        'api.freeagent.com/v2/accounting/trial_balance/summary*' => Http::response($trialBalance),
    ]);

    FreeAgentServer::tool(ExplainCategory::class, ['nominal_code' => '907-1'])
        ->assertOk()
        ->assertSee('DOES NOT RECONCILE')
        ->assertSee('-£4,200.00')
        ->assertSee('-£5,000.00');
});

test('it explains when there are no transactions for the category', function () {
    Http::fake([
        'api.freeagent.com/v2/company' => Http::response(freeAgentFixture('company')),
        'api.freeagent.com/v2/accounting/transactions*' => Http::response(['transactions' => []]),
    ]);

    FreeAgentServer::tool(ExplainCategory::class, [
        'nominal_code' => '907',
        'from_date' => '2026-01-01',
        'to_date' => '2026-02-01',
    ])
        ->assertHasErrors()
        ->assertSee('No transactions for category 907 between 2026-01-01 and 2026-02-01')
        ->assertSee('widening the date range');
});

test('it requires a nominal code', function () {
    FreeAgentServer::tool(ExplainCategory::class, [])
        ->assertHasErrors()
        ->assertSee('list_categories');
});
