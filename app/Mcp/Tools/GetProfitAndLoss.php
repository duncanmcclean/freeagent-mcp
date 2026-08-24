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

#[Name('get_profit_and_loss')]
#[Description('Profit and loss summary for a date range: income, expenses, operating profit, deductions and retained profit. Defaults to the current accounting year to date. Ranges must fit within 12 months or a single accounting year.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld]
class GetProfitAndLoss extends FreeAgentTool
{
    public function __construct(
        private FreeAgent $freeAgent,
        private Company $company,
    ) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'from_date' => $schema->string()
                ->description('Optional start date, YYYY-MM-DD. Defaults to the start of the current accounting period.'),
            'to_date' => $schema->string()
                ->description('Optional end date, YYYY-MM-DD. Defaults to today.'),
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

        $query = array_filter([
            'from_date' => $request->get('from_date'),
            'to_date' => $request->get('to_date'),
        ]);

        $json = $this->freeAgent->get('accounting/profit_and_loss/summary', $query, FreeAgent::REPORT_TTL);

        $summary = $json['profit_and_loss_summary'] ?? [];

        if (blank($summary)) {
            return Response::error('FreeAgent returned no profit and loss data for that range. Ranges must be 12 months or less and within a single accounting year.');
        }

        $currency = $this->company->currency();

        $rows = [
            ['Income', Format::money($summary['income'] ?? null, $currency)],
            ['Expenses', Format::money($summary['expenses'] ?? null, $currency)],
            ['Operating profit', Format::money($summary['operating_profit'] ?? null, $currency)],
        ];

        foreach ($summary['less'] ?? [] as $deduction) {
            $rows[] = ['Less: '.($deduction['title'] ?? ''), Format::money($deduction['total'] ?? null, $currency)];
        }

        $rows[] = ['Retained profit', Format::money($summary['retained_profit'] ?? null, $currency)];
        $rows[] = ['Retained profit brought forward', Format::money($summary['retained_profit_brought_forward'] ?? null, $currency)];
        $rows[] = ['Retained profit carried forward', Format::money($summary['retained_profit_carried_forward'] ?? null, $currency)];

        return Response::text(implode("\n", [
            '# Profit & Loss ('.($summary['from'] ?? '?').' to '.($summary['to'] ?? '?').')',
            '',
            Format::table(['Line', 'Amount'], $rows),
        ]));
    }
}
