<?php

namespace App\Concerns;

use App\Models\AddOn;
use App\Models\MenuItemVariant;
use App\Models\RestaurantSettings;

/**
 * A form list of names with prices: the variants of a dish or the extras of a group.
 */
trait EditsPricedRows
{
    use EditsLists;

    /** @var list<array{id: int|null, name: string, price: string, is_available: bool}> */
    public array $rows = [];

    public function addRow(): void
    {
        $this->rows[] = ['id' => null, 'name' => '', 'price' => '', 'is_available' => true];
    }

    /**
     * @param  iterable<MenuItemVariant|AddOn>  $records
     */
    protected function fillRows(iterable $records): void
    {
        $settings = app(RestaurantSettings::class);
        $this->rows = [];

        foreach ($records as $record) {
            $this->rows[] = [
                'id' => $record->id,
                'name' => $record->name,
                'price' => $settings->moneyInput($record->price),
                'is_available' => $record->is_available,
            ];
        }
    }

    /**
     * @return array<string, list<string>>
     */
    protected function rowRules(): array
    {
        return [
            'rows' => ['required', 'array', 'min:1', 'max:30'],
            'rows.*.id' => ['nullable', 'integer'],
            'rows.*.name' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'rows.*.price' => ['required', 'string', 'regex:'.app(RestaurantSettings::class)->pricePattern()],
            'rows.*.is_available' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function rowMessages(): array
    {
        return [
            'rows.required' => 'Add at least one row.',
            'rows.*.name.required' => 'Enter a name.',
            'rows.*.name.distinct' => 'This name is used twice.',
            'rows.*.price.required' => 'Enter a price. Use 0 when it is free.',
            'rows.*.price.regex' => 'Enter a price such as 1250, without commas or a currency sign.',
        ];
    }

    /**
     * Convert validated rows for saving, with prices in the smallest currency unit.
     *
     * @param  array<int, array{id: int|null, name: string, price: string, is_available: bool}>  $rows
     * @return list<array{id: int|null, name: string, price: int, is_available: bool}>
     */
    protected function pricedRows(array $rows): array
    {
        $settings = app(RestaurantSettings::class);

        return array_map(fn (array $row): array => [
            'id' => $row['id'] === null ? null : (int) $row['id'],
            'name' => $row['name'],
            'price' => $settings->parseMoney($row['price']),
            'is_available' => (bool) $row['is_available'],
        ], array_values($rows));
    }
}
