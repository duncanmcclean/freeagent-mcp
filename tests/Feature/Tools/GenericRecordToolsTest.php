<?php

use App\Mcp\Servers\FreeAgentServer;
use App\Mcp\Tools\GetRecord;
use App\Mcp\Tools\ListRecords;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    authenticateFreeAgent();
});

test('list_records lists a resource as a compact table with deep links', function () {
    Http::fake([
        'api.freeagent.com/v2/company' => Http::response(freeAgentFixture('company')),
        'api.freeagent.com/v2/bills*' => Http::response(freeAgentFixture('bills'), 200, ['X-Total-Count' => '1']),
    ]);

    FreeAgentServer::tool(ListRecords::class, ['resource' => 'bills', 'filters' => ['view' => 'paid']])
        ->assertOk()
        ->assertSee('ACC-2026-01')
        ->assertSee('£150.00')
        ->assertSee('[#9](https://doublethree.freeagent.com/bills/9)');

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'v2/bills')
            ? $request->data()['view'] === 'paid'
            : true;
    });
});

test('list_records rejects unknown filters with the allowed list', function () {
    FreeAgentServer::tool(ListRecords::class, ['resource' => 'invoices', 'filters' => ['from_date' => '2026-01-01']])
        ->assertHasErrors()
        ->assertSee('Unknown filter(s) for invoices: from_date')
        ->assertSee('Allowed filters: view, contact, project, updated_since, sort, nested_invoice_items');
});

test('list_records enforces required filters', function () {
    FreeAgentServer::tool(ListRecords::class, ['resource' => 'bank_transactions'])
        ->assertHasErrors()
        ->assertSee('bank_transactions requires the bank_account filter');
});

test('list_records expands numeric resource ids into api uris', function () {
    Http::fake([
        'api.freeagent.com/v2/bank_transactions*' => Http::response(['bank_transactions' => [
            ['url' => 'https://api.freeagent.com/v2/bank_transactions/77', 'dated_on' => '2026-02-01', 'description' => 'Coffee', 'amount' => '-3.50'],
        ]]),
        'api.freeagent.com/v2/company' => Http::response(freeAgentFixture('company')),
    ]);

    FreeAgentServer::tool(ListRecords::class, ['resource' => 'bank_transactions', 'filters' => ['bank_account' => '1']])
        ->assertOk()
        ->assertSee('Coffee');

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'bank_transactions')
            ? $request->data()['bank_account'] === 'https://api.freeagent.com/v2/bank_accounts/1'
            : true;
    });
});

test('list_records returns the company as a detail view', function () {
    Http::fake([
        'api.freeagent.com/v2/company' => Http::response(freeAgentFixture('company')),
    ]);

    FreeAgentServer::tool(ListRecords::class, ['resource' => 'company'])
        ->assertOk()
        ->assertSee('Double Three Digital Ltd')
        ->assertSee('UkLimitedCompany');
});

test('list_records points at the next page when more records exist', function () {
    Http::fake([
        'api.freeagent.com/v2/company' => Http::response(freeAgentFixture('company')),
        'api.freeagent.com/v2/bills*' => Http::response(freeAgentFixture('bills'), 200, [
            'Link' => '<https://api.freeagent.com/v2/bills?page=2>; rel="next"',
            'X-Total-Count' => '120',
        ]),
    ]);

    FreeAgentServer::tool(ListRecords::class, ['resource' => 'bills'])
        ->assertOk()
        ->assertSee('120 total')
        ->assertSee('request page 2');
});

test('get_record renders the full detail of a single record', function () {
    Http::fake([
        'api.freeagent.com/v2/company' => Http::response(freeAgentFixture('company')),
        'api.freeagent.com/v2/bills/9' => Http::response(['bill' => freeAgentFixture('bills')['bills'][0]]),
    ]);

    FreeAgentServer::tool(GetRecord::class, ['resource' => 'bills', 'id' => '9'])
        ->assertOk()
        ->assertSee('| Reference | ACC-2026-01 |')
        ->assertSee('| Total Value | £150.00 |')
        ->assertSee('https://doublethree.freeagent.com/bills/9');
});

test('get_record refuses resources without a single-record endpoint', function () {
    FreeAgentServer::tool(GetRecord::class, ['resource' => 'payroll', 'id' => '1'])
        ->assertHasErrors()
        ->assertSee('no single-record endpoint');
});
