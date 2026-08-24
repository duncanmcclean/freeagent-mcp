<?php

namespace App\Services\FreeAgent;

use Illuminate\Support\Str;

class RecordPresenter
{
    private const COLUMN_PRIORITY = [
        'reference', 'name', 'first_name', 'last_name', 'organisation_name', 'dated_on', 'due_on',
        'description', 'status', 'email', 'net_value', 'total_value', 'gross_value', 'debit_value',
        'amount', 'current_value', 'opening_balance', 'currency', 'type', 'role', 'period', 'frequency',
    ];

    private const MONEY_FIELDS = [
        'net_value', 'total_value', 'gross_value', 'debit_value', 'amount', 'amount_due', 'due_value',
        'current_value', 'opening_balance', 'paid_value', 'sales_tax_value', 'market_value',
    ];

    public function __construct(private Company $company) {}

    public function table(array $records, ?string $webSegment): string
    {
        $columns = $this->columnsFor($records);

        $headers = array_map(fn (string $column) => Str::headline($column), $columns);
        $headers[] = 'Link';

        $rows = array_map(function (array $record) use ($columns, $webSegment) {
            $row = array_map(fn (string $column) => $this->value($record, $column), $columns);
            $row[] = $this->link($record, $webSegment);

            return $row;
        }, $records);

        return Format::table($headers, $rows);
    }

    public function detail(array $record, ?string $webSegment): string
    {
        $rows = [];

        foreach ($record as $field => $value) {
            if (is_array($value)) {
                continue;
            }

            $rows[] = [Str::headline($field), $this->value($record, $field)];
        }

        $lines = [Format::table(['Field', 'Value'], $rows)];

        if ($link = $this->link($record, $webSegment)) {
            $lines[] = '';
            $lines[] = 'View in FreeAgent: '.$link;
        }

        return implode("\n", $lines);
    }

    private function columnsFor(array $records): array
    {
        $keys = collect($records)->flatMap(fn (array $record) => array_keys($record))->unique();

        $columns = collect(self::COLUMN_PRIORITY)
            ->filter(fn (string $column) => $keys->contains($column))
            ->take(6);

        if ($columns->isEmpty()) {
            $columns = $keys
                ->filter(fn (string $key) => ! in_array($key, ['url', 'created_at', 'updated_at']))
                ->take(6);
        }

        return $columns->values()->all();
    }

    private function value(array $record, string $field): string
    {
        $value = $record[$field] ?? null;

        if ($value === null || is_array($value)) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }

        if (in_array($field, self::MONEY_FIELDS) && is_numeric($value)) {
            return Format::money($value, $record['currency'] ?? $this->company->currency());
        }

        if (is_string($value) && Str::startsWith($value, ['http://', 'https://'])) {
            return Str::afterLast(rtrim($value, '/'), '/v2/');
        }

        return (string) $value;
    }

    private function link(array $record, ?string $webSegment): string
    {
        $url = $record['url'] ?? null;

        if (! $webSegment || ! $url) {
            return '';
        }

        $id = Str::afterLast(rtrim($url, '/'), '/');

        return Format::link('#'.$id, $this->company->webUrl($webSegment.'/'.$id));
    }
}
