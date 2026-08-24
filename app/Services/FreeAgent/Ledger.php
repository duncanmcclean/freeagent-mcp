<?php

namespace App\Services\FreeAgent;

use Illuminate\Support\Str;

class Ledger
{
    private const SOURCE_TYPES = [
        'invoices' => 'Invoice',
        'bills' => 'Bill',
        'expenses' => 'Expense',
        'credit_notes' => 'Credit note',
        'estimates' => 'Estimate',
        'journal_sets' => 'Journal',
        'bank_transaction_explanations' => 'Bank transaction',
        'stock_alterations' => 'Stock alteration',
    ];

    private const LINKABLE_TYPES = ['invoices', 'bills', 'expenses', 'credit_notes', 'estimates', 'journal_sets'];

    public function __construct(
        private FreeAgent $freeAgent,
        private Company $company,
    ) {}

    public function transactions(array $query, int $maxPages = 10): PaginatedResult
    {
        return $this->freeAgent->paginate('accounting/transactions', $query, $maxPages);
    }

    /**
     * @return array<int, array{date: string, description: string, amount: float, running: float, source: string, reference: string}>
     */
    public function rows(array $transactions): array
    {
        $references = $this->referencesFor($transactions);

        usort($transactions, fn (array $a, array $b) => ($a['dated_on'] ?? '') <=> ($b['dated_on'] ?? ''));

        $running = 0.0;
        $rows = [];

        foreach ($transactions as $transaction) {
            $amount = (float) ($transaction['debit_value'] ?? 0);
            $running += $amount;

            $rows[] = [
                'date' => $transaction['dated_on'] ?? '',
                'description' => $transaction['description'] ?? '',
                'amount' => $amount,
                'running' => round($running, 2),
                'source' => $this->sourceType($transaction['source_item_url'] ?? null),
                'reference' => $this->sourceReference($transaction['source_item_url'] ?? null, $references),
            ];
        }

        return array_reverse($rows);
    }

    public function table(array $rows, string $currency): string
    {
        return Format::table(
            ['Date', 'Description', 'Amount', 'Running total', 'Source', 'Ref'],
            array_map(fn (array $row) => [
                $row['date'],
                $row['description'],
                Format::money($row['amount'], $currency),
                Format::money($row['running'], $currency),
                $row['source'],
                $row['reference'],
            ], $rows),
        );
    }

    private function referencesFor(array $transactions): array
    {
        $types = collect($transactions)
            ->map(fn (array $transaction) => $this->sourceSegments($transaction['source_item_url'] ?? null)['type'] ?? null)
            ->filter()
            ->unique();

        $references = [];

        foreach ([
            'invoices' => ['query' => ['sort' => '-created_at'], 'field' => 'reference'],
            'bills' => ['query' => [], 'field' => 'reference'],
            'credit_notes' => ['query' => ['sort' => '-created_at'], 'field' => 'reference'],
            'journal_sets' => ['query' => [], 'field' => 'description'],
        ] as $type => $source) {
            if (! $types->contains($type)) {
                continue;
            }

            foreach ($this->freeAgent->paginate($type, $source['query'], maxPages: 5)->records as $record) {
                $references[$record['url'] ?? ''] = $record[$source['field']] ?? '';
            }
        }

        return $references;
    }

    private function sourceType(?string $sourceItemUrl): string
    {
        $type = $this->sourceSegments($sourceItemUrl)['type'] ?? null;

        return self::SOURCE_TYPES[$type] ?? ($type ? Str::of($type)->replace('_', ' ')->singular()->ucfirst()->toString() : '');
    }

    private function sourceReference(?string $sourceItemUrl, array $references): string
    {
        $segments = $this->sourceSegments($sourceItemUrl);

        if (! $segments) {
            return '';
        }

        ['type' => $type, 'id' => $id] = $segments;

        $reference = $references[$sourceItemUrl] ?? '';
        $label = $reference ?: '#'.$id;

        if (! in_array($type, self::LINKABLE_TYPES)) {
            return $reference;
        }

        return Format::link($label, $this->company->webUrl($type.'/'.$id));
    }

    /**
     * @return array{type: string, id: string}|null
     */
    private function sourceSegments(?string $sourceItemUrl): ?array
    {
        if (blank($sourceItemUrl)) {
            return null;
        }

        $segments = explode('/', trim((string) parse_url($sourceItemUrl, PHP_URL_PATH), '/'));

        if (count($segments) < 2) {
            return null;
        }

        return ['type' => $segments[count($segments) - 2], 'id' => end($segments)];
    }
}
