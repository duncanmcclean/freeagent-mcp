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

#[Name('get_balance_sheet')]
#[Description('The balance sheet as at a date (or today). Figures run from the start of the accounting period containing the date — not a rolling window. Set opening_balances to true for the opening balances instead.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld]
class GetBalanceSheet extends FreeAgentTool
{
    public function __construct(
        private FreeAgent $freeAgent,
        private Company $company,
    ) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'as_at_date' => $schema->string()
                ->description('Optional date in YYYY-MM-DD format. Defaults to today. Ignored when opening_balances is true.'),
            'opening_balances' => $schema->boolean()
                ->description('Return the opening balances instead of the balance sheet. Takes no date.')
                ->default(false),
        ];
    }

    protected function execute(Request $request): Response
    {
        $request->validate(
            ['as_at_date' => 'nullable|date_format:Y-m-d'],
            ['as_at_date.date_format' => 'as_at_date must be in YYYY-MM-DD format, e.g. 2026-08-30.'],
        );

        $openingBalances = $request->boolean('opening_balances');

        $json = $openingBalances
            ? $this->freeAgent->get('accounting/balance_sheet/opening_balances', cacheTtl: FreeAgent::REPORT_TTL)
            : $this->freeAgent->get('accounting/balance_sheet', array_filter(['as_at_date' => $request->get('as_at_date')]), FreeAgent::REPORT_TTL);

        $sheet = $json['balance_sheet'] ?? $json['opening_balances'] ?? $json;
        $currency = $sheet['currency'] ?? $this->company->currency();

        $lines = [$openingBalances ? '# Balance Sheet — Opening Balances' : '# Balance Sheet'];

        if (! $openingBalances) {
            $lines[] = 'Period '.($sheet['accounting_period_start_date'] ?? '?').' to '.($sheet['as_at_date'] ?? '?').' (figures accumulate from the accounting period start — this is not a rolling window).';
        }

        foreach ([
            'capital_assets' => 'Capital Assets',
            'current_assets' => 'Current Assets',
            'current_liabilities' => 'Current Liabilities',
            'owners_equity' => "Owner's Equity",
        ] as $key => $title) {
            $section = $sheet[$key] ?? null;

            if (! is_array($section)) {
                continue;
            }

            $lines[] = '';
            $lines[] = '## '.$title;
            $lines[] = '';
            $lines[] = Format::table(['Code', 'Account', 'Balance'], array_map(fn (array $account) => [
                $account['display_nominal_code'] ?? $account['nominal_code'] ?? '',
                $account['name'] ?? '',
                Format::money($account['total_debit_value'] ?? null, $currency),
            ], $section['accounts'] ?? []));

            foreach (['net_book_value' => 'Net book value', 'retained_profit' => 'Retained profit'] as $totalKey => $label) {
                if (isset($section[$totalKey])) {
                    $lines[] = '';
                    $lines[] = '**'.$label.': '.Format::money($section[$totalKey], $currency).'**';
                }
            }
        }

        $lines[] = '';

        foreach ([
            'net_current_assets' => 'Net current assets',
            'total_assets' => 'Total assets',
            'total_owners_equity' => "Total owner's equity",
        ] as $key => $label) {
            if (isset($sheet[$key])) {
                $lines[] = '- '.$label.': '.Format::money($sheet[$key], $currency);
            }
        }

        return Response::text(implode("\n", $lines));
    }
}
