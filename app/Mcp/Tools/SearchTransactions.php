<?php

namespace App\Mcp\Tools;

use App\Services\FreeAgent\Company;
use App\Services\FreeAgent\Format;
use App\Services\FreeAgent\FreeAgent;
use App\Services\FreeAgent\Ledger;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('search_transactions')]
#[Description('Free-text search across ledger transactions, with optional filters on date range, amount range, bank account and nominal code. Same output shape as explain_category.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld]
class SearchTransactions extends FreeAgentTool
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
            'search' => $schema->string()
                ->description('Case-insensitive text to look for in transaction descriptions, e.g. "stripe" or "accountancy".'),
            'from_date' => $schema->string()
                ->description('Optional start date, YYYY-MM-DD. Defaults to the start of the current accounting period. Ranges must be 12 months or less.'),
            'to_date' => $schema->string()
                ->description('Optional end date, YYYY-MM-DD. Defaults to today.'),
            'min_amount' => $schema->number()
                ->description('Optional minimum amount, matched against the absolute transaction value.'),
            'max_amount' => $schema->number()
                ->description('Optional maximum amount, matched against the absolute transaction value.'),
            'bank_account' => $schema->string()
                ->description('Optional bank account name or nominal code (e.g. "Business Current Account" or "750-1") to limit results to that account\'s ledger entries.'),
            'nominal_code' => $schema->string()
                ->description('Optional nominal code to limit results to, in display form e.g. "365". Ignored if bank_account is given.'),
        ];
    }

    protected function execute(Request $request): Response
    {
        $request->validate([
            'from_date' => 'nullable|date_format:Y-m-d',
            'to_date' => 'nullable|date_format:Y-m-d',
            'min_amount' => 'nullable|numeric',
            'max_amount' => 'nullable|numeric',
        ], [
            '*.date_format' => 'Dates must be in YYYY-MM-DD format, e.g. 2026-08-30.',
        ]);

        $query = array_filter([
            'from_date' => $request->get('from_date'),
            'to_date' => $request->get('to_date'),
            'nominal_code' => $this->nominalCode($request),
        ]);

        if ($request->filled('bank_account') && blank($query['nominal_code'] ?? null)) {
            return Response::error(
                'Could not find a bank account matching "'.$request->get('bank_account').'". '
                .'Call list_categories with search "750" to see the bank accounts.'
            );
        }

        $result = $this->ledger->transactions($query);

        $search = trim((string) $request->get('search', ''));
        $minAmount = $request->get('min_amount');
        $maxAmount = $request->get('max_amount');

        $matches = array_values(array_filter($result->records, function (array $transaction) use ($search, $minAmount, $maxAmount) {
            $amount = abs((float) ($transaction['debit_value'] ?? 0));

            return ($search === '' || Str::contains($transaction['description'] ?? '', $search, ignoreCase: true))
                && ($minAmount === null || $amount >= (float) $minAmount)
                && ($maxAmount === null || $amount <= (float) $maxAmount);
        }));

        if (blank($matches)) {
            return Response::error(
                'No transactions matched'.($search !== '' ? " \"{$search}\"" : '').' with those filters. '
                .'Try widening the date range, removing the amount limits, or a shorter search term.'
                .($result->truncated ? ' Note: only the first '.count($result->records).' transactions in the range were searched — narrow the range for full coverage.' : '')
            );
        }

        $rows = $this->ledger->rows($matches);
        $currency = $this->company->currency();

        $lines = [
            '# Transactions matching'.($search !== '' ? ' "'.$search.'"' : ' your filters'),
            'Positive amounts are debits, negative amounts are credits. The running total covers matched transactions only.',
            '',
            $this->ledger->table(array_slice($rows, 0, self::MAX_ROWS), $currency),
            '',
            '**'.count($matches).' matching transaction'.(count($matches) === 1 ? '' : 's').', netting to '.Format::money(round(array_sum(array_column($rows, 'amount')), 2), $currency).'.**',
        ];

        if (count($rows) > self::MAX_ROWS) {
            $lines[] = '';
            $lines[] = '_Showing the most recent '.self::MAX_ROWS.' matches. Narrow the date range or add filters to see the rest._';
        }

        if ($result->truncated) {
            $lines[] = '';
            $lines[] = '⚠️ _Only the first '.count($result->records).' of '.($result->total ?? '?').' transactions in the range were searched. Narrow the date range for full coverage._';
        }

        return Response::text(implode("\n", $lines));
    }

    private function nominalCode(Request $request): ?string
    {
        if ($request->filled('bank_account')) {
            return $this->bankAccountNominalCode(trim($request->get('bank_account')));
        }

        return $request->filled('nominal_code') ? trim($request->get('nominal_code')) : null;
    }

    private function bankAccountNominalCode(string $bankAccount): ?string
    {
        $categories = $this->freeAgent->get('categories', ['sub_accounts' => 'true'], FreeAgent::REFERENCE_TTL);

        return collect($categories['general_categories'] ?? [])
            ->filter(fn (array $category) => filled($category['bank_account'] ?? null))
            ->first(fn (array $category) => Str::contains($category['description'] ?? '', $bankAccount, ignoreCase: true)
                || ($category['display_nominal_code'] ?? null) === $bankAccount
                || ($category['nominal_code'] ?? null) === $bankAccount)['display_nominal_code'] ?? null;
    }
}
