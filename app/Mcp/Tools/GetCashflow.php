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

#[Name('get_cashflow')]
#[Description('Cash in and out by month for a date range, with the net balance. Defaults to the current accounting period.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld]
class GetCashflow extends FreeAgentTool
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

        $json = $this->freeAgent->get('cashflow', $query, FreeAgent::REPORT_TTL);

        $cashflow = $json['cashflow'] ?? [];

        if (blank($cashflow)) {
            return Response::error('FreeAgent returned no cashflow data for that range. Try widening the dates.');
        }

        $currency = $this->company->currency();

        $months = [];

        foreach ($cashflow['incoming']['months'] ?? [] as $month) {
            $months[$month['year'].'-'.str_pad((string) $month['month'], 2, '0', STR_PAD_LEFT)]['in'] = $month['total'];
        }

        foreach ($cashflow['outgoing']['months'] ?? [] as $month) {
            $months[$month['year'].'-'.str_pad((string) $month['month'], 2, '0', STR_PAD_LEFT)]['out'] = $month['total'];
        }

        ksort($months);

        $rows = [];

        foreach ($months as $month => $totals) {
            $rows[] = [
                $month,
                Format::money($totals['in'] ?? 0, $currency),
                Format::money($totals['out'] ?? 0, $currency),
                Format::money((float) ($totals['in'] ?? 0) - (float) ($totals['out'] ?? 0), $currency),
            ];
        }

        return Response::text(implode("\n", [
            '# Cashflow ('.($cashflow['from'] ?? '?').' to '.($cashflow['to'] ?? '?').')',
            '',
            Format::table(['Month', 'In', 'Out', 'Net'], $rows),
            '',
            '- Total in: '.Format::money($cashflow['incoming']['total'] ?? null, $currency),
            '- Total out: '.Format::money($cashflow['outgoing']['total'] ?? null, $currency),
            '- Net balance: '.Format::money($cashflow['balance'] ?? null, $currency),
        ]));
    }
}
