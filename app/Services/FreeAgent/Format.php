<?php

namespace App\Services\FreeAgent;

class Format
{
    private const CURRENCY_SYMBOLS = [
        'GBP' => '£',
        'USD' => '$',
        'EUR' => '€',
    ];

    public static function money(string|int|float|null $amount, string $currency = 'GBP'): string
    {
        if ($amount === null || $amount === '') {
            return '';
        }

        $amount = (float) $amount;
        $symbol = self::CURRENCY_SYMBOLS[$currency] ?? $currency.' ';
        $formatted = $symbol.number_format(abs($amount), 2);

        return $amount < 0 ? '-'.$formatted : $formatted;
    }

    public static function table(array $headers, array $rows): string
    {
        $lines = [
            '| '.implode(' | ', $headers).' |',
            '|'.str_repeat(' --- |', count($headers)),
        ];

        foreach ($rows as $row) {
            $cells = array_map(
                fn ($cell) => str_replace(['|', "\n"], ['\|', ' '], (string) ($cell ?? '')),
                array_values($row),
            );

            $lines[] = '| '.implode(' | ', $cells).' |';
        }

        return implode("\n", $lines);
    }

    public static function link(string $label, string $url): string
    {
        return '['.$label.']('.$url.')';
    }
}
