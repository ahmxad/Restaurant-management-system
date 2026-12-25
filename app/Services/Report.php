<?php

namespace App\Services;

use App\Models\RestaurantSettings;

/**
 * One report table. The screen and the CSV file are both made from it, so they always agree.
 */
final readonly class Report
{
    /**
     * @param  array<string, array{string, string}>  $columns  Label and type by key. Types: text, number and money
     * @param  list<array<string, string|int>>  $rows
     * @param  list<string>  $totals  The columns to add up
     */
    public function __construct(public string $title, public string $note, public array $columns, public array $rows, private array $totals = []) {}

    /**
     * @return array<string, int>
     */
    public function totals(): array
    {
        $totals = [];

        foreach ($this->totals as $key) {
            $totals[$key] = (int) array_sum(array_column($this->rows, $key));
        }

        return $totals;
    }

    /**
     * @return list<list<string>>
     */
    public function csv(RestaurantSettings $settings): array
    {
        $lines = [array_map(fn (array $column) => $column[1] === 'money' ? "{$column[0]} ({$settings->currency})" : $column[0], array_values($this->columns))];

        foreach ($this->rows as $row) {
            $lines[] = $this->line($row, $settings);
        }

        if ($this->totals !== [] && $this->rows !== []) {
            $lines[] = $this->line([(string) array_key_first($this->columns) => 'Total', ...$this->totals()], $settings);
        }

        return $lines;
    }

    /**
     * @param  array<string, string|int>  $row
     * @return list<string>
     */
    private function line(array $row, RestaurantSettings $settings): array
    {
        $cells = [];

        foreach ($this->columns as $key => [, $type]) {
            $value = $row[$key] ?? '';
            $cells[] = match (true) {
                $value === '' => '',
                $type === 'money' => ($value < 0 ? '-' : '').$settings->moneyInput(abs((int) $value)),
                $type === 'number' => (string) $value,
                // A spreadsheet would run a name such as "=cmd()" as a formula.
                default => preg_match('/^[=+\-@\t\r]/', (string) $value) === 1 ? "'{$value}" : (string) $value,
            };
        }

        return $cells;
    }
}
