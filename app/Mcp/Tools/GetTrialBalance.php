<?php

namespace App\Mcp\Tools;

use App\Services\FreeAgent\Company;
use App\Services\FreeAgent\Format;
use App\Services\FreeAgent\FreeAgent;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_trial_balance')]
#[Description('The trial balance summary: one row per nominal code with its net total. Without dates, figures run from the start of the current accounting period to today — not a rolling window. Set opening_balances to true for opening balances instead.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld]
class GetTrialBalance extends FreeAgentTool
{
    public function __construct(
        private FreeAgent $freeAgent,
        private Company $company,
    ) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'from_date' => $schema->string()
                ->description('Optional start date, YYYY-MM-DD.'),
            'to_date' => $schema->string()
                ->description('Optional end date, YYYY-MM-DD.'),
            'opening_balances' => $schema->boolean()
                ->description('Return the opening balances instead. Takes no dates.')
                ->default(false),
        ];
    }

    protected function execute(Request $request): Response
    {
        $request->validate([
            'from_date' => 'nullable|date_format:Y-m-d',
            'to_date' => 'nullable|date_format:Y-m-d',
        ], [
            '*.date_format' => 'Dates must be in YYYY-MM-DD format, e.g. 2026-08-30.',
        ]);

        $openingBalances = $request->boolean('opening_balances');

        $query = array_filter([
            'from_date' => $request->get('from_date'),
            'to_date' => $request->get('to_date'),
        ]);

        $json = $openingBalances
            ? $this->freeAgent->get('accounting/trial_balance/opening_balances', cacheTtl: FreeAgent::REPORT_TTL)
            : $this->freeAgent->get('accounting/trial_balance/summary', $query, FreeAgent::REPORT_TTL);

        $entries = FreeAgent::recordsIn($json);

        if (blank($entries)) {
            return Response::error('FreeAgent returned an empty trial balance for that range. Try widening the dates, or omit them for the current accounting period.');
        }

        $currency = $this->company->currency();

        $rows = array_map(fn (array $entry) => [
            $entry['display_nominal_code'] ?? $entry['nominal_code'] ?? '',
            $entry['name'] ?? '',
            Format::money($entry['total'] ?? null, $currency),
        ], $entries);

        $heading = $openingBalances
            ? '# Trial Balance — Opening Balances'
            : '# Trial Balance'.(filled($query) ? ' ('.($query['from_date'] ?? 'period start').' to '.($query['to_date'] ?? 'today').')' : ' (current accounting period to today)');

        return Response::text(implode("\n", [
            $heading,
            'Positive totals are debits, negative totals are credits. Use explain_category to drill into any code.',
            '',
            Format::table(['Code', 'Name', 'Total'], $rows),
        ]));
    }
}
