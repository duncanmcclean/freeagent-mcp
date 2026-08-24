<?php

namespace App\Mcp\Tools;

use App\Services\FreeAgent\Company;
use App\Services\FreeAgent\Format;
use App\Services\FreeAgent\FreeAgent;
use App\Services\FreeAgent\Ledger;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Throwable;

#[Name('explain_category')]
#[Description('Every ledger transaction that hit a nominal code in a date range, with source documents, deep links and a running total, reconciled against the trial balance. Use this to explain any balance instead of inferring from summaries. Call list_categories first to find the right code.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld]
class ExplainCategory extends FreeAgentTool
{
    private const MAX_ROWS = 100;

    public function __construct(
        private FreeAgent $freeAgent,
        private Company $company,
        private Ledger $ledger,
    ) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'nominal_code' => $schema->string()
                ->description('The nominal code to explain, as shown on reports (display form), e.g. "365" or "907-1". Find codes with list_categories.')
                ->required(),
            'from_date' => $schema->string()
                ->description('Optional start date, YYYY-MM-DD. Defaults to the start of the current accounting period. Ranges must be 12 months or less.'),
            'to_date' => $schema->string()
                ->description('Optional end date, YYYY-MM-DD. Defaults to today.'),
        ];
    }

    protected function execute(Request $request): Response
    {
        $request->validate([
            'nominal_code' => 'required|string',
            'from_date' => 'nullable|date_format:Y-m-d',
            'to_date' => 'nullable|date_format:Y-m-d',
        ], [
            'nominal_code.required' => 'Provide a nominal code, e.g. "365" or "907-1". Call list_categories to find one.',
            '*.date_format' => 'Dates must be in YYYY-MM-DD format, e.g. 2026-08-30.',
        ]);

        $nominalCode = trim($request->get('nominal_code'));

        $dates = array_filter([
            'from_date' => $request->get('from_date'),
            'to_date' => $request->get('to_date'),
        ]);

        $result = $this->ledger->transactions([...$dates, 'nominal_code' => $nominalCode]);

        if (blank($result->records)) {
            $range = filled($dates)
                ? 'between '.($dates['from_date'] ?? 'the period start').' and '.($dates['to_date'] ?? 'today')
                : 'in the current accounting period';

            return Response::error(
                "No transactions for category {$nominalCode} {$range}. Try widening the date range, "
                .'or call list_categories to check the code — bank and user categories use display codes like "907-1".'
            );
        }

        $rows = $this->ledger->rows($result->records);
        $total = round(array_sum(array_column($rows, 'amount')), 2);
        $currency = $this->company->currency();

        $lines = [
            '# Category '.$nominalCode.(filled($dates) ? ' ('.($dates['from_date'] ?? 'period start').' to '.($dates['to_date'] ?? 'today').')' : ' (current accounting period)'),
            'Positive amounts are debits, negative amounts are credits.',
            '',
            $this->ledger->table(array_slice($rows, 0, self::MAX_ROWS), $currency),
            '',
            '**Net total: '.Format::money($total, $currency).'**',
        ];

        if (count($rows) > self::MAX_ROWS) {
            $lines[] = '';
            $lines[] = '_Showing the most recent '.self::MAX_ROWS.' of '.($result->total ?? count($rows)).' transactions (the net total covers all of them). Narrow the date range to see the rest._';
        }

        if ($result->truncated) {
            $lines[] = '';
            $lines[] = '⚠️ **Results were truncated at '.count($result->records).' of '.($result->total ?? '?').' transactions — the net total is incomplete. Narrow the date range.**';
        }

        $lines[] = '';
        $lines[] = $this->reconcile($nominalCode, $dates, $total, $currency, $result->truncated);

        return Response::text(implode("\n", $lines));
    }

    private function reconcile(string $nominalCode, array $dates, float $total, string $currency, bool $truncated): string
    {
        try {
            $entries = FreeAgent::recordsIn(
                $this->freeAgent->get('accounting/trial_balance/summary', $dates, FreeAgent::REPORT_TTL)
            );
        } catch (Throwable) {
            return '_Could not fetch the trial balance to reconcile this total._';
        }

        $entry = collect($entries)->first(
            fn (array $entry) => ($entry['display_nominal_code'] ?? null) === $nominalCode
                || ($entry['nominal_code'] ?? null) === $nominalCode
        );

        if (! $entry) {
            return "_Category {$nominalCode} does not appear on the trial balance for this range, so the total could not be reconciled._";
        }

        $trialBalanceTotal = round((float) ($entry['total'] ?? 0), 2);

        if (! $truncated && abs($trialBalanceTotal - $total) < 0.01) {
            return '✓ Reconciles with the trial balance figure of '.Format::money($trialBalanceTotal, $currency).' for '.($entry['name'] ?? $nominalCode).'.';
        }

        return '⚠️ **DOES NOT RECONCILE: these transactions sum to '.Format::money($total, $currency)
            .' but the trial balance shows '.Format::money($trialBalanceTotal, $currency)
            .' for '.($entry['name'] ?? $nominalCode).'.'
            .($truncated ? ' Results were truncated, which explains the gap — narrow the date range.' : ' Treat the list above as incomplete.').'**';
    }
}
